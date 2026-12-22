<?php
/**
 * Checkout in AMK style (2.5.0): two steps (your details, payment), order summary with the
 * membership's billing lines, pay button with the amount, branded thank-you page, and a clear
 * message when no payment method is switched on. Classic checkout uses the templates in
 * templates/woocommerce/; the block checkout gets the same lines, fields and messages.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checkout.
 */
class AMK_Checkout {

	/**
	 * Templates this plugin replaces.
	 */
	const TEMPLATES = array( 'checkout/form-checkout.php', 'checkout/form-billing.php', 'checkout/review-order.php', 'checkout/thankyou.php', 'myaccount/wps-add-new-payment-details.php' );

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_filter( 'woocommerce_locate_template', array( __CLASS__, 'locate' ), 20, 2 );
		add_action( 'wp', array( __CLASS__, 'unhook' ), 20 );
		add_action( 'wp_loaded', array( __CLASS__, 'skip_readd' ), 19 );
		add_action( 'template_redirect', array( __CLASS__, 'unhook_blocks' ), 50 );
		add_action( 'template_redirect', array( __CLASS__, 'keep_change_card_notices' ), 1 );
		add_filter( 'woocommerce_order_button_text', array( __CLASS__, 'button_text' ), 1000 );
		add_filter( 'woocommerce_order_button_html', array( __CLASS__, 'button_html' ), 50 );
		add_filter( 'woocommerce_no_available_payment_methods_message', array( __CLASS__, 'no_gateways_message' ), 50 );
		add_filter( 'woocommerce_get_terms_and_conditions_checkbox_text', array( __CLASS__, 'terms_text' ), 50 );
		add_filter( 'woocommerce_checkout_registration_enabled', '__return_true', 20 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'fields' ), 60 );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'block_locale' ), 50 );
		add_filter( 'render_block_woocommerce/checkout-order-summary-block', array( __CLASS__, 'block_summary' ), 20 );
		add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'block_notice' ), 20 );
		add_filter( 'woocommerce_thankyou_order_received_text', array( __CLASS__, 'received_text' ), 20, 2 );
		add_filter( 'hello_elementor_page_title', array( __CLASS__, 'theme_title' ), 20 );
		add_filter( 'woocommerce_checkout_required_field_notice', array( __CLASS__, 'required_notice' ), 20, 3 );
		// The membership's short text is written with {session}: fill it in wherever it is shown.
		add_filter( 'woocommerce_product_get_short_description', array( 'AMK_UI', 'tokens' ), 20 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'drop_basket_notice' ), 5 );
	}

	/**
	 * Use the AMK checkout templates (a theme can still override them in woocommerce/checkout/).
	 *
	 * @param string $template      Found template.
	 * @param string $template_name Template name.
	 * @return string
	 */
	public static function locate( $template, $template_name ) {
		if ( ! in_array( $template_name, self::TEMPLATES, true ) || ! apply_filters( 'amk_checkout_templates', true ) ) {
			return $template;
		}
		$theme = locate_template( array( 'woocommerce/' . $template_name ) );
		if ( $theme ) {
			return $theme;
		}
		$own = AMK_DIR . 'templates/woocommerce/' . $template_name;
		return file_exists( $own ) ? $own : $template;
	}

	/**
	 * Remove WP Swings' "Renewal for…" table rows and button text, and WooCommerce's coupon and login
	 * toggles (the AMK summary has its own discount field and log-in link).
	 */
	public static function unhook() {
		self::remove_method( 'woocommerce_review_order_after_order_total', 'wps_sfw_show_recurring_information' );
		self::remove_method( 'woocommerce_order_button_text', 'wps_sfw_woocommerce_order_button_text' );
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		// Notices print inside the AMK checkout box (woocommerce_before_checkout_form), not above it.
		remove_action( 'woocommerce_before_checkout_form_cart_notices', 'woocommerce_output_all_notices', 10 );
	}

	/**
	 * Notices for the "Change your payment card" page (e.g. a declined card). WP Swings
	 * clears the page's output buffer before it prints its form, which wipes the
	 * notices WooCommerce printed, so the AMK template prints this copy instead.
	 *
	 * @var array
	 */
	public static $change_card_notices = array();

	/**
	 * Keep a copy of the notices on the change-card page.
	 */
	public static function keep_change_card_notices() {
		if ( isset( $_GET['wps_add_payment_method'] ) && function_exists( 'wc_get_notices' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the page.
			self::$change_card_notices = (array) wc_get_notices();
		}
	}

	/**
	 * Block checkout: WP Swings adds its renewal table to the order summary on template_redirect.
	 */
	public static function unhook_blocks() {
		self::remove_method( 'render_block_woocommerce/checkout-order-summary-block', 'wps_sfw_add_subscription_totals_on_cart_block' );
	}

	/**
	 * Remove an object method hooked by another plugin (its instance is not reachable).
	 *
	 * @param string $hook   Hook.
	 * @param string $method Method name.
	 * @return int Callbacks removed.
	 */
	public static function remove_method( $hook, $method ) {
		global $wp_filter;
		$n = 0;
		if ( empty( $wp_filter[ $hook ] ) ) {
			return 0;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $cb ) {
				if ( is_array( $cb['function'] ) && isset( $cb['function'][1] ) && $method === $cb['function'][1] ) {
					remove_filter( $hook, $cb['function'], $priority );
					++$n;
				}
			}
		}
		return $n;
	}

	/**
	 * A "join" link opened twice: the membership is already in the basket, so don't add it again
	 * (WP Swings would refuse with "You can not add multiple subscription products in cart").
	 */
	public static function skip_readd() {
		if ( empty( $_REQUEST['add-to-cart'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$pid = absint( wp_unslash( $_REQUEST['add-to-cart'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $pid || 'yes' !== get_post_meta( $pid, '_wps_sfw_product', true ) ) {
			return;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) $item['product_id'] === $pid ) {
				unset( $_REQUEST['add-to-cart'], $_GET['add-to-cart'], $_POST['add-to-cart'] ); // phpcs:ignore WordPress.Security.NonceVerification
				return;
			}
		}
	}

	/**
	 * "Please enter your first name." instead of "Billing First name is a required field."
	 *
	 * @param string $notice Notice.
	 * @param string $label  Field label.
	 * @param string $key    Field key.
	 * @return string
	 */
	public static function required_notice( $notice, $label, $key = '' ) {
		if ( 'account_password' === $key ) {
			return __( 'Please choose a password for your account.', 'amk-platform' );
		}
		$label = trim( preg_replace( '/^(billing|shipping)\s+/i', '', wp_strip_all_tags( (string) $label ) ) );
		if ( '' === $label ) {
			return $notice;
		}
		/* translators: %s field label in lower case, e.g. "first name" */
		return sprintf( __( 'Please enter your %s.', 'amk-platform' ), function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label ) );
	}

	/**
	 * The checkout and thank-you pages print their own heading.
	 *
	 * @param bool $show Show the theme's page title.
	 * @return bool
	 */
	public static function theme_title( $show ) {
		return function_exists( 'is_checkout' ) && is_checkout() && apply_filters( 'amk_checkout_templates', true ) ? false : $show;
	}

	/**
	 * "… has been added to your basket. View basket" is noise on the checkout: the summary shows the item.
	 */
	public static function drop_basket_notice() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$all = WC()->session->get( 'wc_notices', array() );
		if ( ! empty( $all['success'] ) ) {
			unset( $all['success'] );
			WC()->session->set( 'wc_notices', $all );
		}
	}

	/* ---------------------------------------------------------------------
	 * Basket facts
	 * ------------------------------------------------------------------- */

	/**
	 * The subscription line in the basket, or null.
	 *
	 * @return array|null Cart item.
	 */
	public static function sub_item() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return null;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$pid = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
			if ( $pid && 'yes' === get_post_meta( $pid, '_wps_sfw_product', true ) ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Billing facts for a subscription in the basket.
	 *
	 * @return array|null { every, amount (float), amount_html, next (timestamp), interval, n, billed }
	 */
	public static function billing() {
		$item = self::sub_item();
		if ( ! $item ) {
			return null;
		}
		$pid      = (int) $item['product_id'];
		$product  = wc_get_product( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $pid );
		$n        = max( 1, (int) get_post_meta( $pid, 'wps_sfw_subscription_number', true ) );
		$interval = (string) get_post_meta( $pid, 'wps_sfw_subscription_interval', true );
		$interval = in_array( $interval, array( 'day', 'week', 'month', 'year' ), true ) ? $interval : 'month';
		$trial_n  = (int) get_post_meta( $pid, 'wps_sfw_subscription_free_trial_number', true );
		$trial_i  = (string) get_post_meta( $pid, 'wps_sfw_subscription_free_trial_interval', true );
		$qty      = max( 1, (int) $item['quantity'] );
		$amount   = $product ? (float) wc_get_price_to_display( $product, array( 'price' => (float) $product->get_price( 'edit' ) ) ) * $qty : 0.0;
		$amount   = (float) apply_filters( 'amk_checkout_recurring_amount', $amount, $item );
		$now      = time();
		$next     = $trial_n > 0 && in_array( $trial_i, array( 'day', 'week', 'month', 'year' ), true ) ? strtotime( '+' . $trial_n . ' ' . $trial_i, $now ) : strtotime( '+' . $n . ' ' . $interval, $now );
		$words    = array(
			'day'   => array( __( 'Billed daily', 'amk-platform' ), __( 'Then every day', 'amk-platform' ), /* translators: %d days */ _n_noop( 'Then every %d day', 'Then every %d days', 'amk-platform' ) ),
			'week'  => array( __( 'Billed weekly', 'amk-platform' ), __( 'Then every week', 'amk-platform' ), /* translators: %d weeks */ _n_noop( 'Then every %d week', 'Then every %d weeks', 'amk-platform' ) ),
			'month' => array( __( 'Billed monthly', 'amk-platform' ), __( 'Then every month', 'amk-platform' ), /* translators: %d months */ _n_noop( 'Then every %d month', 'Then every %d months', 'amk-platform' ) ),
			'year'  => array( __( 'Billed yearly', 'amk-platform' ), __( 'Then every year', 'amk-platform' ), /* translators: %d years */ _n_noop( 'Then every %d year', 'Then every %d years', 'amk-platform' ) ),
		);
		$w = $words[ $interval ];
		if ( $n > 1 ) {
			$units  = array(
				'day'   => __( 'days', 'amk-platform' ),
				'week'  => __( 'weeks', 'amk-platform' ),
				'month' => __( 'months', 'amk-platform' ),
				'year'  => __( 'years', 'amk-platform' ),
			);
			/* translators: 1: number, 2: "months" */
			$billed = sprintf( __( 'Billed every %1$d %2$s', 'amk-platform' ), $n, $units[ $interval ] );
			$every  = sprintf( translate_nooped_plural( $w[2], $n, 'amk-platform' ), $n );
		} else {
			$billed = $w[0];
			$every  = $w[1];
		}
		return array(
			'billed'      => $billed . ' · ' . __( 'cancel any time', 'amk-platform' ),
			'every'       => $every,
			'amount'      => $amount,
			'amount_html' => wc_price( $amount ),
			'next'        => (int) $next,
			'interval'    => $interval,
			'n'           => $n,
			'trial'       => $trial_n > 0,
		);
	}

	/**
	 * Whether the basket can be paid: the total is above zero and a payment method is available.
	 *
	 * @return bool
	 */
	public static function no_gateways() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->needs_payment() ) {
			return false;
		}
		return ! WC()->payment_gateways() || ! WC()->payment_gateways()->get_available_payment_gateways();
	}

	/**
	 * Basket total as plain text (e.g. "£49.00").
	 *
	 * @return string
	 */
	public static function total_text() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '';
		}
		return trim( html_entity_decode( wp_strip_all_tags( WC()->cart->get_total() ), ENT_QUOTES, 'UTF-8' ) );
	}

	/* ---------------------------------------------------------------------
	 * Classic checkout text
	 * ------------------------------------------------------------------- */

	/**
	 * Pay button: "Pay £49.00 and join", "Pay £12.00", or the free-download text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function button_text( $text ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $text;
		}
		if ( 0.0 === (float) WC()->cart->get_total( 'edit' ) ) {
			return self::sub_item() ? __( 'Start my membership', 'amk-platform' ) : __( 'Get my free download', 'amk-platform' );
		}
		$total = self::total_text();
		/* translators: %s amount, e.g. £49.00 */
		return self::sub_item() ? sprintf( __( 'Pay %s and join', 'amk-platform' ), $total ) : sprintf( __( 'Pay %s', 'amk-platform' ), $total );
	}

	/**
	 * No pay button when nothing can take the payment.
	 *
	 * @param string $html Button.
	 * @return string
	 */
	public static function button_html( $html ) {
		return self::no_gateways() ? '' : $html;
	}

	/**
	 * Message in place of the payment methods when none is switched on.
	 *
	 * @return string
	 */
	public static function no_gateways_message() {
		$contact = amk_page_url( 'contact' );
		/* translators: %s contact page link */
		return sprintf( __( 'Payments are not available yet – please <a href="%s">contact us</a>.', 'amk-platform' ), esc_url( $contact ) );
	}

	/**
	 * Notice for administrators on the checkout page.
	 *
	 * @return string
	 */
	public static function admin_notice() {
		if ( ! self::no_gateways() || ! current_user_can( 'manage_woocommerce' ) ) {
			return '';
		}
		$url = class_exists( 'AMK_Studio' ) ? AMK_Studio::url( 'settings/payments' ) : admin_url( 'admin.php?page=wc-settings&tab=checkout' );
		return '<div class="amk-co__admin" role="note" data-amk-no-gateway-admin><strong>' . esc_html__( 'Only you can see this: no payment method is switched on', 'amk-platform' ) . '</strong><p>' . esc_html__( 'Visitors see "Payments are not available yet" and cannot pay. Connect Stripe or PayPal to take payments.', 'amk-platform' ) . '</p><a class="amk-btn amk-btn--navy" href="' . esc_url( $url ) . '">' . esc_html__( 'Open payment settings in Studio', 'amk-platform' ) . '</a></div>';
	}

	/**
	 * Terms checkbox text: explains the renewal when the basket has a membership.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function terms_text( $text ) {
		$b = self::billing();
		if ( ! $b ) {
			return __( 'I agree to the [terms].', 'amk-platform' );
		}
		$period = array(
			'day'   => __( 'every day', 'amk-platform' ),
			'week'  => __( 'every week', 'amk-platform' ),
			'month' => __( 'every month', 'amk-platform' ),
			'year'  => __( 'every year', 'amk-platform' ),
		);
		/* translators: %s "every month" */
		return sprintf( __( 'I agree to the [terms]. The membership renews %s until I cancel. I can cancel any time from my dashboard.', 'amk-platform' ), $period[ $b['interval'] ] );
	}

	/**
	 * Field labels and help as in the design; the account password reads as a choice.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function fields( $fields ) {
		if ( isset( $fields['billing']['billing_email'] ) ) {
			$fields['billing']['billing_email']['label']       = __( 'Email', 'amk-platform' );
			$fields['billing']['billing_email']['placeholder'] = __( 'you@example.com', 'amk-platform' );
			$fields['billing']['billing_email']['description'] = __( 'Your receipt and login details go here.', 'amk-platform' );
			$fields['billing']['billing_email']['class']       = array( 'form-row-wide' );
		}
		foreach ( array( 'billing_first_name' => 'form-row-first', 'billing_last_name' => 'form-row-last' ) as $k => $cls ) {
			if ( isset( $fields['billing'][ $k ] ) ) {
				$fields['billing'][ $k ]['class'] = array( $cls );
			}
		}
		if ( isset( $fields['account']['account_password'] ) ) {
			$fields['account']['account_password']['label']       = __( 'Choose a password for your account', 'amk-platform' );
			$fields['account']['account_password']['placeholder'] = '';
			$fields['account']['account_password']['description'] = __( 'At least 8 characters. You use it to log in to your dashboard.', 'amk-platform' );
		}
		return $fields;
	}

	/**
	 * Thank-you text (only used when the AMK template is replaced by a theme).
	 *
	 * @param string   $text  Text.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function received_text( $text, $order ) {
		return $order ? __( 'Thank you. Your order is confirmed and a receipt is on its way to your inbox.', 'amk-platform' ) : $text;
	}

	/* ---------------------------------------------------------------------
	 * Summary and thank-you helpers (used by the templates)
	 * ------------------------------------------------------------------- */

	/**
	 * Title of the order summary: the product when there is one line.
	 *
	 * @return string
	 */
	public static function summary_title() {
		$items = WC()->cart ? WC()->cart->get_cart() : array();
		if ( 1 === count( $items ) ) {
			$it = reset( $items );
			return $it['data'] ? $it['data']->get_name() : '';
		}
		/* translators: %d items */
		return sprintf( _n( '%d item', '%d items', count( $items ), 'amk-platform' ), count( $items ) );
	}

	/**
	 * Kind of an order for the thank-you page: membership | course | resource | masterclass | other.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function order_kind( $order ) {
		$kinds = array();
		foreach ( $order->get_items() as $item ) {
			$pid = is_callable( array( $item, 'get_product_id' ) ) ? (int) $item->get_product_id() : 0;
			if ( ! $pid ) {
				continue;
			}
			if ( AMK_Subscriptions::product_grants_access( $pid ) ) {
				$kinds[] = 'membership';
			} elseif ( get_post_meta( $pid, '_amk_masterclass_id', true ) ) {
				$kinds[] = 'masterclass';
			} else {
				$p       = wc_get_product( $pid );
				$kinds[] = $p && $p->is_downloadable() ? 'resource' : 'other';
			}
		}
		foreach ( array( 'membership', 'masterclass', 'resource' ) as $k ) {
			if ( in_array( $k, $kinds, true ) ) {
				return $k;
			}
		}
		return 'other';
	}

	/**
	 * First lesson the buyer can open now (to "Start your first lesson"), or ''.
	 *
	 * @param int $uid User.
	 * @return string
	 */
	public static function first_lesson_url( $uid ) {
		if ( ! $uid ) {
			return '';
		}
		foreach ( AMK_LMS::courses() as $c ) {
			$cid = is_object( $c ) ? $c->ID : (int) $c;
			if ( ! amk_user_has_access( $uid, $cid ) ) {
				continue;
			}
			$next = AMK_LMS::continue_lesson( $uid, $cid );
			if ( ! $next ) {
				$ids  = AMK_LMS::lesson_ids( $cid );
				$next = $ids ? (int) $ids[0] : 0;
			}
			if ( $next && amk_user_has_access( $uid, $next ) ) {
				return get_permalink( $next );
			}
		}
		return '';
	}

	/* ---------------------------------------------------------------------
	 * Block checkout
	 * ------------------------------------------------------------------- */

	/**
	 * Block checkout reads the address form from the country locale: for a basket without anything
	 * to post, keep only the country (the block form cannot leave it out).
	 *
	 * @param array $locale Locale per country.
	 * @return array
	 */
	public static function block_locale( $locale ) {
		if ( is_admin() || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() || WC()->cart->needs_shipping() ) {
			return $locale;
		}
		if ( ! function_exists( 'has_block' ) || ! is_checkout() || ! has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ) {
			return $locale;
		}
		// The block address form always asks for the country; the card form collects the postcode.
		$hide = array( 'company', 'address_1', 'address_2', 'city', 'state', 'phone', 'postcode' );
		$countries = array_keys( WC()->countries->get_countries() );
		foreach ( $countries as $cc ) {
			foreach ( $hide as $f ) {
				$locale[ $cc ][ $f ]['hidden']   = true;
				$locale[ $cc ][ $f ]['required'] = false;
			}
		}
		return $locale;
	}

	/**
	 * Billing lines under the block checkout's order summary.
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public static function block_summary( $content ) {
		$b = self::billing();
		if ( ! $b ) {
			return $content;
		}
		return $content . '<div class="amk-co__blocklines" data-amk-billing-lines>' . self::billing_lines_html( $b, self::total_text() ) . '</div>';
	}

	/**
	 * Messages above the block checkout (no payment method).
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public static function block_notice( $content ) {
		if ( ! self::no_gateways() ) {
			return $content;
		}
		$box = self::admin_notice() . '<div class="amk-co__nopay" role="alert" data-amk-no-gateway>' . wp_kses_post( self::no_gateways_message() ) . '</div>';
		return $box . $content;
	}

	/**
	 * "Billed monthly · cancel any time", "Today", "Then every month", "Next payment".
	 *
	 * @param array  $b     Billing facts.
	 * @param string $today Amount today.
	 * @return string
	 */
	public static function billing_lines_html( $b, $today ) {
		$rows  = '<p class="amk-co__billed">' . esc_html( $b['billed'] ) . '</p><dl class="amk-co__dl">';
		$rows .= '<div><dt>' . esc_html__( 'Today', 'amk-platform' ) . '</dt><dd data-amk-today>' . esc_html( $today ) . '</dd></div>';
		$rows .= '<div><dt>' . esc_html( $b['every'] ) . '</dt><dd data-amk-every>' . wp_kses_post( $b['amount_html'] ) . '</dd></div>';
		$rows .= '<div><dt>' . esc_html__( 'Next payment', 'amk-platform' ) . '</dt><dd data-amk-next>' . esc_html( wp_date( 'j F Y', $b['next'] ) ) . '</dd></div></dl>';
		return $rows;
	}
}
