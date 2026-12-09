<?php
/**
 * Driver 1: "Subscriptions for WooCommerce" by WP Swings (free).
 *
 * Hooks used were read from the plugin source (v2.1.x):
 *  - wps_sfw_order_status_changed( $order_id, $subscription_id )
 *  - wps_wsp_after_subscription_active( $status, $subscription_id )
 *  - wps_sfw_subscription_cancel( $subscription_id, 'Cancel' )
 *  - wps_sfw_cancel_susbcription( $subscription_id, $user_id )   (sic)
 *  - wps_sfw_expire_subscription_scheduler( $subscription_id )
 *  - wps_sfw_subscription_active_renewal( $subscription_id )
 *  - wps_sfw_after_renewal_payment( $order, $subscription_id, $payment_method )
 *  - wps_sfw_recurring_payment_failed( $order_id )
 * Some gateway code paths change `wps_subscription_status` without any hook, so we also
 * watch meta writes / order saves and run a daily + login-time reconciliation.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * WP Swings driver.
 */
class AMK_Driver_WPS implements AMK_Subscription_Driver {

	/**
	 * Users waiting for a sync at the end of the request.
	 *
	 * @var int[]
	 */
	private $queue = array();

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'wps';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Subscriptions for WooCommerce (WP Swings)', 'amk-platform' );
	}

	/**
	 * Available?
	 *
	 * @return bool
	 */
	public function is_available() {
		return class_exists( 'WooCommerce' ) && ( function_exists( 'wps_sfw_check_product_is_subscription' ) || class_exists( 'Subscriptions_For_Woocommerce' ) );
	}

	/**
	 * Missing reason.
	 *
	 * @return string
	 */
	public function missing_reason() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return __( 'Install and activate WooCommerce.', 'amk-platform' );
		}
		return __( 'Install and activate the free plugin "Subscriptions for WooCommerce" by WP Swings (Plugins → Add New).', 'amk-platform' );
	}

	/**
	 * Hooks.
	 */
	public function register_hooks() {
		add_action( 'wps_sfw_order_status_changed', array( $this, 'on_sub' ), 20, 2 );
		add_action( 'wps_wsp_after_subscription_active', array( $this, 'on_status_sub' ), 20, 2 );
		add_action( 'wps_sfw_subscription_cancel', array( $this, 'on_first_arg_sub' ), 20, 1 );
		add_action( 'wps_sfw_cancel_susbcription', array( $this, 'on_first_arg_sub' ), 20, 1 );
		add_action( 'wps_sfw_expire_subscription_scheduler', array( $this, 'on_first_arg_sub' ), 20, 1 );
		add_action( 'wps_sfw_subscription_active_renewal', array( $this, 'on_first_arg_sub' ), 20, 1 );
		add_action( 'wps_sfw_after_renewal_payment', array( $this, 'on_renewal' ), 20, 2 );
		add_action( 'wps_sfw_recurring_payment_failed', array( $this, 'on_order' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_order' ), 20, 1 );
		add_action( 'updated_post_meta', array( $this, 'on_meta' ), 20, 4 );
		add_action( 'added_post_meta', array( $this, 'on_meta' ), 20, 4 );
		add_action( 'woocommerce_after_order_object_save', array( $this, 'on_order_object' ), 20, 1 );
		add_action( 'shutdown', array( $this, 'flush_queue' ), 5 );
	}

	/**
	 * Queue the customer of a subscription.
	 *
	 * @param int $sub_id Subscription id.
	 */
	public function queue_sub( $sub_id ) {
		$uid = (int) $this->meta( $sub_id, 'wps_customer_id' );
		if ( $uid ) {
			$this->queue[ $uid ] = $uid;
			// Sync now as well (shutdown may not run on some fatal paths).
			AMK_Access::sync_user( $uid );
		}
	}

	/**
	 * Hook: ( $order_id, $subscription_id ).
	 *
	 * @param int $order_id Order.
	 * @param int $sub_id   Subscription.
	 */
	public function on_sub( $order_id, $sub_id = 0 ) {
		$this->queue_sub( $sub_id );
		$this->on_order( $order_id );
	}

	/**
	 * Hook: ( $status, $subscription_id ).
	 *
	 * @param string $status Status.
	 * @param int    $sub_id Subscription.
	 */
	public function on_status_sub( $status, $sub_id = 0 ) {
		$this->queue_sub( $sub_id );
	}

	/**
	 * Hook whose first argument is the subscription id.
	 *
	 * @param int $sub_id Subscription.
	 */
	public function on_first_arg_sub( $sub_id ) {
		$this->queue_sub( (int) $sub_id );
	}

	/**
	 * Hook: ( $order, $subscription_id ).
	 *
	 * @param WC_Order $order  Order.
	 * @param int      $sub_id Subscription.
	 */
	public function on_renewal( $order, $sub_id = 0 ) {
		$this->queue_sub( (int) $sub_id );
	}

	/**
	 * Any order event: queue its customer.
	 *
	 * @param int|WC_Order $order Order.
	 */
	public function on_order( $order ) {
		$order = is_object( $order ) ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order ) : null );
		if ( $order && is_callable( array( $order, 'get_user_id' ) ) && $order->get_user_id() ) {
			$this->queue[ (int) $order->get_user_id() ] = (int) $order->get_user_id();
		}
	}

	/**
	 * HPOS subscription object saves.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function on_order_object( $order ) {
		if ( is_object( $order ) && is_callable( array( $order, 'get_type' ) ) && 'wps_subscriptions' === $order->get_type() ) {
			$uid = (int) $order->get_meta( 'wps_customer_id' );
			if ( $uid ) {
				$this->queue[ $uid ] = $uid;
			}
		}
	}

	/**
	 * Post meta writes (non-HPOS stores).
	 *
	 * @param int    $meta_id  Meta id.
	 * @param int    $post_id  Post id.
	 * @param string $key      Key.
	 * @param mixed  $value    Value.
	 */
	public function on_meta( $meta_id, $post_id, $key, $value ) {
		if ( 'wps_subscription_status' === $key || 'wps_customer_id' === $key ) {
			$uid = (int) get_post_meta( $post_id, 'wps_customer_id', true );
			if ( $uid ) {
				$this->queue[ $uid ] = $uid;
			}
		}
	}

	/**
	 * Run queued syncs once the request has finished changing things.
	 */
	public function flush_queue() {
		$queue       = $this->queue;
		$this->queue = array();
		foreach ( $queue as $uid ) {
			AMK_Access::sync_user( $uid );
		}
	}

	/**
	 * Read meta from a subscription (HPOS or posts).
	 *
	 * @param int    $id  Id.
	 * @param string $key Key.
	 * @return mixed
	 */
	public function meta( $id, $key ) {
		$id = (int) $id;
		if ( ! $id ) {
			return '';
		}
		if ( function_exists( 'wps_sfw_get_meta_data' ) ) {
			return wps_sfw_get_meta_data( $id, $key, true );
		}
		return get_post_meta( $id, $key, true );
	}

	/**
	 * Uses the HPOS tables?
	 *
	 * @return bool
	 */
	private function hpos() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Subscription ids of a customer (or all when $user_id = 0).
	 *
	 * @param int $user_id User id.
	 * @return int[]
	 */
	public function subscription_ids( $user_id = 0 ) {
		global $wpdb;
		if ( $this->hpos() ) {
			$table = $wpdb->prefix . 'wc_orders';
			$meta  = $wpdb->prefix . 'wc_orders_meta';
			if ( $user_id ) {
				$sql = $wpdb->prepare( "SELECT DISTINCT o.id FROM {$table} o INNER JOIN {$meta} m ON m.order_id = o.id WHERE o.type = 'wps_subscriptions' AND m.meta_key = 'wps_customer_id' AND m.meta_value = %s", (string) $user_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			} else {
				$sql = "SELECT id FROM {$table} WHERE type = 'wps_subscriptions'"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		} elseif ( $user_id ) {
			$sql = $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = 'wps_subscriptions' AND m.meta_key = 'wps_customer_id' AND m.meta_value = %s", (string) $user_id );
		} else {
			$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'wps_subscriptions'";
		}
		return array_map( 'intval', (array) $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Status of a user.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public function user_status( $user_id ) {
		if ( ! $user_id || ! $this->is_available() ) {
			return 'none';
		}
		$rank = array(
			'active'    => 6,
			'on-hold'   => 5,
			'pending'   => 4,
			'cancelled' => 3,
			'expired'   => 2,
			'none'      => 0,
		);
		$best = 'none';
		foreach ( $this->subscription_ids( $user_id ) as $sid ) {
			$product_id = (int) $this->meta( $sid, 'product_id' );
			if ( ! AMK_Subscriptions::product_grants_access( $product_id ) ) {
				continue;
			}
			$status = (string) $this->meta( $sid, 'wps_subscription_status' );
			$status = isset( $rank[ $status ] ) ? $status : 'none';
			if ( $rank[ $status ] > $rank[ $best ] ) {
				$best = $status;
			}
		}
		return $best;
	}

	/**
	 * Everyone with a subscription.
	 *
	 * @return int[]
	 */
	public function subscriber_user_ids() {
		if ( ! $this->is_available() ) {
			return array();
		}
		$ids = array();
		foreach ( $this->subscription_ids() as $sid ) {
			$uid = (int) $this->meta( $sid, 'wps_customer_id' );
			if ( $uid ) {
				$ids[ $uid ] = $uid;
			}
		}
		return array_values( $ids );
	}

	/**
	 * Nothing remote to refresh.
	 */
	public function reconcile() {}

	/**
	 * My Account → Subscriptions.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public function manage_url( $user_id ) {
		if ( function_exists( 'wc_get_account_endpoint_url' ) ) {
			return wc_get_account_endpoint_url( 'wps_subscriptions' );
		}
		return amk_page_url( 'dashboard' );
	}

	/**
	 * Basket → checkout.
	 *
	 * @param int $product_id Product.
	 * @return WP_Error|null
	 */
	public function start_checkout( $product_id ) {
		if ( ! $this->is_available() || ! function_exists( 'WC' ) ) {
			return new WP_Error( 'unavailable', $this->missing_reason() );
		}
		if ( ! WC()->cart ) {
			wc_load_cart();
		}
		// A membership is bought on its own so the right gateways are shown.
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( (int) $item['product_id'] === (int) $product_id ) {
				wp_safe_redirect( wc_get_checkout_url() );
				exit;
			}
		}
		WC()->cart->add_to_cart( $product_id, 1 );
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * Mark a product as a monthly WP Swings subscription.
	 *
	 * @param int    $product_id Product.
	 * @param string $interval   month|year.
	 */
	public function setup_product( $product_id, $interval = 'month' ) {
		update_post_meta( $product_id, '_wps_sfw_product', 'yes' );
		update_post_meta( $product_id, 'wps_sfw_subscription_number', 1 );
		update_post_meta( $product_id, 'wps_sfw_subscription_interval', $interval );
		update_post_meta( $product_id, 'wps_sfw_subscription_expiry_number', '' );
		update_post_meta( $product_id, 'wps_sfw_subscription_expiry_interval', '' );
		update_post_meta( $product_id, 'wps_sfw_subscription_initial_signup_price', '' );
		update_post_meta( $product_id, 'wps_sfw_subscription_free_trial_number', '' );
		update_post_meta( $product_id, 'wps_sfw_subscription_free_trial_interval', '' );
	}
}
