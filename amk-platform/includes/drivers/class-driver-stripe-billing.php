<?php
/**
 * Driver 2: built-in Stripe Billing (no extra plugin).
 * Stripe Checkout in subscription mode + signed webhooks + Stripe customer portal.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stripe Billing driver.
 */
class AMK_Driver_Stripe_Billing implements AMK_Subscription_Driver {

	const API = 'https://api.stripe.com/v1/';

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'stripe_billing';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Built-in Stripe Billing', 'amk-platform' );
	}

	/**
	 * Available when keys are saved.
	 *
	 * @return bool
	 */
	public function is_available() {
		return '' !== (string) amk_setting( 'stripe_secret_key' ) && '' !== (string) amk_setting( 'stripe_price_id' ) && '' !== (string) amk_setting( 'stripe_webhook_secret' );
	}

	/**
	 * Missing reason.
	 *
	 * @return string
	 */
	public function missing_reason() {
		return __( 'Add your Stripe secret key, webhook signing secret and recurring Price ID in AMK Settings → Settings → Payments and subscriptions.', 'amk-platform' );
	}

	/**
	 * Hooks.
	 */
	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'template_redirect', array( $this, 'maybe_portal' ) );
	}

	/**
	 * Webhook route.
	 */
	public function routes() {
		register_rest_route(
			'amk/v1',
			'/stripe-webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'webhook' ),
				'permission_callback' => '__return_true', // Authenticated by the Stripe signature.
			)
		);
	}

	/**
	 * Call the Stripe API.
	 *
	 * @param string $method GET|POST.
	 * @param string $path   Path.
	 * @param array  $body   Params.
	 * @return array|WP_Error
	 */
	public function api( $method, $path, $body = array() ) {
		$key = (string) amk_setting( 'stripe_secret_key' );
		if ( ! $key ) {
			return new WP_Error( 'no_key', __( 'Stripe secret key missing.', 'amk-platform' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization'  => 'Bearer ' . $key,
				'Stripe-Version' => '2024-06-20',
			),
		);
		$url  = self::API . ltrim( $path, '/' );
		if ( 'GET' === $method ) {
			$url = add_query_arg( $body, $url );
		} else {
			$args['body'] = $body;
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 400 || ! is_array( $data ) ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'Stripe request failed.', 'amk-platform' );
			return new WP_Error( 'stripe_error', $msg );
		}
		return $data;
	}

	/**
	 * Verify a Stripe-Signature header.
	 *
	 * @param string $payload Raw body.
	 * @param string $header  Header.
	 * @param string $secret  Secret.
	 * @param int    $tolerance Seconds.
	 * @return bool
	 */
	public static function verify_signature( $payload, $header, $secret, $tolerance = 300 ) {
		if ( ! $secret || ! $header ) {
			return false;
		}
		$t    = 0;
		$sigs = array();
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$t = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$sigs[] = $kv[1];
			}
		}
		if ( ! $t || ! $sigs || abs( time() - $t ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $t . '.' . $payload, $secret );
		foreach ( $sigs as $s ) {
			if ( hash_equals( $expected, $s ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Map Stripe subscription status.
	 *
	 * @param string $s Stripe status.
	 * @return string
	 */
	public static function map_status( $s ) {
		switch ( $s ) {
			case 'active':
			case 'trialing':
				return 'active';
			case 'past_due':
			case 'unpaid':
			case 'paused':
				return 'on-hold';
			case 'incomplete':
				return 'pending';
			case 'canceled':
				return 'cancelled';
			case 'incomplete_expired':
				return 'expired';
		}
		return 'none';
	}

	/**
	 * Find the user for a Stripe object.
	 *
	 * @param array $obj Stripe object.
	 * @return int
	 */
	private function find_user( $obj ) {
		if ( ! empty( $obj['metadata']['amk_user_id'] ) ) {
			return (int) $obj['metadata']['amk_user_id'];
		}
		if ( ! empty( $obj['client_reference_id'] ) ) {
			return (int) $obj['client_reference_id'];
		}
		$customer = isset( $obj['customer'] ) ? $obj['customer'] : '';
		if ( $customer ) {
			$ids = get_users(
				array(
					'meta_key'   => 'amk_stripe_customer', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value' => $customer, // phpcs:ignore WordPress.DB.SlowDBQuery
					'fields'     => 'ID',
					'number'     => 1,
				)
			);
			if ( $ids ) {
				return (int) $ids[0];
			}
		}
		return 0;
	}

	/**
	 * Handle a webhook event array (also used by tests).
	 *
	 * @param array $event Event.
	 * @return int User id affected.
	 */
	public function handle_event( $event ) {
		$type = isset( $event['type'] ) ? $event['type'] : '';
		$obj  = isset( $event['data']['object'] ) ? $event['data']['object'] : array();
		$uid  = $this->find_user( $obj );
		if ( ! $uid || ! get_userdata( $uid ) ) {
			return 0;
		}
		switch ( $type ) {
			case 'checkout.session.completed':
				if ( ! empty( $obj['customer'] ) ) {
					update_user_meta( $uid, 'amk_stripe_customer', sanitize_text_field( $obj['customer'] ) );
				}
				if ( ! empty( $obj['subscription'] ) ) {
					update_user_meta( $uid, 'amk_stripe_sub', sanitize_text_field( $obj['subscription'] ) );
				}
				if ( isset( $obj['payment_status'] ) && in_array( $obj['payment_status'], array( 'paid', 'no_payment_required' ), true ) ) {
					update_user_meta( $uid, 'amk_stripe_status', 'active' );
				}
				break;
			case 'customer.subscription.created':
			case 'customer.subscription.updated':
			case 'customer.subscription.deleted':
				update_user_meta( $uid, 'amk_stripe_sub', sanitize_text_field( $obj['id'] ) );
				if ( ! empty( $obj['customer'] ) ) {
					update_user_meta( $uid, 'amk_stripe_customer', sanitize_text_field( $obj['customer'] ) );
				}
				update_user_meta( $uid, 'amk_stripe_status', self::map_status( 'customer.subscription.deleted' === $type ? 'canceled' : ( isset( $obj['status'] ) ? $obj['status'] : '' ) ) );
				$this->store_sub( $uid, $obj );
				break;
			case 'invoice.payment_failed':
				update_user_meta( $uid, 'amk_stripe_status', 'on-hold' );
				if ( ! empty( $obj['hosted_invoice_url'] ) ) {
					update_user_meta( $uid, 'amk_stripe_pay_url', esc_url_raw( $obj['hosted_invoice_url'] ) );
				}
				break;
			case 'invoice.paid':
				update_user_meta( $uid, 'amk_stripe_status', 'active' );
				delete_user_meta( $uid, 'amk_stripe_pay_url' );
				break;
		}
		delete_transient( 'amk_stripe_acc_' . $uid );
		AMK_Access::sync_user( $uid );
		return $uid;
	}

	/**
	 * REST webhook endpoint.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public function webhook( $req ) {
		$payload = $req->get_body();
		$sig     = $req->get_header( 'stripe_signature' );
		if ( ! self::verify_signature( $payload, (string) $sig, (string) amk_setting( 'stripe_webhook_secret' ) ) ) {
			return new WP_REST_Response( array( 'error' => 'bad signature' ), 400 );
		}
		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) ) {
			return new WP_REST_Response( array( 'error' => 'bad payload' ), 400 );
		}
		$this->handle_event( $event );
		return new WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * Status from stored webhook state.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public function user_status( $user_id ) {
		$s = (string) get_user_meta( $user_id, 'amk_stripe_status', true );
		return $s ? $s : 'none';
	}

	/**
	 * Users with a Stripe subscription.
	 *
	 * @return int[]
	 */
	public function subscriber_user_ids() {
		return array_map(
			'intval',
			get_users(
				array(
					'meta_key'     => 'amk_stripe_sub', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_compare' => 'EXISTS',
					'fields'       => 'ID',
					'number'       => 2000,
				)
			)
		);
	}

	/**
	 * Re-read each subscription from Stripe (in case a webhook was missed).
	 */
	public function reconcile() {
		if ( ! $this->is_available() ) {
			return;
		}
		foreach ( $this->subscriber_user_ids() as $uid ) {
			$sub = get_user_meta( $uid, 'amk_stripe_sub', true );
			if ( ! $sub ) {
				continue;
			}
			$data = $this->api( 'GET', 'subscriptions/' . rawurlencode( $sub ) );
			if ( ! is_wp_error( $data ) && isset( $data['status'] ) ) {
				update_user_meta( $uid, 'amk_stripe_status', self::map_status( $data['status'] ) );
			}
		}
	}

	/**
	 * Manage link (portal session created on click).
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public function manage_url( $user_id ) {
		return wp_nonce_url( add_query_arg( 'amk_stripe_portal', '1', home_url( '/' ) ), 'amk_stripe_portal' );
	}

	/**
	 * Open the Stripe customer portal.
	 */
	public function maybe_portal() {
		if ( empty( $_GET['amk_stripe_portal'] ) || ! is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		check_admin_referer( 'amk_stripe_portal' );
		$customer = get_user_meta( get_current_user_id(), 'amk_stripe_customer', true );
		if ( ! $customer ) {
			wp_safe_redirect( amk_page_url( 'dashboard' ) );
			exit;
		}
		$res = $this->api(
			'POST',
			'billing_portal/sessions',
			array(
				'customer'   => $customer,
				'return_url' => AMK_Account::url( 'membership' ),
			)
		);
		if ( is_wp_error( $res ) || empty( $res['url'] ) ) {
			wp_die( esc_html__( 'The subscription page could not be opened. Please try again or contact us.', 'amk-platform' ) );
		}
		wp_redirect( esc_url_raw( $res['url'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe-hosted page.
		exit;
	}

	/**
	 * Create a Checkout Session in subscription mode and redirect.
	 *
	 * @param int $product_id Product (unused: Stripe Price ID is used).
	 * @return WP_Error|null
	 */
	public function start_checkout( $product_id ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'unavailable', $this->missing_reason() );
		}
		$user = wp_get_current_user();
		$args = array(
			'mode'                              => 'subscription',
			'line_items[0][price]'              => amk_setting( 'stripe_price_id' ),
			'line_items[0][quantity]'           => 1,
			'client_reference_id'               => $user->ID,
			'subscription_data[metadata][amk_user_id]' => $user->ID,
			'success_url'                       => add_query_arg( 'amk_joined', '1', amk_page_url( 'dashboard' ) ),
			'cancel_url'                        => amk_page_url( 'classes' ),
			'allow_promotion_codes'             => 'true',
		);
		$customer = get_user_meta( $user->ID, 'amk_stripe_customer', true );
		if ( $customer ) {
			$args['customer'] = $customer;
		} else {
			$args['customer_email'] = $user->user_email;
		}
		$res = $this->api( 'POST', 'checkout/sessions', $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['url'] ) ) {
			return new WP_Error( 'no_url', __( 'Stripe did not return a checkout page.', 'amk-platform' ) );
		}
		wp_redirect( esc_url_raw( $res['url'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe-hosted checkout.
		exit;
	}

	/**
	 * Keep the bits of a Stripe subscription the Hub shows.
	 *
	 * @param int   $uid User.
	 * @param array $obj Stripe subscription object.
	 */
	public function store_sub( $uid, $obj ) {
		$item = isset( $obj['items']['data'][0] ) ? $obj['items']['data'][0] : array();
		$end  = isset( $obj['current_period_end'] ) ? (int) $obj['current_period_end'] : ( isset( $item['current_period_end'] ) ? (int) $item['current_period_end'] : 0 );
		$data = array(
			'period_end'    => $end,
			'cancel_at_end' => ! empty( $obj['cancel_at_period_end'] ),
			'start'         => isset( $obj['start_date'] ) ? (int) $obj['start_date'] : 0,
			'amount'        => isset( $item['price']['unit_amount'] ) ? (int) $item['price']['unit_amount'] / 100 : 0,
			'interval'      => isset( $item['price']['recurring']['interval'] ) ? sanitize_key( $item['price']['recurring']['interval'] ) : 'month',
			'interval_n'    => isset( $item['price']['recurring']['interval_count'] ) ? (int) $item['price']['recurring']['interval_count'] : 1,
			'plan'          => isset( $item['price']['nickname'] ) ? sanitize_text_field( (string) $item['price']['nickname'] ) : '',
		);
		$pm = isset( $obj['default_payment_method'] ) && is_array( $obj['default_payment_method'] ) ? $obj['default_payment_method'] : array();
		if ( isset( $pm['card']['last4'] ) ) {
			$data['last4'] = sanitize_text_field( $pm['card']['last4'] );
			$data['brand'] = sanitize_text_field( isset( $pm['card']['brand'] ) ? $pm['card']['brand'] : '' );
		} else {
			$old = (array) get_user_meta( $uid, 'amk_stripe_details', true );
			if ( ! empty( $old['last4'] ) ) {
				$data['last4'] = $old['last4'];
				$data['brand'] = isset( $old['brand'] ) ? $old['brand'] : '';
			}
		}
		update_user_meta( $uid, 'amk_stripe_details', $data );
	}

	/**
	 * Membership details for the Hub (refreshed from Stripe at most every 10 minutes).
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public function account( $user_id ) {
		$out = AMK_Subscriptions::empty_account();
		$sub = (string) get_user_meta( $user_id, 'amk_stripe_sub', true );
		if ( '' === $sub ) {
			return $out;
		}
		if ( $this->is_available() && ! get_transient( 'amk_stripe_acc_' . $user_id ) ) {
			$data = $this->api( 'GET', 'subscriptions/' . rawurlencode( $sub ) . '?expand[]=default_payment_method' );
			if ( ! is_wp_error( $data ) && isset( $data['status'] ) ) {
				update_user_meta( $user_id, 'amk_stripe_status', self::map_status( $data['status'] ) );
				$this->store_sub( $user_id, $data );
			}
			set_transient( 'amk_stripe_acc_' . $user_id, 1, 10 * MINUTE_IN_SECONDS );
		}
		$d      = wp_parse_args( (array) get_user_meta( $user_id, 'amk_stripe_details', true ), array( 'period_end' => 0, 'cancel_at_end' => false, 'start' => 0, 'amount' => 0, 'interval' => 'month', 'interval_n' => 1, 'plan' => '', 'last4' => '', 'brand' => '' ) );
		$status = $this->user_status( $user_id );
		$pid    = AMK_Subscriptions::membership_product_id();

		$out['sub_id']        = $sub;
		$out['status']        = $status;
		$out['plan']          = '' !== $d['plan'] ? $d['plan'] : ( $pid ? get_the_title( $pid ) : __( 'AMK Student Membership', 'amk-platform' ) );
		$out['price']         = (float) $d['amount'];
		$out['interval']      = $d['interval'];
		$out['interval_n']    = max( 1, (int) $d['interval_n'] );
		$out['next']          = (int) $d['period_end'];
		$out['since']         = (int) $d['start'];
		$out['last4']         = (string) $d['last4'];
		$out['method']        = '' !== $out['last4'] ? trim( ucfirst( $d['brand'] ) . ' •••• ' . $out['last4'] ) : __( 'Card (managed by Stripe)', 'amk-platform' );
		$out['cancel_at_end'] = (bool) $d['cancel_at_end'];
		$portal               = $this->manage_url( $user_id );
		if ( in_array( $status, array( 'active', 'on-hold' ), true ) ) {
			$out['change_url'] = $portal;
		}
		if ( 'on-hold' === $status ) {
			$pay            = (string) get_user_meta( $user_id, 'amk_stripe_pay_url', true );
			$out['pay_url'] = '' !== $pay ? $pay : $portal;
		}
		$out['can_cancel']     = in_array( $status, array( 'active', 'on-hold' ), true ) && ! $out['cancel_at_end'];
		$out['can_reactivate'] = 'active' === $status && $out['cancel_at_end'];
		return $out;
	}

	/**
	 * Cancel at the end of the paid period.
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public function cancel( $user_id ) {
		return $this->set_cancel_at_end( $user_id, true );
	}

	/**
	 * Undo "cancel at period end".
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public function reactivate( $user_id ) {
		return $this->set_cancel_at_end( $user_id, false );
	}

	/**
	 * Set cancel_at_period_end on the user's Stripe subscription.
	 *
	 * @param int  $user_id User.
	 * @param bool $on      Cancel at end?
	 * @return true|WP_Error
	 */
	private function set_cancel_at_end( $user_id, $on ) {
		$sub = (string) get_user_meta( $user_id, 'amk_stripe_sub', true );
		if ( '' === $sub || ! $this->is_available() ) {
			return new WP_Error( 'no_sub', __( 'We could not find a membership to change.', 'amk-platform' ) );
		}
		$res = $this->api( 'POST', 'subscriptions/' . rawurlencode( $sub ), array( 'cancel_at_period_end' => $on ? 'true' : 'false' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$this->store_sub( $user_id, $res );
		if ( isset( $res['status'] ) ) {
			update_user_meta( $user_id, 'amk_stripe_status', self::map_status( $res['status'] ) );
		}
		delete_transient( 'amk_stripe_acc_' . $user_id );
		AMK_Access::sync_user( $user_id );
		return true;
	}

	/**
	 * Nothing to change on the Woo product for Stripe Billing (the Price lives in Stripe).
	 *
	 * @param int    $product_id Product.
	 * @param string $interval   Interval.
	 */
	public function setup_product( $product_id, $interval = 'month' ) {
		update_post_meta( $product_id, '_amk_stripe_billing_note', __( 'With the Stripe Billing driver the price charged is the Stripe Price set in AMK Settings → Settings.', 'amk-platform' ) );
	}
}
