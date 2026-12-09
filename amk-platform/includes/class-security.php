<?php
/**
 * Spam protection without CAPTCHA: signed time token, honeypot, rate limits.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Security helpers.
 */
class AMK_Security {

	const MIN_FILL_SECONDS = 3;
	const MAX_TOKEN_AGE    = DAY_IN_SECONDS;
	const HONEYPOT         = 'amk_website';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_amk_token', array( __CLASS__, 'ajax_token' ) );
		add_action( 'wp_ajax_nopriv_amk_token', array( __CLASS__, 'ajax_token' ) );
	}

	/**
	 * Create a signed time token for a form.
	 *
	 * @param string $form Form id.
	 * @param int    $time Optional issue time (tests).
	 * @return string
	 */
	public static function token( $form, $time = 0 ) {
		$time = $time ? (int) $time : time();
		return $time . '.' . hash_hmac( 'sha256', $form . '|' . $time, wp_salt( 'nonce' ) );
	}

	/**
	 * Verify a token.
	 *
	 * @param string $form  Form id.
	 * @param string $token Token.
	 * @return true|string True or error code (forged, too_fast, expired).
	 */
	public static function verify_token( $form, $token ) {
		$token = (string) $token;
		if ( ! preg_match( '/^(\d{9,11})\.([a-f0-9]{64})$/', $token, $m ) ) {
			return 'forged';
		}
		$expected = hash_hmac( 'sha256', $form . '|' . $m[1], wp_salt( 'nonce' ) );
		if ( ! hash_equals( $expected, $m[2] ) ) {
			return 'forged';
		}
		$age = time() - (int) $m[1];
		if ( $age < self::MIN_FILL_SECONDS ) {
			return 'too_fast';
		}
		if ( $age > self::MAX_TOKEN_AGE ) {
			return 'expired';
		}
		return true;
	}

	/**
	 * Fresh token endpoint for cached pages.
	 */
	public static function ajax_token() {
		$form = isset( $_REQUEST['form'] ) ? sanitize_key( wp_unslash( $_REQUEST['form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $form, array( 'enquiry', 'newsletter', 'review' ), true ) ) {
			wp_send_json_error( null, 400 );
		}
		nocache_headers();
		// Back-date by the minimum fill time only for tokens that replace an older one the visitor already had.
		wp_send_json_success( array( 'token' => self::token( $form ) ) );
	}

	/**
	 * Honeypot filled?
	 *
	 * @param array $data Posted data.
	 * @return bool
	 */
	public static function honeypot_tripped( $data ) {
		return ! empty( $data[ self::HONEYPOT ] );
	}

	/**
	 * Hidden spam-protection fields for a form.
	 *
	 * @param string $form Form id.
	 * @return string HTML.
	 */
	public static function fields( $form ) {
		return '<div class="amk-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'amk-platform' ) . '<input type="text" name="' . esc_attr( self::HONEYPOT ) . '" value="" tabindex="-1" autocomplete="off"></label></div>'
			. '<input type="hidden" name="amk_token" value="' . esc_attr( self::token( $form ) ) . '" data-amk-token="' . esc_attr( $form ) . '">';
	}

	/**
	 * Rate limit by hashed IP (and optional extra key).
	 *
	 * @param string $bucket  Bucket name.
	 * @param int    $max     Allowed hits.
	 * @param int    $window  Window seconds.
	 * @param string $extra   Extra key (e.g. username).
	 * @param bool   $count   Record this hit.
	 * @return bool True when allowed.
	 */
	public static function rate_ok( $bucket, $max, $window, $extra = '', $count = true ) {
		$key  = 'amk_rl_' . $bucket . '_' . substr( hash( 'sha256', amk_ip_hash() . '|' . strtolower( $extra ) ), 0, 32 );
		$hits = get_transient( $key );
		$hits = is_array( $hits ) ? $hits : array();
		$now  = time();
		$hits = array_values(
			array_filter(
				$hits,
				function ( $t ) use ( $now, $window ) {
					return $t > $now - $window;
				}
			)
		);
		if ( count( $hits ) >= $max ) {
			return false;
		}
		if ( $count ) {
			$hits[] = $now;
			set_transient( $key, $hits, $window );
		}
		return true;
	}

	/**
	 * Record a hit without checking (e.g. failed login).
	 *
	 * @param string $bucket Bucket.
	 * @param int    $window Window.
	 * @param string $extra  Extra key.
	 */
	public static function rate_hit( $bucket, $window, $extra = '' ) {
		self::rate_ok( $bucket, PHP_INT_MAX, $window, $extra, true );
	}

	/**
	 * Clear a rate bucket.
	 *
	 * @param string $bucket Bucket.
	 * @param string $extra  Extra key.
	 */
	public static function rate_clear( $bucket, $extra = '' ) {
		delete_transient( 'amk_rl_' . $bucket . '_' . substr( hash( 'sha256', amk_ip_hash() . '|' . strtolower( $extra ) ), 0, 32 ) );
	}
}
