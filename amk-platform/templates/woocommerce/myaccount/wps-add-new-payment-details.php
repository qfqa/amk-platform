<?php
/**
 * AMK "Change payment card" page (replaces WP Swings' myaccount/wps-add-new-payment-details.php).
 * The form keeps WP Swings' names (#order_review, payment_method, _wps_sfw_nonce,
 * wps_change_change_payment, #place_order), so WP Swings and Stripe still handle it.
 *
 * @package AMK_Platform
 *
 * @var WC_Order $wps_subscription
 */

defined( 'ABSPATH' ) || exit;

$amk_sub      = $wps_subscription;
$amk_uid      = (int) $amk_sub->get_meta( 'wps_customer_id' );
$amk_acc      = AMK_Subscriptions::account( $amk_uid ? $amk_uid : get_current_user_id() );
$amk_next     = (int) $amk_sub->get_meta( 'wps_next_payment_date' );
$amk_amount   = (float) $amk_sub->get_meta( 'wps_recurring_total' );
$amk_amount   = $amk_amount > 0 ? $amk_amount : (float) $amk_sub->get_total();
$amk_button   = __( 'Save new card', 'amk-platform' );
$amk_gateways = WC()->payment_gateways->get_available_payment_gateways();
$amk_listed   = array();
foreach ( $amk_gateways as $amk_key => $amk_gw ) {
	// WP Swings' own filter: only gateways that can save a card for later payments.
	if ( in_array( $amk_key, (array) apply_filters( 'wps_sfw_supported_add_payment_gateway', array( 'stripe', 'stripe_sepa', 'stripe_sepa_debit' ), $amk_key ), true ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Swings' hook.
		$amk_listed[ $amk_key ] = $amk_gw;
	}
}
$amk_item = current( $amk_sub->get_items() );
?>
<div class="amk amk-co amk-co--change" data-amk-change-card>
	<div class="amk-co__bar">
		<h1 class="amk-co__h1"><?php esc_html_e( 'Change your payment card', 'amk-platform' ); ?></h1>
		<a class="amk-co__login" href="<?php echo esc_url( AMK_Account::url( 'membership' ) ); ?>"><?php esc_html_e( '← Back to Membership', 'amk-platform' ); ?></a>
	</div>
	<div class="woocommerce-notices-wrapper">
		<?php
		foreach ( AMK_Checkout::$change_card_notices as $amk_type => $amk_list ) {
			foreach ( (array) $amk_list as $amk_n ) {
				wc_print_notice( isset( $amk_n['notice'] ) ? $amk_n['notice'] : '', $amk_type, isset( $amk_n['data'] ) ? $amk_n['data'] : array() );
			}
		}
		?>
	</div>
	<form id="order_review" method="post" class="wps_add_pay_form amk-co__grid">
		<div class="amk-co__sum">
			<div class="amk-co__sumcard">
				<div class="amk-co__sumhead">
					<span><?php esc_html_e( 'Your membership', 'amk-platform' ); ?></span>
					<strong><?php echo esc_html( $amk_item ? $amk_item->get_name() : $amk_acc['plan'] ); ?></strong>
					<span><?php esc_html_e( 'Billed monthly · cancel any time', 'amk-platform' ); ?></span>
				</div>
				<div class="amk-co__sumbody">
					<table class="shop_table amk-co__table">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'Price', 'amk-platform' ); ?></th>
								<td><?php echo wp_kses_post( wc_price( $amk_amount, array( 'currency' => $amk_sub->get_currency() ) ) ); ?></td>
							</tr>
							<?php if ( $amk_next ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Next payment', 'amk-platform' ); ?></th>
									<td><?php echo esc_html( wp_date( get_option( 'date_format' ), $amk_next ) ); ?></td>
								</tr>
							<?php endif; ?>
							<?php if ( $amk_acc['method'] ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Card now', 'amk-platform' ); ?></th>
									<td data-amk-card-now><?php echo esc_html( $amk_acc['method'] ); ?></td>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>

		<div class="amk-co__main">
			<section class="amk-co__step amk-co__step--pay" aria-labelledby="amk-co-new-card">
				<div class="amk-co__stephead">
					<h2 id="amk-co-new-card"><?php esc_html_e( 'New card', 'amk-platform' ); ?></h2>
				</div>
				<p class="amk-co__note">
					<?php
					if ( $amk_next ) {
						/* translators: %s: date of the next payment. */
						echo esc_html( sprintf( __( 'Nothing is charged today. Your next payment on %s uses the new card.', 'amk-platform' ), wp_date( get_option( 'date_format' ), $amk_next ) ) );
					} else {
						esc_html_e( 'Nothing is charged today. Your next payment uses the new card.', 'amk-platform' );
					}
					?>
				</p>
				<div id="payment">
					<?php if ( $amk_listed ) : ?>
						<ul class="payment_methods methods wps_payment_method">
							<?php
							current( $amk_listed )->set_current();
							foreach ( $amk_listed as $amk_gw ) :
								?>
								<li class="wc_payment_method payment_method_<?php echo esc_attr( $amk_gw->id ); ?>">
									<input id="payment_method_<?php echo esc_attr( $amk_gw->id ); ?>" type="radio" class="input-radio" name="payment_method" value="<?php echo esc_attr( $amk_gw->id ); ?>" <?php checked( $amk_gw->chosen, true ); ?> data-order_button_text="<?php echo esc_attr( $amk_button ); ?>"/>
									<label for="payment_method_<?php echo esc_attr( $amk_gw->id ); ?>"><?php echo esc_html( $amk_gw->get_title() ); ?><?php echo wp_kses_post( $amk_gw->get_icon() ); ?></label>
									<?php if ( $amk_gw->has_fields() || $amk_gw->get_description() ) : ?>
										<div class="payment_box payment_method_<?php echo esc_attr( $amk_gw->id ); ?>" style="display:none;">
											<?php $amk_gw->payment_fields(); ?>
										</div>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
						<div class="form-row place-order wps_sfw_from_row">
							<?php wp_nonce_field( 'wps_sfw__change_payment_method', '_wps_sfw_nonce', true, true ); ?>
							<button type="submit" class="button alt" id="place_order" value="<?php echo esc_attr( $amk_button ); ?>"><?php echo esc_html( $amk_button ); ?></button>
							<input type="hidden" name="wps_change_change_payment" value="<?php echo esc_attr( $amk_sub->get_id() ); ?>" />
						</div>
					<?php else : ?>
						<p class="amk-co__nopay" data-amk-no-card-gateway>
							<?php
							printf(
								/* translators: %s: contact page link. */
								wp_kses_post( __( 'Changing your card online is not available yet – please <a href="%s">contact us</a>.', 'amk-platform' ) ),
								esc_url( amk_page_url( 'contact' ) )
							);
							?>
						</p>
					<?php endif; ?>
				</div>
				<p class="amk-co__safe"><?php esc_html_e( 'Payments are processed securely by Stripe. We never see your card details.', 'amk-platform' ); ?></p>
			</section>
		</div>
	</form>
</div>
