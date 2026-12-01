<?php
/**
 * The core plugin orchestrator class.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 *
 * Coordinates initialization, hooks registration, and public service APIs
 * for content discovery, URL extraction, normalization, and deduplication.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_Plugin {

	/**
	 * The single instance of the class.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Loader responsible for maintaining and registering all hooks.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Loader
	 */
	protected $loader;

	/**
	 * Content discovery service.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Content_Discovery
	 */
	protected $content_discovery;

	/**
	 * URL extraction service.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_URL_Extractor
	 */
	protected $url_extractor;

	/**
	 * URL normalization and deduplication service.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_URL_Normalizer
	 */
	protected $url_normalizer;

	/**
	 * Link verification engine.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Link_Verifier
	 */
	protected $link_verifier;

	/**
	 * Link repair engine.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Link_Repair
	 */
	protected $link_repair;

	/**
	 * Database persistence engine.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Database
	 */
	protected $database;

	/**
	 * Background scanning and cron engine.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Scanner
	 */
	protected $scanner;

	/**
	 * Admin manager.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Admin
	 */
	protected $admin;

	/**
	 * Get the single instance of the plugin.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor. Define the core functionality of the plugin.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->load_dependencies();
		$this->define_admin_hooks();
		$this->define_multisite_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function load_dependencies() {
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-loader.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-content-discovery.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-url-extractor.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-url-normalizer.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-link-verifier.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-database.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-scanner.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-link-repair.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-admin.php';
		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'admin/class-ptiwebtech2025-lha-admin-page.php';

		$this->loader            = new PTIWEBTECH2025_LHA_Loader();
		$this->content_discovery = new PTIWEBTECH2025_LHA_Content_Discovery();
		$this->url_extractor     = new PTIWEBTECH2025_LHA_URL_Extractor();
		$this->url_normalizer    = new PTIWEBTECH2025_LHA_URL_Normalizer();
		$this->link_verifier     = new PTIWEBTECH2025_LHA_Link_Verifier( $this->url_normalizer );
		$this->database          = new PTIWEBTECH2025_LHA_Database( $this->url_normalizer );
		$this->scanner           = new PTIWEBTECH2025_LHA_Scanner( $this, $this->database );
		$this->link_repair       = new PTIWEBTECH2025_LHA_Link_Repair( $this->url_normalizer );
		$this->admin             = new PTIWEBTECH2025_LHA_Admin( $this );

		$this->scanner->init_cron_hooks();
	}

	/**
	 * Register all hooks related to admin functionality.
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function define_admin_hooks() {
		if ( is_admin() ) {
			$this->loader->add_action( 'admin_menu', $this->admin, 'register_admin_menu' );
			$this->loader->add_action( 'admin_enqueue_scripts', $this->admin, 'enqueue_scripts' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_discover_urls', $this->admin, 'handle_ajax_discover_urls' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_verify_urls', $this->admin, 'handle_ajax_verify_urls' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_verify_single_url', $this->admin, 'handle_ajax_verify_single_url' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_repair_link', $this->admin, 'handle_ajax_repair_link' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_unlink_url', $this->admin, 'handle_ajax_unlink_url' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_bulk_repair_url', $this->admin, 'handle_ajax_bulk_repair_url' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_bulk_unlink_url', $this->admin, 'handle_ajax_bulk_unlink_url' );

			// Database persistence and background scanner AJAX actions.
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_get_persisted_data', $this->admin, 'handle_ajax_get_persisted_data' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_start_background_scan', $this->admin, 'handle_ajax_start_background_scan' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_process_background_step', $this->admin, 'handle_ajax_process_background_step' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_get_scan_progress', $this->admin, 'handle_ajax_get_scan_progress' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_pause_scan', $this->admin, 'handle_ajax_pause_scan' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_resume_scan', $this->admin, 'handle_ajax_resume_scan' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_cancel_scan', $this->admin, 'handle_ajax_cancel_scan' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_clear_database', $this->admin, 'handle_ajax_clear_database' );
			$this->loader->add_action( 'wp_ajax_ptiwebtech2025_lha_save_settings', $this->admin, 'handle_ajax_save_settings' );
		}
	}

	/**
	 * Register multisite lifecycle hooks.
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private function define_multisite_hooks() {
		if ( is_multisite() ) {
			$this->loader->add_action( 'wp_initialize_site', $this, 'handle_new_site', 900 );
		}
	}

	/**
	 * Initialize database tables when a new multisite blog is created while network-activated.
	 *
	 * @since 1.0.0
	 * @param WP_Site $new_site Newly created site object.
	 */
	public function handle_new_site( $new_site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( is_plugin_active_for_network( PTIWEBTECH2025_LHA_PLUGIN_BASENAME ) && isset( $new_site->blog_id ) ) {
			switch_to_blog( (int) $new_site->blog_id );
			$database = new PTIWEBTECH2025_LHA_Database();
			$database->create_tables();
			restore_current_blog();
		}
	}

	/**
	 * Run the loader to execute all registered hooks with WordPress.
	 *
	 * @since 1.0.0
	 */
	public function run() {
		$this->loader->run();
	}

	/*
	|--------------------------------------------------------------------------
	| Public Service APIs
	|--------------------------------------------------------------------------
	*/

	/**
	 * Discover content using the Content Discovery service.
	 *
	 * @since  1.0.0
	 * @param  array $args Query arguments (batch_size, page, post_types).
	 * @return array Structured array of posts and pagination metadata.
	 */
	public function discover_content( $args = array() ) {
		return $this->content_discovery->discover_content( $args );
	}

	/**
	 * Extract URLs from HTML content using the URL Extractor service.
	 *
	 * @since  1.0.0
	 * @param  string $content     HTML content string.
	 * @param  array  $source_data Source context (ID, title, permalink, edit_url).
	 * @return array Array of extracted reference items.
	 */
	public function extract_urls( $content, $source_data = array() ) {
		return $this->url_extractor->extract_urls( $content, $source_data );
	}

	/**
	 * Normalize a single URL against an optional base permalink.
	 *
	 * @since  1.0.0
	 * @param  string $url      Raw URL candidate.
	 * @param  string $base_url Optional source post permalink.
	 * @return array Structured normalization result.
	 */
	public function normalize_url( $url, $base_url = '' ) {
		return $this->url_normalizer->normalize_url( $url, $base_url );
	}

	/**
	 * Deduplicate extracted references into a unique inventory.
	 *
	 * @since  1.0.0
	 * @param  array $extracted_items Array of reference items.
	 * @return array Grouped inventory and source references.
	 */
	public function deduplicate_urls( array $extracted_items ) {
		return $this->url_normalizer->deduplicate_urls( $extracted_items );
	}

	/**
	 * Primary Orchestrator Service: Discovers content, extracts URLs, normalizes, and deduplicates.
	 *
	 * Designed to be reusable by synchronous admin requests, CLI commands, and
	 * background scanner tasks.
	 *
	 * @since  1.0.0
	 * @param  array $arguments Query parameters (batch_size, page, post_types).
	 * @return array Complete discovery results with summary, unique inventory, and references.
	 */
	public function discover_urls( $arguments = array() ) {
		// 1. Discover bounded batch of content records.
		$discovery_result = $this->discover_content( $arguments );
		$posts            = $discovery_result['posts'];
		$pagination       = $discovery_result['pagination'];

		$raw_extracted = array();

		// 2. Extract URLs from each post's content.
		foreach ( $posts as $post ) {
			if ( empty( $post['content'] ) ) {
				continue;
			}

			$source_meta = array(
				'source_post_id'   => $post['id'],
				'source_post_type' => $post['post_type'],
				'source_title'     => $post['title'],
				'source_permalink' => $post['permalink'],
				'edit_url'         => $post['edit_url'],
			);

			$post_urls = $this->extract_urls( $post['content'], $source_meta );
			if ( ! empty( $post_urls ) ) {
				$raw_extracted = array_merge( $raw_extracted, $post_urls );
			}
		}

		// 3. Normalize and deduplicate URLs.
		$deduplicated = $this->deduplicate_urls( $raw_extracted );

		$result = array(
			'posts_processed' => count( $posts ),
			'pagination'      => $pagination,
			'summary'         => array(
				'posts_processed'         => count( $posts ),
				'total_references'        => $deduplicated['summary']['total_references'],
				'total_unique_urls'       => $deduplicated['summary']['total_unique_urls'],
				'total_unnormalized_urls' => $deduplicated['summary']['total_unnormalized_urls'],
				'total_valid_web'         => $deduplicated['summary']['total_valid_web'],
			),
			'unique_urls'     => array_values( $deduplicated['unique_urls'] ),
			'references'      => $deduplicated['references'],
			'unnormalized'    => $deduplicated['unnormalized'],
		);

		// Persist discovered data to database.
		if ( isset( $this->database ) ) {
			$this->database->save_discovery_data( $result );
		}

		return $result;
	}

	/*
	|--------------------------------------------------------------------------
	| Getters
	|--------------------------------------------------------------------------
	*/

	/**
	 * Get the Loader instance.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_Loader
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Get the Content Discovery service.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_Content_Discovery
	 */
	public function get_content_discovery() {
		return $this->content_discovery;
	}

	/**
	 * Get the URL Extractor service.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_URL_Extractor
	 */
	public function get_url_extractor() {
		return $this->url_extractor;
	}

	/**
	 * Get the URL Normalizer service.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_URL_Normalizer
	 */
	public function get_url_normalizer() {
		return $this->url_normalizer;
	}

	/**
	 * Verify a single URL.
	 *
	 * @since  1.0.0
	 * @param  string $url     The URL to check.
	 * @param  array  $options Optional request options.
	 * @return array Structured verification result.
	 */
	public function verify_url( $url, $options = array() ) {
		if ( ! isset( $options['timeout'] ) && isset( $this->scanner ) ) {
			$settings           = $this->scanner->get_settings();
			$options['timeout'] = isset( $settings['request_timeout'] ) ? absint( $settings['request_timeout'] ) : 10;
		}

		$res = $this->link_verifier->verify_url( $url, $options );
		if ( isset( $this->database ) ) {
			$this->database->update_link_verification( $url, $res );
		}
		return $res;
	}

	/**
	 * Verify an array of URLs in batch.
	 *
	 * @since  1.0.0
	 * @param  array $urls    List of URLs or link inventory records.
	 * @param  array $options Optional request options.
	 * @return array Map of verification results.
	 */
	public function verify_urls( array $urls, $options = array() ) {
		if ( ! isset( $options['timeout'] ) && isset( $this->scanner ) ) {
			$settings           = $this->scanner->get_settings();
			$options['timeout'] = isset( $settings['request_timeout'] ) ? absint( $settings['request_timeout'] ) : 10;
		}

		$results = $this->link_verifier->verify_urls( $urls, $options );
		if ( isset( $this->database ) ) {
			$this->database->update_batch_verifications( $results );
		}
		return $results;
	}

	/**
	 * Get the Link Verifier service.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_Link_Verifier
	 */
	public function get_link_verifier() {
		return $this->link_verifier;
	}

	/**
	 * Get the Database persistence service.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_Database
	 */
	public function get_database() {
		return $this->database;
	}

	/**
	 * Get the Background Scanner service.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_Scanner
	 */
	public function get_scanner() {
		return $this->scanner;
	}

	/**
	 * Repair/Update a link in a specific post.
	 *
	 * @since  1.0.0
	 * @param  int    $post_id The post ID.
	 * @param  string $old_url Old URL.
	 * @param  string $new_url New URL.
	 * @param  array  $options Optional arguments.
	 * @return array  Repair result.
	 */
	public function repair_link_in_post( $post_id, $old_url, $new_url, $options = array() ) {
		$result = $this->link_repair->repair_link_in_post( $post_id, $old_url, $new_url, $options );
		if ( ! empty( $result['success'] ) && isset( $this->database ) ) {
			$this->database->sync_repaired_link( $post_id, $old_url, $new_url, 'single' );
		}
		return $result;
	}

	/**
	 * Unlink (strip <a> tag) in a specific post.
	 *
	 * @since  1.0.0
	 * @param  int    $post_id    The post ID.
	 * @param  string $target_url Target URL to unlink.
	 * @param  array  $options    Optional arguments.
	 * @return array  Unlink result.
	 */
	public function unlink_url_in_post( $post_id, $target_url, $options = array() ) {
		$result = $this->link_repair->unlink_url_in_post( $post_id, $target_url, $options );
		if ( ! empty( $result['success'] ) && isset( $this->database ) ) {
			$this->database->sync_unlinked_url( $post_id, $target_url, 'single' );
		}
		return $result;
	}

	/**
	 * Bulk repair/replace an old URL with a new URL across posts.
	 *
	 * @since  1.0.0
	 * @param  string $old_url  Old URL.
	 * @param  string $new_url  New URL.
	 * @param  array  $post_ids Array of post IDs.
	 * @param  array  $options  Optional arguments.
	 * @return array  Bulk repair result.
	 */
	public function bulk_repair_url( $old_url, $new_url, array $post_ids = array(), $options = array() ) {
		$result = $this->link_repair->bulk_repair_url( $old_url, $new_url, $post_ids, $options );
		if ( ! empty( $result['success'] ) && isset( $this->database ) ) {
			$this->database->sync_repaired_link( 0, $old_url, $new_url, 'bulk' );
		}
		return $result;
	}

	/**
	 * Bulk unlink a target URL across posts.
	 *
	 * @since  1.0.0
	 * @param  string $target_url Target URL.
	 * @param  array  $post_ids   Array of post IDs.
	 * @param  array  $options    Optional arguments.
	 * @return array  Bulk unlink result.
	 */
	public function bulk_unlink_url( $target_url, array $post_ids = array(), $options = array() ) {
		$result = $this->link_repair->bulk_unlink_url( $target_url, $post_ids, $options );
		if ( ! empty( $result['success'] ) && isset( $this->database ) ) {
			$this->database->sync_unlinked_url( 0, $target_url, 'bulk' );
		}
		return $result;
	}

	/**
	 * Get the Link Repair service.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_Link_Repair
	 */
	public function get_link_repair() {
		return $this->link_repair;
	}

	/**
	 * Get the Admin instance.
	 *
	 * @since  1.0.0
	 * @return PTIWEBTECH2025_LHA_Admin
	 */
	public function get_admin() {
		return $this->admin;
	}

	/*
	|--------------------------------------------------------------------------
	| Lifecycle Hooks
	|--------------------------------------------------------------------------
	*/

	/**
	 * Plugin activation callback.
	 *
	 * @since 1.0.0
	 * @param bool $network_wide Whether activated network-wide on Multisite.
	 */
	public static function activate( $network_wide = false ) {
		// Verify environment requirements.
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			deactivate_plugins( PTIWEBTECH2025_LHA_PLUGIN_BASENAME );
			wp_die(
				esc_html__( 'PTI Link Health Auditor requires PHP 7.4 or higher.', 'pti-link-health-auditor' ),
				esc_html__( 'Plugin Activation Error', 'pti-link-health-auditor' ),
				array( 'back_link' => true )
			);
		}

		global $wp_version;
		if ( version_compare( $wp_version, '6.4', '<' ) ) {
			deactivate_plugins( PTIWEBTECH2025_LHA_PLUGIN_BASENAME );
			wp_die(
				esc_html__( 'PTI Link Health Auditor requires WordPress 6.4 or higher.', 'pti-link-health-auditor' ),
				esc_html__( 'Plugin Activation Error', 'pti-link-health-auditor' ),
				array( 'back_link' => true )
			);
		}

		require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-database.php';

		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites( array( 'fields' => 'ids' ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				$database = new PTIWEBTECH2025_LHA_Database();
				$database->create_tables();
				restore_current_blog();
			}
		} else {
			$database = new PTIWEBTECH2025_LHA_Database();
			$database->create_tables();
		}
	}

	/**
	 * Plugin deactivation callback.
	 *
	 * @since 1.0.0
	 * @param bool $network_wide Whether deactivated network-wide on Multisite.
	 */
	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites( array( 'fields' => 'ids' ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate_single_site();
				restore_current_blog();
			}
		} else {
			self::deactivate_single_site();
		}
	}

	/**
	 * Clean up scheduled events and temporary transients for the current site.
	 *
	 * @since  1.0.0
	 * @access private
	 */
	private static function deactivate_single_site() {
		wp_clear_scheduled_hook( 'ptiwebtech2025_lha_scheduled_scan_cron' );

		delete_transient( 'ptiwebtech2025_lha_discovery_cache' );
		delete_transient( 'ptiwebtech2025_lha_cron_lock' );
	}
}
