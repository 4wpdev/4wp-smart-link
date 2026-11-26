<?php
/**
 * WPML + Polylang awareness for Variables.
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Register CPT with multilingual plugins; helpers for all-language scans.
 */
final class Variable_I18n {

	/**
	 * @var bool
	 */
	private static $scanning = false;

	/**
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'pll_get_post_types', array( self::class, 'pll_post_types' ), 10, 2 );
		add_filter( 'wpml_get_translatable_types', array( self::class, 'wpml_translatable_types' ) );
	}

	/**
	 * @return bool
	 */
	public static function is_scanning(): bool {
		return self::$scanning;
	}

	/**
	 * Expose CPT to Polylang (settings + optional translation).
	 *
	 * @param array<string, string> $post_types  Types.
	 * @param bool                  $is_settings Settings context.
	 * @return array<string, string>
	 */
	public static function pll_post_types( $post_types, $is_settings ) {
		if ( ! is_array( $post_types ) ) {
			$post_types = array();
		}
		$post_types[ Variable_Cpt::POST_TYPE ] = Variable_Cpt::POST_TYPE;
		return $post_types;
	}

	/**
	 * Mark CPT for WPML Translation Management UI.
	 *
	 * @param array<string, string> $types Types.
	 * @return array<string, string>
	 */
	public static function wpml_translatable_types( $types ) {
		if ( ! is_array( $types ) ) {
			$types = array();
		}
		$types[ Variable_Cpt::POST_TYPE ] = __( '4WP Variables', '4wp-smart-link' );
		return $types;
	}

	/**
	 * Run callback with language filters disabled (all langs).
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function without_language_filters( callable $callback ) {
		self::$scanning = true;

		$prev_lang = null;
		if ( has_action( 'wpml_switch_language' ) ) {
			$prev_lang = apply_filters( 'wpml_current_language', null );
			do_action( 'wpml_switch_language', 'all' );
		}

		$pll_cb = static function ( $query ) {
			if ( $query instanceof \WP_Query ) {
				$query->set( 'lang', '' );
			}
		};
		add_action( 'pre_get_posts', $pll_cb, 0 );

		$suppress = static function ( $clauses ) {
			return $clauses;
		};
		// Soften WPML join filters when present.
		add_filter( 'posts_where', $suppress, 0 );
		remove_filter( 'posts_where', $suppress, 0 );

		try {
			return $callback();
		} finally {
			remove_action( 'pre_get_posts', $pll_cb, 0 );
			if ( null !== $prev_lang && has_action( 'wpml_switch_language' ) ) {
				do_action( 'wpml_switch_language', $prev_lang );
			}
			self::$scanning = false;
		}
	}

	/**
	 * Language code for a post (empty if monolingual / unknown).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_post_language( int $post_id ): string {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$lang = pll_get_post_language( $post_id, 'slug' );
			return is_string( $lang ) ? $lang : '';
		}
		$lang = apply_filters( 'wpml_element_language_code', null, array(
			'element_id'   => $post_id,
			'element_type' => 'post_' . get_post_type( $post_id ),
		) );
		return is_string( $lang ) ? $lang : '';
	}

	/**
	 * Query args so get_posts sees every language.
	 *
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>
	 */
	public static function all_languages_query_args( array $args ): array {
		$args['suppress_filters'] = true;
		$args['lang']             = '';
		return $args;
	}
}
