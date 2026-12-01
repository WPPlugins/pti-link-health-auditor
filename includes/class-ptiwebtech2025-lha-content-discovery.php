<?php
/**
 * Content discovery service.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content Discovery class.
 *
 * Responsible for querying published WordPress posts and pages in bounded batches.
 * Excludes drafts, private posts, scheduled posts, revisions, and trashed content.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_Content_Discovery {

	/**
	 * Default batch size for content queries.
	 *
	 * @since 1.0.0
	 * @var   int
	 */
	const DEFAULT_BATCH_SIZE = 50;

	/**
	 * Maximum batch size allowed in a single query to prevent memory exhaustion.
	 *
	 * @since 1.0.0
	 * @var   int
	 */
	const MAX_BATCH_SIZE = 200;

	/**
	 * Retrieve supported post types for link discovery.
	 *
	 * Initial version supports published posts and pages.
	 * Filterable for future extensions with custom post types.
	 *
	 * @since  1.0.0
	 * @return array Array of post type slugs.
	 */
	public function get_supported_post_types() {
		$defaults = array( 'post', 'page' );

		/**
		 * Filters the supported post types for content discovery.
		 *
		 * @since 1.0.0
		 * @param array $defaults Array of post types (default: ['post', 'page']).
		 */
		$filtered = apply_filters( 'ptiwebtech2025_lha_supported_post_types', $defaults );

		if ( ! is_array( $filtered ) ) {
			return $defaults;
		}

		// Ensure valid string post types.
		return array_values( array_filter( array_map( 'sanitize_key', $filtered ) ) );
	}

	/**
	 * Discover published WordPress content in bounded batches.
	 *
	 * Strictly queries published content and excludes drafts, revisions, private,
	 * scheduled, and trashed content.
	 *
	 * @since  1.0.0
	 * @param  array $args Optional query arguments (batch_size, page, post_types).
	 * @return array Structured array with 'posts' and 'pagination'.
	 */
	public function discover_content( $args = array() ) {
		$batch_size = isset( $args['batch_size'] ) ? absint( $args['batch_size'] ) : self::DEFAULT_BATCH_SIZE;
		if ( $batch_size <= 0 ) {
			$batch_size = self::DEFAULT_BATCH_SIZE;
		}
		if ( $batch_size > self::MAX_BATCH_SIZE ) {
			$batch_size = self::MAX_BATCH_SIZE;
		}

		$page = isset( $args['page'] ) ? absint( $args['page'] ) : 1;
		if ( $page <= 0 ) {
			$page = 1;
		}

		$post_types = isset( $args['post_types'] ) && is_array( $args['post_types'] )
			? array_values( array_filter( array_map( 'sanitize_key', $args['post_types'] ) ) )
			: $this->get_supported_post_types();

		if ( empty( $post_types ) ) {
			$post_types = array( 'post', 'page' );
		}

		$query_args = array(
			'post_type'              => $post_types,
			'post_status'            => 'publish', // Strictly published only; excludes drafts, private, trash, etc.
			'posts_per_page'         => $batch_size,
			'paged'                  => $page,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'suppress_filters'       => false,
			'no_found_rows'          => false, // Needed to calculate total pages and has_more.
			'update_post_meta_cache' => false, // Memory optimization.
			'update_post_term_cache' => false, // Memory optimization.
		);

		$query = new WP_Query( $query_args );

		$structured_posts = array();

		if ( $query->have_posts() ) {
			foreach ( $query->posts as $post ) {
				$permalink = get_permalink( $post );
				$edit_url  = get_edit_post_link( $post->ID, 'raw' );

				$structured_posts[] = array(
					'id'        => (int) $post->ID,
					'post_type' => (string) $post->post_type,
					'title'     => get_the_title( $post ),
					'permalink' => is_string( $permalink ) ? $permalink : '',
					'content'   => (string) $post->post_content,
					'edit_url'  => is_string( $edit_url ) ? $edit_url : '',
				);
			}
		}

		$total_posts = (int) $query->found_posts;
		$total_pages = (int) $query->max_num_pages;
		$has_more    = ( $page < $total_pages );

		return array(
			'posts'      => $structured_posts,
			'pagination' => array(
				'current_page' => $page,
				'batch_size'   => $batch_size,
				'total_posts'  => $total_posts,
				'total_pages'  => $total_pages,
				'has_more'     => $has_more,
				'next_page'    => $has_more ? ( $page + 1 ) : null,
			),
		);
	}

	/**
	 * Get total count of eligible published posts.
	 *
	 * @since  1.0.0
	 * @param  array|null $post_types Optional post types. Defaults to supported post types.
	 * @return int Total number of published posts eligible for discovery.
	 */
	public function get_total_eligible_posts( $post_types = null ) {
		if ( empty( $post_types ) || ! is_array( $post_types ) ) {
			$post_types = $this->get_supported_post_types();
		}

		$query_args = array(
			'post_type'              => $post_types,
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		$query = new WP_Query( $query_args );

		return (int) $query->found_posts;
	}
}
