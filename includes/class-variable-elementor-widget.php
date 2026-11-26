<?php
/**
 * Elementor widget: 4WP Variable.
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Select a Smart Variable and print its value.
 */
final class Variable_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'forwp_variable';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( '4WP Variable', '4wp-smart-link' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-code';
	}

	/**
	 * @return array<int, string>
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * @return array<int, string>
	 */
	public function get_keywords() {
		return array( '4wp', 'variable', 'smart', 'yield', 'metric' );
	}

	/**
	 * @return void
	 */
	protected function register_controls() {
		$options = array( '' => __( '— Select variable —', '4wp-smart-link' ) );
		foreach ( Variable_Repository::list_published() as $item ) {
			$label = $item['title'];
			if ( $item['slug'] ) {
				$label .= ' (' . $item['slug'] . ')';
			}
			$options[ $item['slug'] ] = $label;
		}

		$this->start_controls_section(
			'section_variable',
			array(
				'label' => __( 'Variable', '4wp-smart-link' ),
			)
		);

		$this->add_control(
			'slug',
			array(
				'label'   => __( 'Variable', '4wp-smart-link' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $options,
				'default' => '',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * @return void
	 */
	protected function render() {
		$slug = $this->get_settings_for_display( 'slug' );
		$slug = is_string( $slug ) ? sanitize_title( $slug ) : '';
		if ( '' === $slug ) {
			return;
		}

		$value = Variable_Repository::get_value_by_slug( $slug );
		if ( '' === $value ) {
			return;
		}

		echo '<span class="forwp-variable">' . esc_html( $value ) . '</span>';
	}

	/**
	 * @return void
	 */
	protected function content_template() {
		?>
		<#
		var slug = settings.slug || '';
		var map = <?php echo wp_json_encode( Variable_Repository::list_published() ); ?>;
		var value = '';
		if ( slug && map && map.length ) {
			for ( var i = 0; i < map.length; i++ ) {
				if ( map[i].slug === slug ) {
					value = map[i].value;
					break;
				}
			}
		}
		#>
		<span class="forwp-variable">{{{ value }}}</span>
		<?php
	}
}
