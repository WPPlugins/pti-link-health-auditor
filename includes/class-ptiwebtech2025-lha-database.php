<?php
/**
 * Database Persistence Service.
 *
 * Handles creation and CRUD operations for the persistent
 * PTI Link Health Auditor database tables:
 * - {prefix}ptiwebtech2025_lha_links (unique URLs and HTTP status)
 * - {prefix}ptiwebtech2025_lha_references (source post occurrences)
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database manager class.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_Database {

	/**
	 * Option name for last scan timestamp.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	const LAST_SCAN_OPTION = 'ptiwebtech2025_lha_last_scan_time';

	/**
	 * Option name for scan state.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	const SCAN_STATE_OPTION = 'ptiwebtech2025_lha_scan_state';

	/**
	 * Table name for unique URLs.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected $links_table;

	/**
	 * Table name for source references.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected $references_table;

	/**
	 * URL normalizer instance.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_URL_Normalizer|null
	 */
	protected $url_normalizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param PTIWEBTECH2025_LHA_URL_Normalizer|null $url_normalizer Normalizer instance.
	 */
	public function __construct( $url_normalizer = null ) {
		global $wpdb;
		$this->links_table      = $wpdb->prefix . 'ptiwebtech2025_lha_links';
		$this->references_table = $wpdb->prefix . 'ptiwebtech2025_lha_references';
		$this->url_normalizer   = $url_normalizer;
	}

	/**
	 * Get the links table name.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public function get_links_table() {
		return $this->links_table;
	}

	/**
	 * Get the references table name.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public function get_references_table() {
		return $this->references_table;
	}

	/**
	 * Create or upgrade custom database tables using dbDelta.
	 *
	 * @since  1.0.0
	 * @return bool True on success.
	 */
	public function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql_links = "CREATE TABLE {$this->links_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			comparison_key varchar(255) NOT NULL,
			url text NOT NULL,
			normalized_url text NOT NULL,
			element_types varchar(100) NOT NULL DEFAULT 'anchor',
			http_status varchar(50) NOT NULL DEFAULT 'unchecked',
			http_code smallint(5) DEFAULT NULL,
			status_message varchar(255) DEFAULT NULL,
			redirect_url text DEFAULT NULL,
			redirect_hops tinyint(3) unsigned DEFAULT 0,
			response_time int(10) unsigned DEFAULT NULL,
			occurrences_count int(10) unsigned NOT NULL DEFAULT 1,
			posts_count int(10) unsigned NOT NULL DEFAULT 1,
			is_broken tinyint(1) NOT NULL DEFAULT 0,
			is_redirect tinyint(1) NOT NULL DEFAULT 0,
			is_repaired tinyint(1) NOT NULL DEFAULT 0,
			is_unlinked tinyint(1) NOT NULL DEFAULT 0,
			last_checked datetime DEFAULT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY comparison_key (comparison_key(191)),
			KEY http_status (http_status),
			KEY is_broken (is_broken),
			KEY is_redirect (is_redirect),
			KEY last_checked (last_checked)
		) {$charset_collate};";

		$sql_refs = "CREATE TABLE {$this->references_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			link_id bigint(20) unsigned NOT NULL,
			source_post_id bigint(20) unsigned NOT NULL,
			source_post_type varchar(50) NOT NULL DEFAULT 'post',
			source_title text DEFAULT NULL,
			source_permalink text DEFAULT NULL,
			edit_url text DEFAULT NULL,
			element_type varchar(50) NOT NULL DEFAULT 'anchor',
			raw_url text NOT NULL,
			normalized_url text NOT NULL,
			anchor_text text DEFAULT NULL,
			tag_html text DEFAULT NULL,
			is_repaired tinyint(1) NOT NULL DEFAULT 0,
			is_unlinked tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY link_id (link_id),
			KEY source_post_id (source_post_id),
			KEY element_type (element_type),
			KEY is_repaired (is_repaired),
			KEY is_unlinked (is_unlinked)
		) {$charset_collate};";

		dbDelta( $sql_links );
		dbDelta( $sql_refs );

		return $this->tables_exist();
	}

	/**
	 * Check if the custom tables exist in the database.
	 *
	 * @since  1.0.0
	 * @return bool True if both tables exist.
	 */
	public function tables_exist() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$links_exist = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $this->links_table )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$refs_exist = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $this->references_table )
		);

		return ( $links_exist === $this->links_table && $refs_exist === $this->references_table );
	}

	/**
	 * Drop custom tables (called on plugin uninstall).
	 *
	 * @since 1.0.0
	 */
	public function drop_tables() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $this->references_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $this->links_table ) );
	}

	/**
	 * Truncate/Clear all stored links and references.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public function clear_all() {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $this->references_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $this->links_table ) );

		// Reset scan state option as well.
		delete_option( self::SCAN_STATE_OPTION );

		return true;
	}

	/**
	 * Persist URL discovery results (unique inventory and source references).
	 *
	 * @since  1.0.0
	 * @param  array $discovery_data Results structured from PTIWEBTECH2025_LHA_Plugin::discover_urls.
	 * @return array Counts of inserted/updated links and references.
	 */
	public function save_discovery_data( array $discovery_data ) {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			$this->create_tables();
		}

		$unique_urls = isset( $discovery_data['unique_urls'] ) ? $discovery_data['unique_urls'] : array();
		$references  = isset( $discovery_data['references'] ) ? $discovery_data['references'] : array();

		$saved_links = 0;
		$saved_refs  = 0;

		// Map comparison_key => link_id.
		$link_id_map = array();

		// 1. Insert or update unique links.
		foreach ( $unique_urls as $item ) {
			$comp_key = isset( $item['comparison_key'] ) ? $item['comparison_key'] : '';
			$norm_url = isset( $item['normalized_url'] ) ? $item['normalized_url'] : $comp_key;
			$url      = isset( $item['url'] ) ? $item['url'] : $norm_url;

			if ( empty( $comp_key ) || empty( $url ) ) {
				continue;
			}

			$raw_types = isset( $item['url_types'] ) ? $item['url_types'] : ( isset( $item['types'] ) ? $item['types'] : array( 'anchor' ) );
			$types     = is_array( $raw_types ) ? implode( ',', array_unique( $raw_types ) ) : (string) $raw_types;
			$occ       = isset( $item['occurrences_count'] ) ? absint( $item['occurrences_count'] ) : ( isset( $item['occurrences'] ) ? absint( $item['occurrences'] ) : 1 );
			$posts     = isset( $item['distinct_posts_count'] ) ? absint( $item['distinct_posts_count'] ) : ( isset( $item['posts_count'] ) ? absint( $item['posts_count'] ) : 1 );

			// Check if link already exists in DB.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing_id = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE comparison_key = %s LIMIT 1',
					$this->links_table,
					$comp_key
				)
			);

			if ( $existing_id ) {
				$link_id = (int) $existing_id;
				// Update counts and types without wiping existing verification status.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$this->links_table,
					array(
						'url'               => $url,
						'normalized_url'    => $norm_url,
						'element_types'     => $types,
						'occurrences_count' => $occ,
						'posts_count'       => $posts,
						'updated_at'        => current_time( 'mysql' ),
					),
					array( 'id' => $link_id ),
					array( '%s', '%s', '%s', '%d', '%d', '%s' ),
					array( '%d' )
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$inserted = $wpdb->insert(
					$this->links_table,
					array(
						'comparison_key'    => $comp_key,
						'url'               => $url,
						'normalized_url'    => $norm_url,
						'element_types'     => $types,
						'occurrences_count' => $occ,
						'posts_count'       => $posts,
						'http_status'       => 'unchecked',
						'created_at'        => current_time( 'mysql' ),
						'updated_at'        => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
				);

				if ( false !== $inserted ) {
					$link_id = (int) $wpdb->insert_id;
					++$saved_links;
				} else {
					continue;
				}
			}

			$link_id_map[ $comp_key ] = $link_id;
		}

		// 2. Insert or update references.
		foreach ( $references as $ref ) {
			$comp_key = isset( $ref['comparison_key'] ) ? $ref['comparison_key'] : '';
			$link_id  = isset( $link_id_map[ $comp_key ] ) ? $link_id_map[ $comp_key ] : 0;

			if ( ! $link_id && ! empty( $comp_key ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$link_id = (int) $wpdb->get_var(
					$wpdb->prepare(
						'SELECT id FROM %i WHERE comparison_key = %s LIMIT 1',
						$this->links_table,
						$comp_key
					)
				);
			}

			if ( ! $link_id ) {
				continue;
			}

			$post_id   = isset( $ref['source_post_id'] ) ? absint( $ref['source_post_id'] ) : 0;
			$elem_type = isset( $ref['url_type'] ) ? sanitize_text_field( $ref['url_type'] ) : ( isset( $ref['type'] ) ? sanitize_text_field( $ref['type'] ) : 'anchor' );
			$raw_url   = isset( $ref['original_url'] ) ? $ref['original_url'] : ( isset( $ref['raw_url'] ) ? $ref['raw_url'] : ( isset( $ref['url'] ) ? $ref['url'] : '' ) );
			$norm_url  = isset( $ref['normalized_url'] ) ? $ref['normalized_url'] : $raw_url;
			$tag_html  = isset( $ref['context_snippet'] ) ? $ref['context_snippet'] : ( isset( $ref['tag_html'] ) ? $ref['tag_html'] : '' );

			// Check if this reference already exists for this post and element.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing_ref_id = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE link_id = %d AND source_post_id = %d AND element_type = %s AND raw_url = %s LIMIT 1',
					$this->references_table,
					$link_id,
					$post_id,
					$elem_type,
					$raw_url
				)
			);

			if ( ! $existing_ref_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->insert(
					$this->references_table,
					array(
						'link_id'          => $link_id,
						'source_post_id'   => $post_id,
						'source_post_type' => isset( $ref['source_post_type'] ) ? sanitize_key( $ref['source_post_type'] ) : 'post',
						'source_title'     => isset( $ref['source_title'] ) ? $ref['source_title'] : '',
						'source_permalink' => isset( $ref['source_permalink'] ) ? $ref['source_permalink'] : '',
						'edit_url'         => isset( $ref['edit_url'] ) ? $ref['edit_url'] : '',
						'element_type'     => $elem_type,
						'raw_url'          => $raw_url,
						'normalized_url'   => $norm_url,
						'anchor_text'      => isset( $ref['anchor_text'] ) ? $ref['anchor_text'] : '',
						'tag_html'         => $tag_html,
						'created_at'       => current_time( 'mysql' ),
						'updated_at'       => current_time( 'mysql' ),
					),
					array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
				);
				++$saved_refs;
			}
		}

		// Update last scan timestamp in options.
		update_option( self::LAST_SCAN_OPTION, current_time( 'mysql' ) );

		return array(
			'saved_links'      => $saved_links,
			'saved_references' => $saved_refs,
		);
	}

	/**
	 * Update verification status for a single URL or comparison key.
	 *
	 * @since  1.0.0
	 * @param  string $url_or_key Comparison key or URL string.
	 * @param  array  $verify_res Structured verification output from PTIWEBTECH2025_LHA_Link_Verifier.
	 * @return bool True if updated.
	 */
	public function update_link_verification( $url_or_key, array $verify_res ) {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			return false;
		}

		$http_code   = isset( $verify_res['http_code'] ) ? (int) $verify_res['http_code'] : ( isset( $verify_res['status_code'] ) ? (int) $verify_res['status_code'] : null );
		$http_status = isset( $verify_res['status_group'] ) ? sanitize_key( $verify_res['status_group'] ) : ( isset( $verify_res['status'] ) ? sanitize_key( $verify_res['status'] ) : 'unchecked' );
		$status_msg  = isset( $verify_res['status_text'] ) ? sanitize_text_field( $verify_res['status_text'] ) : ( isset( $verify_res['message'] ) ? sanitize_text_field( $verify_res['message'] ) : '' );
		$is_broken   = ! empty( $verify_res['is_broken'] ) ? 1 : 0;
		$is_redirect = ! empty( $verify_res['is_redirect'] ) ? 1 : 0;
		$dest_url    = isset( $verify_res['redirect_url'] ) ? esc_url_raw( $verify_res['redirect_url'] ) : ( isset( $verify_res['destination_url'] ) ? esc_url_raw( $verify_res['destination_url'] ) : null );
		$hops        = isset( $verify_res['redirect_count'] ) ? absint( $verify_res['redirect_count'] ) : ( isset( $verify_res['redirect_hops'] ) ? absint( $verify_res['redirect_hops'] ) : 0 );
		$latency     = isset( $verify_res['response_time_ms'] ) ? absint( $verify_res['response_time_ms'] ) : null;

		$update_data = array(
			'http_status'    => $http_status,
			'http_code'      => $http_code,
			'status_message' => $status_msg,
			'redirect_url'   => $dest_url,
			'redirect_hops'  => $hops,
			'response_time'  => $latency,
			'is_broken'      => $is_broken,
			'is_redirect'    => $is_redirect,
			'last_checked'   => current_time( 'mysql' ),
			'updated_at'     => current_time( 'mysql' ),
		);

		$formats = array( '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' );

		// Try matching by comparison_key first, then by URL or normalized_url.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$this->links_table,
			$update_data,
			array( 'comparison_key' => $url_or_key ),
			$formats,
			array( '%s' )
		);

		if ( false === $updated || 0 === $updated ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$this->links_table,
				$update_data,
				array( 'url' => $url_or_key ),
				$formats,
				array( '%s' )
			);
		}

		if ( false === $updated || 0 === $updated ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$this->links_table,
				$update_data,
				array( 'normalized_url' => $url_or_key ),
				$formats,
				array( '%s' )
			);
		}

		return ( false !== $updated && $updated > 0 );
	}

	/**
	 * Update verification status for a batch of URLs.
	 *
	 * @since  1.0.0
	 * @param  array $batch_results Map of comparison_key/url => verification result.
	 * @return int Number of updated records.
	 */
	public function update_batch_verifications( array $batch_results ) {
		$count = 0;
		foreach ( $batch_results as $key => $res ) {
			if ( is_array( $res ) ) {
				if ( $this->update_link_verification( $key, $res ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * Sync link database after a link repair operation.
	 *
	 * @since  1.0.0
	 * @param  int    $post_id The updated post ID.
	 * @param  string $old_url Old URL replaced.
	 * @param  string $new_url New replacement URL.
	 * @param  string $scope   'single' or 'bulk'.
	 * @return bool True on success.
	 */
	public function sync_repaired_link( $post_id, $old_url, $new_url, $scope = 'single' ) {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			return false;
		}

		$now = current_time( 'mysql' );

		if ( 'bulk' === $scope ) {
			// Update all references matching raw_url or normalized_url.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET raw_url = %s, normalized_url = %s, is_repaired = 1, updated_at = %s WHERE raw_url = %s OR normalized_url = %s',
					$this->references_table,
					$new_url,
					$new_url,
					$now,
					$old_url,
					$old_url
				)
			);

			// Update links table.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET url = %s, normalized_url = %s, is_repaired = 1, is_broken = 0, is_redirect = 0, http_status = 'unchecked', updated_at = %s WHERE url = %s OR normalized_url = %s OR comparison_key = %s",
					$this->links_table,
					$new_url,
					$new_url,
					$now,
					$old_url,
					$old_url,
					$old_url
				)
			);
		} else {
			// Single post reference repair.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET raw_url = %s, normalized_url = %s, is_repaired = 1, updated_at = %s WHERE source_post_id = %d AND (raw_url = %s OR normalized_url = %s)',
					$this->references_table,
					$new_url,
					$new_url,
					$now,
					$post_id,
					$old_url,
					$old_url
				)
			);

			// Check if any other un-repaired occurrences of old_url exist.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$remaining = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE (raw_url = %s OR normalized_url = %s) AND is_repaired = 0 AND is_unlinked = 0',
					$this->references_table,
					$old_url,
					$old_url
				)
			);

			if ( 0 === $remaining ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE %i SET url = %s, normalized_url = %s, is_repaired = 1, is_broken = 0, is_redirect = 0, http_status = 'unchecked', updated_at = %s WHERE url = %s OR normalized_url = %s OR comparison_key = %s",
						$this->links_table,
						$new_url,
						$new_url,
						$now,
						$old_url,
						$old_url,
						$old_url
					)
				);
			}
		}

		return true;
	}

	/**
	 * Sync link database after an unlink operation.
	 *
	 * @since  1.0.0
	 * @param  int    $post_id    The post ID unlinked.
	 * @param  string $target_url Target URL stripped.
	 * @param  string $scope      'single' or 'bulk'.
	 * @return bool True on success.
	 */
	public function sync_unlinked_url( $post_id, $target_url, $scope = 'single' ) {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			return false;
		}

		$now = current_time( 'mysql' );

		if ( 'bulk' === $scope ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET is_unlinked = 1, updated_at = %s WHERE raw_url = %s OR normalized_url = %s',
					$this->references_table,
					$now,
					$target_url,
					$target_url
				)
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET is_unlinked = 1, is_broken = 0, is_redirect = 0, updated_at = %s WHERE url = %s OR normalized_url = %s OR comparison_key = %s',
					$this->links_table,
					$now,
					$target_url,
					$target_url,
					$target_url
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET is_unlinked = 1, updated_at = %s WHERE source_post_id = %d AND (raw_url = %s OR normalized_url = %s)',
					$this->references_table,
					$now,
					$post_id,
					$target_url,
					$target_url
				)
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$remaining = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE (raw_url = %s OR normalized_url = %s) AND is_unlinked = 0',
					$this->references_table,
					$target_url,
					$target_url
				)
			);

			if ( 0 === $remaining ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						'UPDATE %i SET is_unlinked = 1, is_broken = 0, updated_at = %s WHERE url = %s OR normalized_url = %s OR comparison_key = %s',
						$this->links_table,
						$now,
						$target_url,
						$target_url,
						$target_url
					)
				);
			}
		}

		return true;
	}

	/**
	 * Get aggregated summary metrics directly from the database.
	 *
	 * @since  1.0.0
	 * @return array Structured metrics.
	 */
	public function get_summary() {
		global $wpdb;

		$default_summary = array(
			'posts_processed'         => 0,
			'total_references'        => 0,
			'total_unique_urls'       => 0,
			'total_unnormalized_urls' => 0,
			'total_valid_web'         => 0,
			'working'                 => 0,
			'broken'                  => 0,
			'redirect'                => 0,
			'warning'                 => 0,
			'unchecked'               => 0,
			'last_scan_time'          => get_option( self::LAST_SCAN_OPTION, null ),
		);

		if ( ! $this->tables_exist() ) {
			return $default_summary;
		}

		// Count processed posts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts_count = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(DISTINCT source_post_id) FROM %i', $this->references_table )
		);

		// Count references.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$refs_count = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE is_unlinked = 0', $this->references_table )
		);

		// Count unique links.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unique_count = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE is_unlinked = 0', $this->links_table )
		);

		// Status breakdown.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$working_count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE http_status = 'working' AND is_unlinked = 0", $this->links_table )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$broken_count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE (is_broken = 1 OR http_status = 'broken') AND is_unlinked = 0", $this->links_table )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$redirect_count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE (is_redirect = 1 OR http_status = 'redirect') AND is_unlinked = 0", $this->links_table )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$warning_count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE http_status = 'warning' AND is_unlinked = 0", $this->links_table )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unchecked_count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE http_status = 'unchecked' AND is_unlinked = 0", $this->links_table )
		);

		return array(
			'posts_processed'         => $posts_count,
			'total_references'        => $refs_count,
			'total_unique_urls'       => $unique_count,
			'total_unnormalized_urls' => 0,
			'total_valid_web'         => $unique_count,
			'working'                 => $working_count,
			'broken'                  => $broken_count,
			'redirect'                => $redirect_count,
			'warning'                 => $warning_count,
			'unchecked'               => $unchecked_count,
			'last_scan_time'          => get_option( self::LAST_SCAN_OPTION, null ),
		);
	}

	/**
	 * Retrieve unique URLs inventory matching the contract of PTIWEBTECH2025_LHA_Plugin::discover_urls.
	 *
	 * @since  1.0.0
	 * @param  array $args Query arguments (status, search, limit, offset).
	 * @return array List of unique URL items with source post references.
	 */
	public function get_unique_urls( array $args = array() ) {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			return array();
		}

		$status = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : '';
		$search = isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '';
		$limit  = isset( $args['limit'] ) ? absint( $args['limit'] ) : 0;
		$offset = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;
		$like   = ! empty( $search ) ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		if ( $limit > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT l.* FROM %i l
					WHERE l.is_unlinked = 0
					AND ( %s = '' OR ( %s = 'broken' AND ( l.is_broken = 1 OR l.http_status = 'broken' ) ) OR ( %s = 'redirect' AND ( l.is_redirect = 1 OR l.http_status = 'redirect' ) ) OR ( %s NOT IN ( '', 'broken', 'redirect' ) AND l.http_status = %s ) )
					AND ( %s = '' OR l.url LIKE %s OR l.comparison_key LIKE %s )
					ORDER BY l.occurrences_count DESC
					LIMIT %d OFFSET %d",
					$this->links_table,
					$status,
					$status,
					$status,
					$status,
					$status,
					$search,
					$like,
					$like,
					$limit,
					$offset
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT l.* FROM %i l
					WHERE l.is_unlinked = 0
					AND ( %s = '' OR ( %s = 'broken' AND ( l.is_broken = 1 OR l.http_status = 'broken' ) ) OR ( %s = 'redirect' AND ( l.is_redirect = 1 OR l.http_status = 'redirect' ) ) OR ( %s NOT IN ( '', 'broken', 'redirect' ) AND l.http_status = %s ) )
					AND ( %s = '' OR l.url LIKE %s OR l.comparison_key LIKE %s )
					ORDER BY l.occurrences_count DESC",
					$this->links_table,
					$status,
					$status,
					$status,
					$status,
					$status,
					$search,
					$like,
					$like
				),
				ARRAY_A
			);
		}

		if ( empty( $rows ) ) {
			return array();
		}

		// Fetch source posts for each link using prepared IN placeholders.
		$link_ids = array_values( array_filter( array_map( 'absint', wp_list_pluck( $rows, 'id' ) ) ) );
		$ref_map  = array();

		if ( ! empty( $link_ids ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $link_ids ), '%d' ) );
			$ref_params   = array_merge( array( $this->references_table ), $link_ids );
			$ref_sql      = "SELECT r.link_id, r.source_post_id, r.source_title, r.source_permalink, r.edit_url, r.element_type, r.is_repaired, r.is_unlinked FROM %i r WHERE r.is_unlinked = 0 AND r.link_id IN ({$placeholders})";

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$ref_rows = $wpdb->get_results( $wpdb->prepare( $ref_sql, $ref_params ), ARRAY_A );

			foreach ( $ref_rows as $rr ) {
				$lid = (int) $rr['link_id'];
				$pid = (int) $rr['source_post_id'];
				if ( ! isset( $ref_map[ $lid ] ) ) {
					$ref_map[ $lid ] = array();
				}
				if ( ! isset( $ref_map[ $lid ][ $pid ] ) ) {
					$ref_map[ $lid ][ $pid ] = array(
						'id'        => $pid,
						'post_id'   => $pid,
						'title'     => $rr['source_title'],
						'permalink' => $rr['source_permalink'],
						'edit_url'  => $rr['edit_url'],
						'types'     => array(),
					);
				}
				if ( ! in_array( $rr['element_type'], $ref_map[ $lid ][ $pid ]['types'], true ) ) {
					$ref_map[ $lid ][ $pid ]['types'][] = $rr['element_type'];
				}
			}
		}

		$result = array();
		foreach ( $rows as $row ) {
			$lid          = (int) $row['id'];
			$source_posts = isset( $ref_map[ $lid ] ) ? array_values( $ref_map[ $lid ] ) : array();
			$url_val      = $row['url'];
			$is_web       = ( 0 === strpos( $url_val, 'http://' ) || 0 === strpos( $url_val, 'https://' ) || 0 === strpos( $url_val, '//' ) );
			$types_arr    = explode( ',', $row['element_types'] );

			$result[] = array(
				'comparison_key'       => $row['comparison_key'],
				'url'                  => $url_val,
				'normalized_url'       => $row['normalized_url'],
				'types'                => $types_arr,
				'url_types'            => $types_arr,
				'occurrences'          => (int) $row['occurrences_count'],
				'occurrences_count'    => (int) $row['occurrences_count'],
				'posts_count'          => (int) $row['posts_count'],
				'distinct_posts_count' => (int) $row['posts_count'],
				'is_valid'             => true,
				'is_web_url'           => $is_web,
				'source_posts'         => $source_posts,
				'http_status'          => $row['http_status'],
				'http_code'            => $row['http_code'] ? (int) $row['http_code'] : null,
				'status_message'       => $row['status_message'],
				'redirect_url'         => $row['redirect_url'],
				'redirect_hops'        => (int) $row['redirect_hops'],
				'response_time'        => $row['response_time'] ? (int) $row['response_time'] : null,
				'is_broken'            => (bool) $row['is_broken'],
				'is_redirect'          => (bool) $row['is_redirect'],
				'is_repaired'          => (bool) $row['is_repaired'],
				'is_unlinked'          => (bool) $row['is_unlinked'],
				'last_checked'         => $row['last_checked'],
			);
		}

		return $result;
	}

	/**
	 * Retrieve all references matching the contract of PTIWEBTECH2025_LHA_Plugin::discover_urls.
	 *
	 * @since  1.0.0
	 * @param  array $args Query arguments (status, type, search, limit, offset).
	 * @return array List of reference items joined with HTTP verification state.
	 */
	public function get_references( array $args = array() ) {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			return array();
		}

		$status    = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : '';
		$elem_type = isset( $args['type'] ) ? sanitize_text_field( $args['type'] ) : '';
		$search    = isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '';
		$limit     = isset( $args['limit'] ) ? absint( $args['limit'] ) : 0;
		$offset    = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;
		$like      = ! empty( $search ) ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		if ( $limit > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT r.*, l.comparison_key, l.http_status, l.http_code, l.status_message, l.redirect_url, l.redirect_hops, l.response_time, l.is_broken, l.is_redirect, l.last_checked
					FROM %i r
					LEFT JOIN %i l ON r.link_id = l.id
					WHERE r.is_unlinked = 0
					AND ( %s = '' OR r.element_type = %s )
					AND ( %s = '' OR ( %s = 'broken' AND ( l.is_broken = 1 OR l.http_status = 'broken' ) ) OR ( %s = 'redirect' AND ( l.is_redirect = 1 OR l.http_status = 'redirect' ) ) OR ( %s NOT IN ( '', 'broken', 'redirect' ) AND l.http_status = %s ) )
					AND ( %s = '' OR r.raw_url LIKE %s OR r.source_title LIKE %s OR r.anchor_text LIKE %s )
					ORDER BY r.id ASC
					LIMIT %d OFFSET %d",
					$this->references_table,
					$this->links_table,
					$elem_type,
					$elem_type,
					$status,
					$status,
					$status,
					$status,
					$status,
					$search,
					$like,
					$like,
					$like,
					$limit,
					$offset
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT r.*, l.comparison_key, l.http_status, l.http_code, l.status_message, l.redirect_url, l.redirect_hops, l.response_time, l.is_broken, l.is_redirect, l.last_checked
					FROM %i r
					LEFT JOIN %i l ON r.link_id = l.id
					WHERE r.is_unlinked = 0
					AND ( %s = '' OR r.element_type = %s )
					AND ( %s = '' OR ( %s = 'broken' AND ( l.is_broken = 1 OR l.http_status = 'broken' ) ) OR ( %s = 'redirect' AND ( l.is_redirect = 1 OR l.http_status = 'redirect' ) ) OR ( %s NOT IN ( '', 'broken', 'redirect' ) AND l.http_status = %s ) )
					AND ( %s = '' OR r.raw_url LIKE %s OR r.source_title LIKE %s OR r.anchor_text LIKE %s )
					ORDER BY r.id ASC",
					$this->references_table,
					$this->links_table,
					$elem_type,
					$elem_type,
					$status,
					$status,
					$status,
					$status,
					$status,
					$search,
					$like,
					$like,
					$like
				),
				ARRAY_A
			);
		}

		if ( empty( $rows ) ) {
			return array();
		}

		$results = array();
		foreach ( $rows as $r ) {
			$raw_url = $r['raw_url'];
			$is_web  = ( 0 === strpos( $raw_url, 'http://' ) || 0 === strpos( $raw_url, 'https://' ) || 0 === strpos( $raw_url, '//' ) );

			$results[] = array(
				'type'             => $r['element_type'],
				'url_type'         => $r['element_type'],
				'raw_url'          => $raw_url,
				'original_url'     => $raw_url,
				'normalized_url'   => $r['normalized_url'],
				'comparison_key'   => $r['comparison_key'] ? $r['comparison_key'] : $r['normalized_url'],
				'is_valid'         => true,
				'is_web_url'       => $is_web,
				'source_post_id'   => (int) $r['source_post_id'],
				'source_post_type' => $r['source_post_type'],
				'source_title'     => $r['source_title'],
				'source_permalink' => $r['source_permalink'],
				'edit_url'         => $r['edit_url'],
				'anchor_text'      => $r['anchor_text'],
				'tag_html'         => $r['tag_html'],
				'is_repaired'      => (bool) $r['is_repaired'],
				'is_unlinked'      => (bool) $r['is_unlinked'],
				'http_status'      => $r['http_status'] ? $r['http_status'] : 'unchecked',
				'http_code'        => $r['http_code'] ? (int) $r['http_code'] : null,
				'status_message'   => $r['status_message'],
				'redirect_url'     => $r['redirect_url'],
				'redirect_hops'    => (int) $r['redirect_hops'],
				'response_time'    => $r['response_time'] ? (int) $r['response_time'] : null,
				'is_broken'        => (bool) $r['is_broken'],
				'is_redirect'      => (bool) $r['is_redirect'],
				'last_checked'     => $r['last_checked'],
			);
		}

		return $results;
	}

	/**
	 * Get list of unverified URLs for sequential batch verification.
	 *
	 * @since  1.0.0
	 * @param  int $limit Number of URLs to retrieve.
	 * @return array List of URL rows (comparison_key, normalized_url, url).
	 */
	public function get_unverified_urls( $limit = 20 ) {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			return array();
		}

		$limit = absint( $limit );
		if ( $limit <= 0 ) {
			$limit = 20;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT comparison_key, normalized_url, url FROM %i WHERE is_unlinked = 0 AND (http_status = 'unchecked' OR last_checked IS NULL) ORDER BY id ASC LIMIT %d",
				$this->links_table,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Get total count of unverified URLs remaining.
	 *
	 * @since  1.0.0
	 * @return int
	 */
	public function get_unverified_count() {
		global $wpdb;

		if ( ! $this->tables_exist() ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE is_unlinked = 0 AND (http_status = 'unchecked' OR last_checked IS NULL)",
				$this->links_table
			)
		);
	}
}
