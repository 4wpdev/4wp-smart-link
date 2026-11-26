<?php
/**
 * Internal CPT for Smart Variables (not public, not SEO).
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Registers forwp_variable as an admin/REST tool only.
 */
final class Variable_Cpt {

	public const POST_TYPE = 'forwp_variable';
	public const META_VALUE = 'forwp_variable_value';

	/**
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_post_type' ) );
		add_action( 'init', array( self::class, 'register_meta' ) );
		add_filter( 'wpseo_sitemap_exclude_post_type', array( self::class, 'exclude_from_yoast_sitemap' ), 10, 2 );
		add_filter( 'wp_sitemaps_post_types', array( self::class, 'exclude_from_core_sitemaps' ) );
		add_filter( 'rank_math/sitemap/exclude_post_type', array( self::class, 'exclude_from_rank_math' ), 10, 2 );
	}

	/**
	 * @return void
	 */
	public static function register_post_type(): void {
		if ( post_type_exists( self::POST_TYPE ) ) {
			return;
		}

		$labels = array(
			'name'               => __( '4WP Variables', '4wp-smart-link' ),
			'singular_name'      => __( 'Variable', '4wp-smart-link' ),
			'menu_name'          => __( '4WP Variables', '4wp-smart-link' ),
			'all_items'          => __( 'All Variables', '4wp-smart-link' ),
			'add_new'            => __( 'Add Variable', '4wp-smart-link' ),
			'add_new_item'       => __( 'Add Variable', '4wp-smart-link' ),
			'edit_item'          => __( 'Edit Variable', '4wp-smart-link' ),
			'new_item'           => __( 'New Variable', '4wp-smart-link' ),
			'search_items'       => __( 'Search Variables', '4wp-smart-link' ),
			'not_found'          => __( 'No variables found', '4wp-smart-link' ),
			'not_found_in_trash' => __( 'No variables found in Trash', '4wp-smart-link' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'description'         => __( 'Internal Smart Variables. Not a public content type.', '4wp-smart-link' ),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => true,
				'rest_base'           => 'forwp-variables',
				'menu_icon'           => 'dashicons-editor-code',
				'menu_position'       => 58,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'revisions' ),
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => true,
				'delete_with_user'    => false,
			)
		);
	}

	/**
	 * @return void
	 */
	public static function register_meta(): void {
		register_post_meta(
			self::POST_TYPE,
			self::META_VALUE,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => true,
				'auth_callback'     => static function (): bool {
					return current_user_can( 'edit_posts' );
				},
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
	}

	/**
	 * @param bool   $exclude   Whether to exclude.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function exclude_from_yoast_sitemap( $exclude, $post_type ) {
		if ( self::POST_TYPE === $post_type ) {
			return true;
		}
		return (bool) $exclude;
	}

	/**
	 * @param array<string, \WP_Post_Type> $post_types Post types.
	 * @return array<string, \WP_Post_Type>
	 */
	public static function exclude_from_core_sitemaps( $post_types ) {
		if ( ! is_array( $post_types ) ) {
			return $post_types;
		}
		unset( $post_types[ self::POST_TYPE ] );
		return $post_types;
	}

	/**
	 * @param bool   $exclude   Whether to exclude.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function exclude_from_rank_math( $exclude, $post_type ) {
		if ( self::POST_TYPE === $post_type ) {
			return true;
		}
		return (bool) $exclude;
	}
}
