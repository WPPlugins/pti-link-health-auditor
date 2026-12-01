<?php
/**
 * Admin dashboard view.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/admin/views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Variables passed from PTIWEBTECH2025_LHA_Admin_Page:
 *
 * @var int        $total_eligible
 * @var array      $supported_types
 * @var array|null $initial_results
 * @var string     $form_error
 * @var array      $scan_settings
 * @var array      $scan_state
 * @var array      $db_summary
 */
?>

<div class="wrap lha-wrap">
	<!-- Standard WordPress screen-reader heading and header-end to anchor WP core admin notices upside. -->
	<h1 class="wp-heading-inline screen-reader-text"><?php esc_html_e( 'PTI Link Health Auditor', 'pti-link-health-auditor' ); ?></h1>
	<hr class="wp-header-end">

	<!-- Plugin Header -->
	<header class="lha-header">
		<div class="lha-header-main">
			<div class="lha-logo-area">
				<span class="dashicons dashicons-admin-links lha-header-icon" aria-hidden="true"></span>
				<div class="lha-title-group">
					<h2 class="lha-title">
						<?php esc_html_e( 'PTI Link Health Auditor', 'pti-link-health-auditor' ); ?>
						<span class="lha-version-badge">v<?php echo esc_html( PTIWEBTECH2025_LHA_VERSION ); ?></span>
					</h2>
					<p class="lha-subtitle">
						<?php esc_html_e( 'Discover, verify, and repair broken links, 404s, and redirects across your WordPress site.', 'pti-link-health-auditor' ); ?>
					</p>
				</div>
			</div>

			<!-- DB Status Bar -->
			<div class="lha-db-status-bar">
				<div class="lha-db-badge">
					<span class="dashicons dashicons-database" aria-hidden="true"></span>
					<span><strong><?php esc_html_e( 'Database Storage:', 'pti-link-health-auditor' ); ?></strong> <span class="lha-status-text-success"><?php esc_html_e( 'Active', 'pti-link-health-auditor' ); ?></span></span>
				</div>
				<div class="lha-db-badge">
					<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
					<span><strong><?php esc_html_e( 'Last Scan:', 'pti-link-health-auditor' ); ?></strong> <span id="lha-last-scan-display"><?php echo ! empty( $db_summary['last_scan_time'] ) ? esc_html( $db_summary['last_scan_time'] ) : esc_html__( 'Never', 'pti-link-health-auditor' ); ?></span></span>
				</div>
				<div class="lha-db-badge">
					<span class="dashicons dashicons-clock" aria-hidden="true"></span>
					<span><strong><?php esc_html_e( 'Schedule:', 'pti-link-health-auditor' ); ?></strong> <span id="lha-schedule-display"><?php echo esc_html( ucfirst( $scan_settings['frequency'] ) ); ?></span></span>
				</div>
			</div>
		</div>

		<div class="lha-notice-banner">
			<span class="lha-notice-icon"><span class="dashicons dashicons-info" aria-hidden="true"></span></span>
			<span>
				<?php
				esc_html_e(
					'External Requests & Privacy Notice: When verifying links, your WordPress server sends outbound HTTP HEAD/GET requests directly to each discovered URL (and any redirect targets) to read HTTP status codes. Remote servers receive your server IP address, the requested URL, and standard HTTP headers (User-Agent and Accept). All scan results are stored locally in your WordPress database; no telemetry is sent to plugin authors.',
					'pti-link-health-auditor'
				);
				?>
			</span>
		</div>
	</header>

	<?php if ( ! empty( $form_error ) ) : ?>
		<div class="notice notice-error is-dismissible">
			<p><?php echo esc_html( $form_error ); ?></p>
		</div>
	<?php endif; ?>

	<!-- Control Panel Card -->
	<section class="lha-card lha-control-panel">
		<div class="lha-card-body">
			<form id="lha-discovery-form" method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=pti-link-health-auditor' ) ); ?>">
				<?php wp_nonce_field( 'ptiwebtech2025_lha_admin_nonce', 'ptiwebtech2025_lha_nonce' ); ?>
				<input type="hidden" name="ptiwebtech2025_lha_action" value="discover_urls" />
				<input type="hidden" id="lha_current_page" name="page" value="1" />

				<div class="lha-controls-grid">
					<div class="lha-control-item">
						<label for="lha_batch_size" class="lha-label">
							<?php esc_html_e( 'Discovery Batch Size', 'pti-link-health-auditor' ); ?>
						</label>
						<select id="lha_batch_size" name="batch_size" class="lha-select">
							<option value="25" <?php selected( $scan_settings['discovery_batch_size'], 25 ); ?>><?php esc_html_e( '25 records', 'pti-link-health-auditor' ); ?></option>
							<option value="50" <?php selected( $scan_settings['discovery_batch_size'], 50 ); ?>><?php esc_html_e( '50 records (Recommended)', 'pti-link-health-auditor' ); ?></option>
							<option value="100" <?php selected( $scan_settings['discovery_batch_size'], 100 ); ?>><?php esc_html_e( '100 records', 'pti-link-health-auditor' ); ?></option>
						</select>
					</div>

					<div class="lha-control-item">
						<label for="lha_verify_batch_size" class="lha-label">
							<?php esc_html_e( 'Verify Batch Size (HTTP)', 'pti-link-health-auditor' ); ?>
						</label>
						<select id="lha_verify_batch_size" class="lha-select">
							<option value="5" <?php selected( $scan_settings['verify_batch_size'], 5 ); ?>><?php esc_html_e( '5 URLs / batch (Safe)', 'pti-link-health-auditor' ); ?></option>
							<option value="10" <?php selected( $scan_settings['verify_batch_size'], 10 ); ?>><?php esc_html_e( '10 URLs / batch', 'pti-link-health-auditor' ); ?></option>
							<option value="20" <?php selected( $scan_settings['verify_batch_size'], 20 ); ?>><?php esc_html_e( '20 URLs / batch', 'pti-link-health-auditor' ); ?></option>
						</select>
					</div>

					<div class="lha-control-item lha-info-item">
						<span class="lha-label"><?php esc_html_e( 'Eligible Content Scope', 'pti-link-health-auditor' ); ?></span>
						<span class="lha-pill">
							<?php
							printf(
								/* translators: 1: eligible post types, 2: total eligible post count */
								esc_html__( '%1$s (%2$d published)', 'pti-link-health-auditor' ),
								esc_html( implode( ', ', $supported_types ) ),
								absint( $total_eligible )
							);
							?>
						</span>
					</div>

					<div class="lha-control-actions">
						<button type="button" id="lha-btn-discover" class="button button-primary lha-action-btn">
							<span class="dashicons dashicons-search" aria-hidden="true"></span>
							<span class="lha-btn-text"><?php esc_html_e( 'Discover URLs', 'pti-link-health-auditor' ); ?></span>
							<span class="lha-spinner" aria-hidden="true"></span>
						</button>

						<button type="button" id="lha-btn-verify" class="button button-secondary lha-action-btn" <?php disabled( empty( $initial_results['unique_urls'] ) ); ?>>
							<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
							<span class="lha-btn-text"><?php esc_html_e( 'Verify Discovered URLs', 'pti-link-health-auditor' ); ?></span>
							<span class="lha-spinner" aria-hidden="true"></span>
						</button>

						<button type="button" id="lha-btn-bg-scan" class="button button-secondary lha-action-btn lha-btn-highlight" title="<?php esc_attr_e( 'Runs full discovery and verification automatically in the background.', 'pti-link-health-auditor' ); ?>">
							<span class="dashicons dashicons-controls-play" aria-hidden="true"></span>
							<span class="lha-btn-text"><?php esc_html_e( 'Background Scan', 'pti-link-health-auditor' ); ?></span>
							<span class="lha-spinner" aria-hidden="true"></span>
						</button>

						<button type="button" id="lha-btn-settings" class="button button-secondary lha-action-btn-icon" title="<?php esc_attr_e( 'Scan & Schedule Settings', 'pti-link-health-auditor' ); ?>" aria-label="<?php esc_attr_e( 'Scan Settings', 'pti-link-health-auditor' ); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span></button>

						<button type="button" id="lha-btn-clear-db" class="button button-link-delete lha-action-btn-icon" title="<?php esc_attr_e( 'Clear All Stored Data', 'pti-link-health-auditor' ); ?>" aria-label="<?php esc_attr_e( 'Clear All Data', 'pti-link-health-auditor' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
					</div>
				</div>
			</form>

			<!-- Background Scan Status & Control Bar -->
			<div id="lha-bg-scan-controls-bar" class="lha-bg-controls-bar" style="display: none;">
				<div class="lha-bg-status-col">
					<span class="dashicons dashicons-update lha-spin-icon" aria-hidden="true"></span>
					<span id="lha-bg-status-label"><?php esc_html_e( 'Background Scan Active...', 'pti-link-health-auditor' ); ?></span>
				</div>
				<div class="lha-bg-actions-col">
					<button type="button" class="button button-small" id="lha-btn-pause-scan">
						<span class="dashicons dashicons-controls-pause" aria-hidden="true"></span> <?php esc_html_e( 'Pause', 'pti-link-health-auditor' ); ?>
					</button>
					<button type="button" class="button button-small" id="lha-btn-resume-scan" style="display: none;">
						<span class="dashicons dashicons-controls-play" aria-hidden="true"></span> <?php esc_html_e( 'Resume', 'pti-link-health-auditor' ); ?>
					</button>
					<button type="button" class="button button-small button-link-delete" id="lha-btn-cancel-scan">
						<span class="dashicons dashicons-dismiss" aria-hidden="true"></span> <?php esc_html_e( 'Cancel', 'pti-link-health-auditor' ); ?>
					</button>
				</div>
			</div>

			<!-- Verification / Scan Progress Indicator -->
			<div id="lha-verify-progress-area" class="lha-verify-progress-area" style="display: none;">
				<div class="lha-progress-header">
					<span class="lha-progress-title">
						<span class="dashicons dashicons-update" aria-hidden="true"></span>
						<span id="lha-progress-status-text"><?php esc_html_e( 'Processing...', 'pti-link-health-auditor' ); ?></span>
					</span>
					<span class="lha-progress-stats">
						<span id="lha-verify-current">0</span> / <span id="lha-verify-total">0</span> (<span id="lha-verify-percent">0%</span>)
					</span>
				</div>
				<div class="lha-progress-track">
					<div id="lha-progress-fill" class="lha-progress-fill" style="width: 0%;"></div>
				</div>
			</div>
		</div>
	</section>

	<!-- Live Status Notification -->
	<div id="lha-status-message" class="lha-status-message" style="display: none;" role="status" aria-live="polite"></div>

	<!-- Discovery Results Area -->
	<section id="lha-results-area" class="lha-results-area" <?php echo empty( $initial_results ) ? 'style="display: none;"' : ''; ?>>

		<!-- Discovery Metric Cards -->
		<div class="lha-metrics-grid">
			<div class="lha-metric-card">
				<div class="lha-metric-icon lha-metric-icon-blue">
					<span class="dashicons dashicons-admin-post" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-posts">
						<?php echo isset( $initial_results['summary']['posts_processed'] ) ? absint( $initial_results['summary']['posts_processed'] ) : 0; ?>
					</span>
					<span class="lha-metric-label"><?php esc_html_e( 'Records Processed', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>

			<div class="lha-metric-card">
				<div class="lha-metric-icon lha-metric-icon-indigo">
					<span class="dashicons dashicons-external" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-references">
						<?php echo isset( $initial_results['summary']['total_references'] ) ? absint( $initial_results['summary']['total_references'] ) : 0; ?>
					</span>
					<span class="lha-metric-label"><?php esc_html_e( 'URL References Extracted', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>

			<div class="lha-metric-card">
				<div class="lha-metric-icon lha-metric-icon-purple">
					<span class="dashicons dashicons-networking" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-unique">
						<?php echo isset( $initial_results['summary']['total_unique_urls'] ) ? absint( $initial_results['summary']['total_unique_urls'] ) : 0; ?>
					</span>
					<span class="lha-metric-label"><?php esc_html_e( 'Unique URLs', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>

			<div class="lha-metric-card">
				<div class="lha-metric-icon lha-metric-icon-amber">
					<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-unnormalized">
						<?php echo isset( $initial_results['summary']['total_unnormalized_urls'] ) ? absint( $initial_results['summary']['total_unnormalized_urls'] ) : 0; ?>
					</span>
					<span class="lha-metric-label"><?php esc_html_e( 'Non-Web / Ignored', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>
		</div>

		<!-- Verification Status Cards (Live Counts) -->
		<div class="lha-metrics-grid lha-verification-metrics">
			<div class="lha-metric-card lha-metric-card-status" data-filter-status="working">
				<div class="lha-metric-icon lha-metric-icon-green">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-working">0</span>
					<span class="lha-metric-label"><?php esc_html_e( 'Working (200 OK)', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>

			<div class="lha-metric-card lha-metric-card-status" data-filter-status="broken">
				<div class="lha-metric-icon lha-metric-icon-red">
					<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-broken">0</span>
					<span class="lha-metric-label"><?php esc_html_e( 'Broken (404 / 5xx)', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>

			<div class="lha-metric-card lha-metric-card-status" data-filter-status="redirect">
				<div class="lha-metric-icon lha-metric-icon-blue">
					<span class="dashicons dashicons-redo" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-redirect">0</span>
					<span class="lha-metric-label"><?php esc_html_e( 'Redirects (301 / 302)', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>

			<div class="lha-metric-card lha-metric-card-status" data-filter-status="warning">
				<div class="lha-metric-icon lha-metric-icon-amber">
					<span class="dashicons dashicons-shield" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-warning">0</span>
					<span class="lha-metric-label"><?php esc_html_e( 'Warnings (403 / SSL)', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>

			<div class="lha-metric-card lha-metric-card-status" data-filter-status="unchecked">
				<div class="lha-metric-icon lha-metric-icon-grey">
					<span class="dashicons dashicons-clock" aria-hidden="true"></span>
				</div>
				<div class="lha-metric-info">
					<span class="lha-metric-number" id="lha-stat-unchecked">0</span>
					<span class="lha-metric-label"><?php esc_html_e( 'Unchecked', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>
		</div>

		<!-- Batch Pagination Bar -->
		<div id="lha-batch-indicator" class="lha-batch-indicator" style="display: none;">
			<div class="lha-batch-progress-text">
				<span class="dashicons dashicons-update" aria-hidden="true"></span>
				<span id="lha-batch-message"></span>
			</div>
			<button type="button" id="lha-btn-next-batch" class="button button-secondary lha-next-batch-btn">
				<?php esc_html_e( 'Discover Next Batch »', 'pti-link-health-auditor' ); ?>
			</button>
		</div>

		<!-- Results Container Card -->
		<div class="lha-card lha-table-card">
			<div class="lha-card-header">
				<div class="lha-tabs-group" role="tablist">
					<button type="button" class="lha-tab-btn lha-tab-active" data-tab="references" role="tab" aria-selected="true">
						<?php esc_html_e( 'Discovered References', 'pti-link-health-auditor' ); ?>
						<span class="lha-tab-count" id="lha-tab-references-count">0</span>
					</button>
					<button type="button" class="lha-tab-btn" data-tab="unique" role="tab" aria-selected="false">
						<?php esc_html_e( 'Unique URL Inventory', 'pti-link-health-auditor' ); ?>
						<span class="lha-tab-count" id="lha-tab-unique-count">0</span>
					</button>
				</div>

				<!-- Verification Status Pill -->
				<div id="lha-global-status-pill" class="lha-status-pill lha-status-unverified" title="<?php esc_attr_e( 'Click Verify Discovered URLs to check live HTTP status.', 'pti-link-health-auditor' ); ?>">
					<span class="dashicons dashicons-clock" aria-hidden="true"></span>
					<span id="lha-global-status-text"><?php esc_html_e( 'Status: Unchecked', 'pti-link-health-auditor' ); ?></span>
				</div>
			</div>

			<!-- Filter Bar -->
			<div class="lha-filter-bar">
				<div class="lha-filter-search">
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<input type="search" id="lha-filter-search-input" placeholder="<?php esc_attr_e( 'Search URL, post title, anchor, or status...', 'pti-link-health-auditor' ); ?>" class="regular-text" />
				</div>
				<div class="lha-filter-type">
					<label for="lha-type-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by URL Type', 'pti-link-health-auditor' ); ?></label>
					<select id="lha-type-filter" class="lha-select">
						<option value=""><?php esc_html_e( 'All URL Types', 'pti-link-health-auditor' ); ?></option>
						<option value="anchor"><?php esc_html_e( 'Anchor Links (<a>)', 'pti-link-health-auditor' ); ?></option>
						<option value="image"><?php esc_html_e( 'Image Sources (<img>)', 'pti-link-health-auditor' ); ?></option>
						<option value="srcset"><?php esc_html_e( 'Responsive Candidates (srcset)', 'pti-link-health-auditor' ); ?></option>
					</select>
				</div>
				<div class="lha-filter-status-select">
					<label for="lha-status-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by HTTP Status', 'pti-link-health-auditor' ); ?></label>
					<select id="lha-status-filter" class="lha-select">
						<option value=""><?php esc_html_e( 'All HTTP Statuses', 'pti-link-health-auditor' ); ?></option>
						<option value="broken"><?php esc_html_e( 'Broken Only (404/5xx)', 'pti-link-health-auditor' ); ?></option>
						<option value="redirect"><?php esc_html_e( 'Redirects Only (301/302)', 'pti-link-health-auditor' ); ?></option>
						<option value="working"><?php esc_html_e( 'Working Only (200 OK)', 'pti-link-health-auditor' ); ?></option>
						<option value="warning"><?php esc_html_e( 'Warnings (403/Timeout/SSL)', 'pti-link-health-auditor' ); ?></option>
						<option value="unchecked"><?php esc_html_e( 'Unchecked Only', 'pti-link-health-auditor' ); ?></option>
					</select>
				</div>
				<div class="lha-filter-stats" id="lha-table-info"></div>
			</div>

			<!-- Tab 1: All References Table -->
			<div id="lha-tab-content-references" class="lha-tab-content lha-tab-content-active">
				<div class="lha-table-responsive">
					<table class="wp-list-table widefat fixed striped table-view-list lha-data-table">
						<thead>
							<tr>
								<th scope="col" class="manage-column lha-col-source"><?php esc_html_e( 'Source Post / Page', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-type"><?php esc_html_e( 'Type', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-url"><?php esc_html_e( 'Extracted URL', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-anchor"><?php esc_html_e( 'Anchor / Alt Text', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-http-status"><?php esc_html_e( 'HTTP Status', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-actions"><?php esc_html_e( 'Actions', 'pti-link-health-auditor' ); ?></th>
							</tr>
						</thead>
						<tbody id="lha-references-tbody">
							<tr>
								<td colspan="6" class="lha-empty-row">
									<?php esc_html_e( 'Click "Discover URLs" above to scan published WordPress content.', 'pti-link-health-auditor' ); ?>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>

			<!-- Tab 2: Unique URLs Inventory Table -->
			<div id="lha-tab-content-unique" class="lha-tab-content" style="display: none;">
				<div class="lha-table-responsive">
					<table class="wp-list-table widefat fixed striped table-view-list lha-data-table">
						<thead>
							<tr>
								<th scope="col" class="manage-column lha-col-unique-key"><?php esc_html_e( 'Normalized Comparison Key', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-types"><?php esc_html_e( 'Types', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-http-status"><?php esc_html_e( 'HTTP Status', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-count"><?php esc_html_e( 'Occurrences', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-posts-count"><?php esc_html_e( 'Posts', 'pti-link-health-auditor' ); ?></th>
								<th scope="col" class="manage-column lha-col-details"><?php esc_html_e( 'Source Posts / Actions', 'pti-link-health-auditor' ); ?></th>
							</tr>
						</thead>
						<tbody id="lha-unique-tbody">
							<tr>
								<td colspan="6" class="lha-empty-row">
									<?php esc_html_e( 'Click "Discover URLs" above to scan published WordPress content.', 'pti-link-health-auditor' ); ?>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>

			<!-- Table Footer with Pagination Controls -->
			<div class="lha-table-footer">
				<div class="lha-pagination-info" id="lha-pagination-info"></div>
				<div class="lha-pagination-controls" id="lha-pagination-controls">
					<button type="button" class="button" id="lha-page-prev" disabled="disabled">
						<?php esc_html_e( '« Previous', 'pti-link-health-auditor' ); ?>
					</button>
					<span class="lha-page-number" id="lha-current-page-num">1</span>
					<button type="button" class="button" id="lha-page-next" disabled="disabled">
						<?php esc_html_e( 'Next »', 'pti-link-health-auditor' ); ?>
					</button>
				</div>
			</div>

		</div>
	</section>

	<!-- Link Repair Modal Dialog -->
	<div id="lha-repair-modal" class="lha-modal-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="lha-repair-modal-title">
		<div class="lha-modal-container">
			<div class="lha-modal-header">
				<div class="lha-modal-title-wrap">
					<span class="dashicons dashicons-admin-links lha-modal-icon" aria-hidden="true"></span>
					<h2 id="lha-repair-modal-title" class="lha-modal-title"><?php esc_html_e( 'Repair Link URL', 'pti-link-health-auditor' ); ?></h2>
				</div>
				<button type="button" class="lha-modal-close" id="lha-modal-close-btn" aria-label="<?php esc_attr_e( 'Close', 'pti-link-health-auditor' ); ?>">&times;</button>
			</div>

			<div class="lha-modal-body">
				<div id="lha-modal-notice" class="lha-modal-notice" style="display: none;" role="alert"></div>

				<!-- Source Context Info -->
				<div class="lha-modal-context-box">
					<div class="lha-context-row">
						<span class="lha-context-label"><?php esc_html_e( 'Target Scope:', 'pti-link-health-auditor' ); ?></span>
						<span id="lha-modal-target-desc" class="lha-context-val"></span>
					</div>
					<div class="lha-context-row">
						<span class="lha-context-label"><?php esc_html_e( 'Current URL:', 'pti-link-health-auditor' ); ?></span>
						<code id="lha-modal-old-url-display" class="lha-modal-code"></code>
					</div>
					<div class="lha-context-row" id="lha-modal-redirect-suggestion-wrap" style="display: none;">
						<span class="lha-context-label"><?php esc_html_e( 'Redirect Target:', 'pti-link-health-auditor' ); ?></span>
						<span class="lha-redirect-suggest-box">
							<code id="lha-modal-redirect-target-url" class="lha-modal-code lha-code-suggest"></code>
							<button type="button" class="button button-small" id="lha-btn-use-redirect-target">
								<span class="dashicons dashicons-arrow-down-alt" aria-hidden="true"></span> <?php esc_html_e( 'Use Target', 'pti-link-health-auditor' ); ?>
							</button>
						</span>
					</div>
				</div>

				<form id="lha-repair-form">
					<input type="hidden" id="lha-repair-post-id" value="" />
					<input type="hidden" id="lha-repair-old-url" value="" />
					<input type="hidden" id="lha-repair-scope" value="single" />
					<input type="hidden" id="lha-repair-post-ids" value="" />

					<div class="lha-form-field">
						<label for="lha-repair-new-url" class="lha-form-label">
							<strong><?php esc_html_e( 'New Replacement URL:', 'pti-link-health-auditor' ); ?></strong>
						</label>
						<input type="text" id="lha-repair-new-url" class="large-text lha-input" placeholder="https://example.com/new-url" required="required" autocomplete="off" />
						<p class="description">
							<?php esc_html_e( 'Enter the valid replacement URL. WordPress post content and block comments will be updated safely.', 'pti-link-health-auditor' ); ?>
						</p>
					</div>
				</form>
			</div>

			<div class="lha-modal-footer">
				<div class="lha-modal-actions-left">
					<button type="button" class="button button-link-delete" id="lha-modal-unlink-btn">
						<span class="dashicons dashicons-editor-unlink" aria-hidden="true"></span> <?php esc_html_e( 'Unlink (Remove Link)', 'pti-link-health-auditor' ); ?>
					</button>
				</div>
				<div class="lha-modal-actions-right">
					<button type="button" class="button button-secondary" id="lha-modal-cancel-btn">
						<?php esc_html_e( 'Cancel', 'pti-link-health-auditor' ); ?>
					</button>
					<button type="button" class="button button-primary" id="lha-modal-submit-btn">
						<span class="dashicons dashicons-saved" aria-hidden="true"></span>
						<span class="lha-submit-text"><?php esc_html_e( 'Update Link', 'pti-link-health-auditor' ); ?></span>
						<span class="lha-spinner" aria-hidden="true" style="display: none;"></span>
					</button>
				</div>
			</div>
		</div>
	</div>

	<!-- Scanner & Schedule Settings Modal -->
	<div id="lha-settings-modal" class="lha-modal-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="lha-settings-modal-title">
		<div class="lha-modal-container lha-modal-sm">
			<div class="lha-modal-header">
				<div class="lha-modal-title-wrap">
					<span class="dashicons dashicons-admin-settings lha-modal-icon" aria-hidden="true"></span>
					<h2 id="lha-settings-modal-title" class="lha-modal-title"><?php esc_html_e( 'Scan & Schedule Settings', 'pti-link-health-auditor' ); ?></h2>
				</div>
				<button type="button" class="lha-modal-close" id="lha-settings-modal-close-btn" aria-label="<?php esc_attr_e( 'Close', 'pti-link-health-auditor' ); ?>">&times;</button>
			</div>

			<div class="lha-modal-body">
				<form id="lha-settings-form">
					<div class="lha-form-field">
						<label for="lha_setting_frequency" class="lha-form-label">
							<strong><?php esc_html_e( 'Automated Scan Frequency (WP-Cron):', 'pti-link-health-auditor' ); ?></strong>
						</label>
						<select id="lha_setting_frequency" class="lha-select widefat">
							<option value="manual" <?php selected( $scan_settings['frequency'], 'manual' ); ?>><?php esc_html_e( 'Manual Only (Disabled)', 'pti-link-health-auditor' ); ?></option>
							<option value="hourly" <?php selected( $scan_settings['frequency'], 'hourly' ); ?>><?php esc_html_e( 'Once Hourly', 'pti-link-health-auditor' ); ?></option>
							<option value="twicedaily" <?php selected( $scan_settings['frequency'], 'twicedaily' ); ?>><?php esc_html_e( 'Twice Daily', 'pti-link-health-auditor' ); ?></option>
							<option value="daily" <?php selected( $scan_settings['frequency'], 'daily' ); ?>><?php esc_html_e( 'Once Daily', 'pti-link-health-auditor' ); ?></option>
							<option value="weekly" <?php selected( $scan_settings['frequency'], 'weekly' ); ?>><?php esc_html_e( 'Once Weekly', 'pti-link-health-auditor' ); ?></option>
						</select>
						<p class="description">
							<?php esc_html_e( 'Scheduled scans run automatically via WordPress WP-Cron and persist results to the database.', 'pti-link-health-auditor' ); ?>
						</p>
					</div>

					<div class="lha-form-field">
						<label for="lha_setting_discovery_batch" class="lha-form-label">
							<strong><?php esc_html_e( 'Content Discovery Batch Size:', 'pti-link-health-auditor' ); ?></strong>
						</label>
						<select id="lha_setting_discovery_batch" class="lha-select widefat">
							<option value="25" <?php selected( $scan_settings['discovery_batch_size'], 25 ); ?>>25 <?php esc_html_e( 'posts per batch', 'pti-link-health-auditor' ); ?></option>
							<option value="50" <?php selected( $scan_settings['discovery_batch_size'], 50 ); ?>>50 <?php esc_html_e( 'posts per batch (Recommended)', 'pti-link-health-auditor' ); ?></option>
							<option value="100" <?php selected( $scan_settings['discovery_batch_size'], 100 ); ?>>100 <?php esc_html_e( 'posts per batch', 'pti-link-health-auditor' ); ?></option>
						</select>
					</div>

					<div class="lha-form-field">
						<label for="lha_setting_verify_batch" class="lha-form-label">
							<strong><?php esc_html_e( 'HTTP Verification Micro-Batch Size:', 'pti-link-health-auditor' ); ?></strong>
						</label>
						<select id="lha_setting_verify_batch" class="lha-select widefat">
							<option value="5" <?php selected( $scan_settings['verify_batch_size'], 5 ); ?>>5 <?php esc_html_e( 'URLs per batch (Safe / Shared Hosts)', 'pti-link-health-auditor' ); ?></option>
							<option value="10" <?php selected( $scan_settings['verify_batch_size'], 10 ); ?>>10 <?php esc_html_e( 'URLs per batch (Recommended)', 'pti-link-health-auditor' ); ?></option>
							<option value="20" <?php selected( $scan_settings['verify_batch_size'], 20 ); ?>>20 <?php esc_html_e( 'URLs per batch', 'pti-link-health-auditor' ); ?></option>
						</select>
					</div>

					<div class="lha-form-field">
						<label for="lha_setting_timeout" class="lha-form-label">
							<strong><?php esc_html_e( 'HTTP Connection Timeout (seconds):', 'pti-link-health-auditor' ); ?></strong>
						</label>
						<input type="number" id="lha_setting_timeout" min="3" max="60" value="<?php echo esc_attr( $scan_settings['request_timeout'] ); ?>" class="small-text" />
						<p class="description">
							<?php esc_html_e( 'Maximum seconds to wait for a remote server before declaring a timeout warning.', 'pti-link-health-auditor' ); ?>
						</p>
					</div>

					<div class="lha-form-field lha-checkbox-field">
						<label for="lha_setting_auto_verify">
							<input type="checkbox" id="lha_setting_auto_verify" value="1" <?php checked( $scan_settings['auto_verify'] ); ?> />
							<strong><?php esc_html_e( 'Automatically verify HTTP link status after discovery completes', 'pti-link-health-auditor' ); ?></strong>
						</label>
					</div>
				</form>
			</div>

			<div class="lha-modal-footer">
				<div class="lha-modal-actions-right">
					<button type="button" class="button button-secondary" id="lha-settings-cancel-btn">
						<?php esc_html_e( 'Cancel', 'pti-link-health-auditor' ); ?>
					</button>
					<button type="button" class="button button-primary" id="lha-btn-save-settings">
						<span class="dashicons dashicons-saved" aria-hidden="true"></span>
						<span class="lha-submit-text"><?php esc_html_e( 'Save Settings', 'pti-link-health-auditor' ); ?></span>
						<span class="lha-spinner" aria-hidden="true" style="display: none;"></span>
					</button>
				</div>
			</div>
		</div>
	</div>
</div>
