<?php
/**
 * Variables dashboard (FAQ-style metabox layout).
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Classic dashboard widgets under 4WP Variables.
 */
final class Variable_Dashboard {

	public const PAGE_SLUG = 'forwp-variable-dashboard';

	/**
	 * @var array<string, mixed>|null
	 */
	private static $data = null;

	/**
	 * @return void
	 */
	public static function on_load(): void {
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_script( 'dashboard' );
		wp_enqueue_style( 'dashboard' );
		if ( wp_is_mobile() ) {
			wp_enqueue_script( 'jquery-touch-punch' );
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		add_meta_box(
			'forwp_variable_status',
			__( 'Variable status', '4wp-smart-link' ),
			array( self::class, 'render_status' ),
			$screen->id,
			'normal',
			'high'
		);

		add_meta_box(
			'forwp_variable_top',
			__( 'Most reused', '4wp-smart-link' ),
			array( self::class, 'render_top' ),
			$screen->id,
			'side',
			'high'
		);

		add_meta_box(
			'forwp_variable_unused',
			__( 'Unused', '4wp-smart-link' ),
			array( self::class, 'render_unused' ),
			$screen->id,
			'side',
			'default'
		);
	}

	/**
	 * Safe integer for display (avoids number_format_i18n locale warnings).
	 *
	 * @param mixed $n Number.
	 * @return string
	 */
	private static function int_label( $n ): string {
		return (string) max( 0, (int) $n );
	}

	/**
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', '4wp-smart-link' ) );
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		echo '<div class="wrap forwp-variable-dashboard">';
		echo '<h1 class="forwp-variable-dashboard__heading" style="display:flex;align-items:center;gap:10px;">';
		echo '<span class="dashicons dashicons-editor-code" style="font-size:28px;width:28px;height:28px;line-height:28px;" aria-hidden="true"></span>';
		echo '<span>' . esc_html__( '4WP Variables — Dashboard', '4wp-smart-link' ) . '</span>';
		echo '</h1>';

		if ( isset( $_GET['forwp_variable_scan_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo esc_html__( 'Variable usage scan completed.', '4wp-smart-link' );
			echo '</p></div>';
		}

		echo '<div id="dashboard-widgets-wrap"><div id="dashboard-widgets" class="metabox-holder columns-2">';
		echo '<div id="postbox-container-1" class="postbox-container">';
		do_meta_boxes( $screen->id, 'normal', '' );
		echo '</div>';
		echo '<div id="postbox-container-2" class="postbox-container">';
		do_meta_boxes( $screen->id, 'side', '' );
		echo '</div>';
		echo '</div>';
		wp_nonce_field( 'closedpostboxes', 'closedpostboxesnonce', false );
		wp_nonce_field( 'meta-box-order', 'meta-box-order-nonce', false );
		echo '</div></div>';
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function data(): array {
		if ( null === self::$data ) {
			self::$data = Variable_Usage::get_dashboard_data();
		}
		return self::$data;
	}

	/**
	 * @return void
	 */
	public static function render_status(): void {
		$data  = self::data();
		$stats = isset( $data['stats'] ) && is_array( $data['stats'] ) ? $data['stats'] : array();
		$list  = isset( $data['list_url'] ) ? (string) $data['list_url'] : admin_url( 'edit.php?post_type=' . Variable_Cpt::POST_TYPE );
		$scan  = isset( $data['settings_url'] ) ? (string) $data['settings_url'] : '';

		$rows = array(
			array(
				'html' => sprintf(
					/* translators: %s: count */
					__( 'Total variables <strong>%s</strong>', '4wp-smart-link' ),
					self::int_label( $stats['total'] ?? 0 )
				),
				'url'  => $list,
			),
			array(
				'html' => sprintf(
					/* translators: %s: count */
					__( 'Reused (2+) <strong>%s</strong>', '4wp-smart-link' ),
					self::int_label( $stats['reused'] ?? 0 )
				),
				'url'  => $list,
			),
			array(
				'html' => sprintf(
					/* translators: %s: count */
					__( 'Used once <strong>%s</strong>', '4wp-smart-link' ),
					self::int_label( $stats['once'] ?? 0 )
				),
				'url'  => $list,
			),
			array(
				'html' => sprintf(
					/* translators: %s: count */
					__( 'Unused <strong>%s</strong>', '4wp-smart-link' ),
					self::int_label( $stats['unused'] ?? 0 )
				),
				'url'  => $list,
			),
		);

		echo '<ul class="forwp-variable-status-list" style="margin:0;padding:0;list-style:none;">';
		foreach ( $rows as $row ) {
			echo '<li style="padding:8px 0;border-bottom:1px solid #f0f0f1;">';
			echo '<a href="' . esc_url( $row['url'] ) . '">';
			echo wp_kses( $row['html'], array( 'strong' => array() ) );
			echo '</a></li>';
		}
		echo '</ul>';

		$label = isset( $data['last_scan_label'] ) ? (string) $data['last_scan_label'] : '';
		echo '<p class="description" style="margin-top:12px;">';
		if ( $label ) {
			echo esc_html(
				sprintf(
					/* translators: %s: datetime */
					__( 'Last scan: %s', '4wp-smart-link' ),
					$label
				)
			);
		} else {
			echo esc_html__( 'No scan yet. Run a scan from Settings.', '4wp-smart-link' );
		}
		echo '</p>';

		if ( $scan ) {
			echo '<p><a class="button" href="' . esc_url( $scan ) . '">' . esc_html__( 'Open Settings / Scan', '4wp-smart-link' ) . '</a></p>';
		}
	}

	/**
	 * @return void
	 */
	public static function render_top(): void {
		$data = self::data();
		$top  = isset( $data['top_reused'] ) && is_array( $data['top_reused'] ) ? $data['top_reused'] : array();
		if ( empty( $top ) ) {
			echo '<p>' . esc_html__( 'No reused variables yet. Run a scan.', '4wp-smart-link' ) . '</p>';
			return;
		}
		echo '<ul style="margin:0;padding:0;list-style:none;">';
		foreach ( $top as $row ) {
			self::render_variable_row( $row, true );
		}
		echo '</ul>';
	}

	/**
	 * @return void
	 */
	public static function render_unused(): void {
		$data = self::data();
		$list = isset( $data['unused_list'] ) && is_array( $data['unused_list'] ) ? $data['unused_list'] : array();
		if ( empty( $list ) ) {
			echo '<p>' . esc_html__( 'All variables are in use (or scan not run).', '4wp-smart-link' ) . '</p>';
			return;
		}
		echo '<ul style="margin:0;padding:0;list-style:none;">';
		foreach ( $list as $row ) {
			self::render_variable_row( $row, false );
		}
		echo '</ul>';
	}

	/**
	 * Name + unique key (alias) + shortcode.
	 *
	 * @param array<string, mixed> $row   Row.
	 * @param bool                 $count Show usage count.
	 * @return void
	 */
	private static function render_variable_row( array $row, bool $count ): void {
		$title = isset( $row['title'] ) ? (string) $row['title'] : '';
		$slug  = isset( $row['slug'] ) ? (string) $row['slug'] : '';
		$edit  = isset( $row['edit'] ) ? (string) $row['edit'] : '';
		$n     = isset( $row['count'] ) ? (int) $row['count'] : 0;
		$alias = $slug !== '' ? $slug : '—';
		$sc    = $slug !== '' ? sprintf( '[forwp_variable slug="%s"]', $slug ) : '';

		echo '<li style="margin:0 0 10px;padding:8px 0;border-bottom:1px solid #f0f0f1;">';
		echo '<div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;flex-wrap:wrap;">';
		echo '<div style="min-width:0;flex:1;">';
		if ( $edit ) {
			echo '<a href="' . esc_url( $edit ) . '"><strong>' . esc_html( $title ) . '</strong></a>';
		} else {
			echo '<strong>' . esc_html( $title ) . '</strong>';
		}
		if ( $count ) {
			echo ' <span class="description">(' . esc_html( self::int_label( $n ) ) . ')</span>';
		}
		echo '<div class="description" style="margin-top:2px;">';
		echo esc_html__( 'Alias:', '4wp-smart-link' ) . ' <code>' . esc_html( $alias ) . '</code>';
		echo '</div>';
		echo '</div>';
		if ( $sc ) {
			echo '<div style="flex:0 1 220px;max-width:100%;">';
			printf(
				'<input type="text" readonly class="code" style="width:100%%;font-size:11px;" onfocus="this.select();" onclick="this.select();" value="%s" title="%s" />',
				esc_attr( $sc ),
				esc_attr__( 'Click to select shortcode', '4wp-smart-link' )
			);
			echo '</div>';
		}
		echo '</div></li>';
	}
}
