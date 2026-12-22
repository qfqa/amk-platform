<?php
/**
 * AMK order summary lines (replaces woocommerce/checkout/review-order.php, based on WooCommerce 5.2.0).
 * Refreshed by WooCommerce after every change; the root keeps the class WooCommerce replaces.
 * A membership shows "Today", "Then every month" and "Next payment" instead of WP Swings' renewal table.
 *
 * @package AMK_Platform
 * @version 5.2.0
 */

defined( 'ABSPATH' ) || exit;

$amk_billing = AMK_Checkout::billing();
$amk_total   = AMK_Checkout::total_text();
?>
<table class="shop_table woocommerce-checkout-review-order-table amk-co__table" data-amk-total="<?php echo esc_attr( $amk_total ); ?>">
	<caption class="amk-sr"><?php esc_html_e( 'Your order', 'amk-platform' ); ?></caption>
	<tbody>
		<?php
		do_action( 'woocommerce_review_order_before_cart_contents' );

		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
			$visible  = apply_filters( 'woocommerce_checkout_cart_item_visible', true, $cart_item, $cart_item_key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment

			if ( $_product instanceof WC_Product && $_product->exists() && $cart_item['quantity'] > 0 && $visible ) {
				$amk_qty = (int) $cart_item['quantity'] > 1 ? ' × ' . (int) $cart_item['quantity'] : '';
				?>
				<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item', $cart_item, $cart_item_key ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>">
					<th scope="row" class="product-name"><?php echo wp_kses_post( apply_filters( 'woocommerce_cart_item_name', $_product->get_name(), $cart_item, $cart_item_key ) . $amk_qty ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?></th>
					<td class="product-total"><?php echo wp_kses_post( WC()->cart->get_product_subtotal( $_product, $cart_item['quantity'] ) ); ?></td>
				</tr>
				<?php
			}
		}

		do_action( 'woocommerce_review_order_after_cart_contents' );
		?>
		<?php foreach ( WC()->cart->get_coupons() as $code => $coupon ) : ?>
			<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
				<th scope="row"><?php wc_cart_totals_coupon_label( $coupon ); ?></th>
				<td><?php wc_cart_totals_coupon_html( $coupon ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php foreach ( WC()->cart->get_fees() as $fee ) : ?>
			<tr class="fee">
				<th scope="row"><?php echo esc_html( $fee->name ); ?></th>
				<td><?php wc_cart_totals_fee_html( $fee ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( wc_tax_enabled() && ! WC()->cart->display_prices_including_tax() ) : ?>
			<tr class="tax-total">
				<th scope="row"><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></th>
				<td><?php wc_cart_totals_taxes_total_html(); ?></td>
			</tr>
		<?php endif; ?>

		<?php if ( $amk_billing ) : ?>
			<tr class="amk-co__line amk-co__line--first" data-amk-line="today">
				<th scope="row"><?php esc_html_e( 'Today', 'amk-platform' ); ?></th>
				<td><?php echo esc_html( $amk_total ); ?></td>
			</tr>
			<tr class="amk-co__line" data-amk-line="every">
				<th scope="row"><?php echo esc_html( $amk_billing['every'] ); ?></th>
				<td><?php echo wp_kses_post( $amk_billing['amount_html'] ); ?></td>
			</tr>
			<tr class="amk-co__line" data-amk-line="next">
				<th scope="row"><?php esc_html_e( 'Next payment', 'amk-platform' ); ?></th>
				<td><?php echo esc_html( wp_date( 'j F Y', $amk_billing['next'] ) ); ?></td>
			</tr>
		<?php endif; ?>

		<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>

		<tr class="order-total">
			<th scope="row"><?php esc_html_e( 'Total today', 'amk-platform' ); ?></th>
			<td><?php wc_cart_totals_order_total_html(); ?></td>
		</tr>

		<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>
	</tbody>
</table>
