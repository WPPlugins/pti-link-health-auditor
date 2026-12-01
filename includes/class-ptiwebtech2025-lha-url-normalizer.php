<?php
/**
 * URL normalization and deduplication service.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * URL Normalizer class.
 *
 * Normalizes extracted URLs for comparison and deduplication while preserving
 * original URLs and full source-reference context.
 *
 * Comparison Key Policy:
 * 1. Scheme and Host are normalized to lowercase (RFC 3986 section 3.2.2).
 * 2. Default HTTP/HTTPS ports (80 for http, 443 for https) are omitted.
 * 3. Paths are preserved verbatim, preserving exact case sensitivity and trailing slashes.
 * 4. Query strings are preserved intact to avoid altering semantic meaning or routing.
 * 5. Fragments (#anchors) are removed from comparison keys because HTTP requests to servers
 *    target the document resource regardless of client-side anchor jumps. The original fragment
 *    is strictly preserved in `original_url` and each source reference.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_URL_Normalizer {

	/**
	 * Non-web URL schemes that are ignored for HTTP link discovery.
	 *
	 * @since 1.0.0
	 * @var   array
	 */
	protected $ignored_schemes = array(
		'mailto',
		'tel',
		'javascript',
		'data',
		'callto',
		'sms',
		'skype',
		'whatsapp',
		'tg',
		'ftp',
		'file',
		'blob',
	);

	/**
	 * Normalize a URL and produce a comparison key.
	 *
	 * @since  1.0.0
	 * @param  string $raw_url  The URL string found in content.
	 * @param  string $base_url Optional source permalink used for relative resolution.
	 * @return array Structured normalization result.
	 */
	public function normalize_url( $raw_url, $base_url = '' ) {
		$original = is_string( $raw_url ) ? $raw_url : '';
		$trimmed  = trim( wp_unslash( $original ) );
		$trimmed  = trim( $trimmed, " \t\n\r\0\x0B\"'\\" );

		$result = array(
			'original_url'   => $original,
			'normalized_url' => '',
			'comparison_key' => '',
			'is_valid'       => false,
			'is_web_url'     => false,
			'scheme'         => '',
			'status'         => 'invalid',
			'error_message'  => '',
			'has_fragment'   => false,
			'fragment'       => '',
		);

		// Handle empty or whitespace-only URL.
		if ( '' === $trimmed || '#' === $trimmed ) {
			$result['status']        = 'empty';
			$result['error_message'] = __( 'Empty or placeholder URL.', 'pti-link-health-auditor' );
			return $result;
		}

		// Handle on-page fragment-only anchor (e.g. #top, #section-1).
		if ( 0 === strpos( $trimmed, '#' ) ) {
			$result['has_fragment']  = true;
			$result['fragment']      = substr( $trimmed, 1 );
			$result['status']        = 'fragment_only';
			$result['error_message'] = __( 'Fragment-only anchor on page (non-HTTP target).', 'pti-link-health-auditor' );
			return $result;
		}

		// Check for non-web schemes (e.g. mailto:user@domain.com, tel:+1234567, javascript:void(0)).
		if ( preg_match( '/^([a-zA-Z][a-zA-Z0-9+.-]*):/i', $trimmed, $scheme_matches ) ) {
			$found_scheme = strtolower( $scheme_matches[1] );
			if ( in_array( $found_scheme, $this->ignored_schemes, true ) ) {
				$result['scheme']        = $found_scheme;
				$result['status']        = 'unsupported_scheme';
				$result['error_message'] = sprintf(
					/* translators: %s: scheme name */
					__( 'Non-web scheme "%s" ignored for HTTP discovery.', 'pti-link-health-auditor' ),
					$found_scheme
				);
				return $result;
			}
		}

		// Resolve relative, root-relative, and protocol-relative URLs.
		$resolved_url = $this->resolve_relative_url( $trimmed, $base_url );

		// Parse resolved URL using WordPress native wp_parse_url().
		$parsed = wp_parse_url( $resolved_url );

		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) ) {
			$result['status']        = 'invalid';
			$result['error_message'] = __( 'Could not parse URL into valid web host structure.', 'pti-link-health-auditor' );
			return $result;
		}

		$scheme = ! empty( $parsed['scheme'] ) ? strtolower( $parsed['scheme'] ) : 'http';

		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			$result['scheme']        = $scheme;
			$result['status']        = 'unsupported_scheme';
			$result['error_message'] = sprintf(
				/* translators: %s: scheme name */
				__( 'Unsupported scheme "%s". Only HTTP and HTTPS are valid for web link checking.', 'pti-link-health-auditor' ),
				$scheme
			);
			return $result;
		}

		$has_fragment = ! empty( $parsed['fragment'] );
		$fragment     = $has_fragment ? $parsed['fragment'] : '';

		// Rebuild normalized URL.
		$normalized_url = $this->build_url_from_parts( $parsed, true );

		// Rebuild comparison key (strips fragment per policy, lowercases scheme/host).
		$comparison_key = $this->build_url_from_parts( $parsed, false );

		$result['normalized_url'] = $normalized_url;
		$result['comparison_key'] = $comparison_key;
		$result['is_valid']       = true;
		$result['is_web_url']     = true;
		$result['scheme']         = $scheme;
		$result['status']         = 'valid';
		$result['has_fragment']   = $has_fragment;
		$result['fragment']       = $fragment;

		return $result;
	}

	/**
	 * Resolve relative, root-relative, or protocol-relative URLs against a base URL.
	 *
	 * @since  1.0.0
	 * @param  string $url      The target URL or path.
	 * @param  string $base_url The base URL (typically the source post permalink).
	 * @return string Fully-qualified resolved URL or original URL if resolution is not possible.
	 */
	public function resolve_relative_url( $url, $base_url = '' ) {
		$url = trim( $url );

		// Already an absolute HTTP/HTTPS URL.
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}

		// Determine base scheme and authority.
		$base_parsed = array();
		if ( ! empty( $base_url ) ) {
			$base_parsed = wp_parse_url( $base_url );
		}

		// Fallback to home_url() if base_url is empty or invalid.
		if ( empty( $base_parsed['host'] ) ) {
			$site_url    = function_exists( 'home_url' ) ? home_url() : '';
			$base_parsed = wp_parse_url( $site_url );
		}

		$base_scheme = ! empty( $base_parsed['scheme'] ) ? $base_parsed['scheme'] : 'https';

		// Protocol-relative URL (e.g. //cdn.example.com/image.png).
		if ( 0 === strpos( $url, '//' ) ) {
			return $base_scheme . ':' . $url;
		}

		if ( empty( $base_parsed['host'] ) ) {
			return $url;
		}

		$base_host = $base_parsed['host'];
		$base_port = ! empty( $base_parsed['port'] ) ? ':' . $base_parsed['port'] : '';
		$root      = $base_scheme . '://' . $base_host . $base_port;

		// Extract any query string or fragment from the relative URL candidate.
		$query    = '';
		$fragment = '';
		$path     = $url;

		$hash_pos = strpos( $path, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $path, $hash_pos );
			$path     = substr( $path, 0, $hash_pos );
		}

		$q_pos = strpos( $path, '?' );
		if ( false !== $q_pos ) {
			$query = substr( $path, $q_pos );
			$path  = substr( $path, 0, $q_pos );
		}

		// Root-relative URL (e.g. /about or /images/banner.jpg).
		if ( 0 === strpos( $path, '/' ) ) {
			$normalized_path = $this->normalize_path_segments( $path );
			return $root . $normalized_path . $query . $fragment;
		}

		// Document-relative URL (e.g. page-2.html, ./sub, or ../other).
		$base_path = ! empty( $base_parsed['path'] ) ? $base_parsed['path'] : '/';

		// If base path ends with a slash, it's a directory; otherwise, get directory name.
		if ( '/' === substr( $base_path, -1 ) ) {
			$dir = $base_path;
		} else {
			$dir = dirname( $base_path );
			if ( '.' === $dir || '\\' === $dir ) {
				$dir = '/';
			}
			if ( '/' !== substr( $dir, -1 ) ) {
				$dir .= '/';
			}
		}

		$combined_path   = $dir . $path;
		$normalized_path = $this->normalize_path_segments( $combined_path );

		return $root . $normalized_path . $query . $fragment;
	}

	/**
	 * Normalize path segments resolving '.' and '..' according to RFC 3986 section 5.2.4.
	 *
	 * @since  1.0.0
	 * @param  string $path Path string.
	 * @return string Normalized path with preserved trailing slash if originally present.
	 */
	protected function normalize_path_segments( $path ) {
		$has_trailing_slash = ( '/' === substr( $path, -1 ) );
		$segments           = explode( '/', $path );
		$resolved           = array();

		foreach ( $segments as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				if ( '' === $segment && empty( $resolved ) ) {
					$resolved[] = '';
				}
				continue;
			}

			if ( '..' === $segment ) {
				if ( count( $resolved ) > 1 ) {
					array_pop( $resolved );
				}
			} else {
				$resolved[] = $segment;
			}
		}

		$normalized = '/' . ltrim( implode( '/', $resolved ), '/' );

		if ( $has_trailing_slash && '/' !== substr( $normalized, -1 ) ) {
			$normalized .= '/';
		}

		return $normalized;
	}

	/**
	 * Build URL string from parsed components with normalization policy.
	 *
	 * @since  1.0.0
	 * @param  array $parsed           Parsed URL components.
	 * @param  bool  $include_fragment Whether to include the fragment identifier.
	 * @return string
	 */
	protected function build_url_from_parts( array $parsed, $include_fragment = true ) {
		$scheme = ! empty( $parsed['scheme'] ) ? strtolower( $parsed['scheme'] ) : 'http';
		$host   = ! empty( $parsed['host'] ) ? strtolower( $parsed['host'] ) : '';

		$port = '';
		if ( ! empty( $parsed['port'] ) ) {
			// Strip standard default ports.
			if ( ( 'http' === $scheme && 80 !== (int) $parsed['port'] ) ||
				( 'https' === $scheme && 443 !== (int) $parsed['port'] ) ) {
				$port = ':' . $parsed['port'];
			}
		}

		$userinfo = '';
		if ( ! empty( $parsed['user'] ) ) {
			$userinfo = $parsed['user'];
			if ( ! empty( $parsed['pass'] ) ) {
				$userinfo .= ':' . $parsed['pass'];
			}
			$userinfo .= '@';
		}

		$path = ! empty( $parsed['path'] ) ? $parsed['path'] : '/';

		$query = '';
		if ( isset( $parsed['query'] ) && '' !== $parsed['query'] ) {
			$query = '?' . $parsed['query'];
		}

		$fragment = '';
		if ( $include_fragment && isset( $parsed['fragment'] ) && '' !== $parsed['fragment'] ) {
			$fragment = '#' . $parsed['fragment'];
		}

		return $scheme . '://' . $userinfo . $host . $port . $path . $query . $fragment;
	}

	/**
	 * Deduplicate extracted references into a unique inventory while preserving all source references.
	 *
	 * @since  1.0.0
	 * @param  array $extracted_items Array of reference items from PTIWEBTECH2025_LHA_URL_Extractor.
	 * @return array Structured data containing unique_urls, references, and summary stats.
	 */
	public function deduplicate_urls( array $extracted_items ) {
		$unique_urls       = array();
		$annotated_items   = array();
		$unnormalized_urls = array();
		$valid_web_count   = 0;

		foreach ( $extracted_items as $item ) {
			$base_url  = ! empty( $item['source_permalink'] ) ? $item['source_permalink'] : '';
			$norm_data = $this->normalize_url( $item['original_url'], $base_url );

			$merged_item       = array_merge( $item, $norm_data );
			$annotated_items[] = $merged_item;

			// If URL cannot be normalized or is unsupported, record in unnormalized/skipped.
			if ( ! $norm_data['is_valid'] || ! $norm_data['is_web_url'] ) {
				$unnormalized_urls[] = $merged_item;
				continue;
			}

			++$valid_web_count;
			$key = $norm_data['comparison_key'];

			if ( ! isset( $unique_urls[ $key ] ) ) {
				$unique_urls[ $key ] = array(
					'comparison_key'       => $key,
					'normalized_url'       => $norm_data['normalized_url'],
					'is_valid'             => true,
					'is_web_url'           => true,
					'scheme'               => $norm_data['scheme'],
					'occurrences_count'    => 0,
					'distinct_posts_count' => 0,
					'url_types'            => array(),
					'source_posts'         => array(),
					'references'           => array(),
				);
			}

			++$unique_urls[ $key ]['occurrences_count'];

			if ( ! in_array( $item['url_type'], $unique_urls[ $key ]['url_types'], true ) ) {
				$unique_urls[ $key ]['url_types'][] = $item['url_type'];
			}

			// Track distinct source posts.
			$post_id = ! empty( $item['source_post_id'] ) ? (int) $item['source_post_id'] : 0;
			if ( ! isset( $unique_urls[ $key ]['source_posts'][ $post_id ] ) ) {
				$unique_urls[ $key ]['source_posts'][ $post_id ] = array(
					'post_id'   => $post_id,
					'post_type' => ! empty( $item['source_post_type'] ) ? $item['source_post_type'] : '',
					'title'     => ! empty( $item['source_title'] ) ? $item['source_title'] : '',
					'permalink' => ! empty( $item['source_permalink'] ) ? $item['source_permalink'] : '',
					'edit_url'  => ! empty( $item['edit_url'] ) ? $item['edit_url'] : '',
				);
			}

			// Keep full source reference record without loss.
			$unique_urls[ $key ]['references'][] = $merged_item;
		}

		// Finalize distinct posts count and reset source_posts keys to index array.
		foreach ( $unique_urls as $key => $data ) {
			$unique_urls[ $key ]['distinct_posts_count'] = count( $data['source_posts'] );
			$unique_urls[ $key ]['source_posts']         = array_values( $data['source_posts'] );
		}

		return array(
			'unique_urls'  => $unique_urls,
			'references'   => $annotated_items,
			'unnormalized' => $unnormalized_urls,
			'summary'      => array(
				'total_references'        => count( $annotated_items ),
				'total_valid_web'         => $valid_web_count,
				'total_unique_urls'       => count( $unique_urls ),
				'total_unnormalized_urls' => count( $unnormalized_urls ),
			),
		);
	}
}
