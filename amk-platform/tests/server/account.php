<?php
/**
 * 2.5.0: the student account inside AMK Hub (membership, orders, receipts, resources,
 * account settings), the parent Hub and the checkout text.
 * Loaded by run.php (uses AMK_Test, amk_test_run, amk_test_as, amk_test_dashboard).
 *
 * @package AMK
 */

defined( 'ABSPATH' ) || exit;

// Orders and subscriptions are not posts: delete them even if the run stops part-way.
$ac_orders = array();
$ac_subs   = array();
$ac_files  = array();
register_shutdown_function(
	function () use ( &$ac_orders, &$ac_subs, &$ac_files ) {
		foreach ( array_merge( $ac_orders, $ac_subs ) as $oid ) {
			$o = function_exists( 'wc_get_order' ) ? wc_get_order( $oid ) : null;
			if ( $o ) {
				if ( is_callable( array( $o, 'get_refunds' ) ) ) {
					foreach ( $o->get_refunds() as $rf ) {
						$rf->delete( true );
					}
				}
				$o->delete( true );
			}
		}
		foreach ( $ac_files as $f ) {
			if ( file_exists( $f ) ) {
				unlink( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
	}
);

/* ---------------------------------------------------------------------
 * My account → Hub
 * ------------------------------------------------------------------- */
AMK_Test::section( 'Hub (2.5.0): every My account address goes to the matching Hub section' );
$ac_map = array(
	''                   => 'overview',
	'dashboard'          => 'overview',
	'orders'             => 'orders',
	'downloads'          => 'resources',
	'edit-account'       => 'account',
	'edit-address'       => 'account',
	'payment-methods'    => 'account',
	'wps_subscriptions'  => 'membership',
	'show-subscription'  => 'membership',
	'subscriptions'      => 'membership',
	'view-subscription'  => 'membership',
);
foreach ( $ac_map as $ep => $view ) {
	$to   = AMK_Account::map_endpoint( $ep, '12' );
	$want = AMK_Account::url( $view );
	AMK_Test::ok( 0 === strpos( $to, $want ), '/my-account/' . ( $ep ? $ep . '/' : '' ) . ' → Hub "' . $view . '"' );
}
AMK_Test::ok( false !== strpos( AMK_Account::map_endpoint( 'view-order', '345' ), 'order=345' ) && false !== strpos( AMK_Account::map_endpoint( 'view-order', '345' ), 'view=orders' ), '/my-account/view-order/345/ → Hub "Orders & receipts" showing order 345' );
foreach ( array( 'lost-password', 'customer-logout', 'add-payment-method', 'delete-payment-method', 'set-default-payment-method', 'wps-add-payment-method' ) as $ep ) {
	AMK_Test::eq( AMK_Account::map_endpoint( $ep ), '', 'WooCommerce page kept underneath (for gateways and emails): ' . $ep );
}

if ( ! class_exists( 'WooCommerce' ) ) {
	echo "  (rest skipped: WooCommerce is not active)\n";
	return;
}

/* ---------------------------------------------------------------------
 * Membership through the WP Swings driver
 * ------------------------------------------------------------------- */
$ac_mp = AMK_Subscriptions::membership_product_id();
$ac_sub = function ( $uid, $status, $next_in_days = 20 ) use ( $ac_mp, &$ac_subs ) {
	$s = new WPS_Subscription();
	$s->set_customer_id( $uid );
	$s->set_currency( 'GBP' );
	$s->save();
	$sid = $s->get_id();
	foreach ( array(
		'wps_customer_id'               => $uid,
		'product_id'                    => $ac_mp,
		'product_name'                  => 'AMK Student Membership',
		'wps_subscription_status'       => $status,
		'wps_recurring_total'           => '49',
		'wps_sfw_subscription_number'   => 1,
		'wps_sfw_subscription_interval' => 'month',
		'wps_schedule_start'            => time() - 10 * DAY_IN_SECONDS,
		'wps_next_payment_date'         => time() + $next_in_days * DAY_IN_SECONDS,
	) as $k => $v ) {
		wps_sfw_update_meta_data( $sid, $k, $v );
	}
	$ac_subs[] = $sid;
	return $sid;
};
$ac_order = function ( $uid, $product_id, $status = 'completed' ) use ( &$ac_orders ) {
	$o = wc_create_order( array( 'customer_id' => $uid ) );
	$o->add_product( wc_get_product( $product_id ), 1 );
	$o->set_billing_email( get_userdata( $uid )->user_email );
	$o->set_billing_first_name( 'Test' );
	$o->set_payment_method_title( 'Card' );
	$o->calculate_totals();
	$o->save();
	$o->update_status( $status );
	$ac_orders[] = $o->get_id();
	return wc_get_order( $o->get_id() );
};

AMK_Test::section( 'Hub (2.5.0): membership — join, change card, cancel, access to the end date, expire' );
if ( class_exists( 'WPS_Subscription' ) && $ac_mp ) {
	$ac_drv = AMK_Subscriptions::driver();
	AMK_Subscriptions::set_driver( new AMK_Driver_WPS() );
	$ac_m = AMK_Test::user( 'amk_free', array( 'first_name' => 'Mia', 'last_name' => 'Member' ) );
	AMK_Test::eq( AMK_Subscriptions::account( $ac_m )['state'], 'none', 'Free account: no membership' );
	amk_test_as( $ac_m );
	$ac_html = AMK_Account::section( 'membership', $ac_m );
	AMK_Test::ok( false !== strpos( $ac_html, 'data-amk-join' ), 'Free account: the "Become a member" card with a Join button' );

	$ac_s = $ac_sub( $ac_m, 'active' );
	$ac_t = new WC_Payment_Token_CC();
	$ac_t->set_token( 'pm_amk_test_' . wp_generate_password( 8, false ) );
	$ac_t->set_gateway_id( 'amk_unit_test' ); // Not "stripe": WooCommerce Stripe deletes stripe tokens it cannot check with Stripe.
	$ac_t->set_card_type( 'visa' );
	$ac_t->set_last4( '4242' );
	$ac_t->set_expiry_month( '12' );
	$ac_t->set_expiry_year( (string) ( (int) gmdate( 'Y' ) + 2 ) );
	$ac_t->set_user_id( $ac_m );
	$ac_t->save();
	$ac_so = wc_get_order( $ac_s );
	$ac_so->add_payment_token( $ac_t );
$ac_so->save();
	AMK_Access::sync_user( $ac_m );
	$ac_a = AMK_Subscriptions::account( $ac_m );
	AMK_Test::ok( 'active' === $ac_a['state'] && in_array( 'amk_student', get_userdata( $ac_m )->roles, true ), 'Paid membership: Hub state "active" and the student role' );
	AMK_Test::ok( '4242' === $ac_a['last4'] && $ac_a['next'] > time() && $ac_a['since'] > 0 && 49.0 === (float) $ac_a['price'], 'Membership facts: card last 4 digits, next payment, member since, price' );
	$ac_html = AMK_Account::section( 'membership', $ac_m );
	AMK_Test::ok( false !== strpos( $ac_html, 'data-amk-change-method' ) && false !== strpos( $ac_a['change_url'], 'wps_add_payment_method=' . $ac_s ) && false !== strpos( $ac_html, 'data-amk-cancel-open' ), '"Change payment method" uses WP Swings\' own page; "Cancel membership" is offered' );

	// Cancel needs the confirm tick.
	AMK_Test::ok( false === AMK_Account::do_cancel( $ac_m, array() )['ok'] && 'active' === AMK_Subscriptions::account( $ac_m )['state'], 'Cancel without the confirm tick: nothing changes' );
	$ac_r = AMK_Account::do_cancel( $ac_m, array( 'confirm' => '1' ) );
	$ac_a = AMK_Subscriptions::account( $ac_m );
	AMK_Test::ok( $ac_r['ok'] && 'cancelled' === wps_sfw_get_meta_data( $ac_s, 'wps_subscription_status', true ), 'Cancel: the subscription is really cancelled in WP Swings' );
	AMK_Test::ok( 'ending' === $ac_a['state'] && abs( $ac_a['paid_until'] - (int) wps_sfw_get_meta_data( $ac_s, 'wps_next_payment_date', true ) ) < 5, 'Cancelled: access until the end of the paid period (the next payment date)' );
	AMK_Access::sync_user( $ac_m );
	AMK_Test::ok( in_array( 'amk_student', get_userdata( $ac_m )->roles, true ) && AMK_Access::subscription_grants( $ac_m ), '… and the student keeps the student role and course access until then' );
	AMK_Test::ok( (bool) wp_next_scheduled( 'amk_paid_until_check', array( (int) $ac_m ) ), '… a check is scheduled for the end date' );
	AMK_Test::ok( false !== strpos( AMK_Account::section( 'membership', $ac_m ), 'data-amk-membership' ) && false === strpos( AMK_Account::section( 'membership', $ac_m ), 'data-amk-cancel-open' ), 'Cancelled: no second Cancel button' );

	// Rejoin before the end date.
	$ac_r = AMK_Account::do_reactivate( $ac_m, array() );
	AMK_Test::ok( $ac_r['ok'] && 'active' === AMK_Subscriptions::account( $ac_m )['state'] && ! AMK_Subscriptions::paid_until( $ac_m ) && ! wp_next_scheduled( 'amk_paid_until_check', array( (int) $ac_m ) ), 'Rejoin before the end date: active again, nothing scheduled' );

	// Cancel again and let the paid period end.
	AMK_Account::do_cancel( $ac_m, array( 'confirm' => '1' ) );
	update_user_meta( $ac_m, 'amk_paid_until', time() - 60 );
	do_action( 'amk_paid_until_check', $ac_m );
	clean_user_cache( $ac_m );
	$ac_a = AMK_Subscriptions::account( $ac_m );
	AMK_Test::ok( 'ended' === $ac_a['state'] && ! in_array( 'amk_student', get_userdata( $ac_m )->roles, true ) && in_array( 'amk_free', get_userdata( $ac_m )->roles, true ), 'End date passed: the account becomes a free account (state "ended")' );
	AMK_Test::ok( false !== strpos( AMK_Account::section( 'membership', $ac_m ), 'data-amk-join' ), 'Ended: Rejoin / Become a member is offered' );
	wp_clear_scheduled_hook( 'amk_paid_until_check', array( (int) $ac_m ) );

	// A full refund of the membership order ends access at once.
	AMK_Test::section( 'Hub (2.5.0): membership refund and failed renewal' );
	$ac_rf  = AMK_Test::user( 'amk_free', array( 'first_name' => 'Rae' ) );
	$ac_rfs = $ac_sub( $ac_rf, 'active' );
	$ac_rfo = $ac_order( $ac_rf, $ac_mp );
	AMK_Access::sync_user( $ac_rf );
	AMK_Account::do_cancel( $ac_rf, array( 'confirm' => '1' ) );
	AMK_Test::ok( AMK_Subscriptions::paid_until( $ac_rf ) > time() && in_array( 'amk_student', get_userdata( $ac_rf )->roles, true ), 'Before the refund: cancelled, access until the end date' );
	wc_create_refund(
		array(
			'order_id'       => $ac_rfo->get_id(),
			'amount'         => $ac_rfo->get_total(),
			'reason'         => 'AMK test',
			'refund_payment' => false,
		)
	);
	clean_user_cache( $ac_rf );
	AMK_Test::ok( ! AMK_Subscriptions::paid_until( $ac_rf ) && ! in_array( 'amk_student', get_userdata( $ac_rf )->roles, true ), 'Full refund of the membership order: access removed at once' );
	wp_clear_scheduled_hook( 'amk_paid_until_check', array( (int) $ac_rf ) );

	// Failed renewal: banner and Pay now.
	$ac_fl  = AMK_Test::user( 'amk_free', array( 'first_name' => 'Fin' ) );
	$ac_fls = $ac_sub( $ac_fl, 'on-hold' );
	$ac_flo = $ac_order( $ac_fl, $ac_mp, 'failed' );
	$ac_flo->update_meta_data( 'wps_sfw_renewal_order', 'yes' );
	$ac_flo->update_meta_data( 'wps_sfw_subscription', $ac_fls );
	$ac_flo->save();
	wps_sfw_update_meta_data( $ac_fls, 'wps_wsp_last_renewal_order_id', $ac_flo->get_id() );
	$ac_a = AMK_Subscriptions::account( $ac_fl );
	AMK_Test::ok( 'failed' === $ac_a['state'] && false !== strpos( $ac_a['pay_url'], 'order-pay/' . $ac_flo->get_id() ), 'Failed renewal: Hub state "failed" with the renewal order\'s pay link' );
	$ac_ban = AMK_Account::top_notices( $ac_fl, 'overview' );
	AMK_Test::ok( false !== strpos( $ac_ban, 'data-amk-failed-banner' ) && false !== strpos( $ac_ban, esc_url( $ac_a['pay_url'] ) ) && false !== strpos( $ac_ban, 'Pay now' ), 'Failed renewal: banner with "Pay now" on every Hub section' );
	AMK_Test::ok( false === strpos( AMK_Account::top_notices( $ac_m, 'overview' ), 'data-amk-failed-banner' ), 'No banner for someone whose payments are fine' );

	AMK_Subscriptions::set_driver( $ac_drv );
} else {
	echo "  (skipped: WP Swings Subscriptions is not active)\n";
}

/* ---------------------------------------------------------------------
 * Orders, receipts and downloads: one customer never sees another's
 * ------------------------------------------------------------------- */
AMK_Test::section( 'Hub (2.5.0): orders, receipts and downloads stay private' );
$ac_dir = wp_upload_dir()['basedir'] . '/woocommerce_uploads';
wp_mkdir_p( $ac_dir );
$ac_pdf = $ac_dir . '/amk-acc-test-' . wp_generate_password( 6, false, false ) . '.pdf';
file_put_contents( $ac_pdf, "%PDF-1.4\n% AMK account test\n%%EOF\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$ac_files[] = $ac_pdf;
$ac_p = new WC_Product_Simple();
$ac_p->set_name( 'AMK account test pack' );
$ac_p->set_regular_price( '12' );
$ac_p->set_virtual( true );
$ac_p->set_downloadable( true );
$ac_dl = new WC_Product_Download();
$ac_dl->set_name( 'Test pack PDF' );
$ac_dl->set_file( wp_upload_dir()['baseurl'] . '/woocommerce_uploads/' . basename( $ac_pdf ) );
$ac_p->set_downloads( array( $ac_dl ) );
$ac_p->set_download_limit( 5 );
$ac_p->set_download_expiry( 30 );
$ac_p->set_status( 'publish' );
$ac_pid          = $ac_p->save();
AMK_Test::$posts[] = $ac_pid;

$ac_a1 = AMK_Test::user( 'amk_free', array( 'first_name' => 'Ana' ) );
$ac_b1 = AMK_Test::user( 'amk_free', array( 'first_name' => 'Ben' ) );
$ac_o1 = $ac_order( $ac_a1, $ac_pid );
$ac_d1 = AMK_Account::downloads( $ac_a1 );
AMK_Test::ok( 1 === count( $ac_d1 ) && $ac_pid === $ac_d1[0]['product_id'] && 5 === $ac_d1[0]['remaining'] && $ac_d1[0]['expires'] > time() + 29 * DAY_IN_SECONDS && false !== strpos( $ac_d1[0]['url'], 'download_file=' . $ac_pid ), 'Bought resource: in My resources with 5 downloads left, expiry date and WooCommerce\'s secure link' );
AMK_Test::eq( AMK_Account::downloads( $ac_b1 ), array(), 'Another customer has no downloads from that order' );
amk_test_as( $ac_a1 );
AMK_Test::ok( false !== strpos( AMK_Account::section( 'orders', $ac_a1 ), 'data-amk-order="' . $ac_o1->get_id() . '"' ), 'Orders & receipts: the customer\'s order is listed' );
amk_test_as( $ac_b1 );
AMK_Test::ok( false === strpos( AMK_Account::section( 'orders', $ac_b1 ), 'data-amk-order="' . $ac_o1->get_id() . '"' ), 'Another customer\'s list does not show it' );
$_GET['order'] = $ac_o1->get_id();
$ac_h          = AMK_Account::section( 'orders', $ac_b1 );
AMK_Test::ok( false !== strpos( $ac_h, 'data-amk-order-missing' ) && false === strpos( $ac_h, 'Test pack PDF' ), 'Opening someone else\'s order by number: "Order not found", nothing shown' );
amk_test_as( $ac_a1 );
$ac_h = AMK_Account::section( 'orders', $ac_a1 );
AMK_Test::ok( false !== strpos( $ac_h, 'data-amk-order-detail="' . $ac_o1->get_id() . '"' ) && false !== strpos( $ac_h, 'data-amk-receipt' ) && false !== strpos( $ac_h, 'Test pack PDF' ), 'Own order: detail with its download and a receipt button' );
unset( $_GET['order'] );
AMK_Test::ok( false !== strpos( AMK_Account::view_order_url( 'x', $ac_o1 ), 'order=' . $ac_o1->get_id() ), 'WooCommerce\'s "view order" links (emails) open the order in the Hub' );

// Receipt: owner + nonce only.
$ac_receipt = function ( $uid, $order_id, $nonce ) {
	amk_test_as( $uid );
	$_GET = array(
		'amk_receipt' => $order_id,
		'_wpnonce'    => $nonce,
	);
	$r    = amk_test_run( array( 'AMK_Account', 'maybe_receipt' ) );
	$_GET = array();
	return $r;
};
amk_test_as( $ac_b1 );
AMK_Test::ok( 0 === strpos( $ac_receipt( $ac_b1, $ac_o1->get_id(), wp_create_nonce( 'amk_receipt_' . $ac_o1->get_id() ) ), 'die:' ), 'Receipt of someone else\'s order (even with a valid link of your own): refused' );
AMK_Test::ok( 0 === strpos( $ac_receipt( $ac_a1, $ac_o1->get_id(), 'bad' ), 'die:' ), 'Receipt with a broken link: refused' );
AMK_Test::ok( 0 === strpos( $ac_receipt( 0, $ac_o1->get_id(), 'x' ), 'redirect:' ), 'Receipt when logged out: sent to log in' );
$ac_rh = AMK_Account::receipt_html( $ac_o1 );
AMK_Test::ok( false !== strpos( $ac_rh, $ac_o1->get_order_number() ) && false !== strpos( $ac_rh, '12.00' ) && false !== strpos( $ac_rh, 'AMK account test pack' ) && false !== stripos( $ac_rh, 'window.print' ), 'Receipt page: order number, item, amount and a Print / save as PDF button' );

// Refund removes the download.
wc_create_refund(
	array(
		'order_id'       => $ac_o1->get_id(),
		'amount'         => $ac_o1->get_total(),
		'reason'         => 'AMK test',
		'refund_payment' => false,
	)
);
AMK_Test::ok( 'refunded' === wc_get_order( $ac_o1->get_id() )->get_status() && array() === AMK_Account::downloads( $ac_a1 ), 'Refund (as Studio does it): the file leaves My resources' );

/* ---------------------------------------------------------------------
 * Account settings
 * ------------------------------------------------------------------- */
AMK_Test::section( 'Hub (2.5.0): account settings' );
$ac_u    = AMK_Test::user( 'amk_free', array( 'first_name' => 'Old', 'last_name' => 'Name', 'user_pass' => 'Start-pass-123' ) );
$ac_mail = get_userdata( $ac_u )->user_email;
amk_test_as( $ac_u );
$ac_r = AMK_Account::do_profile( $ac_u, array( 'first_name' => '', 'last_name' => 'X', 'email' => 'not-an-email', 'country' => 'ZZ', 'postcode' => '' ) );
AMK_Test::ok( ! $ac_r['ok'] && isset( $ac_r['fields']['first_name'], $ac_r['fields']['email'], $ac_r['fields']['country'] ), 'Details: empty name, broken email and an unknown country are refused field by field' );
$ac_r = AMK_Account::do_profile( $ac_u, array( 'first_name' => 'Nia', 'last_name' => 'New', 'email' => $ac_mail, 'country' => 'GB', 'postcode' => 'sw1a 1aa' ) );
AMK_Test::ok( $ac_r['ok'] && 'Nia New' === get_userdata( $ac_u )->display_name && 'GB' === get_user_meta( $ac_u, 'billing_country', true ) && 'SW1A 1AA' === get_user_meta( $ac_u, 'billing_postcode', true ), 'Details saved: name, country and a tidied postcode' );
$ac_r = AMK_Account::do_profile( $ac_u, array( 'first_name' => 'Nia', 'last_name' => 'New', 'email' => get_userdata( $ac_b1 )->user_email, 'country' => 'GB', 'postcode' => '' ) );
AMK_Test::ok( ! $ac_r['ok'] && isset( $ac_r['fields']['email'] ), 'Email of another account: refused' );
$ac_new          = 'nia.new+' . wp_generate_password( 5, false, false ) . '@example.test';
AMK_Test::$mail  = array();
$ac_r            = AMK_Account::do_profile( $ac_u, array( 'first_name' => 'Nia', 'last_name' => 'New', 'email' => $ac_new, 'country' => 'GB', 'postcode' => '' ) );
$ac_link         = '';
foreach ( AMK_Test::$mail as $m ) {
	if ( preg_match( '/amk_email_confirm=([A-Za-z0-9]+)/', (string) $m['message'], $mm ) ) {
		$ac_link = $mm[1];
	}
}
AMK_Test::ok( $ac_r['ok'] && $ac_mail === get_userdata( $ac_u )->user_email && '' !== $ac_link && amk_test_mail_to( $ac_new, '' ), 'Email change: nothing changes yet; a confirmation link goes to the new address' );
amk_test_as( $ac_b1 );
$_GET = array(
	'amk_email_confirm' => $ac_link,
	'u'                 => $ac_u,
);
amk_test_run( array( 'AMK_Account', 'maybe_confirm_email' ) );
AMK_Test::ok( $ac_mail === get_userdata( $ac_u )->user_email, 'The link opened by another logged-in user changes nothing' );
amk_test_as( $ac_u );
$_GET = array(
	'amk_email_confirm' => 'wrong' . $ac_link,
	'u'                 => $ac_u,
);
amk_test_run( array( 'AMK_Account', 'maybe_confirm_email' ) );
AMK_Test::ok( $ac_mail === get_userdata( $ac_u )->user_email, 'A wrong token changes nothing' );
$_GET = array(
	'amk_email_confirm' => $ac_link,
	'u'                 => $ac_u,
);
amk_test_run( array( 'AMK_Account', 'maybe_confirm_email' ) );
$_GET = array();
clean_user_cache( $ac_u );
AMK_Test::ok( $ac_new === get_userdata( $ac_u )->user_email && ! get_user_meta( $ac_u, 'amk_pending_email', true ), 'Confirmed by the account owner: the email address changes' );

$ac_r = AMK_Account::do_password( $ac_u, array( 'current_password' => 'wrong', 'new_password' => 'New-pass-4567', 'new_password2' => 'New-pass-4567' ) );
AMK_Test::ok( ! $ac_r['ok'] && isset( $ac_r['fields']['current_password'] ), 'Password: a wrong current password is refused' );
$ac_r = AMK_Account::do_password( $ac_u, array( 'current_password' => 'Start-pass-123', 'new_password' => 'New-pass-4567', 'new_password2' => 'Other-pass-4567' ) );
AMK_Test::ok( ! $ac_r['ok'] && isset( $ac_r['fields']['new_password2'] ), 'Password: the two new passwords must match' );
$ac_r = AMK_Account::do_password( $ac_u, array( 'current_password' => 'Start-pass-123', 'new_password' => 'New-pass-4567', 'new_password2' => 'New-pass-4567' ) );
clean_user_cache( $ac_u );
AMK_Test::ok( $ac_r['ok'] && wp_check_password( 'New-pass-4567', get_userdata( $ac_u )->user_pass, $ac_u ), 'Password changed with the right current password' );

AMK_Account::do_emails( $ac_u, array() );
AMK_Test::ok( '1' === get_user_meta( $ac_u, 'amk_no_feedback_email', true ) && '1' === get_user_meta( $ac_u, AMK_Announcements::OPTOUT, true ), 'Email choices: feedback and announcement emails switched off' );
AMK_Account::do_emails( $ac_u, array( 'feedback' => '1', 'announcements' => '1' ) );
AMK_Test::ok( ! get_user_meta( $ac_u, 'amk_no_feedback_email', true ) && ! get_user_meta( $ac_u, AMK_Announcements::OPTOUT, true ), '… and back on' );

AMK_Test::ok( ! AMK_Account::do_delete_request( $ac_u, array() )['ok'], 'Delete request without the confirm tick: refused' );
AMK_Test::$mail = array();
$ac_r = AMK_Account::do_delete_request( $ac_u, array( 'confirm' => '1' ) );
AMK_Test::ok( $ac_r['ok'] && get_user_meta( $ac_u, 'amk_deletion_requested', true ) && get_userdata( $ac_u ) && ! empty( AMK_Test::$mail ), 'Delete request: sent to AMK (Studio → Messages and email); the account is NOT deleted' );
AMK_Test::ok( false !== strpos( AMK_Account::section( 'account', $ac_u ), 'data-amk-deletion-sent' ), 'Account settings then says the request is sent' );

// The form handler: nonce, log in.
$ac_post = function ( $uid, $do, $nonce, $fields = array() ) {
	amk_test_as( $uid );
	$_POST = $_REQUEST = array_merge(
		array(
			'do'         => $do,
			'_amk_nonce' => $nonce,
		),
		$fields
	);
	$r     = amk_test_run( array( 'AMK_Account', 'handle' ) );
	$_POST = $_REQUEST = array();
	return $r;
};
$ac_r = $ac_post( $ac_u, 'profile', 'bad', array( 'first_name' => 'Hacked', 'last_name' => 'Hacked', 'email' => $ac_new ) );
clean_user_cache( $ac_u );
AMK_Test::ok( 0 === strpos( $ac_r, 'redirect:' ) && 'Nia' === get_userdata( $ac_u )->first_name, 'Account form with a wrong nonce: nothing saved' );
amk_test_as( $ac_b1 );
$ac_other = wp_create_nonce( 'amk_account_profile' );
$ac_r     = $ac_post( $ac_u, 'profile', $ac_other, array( 'first_name' => 'Hacked', 'last_name' => 'Hacked', 'email' => $ac_new ) );
clean_user_cache( $ac_u );
AMK_Test::ok( 'Nia' === get_userdata( $ac_u )->first_name, 'Another user\'s nonce does not work' );
AMK_Test::ok( 0 === strpos( $ac_post( 0, 'profile', 'x' ), 'redirect:' ), 'Logged out: sent to log in' );
amk_test_as( $ac_u );
$ac_r = $ac_post( $ac_u, 'profile', wp_create_nonce( 'amk_account_profile' ), array( 'first_name' => 'Nora', 'last_name' => 'New', 'email' => $ac_new, 'country' => 'GB', 'postcode' => '' ) );
clean_user_cache( $ac_u );
AMK_Test::ok( 0 === strpos( $ac_r, 'redirect:' ) && 'Nora' === get_userdata( $ac_u )->first_name, 'Account form with the right nonce: saved' );

/* ---------------------------------------------------------------------
 * Parent Hub
 * ------------------------------------------------------------------- */
AMK_Test::section( 'Parent Hub (2.5.0): linked children only, read-only folder, same numbers as Studio' );
$ph_c = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'PH course' ), array( '_amk_access' => 'free', '_amk_login' => 'none' ) );
$ph_l = array();
foreach ( array( 'a', 'b', 'c' ) as $k ) {
	$ph_l[ $k ] = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'PH ' . $k, 'menu_order' => count( $ph_l ) + 1 ), array( '_amk_course_id' => $ph_c ) );
	update_post_meta( $ph_l[ $k ], '_amk_video_provider', 'drive' );
	update_post_meta( $ph_l[ $k ], '_amk_video', '1AmkPhVideo' . strtoupper( $k ) . '0000000000000000000001' );
	AMK_Watch::set_duration( $ph_l[ $k ], 100, 'manual' );
}
$ph_k1 = AMK_Test::user( 'amk_student', array( 'first_name' => 'Ella', 'display_name' => 'Ella PH' ) );
$ph_k2 = AMK_Test::user( 'amk_student', array( 'first_name' => 'Jack', 'display_name' => 'Jack PH' ) );
$ph_k3 = AMK_Test::user( 'amk_student', array( 'first_name' => 'Zed', 'display_name' => 'Zed Stranger' ) );
$ph_p1 = AMK_Test::user( 'amk_parent', array( 'first_name' => 'Pam' ) );
$ph_p2 = AMK_Test::user( 'amk_parent', array( 'first_name' => 'Pete' ) );
AMK_Access::link_parent( $ph_p1, $ph_k1 );
AMK_Access::link_parent( $ph_p2, $ph_k1 );
AMK_Access::link_parent( $ph_p2, $ph_k2 );

// Ella watches 30 s of lesson a and has lesson b complete.
$ph_t0 = time();
$ph_st = AMK_Watch::start( $ph_k1, $ph_l['a'], $ph_t0 );
AMK_Watch::beat( $ph_k1, $ph_l['a'], array( 'sid' => $ph_st['sid'], 'seq' => 1, 'ranges' => array( array( 0, 30 ) ), 'pos' => 30 ), $ph_t0 + 30 );
AMK_LMS::set_complete( $ph_k1, $ph_l['b'], true );

$_GET = array();
amk_test_as( $ph_p1 );
$ph_h = amk_test_dashboard( array() );
AMK_Test::ok( false !== strpos( $ph_h, 'data-amk-child="' . $ph_k1 . '"' ) && false === strpos( $ph_h, 'data-amk-kid=' ), 'Parent with one child: that child is shown, no child switcher' );
amk_test_as( $ph_p2 );
$ph_h = amk_test_dashboard( array() );
AMK_Test::ok( false !== strpos( $ph_h, 'data-amk-kid="' . $ph_k1 . '"' ) && false !== strpos( $ph_h, 'data-amk-kid="' . $ph_k2 . '"' ), 'Parent with two children: a switcher with both' );
$ph_h = amk_test_dashboard( array( 'child' => $ph_k2, 'view' => 'progress' ) );
AMK_Test::ok( false !== strpos( $ph_h, 'data-amk-child="' . $ph_k2 . '"' ) && false !== strpos( $ph_h, 'Jack' ), 'Switching to the second child shows that child' );
AMK_Test::eq( AMK_Parent_Hub::selected_child( $ph_p2 ), $ph_k2, 'The chosen child is remembered' );

// Blocking.
foreach ( array( 'overview', 'progress', 'folder', 'attendance' ) as $v ) {
	amk_test_as( $ph_p1 );
	$ph_h = amk_test_dashboard( array( 'child' => $ph_k2, 'view' => $v ) );
	AMK_Test::ok( false !== strpos( $ph_h, 'data-amk-blocked' ) && false === strpos( $ph_h, 'Jack PH' ) && false === strpos( $ph_h, 'data-amk-child="' . $ph_k2 . '"' ), 'Parent asks for a child who is not theirs (' . $v . '): blocked, nothing shown' );
}
amk_test_as( $ph_p2 );
$ph_h = amk_test_dashboard( array( 'student' => $ph_k3 ) );
AMK_Test::ok( false !== strpos( $ph_h, 'data-amk-blocked' ) && false === strpos( $ph_h, 'Zed' ), 'Old ?student= address with a stranger: blocked too' );
$ph_blk = false;
$_GET   = array( 'child' => $ph_k3 );
AMK_Test::ok( 0 === AMK_Parent_Hub::selected_child( $ph_p2, $ph_blk ) && true === $ph_blk, 'selected_child() refuses an unlinked id' );
$_GET = array();

// Folder: read only, upload refused on the server.
$ph_fh = AMK_Hub::folder_view( $ph_k1, true );
AMK_Test::ok( false === stripos( $ph_fh, '<form' ) && false === stripos( $ph_fh, 'type="file"' ) && false === stripos( $ph_fh, 'delete' ), 'Child\'s folder for a parent: no upload form, no delete' );
amk_test_as( $ph_p2 );
$_POST = $_REQUEST = array( 'nonce' => wp_create_nonce( 'amk_folder' ), 'student' => $ph_k1 );
$ph_r  = amk_test_run( array( 'AMK_Folders', 'handle_upload' ) );
$_POST = $_REQUEST = array();
AMK_Test::ok( 0 === strpos( $ph_r, 'die:' ) && false !== strpos( $ph_r, 'Parent accounts can view folders but not upload' ), 'Upload as a parent (with a valid nonce): refused on the server' );
AMK_Test::ok( ! has_action( 'wp_ajax_amk_folder_delete' ) && ! has_action( 'admin_post_amk_folder_delete' ), 'There is no front-end delete route for folder files' );

// Numbers: the parent sees what Studio sees.
$ph_s  = AMK_Parent_Hub::stats( $ph_k1 );
$ph_st = AMK_Studio_People::progress_summary( $ph_k1 );
AMK_Test::ok( $ph_s['done'] === $ph_st['done'] && $ph_s['lessons'] === $ph_st['lessons'] && 1 === $ph_s['done'] && 3 === $ph_s['lessons'], 'Lessons completed: "1 of 3", the same as Studio → Students' );
AMK_Test::eq( $ph_s['week'], 30, 'Watched this week: the 30 seconds really watched' );
AMK_Test::ok( 1 === count( $ph_s['courses'] ) && 33 === $ph_s['courses'][0]['percent'] && 30 === (int) $ph_s['courses'][0]['watched'], 'Course bar: 33% · 1 of 3 lessons · 30 s watched' );
amk_test_as( $ph_p2 );
$ph_h = amk_test_dashboard( array( 'child' => $ph_k1, 'view' => 'progress' ) );
AMK_Test::ok( false !== strpos( $ph_h, 'PH a' ) && false !== strpos( $ph_h, 'PH b' ) && false !== strpos( $ph_h, 'PH c' ), 'Progress table lists every lesson of the course' );
AMK_Test::ok( 'estimate' !== AMK_Watch::kind( $ph_l['a'] ) || false !== stripos( $ph_h, 'estimated' ), 'Drive time shown as "estimated" when it is an estimate' );
amk_test_as( $ph_k1 );
$ph_own = AMK_Account::progress_tables( $ph_k1, true );
AMK_Test::ok( false !== strpos( $ph_own, 'PH a' ) && false !== strpos( $ph_own, 'PH b' ), 'Student "My progress": the same table for themselves' );
foreach ( $ph_l as $l ) {
	AMK_Watch::reset( $ph_k1, $l );
}
global $wpdb;
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}amk_watch_day WHERE user_id = %d", $ph_k1 ) ); // phpcs:ignore WordPress.DB

/* ---------------------------------------------------------------------
 * Checkout text
 * ------------------------------------------------------------------- */
AMK_Test::section( 'Checkout (2.5.0): button, renewal lines, terms, payment methods' );
if ( function_exists( 'wc_load_cart' ) ) {
	wc_load_cart();
	WC()->cart->empty_cart();
	if ( $ac_mp ) {
		WC()->cart->add_to_cart( $ac_mp );
		WC()->cart->calculate_totals();
		$ck_b = AMK_Checkout::billing();
		AMK_Test::ok( $ck_b && 'Billed monthly · cancel any time' === $ck_b['billed'] && 'Then every month' === $ck_b['every'] && $ck_b['next'] > time() + 27 * DAY_IN_SECONDS, 'Membership basket: "Billed monthly · cancel any time", "Then every month", next payment in a month' );
		AMK_Test::ok( 0 === strpos( AMK_Checkout::button_text( 'Place order' ), 'Pay £' ) && false !== strpos( AMK_Checkout::button_text( 'Place order' ), 'and join' ), 'Pay button: "Pay £… and join"' );
		AMK_Test::ok( false !== strpos( AMK_Checkout::terms_text( 'x' ), 'renews every month' ) && false !== strpos( AMK_Checkout::terms_text( 'x' ), 'cancel any time' ), 'Terms text explains the monthly renewal' );
		$ck_lines = AMK_Checkout::billing_lines_html( $ck_b, AMK_Checkout::total_text() );
		AMK_Test::ok( false !== strpos( $ck_lines, 'Today' ) && false !== strpos( $ck_lines, 'Then every month' ) && false !== strpos( $ck_lines, 'Next payment' ) && false === stripos( $ck_lines, 'Renewal for' ), 'Summary lines: Today / Then every month / Next payment, no "Renewal for…"' );
	}
	WC()->cart->empty_cart();
	WC()->cart->add_to_cart( $ac_pid );
	WC()->cart->calculate_totals();
	AMK_Test::ok( null === AMK_Checkout::billing() && 'Pay £12.00' === AMK_Checkout::button_text( 'Place order' ) && false === strpos( AMK_Checkout::terms_text( 'x' ), 'renews' ), 'Resource basket: "Pay £12.00", no renewal lines or renewal terms' );
	$ck_f = AMK_Woo::checkout_fields( WC()->checkout()->get_checkout_fields() );
	AMK_Test::ok( isset( $ck_f['billing']['billing_email'], $ck_f['billing']['billing_first_name'], $ck_f['billing']['billing_last_name'] ) && ! isset( $ck_f['billing']['billing_address_1'] ) && ! isset( $ck_f['billing']['billing_city'] ) && ! isset( $ck_f['billing']['billing_phone'] ), 'Virtual basket: email and name only, no address fields' );
	WC()->cart->empty_cart();
}
$ck_gw = array_fill_keys( array( 'stripe', 'stripe_klarna', 'ppcp-gateway', 'wps_paypal', 'cod', 'bacs' ), (object) array() );
$ck_s  = array_keys( AMK_Woo::apply_gateway_rules( $ck_gw, true ) );
$ck_n  = array_keys( AMK_Woo::apply_gateway_rules( $ck_gw, false ) );
AMK_Test::ok( ! in_array( 'stripe_klarna', $ck_s, true ) && in_array( 'stripe_klarna', $ck_n, true ), 'Klarna only for baskets without a membership' );
AMK_Test::ok( in_array( 'stripe', $ck_s, true ) && in_array( 'wps_paypal', $ck_s, true ) && ! in_array( 'cod', $ck_n, true ) && ! in_array( 'bacs', $ck_n, true ), 'Card and PayPal offered; other methods are not' );
AMK_Test::ok( false !== strpos( AMK_Checkout::no_gateways_message(), 'Payments are not available yet' ) && false !== strpos( AMK_Checkout::no_gateways_message(), 'contact us' ), 'No payment method: "Payments are not available yet – please contact us"' );
amk_test_as( $ac_b1 );
AMK_Test::eq( AMK_Checkout::admin_notice(), '', 'The admin notice is not shown to customers' );
AMK_Test::eq( AMK_Checkout::required_notice( '<strong>Billing First name</strong> is a required field.', 'First name', 'billing_first_name' ), 'Please enter your first name.', 'Error text in AMK words: "Please enter your first name."' );
AMK_Test::ok( false !== strpos( AMK_Checkout::locate( '/woo/checkout/form-checkout.php', 'checkout/form-checkout.php' ), 'amk-platform/templates/woocommerce/checkout/form-checkout.php' ) || false !== strpos( AMK_Checkout::locate( '/woo/checkout/form-checkout.php', 'checkout/form-checkout.php' ), '/woocommerce/checkout/form-checkout.php' ), 'The AMK checkout template is used (a theme copy still wins)' );
AMK_Test::eq( AMK_Checkout::locate( '/woo/cart/cart.php', 'cart/cart.php' ), '/woo/cart/cart.php', 'Other WooCommerce templates are left alone' );
amk_test_as( 0 );
