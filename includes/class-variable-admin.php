<?php
/**
 * Admin UI for Smart Variables — clear fields for editors.
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Meta box: name (title), unique key, value. No Custom Fields UI.
 * Unique key is strict — no automatic -2 suffix.
 */
final class Variable_Admin {

	private const ERROR_TRANSIENT = 'forwp_variable_key_error';

	/**
	 * @return void
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_' . Variable_Cpt::POST_TYPE, array( self::class, 'add_meta_box' ) );
		add_action( 'add_meta_boxes', array( self::class, 'remove_custom_fields_box' ), 99 );
		add_action( 'save_post_' . Variable_Cpt::POST_TYPE, array( self::class, 'save_meta' ), 10, 2 );
		add_filter( 'enter_title_here', array( self::class, 'title_placeholder' ), 10, 2 );
		add_filter( 'manage_' . Variable_Cpt::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . Variable_Cpt::POST_TYPE . '_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_action( 'admin_head-post.php', array( self::class, 'hide_permalink_ui' ) );
		add_action( 'admin_head-post-new.php', array( self::class, 'hide_permalink_ui' ) );
		add_filter( 'wp_unique_post_slug', array( self::class, 'no_auto_suffix_slug' ), 10, 6 );
		add_filter( 'wp_insert_post_data', array( self::class, 'filter_insert_post_data' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'render_admin_notice' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_title_sync_script' ) );
		add_action( 'admin_head-edit.php', array( self::class, 'list_table_styles' ) );
	}

	/**
	 * Shortcode column width on list screen.
	 *
	 * @return void
	 */
	public static function list_table_styles(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Variable_Cpt::POST_TYPE !== $screen->post_type ) {
			return;
		}
		echo '<style>
			.column-forwp_shortcode { width: 22%; }
			.forwp-variable-shortcode input {
				width: 100%;
				max-width: 280px;
				font-family: Consolas, Monaco, monospace;
				font-size: 12px;
				padding: 4px 8px;
				background: #fff;
				border: 1px solid #8c8f94;
				border-radius: 3px;
				cursor: pointer;
			}
		</style>';
	}

	/**
	 * Fill Unique key from Name while typing (classic editor).
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public static function enqueue_title_sync_script( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Variable_Cpt::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$js = <<<'JS'
(function () {
	function slugify(text) {
		return String(text || '')
			.toLowerCase()
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '')
			.replace(/[^a-z0-9]+/g, '-')
			.replace(/^-+|-+$/g, '')
			.substring(0, 200);
	}

	function ready(fn) {
		if (document.readyState !== 'loading') fn();
		else document.addEventListener('DOMContentLoaded', fn);
	}

	ready(function () {
		var title = document.getElementById('title');
		var key = document.getElementById('forwp_variable_key');
		if (!title || !key) return;

		var manual = key.dataset.forwpManual === '1' || (key.value !== '' && key.value !== slugify(title.value));

		function syncFromTitle() {
			if (manual) return;
			key.value = slugify(title.value);
		}

		title.addEventListener('input', syncFromTitle);
		title.addEventListener('keyup', syncFromTitle);
		key.addEventListener('input', function () {
			manual = true;
			key.dataset.forwpManual = '1';
		});

		if (!key.value) {
			syncFromTitle();
		}
	});
})();
JS;

		wp_register_script( 'forwp-variable-admin', false, array(), FORWP_SMART_LINK_VERSION, true );
		wp_enqueue_script( 'forwp-variable-admin' );
		wp_add_inline_script( 'forwp-variable-admin', $js );
	}

	/**
	 * Never append -2 / -3 for Variable keys.
	 *
	 * @param string $slug          Unique slug WordPress proposed.
	 * @param int    $post_id       Post ID.
	 * @param string $post_status   Status.
	 * @param string $post_type     Type.
	 * @param int    $post_parent   Parent.
	 * @param string $original_slug Requested slug before uniqueness.
	 * @return string
	 */
	public static function no_auto_suffix_slug( $slug, $post_id, $post_status, $post_type, $post_parent, $original_slug ) {
		if ( Variable_Cpt::POST_TYPE !== $post_type ) {
			return $slug;
		}

		if ( 'auto-draft' === $post_status ) {
			return '';
		}

		$desired = sanitize_title( (string) $original_slug );
		if ( '' === $desired ) {
			$desired = sanitize_title( (string) $slug );
		}

		$conflict = Variable_Repository::find_id_by_slug( $desired, (int) $post_id );
		if ( $conflict > 0 ) {
			$current = get_post( (int) $post_id );
			if ( $current instanceof \WP_Post && '' !== $current->post_name && $current->post_name !== $desired ) {
				return $current->post_name;
			}
			// Keep desired only if free; on conflict leave previous empty/old — save_meta + notice handle UX.
			return $current instanceof \WP_Post ? (string) $current->post_name : '';
		}

		return $desired;
	}

	/**
	 * Apply Unique key from form; block duplicates (no -2).
	 *
	 * @param array<string, mixed> $data    Post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public static function filter_insert_post_data( array $data, array $postarr ): array {
		if ( ! isset( $data['post_type'] ) || Variable_Cpt::POST_TYPE !== $data['post_type'] ) {
			return $data;
		}

		// Ignore WP auto-draft noise.
		if ( isset( $data['post_status'] ) && 'auto-draft' === $data['post_status'] ) {
			$data['post_name'] = '';
			return $data;
		}

		$post_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;

		$key = '';
		if ( isset( $_POST['forwp_variable_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$key = sanitize_title( wp_unslash( (string) $_POST['forwp_variable_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( '' === $key && ! empty( $data['post_title'] ) ) {
			$key = sanitize_title( (string) $data['post_title'] );
		}
		if ( '' === $key && ! empty( $data['post_name'] ) ) {
			$key = sanitize_title( (string) $data['post_name'] );
		}

		if ( '' === $key ) {
			$data['post_name'] = '';
			return $data;
		}

		$conflict = Variable_Repository::find_id_by_slug( $key, $post_id );
		if ( $conflict > 0 ) {
			self::set_error(
				sprintf(
					/* translators: %s: unique key */
					__( 'Unique key “%s” already exists. Choose another key. Automatic suffixes like -2 are not allowed.', '4wp-smart-link' ),
					$key
				)
			);

			if ( $post_id > 0 ) {
				$current = get_post( $post_id );
				$data['post_name'] = ( $current instanceof \WP_Post ) ? (string) $current->post_name : '';
			} else {
				$data['post_name']   = '';
				$data['post_status'] = 'draft';
			}

			return $data;
		}

		$data['post_name'] = $key;
		return $data;
	}

	/**
	 * @param string $message Error message.
	 * @return void
	 */
	private static function set_error( string $message ): void {
		set_transient( self::ERROR_TRANSIENT . '_' . get_current_user_id(), $message, 60 );
	}

	/**
	 * @return void
	 */
	public static function render_admin_notice(): void {
		$key     = self::ERROR_TRANSIENT . '_' . get_current_user_id();
		$message = get_transient( $key );
		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-error is-dismissible"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( '4WP Variables', '4wp-smart-link' ),
			esc_html( $message )
		);
	}

	/**
	 * @return void
	 */
	public static function remove_custom_fields_box(): void {
		remove_meta_box( 'postcustom', Variable_Cpt::POST_TYPE, 'normal' );
		remove_meta_box( 'slugdiv', Variable_Cpt::POST_TYPE, 'normal' );
	}

	/**
	 * Hide core permalink / slug row under the title.
	 *
	 * @return void
	 */
	public static function hide_permalink_ui(): void {
		$screen = get_current_screen();
		if ( ! $screen || Variable_Cpt::POST_TYPE !== $screen->post_type ) {
			return;
		}
		echo '<style>
			#edit-slug-box,
			#slugdiv,
			#postcustom,
			.postbox#postcustom { display: none !important; }
		</style>';
	}

	/**
	 * @param string   $text Placeholder.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function title_placeholder( string $text, $post ): string {
		if ( $post instanceof \WP_Post && Variable_Cpt::POST_TYPE === $post->post_type ) {
			return __( 'Name (e.g. Year founded)', '4wp-smart-link' );
		}
		return $text;
	}

	/**
	 * @return void
	 */
	public static function add_meta_box(): void {
		add_meta_box(
			'forwp_variable_fields',
			__( 'Variable details', '4wp-smart-link' ),
			array( self::class, 'render_meta_box' ),
			Variable_Cpt::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'forwp_variable_save', 'forwp_variable_nonce' );
		$value = get_post_meta( $post->ID, Variable_Cpt::META_VALUE, true );
		$value = is_string( $value ) ? $value : '';
		$key   = $post->post_name ? $post->post_name : '';
		?>
		<table class="form-table" role="presentation" style="margin-top:0;">
			<tr>
				<th scope="row">
					<label for="forwp_variable_key"><?php esc_html_e( 'Unique key', '4wp-smart-link' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="forwp_variable_key" name="forwp_variable_key" value="<?php echo esc_attr( $key ); ?>" pattern="[a-z0-9\-]+" placeholder="year-founded" required />
					<p class="description">
						<?php esc_html_e( 'Must be unique. Latin letters, numbers, hyphens. Example: year-founded. Duplicates are blocked (no automatic -2).', '4wp-smart-link' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="forwp_variable_value_field"><?php esc_html_e( 'Value', '4wp-smart-link' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="forwp_variable_value_field" name="forwp_variable_value_field" value="<?php echo esc_attr( $value ); ?>" placeholder="2015" />
					<p class="description">
						<?php esc_html_e( 'What visitors see on the site. Change this once — it updates everywhere the variable is used.', '4wp-smart-link' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php if ( $key ) : ?>
			<p>
				<code>[forwp_variable slug="<?php echo esc_attr( $key ); ?>"]</code>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public static function save_meta( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['forwp_variable_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['forwp_variable_nonce'] ) ), 'forwp_variable_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['forwp_variable_value_field'] ) ) {
			$value = sanitize_text_field( wp_unslash( $_POST['forwp_variable_value_field'] ) );
			update_post_meta( $post_id, Variable_Cpt::META_VALUE, $value );
		}

		if ( ! isset( $_POST['forwp_variable_key'] ) ) {
			return;
		}

		$key = sanitize_title( wp_unslash( $_POST['forwp_variable_key'] ) );
		if ( '' === $key && $post->post_title ) {
			$key = sanitize_title( $post->post_title );
		}
		if ( '' === $key ) {
			self::set_error( __( 'Unique key is required.', '4wp-smart-link' ) );
			return;
		}

		$conflict = Variable_Repository::find_id_by_slug( $key, $post_id );
		if ( $conflict > 0 ) {
			self::set_error(
				sprintf(
					/* translators: %s: unique key */
					__( 'Unique key “%s” already exists. Choose another key. Automatic suffixes like -2 are not allowed.', '4wp-smart-link' ),
					$key
				)
			);
			return;
		}

		if ( $key !== $post->post_name ) {
			remove_action( 'save_post_' . Variable_Cpt::POST_TYPE, array( self::class, 'save_meta' ), 10 );
			wp_update_post(
				array(
					'ID'        => $post_id,
					'post_name' => $key,
				)
			);
			add_action( 'save_post_' . Variable_Cpt::POST_TYPE, array( self::class, 'save_meta' ), 10, 2 );
		}
	}

	/**
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		return array(
			'cb'              => $columns['cb'] ?? '',
			'title'           => __( 'Name', '4wp-smart-link' ),
			'forwp_key'       => __( 'Unique key', '4wp-smart-link' ),
			'forwp_value'     => __( 'Value', '4wp-smart-link' ),
			'forwp_usage'     => __( 'Used on', '4wp-smart-link' ),
			'date'            => $columns['date'] ?? __( 'Date', '4wp-smart-link' ),
			'forwp_shortcode' => __( 'Shortcode', '4wp-smart-link' ),
		);
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public static function render_column( string $column, int $post_id ): void {
		if ( 'forwp_key' === $column ) {
			$post = get_post( $post_id );
			echo $post ? esc_html( $post->post_name ) : '';
			return;
		}
		if ( 'forwp_value' === $column ) {
			$value = get_post_meta( $post_id, Variable_Cpt::META_VALUE, true );
			echo esc_html( is_string( $value ) ? $value : '' );
			return;
		}
		if ( 'forwp_usage' === $column ) {
			$count = (int) get_post_meta( $post_id, Variable_Usage::META_COUNT, true );
			echo esc_html( (string) $count );
			return;
		}
		if ( 'forwp_shortcode' === $column ) {
			$post = get_post( $post_id );
			if ( ! $post || '' === $post->post_name ) {
				echo '—';
				return;
			}
			$shortcode = sprintf( '[forwp_variable slug="%s"]', $post->post_name );
			printf(
				'<span class="forwp-variable-shortcode"><input type="text" readonly class="large-text code" onfocus="this.select();" onclick="this.select();" value="%s" /></span>',
				esc_attr( $shortcode )
			);
		}
	}
}
