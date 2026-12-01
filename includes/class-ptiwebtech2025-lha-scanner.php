<?php
/**
 * Automated Background Scanner and WP-Cron Engine.
 *
 * Coordinates non-blocking background discovery, automated micro-batched
 * link verification, WP-Cron scheduling, and scan state persistence.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Background scanner engine class.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_Scanner {

	/**
	 * State option key in wp_options.
	 *
	 * @since 1.0.0
	 */
	const STATE_OPTION = 'ptiwebtech2025_lha_scan_state';

	/**
	 * Settings option key in wp_options.
	 *
	 * @since 1.0.0
	 */
	const SETTINGS_OPTION = 'ptiwebtech2025_lha_settings';

	/**
	 * WP-Cron action hook name.
	 *
	 * @since 1.0.0
	 */
	const CRON_HOOK = 'ptiwebtech2025_lha_scheduled_scan_cron';

	/**
	 * Transient lock key for cron concurrency prevention.
	 *
	 * @since 1.0.0
	 */
	const CRON_LOCK_TRANSIENT = 'ptiwebtech2025_lha_cron_lock';

	/**
	 * Main plugin instance.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Plugin
	 */
	protected $plugin;

	/**
	 * Database service instance.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_Database
	 */
	protected $database;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param PTIWEBTECH2025_LHA_Plugin   $plugin   The orchestrator plugin instance.
	 * @param PTIWEBTECH2025_LHA_Database $database The database service instance.
	 */
	public function __construct( PTIWEBTECH2025_LHA_Plugin $plugin, PTIWEBTECH2025_LHA_Database $database ) {
		$this->plugin   = $plugin;
		$this->database = $database;
	}

	/**
	 * Register cron action hook.
	 *
	 * @since 1.0.0
	 */
	public function init_cron_hooks() {
		add_action( self::CRON_HOOK, array( $this, 'handle_cron_event' ) );
	}

	/**
	 * Get stored plugin settings with defaults.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public function get_settings() {
		$defaults = array(
			'frequency'            => 'manual', // Valid values: manual, hourly, twicedaily, daily, weekly.
			'discovery_batch_size' => 50,
			'verify_batch_size'    => 10,
			'auto_verify'          => true,
			'request_timeout'      => 10,
		);

		$settings = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, $defaults );
	}

	/**
	 * Save scanner settings and update WP-Cron scheduling.
	 *
	 * @since  1.0.0
	 * @param  array $new_settings Settings to update.
	 * @return array Updated settings.
	 */
	public function save_settings( array $new_settings ) {
		$current = $this->get_settings();

		if ( isset( $new_settings['frequency'] ) ) {
			$freq = sanitize_key( $new_settings['frequency'] );
			if ( in_array( $freq, array( 'manual', 'hourly', 'twicedaily', 'daily', 'weekly' ), true ) ) {
				$current['frequency'] = $freq;
			}
		}

		if ( isset( $new_settings['discovery_batch_size'] ) ) {
			$batch = absint( $new_settings['discovery_batch_size'] );
			if ( $batch > 0 && $batch <= 200 ) {
				$current['discovery_batch_size'] = $batch;
			}
		}

		if ( isset( $new_settings['verify_batch_size'] ) ) {
			$vbatch = absint( $new_settings['verify_batch_size'] );
			if ( $vbatch > 0 && $vbatch <= 50 ) {
				$current['verify_batch_size'] = $vbatch;
			}
		}

		if ( isset( $new_settings['auto_verify'] ) ) {
			$current['auto_verify'] = ! empty( $new_settings['auto_verify'] );
		}

		if ( isset( $new_settings['request_timeout'] ) ) {
			$timeout = absint( $new_settings['request_timeout'] );
			if ( $timeout >= 3 && $timeout <= 60 ) {
				$current['request_timeout'] = $timeout;
			}
		}

		update_option( self::SETTINGS_OPTION, $current );
		$this->update_cron_schedule( $current['frequency'] );

		return $current;
	}

	/**
	 * Update WP-Cron scheduled event based on frequency setting.
	 *
	 * @since 1.0.0
	 * @param string $frequency 'manual', 'hourly', 'twicedaily', 'daily', or 'weekly'.
	 */
	public function update_cron_schedule( $frequency ) {
		wp_clear_scheduled_hook( self::CRON_HOOK );

		$schedules = wp_get_schedules();
		if ( 'manual' !== $frequency && is_array( $schedules ) && isset( $schedules[ $frequency ] ) ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, $frequency, self::CRON_HOOK );
			}
		}
	}

	/**
	 * Get current background scan state.
	 *
	 * @since  1.0.0
	 * @return array State data.
	 */
	public function get_state() {
		$default_state = array(
			'status'               => 'idle', // Valid values: idle, scanning, verifying, paused, completed, cancelled, error.
			'current_page'         => 1,
			'total_pages'          => 0,
			'posts_scanned'        => 0,
			'total_posts'          => 0,
			'urls_found'           => 0,
			'urls_verified'        => 0,
			'total_urls_to_verify' => 0,
			'start_time'           => 0,
			'last_update'          => 0,
			'message'              => '',
			'error'                => '',
		);

		$state = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}

		return wp_parse_args( $state, $default_state );
	}

	/**
	 * Update scan state.
	 *
	 * @since  1.0.0
	 * @param  array $new_state State values to merge.
	 * @return array Full updated state.
	 */
	protected function update_state( array $new_state ) {
		$state                 = $this->get_state();
		$merged                = array_merge( $state, $new_state );
		$merged['last_update'] = time();

		update_option( self::STATE_OPTION, $merged );
		return $merged;
	}

	/**
	 * Initiate a new full background scan.
	 *
	 * @since  1.0.0
	 * @param  bool $auto_verify Whether to automatically verify links after discovery.
	 * @return array New state.
	 */
	public function start_scan( $auto_verify = true ) {
		$discovery_service = $this->plugin->get_content_discovery();
		$total_posts       = $discovery_service->get_total_eligible_posts();
		$settings          = $this->get_settings();
		$batch_size        = $settings['discovery_batch_size'];
		$total_pages       = ( $total_posts > 0 ) ? (int) ceil( $total_posts / $batch_size ) : 1;

		$initial_state = array(
			'status'               => 'scanning',
			'current_page'         => 1,
			'total_pages'          => $total_pages,
			'posts_scanned'        => 0,
			'total_posts'          => $total_posts,
			'urls_found'           => 0,
			'urls_verified'        => 0,
			'total_urls_to_verify' => 0,
			'start_time'           => time(),
			'last_update'          => time(),
			'auto_verify'          => (bool) $auto_verify,
			'message'              => sprintf(
				/* translators: 1: total eligible posts */
				__( 'Starting content discovery for %d published posts...', 'pti-link-health-auditor' ),
				$total_posts
			),
			'error'                => '',
		);

		update_option( self::STATE_OPTION, $initial_state );
		return $initial_state;
	}

	/**
	 * Pause active background scan.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public function pause_scan() {
		return $this->update_state(
			array(
				'status'  => 'paused',
				'message' => __( 'Scan paused by administrator.', 'pti-link-health-auditor' ),
			)
		);
	}

	/**
	 * Resume paused background scan.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public function resume_scan() {
		$state = $this->get_state();
		if ( 'paused' !== $state['status'] ) {
			return $state;
		}

		$next_status = ( $state['posts_scanned'] < $state['total_posts'] && $state['current_page'] <= $state['total_pages'] ) ? 'scanning' : 'verifying';

		return $this->update_state(
			array(
				'status'  => $next_status,
				'message' => __( 'Resuming scan...', 'pti-link-health-auditor' ),
			)
		);
	}

	/**
	 * Cancel / Reset active background scan.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public function cancel_scan() {
		return $this->update_state(
			array(
				'status'  => 'cancelled',
				'message' => __( 'Scan cancelled.', 'pti-link-health-auditor' ),
			)
		);
	}

	/**
	 * Process a single discovery batch in the background.
	 *
	 * @since  1.0.0
	 * @return array Updated progress state.
	 */
	public function process_discovery_step() {
		$state = $this->get_state();

		if ( 'scanning' !== $state['status'] ) {
			return $state;
		}

		$settings   = $this->get_settings();
		$batch_size = $settings['discovery_batch_size'];
		$page       = $state['current_page'];

		try {
			// Discover batch via plugin orchestrator (which also persists to database).
			$discovery_results = $this->plugin->discover_urls(
				array(
					'batch_size' => $batch_size,
					'page'       => $page,
				)
			);

			$posts_in_batch = isset( $discovery_results['posts_processed'] ) ? (int) $discovery_results['posts_processed'] : 0;
			$new_scanned    = $state['posts_scanned'] + $posts_in_batch;
			$new_found      = $state['urls_found'] + ( isset( $discovery_results['references'] ) ? count( $discovery_results['references'] ) : 0 );
			$pagination     = isset( $discovery_results['pagination'] ) ? $discovery_results['pagination'] : array();
			$has_more       = ! empty( $pagination['has_more'] );

			if ( $has_more && $page < $state['total_pages'] ) {
				$next_page = $page + 1;
				return $this->update_state(
					array(
						'current_page'  => $next_page,
						'posts_scanned' => $new_scanned,
						'urls_found'    => $new_found,
						'message'       => sprintf(
							/* translators: 1: current page, 2: total pages, 3: scanned count, 4: total count */
							__( 'Discovered batch %1$d of %2$d (%3$d of %4$d posts processed)...', 'pti-link-health-auditor' ),
							$page,
							$state['total_pages'],
							$new_scanned,
							$state['total_posts']
						),
					)
				);
			} else {
				// Discovery stage completed.
				$auto_verify = ! empty( $state['auto_verify'] );
				if ( $auto_verify ) {
					$unverified_count = $this->database->get_unverified_count();
					return $this->update_state(
						array(
							'status'               => 'verifying',
							'posts_scanned'        => $state['total_posts'],
							'urls_found'           => $new_found,
							'total_urls_to_verify' => $unverified_count,
							'urls_verified'        => 0,
							'message'              => sprintf(
								/* translators: 1: total URLs to verify */
								__( 'Content discovery complete. Beginning verification of %d unique URLs...', 'pti-link-health-auditor' ),
								$unverified_count
							),
						)
					);
				} else {
					return $this->update_state(
						array(
							'status'        => 'completed',
							'posts_scanned' => $state['total_posts'],
							'urls_found'    => $new_found,
							'message'       => __( 'Content discovery completed successfully.', 'pti-link-health-auditor' ),
						)
					);
				}
			}
		} catch ( Exception $e ) {
			return $this->update_state(
				array(
					'status'  => 'error',
					'error'   => 'discovery_error',
					'message' => __( 'An error occurred during content discovery.', 'pti-link-health-auditor' ),
				)
			);
		}
	}

	/**
	 * Process a single link verification batch in the background.
	 *
	 * @since  1.0.0
	 * @return array Updated progress state.
	 */
	public function process_verification_step() {
		$state = $this->get_state();

		if ( 'verifying' !== $state['status'] ) {
			return $state;
		}

		$settings   = $this->get_settings();
		$batch_size = $settings['verify_batch_size'];

		// Fetch unverified records from database.
		$unverified_urls = $this->database->get_unverified_urls( $batch_size );

		if ( empty( $unverified_urls ) ) {
			return $this->update_state(
				array(
					'status'  => 'completed',
					'message' => __( 'All discovered URLs have been verified successfully.', 'pti-link-health-auditor' ),
				)
			);
		}

		$urls_to_verify = array();
		foreach ( $unverified_urls as $item ) {
			$urls_to_verify[] = array(
				'comparison_key' => $item['comparison_key'],
				'normalized_url' => $item['normalized_url'],
			);
		}

		$verifier      = $this->plugin->get_link_verifier();
		$batch_results = $verifier->verify_urls( $urls_to_verify, array( 'timeout' => $settings['request_timeout'] ) );
		$updated_count = $this->database->update_batch_verifications( $batch_results );

		$new_verified    = $state['urls_verified'] + count( $unverified_urls );
		$unverified_left = $this->database->get_unverified_count();

		if ( 0 === $unverified_left || 0 === $updated_count ) {
			return $this->update_state(
				array(
					'status'        => 'completed',
					'urls_verified' => $new_verified,
					'message'       => sprintf(
						/* translators: 1: verified count */
						__( 'Verification complete! Checked %d URLs.', 'pti-link-health-auditor' ),
						$new_verified
					),
				)
			);
		} else {
			return $this->update_state(
				array(
					'urls_verified' => $new_verified,
					'message'       => sprintf(
						/* translators: 1: verified count, 2: total count, 3: remaining count */
						__( 'Verified %1$d of %2$d URLs (%3$d remaining)...', 'pti-link-health-auditor' ),
						$new_verified,
						$state['total_urls_to_verify'],
						$unverified_left
					),
				)
			);
		}
	}

	/**
	 * Step runner: automatically executes the appropriate next step based on state.
	 *
	 * Used by browser continuous polling and WP-Cron worker loops.
	 *
	 * @since  1.0.0
	 * @return array Updated progress state.
	 */
	public function process_background_step() {
		$state = $this->get_state();

		if ( 'scanning' === $state['status'] ) {
			return $this->process_discovery_step();
		} elseif ( 'verifying' === $state['status'] ) {
			return $this->process_verification_step();
		}

		return $state;
	}

	/**
	 * Cron execution handler for scheduled scans.
	 *
	 * Executes bounded steps within a time budget (20 seconds) to prevent server timeouts.
	 *
	 * @since 1.0.0
	 */
	public function handle_cron_event() {
		if ( get_transient( self::CRON_LOCK_TRANSIENT ) ) {
			return;
		}
		set_transient( self::CRON_LOCK_TRANSIENT, 1, 30 );

		$state = $this->get_state();

		// If idle or completed, initiate fresh scan.
		if ( in_array( $state['status'], array( 'idle', 'completed', 'cancelled' ), true ) ) {
			$this->start_scan( true );
		}

		$start_time = time();
		$max_time   = 20; // 20 seconds maximum per cron execution.
		$max_steps  = 50;
		$steps      = 0;

		while ( ( time() - $start_time ) < $max_time && $steps < $max_steps ) {
			$new_state = $this->process_background_step();
			++$steps;

			if ( in_array( $new_state['status'], array( 'completed', 'paused', 'cancelled', 'error' ), true ) ) {
				break;
			}
		}

		delete_transient( self::CRON_LOCK_TRANSIENT );
	}
}
