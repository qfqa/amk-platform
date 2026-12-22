<?php
/**
 * AMK checkout step 1 (replaces woocommerce/checkout/form-billing.php, based on WooCommerce 3.6.0).
 * Email, first and last name (plus country and postcode only when a paid basket needs them),
 * and the account fields for a buyer who is not logged in.
 *
 * @package AMK_Platform
 * @version 3.6.0
 *
 * @var WC_Checkout $checkout
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="woocommerce-billing-fields">
	<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

	<div class="woocommerce-billing-fields__field-wrapper amk-co__fields">
		<?php
		$fields = $checkout->get_checkout_fields( 'billing' );

		foreach ( $fields as $key => $field ) {
			woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
		}
		?>
	</div>

	<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>
</div>

<?php if ( ! is_user_logged_in() && $checkout->is_registration_enabled() ) : ?>
	<div class="woocommerce-account-fields amk-co__account">
		<?php if ( ! $checkout->is_registration_required() ) : ?>

			<p class="form-row form-row-wide create-account">
				<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
					<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" id="createaccount" <?php checked( ( true === $checkout->get_value( 'createaccount' ) || ( true === apply_filters( 'woocommerce_create_account_default_checked', false ) ) ), true ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?> type="checkbox" name="createaccount" value="1" /> <span><?php esc_html_e( 'Create an account so I can download my files again and see my receipts', 'amk-platform' ); ?></span>
				</label>
			</p>

		<?php else : ?>

			<p class="amk-co__note"><?php esc_html_e( 'We create your account as you pay, so you can log in to your dashboard straight away.', 'amk-platform' ); ?></p>

		<?php endif; ?>

		<?php do_action( 'woocommerce_before_checkout_registration_form', $checkout ); ?>

		<?php if ( $checkout->get_checkout_fields( 'account' ) ) : ?>

			<div class="create-account">
				<?php foreach ( $checkout->get_checkout_fields( 'account' ) as $key => $field ) : ?>
					<?php woocommerce_form_field( $key, $field, $checkout->get_value( $key ) ); ?>
				<?php endforeach; ?>
				<div class="clear"></div>
			</div>

		<?php endif; ?>

		<?php do_action( 'woocommerce_after_checkout_registration_form', $checkout ); ?>
	</div>
<?php endif; ?>
