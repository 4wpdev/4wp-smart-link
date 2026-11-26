<?php
/**
 * Shortcode [forwp_variable slug="…"].
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor / classic shortcode output.
 */
final class Variable_Shortcode {

	/**
	 * @return void
	 */
	public static function register(): void {
		add_shortcode( 'forwp_variable', array( self::class, 'render' ) );
	}

	/**
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'slug' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'forwp_variable'
		);

		$slug = isset( $atts['slug'] ) ? sanitize_title( (string) $atts['slug'] ) : '';
		if ( '' === $slug ) {
			return '';
		}

		$value = Variable_Repository::get_value_by_slug( $slug );
		if ( '' === $value ) {
			return '';
		}

		return esc_html( $value );
	}
}
