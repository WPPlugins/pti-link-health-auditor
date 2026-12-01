<?php
/**
 * Link Verification Engine.
 *
 * Performs safe HTTP verification of URLs using WordPress Core HTTP APIs.
 * Supports HEAD requests with GET fallback, redirect detection, latency tracking,
 * SSRF protection, and broken-link classification.
 *
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link Verifier class.
 *
 * @since      1.0.0
 * @package    PTI_Link_Health_Auditor
 * @subpackage PTI_Link_Health_Auditor/includes
 * @author     ptiwebtech2025
 */
class PTIWEBTECH2025_LHA_Link_Verifier {

	/**
	 * Default request timeout in seconds.
	 *
	 * @since 1.0.0
	 * @var   int
	 */
	const DEFAULT_TIMEOUT = 10;

	/**
	 * Maximum redirects to follow.
	 *
	 * @since 1.0.0
	 * @var   int
	 */
	const DEFAULT_MAX_REDIRECTS = 5;

	/**
	 * Reference to normalizer for relative redirect resolution.
	 *
	 * @since 1.0.0
	 * @var   PTIWEBTECH2025_LHA_URL_Normalizer|null
	 */
	protected $normalizer = null;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param PTIWEBTECH2025_LHA_URL_Normalizer|null $normalizer Optional normalizer instance.
	 */
	public function __construct( $normalizer = null ) {
		$this->normalizer = $normalizer ? $normalizer : new PTIWEBTECH2025_LHA_URL_Normalizer();
	}

	/**
	 * Get the User-Agent string for verification requests.
	 *
	 * Minimizes transmitted metadata by omitting WordPress version and site URL.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public function get_user_agent() {
		$version       = defined( 'PTIWEBTECH2025_LHA_VERSION' ) ? PTIWEBTECH2025_LHA_VERSION : '1.0.0';
		$default_agent = sprintf(
			'Mozilla/5.0 (compatible; PTILinkHealthAuditor/%s)',
			$version
		);

		/**
		 * Filter user agent for link checking.
		 *
		 * @since 1.0.0
		 * @param string $default_agent The default user agent.
		 */
		return apply_filters( 'ptiwebtech2025_lha_http_verify_user_agent', $default_agent );
	}

	/**
	 * Get request timeout in seconds, clamped between 3 and 60 seconds.
	 *
	 * @since  1.0.0
	 * @return int
	 */
	public function get_timeout() {
		/**
		 * Filter the HTTP request timeout in seconds.
		 *
		 * @since 1.0.0
		 * @param int $timeout Timeout in seconds (default: 10).
		 */
		$timeout = (int) apply_filters( 'ptiwebtech2025_lha_http_verify_timeout', self::DEFAULT_TIMEOUT );
		return max( 3, min( 60, $timeout ) );
	}

	/**
	 * Validate a URL before making an outbound HTTP request to prevent SSRF.
	 *
	 * Enforces HTTP/HTTPS schemes, rejects embedded userinfo, validates with WordPress
	 * core wp_http_validate_url(), and blocks loopback, link-local/metadata, and private IP ranges.
	 *
	 * @since  1.0.0
	 * @param  string $url URL to validate.
	 * @return true|WP_Error True if safe to request, WP_Error otherwise.
	 */
	public function validate_request_url( $url ) {
		$url = trim( (string) $url );

		if ( empty( $url ) || ! preg_match( '#^https?://#i', $url ) ) {
			return new WP_Error(
				'invalid_scheme',
				__( 'URL is empty or does not use HTTP/HTTPS protocol.', 'pti-link-health-auditor' )
			);
		}

		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) || empty( $parsed['scheme'] ) ) {
			return new WP_Error(
				'invalid_url',
				__( 'URL could not be parsed into a valid host structure.', 'pti-link-health-auditor' )
			);
		}

		$scheme = strtolower( $parsed['scheme'] );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return new WP_Error(
				'invalid_scheme',
				__( 'Only HTTP and HTTPS URLs are permitted for verification.', 'pti-link-health-auditor' )
			);
		}

		if ( ! empty( $parsed['user'] ) || ! empty( $parsed['pass'] ) ) {
			return new WP_Error(
				'userinfo_disallowed',
				__( 'URLs containing embedded credentials are not permitted.', 'pti-link-health-auditor' )
			);
		}

		if ( function_exists( 'wp_http_validate_url' ) && false === wp_http_validate_url( $url ) ) {
			return new WP_Error(
				'unsafe_url',
				__( 'URL was rejected as unsafe for outbound HTTP requests.', 'pti-link-health-auditor' )
			);
		}

		$host = strtolower( trim( $parsed['host'], '[]' ) );

		/**
		 * Filters whether an internal/private host is explicitly permitted for link verification.
		 *
		 * @since 1.0.0
		 * @param bool   $allow Whether to allow the internal host. Default false.
		 * @param string $host  Normalized target hostname or IP.
		 * @param string $url   Full target URL.
		 */
		$is_explicitly_allowed = (bool) apply_filters( 'ptiwebtech2025_lha_allow_internal_host', false, $host, $url );
		if ( ! $is_explicitly_allowed ) {
			if ( in_array( $host, array( 'localhost', '0.0.0.0' ), true ) || '.local' === substr( $host, -6 ) || '.internal' === substr( $host, -9 ) || '.localhost' === substr( $host, -10 ) ) {
				return new WP_Error(
					'unsafe_host',
					__( 'Requests to internal or loopback hostnames are blocked for security.', 'pti-link-health-auditor' )
				);
			}

			if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
				if ( false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return new WP_Error(
						'unsafe_ip',
						__( 'Requests to private, loopback, or reserved IP addresses are blocked for security.', 'pti-link-health-auditor' )
					);
				}
			} elseif ( function_exists( 'gethostbynamel' ) ) {
				$resolved_ips = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS failure is handled cleanly by wp_safe_remote_head.
				if ( is_array( $resolved_ips ) ) {
					foreach ( $resolved_ips as $resolved_ip ) {
						if ( false === filter_var( $resolved_ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
							return new WP_Error(
								'unsafe_resolved_ip',
								__( 'Target host resolves to a private or reserved IP address and was blocked for security.', 'pti-link-health-auditor' )
							);
						}
					}
				}
			}
		}

		return true;
	}

	/**
	 * Verify a single URL.
	 *
	 * @since  1.0.0
	 * @param  string $url     The URL to check.
	 * @param  array  $options Optional options (timeout, max_redirects).
	 * @return array Structured verification result.
	 */
	public function verify_url( $url, $options = array() ) {
		$url = trim( (string) $url );

		$result = array(
			'url'               => $url,
			'status_code'       => 0,
			'status_text'       => '',
			'status_group'      => 'unknown',
			'is_broken'         => false,
			'is_redirect'       => false,
			'redirect_url'      => '',
			'redirect_count'    => 0,
			'final_status_code' => 0,
			'response_time_ms'  => 0,
			'error_code'        => '',
			'error_message'     => '',
			'http_method'       => 'HEAD',
			'verified_at'       => function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ),
		);

		// Validate initial URL before making any network request.
		$validation = $this->validate_request_url( $url );
		if ( is_wp_error( $validation ) ) {
			$result['status_group']  = 'invalid';
			$result['status_text']   = __( 'Invalid or Unsafe URL', 'pti-link-health-auditor' );
			$result['error_code']    = $validation->get_error_code();
			$result['error_message'] = $validation->get_error_message();
			return $result;
		}

		$timeout       = isset( $options['timeout'] ) ? max( 3, min( 60, absint( $options['timeout'] ) ) ) : $this->get_timeout();
		$max_redirects = isset( $options['max_redirects'] ) ? min( 10, absint( $options['max_redirects'] ) ) : self::DEFAULT_MAX_REDIRECTS;
		$user_agent    = $this->get_user_agent();

		$current_url    = $url;
		$redirect_count = 0;
		$chain          = array();
		$start_total    = microtime( true );
		$exceeded_hops  = false;

		while ( $redirect_count <= $max_redirects ) {
			$request_args = array(
				'timeout'            => $timeout,
				'redirection'        => 0, // Manual redirect inspection.
				'reject_unsafe_urls' => true,
				'user-agent'         => $user_agent,
				'sslverify'          => true,
				'headers'            => array(
					'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
				),
			);

			$start_req = microtime( true );
			$method    = 'HEAD';

			// 1. Try lightweight safe HEAD request.
			$response = wp_safe_remote_head( $current_url, $request_args );

			// 2. Fallback to safe GET if HEAD is rejected (400, 405, 501).
			$code = ! is_wp_error( $response ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
			if ( ! is_wp_error( $response ) && in_array( $code, array( 400, 405, 501 ), true ) ) {
				$method                           = 'GET';
				$request_args['headers']['Range'] = 'bytes=0-1024'; // Do not download large payloads.
				$response                         = wp_safe_remote_get( $current_url, $request_args );
				$code                             = ! is_wp_error( $response ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
			}

			$req_latency = round( ( microtime( true ) - $start_req ) * 1000 );

			// Handle network / transport errors.
			if ( is_wp_error( $response ) ) {
				$err_code = $response->get_error_code();
				$err_msg  = $response->get_error_message();

				$classified = $this->classify_transport_error( $err_code, $err_msg );

				$result['status_code']      = 0;
				$result['status_group']     = $classified['group'];
				$result['status_text']      = $classified['text'];
				$result['error_code']       = $err_code;
				$result['error_message']    = $err_msg;
				$result['is_broken']        = ( 'broken' === $classified['group'] );
				$result['response_time_ms'] = round( ( microtime( true ) - $start_total ) * 1000 );
				$result['http_method']      = $method;

				return $result;
			}

			$status_text = wp_remote_retrieve_response_message( $response );
			if ( empty( $status_text ) ) {
				$status_text = $this->get_default_status_message( $code );
			}

			// Record step in chain.
			$chain[] = array(
				'url'         => $current_url,
				'code'        => $code,
				'status_text' => $status_text,
				'latency'     => $req_latency,
				'method'      => $method,
			);

			// Check for 3xx redirect.
			if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				$location = wp_remote_retrieve_header( $response, 'location' );
				if ( is_array( $location ) ) {
					$location = reset( $location );
				}

				if ( ! empty( $location ) ) {
					// Resolve target if location is root-relative or relative.
					$resolved_target = $this->normalizer->resolve_relative_url( $location, $current_url );

					// Validate redirect target against SSRF and unsafe schemes before following.
					$target_validation = $this->validate_request_url( $resolved_target );
					if ( is_wp_error( $target_validation ) ) {
						$result['status_code']      = $code;
						$result['status_text']      = __( 'Unsafe Redirect Blocked', 'pti-link-health-auditor' );
						$result['status_group']     = 'warning';
						$result['is_broken']        = false;
						$result['is_redirect']      = true;
						$result['redirect_url']     = '';
						$result['redirect_count']   = $redirect_count + 1;
						$result['response_time_ms'] = round( ( microtime( true ) - $start_total ) * 1000 );
						$result['error_code']       = $target_validation->get_error_code();
						$result['error_message']    = $target_validation->get_error_message();
						return $result;
					}

					// Prevent infinite loop if redirect points to itself.
					if ( $resolved_target === $current_url || in_array( $resolved_target, array_column( $chain, 'url' ), true ) ) {
						$result['status_code']      = $code;
						$result['status_text']      = __( 'Redirect Loop Detected', 'pti-link-health-auditor' );
						$result['status_group']     = 'broken';
						$result['is_broken']        = true;
						$result['is_redirect']      = true;
						$result['redirect_url']     = $resolved_target;
						$result['redirect_count']   = $redirect_count + 1;
						$result['response_time_ms'] = round( ( microtime( true ) - $start_total ) * 1000 );
						$result['error_message']    = __( 'The URL redirected in an infinite loop.', 'pti-link-health-auditor' );
						return $result;
					}

					if ( $redirect_count >= $max_redirects ) {
						$exceeded_hops = true;
						break;
					}

					$current_url = $resolved_target;
					++$redirect_count;
					continue;
				}
			}

			// Non-redirect response reached (terminal response).
			break;
		}

		$total_latency = round( ( microtime( true ) - $start_total ) * 1000 );
		$initial_step  = $chain[0];
		$terminal_step = end( $chain );

		$initial_code  = $initial_step['code'];
		$terminal_code = $terminal_step['code'];

		$is_redirect = ( $redirect_count > 0 || $exceeded_hops );
		$is_broken   = ( $terminal_code >= 400 || 0 === $terminal_code );

		// Determine final status group.
		$group = $this->classify_status_code( $terminal_code );

		if ( $exceeded_hops ) {
			$group          = 'warning';
			$status_display = sprintf(
				/* translators: %d: maximum redirect count */
				__( 'Too Many Redirects (>%d hops)', 'pti-link-health-auditor' ),
				$max_redirects
			);
		} elseif ( $is_redirect ) {
			if ( $is_broken ) {
				$group          = 'broken';
				$status_display = sprintf(
					/* translators: 1: initial redirect code, 2: final broken code */
					__( 'Redirect (%1$d) → Broken (%2$d)', 'pti-link-health-auditor' ),
					$initial_code,
					$terminal_code
				);
			} else {
				$group          = 'redirect';
				$status_display = sprintf(
					/* translators: 1: redirect code, 2: destination code */
					__( 'Redirect (%1$d) → %2$d', 'pti-link-health-auditor' ),
					$initial_code,
					$terminal_code
				);
			}
		} else {
			$status_display = $terminal_code . ' ' . $terminal_step['status_text'];
		}

		$result['status_code']       = $initial_code;
		$result['final_status_code'] = $terminal_code;
		$result['status_text']       = $status_display;
		$result['status_group']      = $group;
		$result['is_broken']         = $is_broken;
		$result['is_redirect']       = $is_redirect;
		$result['redirect_url']      = ( $is_redirect && ! $exceeded_hops ) ? $terminal_step['url'] : '';
		$result['redirect_count']    = $redirect_count;
		$result['response_time_ms']  = $total_latency;
		$result['http_method']       = $terminal_step['method'];

		return $result;
	}

	/**
	 * Verify an array of URLs in batch.
	 *
	 * @since  1.0.0
	 * @param  array $urls    List of URLs to verify.
	 * @param  array $options Verification options.
	 * @return array Map of verification results keyed by URL.
	 */
	public function verify_urls( array $urls, $options = array() ) {
		$results = array();

		foreach ( $urls as $url_item ) {
			$url_string = is_array( $url_item ) && isset( $url_item['normalized_url'] )
				? $url_item['normalized_url']
				: (string) $url_item;

			$key = is_array( $url_item ) && isset( $url_item['comparison_key'] )
				? $url_item['comparison_key']
				: $url_string;

			if ( empty( $url_string ) ) {
				continue;
			}

			$results[ $key ] = $this->verify_url( $url_string, $options );
		}

		return $results;
	}

	/**
	 * Classify HTTP status code into groups: working, redirect, broken, warning.
	 *
	 * @since  1.0.0
	 * @param  int $code HTTP status code.
	 * @return string Group slug ('working', 'redirect', 'broken', 'warning').
	 */
	public function classify_status_code( $code ) {
		$code = (int) $code;

		if ( $code >= 200 && $code < 300 ) {
			return 'working';
		}
		if ( 304 === $code ) {
			return 'working';
		}
		if ( $code >= 300 && $code < 400 ) {
			return 'redirect';
		}
		if ( in_array( $code, array( 401, 403, 429 ), true ) ) {
			return 'warning';
		}
		if ( $code >= 400 && $code < 600 ) {
			return 'broken';
		}

		return 'unknown';
	}

	/**
	 * Classify cURL or transport error into user-friendly group and message.
	 *
	 * @since  1.0.0
	 * @param  string $error_code    WP_Error code.
	 * @param  string $error_message WP_Error message.
	 * @return array With 'group' and 'text'.
	 */
	protected function classify_transport_error( $error_code, $error_message ) {
		$lower_msg = strtolower( (string) $error_message );

		if ( false !== strpos( $lower_msg, 'timed out' ) || false !== strpos( $lower_msg, 'curl error 28' ) ) {
			return array(
				'group' => 'warning',
				'text'  => __( 'Connection Timed Out', 'pti-link-health-auditor' ),
			);
		}

		if ( false !== strpos( $lower_msg, 'ssl' ) || false !== strpos( $lower_msg, 'certificate' ) ) {
			return array(
				'group' => 'warning',
				'text'  => __( 'SSL Certificate Error', 'pti-link-health-auditor' ),
			);
		}

		if ( false !== strpos( $lower_msg, 'could not resolve host' ) || false !== strpos( $lower_msg, 'curl error 6' ) ) {
			return array(
				'group' => 'broken',
				'text'  => __( 'DNS Resolution Failure', 'pti-link-health-auditor' ),
			);
		}

		if ( false !== strpos( $lower_msg, 'connection refused' ) || false !== strpos( $lower_msg, 'curl error 7' ) ) {
			return array(
				'group' => 'broken',
				'text'  => __( 'Connection Refused', 'pti-link-health-auditor' ),
			);
		}

		return array(
			'group' => 'broken',
			'text'  => sprintf(
				/* translators: %s: error message */
				__( 'Network Error: %s', 'pti-link-health-auditor' ),
				sanitize_text_field( (string) $error_message )
			),
		);
	}

	/**
	 * Default fallback status text for common HTTP codes.
	 *
	 * @since  1.0.0
	 * @param  int $code HTTP code.
	 * @return string
	 */
	protected function get_default_status_message( $code ) {
		$messages = array(
			200 => 'OK',
			201 => 'Created',
			204 => 'No Content',
			301 => 'Moved Permanently',
			302 => 'Found',
			303 => 'See Other',
			304 => 'Not Modified',
			307 => 'Temporary Redirect',
			308 => 'Permanent Redirect',
			400 => 'Bad Request',
			401 => 'Unauthorized',
			403 => 'Forbidden',
			404 => 'Not Found',
			405 => 'Method Not Allowed',
			410 => 'Gone',
			429 => 'Too Many Requests',
			500 => 'Internal Server Error',
			502 => 'Bad Gateway',
			503 => 'Service Unavailable',
			504 => 'Gateway Timeout',
		);

		return isset( $messages[ $code ] ) ? $messages[ $code ] : '';
	}
}
