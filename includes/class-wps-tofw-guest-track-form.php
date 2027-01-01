<?php
/**
 * Guest "Track Your Order" form submission (also used by the Track Order block).
 *
 * Gives one generic message whether the order number does not exist or the e-mail
 * does not match, so the form cannot be used to find out which order numbers exist,
 * and locks a visitor (per IP) out for a while after a few failed attempts, the same
 * fixed-window transient approach the WISMO assistant uses.
 *
 * @package Track_Orders_For_Woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guest track order form handler.
 */
class Wps_Tofw_Guest_Track_Form {

	/**
	 * Transient key prefix of the per-IP failed attempt counter.
	 */
	const TRANSIENT_PREFIX = 'wps_tofw_track_form_rl_';

	/**
	 * Default failed attempts allowed per window.
	 */
	const DEFAULT_LIMIT = 5;

	/**
	 * Default window in seconds (10 minutes).
	 */
	const DEFAULT_WINDOW = 600;

	/**
	 * Handle a submitted guest track order form.
	 *
	 * Writes the error message to $_SESSION['wps_tofw_notification'] (shown by the form
	 * template) or redirects to the track order page on success.
	 *
	 * @param array $data Submitted data (order_id, order_email), already unslashed or not.
	 * @return string 'locked', 'failed' or 'redirect' (when the redirect does not exit).
	 */
	public static function handle( array $data ) {
		if ( self::is_locked() ) {
			$_SESSION['wps_tofw_notification'] = self::locked_message();
			return 'locked';
		}

		$order_id = isset( $data['order_id'] ) ? trim( sanitize_text_field( wp_unslash( $data['order_id'] ) ) ) : '';
		$order    = ( '' !== $order_id && ctype_digit( $order_id ) ) ? wc_get_order( absint( $order_id ) ) : false;

		if ( ! $order instanceof WC_Order ) {
			return self::fail();
		}

		if ( 'on' !== get_option( 'wps_tofw_enable_track_order_using_order_id', 'no' ) ) {
			$email   = isset( $data['order_email'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $data['order_email'] ) ) ) ) : '';
			$billing = strtolower( trim( (string) $order->get_billing_email() ) );
			if ( '' === $email || '' === $billing || ! hash_equals( $billing, $email ) ) {
				return self::fail();
			}
			$_SESSION['wps_tofw_email'] = $order->get_billing_email();
		}

		$wps_tofw_pages = get_option( 'wps_tofw_tracking_page' );
		$page_id        = isset( $wps_tofw_pages['pages']['wps_track_order_page'] ) ? $wps_tofw_pages['pages']['wps_track_order_page'] : 0;
		$url            = get_permalink( $page_id ) . '?' . $order->get_id();

		if ( function_exists( 'session_write_close' ) && session_id() ) {
			session_write_close();
		}
		wp_safe_redirect( $url );
		return 'redirect';
	}

	/**
	 * Generic message for an unknown order or a wrong e-mail.
	 *
	 * @return string
	 */
	public static function generic_message() {
		return __( 'We could not find an order with those details. Please check them and try again.', 'track-orders-for-woocommerce' );
	}

	/**
	 * Message shown while the visitor is locked out.
	 *
	 * @return string
	 */
	public static function locked_message() {
		return __( 'Too many attempts. Please wait a few minutes and try again.', 'track-orders-for-woocommerce' );
	}

	/**
	 * Record a failed attempt and set the generic message.
	 *
	 * @return string 'failed', or 'locked' when this attempt reached the limit.
	 */
	private static function fail() {
		$locked                            = self::record_failure();
		$_SESSION['wps_tofw_notification'] = self::generic_message();
		return $locked ? 'locked' : 'failed';
	}

	/**
	 * Failed attempts allowed per window.
	 *
	 * @return int
	 */
	private static function limit() {
		/**
		 * Filter the number of failed guest track order attempts allowed per IP and window.
		 *
		 * @since 1.2.9
		 * @param int $limit Failed attempts.
		 */
		return max( 1, (int) apply_filters( 'wps_tofw_track_order_form_limit', self::DEFAULT_LIMIT ) );
	}

	/**
	 * Lockout window in seconds.
	 *
	 * @return int
	 */
	private static function window() {
		/**
		 * Filter the guest track order lockout window in seconds.
		 *
		 * @since 1.2.9
		 * @param int $window Seconds.
		 */
		return max( 60, (int) apply_filters( 'wps_tofw_track_order_form_window', self::DEFAULT_WINDOW ) );
	}

	/**
	 * Client IP used for rate limiting.
	 *
	 * @return string
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the client IP used by the guest track order rate limit (e.g. behind a trusted proxy).
		 *
		 * @since 1.2.9
		 * @param string $ip IP address.
		 */
		return (string) apply_filters( 'wps_tofw_track_order_form_client_ip', $ip );
	}

	/**
	 * Transient key for the current visitor.
	 *
	 * @return string
	 */
	private static function key() {
		return self::TRANSIENT_PREFIX . md5( self::client_ip() );
	}

	/**
	 * Current counter, reset when the window has passed.
	 *
	 * @return array{start:int,count:int}
	 */
	private static function counter() {
		$data = get_transient( self::key() );
		if ( ! is_array( $data ) || empty( $data['start'] ) || ( time() - (int) $data['start'] ) >= self::window() ) {
			$data = array(
				'start' => time(),
				'count' => 0,
			);
		}
		return $data;
	}

	/**
	 * Whether the current visitor has used up the failed attempts of this window.
	 *
	 * @return bool
	 */
	public static function is_locked() {
		$data = self::counter();
		return (int) $data['count'] >= self::limit();
	}

	/**
	 * Count a failed attempt for the current visitor.
	 *
	 * @return bool True when the visitor is now locked out.
	 */
	public static function record_failure() {
		$data = self::counter();
		++$data['count'];
		set_transient( self::key(), $data, max( 1, self::window() - ( time() - (int) $data['start'] ) ) );
		return $data['count'] >= self::limit();
	}
}
