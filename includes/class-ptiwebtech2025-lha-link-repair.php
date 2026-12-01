<?php
/**
 * Link repair and replacement service.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link Repair class.
 *
 * Provides safe in-dashboard link editing, URL replacement, and unlinking
 * across WordPress post content while preserving Gutenberg block structures.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_Link_Repair {

	/**
	 * URL Normalizer instance.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_URL_Normalizer|null
	 */
	protected $url_normalizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param PTIWEBTECH2025_LHA_URL_Normalizer|null $url_normalizer Optional normalizer instance.
	 */
	public function __construct( $url_normalizer = null ) {
		$this->url_normalizer = $url_normalizer;
	}

	/**
	 * Validate that a replacement URL is safe (no javascript:, data:, or vbscript: schemes).
	 *
	 * @since  1.0.0
	 * @param  string $url Replacement URL candidate.
	 * @return bool True if safe and valid.
	 */
	public function is_safe_replacement_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return false;
		}

		// Reject ASCII control characters.
		if ( preg_match( '/[\x00-\x1F\x7F]/', $url ) ) {
			return false;
		}

		// Check explicit scheme if present.
		if ( preg_match( '/^\s*([a-zA-Z][a-zA-Z0-9+.-]*):/i', $url, $matches ) ) {
			$scheme = strtolower( $matches[1] );
			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				return false;
			}
			$sanitized = esc_url_raw( $url, array( 'http', 'https' ) );
			return ! empty( $sanitized );
		}

		// Allow protocol-relative or path-relative URLs without unsafe quotes/schemes.
		if ( 0 === strpos( $url, '/' ) || 0 === strpos( $url, './' ) || 0 === strpos( $url, '../' ) ) {
			return ( false === strpos( $url, '"' ) && false === strpos( $url, "'" ) );
		}

		return false;
	}

	/**
	 * Repair/Update a link in a specific post.
	 *
	 * @since  1.0.0
	 * @param  int    $post_id The post ID.
	 * @param  string $old_url The old URL to be replaced.
	 * @param  string $new_url The replacement URL.
	 * @param  array  $options Optional arguments (e.g. check_permissions, attribute).
	 * @return array  Result array with status, replacements_count, and message.
	 */
	public function repair_link_in_post( $post_id, $old_url, $new_url, $options = array() ) {
		$post_id = absint( $post_id );
		$old_url = trim( (string) $old_url );
		$new_url = trim( (string) $new_url );

		if ( empty( $post_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid post ID provided.', 'pti-link-health-auditor' ),
				'code'    => 'invalid_post_id',
			);
		}

		if ( '' === $old_url ) {
			return array(
				'success' => false,
				'message' => __( 'The old URL cannot be empty.', 'pti-link-health-auditor' ),
				'code'    => 'empty_old_url',
			);
		}

		if ( '' === $new_url ) {
			return array(
				'success' => false,
				'message' => __( 'The new URL cannot be empty. To remove the link, use the Unlink action.', 'pti-link-health-auditor' ),
				'code'    => 'empty_new_url',
			);
		}

		if ( ! $this->is_safe_replacement_url( $new_url ) ) {
			return array(
				'success' => false,
				'message' => __( 'The replacement URL must be a valid HTTP, HTTPS, or relative path URL.', 'pti-link-health-auditor' ),
				'code'    => 'invalid_new_url',
			);
		}

		// Verify user capability if requested (default: true).
		$check_perm = isset( $options['check_permissions'] ) ? (bool) $options['check_permissions'] : true;
		if ( $check_perm && ! current_user_can( 'edit_post', $post_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'You do not have permission to edit this post.', 'pti-link-health-auditor' ),
				'code'    => 'permission_denied',
			);
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return array(
				'success' => false,
				'message' => __( 'The requested post does not exist.', 'pti-link-health-auditor' ),
				'code'    => 'post_not_found',
			);
		}

		$original_content = $post->post_content;
		$replacement      = $this->replace_url_in_content( $original_content, $old_url, $new_url, $options );

		if ( 0 === $replacement['count'] ) {
			return array(
				'success'           => false,
				'message'           => __( 'No matching URL occurrences were found in the post content.', 'pti-link-health-auditor' ),
				'code'              => 'url_not_found',
				'replacements_made' => 0,
			);
		}

		// Update post content.
		$update_args = array(
			'ID'           => $post_id,
			'post_content' => $replacement['content'],
		);

		$update_result = wp_update_post( $update_args, true );

		if ( is_wp_error( $update_result ) ) {
			return array(
				'success' => false,
				'message' => $update_result->get_error_message(),
				'code'    => 'update_failed',
			);
		}

		return array(
			'success'           => true,
			'post_id'           => $post_id,
			'post_title'        => get_the_title( $post_id ),
			'old_url'           => $old_url,
			'new_url'           => $new_url,
			'replacements_made' => $replacement['count'],
			'message'           => sprintf(
				/* translators: 1: replacement count, 2: post title */
				__( 'Successfully replaced %1$d link occurrence(s) in "%2$s".', 'pti-link-health-auditor' ),
				$replacement['count'],
				get_the_title( $post_id )
			),
		);
	}

	/**
	 * Unlink (remove <a> tag while keeping text) in a specific post.
	 *
	 * @since  1.0.0
	 * @param  int    $post_id    The post ID.
	 * @param  string $target_url The URL of the links to unlink.
	 * @param  array  $options    Optional arguments.
	 * @return array  Result array with status, replacements_count, and message.
	 */
	public function unlink_url_in_post( $post_id, $target_url, $options = array() ) {
		$post_id    = absint( $post_id );
		$target_url = trim( (string) $target_url );

		if ( empty( $post_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid post ID provided.', 'pti-link-health-auditor' ),
				'code'    => 'invalid_post_id',
			);
		}

		if ( '' === $target_url ) {
			return array(
				'success' => false,
				'message' => __( 'The target URL cannot be empty.', 'pti-link-health-auditor' ),
				'code'    => 'empty_target_url',
			);
		}

		$check_perm = isset( $options['check_permissions'] ) ? (bool) $options['check_permissions'] : true;
		if ( $check_perm && ! current_user_can( 'edit_post', $post_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'You do not have permission to edit this post.', 'pti-link-health-auditor' ),
				'code'    => 'permission_denied',
			);
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return array(
				'success' => false,
				'message' => __( 'The requested post does not exist.', 'pti-link-health-auditor' ),
				'code'    => 'post_not_found',
			);
		}

		$original_content = $post->post_content;
		$unlinked         = $this->unlink_url_in_content( $original_content, $target_url, $options );

		if ( 0 === $unlinked['count'] ) {
			return array(
				'success'           => false,
				'message'           => __( 'No matching anchor links were found to unlink.', 'pti-link-health-auditor' ),
				'code'              => 'url_not_found',
				'replacements_made' => 0,
			);
		}

		$update_args = array(
			'ID'           => $post_id,
			'post_content' => $unlinked['content'],
		);

		$update_result = wp_update_post( $update_args, true );

		if ( is_wp_error( $update_result ) ) {
			return array(
				'success' => false,
				'message' => $update_result->get_error_message(),
				'code'    => 'update_failed',
			);
		}

		return array(
			'success'           => true,
			'post_id'           => $post_id,
			'post_title'        => get_the_title( $post_id ),
			'target_url'        => $target_url,
			'replacements_made' => $unlinked['count'],
			'message'           => sprintf(
				/* translators: 1: unlinked count, 2: post title */
				__( 'Successfully unlinked %1$d link(s) in "%2$s".', 'pti-link-health-auditor' ),
				$unlinked['count'],
				get_the_title( $post_id )
			),
		);
	}

	/**
	 * Bulk replace an old URL with a new URL across multiple posts.
	 *
	 * @since  1.0.0
	 * @param  string $old_url  The old URL to replace.
	 * @param  string $new_url  The replacement URL.
	 * @param  array  $post_ids Array of specific post IDs (or empty for auto-discovery).
	 * @param  array  $options  Optional arguments.
	 * @return array  Aggregated result summary.
	 */
	public function bulk_repair_url( $old_url, $new_url, array $post_ids = array(), $options = array() ) {
		$old_url = trim( (string) $old_url );
		$new_url = trim( (string) $new_url );

		if ( '' === $old_url || '' === $new_url ) {
			return array(
				'success' => false,
				'message' => __( 'Old and new URLs must not be empty.', 'pti-link-health-auditor' ),
			);
		}

		if ( ! $this->is_safe_replacement_url( $new_url ) ) {
			return array(
				'success' => false,
				'message' => __( 'The replacement URL must be a valid HTTP, HTTPS, or relative path URL.', 'pti-link-health-auditor' ),
			);
		}

		// If no specific post IDs provided, search database for posts containing the old URL.
		if ( empty( $post_ids ) ) {
			$post_ids = $this->find_posts_with_url( $old_url );
		}

		$post_ids = array_unique( array_filter( array_map( 'absint', $post_ids ) ) );

		if ( empty( $post_ids ) ) {
			return array(
				'success'            => true,
				'posts_updated'      => 0,
				'total_replacements' => 0,
				'details'            => array(),
				'message'            => __( 'No posts found containing this URL.', 'pti-link-health-auditor' ),
			);
		}

		$posts_updated      = 0;
		$total_replacements = 0;
		$details            = array();

		foreach ( $post_ids as $pid ) {
			$res             = $this->repair_link_in_post( $pid, $old_url, $new_url, $options );
			$details[ $pid ] = $res;
			if ( ! empty( $res['success'] ) ) {
				++$posts_updated;
				$total_replacements += isset( $res['replacements_made'] ) ? $res['replacements_made'] : 0;
			}
		}

		return array(
			'success'            => true,
			'posts_updated'      => $posts_updated,
			'total_replacements' => $total_replacements,
			'total_posts_target' => count( $post_ids ),
			'details'            => $details,
			'message'            => sprintf(
				/* translators: 1: total replacements count, 2: number of posts updated */
				__( 'Bulk repair completed: replaced %1$d link occurrence(s) across %2$d post(s).', 'pti-link-health-auditor' ),
				$total_replacements,
				$posts_updated
			),
		);
	}

	/**
	 * Bulk unlink a target URL across multiple posts.
	 *
	 * @since  1.0.0
	 * @param  string $target_url Target URL to unlink.
	 * @param  array  $post_ids   Array of specific post IDs.
	 * @param  array  $options    Optional arguments.
	 * @return array  Aggregated result summary.
	 */
	public function bulk_unlink_url( $target_url, array $post_ids = array(), $options = array() ) {
		$target_url = trim( (string) $target_url );

		if ( '' === $target_url ) {
			return array(
				'success' => false,
				'message' => __( 'Target URL cannot be empty.', 'pti-link-health-auditor' ),
			);
		}

		if ( empty( $post_ids ) ) {
			$post_ids = $this->find_posts_with_url( $target_url );
		}

		$post_ids = array_unique( array_filter( array_map( 'absint', $post_ids ) ) );

		if ( empty( $post_ids ) ) {
			return array(
				'success'            => true,
				'posts_updated'      => 0,
				'total_replacements' => 0,
				'details'            => array(),
				'message'            => __( 'No posts found containing this URL.', 'pti-link-health-auditor' ),
			);
		}

		$posts_updated      = 0;
		$total_replacements = 0;
		$details            = array();

		foreach ( $post_ids as $pid ) {
			$res             = $this->unlink_url_in_post( $pid, $target_url, $options );
			$details[ $pid ] = $res;
			if ( ! empty( $res['success'] ) ) {
				++$posts_updated;
				$total_replacements += isset( $res['replacements_made'] ) ? $res['replacements_made'] : 0;
			}
		}

		return array(
			'success'            => true,
			'posts_updated'      => $posts_updated,
			'total_replacements' => $total_replacements,
			'total_posts_target' => count( $post_ids ),
			'details'            => $details,
			'message'            => sprintf(
				/* translators: 1: total unlinked count, 2: number of posts updated */
				__( 'Bulk unlink completed: removed %1$d link(s) across %2$d post(s).', 'pti-link-health-auditor' ),
				$total_replacements,
				$posts_updated
			),
		);
	}

	/**
	 * Perform URL replacement within HTML and Gutenberg block content.
	 *
	 * Carefully replaces URL values within HTML attributes (href, src) and Gutenberg
	 * block comment attributes (JSON) while maintaining comment integrity.
	 *
	 * @since  1.0.0
	 * @param  string $content HTML and block content.
	 * @param  string $old_url Old URL string to replace.
	 * @param  string $new_url New URL string.
	 * @param  array  $options Optional arguments.
	 * @return array  Array with 'content' (string) and 'count' (int).
	 */
	public function replace_url_in_content( $content, $old_url, $new_url, $options = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Kept for public API signature compatibility.
		if ( ! is_string( $content ) || '' === $content || '' === $old_url || '' === $new_url ) {
			return array(
				'content' => $content,
				'count'   => 0,
			);
		}

		if ( ! $this->is_safe_replacement_url( $new_url ) ) {
			return array(
				'content' => $content,
				'count'   => 0,
			);
		}

		$count = 0;

		// Build variant forms of old_url to catch both raw, entity-encoded, and slashed variants.
		$variants = $this->get_url_variants( $old_url );

		foreach ( $variants as $variant ) {
			$escaped_variant = preg_quote( $variant, '/' );

			// 1. Replace inside HTML attributes: href="OLD", src="OLD", href=\"OLD\", href='OLD'.
			$attr_pattern = '/(\b(?:href|src)\s*=\s*(\\\\?[\'"]))(' . $escaped_variant . ')(\2)/i';

			$new_attr_url = ( 0 === strpos( $new_url, 'http' ) || 0 === strpos( $new_url, '//' ) )
				? esc_url_raw( $new_url, array( 'http', 'https' ) )
				: esc_attr( $new_url );

			// If original had &amp;, preserve entity encoding in HTML.
			if ( false !== strpos( $variant, '&amp;' ) ) {
				$new_attr_url = esc_attr( $new_url );
			}

			$replaced_content = preg_replace_callback(
				$attr_pattern,
				function ( $m ) use ( $new_attr_url, &$count ) {
					++$count;
					return $m[1] . $new_attr_url . $m[4];
				},
				$content
			);

			if ( null !== $replaced_content ) {
				$content = $replaced_content;
			}

			// 2. Replace inside Gutenberg block comments: <!-- wp:... {"url":"OLD"} --> or {\"url\":\"OLD\"}.
			$json_old_url     = trim( wp_json_encode( $variant ), '"' );
			$escaped_json_var = preg_quote( $json_old_url, '/' );
			$json_new_url     = trim( wp_json_encode( $new_url ), '"' );

			$json_pattern = '/(<!--\s*wp:[^{]*\{(?:(?!-->).)*?)(' . $escaped_json_var . ')((?:(?!-->).)*?-->)/s';

			$replaced_json = preg_replace_callback(
				$json_pattern,
				function ( $matches ) use ( $json_new_url, &$count ) {
					$updated_block = str_replace( $matches[2], $json_new_url, $matches[0], $json_replacements );
					if ( $json_replacements > 0 && 0 === $count ) {
						$count += $json_replacements;
					}
					return $updated_block;
				},
				$content
			);

			if ( null !== $replaced_json ) {
				$content = $replaced_json;
			}
		}

		return array(
			'content' => $content,
			'count'   => $count,
		);
	}

	/**
	 * Perform unlinking (strip <a> tag while keeping anchor content) in HTML.
	 *
	 * @since  1.0.0
	 * @param  string $content    HTML content.
	 * @param  string $target_url Target URL to unlink.
	 * @param  array  $options    Optional arguments.
	 * @return array  Array with 'content' and 'count'.
	 */
	public function unlink_url_in_content( $content, $target_url, $options = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Kept for public API signature compatibility.
		if ( ! is_string( $content ) || '' === $content || '' === $target_url ) {
			return array(
				'content' => $content,
				'count'   => 0,
			);
		}

		$count    = 0;
		$variants = $this->get_url_variants( $target_url );

		foreach ( $variants as $variant ) {
			$escaped_variant = preg_quote( $variant, '/' );

			// Matches <a ... href="TARGET" ...>Inner HTML</a>.
			// Handles both single/double quotes and escaped quotes in blocks.
			$pattern = '/<a\b(?:[^>]*?)\bhref\s*=\s*(?:\\\\?[\'"])' . $escaped_variant . '(?:\\\\?[\'"])(?:[^>]*)>(.*?)<\/a>/is';

			$replaced_content = preg_replace_callback(
				$pattern,
				function ( $m ) use ( &$count ) {
					++$count;
					// Return inner HTML/text without anchor tags.
					return $m[1];
				},
				$content
			);

			if ( null !== $replaced_content ) {
				$content = $replaced_content;
			}
		}

		return array(
			'content' => $content,
			'count'   => $count,
		);
	}

	/**
	 * Find post IDs containing a URL string in post_content.
	 *
	 * @since  1.0.0
	 * @param  string $url URL to search.
	 * @return array  Array of post IDs.
	 */
	public function find_posts_with_url( $url ) {
		global $wpdb;

		if ( empty( $url ) ) {
			return array();
		}

		$post_types = array( 'post', 'page' );
		if ( class_exists( 'PTIWEBTECH2025_LHA_Content_Discovery' ) ) {
			$discovery  = new PTIWEBTECH2025_LHA_Content_Discovery();
			$post_types = $discovery->get_supported_post_types();
		}

		if ( empty( $post_types ) ) {
			$post_types = array( 'post', 'page' );
		}

		$placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$like         = '%' . $wpdb->esc_like( $url ) . '%';
		$params       = array_merge( array( $wpdb->posts ), $post_types, array( $like ) );
		$sql          = "SELECT ID FROM %i WHERE post_status = 'publish' AND post_type IN ({$placeholders}) AND post_content LIKE %s"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic %s placeholders generated from array_fill.

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$post_ids = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );

		return ! empty( $post_ids ) ? array_map( 'absint', $post_ids ) : array();
	}

	/**
	 * Generate URL variants (raw, entity-encoded, decoded, trimmed slash).
	 *
	 * @since  1.0.0
	 * @param  string $url Base URL.
	 * @return array  Array of distinct URL strings to match.
	 */
	protected function get_url_variants( $url ) {
		$variants = array( $url );

		// Entity encoded version (e.g. &amp;).
		$entity_encoded = htmlentities( $url, ENT_QUOTES, 'UTF-8' );
		if ( $entity_encoded !== $url ) {
			$variants[] = $entity_encoded;
		}

		// Decoded version.
		$decoded = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );
		if ( $decoded !== $url ) {
			$variants[] = $decoded;
		}

		// Trailing slash toggled variant if path-like.
		if ( '/' === substr( $url, -1 ) ) {
			$variants[] = rtrim( $url, '/' );
		} else {
			$variants[] = $url . '/';
		}

		return array_unique( $variants );
	}
}
