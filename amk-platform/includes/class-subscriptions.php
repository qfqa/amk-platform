<?php
/**
 * Subscription manager: picks the driver, "Grants student access" product flag,
 * the "Join now" flow and the daily driver reconciliation.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Subscriptions.
 */
class AMK_Subscriptions {

	/**
	 * Driver instance.
	 *
	 * @var AMK_Subscription_Driver|null
	 */
	private static $driver = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		self::driver()->register_hooks();
		add_action( 'amk_daily', array( __CLASS__, 'reconcile_driver' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_join' ) );
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_field' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_field' ) );
	}

	/**
	 * Active driver.
	 *
	 * @return AMK_Subscription_Driver
	 */
	public static function driver() {
		if ( null === self::$driver ) {
			self::$driver = 'stripe_billing' === amk_setting( 'subscription_driver' ) ? new AMK_Driver_Stripe_Billing() : new AMK_Driver_WPS();
		}
		return self::$driver;
	}

	/**
	 * Swap the driver (tests / settings change in the same request).
	 *
	 * @param AMK_Subscription_Driver|null $driver Driver.
	 */
	public static function set_driver( $driver ) {
		self::$driver = $driver;
	}

	/**
	 * Run the driver's remote refresh before the access reconciliation.
	 */
	public static function reconcile_driver() {
		self::driver()->reconcile();
	}

	/**
	 * Is a product marked "Grants student access"?
	 *
	 * @param int $product_id Product id.
	 * @return bool
	 */
	public static function product_grants_access( $product_id ) {
		$product_id = (int) $product_id;
		if ( ! $product_id ) {
			return false;
		}
		if ( 'yes' === get_post_meta( $product_id, '_amk_grants_access', true ) ) {
			return true;
		}
		$parent = (int) wp_get_post_parent_id( $product_id );
		return $parent && 'yes' === get_post_meta( $parent, '_amk_grants_access', true );
	}

	/**
	 * Main membership product id.
	 *
	 * @return int
	 */
	public static function membership_product_id() {
		$id = (int) get_option( 'amk_membership_product' );
		return ( $id && 'publish' === get_post_status( $id ) ) ? $id : 0;
	}

	/**
	 * Membership price text, e.g. "£49.00 / month".
	 *
	 * @return string
	 */
	public static function price_text() {
		$id = self::membership_product_id();
		if ( ! $id || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$p = wc_get_product( $id );
		if ( ! $p ) {
			return '';
		}
		$interval = get_post_meta( $id, 'wps_sfw_subscription_interval', true );
		$per      = 'year' === $interval ? __( 'year', 'amk-platform' ) : __( 'month', 'amk-platform' );
		return amk_money( $p->get_price() ) . ' / ' . $per;
	}

	/**
	 * Readable status.
	 *
	 * @param string $s Status.
	 * @return string
	 */
	public static function status_label( $s ) {
		$map = array(
			'active'    => __( 'Active', 'amk-platform' ),
			'on-hold'   => __( 'On hold (payment problem)', 'amk-platform' ),
			'pending'   => __( 'Pending payment', 'amk-platform' ),
			'cancelled' => __( 'Cancelled', 'amk-platform' ),
			'expired'   => __( 'Expired', 'amk-platform' ),
			'none'      => __( 'None', 'amk-platform' ),
		);
		return isset( $map[ $s ] ) ? $map[ $s ] : $s;
	}

	/**
	 * "Join now" → driver checkout. Logged-out visitors sign up / log in first.
	 */
	public static function maybe_join() {
		if ( empty( $_GET['amk_join'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$product = self::membership_product_id();
		if ( ! is_user_logged_in() ) {
			$back = add_query_arg( 'amk_join', '1', home_url( '/' ) );
			wp_safe_redirect( add_query_arg( array( 'tab' => 'signup', 'redirect_to' => rawurlencode( $back ), 'amk_msg' => 'join' ), amk_page_url( 'login' ) ) );
			exit;
		}
		if ( amk_is_student( get_current_user_id() ) && ! current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( amk_page_url( 'dashboard' ) );
			exit;
		}
		if ( ! $product && 'stripe_billing' !== self::driver()->id() ) {
			wp_safe_redirect( amk_contact_url( 'discovery-call' ) );
			exit;
		}
		$err = self::driver()->start_checkout( $product );
		if ( is_wp_error( $err ) ) {
			amk_log( 'Join failed: ' . $err->get_error_message() );
			wp_safe_redirect( amk_contact_url( 'other' ) );
			exit;
		}
	}

	/**
	 * Product checkbox.
	 */
	public static function product_field() {
		if ( ! function_exists( 'woocommerce_wp_checkbox' ) ) {
			return;
		}
		echo '<div class="options_group">';
		woocommerce_wp_checkbox(
			array(
				'id'          => '_amk_grants_access',
				'label'       => __( 'Grants student access', 'amk-platform' ),
				'description' => __( 'Buyers of this subscription become enrolled students (paid courses unlocked) while the subscription is active.', 'amk-platform' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Save the product checkbox.
	 *
	 * @param int $post_id Product id.
	 */
	public static function save_product_field( $post_id ) {
		// WooCommerce verifies its own nonce before this action runs.
		update_post_meta( $post_id, '_amk_grants_access', isset( $_POST['_amk_grants_access'] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * Does the current cart contain a subscription product?
	 *
	 * @return bool
	 */
	public static function cart_has_subscription() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$pid = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
			if ( 'yes' === get_post_meta( $pid, '_wps_sfw_product', true ) || self::product_grants_access( $pid ) ) {
				return true;
			}
		}
		return false;
	}
}
