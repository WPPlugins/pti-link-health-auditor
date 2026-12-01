<?php
/**
 * Admin page renderer class.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Page class.
 *
 * Prepares view data and renders the Link Health Auditor dashboard.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/admin
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_Admin_Page {

	/**
	 * Main plugin instance.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Plugin
	 */
	protected $plugin;

	/**
	 * Preloaded or POST-discovered initial results for the dashboard.
	 *
	 * @since 1.0.0
	 * @var   array|null
	 */
	protected $initial_results = null;

	/**
	 * Non-AJAX form error message, if any.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	protected $form_error = '';

	/**
	 * Whether initial data has been resolved for this request.
	 *
	 * @since 1.0.0
	 * @var   bool
	 */
	protected $data_resolved = false;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param PTIWEBTECH2025_LHA_Plugin $plugin Main plugin instance.
	 */
	public function __construct( PTIWEBTECH2025_LHA_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Handle non-AJAX POST fallback actions on the load-{page} hook before scripts are enqueued.
	 *
	 * @since 1.0.0
	 */
	public function handle_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$action         = isset( $_POST['ptiwebtech2025_lha_action'] ) ? sanitize_text_field( wp_unslash( $_POST['ptiwebtech2025_lha_action'] ) ) : '';

		if ( 'POST' === $request_method && 'discover_urls' === $action ) {
			$nonce = isset( $_POST['ptiwebtech2025_lha_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ptiwebtech2025_lha_nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'ptiwebtech2025_lha_admin_nonce' ) ) {
				$this->form_error = __( 'Security check failed. Please refresh and try again.', 'pti-link-health-auditor' );
			} else {
				$batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 50;
				$page       = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;

				try {
					$this->initial_results = $this->plugin->discover_urls(
						array(
							'batch_size' => $batch_size,
							'page'       => $page,
						)
					);
					$this->data_resolved   = true;
				} catch ( Exception $e ) {
					$this->form_error = __( 'A processing error occurred during content discovery.', 'pti-link-health-auditor' );
				}
			}
		}
	}

	/**
	 * Retrieve initial results (from POST action or persisted database records).
	 *
	 * @since  1.0.0
	 * @return array|null
	 */
	public function get_initial_results() {
		if ( $this->data_resolved ) {
			return $this->initial_results;
		}

		$db = $this->plugin->get_database();
		if ( null === $this->initial_results && $db->tables_exist() ) {
			$db_summary = $db->get_summary();
			if ( ! empty( $db_summary['total_unique_urls'] ) ) {
				$this->initial_results = array(
					'is_persisted'    => true,
					'posts_processed' => $db_summary['posts_processed'],
					'summary'         => $db_summary,
					'unique_urls'     => $db->get_unique_urls(),
					'references'      => $db->get_references(),
					'unnormalized'    => array(),
				);
			}
		}

		$this->data_resolved = true;
		return $this->initial_results;
	}

	/**
	 * Render the admin dashboard view.
	 *
	 * @since 1.0.0
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'pti-link-health-auditor' ) );
		}

		$discovery_service = $this->plugin->get_content_discovery();
		$total_eligible    = $discovery_service->get_total_eligible_posts();
		$supported_types   = $discovery_service->get_supported_post_types();
		$initial_results   = $this->get_initial_results();
		$form_error        = $this->form_error;

		$db            = $this->plugin->get_database();
		$scanner       = $this->plugin->get_scanner();
		$scan_settings = $scanner->get_settings();
		$scan_state    = $scanner->get_state();
		$db_summary    = $db->get_summary();

		$view_file = PTIWEBTECH2025_LHA_PLUGIN_DIR . 'admin/views/dashboard.php';
		if ( file_exists( $view_file ) ) {
			include $view_file;
		}
	}
}
