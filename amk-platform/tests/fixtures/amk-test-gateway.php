<?php
/**
 * TEST SITES ONLY (copy to wp-content/mu-plugins/): a stand-in card payment method for the
 * 2.5.0 checkout and Hub tests, used where Stripe test mode is not reachable. It is only
 * switched on while the option amk_test_gateway is set (the tests set and remove it).
 *
 * It sends nothing anywhere. Card 4242 4242 4242 4242 is accepted and saved as a card token
 * (so the Hub can show "Visa •••• 4242" and renewals have a saved card); 4000 0000 0000 0002
 * is declined. Like Stripe, it saves a card when WP Swings asks it to change the payment method.
 *
 * @package AMK
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		/** Stand-in card gateway. */
		class AMK_Test_Card_Gateway extends WC_Payment_Gateway { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound

			/** Constructor. */
			public function __construct() {
				$this->id                 = 'amk_test_card';
				$this->method_title       = 'AMK test card (stand-in)';
				$this->method_description = 'Test sites only.';
				$this->title              = 'Card';
				$this->description        = 'Visa, Mastercard, Amex';
				$this->has_fields         = true;
				$this->enabled            = get_option( 'amk_test_gateway' ) ? 'yes' : 'no';
				$this->supports           = array( 'products', 'refunds', 'tokenization', 'add_payment_method' );
			}

			/** Card fields laid out like Stripe's card element. */
			public function payment_fields() {
				echo '<p class="amk-co__testnote">Test card (stand-in for Stripe on this test site).</p>';
				echo '<div class="amk-co__card">';
				echo '<p class="form-row form-row-wide"><label for="amk_test_number">Card number</label><input id="amk_test_number" class="input-text" name="amk_test_number" inputmode="numeric" autocomplete="cc-number" placeholder="1234 1234 1234 1234"></p>';
				echo '<p class="form-row form-row-first"><label for="amk_test_exp">MM / YY</label><input id="amk_test_exp" class="input-text" name="amk_test_exp" autocomplete="cc-exp" placeholder="MM / YY"></p>';
				echo '<p class="form-row form-row-last"><label for="amk_test_cvc">CVC</label><input id="amk_test_cvc" class="input-text" name="amk_test_cvc" inputmode="numeric" autocomplete="cc-csc" placeholder="CVC"></p>';
				echo '<p class="form-row form-row-wide"><label for="amk_test_postcode">Postcode</label><input id="amk_test_postcode" class="input-text" name="amk_test_postcode" autocomplete="postal-code" placeholder="Postcode"></p>';
				echo '</div>';
			}

			/**
			 * Card number from the form.
			 *
			 * @return string
			 */
			private function number() {
				return isset( $_POST['amk_test_number'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['amk_test_number'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			}

			/** Validate. */
			public function validate_fields() {
				$n = $this->number();
				if ( strlen( $n ) < 15 ) {
					wc_add_notice( 'Please enter your card number.', 'error', array( 'id' => 'amk_test_number' ) );
					return false;
				}
				return true;
			}

			/**
			 * Save the card as a token for the customer.
			 *
			 * @param int $user_id User.
			 * @return WC_Payment_Token_CC|null
			 */
			private function save_token( $user_id ) {
				if ( ! $user_id ) {
					return null;
				}
				$n     = $this->number();
				$token = new WC_Payment_Token_CC();
				$token->set_token( 'amk_test_' . wp_generate_password( 12, false ) );
				$token->set_gateway_id( $this->id );
				$token->set_card_type( '5' === substr( $n, 0, 1 ) ? 'mastercard' : 'visa' );
				$token->set_last4( substr( $n, -4 ) );
				$token->set_expiry_month( '12' );
				$token->set_expiry_year( (string) ( (int) gmdate( 'Y' ) + 3 ) );
				$token->set_user_id( $user_id );
				$token->save();
				WC_Payment_Tokens::set_users_default( $user_id, $token->get_id() );
				return $token;
			}

			/**
			 * Take the payment (or, for WP Swings' change of card, just save the card).
			 *
			 * @param int  $order_id       Order or subscription.
			 * @param bool $retry          Unused.
			 * @param bool $change_method  WP Swings: changing the card of a subscription.
			 * @return array
			 */
			public function process_payment( $order_id, $retry = false, $change_method = false ) {
				$order = wc_get_order( $order_id );
				if ( '4000000000000002' === $this->number() ) {
					wc_add_notice( 'Your card was declined. Please try a different card.', 'error' );
					if ( $order && ! $change_method ) {
						$order->update_status( 'failed', 'Test card declined.' );
					}
					return array( 'result' => 'failure' );
				}
				$uid = $order ? (int) $order->get_customer_id() : 0;
				if ( ! $uid && $order ) {
					$uid = (int) $order->get_meta( 'wps_customer_id' ); // WP Swings subscriptions keep the owner here.
				}
				$token = $this->save_token( $uid ? $uid : get_current_user_id() );
				if ( $token && $order ) {
					$order->add_payment_token( $token );
				}
				if ( $change_method ) {
					return array( 'result' => 'success', 'redirect' => '' );
				}
				$order->payment_complete( 'amk_test_' . $order_id );
				if ( WC()->cart ) {
					WC()->cart->empty_cart();
				}
				return array(
					'result'   => 'success',
					'redirect' => $this->get_return_url( $order ),
				);
			}

			/**
			 * Hub → Account settings → Add a card.
			 *
			 * @return array
			 */
			public function add_payment_method() {
				$token = $this->save_token( get_current_user_id() );
				return array(
					'result'   => $token ? 'success' : 'failure',
					'redirect' => wc_get_endpoint_url( 'payment-methods' ),
				);
			}

			/**
			 * Refunds always succeed (nothing is sent).
			 *
			 * @param int    $order_id Order.
			 * @param float  $amount   Amount.
			 * @param string $reason   Reason.
			 * @return bool
			 */
			public function process_refund( $order_id, $amount = null, $reason = '' ) {
				return true;
			}
		}

		add_filter(
			'woocommerce_payment_gateways',
			function ( $gws ) {
				$gws[] = 'AMK_Test_Card_Gateway';
				return $gws;
			}
		);
	},
	20
);

// Allowed by the AMK checkout rules and by WP Swings for subscriptions (like Stripe).
add_filter(
	'amk_extra_allowed_gateways',
	function ( $ids ) {
		if ( get_option( 'amk_test_gateway' ) ) {
			$ids[] = 'amk_test_card';
		}
		return $ids;
	}
);
foreach ( array( 'wps_sfw_supported_payment_gateway_for_woocommerce', 'wps_sfw_supported_add_payment_gateway' ) as $amk_hook ) {
	add_filter(
		$amk_hook,
		function ( $ids ) {
			$ids[] = 'amk_test_card';
			return $ids;
		}
	);
}
