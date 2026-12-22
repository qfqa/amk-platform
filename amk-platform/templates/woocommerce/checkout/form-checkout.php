<?php
/**
 * AMK checkout (replaces woocommerce/checkout/form-checkout.php, based on WooCommerce 9.4.0).
 * Step 1 "Your details", step 2 "Payment", order summary on the right (on top, folded, on phones).
 *
 * @package AMK_Platform
 * @version 9.4.0
 *
 * @var WC_Checkout $checkout
 */

defined( 'ABSPATH' ) || exit;

$amk_billing = AMK_Checkout::billing();
$amk_total   = AMK_Checkout::total_text();
$amk_login   = add_query_arg( 'redirect_to', rawurlencode( wc_get_checkout_url() ), amk_page_url( 'login' ) );
?>
<div class="amk amk-co" data-amk-checkout>
	<div class="amk-co__bar">
		<h1 class="amk-co__h1"><?php esc_html_e( 'Checkout', 'amk-platform' ); ?></h1>
		<span class="amk-co__secure"><?php echo AMK_Icons::get( 'lock', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php esc_html_e( 'Secure checkout', 'amk-platform' ); ?></span>
	</div>
	<?php echo AMK_Checkout::admin_notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
	<?php do_action( 'woocommerce_before_checkout_form', $checkout ); ?>
	<?php
	// If checkout registration is disabled and not logged in, the user cannot checkout.
	if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
		echo '<p class="amk-co__note">' . esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) ) . '</p></div>'; // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		return;
	}
	?>

	<form name="checkout" method="post" class="checkout woocommerce-checkout amk-co__grid" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php esc_attr_e( 'Checkout', 'amk-platform' ); ?>">

		<details class="amk-co__sum" open data-amk-summary>
			<summary class="amk-co__sumbar">
				<span><?php esc_html_e( 'Order summary', 'amk-platform' ); ?></span>
				<strong data-amk-sum-total><?php echo esc_html( $amk_total ); ?></strong>
				<?php echo AMK_Icons::get( 'chevron-down', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
			</summary>
			<div class="amk-co__sumcard">
				<div class="amk-co__sumhead">
					<span><?php esc_html_e( 'Order summary', 'amk-platform' ); ?></span>
					<strong><?php echo esc_html( AMK_Checkout::summary_title() ); ?></strong>
					<?php if ( $amk_billing ) : ?>
						<span><?php echo esc_html( $amk_billing['billed'] ); ?></span>
					<?php endif; ?>
				</div>
				<div class="amk-co__sumbody">
					<?php if ( $amk_billing && AMK_Subscriptions::product_grants_access( (int) AMK_Checkout::sub_item()['product_id'] ) ) : ?>
						<ul class="amk-co__benefits">
							<?php foreach ( array_slice( AMK_Account::benefits(), 0, 3 ) as $amk_b ) : ?>
								<li><?php echo AMK_Icons::get( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php echo esc_html( $amk_b ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( wc_coupons_enabled() ) : ?>
						<div class="amk-co__coupon" data-amk-coupon>
							<label class="amk-sr" for="amk_coupon_code"><?php esc_html_e( 'Discount code', 'amk-platform' ); ?></label>
							<input type="text" id="amk_coupon_code" class="input-text" autocomplete="off" placeholder="<?php esc_attr_e( 'Discount code', 'amk-platform' ); ?>">
							<button type="button" class="amk-co__apply" data-amk-coupon-apply><?php esc_html_e( 'Apply', 'amk-platform' ); ?></button>
							<p class="amk-co__couponmsg" role="status" aria-live="polite" data-amk-coupon-msg></p>
						</div>
					<?php endif; ?>
					<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>
					<div id="order_review" class="woocommerce-checkout-review-order">
						<?php woocommerce_order_review(); ?>
					</div>
					<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>
				</div>
			</div>
		</details>

		<div class="amk-co__main">
			<?php if ( $checkout->get_checkout_fields() ) : ?>
				<section class="amk-co__step" id="customer_details" aria-labelledby="amk-co-step1">
					<div class="amk-co__stephead">
						<span class="amk-co__num" aria-hidden="true">1</span>
						<h2 id="amk-co-step1"><?php esc_html_e( 'Your details', 'amk-platform' ); ?></h2>
						<?php if ( ! is_user_logged_in() ) : ?>
							<a class="amk-co__login" href="<?php echo esc_url( $amk_login ); ?>"><?php esc_html_e( 'Have an account? Log in', 'amk-platform' ); ?></a>
						<?php endif; ?>
					</div>
					<?php do_action( 'woocommerce_checkout_billing' ); ?>
					<?php do_action( 'woocommerce_checkout_shipping' ); ?>
				</section>
			<?php endif; ?>

			<section class="amk-co__step amk-co__step--pay" aria-labelledby="amk-co-step2">
				<div class="amk-co__stephead">
					<span class="amk-co__num" aria-hidden="true">2</span>
					<h2 id="amk-co-step2"><?php esc_html_e( 'Payment', 'amk-platform' ); ?></h2>
				</div>
				<div class="amk-co__express" data-amk-express>
					<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>
				</div>
				<p class="amk-co__or" data-amk-express-or hidden><span><?php esc_html_e( 'or pay with', 'amk-platform' ); ?></span></p>
				<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>
				<?php woocommerce_checkout_payment(); ?>
				<p class="amk-co__safe"><?php esc_html_e( 'Payments are processed securely by Stripe and PayPal. We never see your card details.', 'amk-platform' ); ?></p>
			</section>
		</div>
	</form>
	<?php do_action( 'woocommerce_after_checkout_form', $checkout ); ?>
</div>
