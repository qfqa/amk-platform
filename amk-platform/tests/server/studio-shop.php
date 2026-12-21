<?php
/**
 * AMK Studio phase 4 (2.3.0): Resources, Orders & payments.
 * Loaded by studio.php (uses AMK_Test, amk_st_req and the users made there).
 *
 * @package AMK
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'AMK_Studio_Shop' ) ) {
	echo "  (skipped: WooCommerce is not active)\n";
	return;
}

// Orders and subscriptions are not posts: delete them even if the run stops part-way.
$p4_orders = array();
$p4_subs   = array();
register_shutdown_function(
	function () use ( &$p4_orders, &$p4_subs ) {
		foreach ( $p4_orders as $oid ) {
			$o = wc_get_order( $oid );
			if ( $o ) {
				foreach ( $o->get_refunds() as $rf ) {
					$rf->delete( true );
				}
				$o->delete( true );
			}
		}
		foreach ( $p4_subs as $sid ) {
			$s = wc_get_order( $sid );
			if ( $s ) {
				$s->delete( true );
			}
		}
	}
);

/* ---------------------------------------------------------------------
 * Who may use the shop routes (the matrix in studio.php also covers them).
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.3.0): who may use the Resources and Orders routes' );
$p4_routes = array( '/resources', '/orders', '/subscriptions', '/plans', '/coupons', '/payments' );
foreach ( $p4_routes as $p ) {
	AMK_Test::eq( amk_st_req( 0, 'GET', $p )->get_status(), 401, 'Guest: GET ' . $p . ' answers 401' );
	foreach ( array( 'Student' => $st_stu, 'Free account' => $st_free, 'Parent' => $st_par, 'Inbox-only staff' => $st_inbox ) as $who => $uid ) {
		AMK_Test::eq( amk_st_req( $uid, 'GET', $p )->get_status(), 403, $who . ': GET ' . $p . ' answers 403' );
	}
	AMK_Test::eq( amk_st_req( $st_sm, 'GET', $p )->get_status(), 200, 'Site Manager: GET ' . $p . ' answers 200' );
	AMK_Test::eq( amk_st_req( $st_admin, 'GET', $p )->get_status(), 200, 'Administrator: GET ' . $p . ' answers 200' );
}
AMK_Test::eq( amk_st_req( $st_stu, 'POST', '/coupons', array( 'code' => 'HACK50', 'type' => 'percent', 'amount' => '50' ) )->get_status(), 403, 'Student cannot make a discount code' );
AMK_Test::ok( ! wc_get_coupon_id_by_code( 'HACK50' ), '… and no code exists' );
AMK_Test::eq( amk_st_req( $st_par, 'POST', '/orders/1/refund', array( 'full' => true ) )->get_status(), 403, 'Parent cannot refund an order' );
$p4_boot = ( function () use ( $st_inbox ) {
	amk_test_as( $st_inbox );
	return wp_list_pluck( AMK_Studio::boot()['nav'], 'key' );
} )();
AMK_Test::ok( ! in_array( 'resources', $p4_boot, true ) && ! in_array( 'orders', $p4_boot, true ), 'Studio menu for inbox-only staff: no Resources, no Orders & payments' );
$p4_boot = ( function () use ( $st_sm ) {
	amk_test_as( $st_sm );
	return AMK_Studio::boot()['nav'];
} )();
$p4_nav = wp_list_pluck( $p4_boot, 'built', 'key' );
AMK_Test::ok( ! empty( $p4_nav['resources'] ) && ! empty( $p4_nav['orders'] ), 'Studio menu for a Site Manager: Resources and Orders & payments are built (not "coming soon")' );

/* ---------------------------------------------------------------------
 * Resources
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.3.0): resources (upload wizard → WooCommerce product)' );
$p4_tmp = trailingslashit( get_temp_dir() ) . 'amk-p4-' . wp_generate_password( 6, false );
wp_mkdir_p( $p4_tmp );
$p4_pdf = $p4_tmp . '/Model answers.pdf';
file_put_contents( $p4_pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$p4_pdf2 = $p4_tmp . '/Model answers v2.pdf';
file_put_contents( $p4_pdf2, file_get_contents( $p4_pdf ) . "% v2\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$p4_png = $p4_tmp . '/cover.png';
file_put_contents( $p4_png, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$p4_fake = $p4_tmp . '/cover.png.txt';
file_put_contents( $p4_fake, 'not a picture' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$p4_exe = $p4_tmp . '/answers.php';
file_put_contents( $p4_exe, '<?php echo 1;' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

// Field checks (each refusal names its field, so the wizard can go back to that step).
$p4_good = array(
	'title'     => 'P4 Model Answer Pack',
	'short'     => 'Three model answers.',
	'category'  => 'language-paper-2',
	'free'      => false,
	'price'     => '£4.99',
	'published' => true,
);
foreach ( array(
	'no title'            => array( array( 'title' => '' ), 'title' ),
	'121-character title' => array( array( 'title' => str_repeat( 'a', 121 ) ), 'title' ),
	'unknown category'    => array( array( 'category' => 'maths' ), 'category' ),
	'premium, no price'   => array( array( 'price' => '' ), 'price' ),
	'price 0'             => array( array( 'price' => '0' ), 'price' ),
	'price £1000'         => array( array( 'price' => '1000' ), 'price' ),
	'price with letters'  => array( array( 'price' => '4.99abc' ), 'price' ),
	'downloads 0.5'       => array( array( 'downloadLimit' => '0.5' ), 'downloadLimit' ),
	'downloads 1001'      => array( array( 'downloadLimit' => '1001' ), 'downloadLimit' ),
	'link days 4000'      => array( array( 'downloadExpiry' => '4000' ), 'downloadExpiry' ),
	'card line too long'  => array( array( 'cardLine' => str_repeat( 'x', 61 ) ), 'cardLine' ),
) as $label => $case ) {
	$r = AMK_Studio_Shop::resource_fields( array_merge( $p4_good, $case[0] ), null, true );
	AMK_Test::ok( is_wp_error( $r ) && $case[1] === $r->get_error_data()['field'], 'Resource check refuses: ' . $label . ' (field "' . $case[1] . '")' );
}
$p4_f = AMK_Studio_Shop::resource_fields( $p4_good, null, false );
AMK_Test::ok( is_wp_error( $p4_f ) && 'published' === $p4_f->get_error_data()['field'], 'Publishing without a PDF is refused' );
$p4_f = AMK_Studio_Shop::resource_fields( array_merge( $p4_good, array( 'free' => true, 'price' => '' ) ), null, true );
AMK_Test::ok( ! is_wp_error( $p4_f ) && $p4_f['free'] && 0.0 === $p4_f['price'], 'A free resource needs no price' );
$p4_f = AMK_Studio_Shop::resource_fields( $p4_good, null, true );
AMK_Test::ok( ! is_wp_error( $p4_f ) && 4.99 === $p4_f['price'] && -1 === $p4_f['downloadLimit'], 'Price "£4.99" is read as 4.99; empty download limit = no limit' );

// File checks.
AMK_Test::ok( true === AMK_Studio_Shop::check_pdf( $p4_pdf, 'Model answers.pdf' ), 'PDF check: a real PDF passes' );
$r = AMK_Studio_Shop::check_pdf( $p4_exe, 'answers.php' );
AMK_Test::ok( is_wp_error( $r ) && 'file' === $r->get_error_data()['field'], 'PDF check: a PHP file is refused' );
$r = AMK_Studio_Shop::check_pdf( $p4_png, 'cover.pdf' );
AMK_Test::ok( is_wp_error( $r ), 'PDF check: a picture renamed to .pdf is refused (content checked)' );
AMK_Test::ok( true === AMK_Studio_Shop::check_image( $p4_png, 'cover.png' ), 'Picture check: a PNG passes' );
$r = AMK_Studio_Shop::check_image( $p4_fake, 'cover.png' );
AMK_Test::ok( is_wp_error( $r ) && 'image' === $r->get_error_data()['field'], 'Picture check: text named .png is refused' );
$r = AMK_Studio_Shop::check_image( $p4_png, 'cover.svg' );
AMK_Test::ok( is_wp_error( $r ), 'Picture check: SVG is refused' );

// Upload route refusals (a real upload is made by the browser test).
$p4_r = amk_st_req( $st_sm, 'POST', '/resources', $p4_good );
AMK_Test::ok( 422 === $p4_r->get_status() && 'published' === $p4_r->get_data()['data']['field'], 'POST /resources without a PDF: refused (422, nothing made)' );
amk_test_as( $st_sm );
$p4_req = new WP_REST_Request( 'POST', '/amk/v1/resources' );
$p4_req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
$p4_req->set_body_params( array_merge( $p4_good, array( 'published' => '1' ) ) );
$p4_req->set_file_params( array( 'file' => array( 'name' => 'x.pdf', 'tmp_name' => $p4_pdf, 'error' => 0, 'size' => 100 ) ) );
$p4_r = rest_do_request( $p4_req );
AMK_Test::ok( 422 === $p4_r->get_status() && 'file' === $p4_r->get_data()['data']['field'], 'POST /resources with a file that was not uploaded in this request: refused' );
$p4_before = (int) wp_count_posts( 'product' )->draft + (int) wp_count_posts( 'product' )->publish;

// Make one the way the wizard does.
amk_test_as( $st_sm );
$p4_res = AMK_Studio_Shop::make_resource( AMK_Studio_Shop::resource_fields( $p4_good, null, true ), $p4_pdf, 'Model answers.pdf', $p4_png, 'cover.png' );
$p4_row = $p4_res->get_data();
$p4_id  = (int) $p4_row['id'];
AMK_Test::$posts[] = $p4_id;
$p4_p   = wc_get_product( $p4_id );
AMK_Test::ok( $p4_p && 'publish' === $p4_p->get_status() && $p4_p->is_purchasable() && $p4_p->is_downloadable() && $p4_p->is_virtual() && '4.99' === $p4_p->get_price(), 'Wizard: makes a published, purchasable, downloadable WooCommerce product at £4.99' );
$p4_cats = wp_get_post_terms( $p4_id, 'product_cat', array( 'fields' => 'slugs' ) );
$p4_tags = wp_get_post_terms( $p4_id, 'product_tag', array( 'fields' => 'slugs' ) );
AMK_Test::ok( in_array( 'language-paper-2', $p4_cats, true ) && in_array( 'resources', $p4_cats, true ) && in_array( 'premium', $p4_tags, true ) && in_array( 'language', $p4_tags, true ), 'Wizard: category Language Paper 2 (under Resources) and the premium + language tags the website filters use' );
AMK_Test::ok( AMK_Studio_Shop::is_resource( $p4_p ) && 'language-paper-2' === AMK_Studio_Shop::category_of( $p4_p ), 'It counts as a resource in Studio' );
$p4_dl   = $p4_p->get_downloads();
$p4_dl1  = $p4_dl ? reset( $p4_dl ) : null;
$p4_path = $p4_dl1 ? AMK_Studio_Shop::path_of( $p4_dl1->get_file() ) : '';
AMK_Test::ok( $p4_path && file_exists( $p4_path ) && false !== strpos( $p4_path, '/woocommerce_uploads/amk-resources/' ) && $p4_p->has_file( $p4_dl1->get_id() ), 'The PDF is stored in the protected shop folder and is the product\'s download' );
$p4_base = dirname( dirname( $p4_path ) );
AMK_Test::ok( file_exists( $p4_base . '/.htaccess' ) && false !== strpos( file_get_contents( $p4_base . '/.htaccess' ), 'deny from all' ) && file_exists( dirname( $p4_path ) . '/index.html' ), 'The folder has "deny from all" and no file listing' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
AMK_Test::ok( $p4_p->get_image_id() > 0 && 'P4 Model Answer Pack' === get_post_meta( $p4_p->get_image_id(), '_wp_attachment_image_alt', true ), 'The cover picture is the product image, with the title as its alt text' );
AMK_Test::$posts[] = $p4_p->get_image_id();
AMK_Test::eq( $p4_row['cardLine'], 'PDF · Language Paper 2', 'The card line defaults to "PDF · Language Paper 2"' );
$p4_list = amk_st_req( $st_sm, 'GET', '/resources?category=language-paper-2&search=P4+Model' )->get_data();
AMK_Test::ok( 1 === (int) $p4_list['total'] && $p4_id === (int) $p4_list['resources'][0]['id'] && '£4.99' === $p4_list['resources'][0]['priceText'] && 0 === (int) $p4_list['resources'][0]['sales'], 'Resources list: search + category find it, with its price and 0 sales' );
// It is on the website's Resources page.
AMK_Test::ok( '' !== $p4_list['pageUrl'] && esc_url_raw( amk_page_url( 'resources' ) ) === $p4_list['pageUrl'], 'The list links to the website\'s Resources page' );

// Edit fields.
$p4_r = amk_st_req( $st_sm, 'POST', '/resources/' . $p4_id, array( 'title' => 'P4 Model Answers (new)', 'price' => '5.50', 'downloadLimit' => '3', 'downloadExpiry' => '30', 'category' => 'literature-paper-1' ) );
$p4_p = wc_get_product( $p4_id );
$p4_dl = $p4_p->get_downloads();
AMK_Test::ok( 200 === $p4_r->get_status() && '5.50' === $p4_p->get_regular_price() && 3 === (int) $p4_p->get_download_limit() && 30 === (int) $p4_p->get_download_expiry() && 'P4 Model Answers (new)' === reset( $p4_dl )->get_name(), 'Edit: price, download limit, link days and title change (the download label follows the title)' );
$p4_cats = wp_get_post_terms( $p4_id, 'product_cat', array( 'fields' => 'slugs' ) );
$p4_tags = wp_get_post_terms( $p4_id, 'product_tag', array( 'fields' => 'slugs' ) );
AMK_Test::ok( in_array( 'literature-paper-1', $p4_cats, true ) && ! in_array( 'language-paper-2', $p4_cats, true ) && in_array( 'literature', $p4_tags, true ) && ! in_array( 'language', $p4_tags, true ), 'Edit: moving to Literature Paper 1 swaps the category and the subject tag' );
$p4_r = amk_st_req( $st_sm, 'POST', '/resources/' . $p4_id, array( 'free' => true ) );
$p4_p = wc_get_product( $p4_id );
AMK_Test::ok( 200 === $p4_r->get_status() && AMK_Woo::is_free( $p4_p ) && in_array( 'free', wp_get_post_terms( $p4_id, 'product_tag', array( 'fields' => 'slugs' ) ), true ), 'Edit: switching to Free makes it free and tags it free' );
amk_st_req( $st_sm, 'POST', '/resources/' . $p4_id, array( 'free' => false, 'price' => '5.50' ) );
$p4_r = amk_st_req( $st_sm, 'POST', '/resources/' . $p4_id, array( 'price' => 'abc' ) );
AMK_Test::ok( 422 === $p4_r->get_status() && 'price' === $p4_r->get_data()['data']['field'] && '5.50' === wc_get_product( $p4_id )->get_regular_price(), 'Edit: a bad price is refused and nothing changes' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/resources/' . $st_c, array( 'title' => 'x' ) )->get_status(), 404, 'Edit: an id that is not a resource answers 404' );

// Replace the file: same download id, old file gone.
$p4_id_before = $p4_dl1->get_id();
amk_test_as( $st_sm );
AMK_Studio_Shop::attach_file( wc_get_product( $p4_id ), $p4_pdf2, 'Model answers v2.pdf' );
$p4_p   = wc_get_product( $p4_id );
$p4_dl  = $p4_p->get_downloads();
$p4_dl2 = reset( $p4_dl );
$p4_new = AMK_Studio_Shop::path_of( $p4_dl2->get_file() );
AMK_Test::ok( 1 === count( $p4_dl ) && $p4_id_before === $p4_dl2->get_id() && $p4_new && file_exists( $p4_new ) && ! file_exists( $p4_path ) && false !== strpos( $p4_new, 'Model-answers-v2.pdf' ), 'Replace the PDF: same download id (buyers keep access to the new file), old file deleted' );

/* ---------------------------------------------------------------------
 * Orders: list, refund, receipt, notes
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.3.0): orders, refunds, receipts and notes' );
$p4_buyer  = AMK_Test::user( 'amk_free', array( 'first_name' => 'Pat', 'last_name' => 'Buyer' ) );
$p4_make   = function ( $status, $qty = 1, $method = 'cheque' ) use ( $p4_id, $p4_buyer, &$p4_orders ) {
	$o = wc_create_order( array( 'customer_id' => $p4_buyer ) );
	$o->add_product( wc_get_product( $p4_id ), $qty );
	$o->set_billing_first_name( 'Pat' );
	$o->set_billing_last_name( 'Buyer' );
	$o->set_billing_email( get_userdata( $p4_buyer )->user_email );
	$o->set_payment_method( $method );
	$o->set_payment_method_title( 'cheque' === $method ? 'Cheque' : 'Test card' );
	$o->calculate_totals();
	$o->save();
	if ( in_array( $status, array( 'processing', 'completed' ), true ) ) {
		$o->payment_complete();
	}
	$o->update_status( $status );
	$p4_orders[] = $o->get_id();
	return wc_get_order( $o->get_id() );
};
AMK_Test::$mail = array();
$p4_o1 = $p4_make( 'completed', 2 );
$p4_o2 = $p4_make( 'failed' );
$p4_o3 = $p4_make( 'cancelled' );
$p4_ol = amk_st_req( $st_sm, 'GET', '/orders?search=' . rawurlencode( get_userdata( $p4_buyer )->user_email ) )->get_data();
AMK_Test::ok( 3 === (int) $p4_ol['total'] && 'Pat Buyer' === $p4_ol['orders'][0]['customer'], 'Orders: search by email finds the buyer\'s 3 orders, with their name' );
$p4_ids = function ( $filter ) use ( $st_sm, $p4_buyer ) {
	return wp_list_pluck( amk_st_req( $st_sm, 'GET', '/orders?filter=' . $filter . '&search=' . rawurlencode( get_userdata( $p4_buyer )->user_email ) )->get_data()['orders'], 'id' );
};
AMK_Test::ok( array( $p4_o1->get_id() ) === $p4_ids( 'paid' ) && array( $p4_o2->get_id() ) === $p4_ids( 'failed' ) && array( $p4_o3->get_id() ) === $p4_ids( 'cancelled' ) && array() === $p4_ids( 'refunded' ), 'Orders: filters Paid / Failed / Cancelled / Refunded each show the right orders' );
AMK_Test::eq( amk_st_req( $st_sm, 'GET', '/orders/' . $p4_id )->get_status(), 404, 'Order detail: a product id is not an order (404)' );
$p4_od = amk_st_req( $st_sm, 'GET', '/orders/' . $p4_o1->get_id() )->get_data();
AMK_Test::ok( '£11' === $p4_od['total'] && 1 === count( $p4_od['lines'] ) && 2 === (int) $p4_od['lines'][0]['qty'] && $p4_od['canRefund'] && ! $p4_od['gatewayRefunds'] && '£11' === $p4_od['remainingText'], 'Order detail: items, total £11, can be refunded (by hand: cheque has no automatic refunds)' );
// Downloads work before the refund.
AMK_Test::ok( $p4_o1->is_download_permitted() && count( wc_get_customer_available_downloads( $p4_buyer ) ) >= 1, 'Before a refund the buyer can download the PDF' );

// Refund checks.
foreach ( array(
	'no amount'       => array( array( 'amount' => '' ), 422 ),
	'amount 0'        => array( array( 'amount' => '0' ), 422 ),
	'more than paid'  => array( array( 'amount' => '11.01' ), 422 ),
	'letters'         => array( array( 'amount' => 'ten' ), 422 ),
) as $label => $case ) {
	$r = amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o1->get_id() . '/refund', $case[0] );
	AMK_Test::ok( $case[1] === $r->get_status() && 'amount' === $r->get_data()['data']['field'], 'Refund refuses: ' . $label . ' (' . $r->get_status() . ')' );
}
AMK_Test::eq( count( wc_get_order( $p4_o1->get_id() )->get_refunds() ), 0, '… and no refund was made' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o2->get_id() . '/refund', array( 'full' => true ) )->get_status(), 409, 'Refund: a failed order has nothing to refund (409)' );
// Part refund.
$p4_r = amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o1->get_id() . '/refund', array( 'amount' => '£2.50', 'reason' => 'Duplicate copy' ) );
$p4_o = wc_get_order( $p4_o1->get_id() );
AMK_Test::ok( 200 === $p4_r->get_status() && '2.50' === wc_format_decimal( $p4_o->get_total_refunded(), 2 ) && 'completed' === $p4_o->get_status() && 'Part refunded' === $p4_r->get_data()['statusLabel'] && '£8.50' === $p4_r->get_data()['remainingText'] && false === $p4_r->get_data()['viaApi'], 'Part refund of £2.50 through the WooCommerce refund API: order shows "Part refunded", £8.50 left' );
$p4_refs = $p4_o->get_refunds();
AMK_Test::ok( 1 === count( $p4_refs ) && 'Duplicate copy' === reset( $p4_refs )->get_reason(), '… a WooCommerce refund with the reason is recorded' );
AMK_Test::ok( 1 === count( $p4_r->get_data()['refunds'] ) && '£2.50' === $p4_r->get_data()['refunds'][0]['amount'], '… and shows in the order\'s refunds list' );
// Full refund of the rest.
$p4_r = amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o1->get_id() . '/refund', array( 'full' => true ) );
$p4_o = wc_get_order( $p4_o1->get_id() );
AMK_Test::ok( 200 === $p4_r->get_status() && 'refunded' === $p4_o->get_status() && '11.00' === wc_format_decimal( $p4_o->get_total_refunded(), 2 ) && ! $p4_r->get_data()['canRefund'], 'Refund the rest: order is Refunded (£11 in all) and can\'t be refunded again' );
AMK_Test::ok( ! $p4_o->is_download_permitted(), 'After the refund the buyer can no longer download the PDF' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o1->get_id() . '/refund', array( 'full' => true ) )->get_status(), 409, 'A second full refund is refused (409)' );
AMK_Test::ok( array( $p4_o1->get_id() ) === $p4_ids( 'refunded' ), 'Orders: it is now under Refunded' );
AMK_Test::ok( false !== strpos( wp_json_encode( wp_list_pluck( wc_get_order_notes( array( 'order_id' => $p4_o1->get_id() ) ), 'content' ) ), 'made in AMK Studio by' ), 'The refund is noted on the order with who made it' );

// A full refund puts stock (masterclass places) back when asked.
$p4_mc = new WC_Product_Simple();
$p4_mc->set_name( 'P4 masterclass place' );
$p4_mc->set_regular_price( '20' );
$p4_mc->set_virtual( true );
$p4_mc->set_manage_stock( true );
$p4_mc->set_stock_quantity( 5 );
$p4_mc->set_status( 'publish' );
$p4_mcid = $p4_mc->save();
AMK_Test::$posts[] = $p4_mcid;
$p4_o4 = wc_create_order( array( 'customer_id' => $p4_buyer ) );
$p4_o4->add_product( wc_get_product( $p4_mcid ), 1 );
$p4_o4->set_billing_email( get_userdata( $p4_buyer )->user_email );
$p4_o4->set_payment_method( 'cheque' );
$p4_o4->calculate_totals();
$p4_o4->payment_complete();
wc_maybe_reduce_stock_levels( $p4_o4->get_id() );
$p4_orders[] = $p4_o4->get_id();
AMK_Test::eq( (int) wc_get_product( $p4_mcid )->get_stock_quantity(), 4, 'Buying a place takes one from stock (5 → 4)' );
AMK_Test::ok( amk_st_req( $st_sm, 'GET', '/orders/' . $p4_o4->get_id() )->get_data()['hasStock'], 'Order with a limited-places product offers "give the place back"' );
amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o4->get_id() . '/refund', array( 'full' => true, 'restock' => true ) );
AMK_Test::eq( (int) wc_get_product( $p4_mcid )->get_stock_quantity(), 5, 'Full refund with "give the place back": stock is 5 again' );

// Gateway refunds where the payment method supports them.
if ( ! class_exists( 'AMK_Test_Refund_Gateway' ) ) {
	/** A stand-in card gateway that supports refunds (records the call, sends nothing). */
	class AMK_Test_Refund_Gateway extends WC_Payment_Gateway { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
		public static $calls = array();
		public function __construct() {
			$this->id       = 'amk_test_card';
			$this->title    = 'Test card';
			$this->enabled  = 'yes';
			$this->supports = array( 'products', 'refunds' );
		}
		public function process_refund( $order_id, $amount = null, $reason = '' ) {
			self::$calls[] = array( $order_id, $amount );
			return true;
		}
	}
}
$p4_gws = WC()->payment_gateways();
$p4_gws->payment_gateways['amk_test_card'] = new AMK_Test_Refund_Gateway();
$p4_o5 = $p4_make( 'processing', 1, 'amk_test_card' );
$p4_d5 = amk_st_req( $st_sm, 'GET', '/orders/' . $p4_o5->get_id() )->get_data();
AMK_Test::ok( $p4_d5['gatewayRefunds'], 'An order paid with a gateway that supports refunds: Studio sends the money back through it' );
$p4_r = amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o5->get_id() . '/refund', array( 'amount' => '1.25' ) );
AMK_Test::ok( 200 === $p4_r->get_status() && true === $p4_r->get_data()['viaApi'] && array( array( $p4_o5->get_id(), '1.25' ) ) === AMK_Test_Refund_Gateway::$calls, 'Part refund: the gateway\'s refund is called once with £1.25' );
unset( $p4_gws->payment_gateways['amk_test_card'] );

// Resend receipt + private note.
AMK_Test::$mail = array();
$p4_r = amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o5->get_id() . '/receipt' );
$p4_m = amk_st_mail( get_userdata( $p4_buyer )->user_email );
AMK_Test::ok( 200 === $p4_r->get_status() && $p4_m && false !== stripos( $p4_m['subject'], (string) $p4_o5->get_order_number() ), 'Resend receipt: the order email goes to the customer again' );
$p4_r = amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o5->get_id() . '/note', array( 'note' => '' ) );
AMK_Test::ok( 422 === $p4_r->get_status() && 'note' === $p4_r->get_data()['data']['field'], 'Empty note is refused' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o5->get_id() . '/note', array( 'note' => str_repeat( 'n', 1001 ) ) )->get_status(), 422, 'A note over 1000 characters is refused' );
AMK_Test::$mail = array();
$p4_r = amk_st_req( $st_sm, 'POST', '/orders/' . $p4_o5->get_id() . '/note', array( 'note' => 'Called <b>Pat</b> about the order.' ) );
$p4_n = wc_get_order_notes( array( 'order_id' => $p4_o5->get_id(), 'type' => 'internal' ) );
AMK_Test::ok( 200 === $p4_r->get_status() && 'Called Pat about the order.' === reset( $p4_n )->content && ! AMK_Test::$mail, 'Private note: saved without HTML, no email to the customer' );
AMK_Test::ok( false !== strpos( wp_json_encode( $p4_r->get_data()['notes'] ), 'Called Pat' ), '… and shows in the notes list' );

/* ---------------------------------------------------------------------
 * Subscriptions and failed renewals
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.3.0): subscriptions, failed renewals and payment reminders' );
if ( class_exists( 'WPS_Subscription' ) && class_exists( 'AMK_Driver_WPS' ) ) {
	$p4_drv_backup = AMK_Subscriptions::driver();
	AMK_Subscriptions::set_driver( new AMK_Driver_WPS() );
	$p4_mp     = AMK_Subscriptions::membership_product_id();
	$p4_member = AMK_Test::user( 'amk_free', array( 'first_name' => 'Mo', 'last_name' => 'Member' ) );
	$p4_sub    = function ( $uid, $status, $total ) use ( $p4_mp, &$p4_subs ) {
		$s = new WPS_Subscription();
		$s->set_customer_id( $uid );
		$s->save();
		$sid = $s->get_id();
		foreach ( array(
			'wps_customer_id'              => $uid,
			'product_id'                   => $p4_mp,
			'product_name'                 => 'AMK Student Membership',
			'wps_subscription_status'      => $status,
			'wps_recurring_total'          => $total,
			'wps_sfw_subscription_number'  => 1,
			'wps_sfw_subscription_interval' => 'month',
			'wps_schedule_start'           => time() - 40 * DAY_IN_SECONDS,
			'wps_next_payment_date'        => time() + 20 * DAY_IN_SECONDS,
		) as $k => $v ) {
			wps_sfw_update_meta_data( $sid, $k, $v );
		}
		$p4_subs[] = $sid;
		return $sid;
	};
	$p4_s_ok   = $p4_sub( $p4_buyer, 'active', '49' );
	$p4_s_fail = $p4_sub( $p4_member, 'on-hold', '45' );
	// The failed renewal order.
	$p4_ro = wc_create_order( array( 'customer_id' => $p4_member ) );
	$p4_ro->add_product( wc_get_product( $p4_mp ), 1 );
	$p4_ro->set_billing_first_name( 'Mo' );
	$p4_ro->set_billing_email( get_userdata( $p4_member )->user_email );
	$p4_ro->calculate_totals();
	$p4_ro->update_meta_data( 'wps_sfw_renewal_order', 'yes' );
	$p4_ro->update_meta_data( 'wps_sfw_subscription', $p4_s_fail );
	$p4_ro->set_status( 'failed' );
	$p4_ro->save();
	$p4_orders[] = $p4_ro->get_id();
	wps_sfw_update_meta_data( $p4_s_fail, 'wps_wsp_last_renewal_order_id', $p4_ro->get_id() );
	AMK_Studio_Shop::flush();
	AMK_Test::ok( in_array( $p4_s_fail, AMK_Studio_Shop::failed_renewals(), true ) && ! in_array( $p4_s_ok, AMK_Studio_Shop::failed_renewals(), true ), 'A subscription on hold with a failed renewal order counts as a failed renewal; an active one does not' );
	$p4_h = amk_st_req( $st_sm, 'GET', '/home' )->get_data();
	AMK_Test::ok( (int) $p4_h['badges']['orders'] >= 1 && false !== strpos( wp_json_encode( $p4_h ), 'orders\/subscriptions\/failed' ), 'Studio Home: Orders badge and a "membership payment failed" item that opens Failed renewals' );
	$p4_sl = amk_st_req( $st_sm, 'GET', '/subscriptions?filter=failed' )->get_data();
	$p4_sr = null;
	foreach ( $p4_sl['rows'] as $it ) {
		if ( (int) $it['id'] === $p4_s_fail ) {
			$p4_sr = $it;
		}
	}
	AMK_Test::ok( $p4_sr && 'failed' === $p4_sr['status'] && 'Mo Member' === $p4_sr['customer'] && (int) $p4_sr['failedOrder']['id'] === $p4_ro->get_id() && '£45 / month' === $p4_sr['price'], 'Subscriptions → Failed renewal: lists the member, their plan price (£45 / month) and the failed order' );
	AMK_Test::ok( '' !== (string) $p4_sl['retry'], 'Failed renewals explain when the payment is tried again (' . mb_substr( wp_strip_all_tags( $p4_sl['retry'] ), 0, 60 ) . '…)' );
	$p4_act = wp_list_pluck( amk_st_req( $st_sm, 'GET', '/subscriptions?filter=active' )->get_data()['rows'], 'id' );
	AMK_Test::ok( in_array( $p4_s_ok, array_map( 'intval', $p4_act ), true ) && ! in_array( $p4_s_fail, array_map( 'intval', $p4_act ), true ), 'Subscriptions → Active lists only active memberships' );
	// Reminder.
	AMK_Test::$mail = array();
	AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/subscriptions/' . $p4_s_ok . '/remind' )->get_status(), 409, 'Reminder: an active membership has nothing to remind about (409)' );
	AMK_Test::eq( amk_st_req( $st_stu, 'POST', '/subscriptions/' . $p4_s_fail . '/remind' )->get_status(), 403, 'Reminder: a student can\'t send one (403)' );
	$p4_r = amk_st_req( $st_sm, 'POST', '/subscriptions/' . $p4_s_fail . '/remind' );
	$p4_m = amk_st_mail( get_userdata( $p4_member )->user_email );
	AMK_Test::ok( 200 === $p4_r->get_status() && $p4_m && false !== strpos( $p4_m['message'], esc_url( $p4_ro->get_checkout_payment_url() ) ) && false !== strpos( $p4_m['message'], 'Pay now' ) && false !== strpos( $p4_m['message'], 'Hello Mo' ), 'Send payment reminder: emails the member a "Pay now" link to the failed order' );
	AMK_Test::ok( '' !== (string) $p4_r->get_data()['reminded'], '… and the list shows when the reminder was sent' );
	AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/subscriptions/' . $p4_s_fail . '/remind' )->get_status(), 409, 'A second reminder within 10 minutes is refused (409)' );
	AMK_Test::eq( 1, count( AMK_Test::$mail ), '… so only one email was sent' );

	/* -----------------------------------------------------------------
	 * Membership plans
	 * --------------------------------------------------------------- */
	AMK_Test::section( 'AMK Studio (2.3.0): membership plans' );
	$p4_pl  = amk_st_req( $st_sm, 'GET', '/plans' )->get_data();
	$p4_main = null;
	foreach ( $p4_pl['plans'] as $pl ) {
		if ( (int) $pl['id'] === (int) $p4_mp ) {
			$p4_main = $pl;
		}
	}
	AMK_Test::ok( $p4_main && $p4_main['main'] && $p4_main['members'] >= 2 && $p4_main['otherPrice'] >= 1, 'Plans: the main plan counts its members (' . ( $p4_main ? $p4_main['members'] : 0 ) . ') and how many pay a different price' );
	$p4_mprod  = wc_get_product( $p4_mp );
	$p4_mprice = $p4_mprod->get_regular_price();
	$p4_mname  = $p4_mprod->get_name();
	$p4_r      = amk_st_req( $st_sm, 'POST', '/plans/' . $p4_mp, array( 'published' => false ) );
	AMK_Test::ok( 422 === $p4_r->get_status() && 'published' === $p4_r->get_data()['data']['field'], 'The plan the "Join" buttons sell can\'t be switched off' );
	foreach ( array(
		'no name'      => array( array( 'name' => '' ), 'name' ),
		'price 0'      => array( array( 'price' => '0' ), 'price' ),
		'price £1000'  => array( array( 'price' => '1000' ), 'price' ),
		'period week'  => array( array( 'period' => 'week' ), 'period' ),
	) as $label => $case ) {
		$r = amk_st_req( $st_sm, 'POST', '/plans/' . $p4_mp, $case[0] );
		AMK_Test::ok( 422 === $r->get_status() && $case[1] === $r->get_data()['data']['field'], 'Plan check refuses: ' . $label );
	}
	$p4_r = amk_st_req( $st_sm, 'POST', '/plans/' . $p4_mp, array( 'price' => '52' ) );
	AMK_Test::ok( 200 === $p4_r->get_status() && 52.0 === (float) wc_get_product( $p4_mp )->get_regular_price() && '45' === (string) wps_sfw_get_meta_data( $p4_s_fail, 'wps_recurring_total', true ), 'Price change: new members pay £52; an existing member\'s renewal price (£45) is not touched' );
	amk_st_req( $st_sm, 'POST', '/plans/' . $p4_mp, array( 'price' => $p4_mprice, 'name' => $p4_mname ) );
	AMK_Test::eq( (float) wc_get_product( $p4_mp )->get_regular_price(), (float) $p4_mprice, '… price put back' );
	$p4_r  = amk_st_req( $st_sm, 'POST', '/plans', array( 'name' => 'P4 Annual', 'price' => '480', 'period' => 'year', 'includes' => 'Everything, for a year.', 'published' => false ) );
	$p4_pid = (int) $p4_r->get_data()['id'];
	AMK_Test::$posts[] = $p4_pid;
	AMK_Test::ok( 200 === $p4_r->get_status() && 'yes' === get_post_meta( $p4_pid, '_wps_sfw_product', true ) && '1' === get_post_meta( $p4_pid, 'wps_sfw_subscription_number', true ) && 'year' === get_post_meta( $p4_pid, 'wps_sfw_subscription_interval', true ) && AMK_Subscriptions::product_grants_access( $p4_pid ), 'New plan "P4 Annual" (£480 a year): a subscription product that gives student access' );
	AMK_Test::eq( (int) AMK_Subscriptions::membership_product_id(), (int) $p4_mp, '… and the main plan stays the main plan' );
	AMK_Studio_Shop::flush();
	AMK_Subscriptions::set_driver( $p4_drv_backup );
} else {
	echo "  (skipped: WP Swings Subscriptions not active)\n";
}

/* ---------------------------------------------------------------------
 * Discount codes
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.3.0): discount codes' );
$p4_code = 'P4TEST' . strtoupper( wp_generate_password( 4, false ) );
foreach ( array(
	'2-letter code'        => array( array( 'code' => 'AB' ), 'code' ),
	'code with a space'    => array( array( 'code' => 'SPRING 20' ), 'code' ),
	'no amount'            => array( array( 'amount' => '' ), 'amount' ),
	'110 percent'          => array( array( 'amount' => '110' ), 'amount' ),
	'£1000 off'            => array( array( 'type' => 'fixed_cart', 'amount' => '1000' ), 'amount' ),
	'unknown type'         => array( array( 'type' => 'free_shipping' ), 'type' ),
	'expiry in the past'   => array( array( 'expires' => '2020-01-01' ), 'expires' ),
	'bad date'             => array( array( 'expires' => '31/12/2030' ), 'expires' ),
	'0 uses'               => array( array( 'usageLimit' => '0' ), 'usageLimit' ),
	'a product not in the shop list' => array( array( 'productIds' => array( $st_c ) ), 'productIds' ),
) as $label => $case ) {
	$r = amk_st_req( $st_sm, 'POST', '/coupons', array_merge( array( 'code' => $p4_code, 'type' => 'percent', 'amount' => '10' ), $case[0] ) );
	AMK_Test::ok( 422 === $r->get_status() && $case[1] === $r->get_data()['data']['field'], 'Discount code check refuses: ' . $label );
}
AMK_Test::ok( ! wc_get_coupon_id_by_code( $p4_code ), '… and no code was made' );
$p4_exp = wp_date( 'Y-m-d', time() + 7 * DAY_IN_SECONDS );
$p4_r   = amk_st_req( $st_sm, 'POST', '/coupons', array( 'code' => strtolower( $p4_code ), 'type' => 'percent', 'amount' => '20', 'expires' => $p4_exp, 'usageLimit' => '5', 'productIds' => array( $p4_id ) ) );
$p4_cid = (int) $p4_r->get_data()['id'];
AMK_Test::$posts[] = $p4_cid;
$p4_c = new WC_Coupon( $p4_cid );
AMK_Test::ok( 200 === $p4_r->get_status() && 'percent' === $p4_c->get_discount_type() && 20.0 === (float) $p4_c->get_amount() && 5 === $p4_c->get_usage_limit() && array( $p4_id ) === array_map( 'intval', $p4_c->get_product_ids() ) && $p4_exp === wp_date( 'Y-m-d', $p4_c->get_date_expires()->getTimestamp() ), 'Create: a WooCommerce coupon, 20% off one resource, 5 uses, ends ' . $p4_exp );
AMK_Test::eq( $p4_r->get_data()['code'], $p4_code, 'Codes are shown in capitals' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/coupons', array( 'code' => $p4_code, 'type' => 'percent', 'amount' => '5' ) )->get_data()['data']['field'], 'code', 'The same code twice is refused' );
// It works in a basket.
$p4_cart = function ( $pid, $code ) {
	WC()->frontend_includes();
	if ( null === WC()->session ) {
		WC()->session = new WC_Session_Handler();
		WC()->session->init();
	}
	if ( null === WC()->customer ) {
		WC()->customer = new WC_Customer( get_current_user_id(), true );
	}
	if ( null === WC()->cart ) {
		WC()->cart = new WC_Cart();
	}
	WC()->cart->empty_cart();
	WC()->cart->add_to_cart( $pid, 1 );
	$ok = WC()->cart->apply_coupon( $code );
	WC()->cart->calculate_totals();
	$out = array( $ok, (float) WC()->cart->get_total( 'edit' ) );
	WC()->cart->empty_cart();
	wc_clear_notices();
	return $out;
};
amk_test_as( $p4_buyer );
$p4_t = $p4_cart( $p4_id, strtolower( $p4_code ) );
AMK_Test::ok( true === $p4_t[0] && abs( $p4_t[1] - 4.40 ) < 0.001, 'In the basket: the code (typed in small letters) takes 20% off the resource: £5.50 → £' . number_format( $p4_t[1], 2 ) );
$p4_t = $p4_cart( $p4_mcid, $p4_code );
AMK_Test::ok( false === $p4_t[0] && abs( $p4_t[1] - 20 ) < 0.001, 'In the basket: the code does not work on a product it was not made for' );
amk_test_as( $st_sm );
// Edit, delete, undo.
$p4_r = amk_st_req( $st_sm, 'POST', '/coupons/' . $p4_cid, array( 'type' => 'fixed_cart', 'amount' => '1.50' ) );
$p4_c = new WC_Coupon( $p4_cid );
AMK_Test::ok( 200 === $p4_r->get_status() && 'fixed_cart' === $p4_c->get_discount_type() && 1.5 === (float) $p4_c->get_amount() && 5 === $p4_c->get_usage_limit(), 'Edit: £1.50 off, other settings kept' );
amk_test_as( $p4_buyer );
$p4_t = $p4_cart( $p4_id, $p4_code );
AMK_Test::ok( true === $p4_t[0] && abs( $p4_t[1] - 4.00 ) < 0.001, 'In the basket: now £1.50 off (£5.50 → £' . number_format( $p4_t[1], 2 ) . ')' );
amk_test_as( $st_sm );
amk_st_req( $st_sm, 'DELETE', '/coupons/' . $p4_cid );
AMK_Test::ok( 'trash' === get_post_status( $p4_cid ) && ! wc_get_coupon_id_by_code( $p4_code ), 'Delete: the code stops working' );
amk_st_req( $st_sm, 'POST', '/coupons/' . $p4_cid . '/restore' );
AMK_Test::ok( 'publish' === get_post_status( $p4_cid ) && $p4_cid === (int) wc_get_coupon_id_by_code( $p4_code ), 'Undo: the code works again' );
$p4_cl = amk_st_req( $st_sm, 'GET', '/coupons' )->get_data();
AMK_Test::ok( in_array( $p4_code, wp_list_pluck( $p4_cl['coupons'], 'code' ), true ) && isset( $p4_cl['products'] ), 'Discount codes list shows it, with the products a code can be limited to' );

/* ---------------------------------------------------------------------
 * Payment connections and Site Manager redirects
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.3.0): payment connections and Site Manager redirects' );
$p4_pay_sm = amk_st_req( $st_sm, 'GET', '/payments' )->get_data();
$p4_pay_ad = amk_st_req( $st_admin, 'GET', '/payments' )->get_data();
AMK_Test::ok( isset( $p4_pay_sm['stripe']['ready'], $p4_pay_sm['paypal']['ready'], $p4_pay_sm['renewals']['driver'] ), 'Payments: Stripe, PayPal and renewals status' );
AMK_Test::ok( 0 === strpos( $p4_pay_ad['stripe']['dashboard'], 'https://dashboard.stripe.com/' ) && 0 === strpos( $p4_pay_ad['paypal']['dashboard'], 'https://www.paypal.com/' ), 'Payouts and fees link to the official Stripe and PayPal dashboards' );
AMK_Test::ok( false !== strpos( (string) $p4_pay_ad['stripe']['connect'], 'page=wc-settings' ) && false !== strpos( (string) $p4_pay_ad['paypal']['connect'], 'section=ppcp-gateway' ), 'Administrator: "Connect" opens the official Stripe / PayPal setup screens' );
AMK_Test::ok( empty( $p4_pay_sm['stripe']['connect'] ) && empty( $p4_pay_sm['paypal']['connect'] ) && empty( $p4_pay_sm['admin'] ), 'Site Manager: no Connect links (payment settings are for the administrator)' );
amk_test_as( $st_sm );
foreach ( array(
	array( 'edit.php', array( 'post_type' => 'product' ), 'resources', 'the Products list' ),
	array( 'post-new.php', array( 'post_type' => 'product' ), 'resources/new', 'Add new product' ),
	array( 'edit.php', array( 'post_type' => 'shop_coupon' ), 'orders/coupons', 'the Coupons list' ),
	array( 'admin.php', array( 'page' => 'wc-orders' ), 'orders', 'the WooCommerce Orders screen' ),
	array( 'admin.php', array( 'page' => 'wc-orders', 'action' => 'edit', 'id' => $p4_o5->get_id() ), 'orders/' . $p4_o5->get_id(), 'editing an order' ),
	array( 'post.php', array( 'post' => $p4_id, 'action' => 'edit' ), 'resources/' . $p4_id, 'editing a resource product' ),
	array( 'post.php', array( 'post' => $p4_cid, 'action' => 'edit' ), 'orders/coupons', 'editing a coupon' ),
) as $case ) {
	AMK_Test::eq( AMK_Studio::replaced_screen( $case[0], $case[1] ), $case[2], 'Site Manager: ' . $case[3] . ' opens Studio #/' . $case[2] );
}

// Delete a resource (bin) + undo, then for good: its file goes too.
$p4_r = amk_st_req( $st_sm, 'DELETE', '/resources/' . $p4_id );
AMK_Test::ok( 200 === $p4_r->get_status() && 'trash' === get_post_status( $p4_id ), 'Delete resource: to the bin' );
amk_st_req( $st_sm, 'POST', '/resources/' . $p4_id . '/restore' );
AMK_Test::eq( get_post_status( $p4_id ), 'publish', 'Undo: back on the website' );
$p4_last = $p4_new;

// Clean up: coupon, products and files (orders and subscriptions go at the end of the run).
wp_delete_post( $p4_cid, true );
wp_delete_post( $p4_id, true );
AMK_Test::ok( ! file_exists( $p4_last ), 'Deleting a resource for good also deletes its stored PDF' );
foreach ( array( $p4_pdf, $p4_pdf2, $p4_png, $p4_fake, $p4_exe ) as $f ) {
	wp_delete_file( $f );
}
@rmdir( $p4_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
amk_test_as( $st_sm );
