<?php
/**
 * Elementor widget for Smart Variable.
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Elementor widget when Elementor is active.
 */
final class Variable_Elementor {

	/**
	 * @return void
	 */
	public static function register(): void {
		add_action( 'elementor/widgets/register', array( self::class, 'register_widget' ) );
	}

	/**
	 * @param \Elementor\Widgets_Manager $widgets_manager Manager.
	 * @return void
	 */
	public static function register_widget( $widgets_manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}

		require_once FORWP_SMART_LINK_PATH . 'includes/class-variable-elementor-widget.php';

		if ( class_exists( Variable_Elementor_Widget::class ) ) {
			$widgets_manager->register( new Variable_Elementor_Widget() );
		}
	}
}
