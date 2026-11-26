<?php
/**
 * Variables Settings — scan + short how-to.
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Settings submenu under 4WP Variables CPT.
 */
final class Variable_Settings {

	public const PAGE_SLUG = 'forwp-variable-settings';

	/**
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ), 20 );
		add_action( 'admin_menu', array( self::class, 'reorder_menu' ), 99 );
		add_filter( 'parent_file', array( self::class, 'filter_parent_file' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * @return void
	 */
	public static function register_menu(): void {
		$parent = 'edit.php?post_type=' . Variable_Cpt::POST_TYPE;

		$dash_hook = add_submenu_page(
			$parent,
			__( 'Dashboard', '4wp-smart-link' ),
			__( 'Dashboard', '4wp-smart-link' ),
			'edit_posts',
			Variable_Dashboard::PAGE_SLUG,
			array( Variable_Dashboard::class, 'render' )
		);

		if ( is_string( $dash_hook ) ) {
			add_action( 'load-' . $dash_hook, array( Variable_Dashboard::class, 'on_load' ) );
		}

		add_submenu_page(
			$parent,
			__( '4WP Variables Settings', '4wp-smart-link' ),
			__( 'Settings', '4wp-smart-link' ),
			'manage_options',
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
	}

	/**
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( false === strpos( $hook, self::PAGE_SLUG ) && false === strpos( $hook, Variable_Dashboard::PAGE_SLUG ) ) {
			return;
		}

		wp_register_script( 'forwp-variable-scan', false, array(), FORWP_SMART_LINK_VERSION, true );
		wp_enqueue_script( 'forwp-variable-scan' );
		wp_localize_script(
			'forwp-variable-scan',
			'forwpVariableScan',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'action'        => Variable_Usage::SCAN_ACTION,
				'nonce'         => wp_create_nonce( Variable_Usage::SCAN_ACTION ),
				'dashboardUrl'  => self::get_dashboard_url(),
				'i18n'          => array(
					'running'  => __( 'Scanning…', '4wp-smart-link' ),
					'done'     => __( 'Scan completed.', '4wp-smart-link' ),
					'error'    => __( 'Scan failed. Try again.', '4wp-smart-link' ),
					'openDash' => __( 'Open Dashboard', '4wp-smart-link' ),
					'lastScan' => __( 'Last scan:', '4wp-smart-link' ),
					'run'      => __( 'Run usage scan', '4wp-smart-link' ),
				),
			)
		);

		$js = <<<'JS'
(function () {
	function bind(btn) {
		if (!btn || btn.dataset.forwpBound === '1') return;
		btn.dataset.forwpBound = '1';
		var status = document.getElementById('forwp-variable-scan-status');
		var lastEl = document.getElementById('forwp-variable-last-scan');
		var cfg = window.forwpVariableScan || {};

		btn.addEventListener('click', function (e) {
			e.preventDefault();
			if (btn.disabled) return;
			btn.disabled = true;
			btn.classList.add('is-busy');
			var prev = btn.textContent;
			btn.textContent = (cfg.i18n && cfg.i18n.running) || 'Scanning…';
			if (status) {
				status.style.display = 'block';
				status.className = 'notice notice-info inline';
				status.innerHTML = '<p>' + ((cfg.i18n && cfg.i18n.running) || 'Scanning…') + '</p>';
			}

			var body = new FormData();
			body.append('action', cfg.action || 'forwp_variable_scan');
			body.append('nonce', cfg.nonce || '');

			fetch(cfg.ajaxUrl || ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			})
				.then(function (r) { return r.json(); })
				.then(function (json) {
					btn.disabled = false;
					btn.classList.remove('is-busy');
					btn.textContent = (cfg.i18n && cfg.i18n.run) || prev;
					if (!json || !json.success) {
						var msg = (json && json.data && json.data.message) || ((cfg.i18n && cfg.i18n.error) || 'Error');
						if (status) {
							status.className = 'notice notice-error inline';
							status.innerHTML = '<p>' + msg + '</p>';
						}
						return;
					}
					var d = json.data || {};
					var dash = d.dashboard_url || cfg.dashboardUrl || '';
					var html = '<p><strong>' + ((cfg.i18n && cfg.i18n.done) || 'Done') + '</strong>';
					if (typeof d.variables !== 'undefined') {
						html += ' — variables: ' + d.variables + ', placements: ' + (d.placements || 0);
					}
					if (dash) {
						html += ' <a href="' + dash + '">' + ((cfg.i18n && cfg.i18n.openDash) || 'Dashboard') + '</a>';
					}
					html += '</p>';
					if (status) {
						status.className = 'notice notice-success inline';
						status.innerHTML = html;
					}
					if (lastEl && d.last_scan_label) {
						lastEl.textContent = ((cfg.i18n && cfg.i18n.lastScan) || 'Last scan:') + ' ' + d.last_scan_label;
					}
				})
				.catch(function () {
					btn.disabled = false;
					btn.classList.remove('is-busy');
					btn.textContent = (cfg.i18n && cfg.i18n.run) || prev;
					if (status) {
						status.className = 'notice notice-error inline';
						status.innerHTML = '<p>' + ((cfg.i18n && cfg.i18n.error) || 'Error') + '</p>';
					}
				});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		bind(document.getElementById('forwp-variable-scan-btn'));
	});
})();
JS;
		wp_add_inline_script( 'forwp-variable-scan', $js );
	}

	/**
	 * Dashboard first in submenu.
	 *
	 * @return void
	 */
	public static function reorder_menu(): void {
		global $submenu;

		$parent = 'edit.php?post_type=' . Variable_Cpt::POST_TYPE;
		if ( empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
			return;
		}

		$dashboard = null;
		$rest      = array();
		foreach ( $submenu[ $parent ] as $item ) {
			if ( isset( $item[2] ) && Variable_Dashboard::PAGE_SLUG === $item[2] ) {
				$dashboard = $item;
				continue;
			}
			$rest[] = $item;
		}
		if ( $dashboard ) {
			$submenu[ $parent ] = array_merge( array( $dashboard ), $rest );
		}
	}

	/**
	 * @param string $parent_file Parent.
	 * @return string
	 */
	public static function filter_parent_file( $parent_file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( Variable_Dashboard::PAGE_SLUG === $page || self::PAGE_SLUG === $page ) {
			return 'edit.php?post_type=' . Variable_Cpt::POST_TYPE;
		}
		return $parent_file;
	}

	/**
	 * @return string
	 */
	public static function get_settings_url(): string {
		return admin_url( 'edit.php?post_type=' . rawurlencode( Variable_Cpt::POST_TYPE ) . '&page=' . self::PAGE_SLUG );
	}

	/**
	 * @return string
	 */
	public static function get_dashboard_url(): string {
		return admin_url( 'edit.php?post_type=' . rawurlencode( Variable_Cpt::POST_TYPE ) . '&page=' . Variable_Dashboard::PAGE_SLUG );
	}

	/**
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', '4wp-smart-link' ) );
		}

		$last       = (int) get_option( Variable_Usage::OPTION_LAST_SCAN, 0 );
		$last_label = $last ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last ) : '';

		echo '<div class="wrap forwp-variable-settings">';
		echo '<h1 class="forwp-variable-settings__heading" style="display:flex;align-items:center;gap:10px;">';
		echo '<span class="dashicons dashicons-editor-code" style="font-size:28px;width:28px;height:28px;line-height:28px;" aria-hidden="true"></span>';
		echo '<span>' . esc_html__( '4WP Variables — Settings', '4wp-smart-link' ) . '</span>';
		echo '</h1>';

		echo '<div class="card" style="max-width:720px;padding:16px 20px;margin-top:16px;">';
		echo '<h2 style="margin-top:0;">' . esc_html__( 'Usage scan', '4wp-smart-link' ) . '</h2>';
		echo '<p>' . esc_html__( 'Scans pages and posts in all languages (WPML / Polylang), including Elementor (_elementor_data), for 4WP Variable blocks and [forwp_variable] shortcodes.', '4wp-smart-link' ) . '</p>';

		echo '<p class="description" id="forwp-variable-last-scan">';
		if ( $last_label ) {
			echo esc_html(
				sprintf(
					/* translators: %s: datetime */
					__( 'Last scan: %s', '4wp-smart-link' ),
					$last_label
				)
			);
		} else {
			echo esc_html__( 'No scan has been run yet.', '4wp-smart-link' );
		}
		echo '</p>';

		echo '<p style="margin-top:12px;">';
		echo '<button type="button" class="button button-primary" id="forwp-variable-scan-btn">' . esc_html__( 'Run usage scan', '4wp-smart-link' ) . '</button>';
		echo '</p>';
		echo '<div id="forwp-variable-scan-status" class="notice inline" style="display:none;margin:12px 0 0;"></div>';
		echo '</div>';

		echo '<div class="card" style="max-width:720px;padding:16px 20px;margin-top:16px;">';
		echo '<h2 style="margin-top:0;">' . esc_html__( 'Quick guide', '4wp-smart-link' ) . '</h2>';
		echo '<ol>';
		echo '<li>' . esc_html__( 'Create a variable: Name, Unique key, Value (4WP Variables → Add Variable).', '4wp-smart-link' ) . '</li>';
		echo '<li>' . esc_html__( 'Gutenberg: insert the “4WP Variable” block and search for the variable.', '4wp-smart-link' ) . '</li>';
		echo '<li>' . esc_html__( 'Elementor: use the “4WP Variable” widget, or shortcode [forwp_variable slug="your-key"].', '4wp-smart-link' ) . '</li>';
		echo '<li>' . esc_html__( 'Change the Value once — it updates everywhere that variable is used.', '4wp-smart-link' ) . '</li>';
		echo '<li>' . esc_html__( 'Multilingual: works with WPML and Polylang. Use the same Unique key on each language page (or translate the Variable CPT). Scan counts every language.', '4wp-smart-link' ) . '</li>';
		echo '<li>' . esc_html__( 'Run a usage scan, then check Dashboard for reused / unused variables.', '4wp-smart-link' ) . '</li>';
		echo '</ol>';
		echo '<p><code>[forwp_variable slug="year-founded"]</code></p>';
		echo '</div>';

		echo '</div>';
	}
}
