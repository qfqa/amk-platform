<?php
/**
 * AMK thank-you page (replaces woocommerce/checkout/thankyou.php, based on WooCommerce 8.1.0).
 *
 * @package AMK_Platform
 * @version 8.1.0
 *
 * @var WC_Order|false $order
 */

defined( 'ABSPATH' ) || exit;

$amk_uid = get_current_user_id();
// The order details tables are replaced by the summary below.
remove_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', 10 );
?>
<div class="woocommerce-order amk amk-ty" data-amk-thankyou>
	<?php
	if ( $order ) :
		do_action( 'woocommerce_before_thankyou', $order->get_id() );
		$amk_kind  = AMK_Checkout::order_kind( $order );
		$amk_mine  = $amk_uid && (int) $order->get_user_id() === $amk_uid;
		$amk_first = $order->get_billing_first_name();
		?>

		<?php if ( $order->has_status( 'failed' ) ) : ?>
			<section class="amk-ty__card amk-ty__card--fail" data-amk-thankyou-state="failed">
				<span class="amk-ty__icon amk-ty__icon--fail" aria-hidden="true"><?php echo AMK_Icons::get( 'alert', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
				<h1><?php esc_html_e( 'Your payment did not go through', 'amk-platform' ); ?></h1>
				<p><?php esc_html_e( 'Your bank or card provider declined the payment, so nothing was taken. Please try again, or use a different card or PayPal.', 'amk-platform' ); ?></p>
				<div class="amk-ty__actions">
					<a class="amk-btn amk-btn--gold" href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>"><?php esc_html_e( 'Try again', 'amk-platform' ); ?></a>
					<?php if ( $amk_uid ) : ?>
						<a class="amk-btn amk-btn--outline" href="<?php echo esc_url( AMK_Account::url( 'orders' ) ); ?>"><?php esc_html_e( 'My orders', 'amk-platform' ); ?></a>
					<?php endif; ?>
				</div>
			</section>
		<?php else : ?>
			<?php
			$amk_paid = $order->is_paid() || 0.0 === (float) $order->get_total();
			if ( ! $amk_paid ) {
				$amk_lead = __( 'We are waiting for your payment to be confirmed. This usually takes a moment; we email you as soon as it is through.', 'amk-platform' );
			} elseif ( 'membership' === $amk_kind ) {
				$amk_lead = __( 'Your membership is active. Every paid course, your private folder and the live class documents are now unlocked.', 'amk-platform' );
			} elseif ( 'resource' === $amk_kind ) {
				$amk_lead = __( 'Your download is ready. You can download it again any time from My resources.', 'amk-platform' );
			} elseif ( 'masterclass' === $amk_kind ) {
				$amk_lead = __( 'Your place is booked. The joining details are in your confirmation email.', 'amk-platform' );
			} else {
				$amk_lead = __( 'Your order is confirmed.', 'amk-platform' );
			}
			$amk_lesson = $amk_mine && $amk_paid ? AMK_Checkout::first_lesson_url( $amk_uid ) : '';
			?>
			<section class="amk-ty__card" data-amk-thankyou-state="<?php echo esc_attr( $amk_paid ? 'paid' : 'waiting' ); ?>" data-amk-kind="<?php echo esc_attr( $amk_kind ); ?>">
				<span class="amk-ty__icon" aria-hidden="true"><?php echo AMK_Icons::get( 'check', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
				<h1>
					<?php
					/* translators: %s first name */
					echo esc_html( '' !== $amk_first ? sprintf( __( 'Thank you, %s!', 'amk-platform' ), $amk_first ) : __( 'Thank you!', 'amk-platform' ) );
					?>
				</h1>
				<p class="amk-ty__lead"><?php echo esc_html( $amk_lead ); ?></p>
				<?php if ( $order->get_billing_email() ) : ?>
					<p class="amk-ty__mail">
						<?php
						/* translators: %s email address */
						echo esc_html( sprintf( __( 'A receipt is on its way to %s.', 'amk-platform' ), $order->get_billing_email() ) );
						?>
					</p>
				<?php endif; ?>

				<div class="amk-ty__actions">
					<?php if ( $amk_uid ) : ?>
						<a class="amk-btn amk-btn--gold" href="<?php echo esc_url( AMK_Account::url() ); ?>" data-amk-go-dashboard><?php esc_html_e( 'Go to your dashboard', 'amk-platform' ); ?></a>
					<?php else : ?>
						<a class="amk-btn amk-btn--gold" href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( AMK_Account::url() ), amk_page_url( 'login' ) ) ); ?>" data-amk-go-dashboard><?php esc_html_e( 'Log in to your dashboard', 'amk-platform' ); ?></a>
					<?php endif; ?>
					<?php if ( 'resource' === $amk_kind && $amk_mine ) : ?>
						<a class="amk-btn amk-btn--outline" href="<?php echo esc_url( AMK_Account::url( 'resources' ) ); ?>" data-amk-open-resources><?php esc_html_e( 'Open My resources', 'amk-platform' ); ?></a>
					<?php elseif ( $amk_lesson ) : ?>
						<a class="amk-btn amk-btn--outline" href="<?php echo esc_url( $amk_lesson ); ?>" data-amk-first-lesson><?php esc_html_e( 'Start your first lesson', 'amk-platform' ); ?></a>
					<?php endif; ?>
				</div>
			</section>

			<?php $amk_downloads = $amk_paid ? $order->get_downloadable_items() : array(); ?>
			<?php if ( $amk_downloads ) : ?>
				<section class="amk-ty__box" aria-labelledby="amk-ty-dl">
					<h2 id="amk-ty-dl"><?php esc_html_e( 'Your downloads', 'amk-platform' ); ?></h2>
					<ul class="amk-ty__dl">
						<?php foreach ( $amk_downloads as $amk_d ) : ?>
							<li>
								<span><?php echo esc_html( $amk_d['product_name'] . ( $amk_d['download_name'] && $amk_d['download_name'] !== $amk_d['product_name'] ? ' – ' . $amk_d['download_name'] : '' ) ); ?></span>
								<a class="amk-btn amk-btn--navy amk-btn--sm" href="<?php echo esc_url( $amk_d['download_url'] ); ?>" data-amk-download><?php echo AMK_Icons::get( 'download', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><?php esc_html_e( 'Download', 'amk-platform' ); ?></a>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>

			<section class="amk-ty__box" aria-labelledby="amk-ty-order">
				<h2 id="amk-ty-order"><?php esc_html_e( 'Order details', 'amk-platform' ); ?></h2>
				<dl class="amk-ty__facts">
					<div><dt><?php esc_html_e( 'Order number', 'amk-platform' ); ?></dt><dd><?php echo esc_html( $order->get_order_number() ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Date', 'amk-platform' ); ?></dt><dd><?php echo esc_html( wc_format_datetime( $order->get_date_created(), 'j F Y' ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Items', 'amk-platform' ); ?></dt><dd>
						<?php
						$amk_names = array();
						foreach ( $order->get_items() as $amk_item ) {
							$amk_names[] = $amk_item->get_name() . ( $amk_item->get_quantity() > 1 ? ' × ' . $amk_item->get_quantity() : '' );
						}
						echo esc_html( implode( ', ', $amk_names ) );
						?>
					</dd></div>
					<div><dt><?php esc_html_e( 'Total paid', 'amk-platform' ); ?></dt><dd><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></dd></div>
					<?php if ( $order->get_payment_method_title() ) : ?>
						<div><dt><?php esc_html_e( 'Payment method', 'amk-platform' ); ?></dt><dd><?php echo esc_html( $order->get_payment_method_title() ); ?></dd></div>
					<?php endif; ?>
				</dl>
				<?php if ( $amk_mine ) : ?>
					<p class="amk-ty__links"><a href="<?php echo esc_url( AMK_Account::receipt_url( $order->get_id() ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print or save your receipt', 'amk-platform' ); ?></a></p>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<?php do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		<?php do_action( 'woocommerce_thankyou', $order->get_id() ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>

	<?php else : ?>
		<section class="amk-ty__card" data-amk-thankyou-state="none">
			<span class="amk-ty__icon" aria-hidden="true"><?php echo AMK_Icons::get( 'check', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
			<h1><?php esc_html_e( 'Thank you!', 'amk-platform' ); ?></h1>
			<p class="amk-ty__lead"><?php esc_html_e( 'Your order has been received. Your receipt is in your email.', 'amk-platform' ); ?></p>
			<div class="amk-ty__actions"><a class="amk-btn amk-btn--gold" href="<?php echo esc_url( AMK_Account::url() ); ?>"><?php esc_html_e( 'Go to your dashboard', 'amk-platform' ); ?></a></div>
		</section>
	<?php endif; ?>
</div>
