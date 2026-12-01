<?php
/**
 * Admin management class.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Controller class.
 *
 * Registers admin menus, assets, and AJAX endpoints.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_Admin {

	/**
	 * Maximum URLs allowed in a single batch verification AJAX request.
	 *
	 * @since 1.0.0
	 * @var   int
	 */
	const MAX_VERIFY_BATCH_SIZE = 50;

	/**
	 * Reference to main plugin instance.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Plugin
	 */
	protected $plugin;

	/**
	 * Admin page renderer instance.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Admin_Page
	 */
	protected $admin_page;

	/**
	 * Hook suffix for admin page.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param PTIWEBTECH2025_LHA_Plugin $plugin The main plugin instance.
	 */
	public function __construct( PTIWEBTECH2025_LHA_Plugin $plugin ) {
		$this->plugin     = $plugin;
		$this->admin_page = new PTIWEBTECH2025_LHA_Admin_Page( $plugin );
	}

	/**
	 * Register the Link Health Auditor admin menu.
	 *
	 * @since 1.0.0
	 */
	public function register_admin_menu() {
		$this->hook_suffix = add_menu_page(
			__( 'PTI Link Health Auditor', 'pti-link-health-auditor' ),
			__( 'Link Health Auditor', 'pti-link-health-auditor' ),
			'manage_options',
			'pti-link-health-auditor',
			array( $this->admin_page, 'render' ),
			'dashicons-admin-links',
			30
		);

		if ( $this->hook_suffix ) {
			add_action( 'load-' . $this->hook_suffix, array( $this->admin_page, 'handle_actions' ) );
		}
	}

	/**
	 * Enqueue styles and scripts on the plugin admin screen only.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook suffix.
	 */
	public function enqueue_scripts( $hook ) {
		if ( empty( $this->hook_suffix ) || $hook !== $this->hook_suffix ) {
			return;
		}

		$css_file = PTIWEBTECH2025_LHA_PLUGIN_DIR . 'admin/css/admin.css';
		$css_ver  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : PTIWEBTECH2025_LHA_VERSION;
		wp_enqueue_style(
			'ptiwebtech2025-lha-admin-css',
			PTIWEBTECH2025_LHA_PLUGIN_URL . 'admin/css/admin.css',
			array( 'dashicons', 'common', 'forms', 'buttons' ),
			$css_ver
		);

		$js_file = PTIWEBTECH2025_LHA_PLUGIN_DIR . 'admin/js/admin.js';
		$js_ver  = file_exists( $js_file ) ? (string) filemtime( $js_file ) : PTIWEBTECH2025_LHA_VERSION;
		wp_enqueue_script(
			'ptiwebtech2025-lha-admin-js',
			PTIWEBTECH2025_LHA_PLUGIN_URL . 'admin/js/admin.js',
			array( 'jquery' ),
			$js_ver,
			true
		);

		wp_localize_script(
			'ptiwebtech2025-lha-admin-js',
			'ptiwebtech2025LhaAdminData',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'ptiwebtech2025_lha_admin_nonce' ),
				'scanSettings' => $this->plugin->get_scanner()->get_settings(),
				'scanState'    => $this->plugin->get_scanner()->get_state(),
				'dbSummary'    => $this->plugin->get_database()->get_summary(),
				'i18n'         => array(
					'discovering'           => __( 'Discovering URLs...', 'pti-link-health-auditor' ),
					'discoverBtn'           => __( 'Discover URLs', 'pti-link-health-auditor' ),
					'discoverNextBatch'     => __( 'Discover Next Batch', 'pti-link-health-auditor' ),
					/* translators: %d: number of URL references discovered */
					'discoveryCompleteMsg'  => __( 'Discovery complete. Discovered %d URL references.', 'pti-link-health-auditor' ),
					'verifying'             => __( 'Verifying URLs...', 'pti-link-health-auditor' ),
					'verifyBtn'             => __( 'Verify Discovered URLs', 'pti-link-health-auditor' ),
					'reverifyBtn'           => __( 'Re-Verify All URLs', 'pti-link-health-auditor' ),
					/* translators: 1: current batch number, 2: total batches */
					'verifyingBatch'        => __( 'Verifying batch %1$d of %2$d...', 'pti-link-health-auditor' ),
					'verifyComplete'        => __( 'Verification complete.', 'pti-link-health-auditor' ),
					/* translators: 1: working count, 2: redirects count, 3: broken count */
					'verifySummaryMsg'      => __( 'Verification complete: %1$d working, %2$d redirects, %3$d broken.', 'pti-link-health-auditor' ),
					'noValidWebUrls'        => __( 'No valid web URLs available for verification.', 'pti-link-health-auditor' ),
					'statusVerified'        => __( 'Status: Verified', 'pti-link-health-auditor' ),
					'statusUncheckedPill'   => __( 'Status: Unchecked', 'pti-link-health-auditor' ),
					'statusVerifiedTitle'   => __( 'All discovered URLs have been verified.', 'pti-link-health-auditor' ),
					'statusUncheckedTitle'  => __( 'Click Verify Discovered URLs to check live HTTP status.', 'pti-link-health-auditor' ),
					'checkingLink'          => __( 'Checking...', 'pti-link-health-auditor' ),
					'checkNow'              => __( 'Check', 'pti-link-health-auditor' ),
					'recheck'               => __( 'Recheck', 'pti-link-health-auditor' ),
					'errorOccurred'         => __( 'An error occurred while processing. Please try again.', 'pti-link-health-auditor' ),
					'noUrlsFound'           => __( 'No URLs were found in the scanned content.', 'pti-link-health-auditor' ),
					'noMatchingFilter'      => __( 'No references match your current filter.', 'pti-link-health-auditor' ),
					'showing'               => __( 'Showing', 'pti-link-health-auditor' ),
					'of'                    => __( 'of', 'pti-link-health-auditor' ),
					'items'                 => __( 'items', 'pti-link-health-auditor' ),
					'prev'                  => __( '« Previous', 'pti-link-health-auditor' ),
					'next'                  => __( 'Next »', 'pti-link-health-auditor' ),
					'page'                  => __( 'Page', 'pti-link-health-auditor' ),
					'allTypes'              => __( 'All URL Types', 'pti-link-health-auditor' ),
					'allStatuses'           => __( 'All Statuses', 'pti-link-health-auditor' ),
					'statusUnchecked'       => __( 'Unchecked', 'pti-link-health-auditor' ),
					'statusPlaceholder'     => __( 'Placeholder (#)', 'pti-link-health-auditor' ),
					'statusNonWeb'          => __( 'Non-Web / Ignored', 'pti-link-health-auditor' ),
					'repairBtn'             => __( 'Repair', 'pti-link-health-auditor' ),
					'updateLinkBtn'         => __( 'Update Link', 'pti-link-health-auditor' ),
					'unlinkBtn'             => __( 'Unlink', 'pti-link-health-auditor' ),
					'editBtn'               => __( 'Edit', 'pti-link-health-auditor' ),
					'repairModalTitle'      => __( 'Repair Link URL', 'pti-link-health-auditor' ),
					'invalidReplacementUrl' => __( 'Please enter a valid replacement URL.', 'pti-link-health-auditor' ),
					'unlinkConfirm'         => __( 'Are you sure you want to unlink this link? The anchor text will remain intact in the post content.', 'pti-link-health-auditor' ),
					'bulkUnlinkConfirm'     => __( 'Are you sure you want to unlink this URL across all posts? The anchor text will remain intact.', 'pti-link-health-auditor' ),
					'saving'                => __( 'Saving...', 'pti-link-health-auditor' ),
					'repairSuccess'         => __( 'Link repaired successfully.', 'pti-link-health-auditor' ),
					'unlinkSuccess'         => __( 'Link removed successfully.', 'pti-link-health-auditor' ),
					'applyRedirect'         => __( 'Apply Redirect Target', 'pti-link-health-auditor' ),
					'repairAll'             => __( 'Repair All', 'pti-link-health-auditor' ),
					'unlinkAll'             => __( 'Unlink All', 'pti-link-health-auditor' ),
					'unlinkedBadge'         => __( 'Unlinked', 'pti-link-health-auditor' ),
					'repairedBadge'         => __( 'Repaired', 'pti-link-health-auditor' ),
					'startScanBtn'          => __( 'Background Scan', 'pti-link-health-auditor' ),
					'scanningBg'            => __( 'Running Background Scan...', 'pti-link-health-auditor' ),
					'initializingBgScan'    => __( 'Initializing background scan...', 'pti-link-health-auditor' ),
					'startingBgScan'        => __( 'Starting automated scan...', 'pti-link-health-auditor' ),
					'scanPausedByUser'      => __( 'Scan paused by user.', 'pti-link-health-auditor' ),
					'resumingScan'          => __( 'Resuming scan...', 'pti-link-health-auditor' ),
					'bgScanCancelled'       => __( 'Background scan cancelled.', 'pti-link-health-auditor' ),
					'pauseBtn'              => __( 'Pause Scan', 'pti-link-health-auditor' ),
					'resumeBtn'             => __( 'Resume Scan', 'pti-link-health-auditor' ),
					'cancelBtn'             => __( 'Cancel Scan', 'pti-link-health-auditor' ),
					'clearDataConfirm'      => __( 'Are you sure you want to clear all stored link data from the database? This cannot be undone.', 'pti-link-health-auditor' ),
					'dataCleared'           => __( 'All persistent link records have been cleared.', 'pti-link-health-auditor' ),
					'settingsSaved'         => __( 'Scan settings saved successfully.', 'pti-link-health-auditor' ),
					'never'                 => __( 'Never', 'pti-link-health-auditor' ),
				),
			)
		);

		$initial_results = $this->admin_page->get_initial_results();
		if ( ! empty( $initial_results ) ) {
			wp_add_inline_script(
				'ptiwebtech2025-lha-admin-js',
				'window.ptiwebtech2025LhaInitialResults = ' . wp_json_encode( $initial_results ) . ';',
				'before'
			);
		}
	}

	/**
	 * Handle AJAX request for URL discovery.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_discover_urls() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		// Sanitize input arguments.
		$batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 50;
		$page       = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;

		$post_types = null;
		if ( isset( $_POST['post_types'] ) && is_array( $_POST['post_types'] ) ) {
			$raw_post_types = array_map( 'sanitize_key', wp_unslash( $_POST['post_types'] ) );
			$post_types     = array_values( array_filter( $raw_post_types ) );
		}

		$arguments = array(
			'batch_size' => $batch_size,
			'page'       => $page,
		);

		if ( ! empty( $post_types ) ) {
			$arguments['post_types'] = $post_types;
		}

		try {
			$results = $this->plugin->discover_urls( $arguments );
			wp_send_json_success( $results );
		} catch ( Exception $e ) {
			wp_send_json_error(
				array( 'message' => __( 'A processing error occurred during content discovery.', 'pti-link-health-auditor' ) ),
				500
			);
		}
	}

	/**
	 * Handle AJAX request for verifying a batch of URLs.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_verify_urls() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		if ( empty( $_POST['urls'] ) || ! is_array( $_POST['urls'] ) ) {
			wp_send_json_error(
				array( 'message' => __( 'No URLs provided for verification.', 'pti-link-health-auditor' ) ),
				400
			);
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array items are validated and sanitized individually below.
		$raw_urls       = array_slice( (array) wp_unslash( $_POST['urls'] ), 0, self::MAX_VERIFY_BATCH_SIZE );
		$urls_to_verify = array();

		foreach ( $raw_urls as $raw_item ) {
			if ( is_array( $raw_item ) ) {
				$norm_url = isset( $raw_item['normalized_url'] ) ? esc_url_raw( (string) $raw_item['normalized_url'], array( 'http', 'https' ) ) : '';
				$comp_key = isset( $raw_item['comparison_key'] ) ? sanitize_text_field( (string) $raw_item['comparison_key'] ) : $norm_url;
				if ( ! empty( $norm_url ) ) {
					$urls_to_verify[] = array(
						'normalized_url' => $norm_url,
						'comparison_key' => $comp_key,
					);
				}
			} elseif ( is_string( $raw_item ) ) {
				$clean_url = esc_url_raw( $raw_item, array( 'http', 'https' ) );
				if ( ! empty( $clean_url ) ) {
					$urls_to_verify[] = $clean_url;
				}
			}
		}

		if ( empty( $urls_to_verify ) ) {
			wp_send_json_error(
				array( 'message' => __( 'No valid URLs found in verification request.', 'pti-link-health-auditor' ) ),
				400
			);
		}

		try {
			$results = $this->plugin->verify_urls( $urls_to_verify );
			wp_send_json_success( array( 'results' => $results ) );
		} catch ( Exception $e ) {
			wp_send_json_error(
				array( 'message' => __( 'An error occurred while verifying URLs.', 'pti-link-health-auditor' ) ),
				500
			);
		}
	}

	/**
	 * Handle AJAX request for verifying a single URL on demand.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_verify_single_url() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ), array( 'http', 'https' ) ) : '';
		if ( empty( $url ) ) {
			wp_send_json_error(
				array( 'message' => __( 'URL is missing or invalid.', 'pti-link-health-auditor' ) ),
				400
			);
		}

		try {
			$result = $this->plugin->verify_url( $url );
			wp_send_json_success( array( 'result' => $result ) );
		} catch ( Exception $e ) {
			wp_send_json_error(
				array( 'message' => __( 'An error occurred while verifying the URL.', 'pti-link-health-auditor' ) ),
				500
			);
		}
	}

	/**
	 * Handle AJAX request for repairing/updating a link in a specific post.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_repair_link() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$old_url = isset( $_POST['old_url'] ) ? sanitize_text_field( wp_unslash( $_POST['old_url'] ) ) : '';
		$new_url = isset( $_POST['new_url'] ) ? sanitize_text_field( wp_unslash( $_POST['new_url'] ) ) : '';

		if ( empty( $post_id ) || empty( $old_url ) || empty( $new_url ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Post ID, old URL, and new URL are required.', 'pti-link-health-auditor' ) ),
				400
			);
		}

		try {
			$repair_result = $this->plugin->repair_link_in_post( $post_id, $old_url, $new_url );

			if ( ! empty( $repair_result['success'] ) ) {
				// Re-verify the new URL if HTTP/HTTPS so the client receives fresh status immediately.
				if ( preg_match( '#^https?://#i', $new_url ) ) {
					$repair_result['verification'] = $this->plugin->verify_url( $new_url );
				}
				wp_send_json_success( $repair_result );
			} else {
				wp_send_json_error( $repair_result, 400 );
			}
		} catch ( Exception $e ) {
			wp_send_json_error(
				array( 'message' => __( 'An error occurred while repairing the link.', 'pti-link-health-auditor' ) ),
				500
			);
		}
	}

	/**
	 * Handle AJAX request for unlinking an anchor link in a specific post.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_unlink_url() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$post_id    = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$target_url = isset( $_POST['target_url'] ) ? sanitize_text_field( wp_unslash( $_POST['target_url'] ) ) : '';

		if ( empty( $post_id ) || empty( $target_url ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Post ID and target URL are required.', 'pti-link-health-auditor' ) ),
				400
			);
		}

		try {
			$unlink_result = $this->plugin->unlink_url_in_post( $post_id, $target_url );

			if ( ! empty( $unlink_result['success'] ) ) {
				wp_send_json_success( $unlink_result );
			} else {
				wp_send_json_error( $unlink_result, 400 );
			}
		} catch ( Exception $e ) {
			wp_send_json_error(
				array( 'message' => __( 'An error occurred while unlinking the URL.', 'pti-link-health-auditor' ) ),
				500
			);
		}
	}

	/**
	 * Handle AJAX request for bulk repairing/replacing a URL across posts.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_bulk_repair_url() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$old_url  = isset( $_POST['old_url'] ) ? sanitize_text_field( wp_unslash( $_POST['old_url'] ) ) : '';
		$new_url  = isset( $_POST['new_url'] ) ? sanitize_text_field( wp_unslash( $_POST['new_url'] ) ) : '';
		$post_ids = array();

		if ( isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) ) {
			$post_ids = array_filter( array_map( 'absint', wp_unslash( $_POST['post_ids'] ) ) );
		}

		if ( empty( $old_url ) || empty( $new_url ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Old URL and new URL are required.', 'pti-link-health-auditor' ) ),
				400
			);
		}

		try {
			$bulk_result = $this->plugin->bulk_repair_url( $old_url, $new_url, $post_ids );

			if ( ! empty( $bulk_result['success'] ) ) {
				if ( preg_match( '#^https?://#i', $new_url ) ) {
					$bulk_result['verification'] = $this->plugin->verify_url( $new_url );
				}
				wp_send_json_success( $bulk_result );
			} else {
				wp_send_json_error( $bulk_result, 400 );
			}
		} catch ( Exception $e ) {
			wp_send_json_error(
				array( 'message' => __( 'An error occurred during bulk repair.', 'pti-link-health-auditor' ) ),
				500
			);
		}
	}

	/**
	 * Handle AJAX request for bulk unlinking a target URL across posts.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_bulk_unlink_url() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$target_url = isset( $_POST['target_url'] ) ? sanitize_text_field( wp_unslash( $_POST['target_url'] ) ) : '';
		$post_ids   = array();

		if ( isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) ) {
			$post_ids = array_filter( array_map( 'absint', wp_unslash( $_POST['post_ids'] ) ) );
		}

		if ( empty( $target_url ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Target URL is required.', 'pti-link-health-auditor' ) ),
				400
			);
		}

		try {
			$bulk_result = $this->plugin->bulk_unlink_url( $target_url, $post_ids );

			if ( ! empty( $bulk_result['success'] ) ) {
				wp_send_json_success( $bulk_result );
			} else {
				wp_send_json_error( $bulk_result, 400 );
			}
		} catch ( Exception $e ) {
			wp_send_json_error(
				array( 'message' => __( 'An error occurred during bulk unlinking.', 'pti-link-health-auditor' ) ),
				500
			);
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Database Persistence & Background Scan AJAX Handlers
	|--------------------------------------------------------------------------
	*/

	/**
	 * Handle AJAX request to fetch persistent data from database.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_get_persisted_data() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$db          = $this->plugin->get_database();
		$summary     = $db->get_summary();
		$unique_urls = $db->get_unique_urls();
		$references  = $db->get_references();

		wp_send_json_success(
			array(
				'is_persisted'    => true,
				'posts_processed' => $summary['posts_processed'],
				'summary'         => $summary,
				'unique_urls'     => $unique_urls,
				'references'      => $references,
				'unnormalized'    => array(),
			)
		);
	}

	/**
	 * Handle AJAX request to start background scan.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_start_background_scan() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$auto_verify = true;
		if ( isset( $_POST['auto_verify'] ) ) {
			$auto_verify = filter_var( wp_unslash( $_POST['auto_verify'] ), FILTER_VALIDATE_BOOLEAN );
		}

		$scanner = $this->plugin->get_scanner();
		$state   = $scanner->start_scan( $auto_verify );

		wp_send_json_success(
			array(
				'state'   => $state,
				'summary' => $this->plugin->get_database()->get_summary(),
			)
		);
	}

	/**
	 * Handle AJAX request to process a background scan step.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_process_background_step() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$scanner = $this->plugin->get_scanner();
		$state   = $scanner->process_background_step();
		$summary = $this->plugin->get_database()->get_summary();

		wp_send_json_success(
			array(
				'state'   => $state,
				'summary' => $summary,
			)
		);
	}

	/**
	 * Handle AJAX request to poll scan progress.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_get_scan_progress() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		wp_send_json_success(
			array(
				'state'   => $this->plugin->get_scanner()->get_state(),
				'summary' => $this->plugin->get_database()->get_summary(),
			)
		);
	}

	/**
	 * Handle AJAX request to pause background scan.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_pause_scan() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$state = $this->plugin->get_scanner()->pause_scan();
		wp_send_json_success( array( 'state' => $state ) );
	}

	/**
	 * Handle AJAX request to resume background scan.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_resume_scan() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$state = $this->plugin->get_scanner()->resume_scan();
		wp_send_json_success( array( 'state' => $state ) );
	}

	/**
	 * Handle AJAX request to cancel background scan.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_cancel_scan() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$state = $this->plugin->get_scanner()->cancel_scan();
		wp_send_json_success( array( 'state' => $state ) );
	}

	/**
	 * Handle AJAX request to clear all persisted data in database.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_clear_database() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$cleared = $this->plugin->get_database()->clear_all();
		wp_send_json_success(
			array(
				'cleared' => $cleared,
				'summary' => $this->plugin->get_database()->get_summary(),
			)
		);
	}

	/**
	 * Handle AJAX request to save scanner settings.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_save_settings() {
		check_ajax_referer( 'ptiwebtech2025_lha_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have sufficient permissions to access this feature.', 'pti-link-health-auditor' ) ),
				403
			);
		}

		$sanitized_settings = array();
		if ( isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each setting key is sanitized individually below.
			$raw_settings = wp_unslash( $_POST['settings'] );

			if ( isset( $raw_settings['frequency'] ) ) {
				$sanitized_settings['frequency'] = sanitize_key( (string) $raw_settings['frequency'] );
			}
			if ( isset( $raw_settings['discovery_batch_size'] ) ) {
				$sanitized_settings['discovery_batch_size'] = absint( $raw_settings['discovery_batch_size'] );
			}
			if ( isset( $raw_settings['verify_batch_size'] ) ) {
				$sanitized_settings['verify_batch_size'] = absint( $raw_settings['verify_batch_size'] );
			}
			if ( isset( $raw_settings['request_timeout'] ) ) {
				$sanitized_settings['request_timeout'] = absint( $raw_settings['request_timeout'] );
			}
			if ( isset( $raw_settings['auto_verify'] ) ) {
				$sanitized_settings['auto_verify'] = filter_var( $raw_settings['auto_verify'], FILTER_VALIDATE_BOOLEAN );
			}
		}

		$new_settings = $this->plugin->get_scanner()->save_settings( $sanitized_settings );

		wp_send_json_success(
			array(
				'settings' => $new_settings,
				'message'  => __( 'Settings saved successfully.', 'pti-link-health-auditor' ),
			)
		);
	}
}
