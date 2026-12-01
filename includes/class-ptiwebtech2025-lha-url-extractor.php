<?php
/**
 * URL extraction service.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * URL Extractor class.
 *
 * Extracts URLs from HTML content including anchor hrefs, image srcs, and srcset candidates.
 * Uses native DOMDocument parser with safe regex fallback.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_URL_Extractor {

	/**
	 * Extract all URL references from HTML content.
	 *
	 * @since  1.0.0
	 * @param  string $content     HTML content to parse (e.g. post_content).
	 * @param  array  $source_data Source metadata (ID, title, permalink, post_type, edit_url).
	 * @return array Array of structured extracted URL references.
	 */
	public function extract_urls( $content, $source_data = array() ) {
		$extracted = array();

		if ( ! is_string( $content ) || '' === trim( $content ) ) {
			return $extracted;
		}

		// Normalize slashed quotes common in block attributes and imported content.
		$content = wp_unslash( $content );

		// Normalize default source data keys.
		$source = wp_parse_args(
			$source_data,
			array(
				'source_post_id'   => 0,
				'source_post_type' => 'post',
				'source_title'     => '',
				'source_permalink' => '',
				'edit_url'         => '',
			)
		);

		// Prefer DOMDocument parser if available; otherwise use safe fallback.
		if ( class_exists( 'DOMDocument' ) && extension_loaded( 'dom' ) ) {
			$extracted = $this->extract_with_dom( $content, $source );
		} else {
			$extracted = $this->extract_with_fallback( $content, $source );
		}

		return $extracted;
	}

	/**
	 * Clean an extracted raw attribute URL string.
	 *
	 * Strips escaped slashes, surrounding quotes, and whitespace.
	 *
	 * @since  1.0.0
	 * @param  string $url Raw extracted URL attribute.
	 * @return string Cleaned URL.
	 */
	public function clean_extracted_url( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}

		$cleaned = trim( wp_unslash( $url ) );
		// Strip leading/trailing single or double quotes and backslashes.
		$cleaned = trim( $cleaned, " \t\n\r\0\x0B\"'\\" );

		return $cleaned;
	}

	/**
	 * Parse HTML using native DOMDocument and DOMXPath.
	 *
	 * @since  1.0.0
	 * @param  string $content HTML content.
	 * @param  array  $source  Source metadata.
	 * @return array Array of extracted references.
	 */
	protected function extract_with_dom( $content, array $source ) {
		$results = array();

		// Suppress libxml warnings for malformed HTML.
		$internal_errors = libxml_use_internal_errors( true );
		$doc             = new DOMDocument();

		// Encode content with UTF-8 wrapper to preserve multibyte characters and prevent parser entity corruption.
		$html_wrapper = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $content . '</body></html>';

		// Load HTML safely without network access.
		$flags  = defined( 'LIBXML_NONET' ) ? LIBXML_NONET : 0;
		$loaded = $doc->loadHTML( $html_wrapper, $flags );

		if ( ! $loaded ) {
			libxml_clear_errors();
			libxml_use_internal_errors( $internal_errors );
			return $this->extract_with_fallback( $content, $source );
		}

		$xpath = new DOMXPath( $doc );

		// 1. Extract <a> elements with href attribute.
		$anchors = $xpath->query( '//a[@href]' );
		if ( $anchors ) {
			foreach ( $anchors as $anchor ) {
				$href = $this->clean_extracted_url( $anchor->getAttribute( 'href' ) );
				if ( '' === $href ) {
					continue;
				}

				// Extract anchor text content and trim whitespace.
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMNode native property.
				$anchor_text = trim( $anchor->textContent );

				// If text content is empty, check if an inner <img> has an alt attribute.
				if ( '' === $anchor_text ) {
					$inner_imgs = $anchor->getElementsByTagName( 'img' );
					if ( $inner_imgs->length > 0 ) {
						$alt = trim( $inner_imgs->item( 0 )->getAttribute( 'alt' ) );
						if ( '' !== $alt ) {
							$anchor_text = '[' . $alt . ']';
						}
					}
				}

				$results[] = $this->build_reference_item(
					$href,
					'anchor',
					'href',
					$anchor_text,
					$doc->saveHTML( $anchor ),
					$source
				);
			}
		}

		// 2. Extract <img> elements (src and srcset).
		$images = $xpath->query( '//img' );
		if ( $images ) {
			foreach ( $images as $img ) {
				$src         = $this->clean_extracted_url( $img->getAttribute( 'src' ) );
				$srcset      = trim( $img->getAttribute( 'srcset' ) );
				$alt         = trim( $img->getAttribute( 'alt' ) );
				$tag_snippet = $doc->saveHTML( $img );

				if ( '' !== $src ) {
					$results[] = $this->build_reference_item(
						$src,
						'image',
						'src',
						$alt ? $alt : '',
						$tag_snippet,
						$source
					);
				}

				if ( '' !== $srcset ) {
					$srcset_urls = $this->parse_srcset( $srcset );
					foreach ( $srcset_urls as $candidate ) {
						$cand_url = $this->clean_extracted_url( $candidate['url'] );
						if ( '' !== $cand_url ) {
							$results[] = $this->build_reference_item(
								$cand_url,
								'srcset',
								'srcset',
								$candidate['descriptor'] ? $candidate['descriptor'] : $alt,
								$tag_snippet,
								$source
							);
						}
					}
				}
			}
		}

		// 3. Extract <source> elements (used inside <picture> tags for responsive images).
		$sources = $xpath->query( '//picture//source[@srcset]' );
		if ( $sources ) {
			foreach ( $sources as $src_node ) {
				$srcset      = trim( $src_node->getAttribute( 'srcset' ) );
				$tag_snippet = $doc->saveHTML( $src_node );

				if ( '' !== $srcset ) {
					$srcset_urls = $this->parse_srcset( $srcset );
					foreach ( $srcset_urls as $candidate ) {
						$cand_url = $this->clean_extracted_url( $candidate['url'] );
						if ( '' !== $cand_url ) {
							$results[] = $this->build_reference_item(
								$cand_url,
								'srcset',
								'srcset',
								$candidate['descriptor'] ? $candidate['descriptor'] : '',
								$tag_snippet,
								$source
							);
						}
					}
				}
			}
		}

		libxml_clear_errors();
		libxml_use_internal_errors( $internal_errors );

		return $results;
	}

	/**
	 * Fallback parser using regex when DOMDocument cannot be used.
	 *
	 * @since  1.0.0
	 * @param  string $content HTML content.
	 * @param  array  $source  Source metadata.
	 * @return array Array of extracted references.
	 */
	protected function extract_with_fallback( $content, array $source ) {
		$results = array();

		// 1. Match anchor tags: <a ... href="..." ...>anchor text</a>.
		if ( preg_match_all( '/<a\s+[^>]*?href\s*=\s*([\'"])(.*?)\1[^>]*>(.*?)<\/a>/is', $content, $a_matches, PREG_SET_ORDER ) ) {
			foreach ( $a_matches as $match ) {
				$href = $this->clean_extracted_url( $match[2] );
				if ( '' === $href ) {
					continue;
				}

				$raw_text    = wp_strip_all_tags( $match[3] );
				$anchor_text = trim( $raw_text );

				$results[] = $this->build_reference_item(
					$href,
					'anchor',
					'href',
					$anchor_text,
					$match[0],
					$source
				);
			}
		}

		// 2. Match img tags: <img ... />.
		if ( preg_match_all( '/<img\s+[^>]*?>/is', $content, $img_matches ) ) {
			foreach ( $img_matches[0] as $img_tag ) {
				// Extract src attribute.
				if ( preg_match( '/\bsrc\s*=\s*([\'"])(.*?)\1/is', $img_tag, $src_m ) ) {
					$src = $this->clean_extracted_url( $src_m[2] );
					if ( '' !== $src ) {
						$alt = '';
						if ( preg_match( '/\balt\s*=\s*([\'"])(.*?)\1/is', $img_tag, $alt_m ) ) {
							$alt = trim( $alt_m[2] );
						}

						$results[] = $this->build_reference_item(
							$src,
							'image',
							'src',
							$alt,
							$img_tag,
							$source
						);
					}
				}

				// Extract srcset attribute.
				if ( preg_match( '/\bsrcset\s*=\s*([\'"])(.*?)\1/is', $img_tag, $srcset_m ) ) {
					$srcset = trim( $srcset_m[2] );
					if ( '' !== $srcset ) {
						$srcset_urls = $this->parse_srcset( $srcset );
						foreach ( $srcset_urls as $candidate ) {
							$cand_url = $this->clean_extracted_url( $candidate['url'] );
							if ( '' !== $cand_url ) {
								$results[] = $this->build_reference_item(
									$cand_url,
									'srcset',
									'srcset',
									$candidate['descriptor'],
									$img_tag,
									$source
								);
							}
						}
					}
				}
			}
		}

		return $results;
	}

	/**
	 * Parse srcset string according to HTML5 specification.
	 *
	 * A srcset value consists of one or more image candidates separated by commas.
	 * Each candidate has a URL followed by an optional width (e.g. 300w) or pixel density (e.g. 2x) descriptor.
	 *
	 * @since  1.0.0
	 * @param  string $srcset The raw srcset attribute value.
	 * @return array Array of candidates with 'url' and 'descriptor'.
	 */
	public function parse_srcset( $srcset ) {
		$candidates = array();

		if ( ! is_string( $srcset ) || '' === trim( $srcset ) ) {
			return $candidates;
		}

		// Split on commas that separate candidate entries.
		$raw_candidates = explode( ',', $srcset );

		foreach ( $raw_candidates as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}

			// Split by whitespace: first token is URL candidate, optional second is descriptor.
			$parts = preg_split( '/\s+/', $entry, 2 );
			if ( ! empty( $parts[0] ) ) {
				$candidate_url = trim( $parts[0] );
				$descriptor    = isset( $parts[1] ) ? trim( $parts[1] ) : '';

				$candidates[] = array(
					'url'        => $candidate_url,
					'descriptor' => $descriptor,
				);
			}
		}

		return $candidates;
	}

	/**
	 * Construct a standardized reference array.
	 *
	 * @since  1.0.0
	 * @param  string $url         Extracted URL string.
	 * @param  string $type        Type of reference ('anchor', 'image', 'srcset').
	 * @param  string $attribute   Attribute name ('href', 'src', 'srcset').
	 * @param  string $anchor_text Anchor or descriptive text.
	 * @param  string $raw_element Snippet of HTML element.
	 * @param  array  $source      Source metadata.
	 * @return array
	 */
	protected function build_reference_item( $url, $type, $attribute, $anchor_text, $raw_element, array $source ) {
		// Truncate raw element snippet if excessively long for clean memory footprint.
		$clean_snippet = is_string( $raw_element ) ? trim( $raw_element ) : '';
		if ( strlen( $clean_snippet ) > 300 ) {
			$clean_snippet = substr( $clean_snippet, 0, 300 ) . '...';
		}

		return array(
			'source_post_id'   => isset( $source['source_post_id'] ) ? (int) $source['source_post_id'] : 0,
			'source_post_type' => isset( $source['source_post_type'] ) ? (string) $source['source_post_type'] : 'post',
			'source_title'     => isset( $source['source_title'] ) ? (string) $source['source_title'] : '',
			'source_permalink' => isset( $source['source_permalink'] ) ? (string) $source['source_permalink'] : '',
			'edit_url'         => isset( $source['edit_url'] ) ? (string) $source['edit_url'] : '',
			'original_url'     => $url,
			'url_type'         => $type,
			'attribute'        => $attribute,
			'anchor_text'      => is_string( $anchor_text ) ? $anchor_text : '',
			'context_snippet'  => $clean_snippet,
		);
	}
}
