<?php
/**
 * Scan content for Smart Variable usage.
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Finds shortcodes / blocks (incl. Elementor) across all languages.
 */
final class Variable_Usage {

	public const META_PLACEMENTS  = 'forwp_variable_placements';
	public const META_COUNT       = 'forwp_variable_usage_count';
	public const OPTION_LAST_SCAN = 'forwp_variable_last_scan_at';
	public const SCAN_EVENT       = 'forwp_variable_scan';
	public const SCAN_ACTION      = 'forwp_variable_scan';

	/**
	 * @return void
	 */
	public static function register(): void {
		add_action( self::SCAN_EVENT, array( self::class, 'scan_all' ) );
		add_action( 'admin_post_' . self::SCAN_ACTION, array( self::class, 'handle_manual_scan' ) );
		add_action( 'wp_ajax_' . self::SCAN_ACTION, array( self::class, 'handle_ajax_scan' ) );
	}

	/**
	 * @return void
	 */
	public static function schedule_scan(): void {
		if ( ! wp_next_scheduled( self::SCAN_EVENT ) ) {
			wp_schedule_single_event( time() + 30, self::SCAN_EVENT );
		}
	}

	/**
	 * AJAX scan (no page reload).
	 *
	 * @return void
	 */
	public static function handle_ajax_scan(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Access denied.', '4wp-smart-link' ) ),
				403
			);
		}

		check_ajax_referer( self::SCAN_ACTION, 'nonce' );

		$result = self::scan_all();
		$last   = (int) get_option( self::OPTION_LAST_SCAN, 0 );

		wp_send_json_success(
			array(
				'variables'       => (int) ( $result['variables'] ?? 0 ),
				'placements'      => (int) ( $result['placements'] ?? 0 ),
				'last_scan'       => $last,
				'last_scan_label' => $last ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last ) : '',
				'dashboard_url'   => Variable_Settings::get_dashboard_url(),
				'message'         => __( 'Scan completed.', '4wp-smart-link' ),
			)
		);
	}

	/**
	 * @return void
	 */
	public static function handle_manual_scan(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', '4wp-smart-link' ) );
		}

		check_admin_referer( self::SCAN_ACTION );
		self::scan_all();

		$redirect = '';
		if ( ! empty( $_POST['forwp_variable_redirect'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$redirect = wp_validate_redirect( sanitize_text_field( wp_unslash( $_POST['forwp_variable_redirect'] ) ), '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( ! $redirect ) {
			$redirect = wp_get_referer();
		}
		if ( ! $redirect ) {
			$redirect = Variable_Settings::get_settings_url();
		}

		wp_safe_redirect( add_query_arg( 'forwp_variable_scan_done', '1', $redirect ) );
		exit;
	}

	/**
	 * Full scan of content in all languages + Elementor data.
	 *
	 * @return array{variables:int,placements:int}
	 */
	public static function scan_all(): array {
		return Variable_I18n::without_language_filters(
			static function () {
				return self::scan_all_inner();
			}
		);
	}

	/**
	 * @return array{variables:int,placements:int}
	 */
	private static function scan_all_inner(): array {
		$map = array();

		$post_ids = get_posts(
			Variable_I18n::all_languages_query_args(
				array(
					'post_type'              => 'any',
					'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
					'fields'                 => 'ids',
					'posts_per_page'         => -1,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			)
		);

		foreach ( $post_ids as $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			if ( Variable_Cpt::POST_TYPE === $post->post_type ) {
				continue;
			}

			$slugs = self::extract_slugs_from_post( $post );
			if ( empty( $slugs ) ) {
				continue;
			}

			$lang = Variable_I18n::get_post_language( (int) $post->ID );
			foreach ( $slugs as $slug ) {
				if ( ! isset( $map[ $slug ] ) ) {
					$map[ $slug ] = array();
				}
				$map[ $slug ][] = array(
					'post_id'  => (int) $post->ID,
					'title'    => (string) $post->post_title,
					'type'     => (string) $post->post_type,
					'status'   => (string) $post->post_status,
					'language' => $lang,
					'edit'     => (string) get_edit_post_link( $post->ID, 'raw' ),
				);
			}
		}

		/**
		 * Filter scan map: slug => placements[].
		 *
		 * @param array<string, array<int, array<string, mixed>>> $map Map.
		 */
		$map = apply_filters( 'forwp_variable_scan_map', $map );

		$variables = get_posts(
			Variable_I18n::all_languages_query_args(
				array(
					'post_type'              => Variable_Cpt::POST_TYPE,
					'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
					'posts_per_page'         => -1,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			)
		);

		$total_placements = 0;
		foreach ( $variables as $variable ) {
			if ( ! $variable instanceof \WP_Post ) {
				continue;
			}
			$slug       = (string) $variable->post_name;
			$placements = isset( $map[ $slug ] ) && is_array( $map[ $slug ] ) ? $map[ $slug ] : array();
			$unique     = array();
			$seen       = array();
			foreach ( $placements as $row ) {
				$pid = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
				if ( $pid < 1 || isset( $seen[ $pid ] ) ) {
					continue;
				}
				$seen[ $pid ] = true;
				$unique[]     = $row;
			}
			update_post_meta( $variable->ID, self::META_PLACEMENTS, $unique );
			update_post_meta( $variable->ID, self::META_COUNT, count( $unique ) );
			$total_placements += count( $unique );
		}

		update_option( self::OPTION_LAST_SCAN, time(), false );

		return array(
			'variables'  => count( $variables ),
			'placements' => $total_placements,
		);
	}

	/**
	 * Content + Elementor JSON for one post.
	 *
	 * @param \WP_Post $post Post.
	 * @return string[]
	 */
	public static function extract_slugs_from_post( \WP_Post $post ): array {
		$slugs = array();

		foreach ( self::get_scannable_blobs( $post ) as $blob ) {
			foreach ( self::extract_slugs_from_content( $blob ) as $slug ) {
				$slugs[ $slug ] = $slug;
			}
		}

		/**
		 * Extra slugs found for a post (custom builders, etc.).
		 *
		 * @param string[] $slugs Slugs.
		 * @param \WP_Post $post  Post.
		 */
		$slugs = apply_filters( 'forwp_variable_post_slugs', array_values( $slugs ), $post );

		return is_array( $slugs ) ? array_values( array_unique( array_map( 'sanitize_title', $slugs ) ) ) : array();
	}

	/**
	 * @param \WP_Post $post Post.
	 * @return string[]
	 */
	private static function get_scannable_blobs( \WP_Post $post ): array {
		$blobs = array( (string) $post->post_content );

		$elementor = get_post_meta( $post->ID, '_elementor_data', true );
		if ( is_string( $elementor ) && '' !== $elementor ) {
			$blobs[] = $elementor;
			$decoded = json_decode( $elementor, true );
			if ( is_array( $decoded ) ) {
				$blobs[] = wp_json_encode( $decoded );
				self::collect_strings_from_array( $decoded, $blobs );
			}
		}

		// Elementor sometimes keeps a raw HTML render cache.
		$html_cache = get_post_meta( $post->ID, '_elementor_element_cache', true );
		if ( is_string( $html_cache ) && '' !== $html_cache ) {
			$blobs[] = $html_cache;
		}

		return $blobs;
	}

	/**
	 * Pull string leaves from Elementor JSON (widget settings, shortcodes in HTML).
	 *
	 * @param mixed    $data  Nested data.
	 * @param string[] $blobs Accumulators.
	 * @return void
	 */
	private static function collect_strings_from_array( $data, array &$blobs ): void {
		if ( is_string( $data ) ) {
			if ( false !== strpos( $data, 'forwp_variable' ) || false !== strpos( $data, 'forwp/variable' ) ) {
				$blobs[] = $data;
			}
			return;
		}
		if ( ! is_array( $data ) ) {
			return;
		}
		foreach ( $data as $value ) {
			self::collect_strings_from_array( $value, $blobs );
		}
	}

	/**
	 * @param string $content Post content or JSON blob.
	 * @return string[] Unique slugs.
	 */
	public static function extract_slugs_from_content( string $content ): array {
		$slugs = array();

		if ( '' === $content ) {
			return $slugs;
		}

		if ( false !== strpos( $content, '[forwp_variable' ) ) {
			if ( preg_match_all( '/\[forwp_variable\s+[^\]]*slug\s*=\s*[\'"]([^\'"]+)[\'"][^\]]*\]/i', $content, $m ) ) {
				foreach ( $m[1] as $slug ) {
					$slug = sanitize_title( $slug );
					if ( '' !== $slug ) {
						$slugs[ $slug ] = $slug;
					}
				}
			}
			// Escaped shortcodes inside Elementor JSON.
			if ( preg_match_all( '/\[forwp_variable\\\\?\s+[^\]]*slug\\\\?=\s*\\\\?[\'"]([^\'"\\\\]+)\\\\?[\'"]/i', $content, $m2 ) ) {
				foreach ( $m2[1] as $slug ) {
					$slug = sanitize_title( $slug );
					if ( '' !== $slug ) {
						$slugs[ $slug ] = $slug;
					}
				}
			}
		}

		if ( function_exists( 'has_block' ) && false !== strpos( $content, '<!-- wp:forwp/variable' ) ) {
			$blocks = parse_blocks( $content );
			self::collect_block_slugs( $blocks, $slugs );
		}

		// Block attrs in JSON / Elementor / serialized editor.
		if ( false !== strpos( $content, 'forwp/variable' ) || false !== strpos( $content, 'forwp_variable' ) ) {
			if ( preg_match_all( '/"slug"\s*:\s*"([a-z0-9\-]+)"/', $content, $json_m ) ) {
				foreach ( $json_m[1] as $slug ) {
					$slug = sanitize_title( $slug );
					if ( '' !== $slug ) {
						$slugs[ $slug ] = $slug;
					}
				}
			}
		}

		return array_values( $slugs );
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @param array<string, string>            $slugs  Accumulators.
	 * @return void
	 */
	private static function collect_block_slugs( array $blocks, array &$slugs ): void {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( 'forwp/variable' === $name ) {
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
				$slug  = isset( $attrs['slug'] ) ? sanitize_title( (string) $attrs['slug'] ) : '';
				if ( '' !== $slug ) {
					$slugs[ $slug ] = $slug;
				}
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::collect_block_slugs( $block['innerBlocks'], $slugs );
			}
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_dashboard_data(): array {
		return Variable_I18n::without_language_filters(
			static function () {
				return self::get_dashboard_data_inner();
			}
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function get_dashboard_data_inner(): array {
		$variables = get_posts(
			Variable_I18n::all_languages_query_args(
				array(
					'post_type'              => Variable_Cpt::POST_TYPE,
					'post_status'            => array( 'publish', 'draft' ),
					'posts_per_page'         => -1,
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
				)
			)
		);

		$total       = count( $variables );
		$unused      = 0;
		$used        = 0;
		$reused      = 0;
		$top         = array();
		$unused_list = array();

		foreach ( $variables as $variable ) {
			if ( ! $variable instanceof \WP_Post ) {
				continue;
			}
			$count = (int) get_post_meta( $variable->ID, self::META_COUNT, true );
			$row   = array(
				'id'    => (int) $variable->ID,
				'title' => (string) $variable->post_title,
				'slug'  => (string) $variable->post_name,
				'count' => $count,
				'lang'  => Variable_I18n::get_post_language( (int) $variable->ID ),
				'edit'  => (string) get_edit_post_link( $variable->ID, 'raw' ),
			);
			if ( $count < 1 ) {
				++$unused;
				$unused_list[] = $row;
			} elseif ( 1 === $count ) {
				++$used;
			} else {
				++$reused;
				$top[] = $row;
			}
		}

		usort(
			$top,
			static function ( $a, $b ) {
				return (int) $b['count'] <=> (int) $a['count'];
			}
		);
		$top = array_slice( $top, 0, 10 );

		$last = (int) get_option( self::OPTION_LAST_SCAN, 0 );

		return array(
			'stats'           => array(
				'total'  => $total,
				'unused' => $unused,
				'once'   => $used,
				'reused' => $reused,
			),
			'top_reused'      => $top,
			'unused_list'     => array_slice( $unused_list, 0, 15 ),
			'last_scan'       => $last,
			'last_scan_label' => $last ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last ) : '',
			'list_url'        => admin_url( 'edit.php?post_type=' . Variable_Cpt::POST_TYPE ),
			'settings_url'    => Variable_Settings::get_settings_url(),
			'scan_url'        => Variable_Settings::get_settings_url(),
		);
	}
}
