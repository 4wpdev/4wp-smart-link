<?php
/**
 * Resolve Smart Variable values by slug.
 *
 * @package ForWP\SmartLink
 */

namespace ForWP\SmartLink;

defined( 'ABSPATH' ) || exit;

/**
 * Lookup helpers for forwp_variable posts.
 */
final class Variable_Repository {

	/**
	 * @param string $slug       Variable post_name.
	 * @param int    $exclude_id Post ID to ignore.
	 * @return int Conflicting post ID or 0.
	 */
	public static function find_id_by_slug( string $slug, int $exclude_id = 0 ): int {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return 0;
		}

		$posts = get_posts(
			array(
				'post_type'              => Variable_Cpt::POST_TYPE,
				'name'                   => $slug,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => 1,
				'post__not_in'           => $exclude_id > 0 ? array( $exclude_id ) : array(),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'fields'                 => 'ids',
			)
		);

		if ( empty( $posts ) ) {
			return 0;
		}

		return (int) $posts[0];
	}

	/**
	 * @param string $slug Variable post_name.
	 * @return \WP_Post|null
	 */
	public static function get_by_slug( string $slug ): ?\WP_Post {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}

		$posts = get_posts(
			array(
				'post_type'              => Variable_Cpt::POST_TYPE,
				'name'                   => $slug,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $posts ) || ! $posts[0] instanceof \WP_Post ) {
			return null;
		}

		return $posts[0];
	}

	/**
	 * @param string $slug Variable post_name.
	 * @return string
	 */
	public static function get_value_by_slug( string $slug ): string {
		$post = self::get_by_slug( $slug );
		if ( ! $post ) {
			return '';
		}

		$value = get_post_meta( $post->ID, Variable_Cpt::META_VALUE, true );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * @return array<int, array{id:int,slug:string,title:string,value:string}>
	 */
	public static function list_published(): array {
		$posts = get_posts(
			array(
				'post_type'              => Variable_Cpt::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 200,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		$out = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$value = get_post_meta( $post->ID, Variable_Cpt::META_VALUE, true );
			$out[] = array(
				'id'    => (int) $post->ID,
				'slug'  => (string) $post->post_name,
				'title' => (string) $post->post_title,
				'value' => is_string( $value ) ? $value : '',
			);
		}

		return $out;
	}
}
