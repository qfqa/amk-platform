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
	 * The subscription that decides a user's membership: the best status, newest first.
	 *
	 * @param int $user_id User id.
	 * @return int Subscription id or 0.
	 */
	public function primary_sub( $user_id ) {
		if ( ! $user_id || ! $this->is_available() ) {
			return 0;
		}
		$rank = array(
			'active'    => 6,
			'on-hold'   => 5,
			'pending'   => 4,
			'cancelled' => 3,
			'expired'   => 2,
		);
		$best  = 0;
		$score = -1;
		$ids   = $this->subscription_ids( $user_id );
		rsort( $ids );
		foreach ( $ids as $sid ) {
			if ( ! AMK_Subscriptions::product_grants_access( (int) $this->meta( $sid, 'product_id' ) ) ) {
				continue;
			}
			$status = (string) $this->meta( $sid, 'wps_subscription_status' );
			$r      = isset( $rank[ $status ] ) ? $rank[ $status ] : 0;
			if ( $r > $score ) {
				$score = $r;
				$best  = (int) $sid;
			}
		}
		return $best;
	}

	/**
	 * The renewal order of a subscription still waiting for payment, or null.
	 *
	 * @param int $sid Subscription id.
	 * @return WC_Order|null
	 */
	public function unpaid_renewal( $sid ) {
		$oid = (int) $this->meta( $sid, 'wps_wsp_last_renewal_order_id' );
		if ( ! $oid ) {
			$oid = (int) $this->meta( $sid, 'wps_renewal_subscription_order' );
		}
		$o = $oid ? wc_get_order( $oid ) : null;
		return $o && in_array( $o->get_status(), array( 'failed', 'pending' ), true ) ? $o : null;
	}

	/**
	 * The saved card a subscription is charged to, if it can be found.
	 *
	 * @param WC_Order $sub     Subscription.
	 * @param int      $user_id Customer.
	 * @return WC_Payment_Token|null
	 */
	public function token_for( $sub, $user_id ) {
		if ( ! class_exists( 'WC_Payment_Tokens' ) || ! $sub ) {
			return null;
		}
		$orders = array( $sub );
		foreach ( array( 'wps_wsp_last_renewal_order_id', 'wps_parent_order' ) as $key ) {
			$o = (int) $this->meta( $sub->get_id(), $key );
			$o = $o ? wc_get_order( $o ) : null;
			if ( $o ) {
				$orders[] = $o;
			}
		}
		foreach ( $orders as $o ) {
			foreach ( array_reverse( (array) $o->get_payment_tokens() ) as $tid ) {
				$t = WC_Payment_Tokens::get( $tid );
				if ( $t && (int) $t->get_user_id() === (int) $user_id ) {
					return $t;
				}
			}
		}
		$saved = WC_Payment_Tokens::get_customer_tokens( $user_id );
		foreach ( $orders as $o ) {
			// Stripe keeps the PaymentMethod id on the order.
			$pm = (string) $o->get_meta( '_stripe_source_id' );
			if ( '' === $pm ) {
				continue;
			}
			foreach ( $saved as $t ) {
				if ( $t->get_token() === $pm ) {
					return $t;
				}
			}
		}
		$default = WC_Payment_Tokens::get_customer_default_token( $user_id );
		if ( $default && $default->get_gateway_id() === $sub->get_payment_method() ) {
			return $default;
		}
		return null;
	}

	/**
	 * Membership details for the Hub.
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public function account( $user_id ) {
		$out = AMK_Subscriptions::empty_account();
		$sid = $this->primary_sub( $user_id );
		$sub = $sid ? wc_get_order( $sid ) : null;
		if ( ! $sid ) {
			return $out;
		}
		$status   = (string) $this->meta( $sid, 'wps_subscription_status' );
		$product  = (int) $this->meta( $sid, 'product_id' );
		$name     = (string) $this->meta( $sid, 'product_name' );
		$interval = (string) $this->meta( $sid, 'wps_sfw_subscription_interval' );
		$since    = (int) $this->meta( $sid, 'wps_schedule_start' );
		if ( ! $since && $sub && $sub->get_date_created() ) {
			$since = $sub->get_date_created()->getTimestamp();
		}
		$out['sub_id']     = $sid;
		$out['status']     = $status ? $status : 'pending';
		$out['plan']       = '' !== $name ? $name : ( $product ? get_the_title( $product ) : '' );
		$out['price']      = (float) $this->meta( $sid, 'wps_recurring_total' );
		$out['interval']   = $interval ? $interval : 'month';
		$out['interval_n'] = max( 1, (int) $this->meta( $sid, 'wps_sfw_subscription_number' ) );
		$out['next']       = in_array( $status, array( 'active', 'on-hold', 'cancelled' ), true ) ? (int) $this->meta( $sid, 'wps_next_payment_date' ) : 0;
		$out['since']      = $since;
		if ( $sub ) {
			$token = $this->token_for( $sub, $user_id );
			if ( $token && is_callable( array( $token, 'get_last4' ) ) ) {
				$brand          = function_exists( 'wc_get_credit_card_type_label' ) ? wc_get_credit_card_type_label( $token->get_card_type() ) : $token->get_card_type();
				$out['last4']   = (string) $token->get_last4();
				$out['method']  = trim( $brand . ' •••• ' . $out['last4'] );
			} else {
				$out['method'] = (string) $sub->get_payment_method_title();
			}
			if ( in_array( $status, array( 'active', 'on-hold' ), true ) ) {
				$out['change_url'] = wp_nonce_url( add_query_arg( array( 'wps_add_payment_method' => $sid ), $sub->get_checkout_payment_url() ) );
			}
		}
		$unpaid = in_array( $status, array( 'on-hold', 'active' ), true ) ? $this->unpaid_renewal( $sid ) : null;
		if ( $unpaid ) {
			$out['pay_url'] = $unpaid->get_checkout_payment_url();
		}
		$out['can_cancel']     = in_array( $status, array( 'active', 'on-hold' ), true );
		$method                = $sub ? (string) $sub->get_payment_method() : '';
		$out['can_reactivate'] = 'cancelled' === $status
			&& (int) $this->meta( $sid, 'amk_cancelled_in_hub' ) > 0
			&& $out['next'] > time()
			&& false === strpos( $method, 'paypal' )
			&& 'ppcp-gateway' !== $method;
		return $out;
	}

	/**
	 * Cancel through WP Swings' own customer-cancel actions (without its redirect).
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public function cancel( $user_id ) {
		$sid = $this->primary_sub( $user_id );
		if ( ! $sid || (int) $this->meta( $sid, 'wps_customer_id' ) !== (int) $user_id ) {
			return new WP_Error( 'no_sub', __( 'We could not find a membership to cancel.', 'amk-platform' ) );
		}
		$status = (string) $this->meta( $sid, 'wps_subscription_status' );
		if ( ! in_array( $status, array( 'active', 'on-hold' ), true ) ) {
			return new WP_Error( 'not_active', __( 'This membership is already cancelled.', 'amk-platform' ) );
		}
		if ( 'wps_wsp_manual_method' === $this->meta( $sid, 'wps_wsp_payment_type' ) && function_exists( 'wps_sfw_send_email_for_cancel_susbcription' ) ) {
			wps_sfw_send_email_for_cancel_susbcription( $sid );
		}
		do_action( 'wps_sfw_subscription_cancel', $sid, 'Cancel' );
		do_action( 'wps_sfw_cancel_susbcription', $sid, $user_id );
		if ( 'cancelled' !== $this->meta( $sid, 'wps_subscription_status' ) ) {
			wps_sfw_update_meta_data( $sid, 'wps_subscription_status', 'cancelled' );
		}
		wps_sfw_update_meta_data( $sid, 'wps_subscription_cancelled_by', 'by_user' );
		wps_sfw_update_meta_data( $sid, 'wps_subscription_cancelled_date', time() );
		wps_sfw_update_meta_data( $sid, 'amk_cancelled_in_hub', 'active' === $status ? time() : 0 );
		$sub = wc_get_order( $sid );
		if ( $sub ) {
			$sub->add_order_note( __( 'Cancelled by the customer from AMK Hub. Access continues until the end of the paid period.', 'amk-platform' ) );
		}
		$this->queue_sub( $sid );
		return true;
	}

	/**
	 * Turn a Hub cancellation back on while the paid period is still running.
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public function reactivate( $user_id ) {
		$acc = $this->account( $user_id );
		if ( empty( $acc['can_reactivate'] ) ) {
			return new WP_Error( 'cannot', __( 'This membership cannot be restarted here. Please join again.', 'amk-platform' ) );
		}
		$sid = (int) $acc['sub_id'];
		wps_sfw_update_meta_data( $sid, 'wps_subscription_status', 'active' );
		wps_sfw_update_meta_data( $sid, 'wps_subscription_cancelled_by', '' );
		wps_sfw_update_meta_data( $sid, 'wps_subscription_cancelled_date', '' );
		wps_sfw_update_meta_data( $sid, 'amk_cancelled_in_hub', 0 );
		$sub = wc_get_order( $sid );
		if ( $sub ) {
			$sub->add_order_note( __( 'Restarted by the customer from AMK Hub before the paid period ended.', 'amk-platform' ) );
		}
		$this->queue_sub( $sid );
		return true;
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
