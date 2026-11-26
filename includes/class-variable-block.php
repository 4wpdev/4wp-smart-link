<?php
/**
 * Gutenberg block forwp/variable.
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Registers block + editor data.
 */
final class Variable_Block {

	public const BLOCK_NAME = 'forwp/variable';
	public const EDITOR_SCRIPT = 'forwp-smart-link-variable-editor';

	/**
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'localize_editor' ), 20 );
	}

	/**
	 * @return void
	 */
	public static function register_block(): void {
		$asset_file = FORWP_SMART_LINK_PATH . 'build/variable/index.asset.php';
		$script     = FORWP_SMART_LINK_PATH . 'build/variable/index.js';

		if ( ! is_readable( $script ) ) {
			return;
		}

		$asset = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array(
				'wp-blocks',
				'wp-element',
				'wp-block-editor',
				'wp-components',
				'wp-i18n',
			),
			'version'      => FORWP_SMART_LINK_VERSION,
		);

		wp_register_script(
			self::EDITOR_SCRIPT,
			FORWP_SMART_LINK_URL . 'build/variable/index.js',
			isset( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
			isset( $asset['version'] ) ? $asset['version'] : FORWP_SMART_LINK_VERSION,
			true
		);

		$block_dir = FORWP_SMART_LINK_PATH . 'build/variable';
		if ( ! is_readable( $block_dir . '/block.json' ) ) {
			return;
		}

		register_block_type(
			$block_dir,
			array(
				'editor_script'   => self::EDITOR_SCRIPT,
				'render_callback' => array( self::class, 'render' ),
			)
		);
	}

	/**
	 * @return void
	 */
	public static function localize_editor(): void {
		if ( ! wp_script_is( self::EDITOR_SCRIPT, 'registered' ) ) {
			return;
		}

		wp_localize_script(
			self::EDITOR_SCRIPT,
			'forwpSmartVariables',
			array(
				'items'    => Variable_Repository::list_published(),
				'editUrl'  => admin_url( 'edit.php?post_type=' . Variable_Cpt::POST_TYPE ),
				'metaKey'  => Variable_Cpt::META_VALUE,
				'postType' => Variable_Cpt::POST_TYPE,
			)
		);
	}

	/**
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render( array $attributes ): string {
		$slug = isset( $attributes['slug'] ) ? sanitize_title( (string) $attributes['slug'] ) : '';
		if ( '' === $slug ) {
			return '';
		}

		$value = Variable_Repository::get_value_by_slug( $slug );
		if ( '' === $value ) {
			return '';
		}

		$wrapper = get_block_wrapper_attributes(
			array(
				'class' => 'forwp-variable',
			)
		);

		return sprintf( '<span %1$s>%2$s</span>', $wrapper, esc_html( $value ) );
	}
}
