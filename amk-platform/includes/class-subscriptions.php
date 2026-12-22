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
		add_action( 'amk_paid_until_check', array( 'AMK_Access', 'sync_user' ) );
		add_action( 'woocommerce_order_fully_refunded', array( __CLASS__, 'on_full_refund' ), 20, 1 );
	}

	/**
	 * Default shape of a driver's account() answer.
	 *
	 * @return array
	 */
	public static function empty_account() {
		return array(
			'sub_id'         => 0,
			'status'         => 'none',
			'plan'           => '',
			'price'          => 0.0,
			'interval'       => 'month',
			'interval_n'     => 1,
			'next'           => 0,
			'since'          => 0,
			'method'         => '',
			'last4'          => '',
			'pay_url'        => '',
			'change_url'     => '',
			'cancel_at_end'  => false,
			'can_cancel'     => false,
			'can_reactivate' => false,
		);
	}

	/**
	 * Membership details plus the state the Hub shows:
	 * active | failed | ending (cancelled, still paid) | ended | manual | none.
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public static function account( $user_id ) {
		$user_id = (int) $user_id;
		$a       = wp_parse_args( $user_id ? self::driver()->account( $user_id ) : array(), self::empty_account() );
		$until   = self::paid_until( $user_id );
		$status  = $a['status'];

		$a['paid_until'] = $until;
		if ( 'on-hold' === $status && '' !== $a['pay_url'] ) {
			$a['state'] = 'failed';
		} elseif ( 'active' === $status && $a['cancel_at_end'] ) {
			$a['state']      = 'ending';
			$a['paid_until'] = $until ? $until : $a['next'];
		} elseif ( 'active' === $status ) {
			$a['state'] = 'active';
		} elseif ( 'cancelled' === $status && $until > time() ) {
			$a['state'] = 'ending';
		} elseif ( 'none' !== $status && 'pending' !== $status ) {
			$a['state'] = 'ended';
		} elseif ( $user_id && AMK_Access::manual_active( $user_id ) ) {
			$a['state'] = 'manual';
		} else {
			$a['state'] = 'none';
		}
		if ( 'ended' === $a['state'] && $user_id && AMK_Access::manual_active( $user_id ) ) {
			$a['state'] = 'manual';
		}
		if ( ! $a['plan'] ) {
			$pid       = self::membership_product_id();
			$a['plan'] = $pid ? get_the_title( $pid ) : __( 'AMK Student Membership', 'amk-platform' );
		}
		return apply_filters( 'amk_membership_account', $a, $user_id );
	}

	/**
	 * End of the paid period after a Hub cancellation (timestamp, 0 = none).
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public static function paid_until( $user_id ) {
		return (int) get_user_meta( (int) $user_id, 'amk_paid_until', true );
	}

	/**
	 * Cancel the membership: it stops renewing, access continues until the paid period ends.
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public static function cancel( $user_id ) {
		$a = self::account( $user_id );
		if ( empty( $a['can_cancel'] ) ) {
			return new WP_Error( 'cannot', __( 'There is no active membership to cancel.', 'amk-platform' ) );
		}
		$old   = self::paid_until( $user_id );
		$until = ( 'active' === $a['status'] && $a['next'] > time() ) ? (int) $a['next'] : 0;
		// Store the paid-until date first so the role sync that the cancellation fires keeps access.
		if ( $until ) {
			update_user_meta( $user_id, 'amk_paid_until', $until );
		}
		$res = self::driver()->cancel( $user_id );
		if ( is_wp_error( $res ) ) {
			if ( $old ) {
				update_user_meta( $user_id, 'amk_paid_until', $old );
			} else {
				delete_user_meta( $user_id, 'amk_paid_until' );
			}
			return $res;
		}
		update_user_meta( $user_id, 'amk_cancelled_on', time() );
		if ( $until ) {
			wp_clear_scheduled_hook( 'amk_paid_until_check', array( (int) $user_id ) );
			wp_schedule_single_event( $until + 60, 'amk_paid_until_check', array( (int) $user_id ) );
		}
		AMK_Access::sync_user( $user_id );
		do_action( 'amk_membership_cancelled', $user_id, $until );
		return true;
	}

	/**
	 * Restart a cancelled membership inside its paid period.
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public static function reactivate( $user_id ) {
		$res = self::driver()->reactivate( $user_id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		delete_user_meta( $user_id, 'amk_paid_until' );
		delete_user_meta( $user_id, 'amk_cancelled_on' );
		wp_clear_scheduled_hook( 'amk_paid_until_check', array( (int) $user_id ) );
		AMK_Access::sync_user( $user_id );
		return true;
	}

	/**
	 * A fully refunded membership order ends the paid period at once.
	 *
	 * @param int $order_id Order id.
	 */
	public static function on_full_refund( $order_id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order || ! $order->get_user_id() ) {
			return;
		}
		foreach ( $order->get_items() as $item ) {
			if ( is_callable( array( $item, 'get_product_id' ) ) && self::product_grants_access( $item->get_product_id() ) ) {
				delete_user_meta( $order->get_user_id(), 'amk_paid_until' );
				AMK_Access::sync_user( $order->get_user_id() );
				return;
			}
		}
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
		$state = self::account( get_current_user_id() );
		if ( in_array( $state['state'], array( 'active', 'failed' ), true ) && ! AMK_Caps::is_staff() ) {
			wp_safe_redirect( AMK_Account::url( 'membership' ) );
			exit;
		}
		if ( 'ending' === $state['state'] && ! empty( $state['can_reactivate'] ) && ! AMK_Caps::is_staff() ) {
			wp_safe_redirect( AMK_Account::url( 'membership' ) );
			exit;
		}
		if ( amk_is_student( get_current_user_id() ) && 'manual' === $state['state'] && ! AMK_Caps::is_staff() ) {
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
