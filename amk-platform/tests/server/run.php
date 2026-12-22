<?php
/**
 * AMK server-side test suite.
 *
 * Run on a TEST site only (it creates and deletes users, posts and options):
 *   wp eval-file wp-content/plugins/amk-platform/tests/server/run.php --user=<admin login>
 *
 * Every created item is tagged and removed at the end. Exit code 1 when a test fails.
 *
 * @package AMK
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tiny assertion runner.
 */
final class AMK_Test {
	public static $pass = 0;
	public static $fail = array();
	public static $users = array();
	public static $posts = array();
	public static $mail = array();
	public static $mail_ok = true;
	public static $backup = array();

	public static function ok( $cond, $name ) {
		if ( $cond ) {
			++self::$pass;
			echo "  ✓ {$name}\n";
		} else {
			self::$fail[] = $name;
			echo "  ✗ {$name}\n";
		}
	}

	public static function eq( $a, $b, $name ) {
		self::ok( $a === $b, $name . ( $a === $b ? '' : ' (got ' . wp_json_encode( $a ) . ', expected ' . wp_json_encode( $b ) . ')' ) );
	}

	public static function section( $t ) {
		echo "\n{$t}\n";
	}

	public static function user( $role, $extra = array() ) {
		$login = 'amktest_' . wp_generate_password( 8, false, false );
		$id    = wp_insert_user(
			array_merge(
				array(
					'user_login' => $login,
					'user_email' => $login . '@example.test',
					'user_pass'  => wp_generate_password( 16 ),
					'role'       => $role,
				),
				$extra
			)
		);
		self::$users[] = $id;
		return $id;
	}

	public static function post( $args, $meta = array() ) {
		$id = wp_insert_post( array_merge( array( 'post_status' => 'publish' ), $args ) );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, $k, $v );
		}
		self::$posts[] = $id;
		return $id;
	}

	public static function settings( $values ) {
		$all = get_option( AMK_Settings::OPTION, array() );
		update_option( AMK_Settings::OPTION, array_merge( is_array( $all ) ? $all : array(), $values ) );
		$r = new ReflectionProperty( 'AMK_Settings', 'cache' );
		$r->setAccessible( true );
		$r->setValue( null, null );
	}

	public static function token_ok( $form ) {
		return AMK_Security::token( $form, time() - 10 );
	}
}

// Capture all mail instead of sending it.
add_filter(
	'pre_wp_mail',
	function ( $null, $atts ) {
		AMK_Test::$mail[] = $atts;
		return AMK_Test::$mail_ok;
	},
	10,
	2
);

$settings_backup = get_option( AMK_Settings::OPTION );
// Every feature switch ON for the older checks (restored at the end).
$features_backup = get_option( AMK_Features::OPTION );
delete_option( AMK_Features::OPTION );
$driver_backup   = AMK_Subscriptions::driver();

/**
 * Remove what the tests made and put the settings back. Called at the end and, if a check
 * stops the run part-way (a fatal error), on shutdown, so a broken run leaves nothing behind.
 */
function amk_test_cleanup() {
	static $done = false;
	if ( $done || ! AMK_Test::$backup ) {
		return;
	}
	$done = true;
	foreach ( array_unique( AMK_Test::$posts ) as $p ) {
		wp_delete_post( $p, true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( array_unique( AMK_Test::$users ) as $u ) {
		if ( $u && ! is_wp_error( $u ) ) {
			wp_delete_user( $u );
		}
	}
	update_option( AMK_Settings::OPTION, AMK_Test::$backup['settings'] );
	if ( false === AMK_Test::$backup['features'] ) {
		delete_option( AMK_Features::OPTION );
	} else {
		update_option( AMK_Features::OPTION, AMK_Test::$backup['features'] );
	}
}
AMK_Test::$backup = array(
	'settings' => $settings_backup,
	'features' => $features_backup,
);
register_shutdown_function( 'amk_test_cleanup' );
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Helpers' );
AMK_Test::eq( amk_phone_e164( '07515 533822' ), '+447515533822', 'UK mobile becomes E.164' );
AMK_Test::eq( amk_tel_href( '07515 533822' ), 'tel:+447515533822', 'tel: link uses +44' );
AMK_Test::eq( amk_csv_cell( '=HYPERLINK("x")' ), "'=HYPERLINK(\"x\")", 'CSV cell escapes formula (=)' );
AMK_Test::eq( amk_csv_cell( '+44 7515' ), "'+44 7515", 'CSV cell escapes formula (+)' );
AMK_Test::eq( amk_csv_cell( 'plain' ), 'plain', 'CSV cell leaves plain text alone' );
$csv = amk_build_csv( array( 'email' ), array( array( '@SUM(A1)' ) ) );
AMK_Test::ok( 0 === strpos( $csv, "\xEF\xBB\xBF" ), 'CSV starts with a UTF-8 BOM (Excel)' );
AMK_Test::ok( false !== strpos( $csv, "'@SUM(A1)" ), 'CSV export escapes @ formulas' );
$link = amk_resolve_link( 'amk:contact:discovery-call' );
AMK_Test::ok( false !== strpos( $link, 'enquiry=discovery-call' ) && false !== strpos( $link, '#enquiry-form' ), 'Contact token links to the pre-selected form' );
AMK_Test::ok( '#' !== amk_resolve_link( '' ) && '#' !== amk_resolve_link( '#' ), 'Empty links never become "#"' );
AMK_Test::eq( trim( amk_strip_placeholders( 'Hello [Add a short summary]' ) ), 'Hello', 'Bracketed editor notes are stripped for visitors' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Google Drive links' );
$fid = '1AbCdEfGhIjKlMnOpQrStUvWxYz012345';
foreach ( array(
	'https://drive.google.com/file/d/' . $fid . '/view?usp=sharing',
	'https://drive.google.com/file/d/' . $fid . '/preview',
	'https://drive.google.com/open?id=' . $fid,
	'https://drive.google.com/uc?id=' . $fid . '&export=download',
	'https://drive.google.com/u/1/file/d/' . $fid . '/view',
	$fid,
) as $in ) {
	$r = AMK_Video::parse_drive( $in );
	AMK_Test::eq( isset( $r['id'] ) ? $r['id'] : $r['error'], $fid, 'Drive id from ' . substr( $in, 0, 45 ) );
}
$r = AMK_Video::parse_drive( 'https://drive.google.com/drive/folders/' . $fid );
AMK_Test::eq( isset( $r['error'] ) ? $r['error'] : '', 'folder', 'Folder links are refused with a clear error' );
$r = AMK_Video::parse_drive( 'https://www.youtube.com/watch?v=abc' );
AMK_Test::eq( isset( $r['error'] ) ? $r['error'] : '', 'not_drive', 'Non-Drive links are refused' );

// 1.0.5: YouTube in every link format, and the provider detected from the link.
$yt = 'dQw4w9WgXcQ';
foreach ( array(
	'https://www.youtube.com/watch?v=' . $yt,
	'https://www.youtube.com/watch?feature=share&v=' . $yt . '&t=42s',
	'https://m.youtube.com/watch?v=' . $yt,
	'https://youtu.be/' . $yt . '?si=AbCdEf',
	'https://www.youtube.com/shorts/' . $yt,
	'https://youtube.com/shorts/' . $yt . '?feature=share',
	'https://www.youtube.com/embed/' . $yt . '?rel=0',
	'https://www.youtube-nocookie.com/embed/' . $yt,
	'https://www.youtube.com/live/' . $yt,
	'youtu.be/' . $yt,
	$yt,
) as $in ) {
	AMK_Test::eq( AMK_Video::parse_youtube( $in ), $yt, 'YouTube id from ' . $in );
}
AMK_Test::eq( AMK_Video::parse_youtube( 'https://www.youtube.com/watch?v=' . $yt . 'X' ), '', 'A 12-character "id" is refused' );
AMK_Test::eq( AMK_Video::parse_youtube( 'https://example.com/watch?v=' . $yt ), '', 'Other sites are refused' );
foreach ( array(
	'https://drive.google.com/file/d/' . $fid . '/view?usp=sharing' => 'drive',
	'https://docs.google.com/uc?export=download&id=' . $fid      => 'drive',
	'https://youtu.be/' . $yt                                    => 'youtube',
	'https://www.youtube.com/shorts/' . $yt                      => 'youtube',
	'www.youtube.com/watch?v=' . $yt                             => 'youtube',
	'https://vimeo.com/123456789'                                => 'vimeo',
	'https://iframe.mediadelivery.net/embed/1/0b5a2c3d-1111-2222-3333-444455556666' => 'bunny',
	$fid                                                         => '',
	'https://example.com/video.mp4'                              => '',
) as $in => $want ) {
	AMK_Test::eq( AMK_Video::detect( $in ), $want, 'Provider detected from ' . substr( $in, 0, 50 ) . ': "' . $want . '"' );
}
$vl_test = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'Detect test' ) );
AMK_Test::eq( AMK_Video::save( $vl_test, 'drive', 'https://youtu.be/' . $yt ), '', 'A YouTube link saved with "Google Drive" chosen is accepted' );
AMK_Test::eq( AMK_Video::provider( $vl_test ), 'youtube', '… and stored as YouTube (detected from the link)' );
AMK_Test::eq( AMK_Video::embed_url( $vl_test ), 'https://www.youtube-nocookie.com/embed/' . $yt . '?rel=0&modestbranding=1&playsinline=1', 'YouTube embed: youtube-nocookie.com with rel=0, modestbranding=1, playsinline=1' );
AMK_Test::eq( AMK_Video::save( $vl_test, 'youtube', 'https://drive.google.com/file/d/' . $fid . '/view' ), '', 'A Drive link saved with "YouTube" chosen is accepted' );
AMK_Test::eq( AMK_Video::provider( $vl_test ), 'drive', '… and stored as Google Drive' );
AMK_Test::eq( AMK_Video::save( $vl_test, 'youtube', $yt ), '', 'A bare id uses the chosen provider' );
AMK_Test::eq( AMK_Video::provider( $vl_test ), 'youtube', '… YouTube' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Access rules' );
$c_pub  = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'T public' ), array( '_amk_access' => 'public' ) );
$c_free = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'T free' ), array( '_amk_access' => 'free_account' ) );
$c_stu  = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'T students' ), array( '_amk_access' => 'students' ) );
$l_pub  = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'L pub' ), array( '_amk_course_id' => $c_pub ) );
$l_free = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'L free' ), array( '_amk_course_id' => $c_free ) );
$l_stu  = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'L stu' ), array( '_amk_course_id' => $c_stu ) );
$l_draft = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'L draft', 'post_status' => 'draft' ), array( '_amk_course_id' => $c_pub ) );

$u_free = AMK_Test::user( 'amk_free' );
$u_stu  = AMK_Test::user( 'amk_free' );
update_user_meta( $u_stu, 'amk_manual_enrolled', '1' );
update_user_meta( $u_stu, 'amk_manual_end', wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) );
AMK_Access::sync_user( $u_stu );
$u_par  = AMK_Test::user( 'amk_parent' );
AMK_Access::link_parent( $u_par, $u_stu );
$u_admin = AMK_Test::user( 'administrator' );

$matrix = array(
	array( 0, $l_pub, true ), array( 0, $l_free, false ), array( 0, $l_stu, false ),
	array( $u_free, $l_pub, true ), array( $u_free, $l_free, true ), array( $u_free, $l_stu, false ),
	array( $u_stu, $l_pub, true ), array( $u_stu, $l_free, true ), array( $u_stu, $l_stu, true ),
	array( $u_par, $l_stu, false ),
	array( $u_admin, $l_stu, true ),
	array( $u_stu, $l_draft, false ),
);
foreach ( $matrix as $m ) {
	$who = $m[0] ? implode( ',', get_userdata( $m[0] )->roles ) : 'visitor';
	AMK_Test::eq( amk_user_has_access( $m[0], $m[1] ), $m[2], "{$who} → " . get_the_title( $m[1] ) );
}
AMK_Test::ok( in_array( 'amk_student', get_userdata( $u_stu )->roles, true ), 'Manual enrolment gives the student role' );

// Lesson override inside a students-only (paid) course: "Login required" keeps the paid rule; only "No login needed" (free preview) opens it.
update_post_meta( $l_stu, '_amk_access', 'free_account' );
AMK_Test::eq( amk_user_has_access( $u_free, $l_stu ), false, 'Paid course: lesson "Login required" stays students-only' );
update_post_meta( $l_stu, '_amk_access', 'public' );
AMK_Test::eq( amk_user_has_access( 0, $l_stu ), true, 'Paid course: lesson "No login needed" is a free preview' );
delete_post_meta( $l_stu, '_amk_access' );

// Folders.
AMK_Test::eq( amk_user_has_access( $u_stu, array( 'type' => 'folder', 'owner' => $u_stu ) ), true, 'Student opens own folder' );
AMK_Test::eq( amk_user_has_access( $u_par, array( 'type' => 'folder', 'owner' => $u_stu ) ), true, 'Linked parent opens child folder' );
AMK_Test::eq( amk_user_has_access( $u_free, array( 'type' => 'folder', 'owner' => $u_stu ) ), false, 'Other user cannot open the folder' );
AMK_Test::eq( amk_user_has_access( 0, array( 'type' => 'folder', 'owner' => $u_stu ) ), false, 'Visitor cannot open the folder' );

// Manual enrolment end date.
update_user_meta( $u_stu, 'amk_manual_end', wp_date( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ) );
AMK_Test::eq( AMK_Access::is_student( $u_stu ), false, 'Past end date denies access at once' );
AMK_Access::sync_user( $u_stu );
$roles = get_userdata( $u_stu )->roles;
AMK_Test::ok( ! in_array( 'amk_student', $roles, true ) && in_array( 'amk_free', $roles, true ), 'Daily sync removes the student role and restores free' );
AMK_Test::eq( get_user_meta( $u_stu, 'amk_manual_enrolled', true ), '', 'Expired manual enrolment is unticked' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Progress and notes' );
AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'L pub 2', 'menu_order' => 2 ), array( '_amk_course_id' => $c_pub ) );
AMK_LMS::set_complete( $u_free, $l_pub, true );
AMK_Test::eq( AMK_LMS::percent( $u_free, $c_pub ), 50, 'One of two lessons complete = 50%' );
AMK_LMS::set_complete( $u_free, $l_pub, false );
AMK_Test::eq( AMK_LMS::percent( $u_free, $c_pub ), 0, 'Un-ticking a lesson lowers progress' );
AMK_LMS::save_note( $u_free, $l_pub, 'My <b>note</b>' );
AMK_Test::ok( false === strpos( AMK_LMS::get_note( $u_free, $l_pub ), '<b>' ), 'Notes are saved as plain text' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Stripe Billing driver' );
$secret  = 'whsec_test_' . wp_generate_password( 12, false );
$payload = '{"id":"evt_1"}';
$t       = time();
$sig     = 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.' . $payload, $secret );
AMK_Test::eq( AMK_Driver_Stripe_Billing::verify_signature( $payload, $sig, $secret ), true, 'Valid webhook signature accepted' );
AMK_Test::eq( AMK_Driver_Stripe_Billing::verify_signature( $payload . ' ', $sig, $secret ), false, 'Changed payload rejected' );
AMK_Test::eq( AMK_Driver_Stripe_Billing::verify_signature( $payload, $sig, 'whsec_other' ), false, 'Wrong secret rejected' );
$old = $t - 3600;
AMK_Test::eq( AMK_Driver_Stripe_Billing::verify_signature( $payload, 't=' . $old . ',v1=' . hash_hmac( 'sha256', $old . '.' . $payload, $secret ), $secret ), false, 'Replayed (old) webhook rejected' );

$drv = new AMK_Driver_Stripe_Billing();
AMK_Subscriptions::set_driver( $drv );
AMK_Test::settings( array( 'grace_days' => 0 ) );
$u_sub = AMK_Test::user( 'amk_free' );
$ev    = function ( $type, $obj ) use ( $u_sub ) {
	return array( 'type' => $type, 'data' => array( 'object' => array_merge( array( 'metadata' => array( 'amk_user_id' => $u_sub ) ), $obj ) ) );
};
$drv->handle_event( $ev( 'customer.subscription.created', array( 'id' => 'sub_1', 'customer' => 'cus_1', 'status' => 'active' ) ) );
AMK_Test::ok( in_array( 'amk_student', get_userdata( $u_sub )->roles, true ), 'Active subscription → student' );
$drv->handle_event( $ev( 'invoice.payment_failed', array() ) );
AMK_Test::ok( ! in_array( 'amk_student', get_userdata( $u_sub )->roles, true ), 'Failed payment (no grace) → access removed' );
$drv->handle_event( $ev( 'invoice.paid', array() ) );
AMK_Test::ok( in_array( 'amk_student', get_userdata( $u_sub )->roles, true ), 'Paid invoice → access back' );
AMK_Test::settings( array( 'grace_days' => 3 ) );
$drv->handle_event( $ev( 'invoice.payment_failed', array() ) );
AMK_Test::ok( in_array( 'amk_student', get_userdata( $u_sub )->roles, true ), 'Failed payment inside grace period keeps access' );
AMK_Test::settings( array( 'grace_days' => 0 ) );
$drv->handle_event( $ev( 'customer.subscription.deleted', array( 'id' => 'sub_1', 'status' => 'canceled' ) ) );
AMK_Test::ok( ! in_array( 'amk_student', get_userdata( $u_sub )->roles, true ), 'Cancelled subscription → access removed' );
AMK_Test::eq( AMK_Driver_Stripe_Billing::map_status( 'trialing' ), 'active', 'Trialing counts as active' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'WP Swings subscriptions driver' );
if ( class_exists( 'WPS_Subscription' ) && class_exists( 'AMK_Driver_WPS' ) ) {
	$wps = new AMK_Driver_WPS();
	AMK_Subscriptions::set_driver( $wps );
	$mp = AMK_Subscriptions::membership_product_id();
	AMK_Test::ok( $mp > 0 && AMK_Subscriptions::product_grants_access( $mp ), 'Membership product grants student access' );
	$u_w = AMK_Test::user( 'amk_free' );
	$s   = new WPS_Subscription();
	$s->set_customer_id( $u_w );
	$s->save();
	$sid = $s->get_id();
	wps_sfw_update_meta_data( $sid, 'wps_customer_id', $u_w );
	wps_sfw_update_meta_data( $sid, 'product_id', $mp );
	wps_sfw_update_meta_data( $sid, 'wps_subscription_status', 'active' );
	AMK_Access::sync_user( $u_w );
	AMK_Test::eq( $wps->user_status( $u_w ), 'active', 'Reads the WPS subscription status' );
	AMK_Test::ok( in_array( 'amk_student', get_userdata( $u_w )->roles, true ), 'Active WPS subscription → student' );
	wps_sfw_update_meta_data( $sid, 'wps_subscription_status', 'cancelled' );
	AMK_Access::sync_user( $u_w );
	AMK_Test::ok( ! in_array( 'amk_student', get_userdata( $u_w )->roles, true ), 'Cancelled WPS subscription → access removed' );
	wps_sfw_update_meta_data( $sid, 'product_id', 999999 );
	wps_sfw_update_meta_data( $sid, 'wps_subscription_status', 'active' );
	AMK_Test::eq( $wps->user_status( $u_w ), 'none', 'Subscription to another product grants nothing' );
	$s = new WPS_Subscription( $sid );
	$s->delete( true );
} else {
	echo "  (skipped: WP Swings Subscriptions not active)\n";
}
AMK_Subscriptions::set_driver( $driver_backup );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Checkout payment methods' );
$gws = array_fill_keys( array( 'stripe', 'stripe_klarna', 'stripe_ideal', 'ppcp-gateway', 'wps_paypal', 'bacs', 'cod', 'cheque' ), true );
AMK_Test::eq( array_keys( AMK_Woo::apply_gateway_rules( $gws, false ) ), array( 'stripe', 'stripe_klarna', 'stripe_ideal', 'ppcp-gateway' ), 'One-off basket: Stripe (+Klarna) and PayPal only' );
$sub_gw = array_keys( AMK_Woo::apply_gateway_rules( $gws, true ) );
AMK_Test::ok( in_array( 'stripe', $sub_gw, true ) && ! in_array( 'stripe_klarna', $sub_gw, true ) && ! in_array( 'bacs', $sub_gw, true ), 'Membership basket: no Klarna, no offline methods' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Form protection' );
AMK_Test::eq( AMK_Security::verify_token( 'enquiry', AMK_Security::token( 'enquiry' ) ), 'too_fast', 'Instant submit is refused (too fast)' );
AMK_Test::eq( AMK_Security::verify_token( 'enquiry', AMK_Test::token_ok( 'enquiry' ) ), true, 'Normal token accepted' );
AMK_Test::eq( AMK_Security::verify_token( 'newsletter', AMK_Test::token_ok( 'enquiry' ) ), 'forged', 'Token for another form refused' );
AMK_Test::eq( AMK_Security::verify_token( 'enquiry', AMK_Security::token( 'enquiry', time() - 2 * DAY_IN_SECONDS ) ), 'expired', 'Old token refused' );
AMK_Test::eq( AMK_Security::verify_token( 'enquiry', 'abc' ), 'forged', 'Junk token refused' );

AMK_Test::settings( array( 'enquiry_recipients' => 'tutor@example.test', 'email' => 'public@example.test', 'autoreply_on' => '' ) );
$good = array(
	'amk_form'  => 'enquiry',
	'amk_token' => AMK_Test::token_ok( 'enquiry' ),
	'name'      => 'Test Parent',
	'email'     => 'parent@example.test',
	'phone'     => '07515 533822',
	'method'    => 'email',
	'topic'     => 'discovery-call',
	'message'   => 'Hello, a test message.',
	'consent'   => '1',
);
$before = (int) wp_count_posts( 'amk_enquiry' )->private;
$hp     = AMK_Forms::process_enquiry( array_merge( $good, array( AMK_Security::HONEYPOT => 'bot' ) ) );
AMK_Test::ok( $hp['ok'] && ! empty( $hp['spam'] ), 'Honeypot: bot sees "sent" but nothing happens' );
AMK_Test::eq( (int) wp_count_posts( 'amk_enquiry' )->private, $before, 'Honeypot submission is not saved' );

$bad = AMK_Forms::process_enquiry( array_merge( $good, array( 'email' => 'nope', 'consent' => '' ) ) );
AMK_Test::ok( ! $bad['ok'] && isset( $bad['errors']['email'], $bad['errors']['consent'] ), 'Invalid email and missing consent are reported per field' );

AMK_Test::$mail = array();
$res = AMK_Forms::process_enquiry( $good );
AMK_Test::ok( $res['ok'] && 'sent' === $res['code'], 'Valid enquiry is sent' );
$to = AMK_Test::$mail ? (array) AMK_Test::$mail[0]['to'] : array();
AMK_Test::eq( $to, array( 'tutor@example.test' ), 'Enquiry goes to the saved recipient' );
AMK_Test::ok( ! in_array( get_option( 'admin_email' ), $to, true ), 'Enquiry never goes to the WordPress admin email' );
if ( ! empty( $res['id'] ) ) {
	AMK_Test::$posts[] = (int) $res['id'];
	AMK_Test::eq( get_post_meta( $res['id'], '_amk_status', true ), 'new', 'Saved enquiry starts as "New"' );
	AMK_Test::eq( get_post_status( $res['id'] ), 'private', 'Enquiry is stored privately' );
}

AMK_Test::$mail_ok = false;
$fail = AMK_Forms::process_enquiry( array_merge( $good, array( 'amk_token' => AMK_Test::token_ok( 'enquiry' ) ) ) );
AMK_Test::ok( ! $fail['ok'] && 'mail_failed' === $fail['code'] && ! empty( $fail['saved'] ), 'Mail failure is reported honestly (and the enquiry is still saved)' );
foreach ( get_posts( array( 'post_type' => 'amk_enquiry', 'post_status' => 'any', 'numberposts' => 1, 'orderby' => 'ID', 'order' => 'DESC', 'fields' => 'ids' ) ) as $kept ) {
	if ( empty( $res['id'] ) || $kept > (int) $res['id'] ) {
		AMK_Test::$posts[] = $kept; // The enquiry kept after the mail failure.
	}
}
AMK_Test::$mail_ok = true;

AMK_Test::settings( array( 'enquiry_recipients' => '', 'email' => '' ) );
AMK_Test::eq( AMK_Emails::default_recipients(), array(), 'No recipients set → none (never the admin email)' );

// Rate limit: the IP has used 3 of 5 enquiries (honeypot does not count, invalid does).
$hits = 0;
for ( $i = 0; $i < 6; $i++ ) {
	$r = AMK_Forms::process_enquiry( array_merge( $good, array( 'amk_token' => AMK_Test::token_ok( 'enquiry' ), 'consent' => '' ) ) );
	if ( 'rate' === $r['code'] ) {
		++$hits;
	}
}
AMK_Test::ok( $hits > 0, 'Rate limit stops repeated submissions from one IP' );
AMK_Security::rate_clear( 'form_enquiry' );

// Newsletter.
$mail = 'nl-' . wp_generate_password( 6, false, false ) . '@example.test';
$n1   = AMK_Forms::process_newsletter( array( 'amk_form' => 'newsletter', 'amk_token' => AMK_Test::token_ok( 'newsletter' ), 'email' => $mail ) );
$n2   = AMK_Forms::process_newsletter( array( 'amk_form' => 'newsletter', 'amk_token' => AMK_Test::token_ok( 'newsletter' ), 'email' => strtoupper( $mail ) ) );
AMK_Test::eq( array( $n1['code'], $n2['code'] ), array( 'subscribed', 'exists' ), 'Newsletter: subscribe once, then "already subscribed"' );
$sid = AMK_Submissions::find_subscriber( $mail );
if ( $sid ) {
	AMK_Test::$posts[] = $sid;
	AMK_Test::ok( '' !== get_post_meta( $sid, '_amk_consent', true ), 'Consent wording is saved with the subscriber' );
}

// Review → pending only.
$rv = AMK_Forms::process_review( array( 'amk_form' => 'review', 'amk_token' => AMK_Test::token_ok( 'review' ), 'name' => 'Sam', 'review' => 'Really helpful classes, thank you.', 'consent' => '1' ) );
if ( ! empty( $rv['ok'] ) ) {
	$pend = get_posts( array( 'post_type' => 'amk_testimonial', 'post_status' => 'pending', 'title' => 'Sam', 'fields' => 'ids', 'posts_per_page' => 1 ) );
	AMK_Test::ok( (bool) $pend, 'Review is saved as Pending (never published automatically)' );
	AMK_Test::$posts = array_merge( AMK_Test::$posts, $pend );
} else {
	AMK_Test::ok( false, 'Review form accepted' );
}

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Private post types' );
foreach ( array( 'amk_enquiry', 'amk_subscriber', 'amk_testimonial' ) as $pt ) {
	$o = get_post_type_object( $pt );
	AMK_Test::ok( $o && ! $o->public && ! $o->show_in_rest && ! $o->publicly_queryable, "{$pt} is private (no front end, no REST)" );
}
foreach ( array( 'amk_enquiry', 'amk_subscriber' ) as $pt ) {
	AMK_Test::eq( get_post_type_object( $pt )->cap->create_posts, 'do_not_allow', "{$pt} cannot be created by hand" );
}
$rest = rest_get_server()->get_routes();
AMK_Test::ok( ! isset( $rest['/wp/v2/amk_enquiry'] ) && ! isset( $rest['/wp/v2/amk_subscriber'] ), 'No REST routes for personal data' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Registration and log in' );
AMK_Security::rate_clear( 'register' );
$email = 'stu-' . wp_generate_password( 6, false, false ) . '@example.test';
$r1    = AMK_Auth::register( array( 'name' => 'Kid Test', 'email' => $email, 'password' => 'longpassword', 'account_type' => 'student', 'year' => 'Year 11', 'terms' => '1' ) );
AMK_Test::ok( ! $r1['ok'] && isset( $r1['errors']['parent_email'], $r1['errors']['parent_consent'] ), 'Student must give a parent email and confirm consent' );
$r2 = AMK_Auth::register( array( 'name' => 'Kid Test', 'email' => $email, 'password' => 'longpassword', 'account_type' => 'student', 'year' => 'Year 11', 'parent_email' => $email, 'parent_consent' => '1', 'terms' => '1' ) );
AMK_Test::ok( ! $r2['ok'] && isset( $r2['errors']['parent_email'] ), 'Parent email cannot be the student\'s own' );
$pmail = 'par-' . wp_generate_password( 6, false, false ) . '@example.test';
$r3    = AMK_Auth::register( array( 'name' => 'Kid Test', 'email' => $email, 'password' => 'longpassword', 'account_type' => 'student', 'year' => 'Year 11', 'parent_email' => $pmail, 'parent_consent' => '1', 'terms' => '1' ) );
AMK_Test::ok( $r3['ok'], 'Student account created' );
if ( $r3['ok'] ) {
	AMK_Test::$users[] = $r3['user_id'];
	$consent = get_user_meta( $r3['user_id'], 'amk_parent_consent', true );
	AMK_Test::ok( is_array( $consent ) && ! empty( $consent['wording'] ) && ! empty( $consent['date'] ), 'Parent consent wording + date are stored' );
	AMK_Test::ok( in_array( 'amk_free', get_userdata( $r3['user_id'] )->roles, true ), 'New student starts with a free account' );
	$r4 = AMK_Auth::register( array( 'name' => 'Parent Test', 'email' => $pmail, 'password' => 'longpassword', 'account_type' => 'parent', 'terms' => '1' ) );
	if ( $r4['ok'] ) {
		AMK_Test::$users[] = $r4['user_id'];
		AMK_Test::ok( in_array( (int) $r3['user_id'], AMK_Access::children_of( $r4['user_id'] ), true ), 'Parent account links to the child automatically' );
	}
	$r5 = AMK_Auth::register( array( 'name' => 'Again', 'email' => $email, 'password' => 'longpassword', 'account_type' => 'parent', 'terms' => '1' ) );
	AMK_Test::eq( $r5['code'], 'exists', 'Duplicate email → "already has an account" (no other detail)' );
}
AMK_Security::rate_clear( 'register' );
for ( $i = 0; $i < AMK_Auth::MAX_FAILS; $i++ ) {
	AMK_Security::rate_hit( 'login', AMK_Auth::FAIL_WINDOW, 'someone' );
}
AMK_Test::eq( AMK_Security::rate_ok( 'login', AMK_Auth::MAX_FAILS, AMK_Auth::FAIL_WINDOW, 'someone', false ), false, 'Login locks after 5 failures' );
AMK_Security::rate_clear( 'login', 'someone' );
AMK_Test::eq( AMK_Security::rate_ok( 'login', AMK_Auth::MAX_FAILS, AMK_Auth::FAIL_WINDOW, 'someone', false ), true, 'Lock clears after a successful log in' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Uploads' );
$tmp = wp_tempnam( 'amk' );
file_put_contents( $tmp, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>' ); // phpcs:ignore
$e = AMK_Folders::add_file( $u_free, $u_free, $tmp, 'drawing.svg', filesize( $tmp ), false );
AMK_Test::ok( is_wp_error( $e ), 'SVG upload refused' );
file_put_contents( $tmp, '<?php echo 1;' ); // phpcs:ignore
$e = AMK_Folders::add_file( $u_free, $u_free, $tmp, 'essay.pdf', filesize( $tmp ), false );
AMK_Test::ok( is_wp_error( $e ), 'PHP file renamed to .pdf refused (content check)' );
@unlink( $tmp ); // phpcs:ignore
$base = AMK_Storage::base_dir();
AMK_Storage::student_dir( $u_free );
AMK_Test::ok( false === strpos( $base, ABSPATH ) || ( file_exists( $base . '.htaccess' ) && file_exists( $base . 'index.php' ) ), 'Private files are outside the web root or behind deny rules' );

/* ------------------------------------------------------------------ */
// Helpers for code that ends with wp_die() or a redirect.
final class AMK_Test_Stop extends Exception {}
function amk_test_run( $fn ) {
	$die   = function () {
		return function ( $msg ) {
			throw new AMK_Test_Stop( 'die:' . ( is_wp_error( $msg ) ? $msg->get_error_message() : (string) $msg ) );
		};
	};
	$redir = function ( $loc ) {
		throw new AMK_Test_Stop( 'redirect:' . $loc );
	};
	add_filter( 'wp_die_handler', $die, PHP_INT_MAX );
	add_filter( 'wp_redirect', $redir, 0 );
	try {
		$fn();
		$r = 'returned';
	} catch ( AMK_Test_Stop $e ) {
		$r = $e->getMessage();
	}
	remove_filter( 'wp_die_handler', $die, PHP_INT_MAX );
	remove_filter( 'wp_redirect', $redir, 0 );
	return $r;
}
function amk_test_as( $uid ) {
	wp_set_current_user( $uid );
}
function amk_test_dashboard( $get = array() ) {
	$saved = $_GET;
	$_GET  = $get;
	$GLOBALS['post'] = get_post( amk_page_id( 'dashboard' ) );
	$html  = AMK_Hub::dashboard();
	$_GET  = $saved;
	return $html;
}
function amk_test_pdf( $label ) {
	$tmp = wp_tempnam( 'amk' );
	file_put_contents( $tmp, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj\n<< /Type /Catalog >>\nendobj\n% {$label}\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n" ); // phpcs:ignore
	return $tmp;
}
function amk_test_mail_to( $email, $subject_part ) {
	foreach ( AMK_Test::$mail as $m ) {
		$to = is_array( $m['to'] ) ? $m['to'] : array_map( 'trim', explode( ',', (string) $m['to'] ) );
		if ( in_array( $email, $to, true ) && false !== stripos( (string) $m['subject'], $subject_part ) ) {
			return true;
		}
	}
	return false;
}
$admin_id = get_current_user_id();
AMK_Test::settings(
	array(
		'notify_admin_upload'     => '1',
		'notify_student_feedback' => '1',
		'notify_parent_feedback'  => '1',
		'notify_student_upload'   => '1',
		'notify_parent_consent'   => '1',
		'email'                   => 'tutor@example.test',
		'enquiry_recipients'      => '',
	)
);
// A fresh enrolled student with a linked parent, used below.
$st = AMK_Test::user( 'amk_free', array( 'first_name' => 'Sam', 'display_name' => 'Sam Student' ) );
update_user_meta( $st, 'amk_manual_enrolled', '1' );
update_user_meta( $st, 'amk_manual_end', wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) );
AMK_Access::sync_user( $st );
$pa = AMK_Test::user( 'amk_parent', array( 'display_name' => 'Pat Parent' ) );
AMK_Access::link_parent( $pa, $st );
$other = AMK_Test::user( 'amk_free' );
update_user_meta( $other, 'amk_manual_enrolled', '1' );
update_user_meta( $other, 'amk_manual_end', wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) );
AMK_Access::sync_user( $other );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Under-18 sign-up: parent email, consent and confirmation email' );
AMK_Security::rate_clear( 'register' );
AMK_Test::$mail = array();
$kid_mail = 'kid-' . wp_generate_password( 6, false, false ) . '@example.test';
$par_mail = 'mum-' . wp_generate_password( 6, false, false ) . '@example.test';
$rk       = AMK_Auth::register( array( 'name' => 'Kid Two', 'email' => $kid_mail, 'password' => 'longpassword', 'account_type' => 'student', 'year' => 'Year 10', 'parent_email' => $par_mail, 'parent_consent' => '1', 'terms' => '1' ) );
AMK_Test::ok( $rk['ok'], 'Student signs up with a parent email and consent' );
if ( $rk['ok'] ) {
	AMK_Test::$users[] = $rk['user_id'];
	AMK_Test::ok( amk_test_mail_to( $par_mail, 'created an account' ), 'Parent gets a confirmation email' );
	AMK_Test::ok( 1 === preg_match( '/^\d{4}-\d\d-\d\dT/', (string) get_user_meta( $rk['user_id'], 'amk_parent_notified', true ) ), 'Time the parent was emailed is recorded' );
	AMK_Test::eq( get_user_meta( $rk['user_id'], 'amk_parent_email', true ), strtolower( $par_mail ), 'Parent email is stored on the student' );
}
AMK_Security::rate_clear( 'register' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Parent link: progress and folder, read only' );
AMK_LMS::set_complete( $st, $l_stu, true );
$ftmp = amk_test_pdf( 'parent' );
$fid1 = AMK_Folders::add_file( $st, $st, $ftmp, 'sam-essay.pdf', filesize( $ftmp ) );
AMK_Test::ok( is_int( $fid1 ) && $fid1 > 0, 'Student file saved for the parent checks' );
$otmp  = amk_test_pdf( 'other' );
$ofid  = AMK_Folders::add_file( $other, $other, $otmp, 'other-private.pdf', filesize( $otmp ) );
amk_test_as( $pa );
$dash = amk_test_dashboard();
AMK_Test::ok( false !== strpos( $dash, 'Parent account' ), 'Parent dashboard says "Parent account"' );
AMK_Test::ok( false !== strpos( $dash, esc_html( get_the_title( $c_stu ) ) ) && 1 === preg_match( '/\\d+ of \\d+ lessons/', $dash ), 'Parent sees the child\'s course progress ("x of y lessons")' );
AMK_Test::ok( false !== strpos( $dash, 'view=folder' ), 'Parent gets a link to the child\'s folder' );
$fold = amk_test_dashboard( array( 'view' => 'folder', 'student' => (string) $st ) );
AMK_Test::ok( false !== strpos( $fold, 'sam-essay.pdf' ), 'Parent sees the child\'s files' );
AMK_Test::ok( false !== strpos( $fold, 'You are viewing your child' ) && false === strpos( $fold, 'amk_folder_upload' ) && false === stripos( $fold, 'type="file"' ), 'Child\'s folder is read only for the parent: no upload form' );
$fold2 = amk_test_dashboard( array( 'view' => 'folder', 'student' => (string) $other ) );
AMK_Test::ok( false === strpos( $fold2, 'other-private.pdf' ), 'Parent cannot open a folder of a student who is not theirs' );
$_POST = $_REQUEST = array( 'nonce' => wp_create_nonce( 'amk_folder' ) );
$_FILES = array( 'files' => array( 'name' => array( 'x.pdf' ), 'type' => array( 'application/pdf' ), 'tmp_name' => array( $ftmp ), 'error' => array( 0 ), 'size' => array( 10 ) ) );
$r = amk_test_run( array( 'AMK_Folders', 'handle_upload' ) );
AMK_Test::ok( false !== strpos( $r, 'Parent accounts can view folders but not upload' ), 'Parent upload is refused by the server' );
$_POST = $_REQUEST = $_FILES = array();
amk_test_as( $other );
$_GET = array( 'amk_file' => (string) $fid1, '_wpnonce' => wp_create_nonce( 'amk_file_' . $fid1 ) );
$r    = amk_test_run( array( 'AMK_Folders', 'serve' ) );
$_GET = array();
AMK_Test::ok( 0 === strpos( $r, 'die:' ), 'Another student cannot download the file (403)' );
amk_test_as( $admin_id );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'AMK Students → Student folders: upload, feedback, status, emails' );
AMK_Test::$mail = array();
$ftmp2 = amk_test_pdf( 'upload' );
$fid2  = AMK_Folders::add_file( $st, $st, $ftmp2, 'homework.pdf', filesize( $ftmp2 ) );
$row   = AMK_Folders::get( $fid2 );
AMK_Test::eq( $row ? $row->status : '', 'awaiting', 'Student upload starts as "Awaiting review"' );
AMK_Test::ok( amk_test_mail_to( 'tutor@example.test', 'New upload from' ), 'Tutor is emailed about the upload' );
AMK_Test::ok( AMK_Folders::count_awaiting() >= 1, 'Overview counts uploads awaiting review' );
$_GET = array( 'page' => 'amk-folders', 'student' => (string) $st );
ob_start();
AMK_Folders::render_admin();
$screen = ob_get_clean();
$_GET   = array();
AMK_Test::ok( false !== strpos( $screen, 'homework.pdf' ) && false !== strpos( $screen, 'name="status"' ) && false !== strpos( $screen, 'name="feedback"' ), 'Admin screen lists the file with feedback and status fields' );
AMK_Test::ok( false !== strpos( $screen, 'name="op" value="upload"' ), 'Admin screen has an upload form' );
AMK_Test::$mail = array();
AMK_Folders::save_feedback( $fid2, 'Strong opening. Add one more quotation.', 'awaiting' );
$row = AMK_Folders::get( $fid2 );
AMK_Test::eq( $row->status, 'feedback', 'Saving feedback sets "Feedback added"' );
AMK_Test::ok( amk_test_mail_to( get_userdata( $st )->user_email, 'New feedback' ), 'Student is emailed about feedback' );
AMK_Test::ok( amk_test_mail_to( get_userdata( $pa )->user_email, 'New feedback' ), 'Linked parent is emailed about feedback' );
AMK_Test::$mail = array();
AMK_Folders::save_feedback( $fid2, 'Strong opening. Add one more quotation.', 'awaiting' );
AMK_Test::eq( AMK_Folders::get( $fid2 )->status, 'awaiting', 'Status can be changed on its own' );
AMK_Test::eq( count( AMK_Test::$mail ), 0, 'Changing only the status sends no email' );
$ftmp3 = amk_test_pdf( 'tutor' );
$fid3  = AMK_Folders::add_file( $st, $admin_id, $ftmp3, 'worksheet.pdf', filesize( $ftmp3 ), true );
AMK_Test::eq( AMK_Folders::get( $fid3 )->status, 'new', 'Tutor upload is marked "New"' );
AMK_Test::ok( amk_test_mail_to( get_userdata( $st )->user_email, 'added a file to your folder' ), 'Student is emailed when the tutor adds a file' );
amk_test_as( $st );
$sd = amk_test_dashboard();
AMK_Test::ok( false !== strpos( $sd, 'Strong opening' ), 'Student dashboard shows the latest feedback' );
$_POST = $_REQUEST = array( 'action' => 'amk_admin_folder', 'op' => 'delete', 'student' => (string) $st, 'file' => (string) $fid3 );
$r     = amk_test_run( array( 'AMK_Folders', 'handle_admin' ) );
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && AMK_Folders::get( $fid3 ), 'Student cannot use the admin folder action' );
amk_test_as( $admin_id );
$r = amk_test_run( array( 'AMK_Folders', 'handle_admin' ) );
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && AMK_Folders::get( $fid3 ), 'Admin action without a nonce is refused' );
$_POST = $_REQUEST = array();

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Lesson player' );
$vid = '1ZyXwVuTsRqPoNmLkJiHgFeDcBa98765';
AMK_Test::eq( AMK_Video::save( $l_stu, 'drive', 'https://drive.google.com/file/d/' . $vid . '/view?usp=sharing' ), '', 'Drive share link is accepted' );
AMK_Test::eq( AMK_Video::embed_url( $l_stu ), 'https://drive.google.com/file/d/' . $vid . '/preview', 'Drive link becomes /preview by itself' );
$player = function ( $uid ) use ( $l_stu ) {
	amk_test_as( $uid );
	$GLOBALS['post'] = get_post( $l_stu );
	return AMK_Hub::lesson_player( $l_stu );
};
$h = $player( $st );
AMK_Test::ok( false !== strpos( $h, '<iframe' ) && false !== strpos( $h, $vid . '/preview' ), 'Enrolled student gets the video' );
AMK_Test::ok( false !== strpos( $h, 'amk-player__shield' ), 'Cover over Drive\'s pop-out button is in place' );
// 1.0.5: the player box and iframe sizing survive themes and speed plugins (inline too), right attributes.
AMK_Test::ok( (bool) preg_match( '#<div class="amk-player amk-player--drive amk-player--shield-desktop" data-amk-player data-amk-title="[^"]*" style="[^"]*aspect-ratio:16/9#', $h ), 'Player box: 16:9, sizing written on the element' );
// 1.0.6: Drive gets its address from amk.js only once the box has its real width; never lazy-loaded.
AMK_Test::ok( (bool) preg_match( '#<iframe data-src="https://drive\.google\.com/file/d/' . $vid . '/preview" class="amk-player__frame skip-lazy no-lazyload" [^>]*data-amk-frame></iframe>#', $h ), 'Drive: the address is in data-src, for amk.js to set once the box has its width' );
AMK_Test::ok( ! preg_match( '#<iframe(?![^>]*data-src)[^>]*data-amk-frame#', $h ) && 1 === preg_match_all( '#<iframe src="#', $h ), 'Drive: the main iframe has no src; only the <noscript> copy does' );
AMK_Test::ok( (bool) preg_match( '#<noscript><iframe src="https://drive\.google\.com/file/d/' . $vid . '/preview" class="amk-player__frame skip-lazy no-lazyload"[^>]*></iframe></noscript>#', $h ), 'Without JavaScript the <noscript> player loads straight away' );
AMK_Test::ok( 2 === preg_match_all( '#<iframe [^>]*style="position:absolute;inset:0;top:0;left:0;width:100%;height:100%;border:0#', $h ), 'Iframe fills the box (absolute, inset 0, 100% × 100%, no border), written on the element' );
AMK_Test::ok( false !== strpos( $h, 'style="position:relative;display:block;width:100%;height:auto;aspect-ratio:16/9;overflow:hidden;background:#000"' ), 'Player box: 16:9 written on the element' );
AMK_Test::ok( false !== strpos( $h, 'allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" data-no-lazy="1" data-skip-lazy="1"' ), 'Iframe: allow autoplay/fullscreen/picture-in-picture/encrypted-media, allowfullscreen, referrer policy, data-no-lazy, data-skip-lazy' );
AMK_Test::ok( false === stripos( $h, 'loading=' ) && false === strpos( $h, 'data-lazy' ) && false === strpos( $h, ' lazyload' ), 'Main player is never lazy-loaded (no loading attribute, no lazy-load markers)' );
AMK_Test::ok( ! preg_match( '#<iframe[^>]* (width|height)="#', $h ), 'Iframe has no width/height attributes' );
AMK_Test::ok( false !== strpos( $h, '<span class="amk-player__shield" aria-hidden="true" style="display:none"></span>' ), 'Pop-out cover is hidden unless the stylesheet shows it' );
AMK_Test::ok( false === strpos( $h, 'amk-player__bg' ), 'No poster or tint layer over a playing video' );
AMK_Test::settings( array( 'drive_popout' => 'off' ) );
$h = $player( $st );
AMK_Test::ok( false === strpos( $h, 'amk-player__shield' ) && false !== strpos( $h, '<iframe' ), 'Setting "Never": no cover at all' );
AMK_Test::settings( array( 'drive_popout' => 'all' ) );
$h = $player( $st );
AMK_Test::ok( false !== strpos( $h, 'amk-player--shield-all' ), 'Setting "On all devices": cover class for every screen' );
AMK_Test::settings( array( 'drive_popout' => 'desktop', 'custom_player' => 'off' ) );
AMK_Video::save( $l_stu, 'youtube', 'https://youtu.be/aqz-KE-bpKQ' );
$h = $player( $st );
AMK_Test::ok( (bool) preg_match( '#<iframe src="https://www\.youtube-nocookie\.com/embed/aqz-KE-bpKQ\?rel=0&(amp;|\#038;)modestbranding=1&(amp;|\#038;)playsinline=1" class="amk-player__frame skip-lazy no-lazyload"[^>]*data-no-lazy="1" data-skip-lazy="1" style="position:absolute;inset:0;#', $h ) && false === strpos( $h, 'data-src' ) && false === strpos( $h, 'noscript' ), 'YouTube: src straight away (it resizes itself), not lazy, skip-lazy markers' );
AMK_Test::settings( array( 'custom_player' => 'on' ) );
AMK_Video::save( $l_stu, 'drive', 'https://drive.google.com/file/d/' . $vid . '/view?usp=sharing' );
$js = file_get_contents( AMK_DIR . 'assets/js/amk.js' );
AMK_Test::ok( false !== strpos( $js, "frame.setAttribute( 'src', url )" ) && false !== strpos( $js, 'var DRIVE_MIN_H = 300;' ) && false !== strpos( $js, 'var RELOAD_PX = 80;' ) && false !== strpos( $js, "new window.ResizeObserver( queue ).observe( box )" ), 'amk.js: sets the Drive address after the width check, fits Drive\'s 300 px minimum, reloads after an 80 px change' );
$css = file_get_contents( AMK_DIR . 'assets/css/amk.css' );
AMK_Test::ok( (bool) preg_match( '#\.amk \.amk-player__shield \{[^}]*width: 56px; height: 56px;[^}]*background: transparent#', $css ), 'Stylesheet: the cover is 56 × 56 px and transparent' );
AMK_Test::ok( false !== strpos( $css, '@media (hover: hover) and (pointer: fine) { .amk .amk-player--shield-desktop .amk-player__shield { display: block !important; } }' ), 'Stylesheet: "computers only" shows the cover only with a mouse' );
AMK_Test::ok( false !== strpos( $css, '@supports not (aspect-ratio: 16 / 9)' ) && false !== strpos( $css, 'padding-top: 56.25%' ), 'Stylesheet: padding-top fallback for old browsers' );
foreach ( array( 'visitor' => 0, 'free account' => $u_free, 'parent' => $pa ) as $who => $uid ) {
	$h = $player( $uid );
	AMK_Test::ok( false !== strpos( $h, 'amk-player--locked' ) && false === strpos( $h, $vid ) && false === strpos( $h, '<iframe' ), "Locked for {$who}: no video address in the HTML" );
}
amk_test_as( $admin_id );
$routes = array_keys( rest_get_server()->get_routes() );
AMK_Test::ok( ! preg_grep( '#/amk_lesson|/amk_course#', $routes ), 'Lessons and courses have no REST routes' );
AMK_Test::ok( is_protected_meta( '_amk_video', 'post' ), 'Video address is protected post meta' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'AMK player 1.0.7: Drive custom player (API key), YouTube in Plyr, fallback log, checks' );
$pk_key  = 'AIzaTestKey_0123456789-abcdefghijklmnop';
$pk_rkey = '0-AbCdEf123_xyz';
$amp     = '(?:&|&amp;|&\#038;)';
AMK_Test::settings( array( 'custom_player' => 'on', 'drive_api_key' => '' ) );
do_action( 'wp_enqueue_scripts' ); // Register the front-end scripts, as on a real page.
AMK_Test::eq( AMK_Settings::defaults()['custom_player'], 'on', 'AMK player is on by default' );
AMK_Test::eq( AMK_Settings::defaults()['drive_api_key'], '', 'No API key by default' );
AMK_Video::save( $l_stu, 'drive', 'https://drive.google.com/file/d/' . $vid . '/view?usp=sharing&resourcekey=' . $pk_rkey );
AMK_Test::eq( get_post_meta( $l_stu, '_amk_video_rkey', true ), $pk_rkey, 'Resource key read from the Drive link and saved' );
AMK_Test::ok( false !== strpos( AMK_Video::embed_url( $l_stu ), '/preview?resourcekey=' . $pk_rkey ), 'Drive iframe address carries the resource key' );
$h = $player( $st );
AMK_Test::ok( false === strpos( $h, 'googleapis' ) && false === strpos( $h, '<video' ) && false !== strpos( $h, 'data-amk-frame' ), 'No API key: the Drive iframe player as before' );

AMK_Test::settings( array( 'drive_api_key' => $pk_key ) );
$h = $player( $st );
AMK_Test::ok( false !== strpos( $h, 'amk-player--custom' ) && false !== strpos( $h, 'data-amk-custom="drive"' ), 'API key set: Drive lessons get the AMK player' );
AMK_Test::ok( (bool) preg_match( '#<video class="amk-player__video" src="https://www\.googleapis\.com/drive/v3/files/' . $vid . '\?alt=media' . $amp . 'key=' . preg_quote( $pk_key, '#' ) . $amp . 'supportsAllDrives=true' . $amp . 'resourceKey=' . preg_quote( $pk_rkey, '#' ) . '"#', $h ), 'Video src = Drive API files/ID?alt=media&key=…&resourceKey=…' );
AMK_Test::ok( (bool) preg_match( '#poster="https://drive\.google\.com/thumbnail\?id=' . $vid . $amp . 'sz=w1280' . $amp . 'resourcekey=' . preg_quote( $pk_rkey, '#' ) . '"#', $h ), 'Poster = Drive thumbnail (with resource key)' );
AMK_Test::ok( (bool) preg_match( '#<video [^>]*preload="metadata" playsinline webkit-playsinline controls controlslist="nodownload"#', $h ), 'Video: preload metadata, playsinline, controlslist="nodownload"' );
AMK_Test::ok( (bool) preg_match( '#<template data-amk-fallback><iframe data-src="https://drive\.google\.com/file/d/' . $vid . '/preview\?resourcekey=' . preg_quote( $pk_rkey, '#' ) . '"[^>]*data-amk-frame></iframe><span class="amk-player__shield"#', $h ), 'The Drive iframe player waits in a <template> for the fallback' );
AMK_Test::ok( (bool) preg_match( '#<noscript><iframe src="https://drive\.google\.com/file/d/' . $vid . '/preview#', $h ), 'Without JavaScript the Drive player is used' );
preg_match( '#data-amk-nonce="([^"]+)"#', $h, $m );
AMK_Test::ok( ! empty( $m[1] ) && wp_verify_nonce( $m[1], 'amk_player' ), 'Player carries a valid nonce for the fallback report' );
AMK_Test::ok( false !== strpos( $h, 'data-amk-lesson="' . $l_stu . '"' ) && false !== strpos( $h, 'style="position:relative;display:block;width:100%;height:auto;aspect-ratio:16/9;overflow:hidden;background:#000"' ), 'Same 16:9 box as before, with the lesson id' );
AMK_Test::ok( wp_script_is( 'amk-plyr', 'enqueued' ) && wp_style_is( 'amk-plyr', 'enqueued' ), 'Plyr (bundled) is loaded with the player' );
AMK_Test::ok( 0 === strpos( wp_scripts()->registered['amk-plyr']->src, AMK_URL . 'assets/vendor/plyr/' ) && 0 === strpos( wp_styles()->registered['amk-plyr']->src, AMK_URL . 'assets/vendor/plyr/' ), 'Plyr comes from the plugin folder (no CDN)' );
$inline = implode( '', (array) wp_scripts()->get_data( 'amk-front', 'before' ) );
AMK_Test::ok( false !== strpos( $inline, 'window.AMK_PLAYER' ) && false !== strpos( $inline, '"wait":8000' ) && false !== strpos( $inline, 'plyr.svg' ) && false !== strpos( $inline, 'blank.mp4' ), 'Player settings: 8-second wait, local icons and blank video' );
foreach ( array( 'visitor' => 0, 'free account' => $u_free, 'parent' => $pa ) as $who => $uid ) {
	$h = $player( $uid );
	AMK_Test::ok( false === strpos( $h, $pk_key ) && false === strpos( $h, 'googleapis' ) && false === strpos( $h, $vid ) && false === strpos( $h, '<video' ), "AMK player locked for {$who}: no video address and no API key in the HTML" );
}
// Saved check results decide the player without asking Google while the page is built.
$pk_hash = substr( hash( 'sha256', $pk_key ), 0, 12 );
$pk_set  = function ( $code, $status = 'fallback', $age = 0, $hash = null ) use ( $l_stu, $pk_hash ) {
	update_post_meta( $l_stu, AMK_Player::CHECK_META, array( 'status' => $status, 'code' => $code, 'message' => 'x', 'mime' => 'video/mp4', 'warn' => '', 'time' => time() - $age, 'key' => null === $hash ? $pk_hash : $hash ) );
};
$pk_set( 'no_download' );
AMK_Test::eq( AMK_Player::mode( $l_stu ), '', 'A file that cannot be streamed (downloads off): straight to the Drive player' );
AMK_Test::ok( false === strpos( $player( $st ), '<video' ), '… and the page has no <video>' );
$pk_set( 'quota_file' );
AMK_Test::eq( AMK_Player::mode( $l_stu ), 'drive', 'A passing problem (download limit): the AMK player is still tried' );
$pk_set( 'no_download', 'fallback', 13 * HOUR_IN_SECONDS );
AMK_Test::eq( AMK_Player::mode( $l_stu ), 'drive', 'Checks older than 12 hours are ignored' );
$pk_set( 'no_download', 'fallback', 0, 'otherkeyhash' );
AMK_Test::eq( AMK_Player::mode( $l_stu ), 'drive', 'Checks made with another key are ignored' );
delete_post_meta( $l_stu, AMK_Player::CHECK_META );
AMK_Test::settings( array( 'custom_player' => 'off' ) );
AMK_Test::ok( false === strpos( $player( $st ), '<video' ) && '' === AMK_Player::mode( $l_stu ), 'AMK player switched off: the Drive player even with a key' );
AMK_Test::settings( array( 'custom_player' => 'on' ) );
// YouTube in the same player.
AMK_Video::save( $l_stu, 'youtube', 'https://youtu.be/aqz-KE-bpKQ' );
AMK_Test::eq( get_post_meta( $l_stu, '_amk_video_rkey', true ), '', 'Changing to YouTube removes the Drive resource key' );
$h = $player( $st );
AMK_Test::ok( false !== strpos( $h, 'data-amk-custom="youtube"' ) && false !== strpos( $h, '<div class="amk-player__yt" data-plyr-provider="youtube" data-plyr-embed-id="aqz-KE-bpKQ"' ), 'YouTube: the AMK player (Plyr) with the video id' );
AMK_Test::ok( (bool) preg_match( '#<template data-amk-fallback><iframe src="https://www\.youtube-nocookie\.com/embed/aqz-KE-bpKQ#', $h ) && (bool) preg_match( '#<noscript><iframe src="https://www\.youtube-nocookie\.com/embed/aqz-KE-bpKQ#', $h ), 'YouTube: the YouTube iframe waits in a <template> for the fallback, and is used without JavaScript' );
AMK_Test::settings( array( 'drive_api_key' => '' ) );
AMK_Test::ok( false !== strpos( $player( $st ), 'data-amk-custom="youtube"' ), 'YouTube uses the AMK player without a Drive key too' );
AMK_Test::settings( array( 'drive_api_key' => $pk_key ) );
AMK_Video::save( $l_stu, 'drive', 'https://drive.google.com/file/d/' . $vid . '/view?usp=sharing&resourcekey=' . $pk_rkey );

// Settings: the key is an administrator-only secret; an empty field keeps it.
amk_test_as( $admin_id );
$san = AMK_Settings::sanitize( array( '_amk_tab' => 'video', 'custom_player' => 'sideways', 'drive_api_key' => '' ) );
AMK_Test::ok( $pk_key === $san['drive_api_key'] && 'on' === $san['custom_player'], 'Settings: empty key field keeps the saved key; unknown player value ignored' );
$san = AMK_Settings::sanitize( array( '_amk_tab' => 'video', 'custom_player' => 'off', 'drive_api_key' => ' AIzaNEW <b>x</b> ' ) );
AMK_Test::ok( 'AIzaNEW x' === $san['drive_api_key'] && 'off' === $san['custom_player'], 'Settings: new key saved as plain text; player can be switched off' );
$san = AMK_Settings::sanitize( array( '_amk_tab' => 'video', 'custom_player' => 'on', 'drive_api_key' => '', 'drive_api_key_clear' => '1' ) );
AMK_Test::eq( $san['drive_api_key'], '', 'Settings: "Remove saved value" clears the key' );
$pk_sm = AMK_Test::user( 'amk_site_manager' );
amk_test_as( $pk_sm );
$san = AMK_Settings::sanitize( array( '_amk_tab' => 'video', 'custom_player' => 'on', 'drive_api_key' => 'AIzaFROMSM' ) );
AMK_Test::eq( $san['drive_api_key'], $pk_key, 'Settings: a Site Manager cannot change the key' );
$fields = AMK_Settings::fields();
AMK_Test::ok( isset( $fields['video']['fields']['drive_api_key'], $fields['video']['fields']['custom_player'], $fields['video']['fields']['drive_popout'] ) && 'password' === $fields['video']['fields']['drive_api_key'][0], 'Settings: Video tab holds the key (password field), the player switch and the Drive pop-out setting' );
amk_test_as( $admin_id );
ob_start();
$_GET['tab'] = 'video';
AMK_Settings::render_page();
$pg = ob_get_clean();
unset( $_GET['tab'] );
$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
AMK_Test::ok( false !== strpos( $pg, 'Google Drive API' ) && false !== strpos( $pg, $host . '/*' ) && false !== strpos( $pg, 'data-amk-key-test-run' ) && false === strpos( $pg, $pk_key ), 'Video tab: step-by-step key guide (referrer ' . $host . '/*), Test key button, saved key never printed' );

// Fallback log endpoint (amk.js reports why it switched).
$pk_ajax = function ( $fn, $post ) {
	$_POST = $_REQUEST = $post;
	$cb    = function () {
		return function ( $m ) {
			throw new AMK_Test_Stop( 'die' );
		};
	};
	add_filter( 'wp_die_ajax_handler', $cb, PHP_INT_MAX );
	add_filter( 'wp_doing_ajax', '__return_true' );
	ob_start();
	amk_test_run( $fn );
	$out = ob_get_clean();
	remove_filter( 'wp_doing_ajax', '__return_true' );
	remove_filter( 'wp_die_ajax_handler', $cb, PHP_INT_MAX );
	$_POST = $_REQUEST = array();
	return json_decode( $out, true );
};
delete_option( AMK_Player::LOG_OPTION );
$ip_backup              = $_SERVER['REMOTE_ADDR'];
$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );
$ua_backup              = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : null;
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
amk_test_as( $st );
$pk_nonce = wp_create_nonce( 'amk_player' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => 'bad', 'lesson' => $l_stu, 'kind' => 'drive', 'reason' => 'error-4' ) );
AMK_Test::ok( isset( $j['data']['code'] ) && 'nonce' === $j['data']['code'], 'Log: wrong nonce refused' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => $pk_nonce, 'lesson' => $l_stu, 'kind' => 'drive', 'reason' => '<script>' ) );
AMK_Test::ok( isset( $j['data']['code'] ) && 'invalid' === $j['data']['code'], 'Log: unknown reason refused' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => $pk_nonce, 'lesson' => $l_stu, 'kind' => 'bunny', 'reason' => 'error-4' ) );
AMK_Test::ok( isset( $j['data']['code'] ) && 'invalid' === $j['data']['code'], 'Log: unknown video kind refused' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => $pk_nonce, 'lesson' => $l_stu, 'kind' => 'vimeo', 'reason' => 'error-4' ) );
$j2 = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => $pk_nonce, 'lesson' => $l_stu, 'kind' => 'drive', 'reason' => 'vm-timeout' ) );
AMK_Test::ok( 'invalid' === $j['data']['code'] && 'invalid' === $j2['data']['code'], 'Log: Vimeo reasons only with Vimeo, Drive / YouTube reasons only with those' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => $pk_nonce, 'lesson' => amk_page_id( 'dashboard' ), 'kind' => 'drive', 'reason' => 'error-4' ) );
AMK_Test::ok( isset( $j['data']['code'] ) && 'invalid' === $j['data']['code'], 'Log: only lessons' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => $pk_nonce, 'lesson' => $l_stu, 'kind' => 'drive', 'reason' => 'error-4' ) );
$log = get_option( AMK_Player::LOG_OPTION );
AMK_Test::ok( ! empty( $j['success'] ) && is_array( $log ) && 1 === count( $log ) && $l_stu === $log[0]['lesson'] && 'error-4' === $log[0]['reason'] && 'iPhone · Safari' === $log[0]['device'], 'Log: a student\'s report is saved (lesson, reason, "iPhone · Safari")' );
AMK_Test::eq( array_keys( $log[0] ), array( 'time', 'lesson', 'kind', 'reason', 'device' ), 'Log: no IP address, user or name kept' );
global $wpdb;
AMK_Test::ok( in_array( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", AMK_Player::LOG_OPTION ) ), array( 'no', 'off' ), true ), 'Log: not autoloaded' );
amk_test_as( $u_free );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => wp_create_nonce( 'amk_player' ), 'lesson' => $l_stu, 'kind' => 'drive', 'reason' => 'error-4' ) );
AMK_Test::ok( isset( $j['data']['code'] ) && 'access' === $j['data']['code'] && 1 === count( get_option( AMK_Player::LOG_OPTION ) ), 'Log: someone without access to the lesson cannot add to it' );
amk_test_as( $st );
for ( $i = 0; $i < 25; $i++ ) {
	$j = $pk_ajax( array( 'AMK_Player', 'ajax_log' ), array( 'nonce' => $pk_nonce, 'lesson' => $l_stu, 'kind' => 'youtube', 'reason' => 'yt-error-150' ) );
}
AMK_Test::ok( isset( $j['data']['code'] ) && 'rate' === $j['data']['code'] && count( get_option( AMK_Player::LOG_OPTION ) ) <= 20, 'Log: at most 20 reports an hour from one address' );
for ( $i = 0; $i < 105; $i++ ) {
	AMK_Player::log( $l_stu, 'drive', 'timeout-load', 'Windows · Chrome' );
}
AMK_Test::eq( count( get_option( AMK_Player::LOG_OPTION ) ), 100, 'Log: keeps the last 100' );
$_SERVER['REMOTE_ADDR'] = $ip_backup;
if ( null === $ua_backup ) {
	unset( $_SERVER['HTTP_USER_AGENT'] );
} else {
	$_SERVER['HTTP_USER_AGENT'] = $ua_backup;
}
amk_test_as( $admin_id );
ob_start();
AMK_Player::render_log();
$pg = ob_get_clean();
AMK_Test::ok( false !== strpos( $pg, 'id="amk-player-log"' ) && false !== strpos( $pg, 'The video did not load within 8 seconds.' ) && false !== strpos( $pg, 'amk_player_log_clear' ), 'Troubleshooting: the log lists the reason in words, with a Clear button' );
AMK_Test::eq( AMK_Player::device( 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Mobile Safari/537.36' ), 'Android · Chrome', 'Log: device label for Android Chrome' );
AMK_Test::ok( AMK_Player::valid_reason( 'timeout-play' ) && AMK_Player::valid_reason( 'yt-error-101' ) && ! AMK_Player::valid_reason( 'error-9' ) && ! AMK_Player::valid_reason( 'x' ), 'Log: fixed list of reason codes' );
amk_test_as( $st );
$r = amk_test_run( array( 'AMK_Player', 'clear_log' ) );
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && count( get_option( AMK_Player::LOG_OPTION ) ) === 100, 'Log: a student cannot clear it' );
amk_test_as( $admin_id );
$_POST = array( 'amk_nonce' => wp_create_nonce( 'amk_player_log_clear' ) );
$r = amk_test_run( array( 'AMK_Player', 'clear_log' ) );
$_POST = array();
AMK_Test::ok( 0 === strpos( $r, 'redirect:' ) && false === get_option( AMK_Player::LOG_OPTION ), 'Log: an administrator can clear it' );

// Checks with Google (mocked answers: no request leaves this test).
$pk_reqs = array();
$pk_mock = array();
$pk_http = function ( $pre, $args, $url ) use ( &$pk_reqs, &$pk_mock ) {
	if ( false === strpos( $url, 'googleapis.com/drive/v3/files/' ) ) {
		return $pre;
	}
	$pk_reqs[] = array( 'url' => $url, 'headers' => $args['headers'] );
	$which     = false !== strpos( $url, 'alt=media' ) ? 'media' : 'meta';
	$r         = $pk_mock[ $which ];
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	return array( 'headers' => array(), 'body' => is_string( $r[1] ) ? $r[1] : wp_json_encode( $r[1] ), 'response' => array( 'code' => $r[0], 'message' => '' ), 'cookies' => array(), 'filename' => null );
};
add_filter( 'pre_http_request', $pk_http, 10, 3 );
$gerr = function ( $code, $reason, $msg = 'x', $style = 'errors' ) {
	$e = array( 'code' => $code, 'message' => $msg );
	if ( 'details' === $style ) {
		$e['details'] = array( array( '@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => $reason ) );
	} else {
		$e['errors'] = array( array( 'reason' => $reason, 'message' => $msg ) );
	}
	return array( $code, array( 'error' => $e ) );
};
$okmeta = array( 200, array( 'id' => $vid, 'name' => 'Lesson 1.mp4', 'mimeType' => 'video/mp4', 'size' => '1234567', 'copyRequiresWriterPermission' => false, 'capabilities' => array( 'canDownload' => true ) ) );
$pk_mock = array( 'meta' => $okmeta, 'media' => array( 206, 'xxxx' ) );
$c = AMK_Player::check( $l_stu );
AMK_Test::ok( 'custom' === $c['status'] && 'ok' === $c['code'] && '' === $c['warn'] && 'video/mp4' === $c['mime'], 'Check: MP4 that Google streams → custom player ✓' );
AMK_Test::ok( 2 === count( $pk_reqs ) && home_url( '/' ) === $pk_reqs[0]['headers']['Referer'] && $vid . '/' . $pk_rkey === $pk_reqs[0]['headers']['X-Goog-Drive-Resource-Keys'] && 'bytes=0-63' === $pk_reqs[1]['headers']['Range'], 'Check: sends the website as Referer, the resource key, and asks for only 64 bytes of video' );
AMK_Test::ok( false !== strpos( $pk_reqs[0]['url'], 'fields=id%2Cname%2CmimeType' ) && false !== strpos( $pk_reqs[0]['url'], 'key=' . rawurlencode( $pk_key ) ), 'Check: asks for the file details with the key' );
$cc = AMK_Player::cached_check( $l_stu );
AMK_Test::ok( $cc && 'custom' === $cc['status'] && $pk_hash === $cc['key'], 'Check: result saved for 12 hours, tied to the key' );
$sh = AMK_Player::status_html( $l_stu );
AMK_Test::ok( false !== strpos( $sh, 'Drive – custom player ✓' ) && false !== strpos( $sh, 'data-amk-drivecheck-again' ), 'Video links: "Drive – custom player ✓" with Check again' );
$pk_mock = array( 'meta' => array( 200, array_merge( $okmeta[1], array( 'mimeType' => 'video/quicktime' ) ) ), 'media' => array( 206, 'xxxx' ) );
$c  = AMK_Player::check( $l_stu );
$sh = AMK_Player::status_html( $l_stu );
AMK_Test::ok( 'custom' === $c['status'] && 'not_mp4' === $c['warn'] && false !== strpos( $sh, 'Not an MP4 file (video/quicktime)' ), 'Check: a .mov file → custom player with a "not MP4" warning' );
$pk_mock = array( 'meta' => array( 200, array_merge( $okmeta[1], array( 'mimeType' => 'application/pdf' ) ) ), 'media' => array( 206, 'x' ) );
$c = AMK_Player::check( $l_stu );
AMK_Test::ok( 'fallback' === $c['status'] && 'not_video' === $c['code'] && '' === AMK_Player::mode( $l_stu ), 'Check: not a video → Drive player' );
$cases = array(
	'downloads off (cannotDownloadFile)'       => array( $okmeta, $gerr( 403, 'cannotDownloadFile', 'The user does not have sufficient permissions for file x.' ), 'no_download', false ),
	'downloads off (seen in the file details)' => array( array( 200, array_merge( $okmeta[1], array( 'capabilities' => array( 'canDownload' => false ) ) ) ), array( 403, '<html>Forbidden</html>' ), 'no_download', false ),
	'key not valid'                            => array( $gerr( 400, 'API_KEY_INVALID', 'API key not valid. Please pass a valid API key.', 'details' ), null, 'key_invalid', false ),
	'website restriction'                      => array( $gerr( 403, 'API_KEY_HTTP_REFERRER_BLOCKED', 'Requests from referer https://example.test/ are blocked.', 'details' ), null, 'referrer_blocked', false ),
	'key limited to other APIs'                => array( $gerr( 403, 'API_KEY_SERVICE_BLOCKED', 'Requests to this API drive.googleapis.com method are blocked.', 'details' ), null, 'api_blocked', false ),
	'Drive API not enabled'                    => array( $gerr( 403, 'SERVICE_DISABLED', 'Google Drive API has not been used in project 1 before or it is disabled.', 'details' ), null, 'api_disabled', false ),
	'file download limit'                      => array( $okmeta, $gerr( 403, 'downloadQuotaExceeded', 'The download quota for this file has been exceeded.' ), 'quota_file', true ),
	'key request limit'                        => array( $gerr( 429, 'rateLimitExceeded', 'Rate Limit Exceeded' ), null, 'quota', true ),
	'file not shared'                          => array( $gerr( 404, 'notFound', 'File not found: x.' ), null, 'not_found', false ),
	'network'                                  => array( new WP_Error( 'http_request_failed', 'cURL error 28' ), null, 'network', true ),
);
foreach ( $cases as $label => $cs ) {
	$pk_mock = array( 'meta' => $cs[0], 'media' => null === $cs[1] ? array( 500, '' ) : $cs[1] );
	$c       = AMK_Player::check( $l_stu );
	$mode    = AMK_Player::mode( $l_stu );
	AMK_Test::ok( 'fallback' === $c['status'] && $cs[2] === $c['code'] && '' !== $c['message'] && ( $cs[3] ? 'drive' === $mode : '' === $mode ), "Check: {$label} → {$cs[2]}, " . ( $cs[3] ? 'AMK player still tried' : 'Drive player' ) );
}
AMK_Test::ok( false !== strpos( AMK_Player::google_error( array( 'response' => array( 'code' => 403 ), 'body' => wp_json_encode( $gerr( 403, 'API_KEY_HTTP_REFERRER_BLOCKED', 'x', 'details' )[1] ) ) )[1], $host . '/*' ), 'Check: the referrer message names the website to add' );
$sh = AMK_Player::status_html( $l_stu );
AMK_Test::ok( false !== strpos( $sh, 'Drive – fallback player' ) && false !== strpos( $sh, 'Could not reach Google' ), 'Video links: "Drive – fallback player" with the reason' );
delete_post_meta( $l_stu, AMK_Player::CHECK_META );
AMK_Test::ok( false !== strpos( AMK_Player::status_html( $l_stu ), 'data-amk-drivecheck="' . $l_stu . '"' ), 'Video links: unchecked lessons are checked from the page (no wait while it loads)' );
AMK_Test::settings( array( 'drive_api_key' => '' ) );
AMK_Test::ok( false !== strpos( AMK_Player::status_html( $l_stu ), 'No Google Drive API key yet' ), 'Video links: no key → fallback player, says why' );
AMK_Test::settings( array( 'drive_api_key' => $pk_key ) );
// The admin AJAX: capability checks, and "Test key" with a typed key.
$pk_mock = array( 'meta' => $okmeta, 'media' => array( 206, 'xxxx' ) );
amk_test_as( $st );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_check' ), array( 'nonce' => wp_create_nonce( 'amk_drive_check' ), 'lesson' => $l_stu ) );
AMK_Test::ok( empty( $j['success'] ), 'Video links check: refused for a student' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_test' ), array( 'nonce' => wp_create_nonce( 'amk_drive_test' ), 'lesson' => $l_stu ) );
AMK_Test::ok( empty( $j['success'] ), 'Test key: refused for a student' );
amk_test_as( $admin_id );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_check' ), array( 'nonce' => 'bad', 'lesson' => $l_stu ) );
AMK_Test::ok( null === $j || empty( $j['success'] ), 'Video links check: wrong nonce refused' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_check' ), array( 'nonce' => wp_create_nonce( 'amk_drive_check' ), 'lesson' => $l_stu ) );
AMK_Test::ok( ! empty( $j['success'] ) && false !== strpos( $j['data']['html'], 'Drive – custom player ✓' ), 'Video links check: an administrator gets the status' );
$pk_reqs = array();
$pk_mock = array( 'meta' => $gerr( 400, 'API_KEY_INVALID', 'API key not valid. Please pass a valid API key.', 'details' ), 'media' => array( 500, '' ) );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_test' ), array( 'nonce' => wp_create_nonce( 'amk_drive_test' ), 'lesson' => $l_stu, 'key' => 'AIzaTYPEDKEY' ) );
AMK_Test::ok( ! empty( $j['success'] ) && false !== strpos( $j['data']['html'], 'not valid' ) && false !== strpos( $pk_reqs[0]['url'], 'key=AIzaTYPEDKEY' ), 'Test key: a typed key is tested and the problem explained' );
AMK_Test::ok( 'custom' === AMK_Player::cached_check( $l_stu )['status'], 'Test key: a typed (unsaved) key does not change the saved result' );
$pk_mock = array( 'meta' => $okmeta, 'media' => array( 206, 'xxxx' ) );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_test' ), array( 'nonce' => wp_create_nonce( 'amk_drive_test' ), 'lesson' => $l_stu ) );
AMK_Test::ok( ! empty( $j['success'] ) && false !== strpos( $j['data']['html'], 'The key works.' ), 'Test key: the saved key works with this lesson' );
remove_filter( 'pre_http_request', $pk_http, 10 );
// Changing or removing the link forgets the old check.
AMK_Video::save( $l_stu, 'drive', 'https://drive.google.com/file/d/' . $vid . '/view?usp=sharing' );
AMK_Test::ok( '' === get_post_meta( $l_stu, AMK_Player::CHECK_META, true ) && '' === get_post_meta( $l_stu, '_amk_video_rkey', true ), 'A new video link clears the saved check and the old resource key' );
// The browser side and the bundled player.
$js  = file_get_contents( AMK_DIR . 'assets/js/amk.js' );
$pjs = file_get_contents( AMK_DIR . 'assets/vendor/plyr/plyr.min.js' );
AMK_Test::ok( false !== strpos( $js, "fallback( 'timeout-load' )" ) && false !== strpos( $js, "fallback( 'timeout-play' )" ) && false !== strpos( $js, "fallback( 'yt-timeout' )" ) && false !== strpos( $js, "fallback( errReason() )" ) && false !== strpos( $js, "'amk_player_log'" ), 'amk.js: falls back on error, on 8-second load/start timeouts and on YouTube errors, and reports it' );
AMK_Test::ok( false !== strpos( $js, 'iconUrl: P.icons' ) && false !== strpos( $js, 'blankVideo: P.blank' ) && false !== strpos( $js, "'data:application/json,'" ) && false !== strpos( $js, "'contextmenu'" ), 'amk.js: Plyr uses local icons and blank video, no title lookup on noembed.com, right-click menu off' );
AMK_Test::ok( false !== strpos( $js, "'play', 'progress', 'current-time', 'duration', 'mute', 'volume', 'settings', 'fullscreen'" ) && false !== strpos( $js, "settings: [ 'speed' ]" ), 'amk.js: controls play, progress, time, volume, speed, fullscreen' );
AMK_Test::ok( file_exists( AMK_DIR . 'assets/vendor/plyr/LICENSE.md' ) && false !== strpos( file_get_contents( AMK_DIR . 'assets/vendor/plyr/LICENSE.md' ), 'MIT' ) && file_exists( AMK_DIR . 'assets/vendor/plyr/plyr.svg' ) && file_exists( AMK_DIR . 'assets/vendor/plyr/blank.mp4' ), 'Plyr: MIT licence, icons and blank video bundled' );
AMK_Test::ok( false === strpos( $pjs, 'sourceMappingURL' ) && false === strpos( $pjs, 'eval(' ) && false !== strpos( $pjs, 'Plyr' ), 'Plyr: no source map line, no eval' );
$css = file_get_contents( AMK_DIR . 'assets/css/amk.css' );
AMK_Test::ok( false !== strpos( $css, '--plyr-color-main: #F2B035' ) && false !== strpos( $css, '.amk .amk-player--custom > .plyr' ), 'Stylesheet: AMK gold/navy player that fills the 16:9 box' );

AMK_Test::section( 'Mobile theatre 1.0.8: Drive poster on phones, full-screen layer, setting' );
amk_test_as( $admin_id );
AMK_Test::eq( AMK_Settings::defaults()['drive_theatre'], 'on', 'Theatre mode is on by default' );
$fields = AMK_Settings::fields();
$th_f   = isset( $fields['video']['fields']['drive_theatre'] ) ? $fields['video']['fields']['drive_theatre'] : array();
AMK_Test::ok( $th_f && 'select' === $th_f[0] && 'Mobile theatre mode for Drive' === $th_f[1] && array( 'on', 'off' ) === array_keys( $th_f[3] ), 'Settings → Video: "Mobile theatre mode for Drive" (On / Off)' );
$san = AMK_Settings::sanitize( array( '_amk_tab' => 'video', 'custom_player' => 'on', 'drive_theatre' => 'off', 'drive_api_key' => '' ) );
AMK_Test::eq( $san['drive_theatre'], 'off', 'Settings: theatre can be switched off' );
$san = AMK_Settings::sanitize( array( '_amk_tab' => 'video', 'custom_player' => 'on', 'drive_theatre' => '<script>', 'drive_api_key' => '' ) );
AMK_Test::ok( in_array( $san['drive_theatre'], array( 'on', '' ), true ), 'Settings: unknown theatre value ignored' );
$th_course = AMK_LMS::course_of( $l_stu );
AMK_Video::save( $l_stu, 'drive', 'https://drive.google.com/file/d/' . $vid . '/view?usp=sharing' );
update_post_meta( $l_stu, '_amk_duration', '12:30' );
AMK_Test::settings( array( 'custom_player' => 'off', 'drive_theatre' => 'on' ) );
$h = $player( $st );
AMK_Test::ok( (bool) preg_match( '#<button type="button" class="amk-theatre-poster" data-amk-theatre data-amk-title="[^"]+" aria-label="Play video: [^"]+" hidden>#', $h ), 'Drive lesson: a hidden poster button (amk.js shows it only on phones and tablets)' );
AMK_Test::ok( false !== strpos( $h, 'data-amk-frame' ) && false !== strpos( $h, '<noscript><iframe src="https://drive.google.com/file/d/' . $vid . '/preview' ), 'The Drive frame stays in the page for computers, and for browsers without JavaScript' );
preg_match( '#<button type="button" class="amk-theatre-poster".*?</button>#s', $h, $m );
$th_btn = isset( $m[0] ) ? $m[0] : '';
AMK_Test::ok( (bool) preg_match( '#<img class="amk-theatre-poster__img skip-lazy no-lazyload" data-amk-src="https://drive\.google\.com/thumbnail\?id=' . $vid . $amp . 'sz=w1280" data-amk-alt-src="[^"]+" alt="" decoding="async" referrerpolicy="no-referrer" data-no-lazy="1" data-skip-lazy="1">#', $th_btn ), 'Poster picture: Drive thumbnail (address given by amk.js), course picture as fallback, no referrer, never lazy-loaded' );
AMK_Test::ok( false === strpos( $th_btn, ' src=' ) && false === strpos( $th_btn, '<a ' ) && false === strpos( $th_btn, 'href' ) && false === strpos( $th_btn, '/preview' ), 'Poster: no Drive link and no video address on it (a computer downloads nothing)' );
AMK_Test::ok( false !== strpos( $th_btn, '<strong>Tap to watch</strong><span class="amk-theatre-poster__dur">12:30</span>' ) && false !== strpos( $th_btn, 'amk-theatre-poster__play' ) && false !== strpos( $th_btn, 'amk-theatre-poster__shade' ), 'Poster: play button, "Tap to watch", the lesson duration and the bottom gradient' );
preg_match( '#data-amk-alt-src="([^"]+)"#', $th_btn, $m );
AMK_Test::eq( isset( $m[1] ) ? html_entity_decode( $m[1] ) : '', AMK_Hub::course_img_url( $th_course ), 'Fallback picture = the course picture' );
update_post_meta( $l_stu, '_amk_duration', '[DURATION]' );
AMK_Test::ok( false === strpos( $player( $st ), 'amk-theatre-poster__dur' ), 'Placeholder duration is not shown' );
delete_post_meta( $l_stu, '_amk_duration' );
AMK_Test::ok( false === strpos( $player( $st ), 'amk-theatre-poster__dur' ) && false !== strpos( $player( $st ), 'Tap to watch' ), 'No duration: just "Tap to watch"' );
// Course picture: the featured image, else the bundled photo.
$th_up  = wp_upload_bits( 'amk-theatre-test.jpg', null, file_get_contents( AMK_DIR . 'assets/images/book-tabs.jpg' ) );
$th_att = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'Theatre test', 'post_status' => 'inherit' ), $th_up['file'] );
set_post_thumbnail( $th_course, $th_att );
AMK_Test::eq( AMK_Hub::course_img_url( $th_course ), wp_get_attachment_image_url( $th_att, 'medium_large' ), 'Course picture: the featured image' );
delete_post_thumbnail( $th_course );
AMK_Test::ok( (bool) preg_match( '#desk-flatlay(-\d+x\d+)?\.jpg$#', AMK_Hub::course_img_url( $th_course ) ), 'Course picture: the bundled photo when there is no featured image' );
wp_delete_attachment( $th_att, true );
// Off, YouTube, the AMK player, locked lessons.
AMK_Test::settings( array( 'drive_theatre' => 'off' ) );
$h = $player( $st );
AMK_Test::ok( false === strpos( $h, 'data-amk-theatre' ) && false !== strpos( $h, 'data-amk-frame' ), 'Theatre off: the Drive player on the page, no poster' );
AMK_Test::settings( array( 'drive_theatre' => 'on', 'custom_player' => 'on', 'drive_api_key' => $pk_key ) );
$h = $player( $st );
AMK_Test::ok( (bool) preg_match( '#<template data-amk-fallback><iframe data-src="[^"]+"[^>]*data-amk-frame></iframe><span class="amk-player__shield"[^>]*></span><button type="button" class="amk-theatre-poster" data-amk-theatre#', $h ), 'AMK player: the theatre poster waits with the Drive fallback (used if the file cannot be streamed)' );
AMK_Test::settings( array( 'drive_api_key' => '' ) );
foreach ( array( 'visitor' => 0, 'free account' => $u_free ) as $who => $uid ) {
	$h = $player( $uid );
	AMK_Test::ok( false === strpos( $h, 'data-amk-theatre' ) && false === strpos( $h, 'thumbnail?id=' ), "Locked for {$who}: no poster and no thumbnail address" );
}
AMK_Video::save( $l_stu, 'youtube', 'https://youtu.be/aqz-KE-bpKQ' );
AMK_Test::ok( false === strpos( $player( $st ), 'data-amk-theatre' ), 'YouTube lessons: no theatre' );
AMK_Test::settings( array( 'custom_player' => 'off' ) );
AMK_Test::ok( false === strpos( $player( $st ), 'data-amk-theatre' ), 'YouTube in its own player: no theatre' );
AMK_Video::save( $l_stu, 'drive', 'https://drive.google.com/file/d/' . $vid . '/view?usp=sharing' );
AMK_Test::settings( array( 'custom_player' => 'on' ) );
// Strings, script and stylesheet.
$th_data = (string) wp_scripts()->get_data( 'amk-front', 'data' );
AMK_Test::ok( false !== strpos( $th_data, '"thFull":"Full screen"' ), 'Translatable string for the theatre\'s Full screen button' );
AMK_Test::ok( false !== strpos( $th_data, 'Close video' ) && false !== strpos( $th_data, 'Rotate your phone for full screen' ) && false !== strpos( $th_data, 'Video: %s' ), 'Translatable strings for ✕, the rotate hint and the dialog name' );
$js = file_get_contents( AMK_DIR . 'assets/js/amk.js' );
AMK_Test::ok( false !== strpos( $js, "'(max-width: 1024px) and (pointer: coarse)'" ) && false !== strpos( $js, 'initCustomPlayer, initVimeo, initTheatre, initPlayer' ) && false !== strpos( $js, "initTheatre( box.parentNode || doc );\n\t\t\t\tinitPlayer( box.parentNode || doc );" ), 'amk.js: theatre only for a touch screen (pointer: coarse) up to 1024 px, set up before the inline player and after a fallback' );
AMK_Test::ok( false !== strpos( $js, "'role', 'dialog'" ) && false !== strpos( $js, "'aria-modal', 'true'" ) && false !== strpos( $js, "setAttribute( 'inert', '' )" ) && false !== strpos( $js, "'Escape' === e.key" ) && false !== strpos( $js, 'history.pushState( { amkTheatre: 1 }' ) && false !== strpos( $js, "addEventListener( 'popstate', onPop )" ), 'amk.js: dialog, aria-modal, inert page, Esc, Back button (history state)' );
AMK_Test::ok( false !== strpos( $js, 'layer.requestFullscreen' ) && false !== strpos( $js, '! isIphone()' ) && false !== strpos( $js, 'THEATRE_WAIT = 300' ) && false !== strpos( $js, "iframe.setAttribute( 'src', 'about:blank' )" ) && false !== strpos( $js, "whenSettled( function () {\n\t\t\t\t\t\t\tbuild();" ), 'amk.js: full screen (not on iPhone), frame built after the layer settles, 300 ms settle on turning, frame removed on close' );
// 1.0.10: turning the phone never loads Drive again (that restarted the video); full screen comes back with a button in landscape.
AMK_Test::ok( false === strpos( $js, 'layout() !== builtFor' ) && false !== strpos( $js, 'THEATRE_TURN = 1500' ) && false !== strpos( $js, "Date.now() - lastTurn < THEATRE_TURN" ) && false !== strpos( $js, "layer.classList.contains( 'is-landscape' )" ) && false !== strpos( $js, "fsBtn.className = 'amk-theatre__fs'" ), 'amk.js 1.0.10: turning only resizes the Drive frame (no reload); a full-screen exit while turning keeps the video open and shows a Full screen button (landscape only)' );
AMK_Test::ok( false !== strpos( $css, '.amk-theatre button.amk-theatre__fs[hidden], .amk-theatre.is-portrait button.amk-theatre__fs { display: none; }' ) && false !== strpos( $css, 'position: absolute; top: 66px; left: 10px; z-index: 3; width: 48px;' ), 'Stylesheet 1.0.10: Full screen button 48 px in the landscape ✕ strip, never in portrait' );
$css = file_get_contents( AMK_DIR . 'assets/css/amk.css' );
AMK_Test::ok( false !== strpos( $css, 'height: 100dvh' ) && false !== strpos( $css, 'env(safe-area-inset-top, 0px)' ) && false !== strpos( $css, 'z-index: 2147483000' ) && false !== strpos( $css, 'min-width: 72px' ) && false !== strpos( $css, 'min-width: 48px' ) && false !== strpos( $css, '.amk-theatre { animation: none; }' ), 'Stylesheet: 100dvh layer in the safe area above everything, 72 px play and 48 px ✕ buttons, reduced motion' );
// 1.0.9: Drive's own phone controls must fit (1.0.8 cut off Drive's play row in portrait).
AMK_Test::ok( false !== strpos( $js, 'THEATRE_BAR = 64' ) && false !== strpos( $js, 'THEATRE_SIDE = 64' ) && false !== strpos( $js, 'THEATRE_MIN_H = 420' ) && 1 === substr_count( $js, 'fitDrive( holder, iframe, portrait ? THEATRE_MIN_H : THEATRE_LAND_H )' ) && false === strpos( $js, '( w * 9 ) / 16 );' . "\n\t\t\t\t\tif ( h > s.h )" ), 'amk.js 1.0.9: portrait frame fills the screen below a 64 px top bar, landscape right of a 64 px ✕ strip, built at least 420 px tall (scaled down when shorter); no more 16:9 box in portrait' );
AMK_Test::ok( false !== strpos( $js, 'var THEATRE_LAND_H = 484;' ) && false !== strpos( $js, "fitDrive( holder, iframe, layer.classList.contains( 'is-landscape' ) ? THEATRE_LAND_H : THEATRE_MIN_H )" ), 'amk.js 1.0.11: landscape Drive frame built at least 484 px tall (Drive\'s one-row controls; up to 480 px it uses its phone-landscape layout), portrait keeps 420 px' );
AMK_Test::ok( false !== strpos( $js, 'function fitDrive( box, frame, minH )' ) && false !== strpos( $js, 'minH = minH || DRIVE_MIN_H;' ) && false !== strpos( $js, "\t\t\t\tfitDrive( box, frame );\n\t\t\t\tframe.setAttribute( 'src', url );" ), 'amk.js 1.0.9: the inline (desktop) player still uses the 300 px minimum, unchanged' );
AMK_Test::ok( false !== strpos( $css, '.amk-theatre.is-portrait .amk-theatre__title { top: 8px; right: 12px; height: 24px; }' ) && false !== strpos( $css, 'position: absolute; top: 34px; left: 68px; right: 12px;' ) && false === strpos( $css, 'bottom: 24px; z-index: 2; margin: 0; text-align: center;' ), 'Stylesheet 1.0.9: title and rotate hint in the portrait top bar, not over Drive\'s controls' );

/* ------------------------------------------------------------------ */
AMK_Test::section( '3-level access: site × course × lesson × viewer' );
$site_backup = get_option( AMK_Access::SITE_OPTION, null );
AMK_Test::eq( AMK_Access::site_requires_login(), null === $site_backup || '0' !== (string) $site_backup, 'Site switch reads the stored value (default ON)' );
delete_option( AMK_Access::SITE_OPTION );
AMK_Test::eq( AMK_Access::site_requires_login(), true, '"Free courses require login" is ON by default' );

$mx_users = array(
	'guest'     => 0,
	'free user' => AMK_Test::user( 'amk_free' ),
	'student'   => AMK_Test::user( 'amk_free' ),
	'admin'     => AMK_Test::user( 'administrator' ),
);
update_user_meta( $mx_users['student'], 'amk_manual_enrolled', '1' );
update_user_meta( $mx_users['student'], 'amk_manual_end', wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) );
AMK_Access::sync_user( $mx_users['student'] );
AMK_Test::ok( AMK_Access::is_student( $mx_users['student'] ) && ! AMK_Access::is_student( $mx_users['free user'] ), 'Matrix viewers: one student, one free account' );

// Courses: paid, and free with each "Login for this course" value.
$mx_courses = array(
	'paid'               => array( 'students', '' ),
	'free/use site'      => array( 'free', '' ),
	'free/login'         => array( 'free', 'required' ),
	'free/no login'      => array( 'free', 'none' ),
);
$mx_lessons = array( '' => 'use course', 'public' => 'no login (preview)', 'free_account' => 'login required', 'students' => 'students only' );
$mx         = array();
$n          = 0;
foreach ( $mx_courses as $ck => $cv ) {
	$cid = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'MX ' . $ck ), array( '_amk_access' => $cv[0], '_amk_login' => $cv[1] ) );
	$ord = 0;
	foreach ( $mx_lessons as $lk => $ll ) {
		++$n;
		$vid = 'MXvid' . str_pad( (string) $n, 28, '0', STR_PAD_LEFT );
		$lid = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'MX ' . $ck . ' / ' . $ll, 'menu_order' => ++$ord ), array( '_amk_course_id' => $cid, '_amk_access' => $lk ) );
		AMK_Video::save( $lid, 'drive', 'https://drive.google.com/file/d/' . $vid . '/view' );
		$mx[] = array( 'course' => $ck, 'cid' => $cid, 'paid' => 'students' === $cv[0], 'login' => $cv[1], 'lesson' => $lk, 'lid' => $lid, 'vid' => $vid );
	}
}

// The rule, written out from the spec (not from the code under test).
$expect = function ( $c, $site_on ) {
	if ( $c['paid'] ) {
		$course = 'students';
	} elseif ( 'required' === $c['login'] ) {
		$course = 'free_account';
	} elseif ( 'none' === $c['login'] ) {
		$course = 'public';
	} else {
		$course = $site_on ? 'free_account' : 'public';
	}
	$from = $c['paid'] ? 'course' : ( '' === $c['login'] ? 'site' : 'course' );
	switch ( $c['lesson'] ) {
		case 'public':
			$level = 'public';
			$from  = 'lesson';
			break;
		case 'students':
			$level = 'students';
			$from  = 'lesson';
			break;
		case 'free_account':
			$level = $c['paid'] ? 'students' : 'free_account';
			$from  = $c['paid'] ? 'course' : 'lesson';
			break;
		default:
			$level = $course;
	}
	if ( 'public' === $level ) {
		$label = ( 'lesson' === $from && 'public' !== $course ) ? 'Free preview' : 'Free – no login';
	} else {
		$label = 'free_account' === $level ? 'Free with account' : 'Students';
	}
	return array( $level, $from, $label );
};
$can = function ( $level, $who ) {
	if ( 'admin' === $who || 'public' === $level ) {
		return true;
	}
	return 'free_account' === $level ? 'guest' !== $who : 'student' === $who;
};

$render = function ( $uid, $lid ) {
	amk_test_as( $uid );
	$GLOBALS['post'] = get_post( $lid );
	return AMK_Hub::lesson_player( $lid );
};

$bad_rule = $bad_html = $bad_label = array();
$checked  = 0;
foreach ( array( 'ON' => '1', 'OFF' => '0' ) as $sk => $sv ) {
	update_option( AMK_Access::SITE_OPTION, $sv );
	foreach ( $mx as $c ) {
		list( $level, $from, $label ) = $expect( $c, '1' === $sv );
		$r    = AMK_Access::resolve( $c['lid'] );
		$name = "site {$sk} · {$c['course']} · lesson " . $mx_lessons[ $c['lesson'] ];
		if ( $r['level'] !== $level || $r['from'] !== $from || AMK_Access::label( $r ) !== $label ) {
			$bad_label[] = "{$name}: got {$r['level']}/{$r['from']}/" . AMK_Access::label( $r ) . ", expected {$level}/{$from}/{$label}";
		}
		foreach ( $mx_users as $who => $uid ) {
			$want = $can( $level, $who );
			$got  = amk_user_has_access( $uid, $c['lid'] );
			if ( $got !== $want ) {
				$bad_rule[] = "{$name} · {$who}: got " . var_export( $got, true );
			}
			$h      = $render( $uid, $c['lid'] );
			$has_v  = false !== strpos( $h, $c['vid'] );
			$iframe = false !== strpos( $h, '<iframe' );
			if ( $want ) {
				$ok = $has_v && $iframe && false === strpos( $h, 'amk-player--locked' );
				if ( $ok && 'guest' === $who ) {
					$ok = false !== strpos( $h, 'amk-guest-note' ) && false !== strpos( $h, 'to save your progress and notes.' ) && false === strpos( $h, 'data-amk-progress' ) && false === strpos( $h, 'data-amk-note' );
				} elseif ( $ok ) {
					$ok = false === strpos( $h, 'amk-guest-note' ) && false !== strpos( $h, 'data-amk-progress' ) && false !== strpos( $h, 'data-amk-note' );
				}
			} else {
				$ok = ! $has_v && ! $iframe && false !== strpos( $h, 'amk-player--locked' ) && false === strpos( $h, 'drive.google.com/file' );
			}
			if ( ! $ok ) {
				$bad_html[] = "{$name} · {$who}";
			}
			$checked++;
		}
	}
}
amk_test_as( $admin_id );
AMK_Test::eq( $checked, 128, 'Matrix covers 2 site × 4 course × 4 lesson × 4 viewers = 128 combinations' );
AMK_Test::eq( implode( ' | ', $bad_rule ), '', 'amk_user_has_access() matches the rule in all 128 combinations' );
AMK_Test::eq( implode( ' | ', $bad_label ), '', 'Effective level, "why" and website label are right for all 32 lessons' );
AMK_Test::eq( implode( ' | ', $bad_html ), '', 'Player HTML: locked = no video address and no iframe; open = video; guests get the log-in note and no Mark complete / notes' );

// Spot checks that read clearly in the report.
update_option( AMK_Access::SITE_OPTION, '1' );
$find = function ( $course, $lesson ) use ( $mx ) {
	foreach ( $mx as $c ) {
		if ( $c['course'] === $course && $c['lesson'] === $lesson ) {
			return $c['lid'];
		}
	}
	return 0;
};
AMK_Test::eq( amk_user_has_access( $mx_users['free user'], $find( 'paid', 'free_account' ) ), false, 'Paid course + lesson "Login required": still students only' );
AMK_Test::eq( amk_user_has_access( 0, $find( 'paid', 'public' ) ), true, 'Paid course + lesson "No login needed": guests can watch (free preview)' );
AMK_Test::eq( amk_user_has_access( 0, $find( 'free/no login', 'students' ) ), false, 'Public course + lesson "Students only": guests locked out' );
AMK_Test::eq( amk_user_has_access( 0, $find( 'free/use site', '' ) ), false, 'Site ON: free course lesson needs an account' );
update_option( AMK_Access::SITE_OPTION, '0' );
AMK_Test::eq( amk_user_has_access( 0, $find( 'free/use site', '' ) ), true, 'Site OFF: the same lesson opens without login' );
AMK_Test::eq( amk_user_has_access( 0, $find( 'free/login', '' ) ), false, 'Site OFF + course "Login required": course setting wins' );
update_option( AMK_Access::SITE_OPTION, '1' );
AMK_Test::eq( amk_user_has_access( 0, $find( 'free/no login', '' ) ), true, 'Site ON + course "No login needed": course setting wins' );

// Admin badges.
$b = AMK_Access::badge( $find( 'free/use site', '' ) );
AMK_Test::ok( false !== strpos( $b, 'amk-access--free_account">Login<' ) && false !== strpos( $b, 'from site' ), 'Badge: "Login · from site"' );
$b = AMK_Access::badge( $find( 'paid', '' ) );
AMK_Test::ok( false !== strpos( $b, 'amk-access--students">Students<' ) && false !== strpos( $b, 'from course' ), 'Badge: "Students · from course"' );
$b = AMK_Access::badge( $find( 'paid', 'public' ) );
AMK_Test::ok( false !== strpos( $b, 'amk-access--public">Public<' ) && false !== strpos( $b, 'free preview, set on lesson' ), 'Badge: "Public · free preview, set on lesson"' );
$b = AMK_Access::badge( $mx[4]['cid'] );
AMK_Test::ok( false !== strpos( $b, 'Login' ) && false !== strpos( $b, 'from site' ), 'Course badge: free course using the site setting' );
$b = AMK_Access::badge( $mx[12]['cid'] );
AMK_Test::ok( false !== strpos( $b, 'Public' ) && false !== strpos( $b, 'set on course' ), 'Course badge: "Public · set on course"' );

// Lesson list labels and course cards on the website.
$h = $render( 0, $find( 'paid', 'public' ) );
AMK_Test::ok( false !== strpos( $h, 'amk-alabel--preview">Free preview<' ) && false !== strpos( $h, 'amk-alabel--students">Students<' ), 'Lesson list shows "Free preview" and "Students"' );
$h = $render( 0, $find( 'free/use site', 'public' ) );
AMK_Test::ok( false !== strpos( $h, 'amk-alabel--free_account">Free with account<' ) && false !== strpos( $h, 'Free preview' ), 'Lesson list in a free course: "Free with account" and "Free preview"' );
$h = $render( 0, $find( 'free/no login', '' ) );
AMK_Test::ok( false !== strpos( $h, 'amk-alabel--public">Free – no login<' ), 'Lesson list in a public course: "Free – no login"' );
amk_test_as( 0 );
$o     = array( 'continue_label' => 'Continue', 'start_label' => 'Start', 'unlock_label' => 'Unlock', 'unlock_link' => 'amk:page:classes' );
$cards = array();
foreach ( array( 0, 4, 8, 12 ) as $i ) {
	$cards[] = AMK_Hub::course_card( get_post( $mx[ $i ]['cid'] ), 0, $o );
}
AMK_Test::ok( false !== strpos( $cards[0], 'amk-tag--students">Students<' ), 'Course card: paid course → "Students"' );
AMK_Test::ok( false !== strpos( $cards[1], 'amk-tag--free_account">Free with account<' ), 'Course card: free course, site ON → "Free with account"' );
AMK_Test::ok( false !== strpos( $cards[2], 'amk-tag--free_account">Free with account<' ), 'Course card: course "Login required" → "Free with account"' );
AMK_Test::ok( false !== strpos( $cards[3], 'amk-tag--public">Free – no login<' ), 'Course card: course "No login needed" → "Free – no login"' );
update_option( AMK_Access::SITE_OPTION, '0' );
AMK_Test::ok( false !== strpos( AMK_Hub::course_card( get_post( $mx[4]['cid'] ), 0, $o ), 'Free – no login' ), 'Course card: free course, site OFF → "Free – no login"' );
update_option( AMK_Access::SITE_OPTION, '1' );

// First lesson preview (course checkbox) still works and loses to an explicit lesson setting.
$pv_c  = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'MX preview' ), array( '_amk_access' => 'students', '_amk_preview_first' => '1' ) );
$pv_l1 = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'MX pv 1', 'menu_order' => 1 ), array( '_amk_course_id' => $pv_c ) );
$pv_l2 = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'MX pv 2', 'menu_order' => 2 ), array( '_amk_course_id' => $pv_c ) );
$r     = AMK_Access::resolve( $pv_l1 );
AMK_Test::ok( 'public' === $r['level'] && 'preview' === $r['from'] && $r['preview'], '"Preview first lesson": lesson 1 is a free preview' );
AMK_Test::eq( AMK_Access::level( $pv_l2 ), 'students', '"Preview first lesson": lesson 2 stays students only' );
update_post_meta( $pv_l1, '_amk_access', 'students' );
AMK_Test::eq( AMK_Access::level( $pv_l1 ), 'students', 'A lesson\'s own setting beats "Preview first lesson"' );

// Feature switches still apply on top.
update_option( AMK_Features::OPTION, array( 'on' => array( 'login' => false ), 'msg' => array() ) );
$h = $render( 0, $find( 'free/login', '' ) );
AMK_Test::ok( false !== strpos( $h, 'Opening soon' ) && false === strpos( $h, $mx[8]['vid'] ) && false === strpos( $h, 'Create free account' ), 'Login OFF: a login-required lesson shows "Opening soon" to guests, no video' );
$h = $render( 0, $find( 'free/no login', '' ) );
AMK_Test::ok( false !== strpos( $h, $mx[12]['vid'] ) && false !== strpos( $h, 'Your progress and notes are saved when you are logged in.' ), 'Login OFF: public lessons still play (the note has no log-in link)' );
$h = $render( 0, $find( 'paid', '' ) );
AMK_Test::ok( false !== strpos( $h, 'Opening soon' ) && false === strpos( $h, $mx[0]['vid'] ), 'Login OFF: paid lesson shows "Opening soon" to guests, no video' );
delete_option( AMK_Features::OPTION );
AMK_Test::eq( AMK_Features::lesson_feature( $find( 'paid', 'public' ) ), 'free_courses', 'A free preview counts under the "Free courses" switch' );
AMK_Test::eq( AMK_Features::lesson_feature( $find( 'paid', 'free_account' ) ), 'paid_courses', 'A paid lesson counts under the "Paid courses" switch' );
amk_test_as( $admin_id );

/* ------------------------------------------------------------------ */
AMK_Test::section( '3-level access: saving (edit screen, quick edit, Video links, switch) and the 1.0.4 upgrade' );
// Edit screen: a paid course cannot be "No login needed".
$fields = array_fill_keys( array_keys( AMK_CPTs::fields( 'amk_course' ) ), '' );
$save   = function ( $id, $vals ) use ( $fields ) {
	$_POST = array_merge( $fields, $vals, array( 'amk_meta_nonce' => wp_create_nonce( 'amk_save_meta' ) ) );
	AMK_CPTs::save( $id, get_post( $id ) );
	$_POST = array();
};
$sv_c = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'MX save' ), array( '_amk_access' => 'free' ) );
$save( $sv_c, array( '_amk_access' => 'students', '_amk_login' => 'none' ) );
AMK_Test::eq( get_post_meta( $sv_c, '_amk_login', true ), '', 'Edit screen: paid course + "No login needed" is saved as "Use site setting"' );
AMK_Test::eq( AMK_Access::level( $sv_c ), 'students', 'Edit screen: the paid course stays students only' );
$save( $sv_c, array( '_amk_access' => 'free', '_amk_login' => 'none' ) );
AMK_Test::eq( get_post_meta( $sv_c, '_amk_login', true ), 'none', 'Edit screen: free course + "No login needed" is saved' );
$save( $sv_c, array( '_amk_access' => 'free', '_amk_login' => 'bogus' ) );
AMK_Test::eq( get_post_meta( $sv_c, '_amk_login', true ), '', 'Edit screen: unknown values are refused' );

// Quick edit.
$qe = function ( $id, $val, $nonce = true ) {
	$_POST = array( '_amk_login' => $val, 'amk_qe_nonce' => $nonce ? wp_create_nonce( 'amk_quick_edit' ) : 'x' );
	AMK_CPTs::quick_edit_save( $id, get_post( $id ) );
	$_POST = array();
};
$qe( $sv_c, 'required' );
AMK_Test::eq( get_post_meta( $sv_c, '_amk_login', true ), 'required', 'Quick edit: "Login required" saved' );
$qe( $sv_c, 'none', false );
AMK_Test::eq( get_post_meta( $sv_c, '_amk_login', true ), 'required', 'Quick edit: refused without a valid nonce' );
update_post_meta( $sv_c, '_amk_access', 'students' );
$qe( $sv_c, 'none' );
AMK_Test::eq( get_post_meta( $sv_c, '_amk_login', true ), '', 'Quick edit: paid course cannot be "No login needed"' );
amk_test_as( $mx_users['free user'] );
$qe( $sv_c, 'required' );
AMK_Test::eq( get_post_meta( $sv_c, '_amk_login', true ), '', 'Quick edit: refused for a user who cannot edit the course' );
amk_test_as( $admin_id );
$list_html = '';
ob_start();
AMK_CPTs::column( 'amk_access', $sv_c );
$list_html = ob_get_clean();
AMK_Test::ok( false !== strpos( $list_html, 'amk-access--students' ) && false !== strpos( $list_html, 'data-paid="1"' ), 'Courses list: badge plus quick-edit data' );

// Video links → Save all: the Access column.
$vl = $find( 'free/use site', '' );
$vr = function ( $post ) {
	$_POST    = array_merge( $post, array( 'amk_nonce' => wp_create_nonce( 'amk_save_video_links' ), 'action' => 'amk_save_video_links' ) );
	$_REQUEST = $_POST;
	$r        = amk_test_run( array( 'AMK_Admin', 'save_video_links' ) );
	$_POST    = $_REQUEST = array();
	return $r;
};
$r = $vr( array( 'access' => array( $vl => 'students' ), 'was_access' => array( $vl => '' ) ) );
AMK_Test::ok( false !== strpos( $r, 'saved=1' ) && 'students' === get_post_meta( $vl, '_amk_access', true ), 'Video links: Save all stores a lesson\'s Access (1 lesson updated)' );
$r = $vr( array( 'access' => array( $vl => 'nonsense' ), 'was_access' => array( $vl => 'students' ) ) );
AMK_Test::eq( get_post_meta( $vl, '_amk_access', true ), 'students', 'Video links: unknown Access values are refused' );
$r = $vr( array( 'access' => array( $vl => '' ), 'was_access' => array( $vl => 'students' ) ) );
AMK_Test::eq( get_post_meta( $vl, '_amk_access', true ), '', 'Video links: back to "Use course setting"' );
amk_test_as( $mx_users['free user'] );
$_POST    = array( 'access' => array( $vl => 'public' ), 'amk_nonce' => wp_create_nonce( 'amk_save_video_links' ) );
$_REQUEST = $_POST;
$r        = amk_test_run( array( 'AMK_Admin', 'save_video_links' ) );
$_POST    = $_REQUEST = array();
AMK_Test::ok( '' === get_post_meta( $vl, '_amk_access', true ), 'Video links: members cannot change lesson access' );
amk_test_as( $admin_id );

// Site switch on the Feature switches page.
$fs = function ( $post ) {
	$_POST    = array_merge( $post, array( '_wpnonce' => wp_create_nonce( 'amk_features_save' ) ) );
	$_REQUEST = $_POST;
	$r        = amk_test_run( array( 'AMK_Features', 'save' ) );
	$_POST    = $_REQUEST = array();
	return $r;
};
$all_on = array_fill_keys( array_keys( AMK_Features::defs() ), '1' );
$fs( array( 'on' => $all_on, 'amk_free_login_sent' => '1' ) );
AMK_Test::eq( AMK_Access::site_requires_login(), false, 'Feature switches: "Free courses require login" can be turned OFF' );
$fs( array( 'launch' => '1' ) );
AMK_Test::eq( AMK_Access::site_requires_login(), false, '"Launch everything" leaves the course access switch alone' );
$fs( array( 'on' => $all_on, 'amk_free_login_sent' => '1', 'amk_free_login' => '1' ) );
AMK_Test::eq( AMK_Access::site_requires_login(), true, 'Feature switches: turned back ON' );
delete_option( AMK_Features::OPTION );

// 1.0.4 upgrade of old course values.
$old_pub  = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'MX old public' ), array( '_amk_access' => 'public' ) );
$old_free = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'MX old free' ), array( '_amk_access' => 'free_account' ) );
$old_none = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'MX old none' ) );
$before   = array( AMK_Access::level( $old_pub ), AMK_Access::level( $old_free ), AMK_Access::level( $old_none ) );
AMK_Test::eq( $before, array( 'public', 'free_account', 'students' ), 'Old values read correctly before the upgrade' );
AMK_Access::migrate_course_access();
AMK_Test::eq( array( get_post_meta( $old_pub, '_amk_access', true ), get_post_meta( $old_pub, '_amk_login', true ) ), array( 'free', 'none' ), 'Upgrade: old "Public" → free course, "No login needed"' );
AMK_Test::eq( array( get_post_meta( $old_free, '_amk_access', true ), get_post_meta( $old_free, '_amk_login', true ) ), array( 'free', '' ), 'Upgrade: old "Free account" → free course, "Use site setting"' );
AMK_Test::eq( array( AMK_Access::level( $old_pub ), AMK_Access::level( $old_free ), AMK_Access::level( $old_none ) ), $before, 'Upgrade: nobody gains or loses access (site switch ON)' );
AMK_Test::eq( AMK_Access::migrate_course_access(), 0, 'Upgrade is safe to run again' );

if ( null === $site_backup ) {
	delete_option( AMK_Access::SITE_OPTION );
} else {
	update_option( AMK_Access::SITE_OPTION, $site_backup );
}

/* ------------------------------------------------------------------ */
AMK_Test::section( 'wp-admin blocked for students and parents; log in limit' );
$_SERVER['SCRIPT_NAME'] = '/wp-admin/index.php';
foreach ( array( 'student' => $st, 'parent' => $pa, 'free account' => $u_free ) as $who => $uid ) {
	amk_test_as( $uid );
	$r = amk_test_run( array( 'AMK_Access', 'block_admin' ) );
	AMK_Test::ok( 'redirect:' . amk_page_url( 'dashboard' ) === $r, "wp-admin sends a {$who} to the dashboard ({$r})" );
	AMK_Test::eq( AMK_Access::admin_bar( true ), false, "No admin bar for a {$who}" );
}
$_SERVER['SCRIPT_NAME'] = '/wp-admin/admin-post.php';
amk_test_as( $st );
AMK_Test::eq( amk_test_run( array( 'AMK_Access', 'block_admin' ) ), 'returned', 'Forms (admin-post.php) still work for students' );
$_SERVER['SCRIPT_NAME'] = '/wp-admin/index.php';
amk_test_as( $admin_id );
AMK_Test::eq( amk_test_run( array( 'AMK_Access', 'block_admin' ) ), 'returned', 'Admin keeps wp-admin' );
$lu   = get_userdata( $u_free );
$pass = 'Correct-horse-9';
wp_set_password( $pass, $u_free );
AMK_Security::rate_clear( 'login', $lu->user_login );
AMK_Security::rate_clear( 'login_ip' );
AMK_Test::ok( wp_authenticate( $lu->user_login, $pass ) instanceof WP_User, 'Right password works before any failures' );
for ( $i = 0; $i < AMK_Auth::MAX_FAILS; $i++ ) {
	wp_authenticate( 0 === $i % 2 ? $lu->user_login : $lu->user_email, 'wrong-' . $i );
}
$r = wp_authenticate( $lu->user_login, $pass );
AMK_Test::ok( is_wp_error( $r ) && 'amk_locked' === $r->get_error_code(), 'After 5 wrong passwords (username or email) even the right one is refused' );
$r = wp_authenticate( $lu->user_email, $pass );
AMK_Test::ok( is_wp_error( $r ) && 'amk_locked' === $r->get_error_code(), 'The lock also applies when logging in by email' );
AMK_Test::ok( AMK_Auth::is_locked( $lu->user_email ), 'Our log in form sees the same lock' );
AMK_Security::rate_clear( 'login', $lu->user_login );
AMK_Security::rate_clear( 'login_ip' );
AMK_Test::ok( wp_authenticate( $lu->user_email, $pass ) instanceof WP_User, 'Lock ends when its time is up (cleared)' );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Animations switch in every widget' );
if ( did_action( 'elementor/loaded' ) && class_exists( '\\Elementor\\Plugin' ) ) {
	$types   = \Elementor\Plugin::instance()->widgets_manager->get_widget_types(); // Registers the AMK widgets.
	$amk     = array_filter(
		$types,
		function ( $w ) {
			return class_exists( 'AMK_Widget_Base' ) && $w instanceof AMK_Widget_Base;
		}
	);
	$missing = array();
	foreach ( $amk as $name => $w ) {
		$c = $w->get_controls();
		if ( empty( $c['amk_anim'] ) || 'yes' !== $c['amk_anim']['default'] ) {
			$missing[] = $name;
		}
	}
	AMK_Test::ok( count( $amk ) >= 33, 'All AMK widgets are registered (' . count( $amk ) . ')' );
	AMK_Test::ok( ! $missing, 'Every widget has the Animations switch, on by default ' . implode( ', ', $missing ) );
	$render = function ( $name, $anim ) use ( $amk ) {
		$cls = get_class( $amk[ $name ] );
		$w   = new $cls( array( 'id' => 'amktest1', 'elType' => 'widget', 'widgetType' => $name, 'settings' => array( 'amk_anim' => $anim ) ), array() );
		$m   = new ReflectionMethod( $w, 'render' );
		$m->setAccessible( true );
		ob_start();
		$m->invoke( $w );
		return ob_get_clean();
	};
	$on_off = array();
	$shown  = 0;
	foreach ( array_keys( $amk ) as $name ) {
		$on  = $render( $name, 'yes' );
		$off = $render( $name, '' );
		if ( '' === trim( $on ) ) {
			continue; // Widgets that show nothing without content (e.g. testimonials).
		}
		++$shown;
		if ( false !== strpos( $on, 'amk-noanim' ) || false === strpos( $off, 'amk-noanim' ) ) {
			$on_off[] = $name;
		}
	}
	AMK_Test::ok( $shown >= 25 && ! $on_off, "Switching Animations off adds \"amk-noanim\" ({$shown} widgets rendered) " . implode( ', ', $on_off ) );
} else {
	echo "  (skipped: Elementor is not active)\n";
}

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Masterclass booking (WooCommerce)' );
if ( class_exists( 'WooCommerce' ) ) {
	$mc_post = function ( $title, $days, $start, $end, $cap ) {
		$id = AMK_Test::post(
			array( 'post_type' => 'amk_masterclass', 'post_title' => $title, 'post_excerpt' => 'Test masterclass.' ),
			array( '_amk_date' => wp_date( 'Y-m-d', time() + $days * DAY_IN_SECONDS ), '_amk_start' => $start, '_amk_end' => $end, '_amk_price' => '25', '_amk_capacity' => $cap )
		);
		$pid = AMK_Woo::sync_masterclass_product( $id, get_post( $id ) );
		AMK_Test::$posts[] = $pid;
		return array( $id, $pid );
	};
	list( $mc, $mp ) = $mc_post( 'AMK test masterclass', 10, '10:00', '11:30', '2' );
	$prod = wc_get_product( $mp );
	AMK_Test::ok( $prod && $prod->is_virtual() && $prod->is_sold_individually() && 'hidden' === $prod->get_catalog_visibility(), 'Booking product is created (virtual, one per order, hidden from the shop)' );
	AMK_Test::ok( $prod && '25' === $prod->get_regular_price() && $prod->managing_stock() && 2 === (int) $prod->get_stock_quantity(), 'Price £25 and 2 places from the masterclass' );
	AMK_Test::ok( $prod && $prod->is_purchasable() && $prod->is_in_stock(), 'Bookable before the date' );
	$cards = AMK_UI::masterclass_cards( array( 'count' => 20 ) );
	AMK_Test::ok( false !== strpos( $cards, 'AMK test masterclass' ) && false !== strpos( $cards, '2 of 2 places left' ), 'Listing shows "2 of 2 places left"' );
	AMK_Test::ok( false !== strpos( $cards, 'add-to-cart=' . $mp ), 'Reserve button adds the product to the basket' );
	$orders = array();
	for ( $i = 0; $i < 2; $i++ ) {
		$o = wc_create_order();
		$o->add_product( wc_get_product( $mp ), 1 );
		$o->calculate_totals();
		$o->save();
		wc_reduce_stock_levels( $o->get_id() );
		$orders[] = $o;
	}
	AMK_Test::eq( AMK_Woo::masterclass_places_left( $mc ), 0, 'Two bookings fill both places' );
	$cards = AMK_UI::masterclass_cards( array( 'count' => 20 ) );
	$card  = substr( $cards, strpos( $cards, 'AMK test masterclass' ), 1200 );
	AMK_Test::ok( false !== strpos( $card, 'Sold out' ) && false === strpos( $cards, 'add-to-cart=' . $mp ), 'Full masterclass shows "Sold out" and no Reserve button' );
	AMK_Test::ok( ! wc_get_product( $mp )->is_in_stock(), 'WooCommerce refuses more bookings (out of stock)' );
	foreach ( $orders as $o ) {
		$o->delete( true );
	}
	update_post_meta( $mc, '_amk_date', wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) );
	$ids = wp_list_pluck( AMK_LMS::upcoming_masterclasses( 50 ), 'ID' );
	AMK_Test::ok( ! in_array( $mc, $ids, true ), 'Past masterclass disappears from the listings' );
	AMK_Test::ok( ! wc_get_product( $mp )->is_purchasable(), 'Past masterclass cannot be bought, even by a direct link' );
	$now_cb = function () {
		return new DateTimeImmutable( wp_date( 'Y-m-d' ) . ' 10:30', wp_timezone() );
	};
	update_post_meta( $mc, '_amk_date', wp_date( 'Y-m-d' ) );
	add_filter( 'amk_now', $now_cb );
	AMK_Test::ok( ! AMK_LMS::masterclass_bookable( $mc ) && ! wc_get_product( $mp )->is_purchasable(), 'Booking closes once the masterclass has started' );
	remove_filter( 'amk_now', $now_cb );
	list( $mc2, $mp2 ) = $mc_post( 'AMK test open masterclass', 12, '10:00', '11:00', '' );
	$p2 = wc_get_product( $mp2 );
	AMK_Test::ok( $p2 && ! $p2->managing_stock() && $p2->is_in_stock() && $p2->is_purchasable(), 'No capacity set → unlimited places, not "Sold out"' );
} else {
	echo "  (skipped: WooCommerce is not active)\n";
}

/* ------------------------------------------------------------------ */
AMK_Test::section( '"Join class" button' );
AMK_Test::settings( array( 'term_start' => '', 'term_end' => '', 'join_minutes_before' => 15 ) );
$meet = 'https://meet.google.com/amk-test-join';
$grp  = AMK_Test::post( array( 'post_type' => 'amk_class_group', 'post_title' => 'AMK test group' ), array( '_amk_day' => 'monday', '_amk_start' => '17:00', '_amk_end' => '18:00', '_amk_meeting_url' => $meet ) );
$grp2 = AMK_Test::post( array( 'post_type' => 'amk_class_group', 'post_title' => 'AMK other group' ), array( '_amk_day' => 'monday', '_amk_start' => '17:00', '_amk_end' => '18:00', '_amk_meeting_url' => 'https://meet.google.com/amk-other' ) );
update_user_meta( $st, 'amk_class_groups', array( $grp ) );
update_user_meta( $other, 'amk_class_groups', array( $grp2 ) );
$free_in_group = AMK_Test::user( 'amk_free' );
update_user_meta( $free_in_group, 'amk_class_groups', array( $grp ) );
$monday = new DateTimeImmutable( 'next monday', wp_timezone() );
$at     = function ( $time ) use ( $monday ) {
	$t = new DateTimeImmutable( $monday->format( 'Y-m-d' ) . ' ' . $time, wp_timezone() );
	return function () use ( $t ) {
		return $t;
	};
};
$with_time = function ( $time, $uid ) use ( $at ) {
	$cb = $at( $time );
	add_filter( 'amk_now', $cb );
	amk_test_as( $uid );
	$h = amk_test_dashboard();
	remove_filter( 'amk_now', $cb );
	return $h;
};
$h = $with_time( '16:50', $st );
AMK_Test::ok( false !== strpos( $h, 'Join class' ) && false !== strpos( $h, $meet ), '10 minutes before: the group\'s student sees "Join class"' );
$h = $with_time( '16:30', $st );
AMK_Test::ok( false === strpos( $h, $meet ) && false !== strpos( $h, 'data-amk-reload-in="900"' ), '30 minutes before: no link yet; the page refreshes itself when it opens' );
$h = $with_time( '17:40', $st );
AMK_Test::ok( false !== strpos( $h, $meet ), 'During the class the link is still there' );
$h = $with_time( '18:10', $st );
AMK_Test::ok( false === strpos( $h, $meet ), 'After the class the link is gone' );
$h = $with_time( '16:50', $other );
AMK_Test::ok( false === strpos( $h, $meet ), 'A student of another group never sees this group\'s link' );
$h = $with_time( '16:50', $free_in_group );
AMK_Test::ok( false === strpos( $h, $meet ), 'An account that is not enrolled never sees the link' );
$h = $with_time( '16:50', $pa );
AMK_Test::ok( false === strpos( $h, $meet ) && false !== strpos( $h, 'Next live class' ), 'Parent sees the next class but not the link' );
amk_test_as( $admin_id );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Content updates' );
AMK_Test::ok( '1.0.10' === AMK_Content_Updates::newest( array( '1.0.9', '1.0.10', '1.0.2' ) ), 'Newest text update is found by version order: 1.0.10 is newer than 1.0.9 (1.0.10)' );
AMK_Test::ok( '0' === AMK_Content_Updates::newest( array() ), 'No versions: newest is 0' );
$home = amk_page_id( 'home' );
$raw  = $home ? get_post_meta( $home, '_elementor_data', true ) : '';
if ( $raw && false !== strpos( $raw, "This term's classes" ) ) {
	$prev = get_option( AMK_Content_Updates::OPTION );
	update_option( AMK_Content_Updates::OPTION, '0.9.0' );
	$cb = function ( $d ) {
		$d[ AMK_VERSION ] = array( array( 'old' => "This term's classes", 'new' => 'This term\'s classes (updated)' ) );
		return $d;
	};
	add_filter( 'amk_text_updates', $cb );
	$res = AMK_Content_Updates::apply();
	AMK_Test::ok( $res['changed'] >= 1, 'Text update changes the untouched default text' );
	AMK_Test::ok( false !== strpos( get_post_meta( $home, '_elementor_data', true ), '(updated)' ), 'Home page now shows the new text' );
	AMK_Content_Updates::undo();
	AMK_Test::ok( false === strpos( get_post_meta( $home, '_elementor_data', true ), '(updated)' ), 'Undo restores the page' );
	remove_filter( 'amk_text_updates', $cb );
	update_option( AMK_Content_Updates::OPTION, $prev );
	delete_option( 'amk_content_backup' );
} else {
	echo "  (skipped: run AMK Settings → Setup first)\n";
}

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Admin menus by category (1.0.2)' );
$tops = AMK_Admin::top_menus();
AMK_Test::eq( count( $tops ), 6, 'Six AMK top-level menus' );
$labels = wp_list_pluck( array_values( $tops ), 0 );
AMK_Test::eq( $labels, array( 'AMK Learning', 'AMK Classes', 'AMK Students', 'AMK Content', 'AMK Inbox', 'AMK Settings' ), 'Menus in order: Learning, Classes, Students, Content, Inbox, Settings' );
$caps_used = wp_list_pluck( array_values( $tops ), 1 );
AMK_Test::ok( ! in_array( 'manage_options', $caps_used, true ) && 6 === count( array_unique( $caps_used ) ), 'Each menu uses its own AMK capability, not manage_options' );
foreach ( array( 'amk_course' => 'edit.php?post_type=amk_course', 'amk_lesson' => 'edit.php?post_type=amk_course', 'amk_class_group' => 'edit.php?post_type=amk_class_group', 'amk_masterclass' => 'edit.php?post_type=amk_class_group', 'amk_testimonial' => 'edit.php?post_type=amk_testimonial', 'amk_faq' => 'edit.php?post_type=amk_testimonial', 'amk_enquiry' => 'edit.php?post_type=amk_enquiry', 'amk_subscriber' => 'edit.php?post_type=amk_enquiry' ) as $pt => $parent ) {
	$o = get_post_type_object( $pt );
	AMK_Test::eq( $o ? $o->show_in_menu : null, $parent, $pt . ' sits under ' . $tops[ $parent ][0] );
}
AMK_Test::eq( get_post_type_object( 'amk_enquiry' )->cap->create_posts, 'do_not_allow', 'Enquiries still cannot be created in wp-admin' );
foreach ( array( 'amk-overview' => 'page=amk', 'amk-video' => 'page=amk-video-links', 'amk-enquiries' => 'post_type=amk_enquiry', 'amk-subscribers' => 'post_type=amk_subscriber', 'amk-email-delivery' => 'page=amk-email', 'amk-feature-switches' => 'page=amk-features' ) as $old => $new ) {
	$saved = $_GET;
	$_GET  = array( 'page' => $old );
	$GLOBALS['pagenow'] = 'admin.php';
	$r = amk_test_run( array( 'AMK_Admin', 'legacy_redirects' ) );
	$_GET = $saved;
	AMK_Test::ok( 0 === strpos( $r, 'redirect:' ) && false !== strpos( $r, $new ), 'Old URL page=' . $old . ' redirects to ' . $new );
}
$enq = AMK_Test::post( array( 'post_type' => 'amk_enquiry', 'post_title' => 'Test enquiry', 'post_status' => 'private' ), array( '_amk_status' => 'new' ) );
$c   = AMK_Admin::inbox_counts( true );
AMK_Test::ok( $c['enquiries'] >= 1, 'Inbox bubble counts new enquiries' );
update_post_meta( $enq, '_amk_status', 'replied' );
$c2 = AMK_Admin::inbox_counts( true );
AMK_Test::eq( $c2['enquiries'], $c['enquiries'] - 1, 'A replied enquiry leaves the bubble' );
ob_start();
AMK_Admin::render_timetable();
$h = ob_get_clean();
AMK_Test::ok( false !== strpos( $h, 'Weekly class groups' ) && false !== strpos( $h, 'Upcoming masterclasses' ), 'Timetable screen shows class groups and masterclasses' );
ob_start();
AMK_Legal::render_admin();
$h = ob_get_clean();
AMK_Test::ok( false !== strpos( $h, '## 1. Bookings' ), 'Legal text screen shows the starter Terms, one "## " heading per section' );
$secs = AMK_Legal::from_text( "## One\nFirst [note]\n\nmore\n\n## Two\n<script>x</script>Second" );
AMK_Test::eq( count( $secs ), 2, 'Legal text: sections are read from "## " headings' );
AMK_Test::ok( false === strpos( $secs[1][1], '<script' ), 'Legal text: HTML is stripped' );
update_option( AMK_Legal::OPTION, array( 'terms' => array( 'sections' => $secs ) ) );
$p = AMK_Legal::presets();
AMK_Test::eq( $p['terms']['sections'][0][0], 'One', 'Edited Terms replace the starter text on the site' );
AMK_Test::ok( 'Privacy Policy' === $p['privacy']['title'] && count( $p['privacy']['sections'] ) > 3, 'Unedited documents keep the starter text' );
delete_option( AMK_Legal::OPTION );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'AMK Students screen: enrol, unenrol, class groups, parent link' );
$sm_id  = AMK_Caps::add_site_manager( 'Test Manager', 'amktest_sm_' . wp_generate_password( 6, false, false ) . '@example.test' );
AMK_Test::$users[] = $sm_id;
$st     = AMK_Test::user( 'amk_free' );
$par    = AMK_Test::user( 'amk_parent' );
$grp    = AMK_Test::post( array( 'post_type' => 'amk_class_group', 'post_title' => 'Test group' ), array( '_amk_day' => 'mon', '_amk_start' => '17:00', '_amk_end' => '18:00' ) );
$post_student = function ( $who, $target, $fields, $nonce_for = null ) {
	amk_test_as( $who );
	$saved_post = $_POST;
	$saved_req  = $_REQUEST;
	$_POST      = array_merge( array( 'user_id' => $target ), $fields );
	$_POST['_wpnonce'] = wp_create_nonce( 'amk_student_' . ( null === $nonce_for ? $target : $nonce_for ) );
	$_REQUEST   = $_POST;
	$r          = amk_test_run( array( 'AMK_Students', 'handle' ) );
	$_POST      = $saved_post;
	$_REQUEST   = $saved_req;
	return $r;
};
$r = $post_student( $sm_id, $st, array( 'op' => 'enrol', 'end' => gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) ) );
AMK_Test::ok( 0 === strpos( $r, 'redirect:' ) && AMK_Access::is_student( $st ), 'Site Manager enrols a student (nonce + capability)' );
AMK_Test::ok( in_array( 'amk_student', get_userdata( $st )->roles, true ), 'Enrolled account gets the student role' );
$r = $post_student( $sm_id, $st, array( 'op' => 'groups', 'groups' => array( $grp, 999999 ) ) );
AMK_Test::eq( AMK_Access::groups_of( $st ), array( $grp ), 'Class group saved (unknown ids ignored)' );
$r = $post_student( $sm_id, $st, array( 'op' => 'link_parent', 'parent_email' => get_userdata( $par )->user_email ) );
AMK_Test::ok( in_array( $st, AMK_Access::children_of( $par ), true ), 'Parent linked by email' );
$r = $post_student( $sm_id, $st, array( 'op' => 'link_parent', 'parent_email' => 'nobody@example.test' ) );
AMK_Test::ok( false !== strpos( rawurldecode( $r ), 'No parent account' ), 'Unknown parent email gives a clear message' );
$r = $post_student( $sm_id, $st, array( 'op' => 'unlink_parent', 'parent_id' => $par ) );
AMK_Test::ok( ! in_array( $st, AMK_Access::children_of( $par ), true ), 'Parent link removed' );
$r = $post_student( $sm_id, $st, array( 'op' => 'unenrol' ) );
AMK_Test::ok( ! AMK_Access::is_student( $st ) && in_array( 'amk_free', get_userdata( $st )->roles, true ), 'Unenrol returns the account to a free account' );
$r = $post_student( $sm_id, $st, array( 'op' => 'enrol' ), 12345 );
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && ! AMK_Access::is_student( $st ), 'Wrong nonce is refused' );
$other = AMK_Test::user( 'amk_free' );
$r = $post_student( $other, $st, array( 'op' => 'enrol' ) );
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && ! AMK_Access::is_student( $st ), 'A member cannot enrol anyone (capability check)' );
$r = $post_student( $sm_id, $admin_id, array( 'op' => 'unenrol' ) );
AMK_Test::ok( 0 === strpos( $r, 'die:' ), 'Staff accounts cannot be changed on this screen' );
amk_test_as( $sm_id );
$saved = $_GET;
$_GET  = array( 'page' => 'amk-students', 's' => get_userdata( $st )->user_login );
ob_start();
AMK_Students::render_page();
$h = ob_get_clean();
$_GET = $saved;
AMK_Test::ok( false !== strpos( $h, get_userdata( $st )->user_email ), 'Students list search finds the account' );
amk_test_as( $admin_id );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'AMK Site Manager role' );
$sm = get_userdata( $sm_id );
AMK_Test::ok( in_array( 'amk_site_manager', $sm->roles, true ), '"Create Site Manager user" makes an AMK Site Manager' );
AMK_Test::ok( amk_test_mail_to( $sm->user_email, 'Login Details' ) || amk_test_mail_to( $sm->user_email, 'password' ), 'WordPress set-password email sent' );
AMK_Test::ok( is_wp_error( AMK_Caps::add_site_manager( 'Again', $sm->user_email ) ), 'Same email cannot be used twice' );
foreach ( array_keys( AMK_Caps::caps() ) as $cap ) {
	AMK_Test::ok( user_can( $sm_id, $cap ), 'Site Manager has ' . $cap );
}
AMK_Test::ok( array_keys( AMK_Caps::caps() ) === AMK_Caps::cap_names(), 'Capability names match the labelled list (the early check uses the names alone)' );
$caps_sw_ok = array_keys( AMK_Caps::switches() ) === array_keys( AMK_Caps::switch_caps() );
foreach ( AMK_Caps::switches() as $k => $def ) {
	$caps_sw_ok = $caps_sw_ok && $def[1] === AMK_Caps::switch_caps()[ $k ];
}
AMK_Test::ok( $caps_sw_ok, 'Switch capabilities match the labelled switches' );
foreach ( array( 'manage_woocommerce', 'edit_shop_orders', 'edit_products', 'edit_shop_coupons', 'view_woocommerce_reports' ) as $cap ) {
	AMK_Test::ok( user_can( $sm_id, $cap ), 'Site Manager has WooCommerce ' . $cap );
}
foreach ( array( 'manage_options', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_plugins', 'delete_plugins', 'install_themes', 'switch_themes', 'edit_themes', 'edit_theme_options', 'create_users', 'promote_users', 'edit_users', 'delete_users', 'list_users', 'unfiltered_html', 'upload_files', 'edit_pages', 'edit_posts', 'amk_approve_testimonials', 'amk_email_delivery', 'import', 'export' ) as $cap ) {
	AMK_Test::ok( ! user_can( $sm_id, $cap ), 'Site Manager cannot ' . $cap );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
amk_test_as( $sm_id );
AMK_Test::ok( ! isset( get_editable_roles()['administrator'] ) && ! isset( get_editable_roles()['amk_site_manager'] ), 'Site Manager cannot give anyone the administrator or Site Manager role' );
$_POST = array( 'switch' => array( 'media' => '1' ), '_wpnonce' => wp_create_nonce( 'amk_site_manager_save' ) );
$_REQUEST = $_POST;
$r = amk_test_run( array( 'AMK_Caps', 'save_switches' ) );
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && ! user_can( $sm_id, 'upload_files' ), 'Only an administrator can change the Site Manager switches' );
$_POST = array( 'name' => 'X', 'email' => 'amktest_x@example.test', '_wpnonce' => wp_create_nonce( 'amk_site_manager_create' ) );
$_REQUEST = $_POST;
$r = amk_test_run( array( 'AMK_Caps', 'create_user' ) );
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && ! email_exists( 'amktest_x@example.test' ), 'A Site Manager cannot create users' );
$_POST = $_REQUEST = array();
$blocked = array(
	array( 'plugins.php', array() ), array( 'plugin-install.php', array() ), array( 'plugin-editor.php', array() ), array( 'themes.php', array() ),
	array( 'theme-editor.php', array() ), array( 'customize.php', array() ), array( 'nav-menus.php', array() ), array( 'widgets.php', array() ),
	array( 'users.php', array() ), array( 'user-new.php', array() ), array( 'user-edit.php', array( 'user_id' => 1 ) ), array( 'tools.php', array() ),
	array( 'import.php', array() ), array( 'export.php', array() ), array( 'site-health.php', array() ), array( 'options-general.php', array() ),
	array( 'options-permalink.php', array() ), array( 'options.php', array() ), array( 'update-core.php', array() ), array( 'edit.php', array() ),
	array( 'edit.php', array( 'post_type' => 'page' ) ), array( 'post-new.php', array() ), array( 'edit-comments.php', array() ), array( 'upload.php', array() ),
	array( 'admin.php', array( 'page' => 'wc-settings' ) ), array( 'admin.php', array( 'page' => 'wc-status' ) ), array( 'admin.php', array( 'page' => 'wc-addons' ) ),
	array( 'admin.php', array( 'page' => 'elementor' ) ), array( 'admin.php', array( 'page' => 'elementor-tools' ) ), array( 'admin.php', array( 'page' => 'amk-site-manager' ) ),
	array( 'admin.php', array( 'page' => 'wc-admin', 'path' => '/extensions' ) ), array( 'edit-tags.php', array( 'taxonomy' => 'category' ) ),
);
foreach ( $blocked as $b ) {
	AMK_Test::ok( ! AMK_Caps::screen_allowed( $b[0], $b[1] ), 'Blocked by URL: ' . $b[0] . ( $b[1] ? '?' . http_build_query( $b[1] ) : '' ) );
}
$allowed = array(
	array( 'index.php', array() ), array( 'profile.php', array() ), array( 'admin.php', array( 'page' => 'amk' ) ), array( 'admin.php', array( 'page' => 'amk-students' ) ),
	array( 'admin.php', array( 'page' => 'amk-features' ) ), array( 'admin.php', array( 'page' => 'amk-timetable' ) ), array( 'edit.php', array( 'post_type' => 'amk_course' ) ),
	array( 'edit.php', array( 'post_type' => 'amk_enquiry' ) ), array( 'post-new.php', array( 'post_type' => 'amk_faq' ) ), array( 'edit.php', array( 'post_type' => 'product' ) ),
	array( 'edit.php', array( 'post_type' => 'shop_coupon' ) ), array( 'admin.php', array( 'page' => 'wc-orders' ) ), array( 'admin.php', array( 'page' => 'wc-admin', 'path' => '/customers' ) ),
	array( 'admin.php', array( 'page' => 'wc-reports' ) ), array( 'edit-tags.php', array( 'taxonomy' => 'product_cat', 'post_type' => 'product' ) ),
);
foreach ( $allowed as $a ) {
	AMK_Test::ok( AMK_Caps::screen_allowed( $a[0], $a[1] ), 'Allowed: ' . $a[0] . ( $a[1] ? '?' . http_build_query( $a[1] ) : '' ) );
}
AMK_Test::ok( AMK_Caps::screen_allowed( 'options.php', array(), array( 'option_page' => 'amk_settings_group' ) ) && ! AMK_Caps::screen_allowed( 'options.php', array(), array( 'option_page' => 'general' ) ), 'options.php only for the AMK settings form' );
// Pretend this is a wp-admin request (the guard only runs in wp-admin).
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
set_current_screen( 'plugins' );
$GLOBALS['pagenow'] = 'plugins.php';
$r = amk_test_run( array( 'AMK_Caps', 'guard_screens' ) );
AMK_Test::ok( false !== strpos( $r, 'page=amk' ) && false !== strpos( $r, 'amk_blocked=1' ), 'Direct URL to a hidden screen redirects to the AMK Overview with a notice' );
amk_test_as( $admin_id );
$r = amk_test_run( array( 'AMK_Caps', 'guard_screens' ) );
AMK_Test::eq( $r, 'returned', 'Administrators are never redirected' );
$GLOBALS['pagenow'] = 'index.php';
$GLOBALS['current_screen'] = null;
update_option( AMK_Caps::OPTION, array( 'media' => 1, 'pages' => 1, 'testimonials' => 1, 'email' => 1 ) );
amk_test_as( $sm_id );
AMK_Test::ok( user_can( $sm_id, 'upload_files' ) && AMK_Caps::screen_allowed( 'upload.php', array() ), 'Switch on: Media Library allowed' );
$page = AMK_Test::post( array( 'post_type' => 'page', 'post_title' => 'SM page test' ) );
AMK_Test::ok( user_can( $sm_id, 'edit_post', $page ) && AMK_Caps::screen_allowed( 'post.php', array( 'post' => $page, 'action' => 'elementor' ) ), 'Switch on: pages can be edited (Elementor)' );
AMK_Test::ok( ! AMK_Caps::screen_allowed( 'post-new.php', array( 'post_type' => 'page' ) ), 'Even then, no new pages' );
AMK_Test::ok( user_can( $sm_id, 'amk_approve_testimonials' ) && user_can( $sm_id, 'amk_email_delivery' ), 'Switch on: testimonial approval and email delivery' );
update_option( AMK_Caps::OPTION, array() );
AMK_Test::ok( ! user_can( $sm_id, 'edit_post', $page ) && ! user_can( $sm_id, 'upload_files' ), 'Switches off again: no pages, no media' );
AMK_Test::ok( ! user_can( $sm_id, 'publish_post', AMK_Test::post( array( 'post_type' => 'amk_testimonial', 'post_title' => 'T', 'post_status' => 'pending' ) ) ), 'Without the switch a testimonial cannot be approved (published)' );
AMK_Test::ok( AMK_Caps::is_staff( $sm_id ) && ! AMK_Access::is_member( $sm ), 'Site Manager counts as staff, not a member' );
amk_test_as( $admin_id );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Feature switches (1.0.2)' );
$visitor_tag = 0;
$stu_f = AMK_Test::user( 'amk_free', array( 'user_pass' => 'Feat-pass-123' ) );
AMK_Students::enrol( $stu_f, '' );
$set_all = function ( $on ) {
	$v = array( 'on' => array(), 'msg' => array() );
	foreach ( array_keys( AMK_Features::defs() ) as $k ) {
		$v['on'][ $k ] = $on;
	}
	AMK_Features::update( $v );
};
$set_all( true );
foreach ( array_keys( AMK_Features::defs() ) as $k ) {
	AMK_Test::ok( ! AMK_Features::blocked( $k, 0 ) && ! AMK_Features::blocked( $k, $stu_f ), 'ON: "' . $k . '" works for visitors and members' );
}
$set_all( false );
foreach ( array_keys( AMK_Features::defs() ) as $k ) {
	AMK_Test::ok( AMK_Features::blocked( $k, 0 ) && AMK_Features::blocked( $k, $stu_f ) && ! AMK_Features::blocked( $k, $admin_id ) && ! AMK_Features::blocked( $k, $sm_id ), 'OFF: "' . $k . '" blocked for visitors and members, open for administrator and Site Manager' );
}
AMK_Test::eq( AMK_Features::message( 'login' ), 'Student accounts are opening soon.', 'Default message: login' );
AMK_Test::eq( AMK_Features::message( 'paid_courses' ), 'Courses are launching soon.', 'Default message: courses' );
AMK_Test::eq( AMK_Features::message( 'resource_purchases' ), 'Resources will be available to buy soon.', 'Default message: resources' );

// Login.
$login = get_userdata( $stu_f )->user_login;
$a = wp_authenticate( $login, 'Feat-pass-123' );
AMK_Test::ok( is_wp_error( $a ) && 'amk_feature_off' === $a->get_error_code(), 'Login OFF: a student cannot log in (wp_signon / wp-login.php)' );
AMK_Test::ok( ! AMK_Auth::is_locked( $login ), 'Login OFF: refused log ins do not count towards the lockout' );
$adm_pass_user = AMK_Test::user( 'administrator', array( 'user_pass' => 'Adm-pass-123' ) );
$a = wp_authenticate( get_userdata( $adm_pass_user )->user_login, 'Adm-pass-123' );
AMK_Test::ok( $a instanceof WP_User, 'Login OFF: an administrator can still log in' );
$a = wp_authenticate( $sm->user_login, 'wrong' );
AMK_Test::ok( is_wp_error( $a ) && 'amk_feature_off' !== $a->get_error_code(), 'Login OFF: a wrong password is still just a wrong password' );
amk_test_as( 0 );
$_POST = array( 'log' => $login, 'pwd' => 'Feat-pass-123', 'amk_nonce' => wp_create_nonce( 'amk_login' ) );
$r = amk_test_run( array( 'AMK_Auth', 'handle_login' ) );
AMK_Test::ok( false !== strpos( $r, 'amk_feature=login' ), 'Login OFF: direct POST to the login handler shows the message' );
// Sign up.
$em = 'amktest_signup_' . wp_generate_password( 5, false, false ) . '@example.test';
$_POST = array( 'amk_nonce' => wp_create_nonce( 'amk_register' ), 'name' => 'New Person', 'email' => $em, 'password' => 'Abcdefgh123', 'account_type' => 'parent', 'terms' => '1' );
$r = amk_test_run( array( 'AMK_Auth', 'handle_register' ) );
AMK_Test::ok( false !== strpos( $r, 'amk_feature=signup' ) && ! email_exists( $em ), 'Sign up OFF: direct POST creates no account' );
$e = apply_filters( 'registration_errors', new WP_Error(), 'x', $em );
AMK_Test::ok( $e->has_errors(), 'Sign up OFF: wp-login.php registration refused' );
$e = apply_filters( 'woocommerce_registration_errors', new WP_Error(), 'x', $em );
AMK_Test::ok( $e->has_errors(), 'Sign up OFF: WooCommerce account creation refused' );
// Public forms.
foreach ( array( 'enquiry' => 'contact', 'newsletter' => 'newsletter', 'review' => 'review' ) as $form => $feature ) {
	$before = count( get_posts( array( 'post_type' => array( 'amk_enquiry', 'amk_subscriber', 'amk_testimonial' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) );
	$_POST = array( 'amk_form' => $form, 'amk_token' => AMK_Test::token_ok( $form ), 'name' => 'A B', 'email' => 'amktest_f@example.test', 'message' => 'Hello there, a test.', 'topic' => 'other', 'consent' => '1', 'rating' => '5', 'review' => 'Great tutor test text' );
	$r = amk_test_run( array( 'AMK_Forms', 'handle' ) );
	$after = count( get_posts( array( 'post_type' => array( 'amk_enquiry', 'amk_subscriber', 'amk_testimonial' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) );
	AMK_Test::ok( false !== strpos( $r, 'amk_feature=' . $feature ) && $before === $after, ucfirst( $feature ) . ' OFF: direct POST is refused and nothing is saved' );
}
$_POST['amk_ajax'] = '1';
$_POST['amk_form'] = 'newsletter';
$json = null;
$cb   = function () use ( &$json ) {
	return function ( $m ) {
		throw new AMK_Test_Stop( 'die:' . $m );
	};
};
add_filter( 'wp_die_ajax_handler', $cb, PHP_INT_MAX );
add_filter( 'wp_doing_ajax', '__return_true' );
ob_start();
$r = amk_test_run( array( 'AMK_Forms', 'handle' ) );
$out = ob_get_clean();
remove_filter( 'wp_doing_ajax', '__return_true' );
remove_filter( 'wp_die_ajax_handler', $cb, PHP_INT_MAX );
$_POST = array();
$j = json_decode( $out, true );
AMK_Test::ok( isset( $j['data']['code'] ) && 'feature_off' === $j['data']['code'] && 'Our newsletter is launching soon.' === $j['data']['message'] && ! empty( $j['data']['contact'] ), 'AJAX answer carries the message and the Contact us link' );
// Dashboard, lessons, folders, downloads (direct URLs).
amk_test_as( $stu_f );
query_posts( array( 'page_id' => amk_page_id( 'dashboard' ) ) );
$r = amk_test_run( array( 'AMK_Features', 'direct_urls' ) );
AMK_Test::ok( false !== strpos( $r, 'amk_feature=dashboard' ), 'Student dashboard OFF: the dashboard URL shows the message' );
amk_test_as( $admin_id );
$r = amk_test_run( array( 'AMK_Features', 'direct_urls' ) );
AMK_Test::eq( $r, 'returned', 'Student dashboard OFF: an administrator can still open it' );
$free_course = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'Free course test' ), array( '_amk_access' => 'free_account' ) );
$paid_course = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'Paid course test' ), array( '_amk_access' => 'students' ) );
$free_l = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'Free lesson test' ), array( '_amk_course_id' => $free_course ) );
$paid_l = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'Paid lesson test' ), array( '_amk_course_id' => $paid_course ) );
AMK_Test::eq( AMK_Features::lesson_feature( $free_l ), 'free_courses', 'Lesson of a free course → Free courses switch' );
AMK_Test::eq( AMK_Features::lesson_feature( $paid_l ), 'paid_courses', 'Lesson of a member course → Paid courses switch' );
amk_test_as( $stu_f );
foreach ( array( $free_l => 'free_courses', $paid_l => 'paid_courses' ) as $l => $f ) {
	query_posts( array( 'p' => $l, 'post_type' => 'amk_lesson' ) );
	$r = amk_test_run( array( 'AMK_Features', 'direct_urls' ) );
	AMK_Test::ok( false !== strpos( $r, 'amk_feature=' . $f ), ucfirst( str_replace( '_', ' ', $f ) ) . ' OFF: the lesson URL shows the message' );
	$_POST = array( 'lesson' => $l, 'done' => '1', 'nonce' => wp_create_nonce( 'amk_lms' ) );
	$_REQUEST = $_POST;
	$r = amk_test_run( array( 'AMK_LMS', 'handle_progress' ) );
	AMK_Test::ok( false !== strpos( $r, 'amk_feature=' . $f ) && ! in_array( $l, AMK_LMS::completed( $stu_f ), true ), ucfirst( str_replace( '_', ' ', $f ) ) . ' OFF: direct POST of lesson progress refused' );
}
wp_reset_query();
$_GET = array( 'amk_file' => '1', '_wpnonce' => 'x' );
$r = amk_test_run( array( 'AMK_Features', 'direct_urls' ) );
AMK_Test::ok( false !== strpos( $r, 'amk_feature=private_folders' ), 'Private folders OFF: a file link shows the message' );
$_GET = array( 'amk_free_download' => '1' );
$r = amk_test_run( array( 'AMK_Features', 'direct_urls' ) );
AMK_Test::ok( false !== strpos( $r, 'amk_feature=free_downloads' ), 'Free downloads OFF: the download link shows the message' );
$_GET = array( 'amk_join' => '1' );
$r = amk_test_run( array( 'AMK_Features', 'direct_urls' ) );
AMK_Test::ok( false !== strpos( $r, 'amk_feature=paid_courses' ), 'Membership checkout OFF: the join link shows the message' );
$_GET = array();
$_POST = array( 'nonce' => wp_create_nonce( 'amk_folder' ) );
$_REQUEST = $_POST;
$r = amk_test_run( array( 'AMK_Folders', 'handle_upload' ) );
AMK_Test::ok( false !== strpos( $r, 'amk_feature=private_folders' ), 'Private folders OFF: direct upload POST refused' );
$_POST = $_REQUEST = array();
// WooCommerce.
if ( function_exists( 'wc_load_cart' ) ) {
	wc_load_cart();
	$mk = function ( $price, $meta = array() ) {
		$p = new WC_Product_Simple();
		$p->set_name( 'AMK test product ' . $price );
		$p->set_regular_price( (string) $price );
		$p->set_status( 'publish' );
		foreach ( $meta as $k => $v ) {
			$p->update_meta_data( $k, $v );
		}
		$id = $p->save();
		AMK_Test::$posts[] = $id;
		return $id;
	};
	$p_res  = $mk( 5 );
	$p_free = $mk( 0 );
	$p_mc   = $mk( 20, array( '_amk_masterclass_id' => 1 ) );
	$p_sub  = $mk( 30 );
	update_post_meta( $p_sub, '_wps_sfw_product', 'yes' );
	$kinds = array( $p_res => 'resource_purchases', $p_free => 'free_downloads', $p_mc => 'masterclass', $p_sub => 'paid_courses' );
	foreach ( $kinds as $pid => $f ) {
		AMK_Test::eq( AMK_Features::product_feature( $pid ), $f, 'Product kind → ' . $f );
	}
	foreach ( array( 0 => 'visitor', $stu_f => 'student', $admin_id => 'administrator' ) as $uid => $who ) {
		amk_test_as( $uid );
		foreach ( $kinds as $pid => $f ) {
			wc_clear_notices();
			$ok = AMK_Features::cart_validation( true, $pid );
			if ( $admin_id === $uid ) {
				AMK_Test::ok( $ok, ucfirst( str_replace( '_', ' ', $f ) ) . ' OFF: ' . $who . ' can still add to basket' );
			} else {
				AMK_Test::ok( ! $ok && false !== strpos( wp_json_encode( wc_get_notices( 'error' ) ), AMK_Features::message( $f ) ), ucfirst( str_replace( '_', ' ', $f ) ) . ' OFF: ' . $who . ' cannot add to basket (add-to-cart refused with the message)' );
			}
		}
	}
	amk_test_as( $stu_f );
	WC()->cart->empty_cart();
	WC()->cart->add_to_cart( $p_res );
	$errs = new WP_Error();
	AMK_Features::checkout_validation( array(), $errs );
	AMK_Test::ok( $errs->has_errors(), 'Resource purchases OFF: checkout refuses a basket filled earlier (direct POST to checkout)' );
	$set_all( true );
	$errs = new WP_Error();
	AMK_Features::checkout_validation( array(), $errs );
	AMK_Test::ok( ! $errs->has_errors(), 'Resource purchases ON: checkout goes ahead' );
	foreach ( $kinds as $pid => $f ) {
		AMK_Test::ok( AMK_Features::cart_validation( true, $pid ), ucfirst( str_replace( '_', ' ', $f ) ) . ' ON: student can add to basket' );
	}
	WC()->cart->empty_cart();
	wc_clear_notices();
	$set_all( false );
} else {
	echo "  (WooCommerce checks skipped: WooCommerce not active)\n";
}
// ON again: handlers go ahead.
$set_all( true );
amk_test_as( 0 );
$a = wp_authenticate( $login, 'Feat-pass-123' );
AMK_Test::ok( $a instanceof WP_User, 'Login ON: the student can log in' );
amk_test_as( $stu_f );
query_posts( array( 'page_id' => amk_page_id( 'dashboard' ) ) );
AMK_Test::eq( amk_test_run( array( 'AMK_Features', 'direct_urls' ) ), 'returned', 'Dashboard ON: the student can open it' );
query_posts( array( 'p' => $paid_l, 'post_type' => 'amk_lesson' ) );
AMK_Test::eq( amk_test_run( array( 'AMK_Features', 'direct_urls' ) ), 'returned', 'Paid courses ON: no message on the lesson URL' );
wp_reset_query();
amk_test_as( 0 );
$_POST = array( 'amk_form' => 'newsletter', 'amk_token' => AMK_Test::token_ok( 'newsletter' ), 'email' => 'bad' );
$r = amk_test_run( array( 'AMK_Forms', 'handle' ) );
AMK_Test::ok( false === strpos( $r, 'amk_feature=' ) && false !== strpos( $r, 'amk_code=bad_email' ), 'Newsletter ON: the form is processed normally' );
$_POST = array();
// Admin bar, message dialog, Launch everything.
$set_all( true );
$off = AMK_Features::stored();
$off['on']['login'] = false;
$off['msg']['login'] = 'Log in opens in September.';
AMK_Features::update( $off );
require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
amk_test_as( $admin_id );
$bar = new WP_Admin_Bar();
AMK_Features::admin_bar( $bar );
$node = $bar->get_node( 'amk-features' );
AMK_Test::ok( $node && 'Login is OFF for visitors' === $node->title, 'Admin bar for staff: "Login is OFF for visitors"' );
amk_test_as( $stu_f );
$bar = new WP_Admin_Bar();
AMK_Features::admin_bar( $bar );
AMK_Test::ok( ! $bar->get_node( 'amk-features' ), 'Members never see that admin-bar notice' );
amk_test_as( 0 );
$_GET = array( 'amk_feature' => 'login' );
ob_start();
AMK_Features::modal();
$h = ob_get_clean();
$_GET = array();
AMK_Test::ok( false !== strpos( $h, 'Log in opens in September.' ) && false !== strpos( $h, 'role="dialog"' ) && false !== strpos( $h, 'aria-modal="true"' ) && false !== strpos( $h, 'Contact us' ) && false === strpos( $h, ' hidden>' ), 'Direct URL with the message: an accessible dialog with the edited text and Contact us (works without JavaScript)' );
if ( ! wp_script_is( 'amk-front', 'registered' ) ) {
	wp_register_script( 'amk-front', 'https://example.test/amk.js', array(), '1', true );
}
AMK_Features::script_config();
$before = (array) wp_scripts()->get_data( 'amk-front', 'before' );
AMK_Test::ok( false !== strpos( implode( '', $before ), '"login"' ), 'Visitors\' page script knows Login is OFF (button clicks show the dialog)' );
amk_test_as( $sm_id );
$_POST = array( 'launch' => '1', '_wpnonce' => wp_create_nonce( 'amk_features_save' ) );
$_REQUEST = $_POST;
$r = amk_test_run( array( 'AMK_Features', 'save' ) );
$_POST = $_REQUEST = array();
AMK_Test::ok( 0 === strpos( $r, 'redirect:' ) && array() === AMK_Features::off_list(), '"Launch everything" turns every switch on' );
amk_test_as( $stu_f );
$_POST = array( 'on' => array(), '_wpnonce' => wp_create_nonce( 'amk_features_save' ) );
$_REQUEST = $_POST;
$r = amk_test_run( array( 'AMK_Features', 'save' ) );
$_POST = $_REQUEST = array();
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && array() === AMK_Features::off_list(), 'Members cannot change the switches' );
amk_test_as( $admin_id );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Vimeo 1.1.0: links and embed codes, AMK player only, id by AJAX, progress, Check video' );
amk_test_as( $admin_id );
$vm_formats = array(
	'https://vimeo.com/76979871'                                                       => array( '76979871', '' ),
	'vimeo.com/76979871'                                                               => array( '76979871', '' ),
	'https://vimeo.com/76979871/ab12cd34ef'                                            => array( '76979871', 'ab12cd34ef' ),
	'https://player.vimeo.com/video/76979871?h=AB12cd34ef&badge=0'                     => array( '76979871', 'ab12cd34ef' ),
	'<div style="padding:56.25% 0 0 0;position:relative;"><iframe src="https://player.vimeo.com/video/76979871?h=ab12cd34ef&amp;badge=0&amp;autopause=0" frameborder="0" allow="autoplay; fullscreen" title="x"></iframe></div><script src="https://player.vimeo.com/api/player.js"></script>' => array( '76979871', 'ab12cd34ef' ),
	'<iframe src="//player.vimeo.com/video/76979871" width="640"></iframe>'           => array( '76979871', '' ),
	'https://vimeo.com/showcase/11223344/video/76979871'                               => array( '76979871', '' ),
	'https://vimeo.com/groups/staffpicks/videos/76979871'                              => array( '76979871', '' ),
	'https://vimeo.com/channels/staffpicks/76979871'                                   => array( '76979871', '' ),
	'https://vimeo.com/manage/videos/76979871'                                         => array( '76979871', '' ),
	'https://vimeo.com/76979871/ab12cd34ef?share=copy'                                 => array( '76979871', 'ab12cd34ef' ),
	'76979871/ab12cd34ef'                                                              => array( '76979871', 'ab12cd34ef' ),
	'76979871'                                                                         => array( '76979871', '' ),
	'https://evil.example/vimeo.com/76979871'                                          => array( '', '' ),
	'https://vimeo.com.evil.example/76979871'                                          => array( '', '' ),
	'https://vimeo.com/channels/staffpicks'                                            => array( '', '' ),
);
$vm_bad = array();
foreach ( $vm_formats as $in => $want ) {
	$r = AMK_Video::parse_vimeo( $in );
	if ( array( $r['id'], $r['hash'] ) !== $want ) {
		$vm_bad[] = $in . ' → ' . $r['id'] . '/' . $r['hash'];
	}
}
AMK_Test::ok( ! $vm_bad, 'Vimeo: every link format gives the right id and private hash (vimeo.com/ID, /ID/HASH, player ?h=, full embed code, showcase, groups, channels, manage, bare id); other websites refused' . ( $vm_bad ? ' — ' . implode( '; ', $vm_bad ) : '' ) );
AMK_Test::eq( AMK_Video::clean_input( '<iframe src="https://player.vimeo.com/video/76979871?h=ab12cd34ef&amp;badge=0"></iframe>' ), 'https://player.vimeo.com/video/76979871?h=ab12cd34ef&badge=0', 'Pasted embed code becomes its address' );
AMK_Test::eq( AMK_Video::detect( '<iframe src="https://player.vimeo.com/video/76979871"></iframe>' ), 'vimeo', 'Pasted embed code is detected as Vimeo' );
$l_vm = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'L vm' ), array( '_amk_course_id' => get_post_meta( $l_stu, '_amk_course_id', true ) ) );
update_post_meta( $l_vm, AMK_Player::VIMEO_META, array( 'code' => 'x' ) );
AMK_Test::eq( AMK_Video::save( $l_vm, 'drive', '<div><iframe src="https://player.vimeo.com/video/76979871?h=ab12cd34ef&amp;badge=0" frameborder="0"></iframe></div>' ), '', 'Embed code saved (even with "Google Drive" chosen)' );
AMK_Test::ok( 'vimeo' === AMK_Video::provider( $l_vm ) && '76979871/ab12cd34ef' === get_post_meta( $l_vm, '_amk_video', true ) && array( 'id' => '76979871', 'hash' => 'ab12cd34ef' ) === AMK_Video::vimeo_parts( $l_vm ), 'Saved as Vimeo: id and hash' );
$vm_m = get_post_meta( $l_vm, AMK_Player::VIMEO_META, true );
AMK_Test::ok( '' === $vm_m || ( is_array( $vm_m ) && 'x' !== $vm_m['code'] && ! empty( $vm_m['time'] ) ), 'A new link clears the saved Vimeo details (asked again for the new video, 1.2.0: to read its length)' );
AMK_Test::ok( is_protected_meta( '_amk_video_input', 'post' ) && is_protected_meta( AMK_Player::VIMEO_META, 'post' ), 'Pasted link and Vimeo details are protected post meta' );
AMK_Test::ok( false !== stripos( AMK_Video::save( $l_vm, 'vimeo', 'https://vimeo.com/channels/staffpicks' ), 'Vimeo' ) && '76979871/ab12cd34ef' === get_post_meta( $l_vm, '_amk_video', true ), 'A Vimeo link without a video is refused and the old video kept' );
$admin_js = file_get_contents( AMK_DIR . 'assets/js/admin.js' );
AMK_Test::ok( false !== strpos( $admin_js, 'function cleanInput(' ) && false !== strpos( $admin_js, "'amk_vimeo_test'" ), 'admin.js: the link field shows "Detected" for embed codes too, and has the "Check video" button' );

// Fake answers from Vimeo (no network in tests).
$vm_http  = array();
$vm_reply = array( 'oembed' => 200, 'account' => 'enterprise', 'api' => 200, 'view' => 'disable', 'embed' => 'whitelist', 'download' => false, 'domains' => array( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ), 'like' => false, 'logo' => false );
$vm_ok    = $vm_reply;
$vm_fake  = function ( $pre, $args, $url ) use ( &$vm_http, &$vm_reply ) {
	if ( false === strpos( $url, 'vimeo.com' ) ) {
		return $pre;
	}
	$vm_http[] = array( $url, $args );
	if ( false !== strpos( $url, 'vimeo.com/api/oembed.json' ) ) {
		$code = $vm_reply['oembed'];
		$body = 200 === $code ? wp_json_encode( array( 'title' => 'Lesson <b>one</b>', 'account_type' => $vm_reply['account'], 'duration' => 62, 'thumbnail_url' => 'https://i.vimeocdn.com/video/452001751-x_1280' ) ) : '';
	} elseif ( false !== strpos( $url, '/privacy/domains' ) ) {
		$code = 200;
		$body = wp_json_encode( array( 'data' => array_map( function ( $d ) { return array( 'domain' => $d ); }, $vm_reply['domains'] ) ) );
	} else {
		$code = $vm_reply['api'];
		$body = wp_json_encode( array( 'name' => 'x', 'privacy' => array( 'view' => $vm_reply['view'], 'embed' => $vm_reply['embed'], 'download' => $vm_reply['download'] ), 'embed' => array( 'buttons' => array( 'like' => $vm_reply['like'], 'share' => $vm_reply['like'] ), 'logos' => array( 'vimeo' => $vm_reply['logo'] ) ) ) );
	}
	return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array() );
};
add_filter( 'pre_http_request', $vm_fake, 10, 3 );

// The lesson page: the AMK player box only, never the id or hash, for anyone.
$vm_page = function ( $uid ) use ( $l_vm ) {
	amk_test_as( $uid );
	$GLOBALS['post'] = get_post( $l_vm );
	return AMK_Hub::lesson_player( $l_vm );
};
$vm_stu = AMK_Test::user( 'amk_free' );
update_user_meta( $vm_stu, 'amk_manual_enrolled', '1' );
update_user_meta( $vm_stu, 'amk_manual_end', wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) );
AMK_Access::sync_user( $vm_stu );
$vm_par = AMK_Test::user( 'amk_parent' );
AMK_Access::link_parent( $vm_par, $vm_stu );
$vm_free = AMK_Test::user( 'amk_free' );
foreach ( array( 'custom player on' => 'on', 'custom player off' => 'off' ) as $label => $cp ) {
	AMK_Test::settings( array( 'custom_player' => $cp ) );
	$h = $vm_page( $vm_stu );
	AMK_Test::ok( false !== strpos( $h, 'data-amk-custom="vimeo"' ) && false !== strpos( $h, 'amk-player--vimeo' ) && false === strpos( $h, '76979871' ) && false === strpos( $h, 'ab12cd34ef' ) && false === stripos( $h, 'vimeo.com' ) && false === strpos( $h, '<iframe' ), "Enrolled student ({$label}): AMK player box, no Vimeo id, hash, address or iframe in the HTML" );
}
AMK_Test::settings( array( 'custom_player' => 'on' ) );
preg_match( '#data-amk-nonce="([^"]+)"#', $h, $m );
AMK_Test::ok( ! empty( $m[1] ) && wp_verify_nonce( $m[1], 'amk_player' ) && false !== strpos( $h, 'data-amk-lesson="' . $l_vm . '"' ) && false !== strpos( $h, 'aspect-ratio:16/9' ) && false !== strpos( $h, '<noscript>' ), 'Box: lesson, nonce, 16:9, a message without JavaScript' );
foreach ( array( 'visitor' => 0, 'free account' => $vm_free, 'parent' => $vm_par ) as $who => $uid ) {
	$h = $vm_page( $uid );
	AMK_Test::ok( false !== strpos( $h, 'amk-player--locked' ) && false === strpos( $h, '76979871' ) && false === strpos( $h, 'data-amk-custom' ) && false === stripos( $h, 'vimeo' ), "Vimeo locked for {$who}: the lock card only, nothing about the video" );
}

// AJAX: the id only for people who may watch.
$vm_src = function ( $uid, $nonce = null, $lesson = null ) use ( $pk_ajax, $l_vm ) {
	amk_test_as( $uid );
	return $pk_ajax( array( 'AMK_Player', 'ajax_vimeo_source' ), array( 'nonce' => null === $nonce ? wp_create_nonce( 'amk_player' ) : $nonce, 'lesson' => null === $lesson ? $l_vm : $lesson ) );
};
$ip_vm                  = $_SERVER['REMOTE_ADDR'];
$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );
$j = $vm_src( $vm_stu );
AMK_Test::ok( ! empty( $j['success'] ) && '76979871' === $j['data']['id'] && 'ab12cd34ef' === $j['data']['hash'] && 0 === strpos( $j['data']['poster'], 'https://i.vimeocdn.com/' ) && true === $j['data']['save'], 'Source: an enrolled student gets the id, hash and poster' );
foreach ( array( 'visitor' => 0, 'free account' => $vm_free, 'parent' => $vm_par ) as $who => $uid ) {
	$j = $vm_src( $uid );
	AMK_Test::ok( empty( $j['success'] ) && 'access' === $j['data']['code'] && false === strpos( wp_json_encode( $j ), '76979871' ), "Source: {$who} is refused, no id" );
}
$j = $vm_src( $vm_stu, 'bad' );
AMK_Test::ok( empty( $j['success'] ) && 'nonce' === $j['data']['code'], 'Source: wrong nonce refused' );
$j = $vm_src( $vm_stu, null, $l_stu );
AMK_Test::ok( empty( $j['success'] ) && 'invalid' === $j['data']['code'], 'Source: only for Vimeo lessons (no Drive id through this door)' );
$l_vm_pub = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'L vm pub' ), array( '_amk_course_id' => get_post_meta( $l_pub, '_amk_course_id', true ) ) );
AMK_Video::save( $l_vm_pub, 'vimeo', 'https://vimeo.com/76979871' );
$j = $vm_src( 0, null, $l_vm_pub );
AMK_Test::ok( amk_user_has_access( 0, $l_vm_pub ) && ! empty( $j['success'] ) && '76979871' === $j['data']['id'] && false === $j['data']['save'] && 0 == $j['data']['resume'], 'Source: a visitor gets a lesson open to everyone (nothing saved for visitors)' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_vimeo_progress' ), array( 'nonce' => wp_create_nonce( 'amk_player' ), 'lesson' => $l_vm_pub, 'pos' => 10, 'dur' => 60, 'seen' => str_repeat( '1', 100 ) ) );
AMK_Test::ok( empty( $j['success'] ) && 'nonce' === $j['data']['code'], 'Progress: visitors cannot save' );

// Progress: saved, merged, resumed.
amk_test_as( $vm_stu );
$seen1 = str_repeat( '1', 30 ) . str_repeat( '0', 70 );
$j     = $pk_ajax( array( 'AMK_Player', 'ajax_vimeo_progress' ), array( 'nonce' => wp_create_nonce( 'amk_player' ), 'lesson' => $l_vm, 'pos' => '18.44', 'dur' => '61.85', 'seen' => $seen1 ) );
AMK_Test::ok( ! empty( $j['success'] ) && 30 === $j['data']['watched'], 'Progress: saved (30% watched)' );
$seen2 = str_repeat( '0', 50 ) . str_repeat( '1', 50 );
$pk_ajax( array( 'AMK_Player', 'ajax_vimeo_progress' ), array( 'nonce' => wp_create_nonce( 'amk_player' ), 'lesson' => $l_vm, 'pos' => '40', 'dur' => '61.85', 'seen' => $seen2 . '<script>' ) );
$p = AMK_Player::vimeo_progress( $vm_stu, $l_vm );
AMK_Test::ok( 80 === substr_count( $p['seen'], '1' ) && 100 === strlen( $p['seen'] ) && 40.0 === $p['pos'], 'Progress: parts watched in different visits add up (never lost), clean 100-character record' );
AMK_Player::save_vimeo_progress( $vm_stu, $l_vm, 9999, 61.85, '' );
AMK_Test::ok( 61.9 === AMK_Player::vimeo_progress( $vm_stu, $l_vm )['pos'] && 80 === substr_count( AMK_Player::vimeo_progress( $vm_stu, $l_vm )['seen'], '1' ), 'Progress: position kept within the video length' );
AMK_Player::save_vimeo_progress( $vm_stu, $l_vm, 40, 61.85, '' );
$j = $vm_src( $vm_stu );
AMK_Test::ok( 40.0 === (float) $j['data']['resume'] && 80 === $j['data']['watched'] && 80 === substr_count( $j['data']['seen'], '1' ), 'Source: returns where the student stopped and what they watched (resume)' );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_vimeo_progress' ), array( 'nonce' => wp_create_nonce( 'amk_player' ), 'lesson' => $l_vm, 'pos' => 1, 'dur' => 60, 'seen' => '' ) );
amk_test_as( $vm_free );
$j = $pk_ajax( array( 'AMK_Player', 'ajax_vimeo_progress' ), array( 'nonce' => wp_create_nonce( 'amk_player' ), 'lesson' => $l_vm, 'pos' => 1, 'dur' => 60, 'seen' => '' ) );
AMK_Test::ok( empty( $j['success'] ) && 'access' === $j['data']['code'] && null === AMK_Player::vimeo_progress( $vm_free, $l_vm ), 'Progress: someone without access cannot save' );
$all = array();
for ( $i = 1; $i <= 305; $i++ ) {
	$all[ 900000 + $i ] = array( 'pos' => 1, 'dur' => 2, 'seen' => '', 't' => $i );
}
update_user_meta( $vm_free, AMK_Player::VIMEO_PROG, $all );
AMK_Player::save_vimeo_progress( $vm_free, $l_vm, 1, 60, '' );
$all = get_user_meta( $vm_free, AMK_Player::VIMEO_PROG, true );
AMK_Test::ok( 300 === count( $all ) && isset( $all[ $l_vm ] ) && ! isset( $all[ 900001 ] ), 'Progress: keeps the 300 most recent lessons' );
$_SERVER['REMOTE_ADDR'] = $ip_vm;

// Front-end code.
$js  = file_get_contents( AMK_DIR . 'assets/js/amk.js' );
$css = file_get_contents( AMK_DIR . 'assets/css/amk.css' );
foreach ( array( 'controls: false', 'title: false', 'byline: false', 'portrait: false', 'badge: false', 'vimeo_logo: false', 'pip: false', 'dnt: true', 'transparent: false', 'customControls: true', 'playsinline: true', 'airplay: false', 'chromecast: false' ) as $want ) {
	if ( false === strpos( $js, $want ) ) {
		$vm_bad[] = $want;
	}
}
AMK_Test::ok( ! $vm_bad, 'amk.js: Vimeo embedded with controls=0, title=0, byline=0, portrait=0, badge=0, vimeo_logo=0, pip=0, dnt=1, transparent=0, no AirPlay/Chromecast, playsinline' . ( $vm_bad ? ' — missing ' . implode( ', ', $vm_bad ) : '' ) );
AMK_Test::ok( false !== strpos( $js, "opts.controls = [ 'play-large', 'rewind', 'play', 'fast-forward', 'progress', 'current-time', 'duration', 'mute', 'volume', 'captions', 'settings', 'fullscreen' ];" ) && false !== strpos( $js, 'options: [ 0.75, 1, 1.25, 1.5, 2 ]' ) && false !== strpos( $js, 'opts.seekTime = 10;' ), 'amk.js: Vimeo course controls only (play, ±10 s, progress, time, volume, captions, speed 0.75–2, full screen)' );
AMK_Test::ok( false !== strpos( $js, "'amk_vimeo_source'" ) && false !== strpos( $js, "[ 'click', 'auxclick', 'keydown' ].forEach" ) && false !== strpos( $js, 'amk-vm-shield' ) && false !== strpos( $js, "qsa( root, '[data-amk-custom]:not([data-amk-custom=\"vimeo\"])' )" ) && false !== strpos( $js, 'initCustomPlayer, initVimeo, initTheatre' ), 'amk.js: id asked for by AJAX, links to vimeo.com blocked, shield added, Vimeo kept out of the Drive/YouTube player code' );
AMK_Test::ok( false === strpos( $js, "'amk_vimeo_progress'" ) && false !== strpos( $js, 'Watched time, resume and the completion rules: initWatch (1.2.0).' ), 'amk.js: Vimeo progress, resume and "Mark complete" now go through the watch-time tracker (1.2.0)' );
AMK_Test::ok( (bool) preg_match( '#\.amk \.amk-player--vimeo \.amk-vm-shield \{ position: absolute; inset: 0; z-index: 2; background: transparent;#', $css ) && false !== strpos( $css, '.amk .amk-player--vimeo .plyr__video-embed iframe { pointer-events: none; }' ) && false !== strpos( $css, '.amk .amk-player--vimeo .plyr__controls, .amk .amk-player--vimeo .plyr__control--overlaid, .amk .amk-player--vimeo .plyr__captions { z-index: 3; }' ), 'Stylesheet: transparent shield over Vimeo, under the AMK controls; Vimeo\'s frame takes no taps' );
AMK_Test::ok( AMK_Player::valid_reason( 'vm-timeout' ) && AMK_Player::valid_reason( 'vm-privacy' ) && AMK_Player::valid_reason( 'vm-source' ) && AMK_Player::valid_reason( 'vm-playback' ) && ! AMK_Player::valid_reason( 'vm-<x>' ), 'Log: Vimeo reasons accepted' );
$inline = implode( '', (array) wp_scripts()->get_data( 'amk-front', 'before' ) );
AMK_Test::ok( false !== strpos( $inline, '"vm":' ) && false !== strpos( $inline, 'Carrying on from' ), 'Player texts for Vimeo (loading, errors, resume, Mark complete note)' );

// Settings: token masked, admins only; "Check video".
amk_test_as( $admin_id );
AMK_Test::eq( AMK_Settings::defaults()['vimeo_token'], '', 'No Vimeo token by default' );
AMK_Test::settings( array( 'vimeo_token' => 'vmtok_secret_0123456789abcdef' ) );
$vm_http = array();
$c       = AMK_Player::vimeo_check( $l_vm );
$urls    = wp_list_pluck( $vm_http, 0 );
AMK_Test::ok( 'ok' === $c['status'] && in_array( 'https://api.vimeo.com/videos/76979871:ab12cd34ef?fields=name,privacy,embed', $urls, true ) && 'bearer vmtok_secret_0123456789abcdef' === $vm_http[1][1]['headers']['Authorization'], 'Check video: oEmbed, then the API with the token (unlisted video read as id:hash)' . ( 'ok' === $c['status'] ? '' : ' — ' . wp_json_encode( array( $c, $urls ) ) ) );
AMK_Test::ok( false !== strpos( wp_json_encode( $c['items'] ), 'Downloads are off' ) && false !== strpos( wp_json_encode( $c['items'] ), 'Specific domains' ) && is_array( get_post_meta( $l_vm, AMK_Player::VIMEO_CHECK, true ) ), 'Check video: settings read and saved for the Video links screen' );
$vm_reply = array_merge( $vm_reply, array( 'download' => true, 'view' => 'anybody', 'embed' => 'private', 'like' => true, 'logo' => true ) );
$c        = AMK_Player::vimeo_check( $l_vm );
$txt      = wp_json_encode( $c['items'] );
AMK_Test::ok( 'fail' === $c['status'] && false !== strpos( $txt, 'Downloads are on' ) && false !== strpos( $txt, 'public on vimeo.com' ) && false !== strpos( $txt, 'Nowhere' ) && false !== strpos( $txt, 'Like, Share' ) && false !== strpos( $txt, 'logo is switched on' ), 'Check video warns: downloads on, public, embedding off, Like/Share on, logo on' );
$vm_reply = array_merge( $vm_reply, array( 'embed' => 'whitelist', 'domains' => array( 'someone-else.example' ), 'view' => 'disable', 'download' => false ) );
$c        = AMK_Player::vimeo_check( $l_vm );
AMK_Test::ok( 'fail' === $c['status'] && false !== strpos( wp_json_encode( $c['items'] ), 'is not on the list' ), 'Check video: this website missing from "Specific domains" → cannot play' );
$vm_reply = array_merge( $vm_reply, array( 'account' => 'basic', 'domains' => $vm_ok['domains'], 'api' => 401 ) );
$c        = AMK_Player::vimeo_check( $l_vm );
$txt      = wp_json_encode( $c['items'] );
AMK_Test::ok( false !== strpos( $txt, 'Free Vimeo plan' ) && false !== strpos( $txt, 'token is not valid' ), 'Check video: free plan explained honestly; a wrong token is reported' );
$vm_reply = array_merge( $vm_reply, array( 'oembed' => 404 ) );
$c        = AMK_Player::vimeo_check( $l_vm );
AMK_Test::ok( 'fail' === $c['status'] && false !== strpos( wp_json_encode( $c['items'] ), 'cannot find this video' ), 'Check video: video missing or private → cannot play' );
$vm_reply = array_merge( $vm_reply, array( 'oembed' => 403 ) );
$c        = AMK_Player::vimeo_check( $l_vm );
AMK_Test::ok( 'fail' === $c['status'] && false !== strpos( AMK_Player::vimeo_status_html( $l_vm ), 'Vimeo – cannot play yet' ), 'Check video: not allowed on this website → Video links says it cannot play yet' );
$vm_reply = $vm_ok;
AMK_Player::vimeo_check( $l_vm );
$vm_http = array();
$m1      = AMK_Player::vimeo_meta( $l_vm );
AMK_Test::ok( ! $vm_http && 'ok' === $m1['code'], 'Vimeo details are saved (no call to Vimeo on every page)' );
$fields = AMK_Settings::fields();
$_GET   = array( 'page' => 'amk-settings', 'tab' => 'video' );
ob_start();
AMK_Settings::render_page();
$sp   = ob_get_clean();
$_GET = array();
AMK_Test::ok( isset( $fields['video']['fields']['vimeo_token'] ) && 'password' === $fields['video']['fields']['vimeo_token'][0] && false === strpos( $sp, 'vmtok_secret_0123456789abcdef' ) && (bool) preg_match( '#<input type="password" id="[^"]*" name="[^"]*\[vimeo_token\]" value=""#', $sp ), 'Settings: the Vimeo token is a masked field, never printed in the page' );
AMK_Test::ok( false !== strpos( $sp, 'data-amk-vimeo-test' ) && false !== strpos( $sp, 'Embed presets' ), 'Settings → Video: Vimeo steps (embed preset) and the "Check video" box' );
$vm_t = function ( $uid, $post ) use ( $pk_ajax ) {
	amk_test_as( $uid );
	return $pk_ajax( array( 'AMK_Player', 'ajax_vimeo_test' ), $post );
};
$j = $vm_t( $admin_id, array( 'nonce' => wp_create_nonce( 'amk_vimeo_test' ), 'lesson' => $l_vm, 'token' => '' ) );
AMK_Test::ok( ! empty( $j['success'] ) && false !== strpos( $j['data']['html'], 'ready for the AMK player' ) && false === strpos( $j['data']['html'], 'vmtok_secret' ), 'Check video (settings): result shown, token never sent back' . ( ! empty( $j['success'] ) && false !== strpos( $j['data']['html'], 'ready for the AMK player' ) ? '' : ' — ' . wp_json_encode( $j ) ) );
$j = $vm_t( $vm_stu, array( 'nonce' => wp_create_nonce( 'amk_vimeo_test' ), 'lesson' => $l_vm, 'token' => '' ) );
AMK_Test::ok( empty( $j['success'] ), 'Check video: students cannot use it' );
$j = $vm_t( $admin_id, array( 'nonce' => 'bad', 'lesson' => $l_vm ) );
AMK_Test::ok( null === $j || empty( $j['success'] ), 'Check video: wrong nonce refused' );
$j = $vm_t( $admin_id, array( 'nonce' => wp_create_nonce( 'amk_vimeo_test' ), 'lesson' => $l_stu ) );
AMK_Test::ok( empty( $j['success'] ) && false !== strpos( $j['data']['html'], 'Vimeo video' ), 'Check video: only lessons with a Vimeo video' );
remove_filter( 'pre_http_request', $vm_fake, 10 );
AMK_Test::settings( array( 'vimeo_token' => '' ) );

/* ------------------------------------------------------------------ */
AMK_Test::section( 'Watch-time tracking (1.2.0)' );
global $wpdb;
$wt_cols = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}amk_watch" ); // phpcs:ignore WordPress.DB
AMK_Test::ok( ! array_diff( array( 'user_id', 'lesson_id', 'watched_ranges', 'watched_seconds', 'percent', 'last_position', 'first_watched', 'last_watched', 'completed_at', 'completion_method' ), $wt_cols ), 'Table {prefix}amk_watch with user_id, lesson_id, watched_ranges, watched_seconds, percent, last_position, first/last watched, completed_at, completion_method' );

// Ranges.
AMK_Test::eq( AMK_Watch::merge( array( array( 10, 12 ), array( 0, 5 ), array( 3, 8 ), array( 12, 15 ) ) ), array( array( 0, 8 ), array( 10, 15 ) ), 'Merge: overlapping and touching ranges join, in order' );
AMK_Test::eq( AMK_Watch::merge( array( array( 5, 5 ), array( 9, 4 ), 'x', array( 'a' ) ) ), array(), 'Merge: empty, backwards and broken ranges dropped' );
AMK_Test::eq( AMK_Watch::total( array( array( 0, 8 ), array( 10, 15 ) ) ), 13, 'Total of merged ranges' );
AMK_Test::eq( AMK_Watch::furthest( array( array( 0, 8 ), array( 10, 15 ) ) ), 15, 'Furthest point watched' );
$wt_clean = AMK_Watch::clean_ranges( array( array( -5, 3.2 ), array( 50, 500 ), array( 'x', 'y' ), 'bad', array( 7.6, 9.4 ) ), 100 );
AMK_Test::eq( $wt_clean, array( array( 0, 3 ), array( 50, 100 ), array( 8, 9 ) ), 'Browser ranges: numbers only, rounded inwards, inside 0 … length' );
AMK_Test::ok( count( AMK_Watch::clean_ranges( array_fill( 0, 500, array( 1, 2 ) ), 100 ) ) <= 200, 'At most 200 ranges per heartbeat' );

// Lengths.
foreach ( array( '12:30' => 750, '1:02:03' => 3723, '45' => 45, '1h 2m 3s' => 3723, '12 min' => 720, '' => 0, 'soon' => 0 ) as $in => $want ) {
	AMK_Test::eq( AMK_Watch::parse_duration( $in ), $want, "Length \"{$in}\" read as {$want} s" );
}
AMK_Test::eq( AMK_Watch::clock( 3723 ), '1:02:03', 'Clock: 1:02:03' );
AMK_Test::eq( AMK_Watch::clock( 860 ), '14:20', 'Clock: 14:20' );
AMK_Test::eq( AMK_Watch::parse_hms( '0', '19', '30' ), 1170, 'Video playback time 00:19:30 = 1170 s' );
AMK_Test::eq( AMK_Watch::parse_hms( '', '', '' ), 0, 'Video playback time left empty = not known' );
AMK_Test::ok( is_wp_error( AMK_Watch::parse_hms( '0', '75', '0' ) ) && is_wp_error( AMK_Watch::parse_hms( '0', '1', '60' ) ) && is_wp_error( AMK_Watch::parse_hms( '24', '0', '0' ) ) && is_wp_error( AMK_Watch::parse_hms( 'a', '1', '0' ) ) && is_wp_error( AMK_Watch::parse_hms( '0', '-1', '0' ) ), 'Video playback time refused: minutes 75, seconds 60, 24 hours, letters, negative' );
AMK_Test::eq( AMK_Watch::iso_seconds( 'PT1H2M3S' ), 3723, 'YouTube ISO length PT1H2M3S' );

$wt_c   = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'WT course' ), array( '_amk_access' => 'free', '_amk_login' => 'none' ) );
$wt_l   = array();
foreach ( array( 'a' => 'drive', 'b' => 'drive', 'c' => '', 'v' => 'vimeo', 'y' => 'youtube', 'n' => 'bunny' ) as $k => $prov ) {
	$wt_l[ $k ] = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'WT ' . $k, 'menu_order' => count( $wt_l ) + 1 ), array( '_amk_course_id' => $wt_c ) );
}
update_post_meta( $wt_l['a'], '_amk_video_provider', 'drive' );
update_post_meta( $wt_l['a'], '_amk_video', '1AmkWtVideoA000000000000000000001' );
update_post_meta( $wt_l['b'], '_amk_video_provider', 'drive' );
update_post_meta( $wt_l['b'], '_amk_video', '1AmkWtVideoB000000000000000000002' );
update_post_meta( $wt_l['v'], '_amk_video_provider', 'vimeo' );
update_post_meta( $wt_l['v'], '_amk_video', '76979871' );
update_post_meta( $wt_l['y'], '_amk_video_provider', 'youtube' );
update_post_meta( $wt_l['y'], '_amk_video', 'aqz-KE-bpKQ' );
update_post_meta( $wt_l['n'], '_amk_video_provider', 'bunny' );
update_post_meta( $wt_l['n'], '_amk_video', '12345/0b7a3c52-1d2e-4f3a-9b8c-1234567890ab' );
AMK_Watch::set_duration( $wt_l['a'], 100, 'manual' );
AMK_Watch::set_duration( $wt_l['b'], 100, 'manual' );
AMK_Test::ok( 100 === AMK_Watch::duration( $wt_l['a'] ) && 'manual' === AMK_Watch::duration_source( $wt_l['a'] ) && '1:40' === get_post_meta( $wt_l['a'], '_amk_duration', true ), 'Length saved in seconds, with its source and the clock text' );
AMK_Test::eq( array( AMK_Watch::kind( $wt_l['a'] ), AMK_Watch::kind( $wt_l['c'] ), AMK_Watch::kind( $wt_l['n'] ) ), array( AMK_Player::mode( $wt_l['a'], 'drive' ) ? 'api' : 'estimate', '', 'api' ), 'Kind: Drive (AMK player or estimate), no video, Bunny (player.js)' );

$wt_s   = AMK_Test::user( 'subscriber' );
$wt_s2  = AMK_Test::user( 'subscriber' );
$wt_t0  = time();
$wt_st  = AMK_Watch::start( $wt_s, $wt_l['a'], $wt_t0 );
$wt_sid = $wt_st['sid'];
AMK_Test::ok( (bool) preg_match( '/^[a-f0-9]{16}$/', $wt_sid ) && 0 === $wt_st['watched'] && 90 === $wt_st['min'] && false === $wt_st['can'], 'Start: a page session, nothing watched, minimum 90%, "Mark complete" locked' );
AMK_Test::ok( 0 === strpos( $wt_st['message'], 'Press play: your progress is saved as you watch.' ) && false !== strpos( $wt_st['message'], ( 'api' === $wt_st['kind'] ? 'Watch at least 90% to complete this lesson.' : 'Keep this video open for at least 90% of its length' ) ), 'First message: press play, and the minimum' );
$wt_b = AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 1, 'ranges' => array( array( 0, 30 ) ), 'pos' => 30 ), $wt_t0 + 30 );
AMK_Test::ok( 30 === $wt_b['watched'] && 30 === $wt_b['percent'] && 30 === $wt_b['position'] && empty( $wt_b['ignored'] ), 'Heartbeat: 0:00–0:30 played in 30 s → 30 s, 30%' );
$wt_b = AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 2, 'ranges' => array( array( 60, 70 ) ), 'pos' => 70 ), $wt_t0 + 40 );
AMK_Test::eq( $wt_b['watched'], 40, 'Seeking forward to 1:00: the skipped part does not count (only 1:00–1:10 is added)' );
$wt_b = AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 3, 'ranges' => array( array( 0, 30 ) ) ), $wt_t0 + 70 );
AMK_Test::eq( $wt_b['watched'], 40, 'Watching 0:00–0:30 again is not counted twice' );
$wt_b = AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 4, 'ranges' => array( array( 30, 50 ) ) ), $wt_t0 + 80 );
AMK_Test::ok( 60 === $wt_b['watched'] && empty( $wt_b['ignored'] ), '2× speed: 20 s of video in 10 s counts in full' );
$wt_b = AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 5, 'ranges' => array( array( 70, 100 ) ), 'percent' => 100, 'watched' => 100, 'watched_seconds' => 100 ), $wt_t0 + 85 );
AMK_Test::ok( 75 === $wt_b['watched'] && 75 === $wt_b['percent'] && 'too-fast' === $wt_b['ignored'], 'Impossible jump: 30 s of video in 5 s is cut to 2× + 5 s (15 s); a "percent: 100" sent by the browser is ignored' );
$wt_b = AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 5, 'ranges' => array( array( 85, 100 ) ) ), $wt_t0 + 200 );
AMK_Test::ok( 'replay' === $wt_b['ignored'] && 75 === $wt_b['watched'], 'Heartbeat replay (same number) changes nothing' );
$wt_b = AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 4, 'ranges' => array( array( 85, 100 ) ) ), $wt_t0 + 200 );
AMK_Test::ok( 'replay' === $wt_b['ignored'] && 75 === $wt_b['watched'], 'An older heartbeat sent late changes nothing' );
AMK_Test::ok( is_wp_error( AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => 'deadbeefdeadbeef', 'seq' => 9, 'ranges' => array( array( 85, 100 ) ) ), $wt_t0 + 300 ) ), 'Unknown page session refused' );
AMK_Test::ok( is_wp_error( AMK_Watch::beat( $wt_s2, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 9, 'ranges' => array( array( 85, 100 ) ) ), $wt_t0 + 300 ) ), 'Another student cannot use this session' );
$wt_b = AMK_Watch::beat( $wt_s, $wt_l['a'], array( 'sid' => $wt_sid, 'seq' => 6, 'ranges' => array( array( 50, 60 ), array( 75, 99 ), array( 99, 400 ) ), 'pos' => 9999 ), $wt_t0 + 400 );
AMK_Test::ok( 100 === $wt_b['watched'] && 100 === $wt_b['percent'] && 100 === $wt_b['position'], 'Capped at the length (ranges, position): 100 s of 100 s, 100%' );
AMK_Test::ok( $wt_b['can'] && false !== strpos( $wt_b['message'], 'You can mark this lesson complete.' ), '"Mark complete" unlocked at the minimum' );
$wt_row = AMK_Watch::get( $wt_s, $wt_l['a'] );
AMK_Test::ok( $wt_row['first_watched'] && $wt_row['last_watched'] && ! $wt_row['completed_at'], 'First and last watched saved' );

// Message wording (the example from the brief).
$wt_m = AMK_Watch::message( array( 'watched_seconds' => 860, 'percent' => 73, 'estimated' => false, 'lesson_id' => $wt_l['a'] ), 1170, AMK_Watch::rules( $wt_c ), false, 'api' );
AMK_Test::eq( $wt_m, 'Watched 14:20 of 19:30 (73%). Watch at least 90% to complete this lesson.', 'Student message' );

// Completion rules.
$wt_st2 = AMK_Watch::start( $wt_s2, $wt_l['a'], $wt_t0 );
AMK_Watch::beat( $wt_s2, $wt_l['a'], array( 'sid' => $wt_st2['sid'], 'seq' => 1, 'ranges' => array( array( 0, 50 ) ) ), $wt_t0 + 60 );
AMK_Test::ok( ! AMK_Watch::can_complete( $wt_s2, $wt_l['a'] ), 'Rule: 50% watched → may not complete' );
update_post_meta( $wt_c, '_amk_watch_min', 50 );
AMK_Test::ok( AMK_Watch::can_complete( $wt_s2, $wt_l['a'] ) && 50 === AMK_Watch::rules( $wt_c )['min'], 'Course override: minimum 50% → may complete' );
delete_post_meta( $wt_c, '_amk_watch_min' );
update_post_meta( $wt_c, '_amk_watch_lock_complete', 'off' );
AMK_Test::ok( AMK_Watch::can_complete( $wt_s2, $wt_l['a'] ), 'Course override: "Lock Mark complete" off' );
delete_post_meta( $wt_c, '_amk_watch_lock_complete' );
AMK_Test::settings( array( 'watch_lock_complete' => '0' ) );
AMK_Test::ok( AMK_Watch::can_complete( $wt_s2, $wt_l['a'] ), 'Site setting: "Lock Mark complete" off' );
update_post_meta( $wt_c, '_amk_watch_lock_complete', 'on' );
AMK_Test::ok( ! AMK_Watch::can_complete( $wt_s2, $wt_l['a'] ), 'Course override "on" wins over the site setting "off"' );
delete_post_meta( $wt_c, '_amk_watch_lock_complete' );
AMK_Test::settings( array( 'watch_lock_complete' => '1', 'watch_drive_manual' => '1' ) );
AMK_Test::ok( AMK_Watch::can_complete( $wt_s2, $wt_l['a'] ), '"Allow manual completion for Drive lessons" opens a Drive lesson' );
AMK_Test::settings( array( 'watch_drive_manual' => '0' ) );
AMK_Test::ok( AMK_Watch::can_complete( $wt_s2, $wt_l['c'] ) && AMK_Watch::can_complete( $wt_s2, $wt_l['y'] ), 'No video, or length not known: nothing to measure, "Mark complete" open' );
$wt_d = AMK_Watch::rules( 0 );
AMK_Test::ok( 90 === $wt_d['min'] && $wt_d['lock_complete'] && ! $wt_d['lock_next'] && ! $wt_d['no_skip'] && ! $wt_d['muted'] && ! $wt_d['drive_manual'], 'Defaults: 90%, lock Mark complete ON, lock Next OFF, skipping OFF, mute rule OFF, Drive manual OFF' );
AMK_Test::settings( array( 'watch_no_skip' => '1' ) );
$wt_ns = AMK_Watch::state( $wt_s2, $wt_l['a'] );
AMK_Test::ok( ( 'api' === $wt_ns['kind'] ) === $wt_ns['no_skip'] && 50 === $wt_ns['furthest'], 'Prevent skipping ahead: on for players with an API only; furthest point given to the page' );
AMK_Test::settings( array( 'watch_no_skip' => '0' ) );

// "Mark complete" through the real handler: refused below the minimum, accepted above.
$wt_prog = function ( $uid, $lesson, $nonce = null ) use ( $pk_ajax ) {
	amk_test_as( $uid );
	return $pk_ajax( array( 'AMK_LMS', 'handle_progress' ), array( 'nonce' => null === $nonce ? wp_create_nonce( 'amk_lms' ) : $nonce, 'lesson' => $lesson, 'done' => '1' ) );
};
$j = $wt_prog( $wt_s2, $wt_l['a'] );
AMK_Test::ok( empty( $j['success'] ) && false !== strpos( $j['data']['message'], '90%' ) && 50 === $j['data']['watch']['percent'] && ! in_array( $wt_l['a'], AMK_LMS::completed( $wt_s2, $wt_c ), true ), 'Mark complete at 50%: refused by the server (with the watch state)' );
$j = $wt_prog( $wt_s, $wt_l['a'] );
$wt_row = AMK_Watch::get( $wt_s, $wt_l['a'] );
AMK_Test::ok( ! empty( $j['success'] ) && 'student' === $wt_row['completion_method'] && $wt_row['completed_at'] && in_array( $wt_l['a'], AMK_LMS::completed( $wt_s, $wt_c ), true ), 'Mark complete at 100%: saved, "by the student", with the time' );
AMK_Test::ok( $j['data']['percent'] > 0, 'Course bar counts lessons completed under the rules' );

// Lock Next lesson.
AMK_Test::settings( array( 'watch_lock_next' => '1' ) );
AMK_Test::eq( AMK_Watch::blocked_by( $wt_s2, $wt_l['b'] ), $wt_l['a'], 'Lock Next lesson: lesson 2 waits for lesson 1' );
AMK_Test::eq( AMK_Watch::blocked_by( $wt_s, $wt_l['b'] ), 0, 'Lock Next lesson: open once lesson 1 is complete' );
AMK_Test::eq( AMK_Watch::blocked_by( $admin_id, $wt_l['b'] ), 0, 'Lock Next lesson: never for staff' );
$j = $wt_prog( $wt_s2, $wt_l['c'] );
AMK_Test::ok( empty( $j['success'] ) && false !== strpos( $j['data']['message'], 'earlier lessons' ), 'Lock Next lesson: a later lesson cannot be completed first' );
AMK_Test::settings( array( 'watch_lock_next' => '0' ) );

// Estimated time (Drive's own player).
AMK_Test::settings( array( 'custom_player' => 'off' ) );
AMK_Test::eq( AMK_Watch::kind( $wt_l['b'] ), 'estimate', 'Drive without the AMK player: estimate' );
$wt_e = AMK_Watch::start( $wt_s2, $wt_l['b'], $wt_t0 );
$wt_b = AMK_Watch::beat( $wt_s2, $wt_l['b'], array( 'sid' => $wt_e['sid'], 'seq' => 1, 'est' => 500 ), $wt_t0 + 15 );
AMK_Test::ok( 20 === $wt_b['watched'] && $wt_b['estimated'] && 'too-fast' === $wt_b['ignored'], 'Estimate: no more than the real time since the last heartbeat (+5 s): 500 claimed, 20 counted' );
AMK_Test::ok( 0 === strpos( $wt_b['message'], 'Time on this video (estimated): 0:20 of 1:40 (20%).' ) && false !== strpos( $wt_b['message'], 'Keep this video open' ), 'Estimate: the message says it is estimated' );
$wt_b = AMK_Watch::beat( $wt_s2, $wt_l['b'], array( 'sid' => $wt_e['sid'], 'seq' => 2, 'est' => 900 ), $wt_t0 + 2000 );
AMK_Test::ok( 100 === $wt_b['watched'] && $wt_b['can'], 'Estimate: capped at the length; the completion rule applies to it' );
$wt_panel = AMK_Watch::panel( $wt_s2, $wt_l['b'] );
AMK_Test::ok( false !== strpos( $wt_panel, 'Estimated (Drive)' ) && false !== strpos( $wt_panel, 'amk-watch--estimated' ), 'Panel labels it "Estimated (Drive)"' );
AMK_Test::settings( array( 'custom_player' => 'on' ) );
$wt_n = AMK_Watch::start( $wt_s2, $wt_l['n'], $wt_t0 );
$wt_b = AMK_Watch::beat( $wt_s2, $wt_l['n'], array( 'sid' => $wt_n['sid'], 'seq' => 1, 'est' => 10 ), $wt_t0 + 15 );
AMK_Test::eq( $wt_b['watched'], 0, 'Estimate refused for players that report what was played (Bunny)' );

// Mute rule setting reaches the page; ranges held back on the page until the sound is on.
AMK_Test::settings( array( 'watch_muted' => '1' ) );
AMK_Test::ok( true === AMK_Watch::state( $wt_s2, $wt_l['a'] )['muted'], 'Mute rule setting given to the page' );
AMK_Test::settings( array( 'watch_muted' => '0' ) );
AMK_Test::ok( false !== strpos( $js, 'if ( state.muted && ! heard )' ) && false !== strpos( $js, 'A.rate() <= W_MAX_RATE' ) && false !== strpos( $js, "visible()" ) && false !== strpos( $js, 'var W_BEAT = 15000;' ), 'amk.js: counts only while playing, on screen, up to 2×, sound on once (mute rule); heartbeat every 15 s' );
AMK_Test::ok( false !== strpos( $js, "doc.addEventListener( 'visibilitychange', leave );" ) && false !== strpos( $js, "window.addEventListener( 'pagehide', leave.bind( 'pagehide' ) );" ) && false !== strpos( $js, "a.on( 'pause'" ) && false !== strpos( $js, "a.on( 'ended'" ) && false !== strpos( $js, 'keepalive: !! keep' ), 'amk.js: heartbeat on pause, end, pagehide and visibilitychange (keepalive)' );

// Lengths reported by players.
AMK_Test::ok( ! AMK_Watch::report_duration( $wt_s, $wt_l['n'], 600 ) && 0 === AMK_Watch::duration( $wt_l['n'] ), 'One student\'s player alone cannot set a length' );
AMK_Test::ok( ! AMK_Watch::report_duration( $wt_s2, $wt_l['n'], 640 ) && 0 === AMK_Watch::duration( $wt_l['n'] ), 'A second student with a different length: still not set' );
AMK_Test::ok( AMK_Watch::report_duration( $wt_s2, $wt_l['n'], 601 ) || AMK_Watch::duration( $wt_l['n'] ), 'Two students\' players agree (within 2 s): length saved' );
AMK_Test::ok( 600 === AMK_Watch::duration( $wt_l['n'] ) || 601 === AMK_Watch::duration( $wt_l['n'] ), 'Saved length is what they reported' );
AMK_Test::ok( ! AMK_Watch::report_duration( $admin_id, $wt_l['b'], 50 ) && 100 === AMK_Watch::duration( $wt_l['b'] ), 'Drive lengths are never taken from a player' );
AMK_Test::ok( AMK_Watch::report_duration( $admin_id, $wt_l['y'], 212.4 ) && 212 === AMK_Watch::duration( $wt_l['y'] ) && 'player' === AMK_Watch::duration_source( $wt_l['y'] ), 'An editor\'s player sets the length straight away' );

// Fetched lengths (provider APIs answered by a stand-in).
$wt_fake = function ( $pre, $args, $url ) {
	if ( 0 === strpos( $url, 'https://www.googleapis.com/youtube/v3/videos' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'items' => array( array( 'contentDetails' => array( 'duration' => 'PT19M30S' ) ) ) ) ), 'headers' => array(), 'cookies' => array() );
	}
	if ( 0 === strpos( $url, 'https://video.bunnycdn.com/library/12345/videos/' ) && 'bunny-test-key' === $args['headers']['AccessKey'] ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'length' => 754 ) ), 'headers' => array(), 'cookies' => array() );
	}
	return $pre;
};
add_filter( 'pre_http_request', $wt_fake, 10, 3 );
AMK_Test::settings( array( 'drive_api_key' => 'AIzaTestKey', 'bunny_api_key' => 'bunny-test-key' ) );
AMK_Watch::set_duration( $wt_l['y'], 0, '' );
AMK_Watch::set_duration( $wt_l['n'], 0, '' );
AMK_Test::eq( AMK_Watch::fetch_duration( $wt_l['y'], true ), 1170, 'YouTube length fetched (YouTube Data API): 19:30' );
AMK_Test::eq( AMK_Watch::fetch_duration( $wt_l['n'], true ), 754, 'Bunny length fetched (Bunny video API with the API key): 12:34' );
AMK_Watch::set_duration( $wt_l['y'], 300, 'manual' );
AMK_Test::eq( AMK_Watch::fetch_duration( $wt_l['y'], true ), 300, 'A length typed by hand is kept' );
remove_filter( 'pre_http_request', $wt_fake, 10 );
AMK_Test::settings( array( 'drive_api_key' => '', 'bunny_api_key' => '' ) );
$wt_html = AMK_Watch::length_html( $wt_l['a'] );
AMK_Watch::set_duration( $wt_l['b'], 0, '' );
$wt_miss = AMK_Watch::length_html( $wt_l['b'] );
AMK_Test::ok( false !== strpos( $wt_html, '1:40' ) && false !== strpos( $wt_miss, 'data-amk-length-missing' ) && false !== strpos( $wt_miss, '⚠️' ), 'Video links: the length, or ⚠️ for a Drive lesson without one' );
$wt_cnt = AMK_Watch::drive_without_length();
AMK_Watch::set_duration( $wt_l['b'], 100, 'manual' );
AMK_Test::eq( AMK_Watch::drive_without_length(), $wt_cnt - 1, 'Video links warning counts Drive lessons without a length' );

// Lesson screen fields: saved, validated.
amk_test_as( $admin_id );
$_POST = array( '_amk_dur_h' => '0', '_amk_dur_m' => '19', '_amk_dur_s' => '30' );
AMK_Watch::meta_saved( $wt_l['b'], get_post( $wt_l['b'] ) );
AMK_Test::eq( AMK_Watch::duration( $wt_l['b'] ), 1170, 'Lesson screen: 00:19:30 saved' );
$_POST = array( '_amk_dur_h' => '0', '_amk_dur_m' => '99', '_amk_dur_s' => '0' );
AMK_Watch::meta_saved( $wt_l['b'], get_post( $wt_l['b'] ) );
AMK_Test::ok( 1170 === AMK_Watch::duration( $wt_l['b'] ) && get_transient( 'amk_duration_error_' . $admin_id ), 'Lesson screen: 99 minutes refused, old length kept, error shown' );
delete_transient( 'amk_duration_error_' . $admin_id );
$_POST = array();
AMK_Watch::set_duration( $wt_l['b'], 100, 'manual' );

// Earlier Vimeo progress (1.1.0) carried over.
AMK_Watch::set_duration( $wt_l['v'], 200, 'manual' );
update_user_meta( $wt_s2, AMK_Player::VIMEO_PROG, array( $wt_l['v'] => array( 'pos' => 80, 'dur' => 200, 'seen' => str_repeat( '1', 40 ) . str_repeat( '0', 60 ), 't' => time() ) ) );
$wt_vs = AMK_Watch::start( $wt_s2, $wt_l['v'], $wt_t0 );
AMK_Test::ok( 80 === $wt_vs['watched'] && 80 === $wt_vs['position'], 'Vimeo progress from 1.1.0 carried over (40% → 80 s, position 1:20)' );

// Completed before tracking.
AMK_LMS::set_complete( $wt_s2, $wt_l['c'], true );
AMK_LMS::set_complete( $wt_s2, $wt_l['y'], true );
AMK_Watch::set_duration( $wt_l['y'], 300, 'manual' );
AMK_Watch::start( $wt_s2, $wt_l['y'], $wt_t0 );
AMK_Test::eq( AMK_Watch::get( $wt_s2, $wt_l['y'] )['completion_method'], 'legacy', 'A lesson completed before 1.2.0 is recorded as "before watch tracking"' );

// AJAX door: login, nonce, access, rate limit.
$wt_ajax = function ( $uid, $post ) use ( $pk_ajax ) {
	amk_test_as( $uid );
	return $pk_ajax( array( 'AMK_Watch', 'ajax' ), $post );
};
$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );
$j = $wt_ajax( 0, array( 'op' => 'start', 'lesson' => $wt_l['a'], 'nonce' => 'x' ) );
AMK_Test::ok( empty( $j['success'] ) && 'login' === $j['data']['code'], 'Heartbeat: visitors who are not logged in refused' );
$j = $wt_ajax( $wt_s, array( 'op' => 'start', 'lesson' => $wt_l['a'], 'nonce' => 'bad' ) );
AMK_Test::ok( empty( $j['success'] ) && 'nonce' === $j['data']['code'], 'Heartbeat: wrong nonce refused' );
amk_test_as( $wt_s );
$wt_nonce = wp_create_nonce( 'amk_watch' );
$j = $wt_ajax( $wt_s, array( 'op' => 'start', 'lesson' => $wt_l['c'], 'nonce' => $wt_nonce ) );
AMK_Test::ok( empty( $j['success'] ) && 'invalid' === $j['data']['code'], 'Heartbeat: lessons without a video refused' );
$wt_mc = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'WT members' ), array( '_amk_access' => 'members' ) );
$wt_ml = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'WT member lesson' ), array( '_amk_course_id' => $wt_mc, '_amk_video_provider' => 'drive', '_amk_video' => '1AmkWtVideoM000000000000000000003' ) );
$j = $wt_ajax( $wt_s, array( 'op' => 'start', 'lesson' => $wt_ml, 'nonce' => $wt_nonce ) );
AMK_Test::ok( empty( $j['success'] ) && 'access' === $j['data']['code'], 'Heartbeat: a lesson the student cannot watch is refused' );
$j = $wt_ajax( $wt_s, array( 'op' => 'start', 'lesson' => $wt_l['a'], 'nonce' => $wt_nonce ) );
$wt_sid2 = isset( $j['data']['sid'] ) ? $j['data']['sid'] : '';
AMK_Test::ok( ! empty( $j['success'] ) && '' !== $wt_sid2, 'Heartbeat: start for an enrolled student' );
$j = $wt_ajax( $wt_s, array( 'op' => 'beat', 'lesson' => $wt_l['a'], 'nonce' => $wt_nonce, 'sid' => $wt_sid2, 'seq' => 1, 'ranges' => '[[0,1]]', 'percent' => '100' ) );
AMK_Test::ok( ! empty( $j['success'] ) && 100 === $j['data']['percent'], 'Heartbeat through AJAX (ranges as JSON)' );
$j = $wt_ajax( $wt_s, array( 'op' => 'beat', 'lesson' => $wt_l['a'], 'nonce' => $wt_nonce, 'sid' => 'abc', 'seq' => 2 ) );
AMK_Test::ok( empty( $j['success'] ) && 'session' === $j['data']['code'], 'Heartbeat with an unknown session: asked to start again' );
set_transient( 'amk_rl_watch_' . substr( hash( 'sha256', amk_ip_hash() . '|' . strtolower( (string) $wt_s ) ), 0, 32 ), array_fill( 0, 900, time() ), HOUR_IN_SECONDS );
$j = $wt_ajax( $wt_s, array( 'op' => 'start', 'lesson' => $wt_l['a'], 'nonce' => $wt_nonce ) );
AMK_Test::ok( empty( $j['success'] ) && 'rate' === $j['data']['code'], 'Heartbeat: rate-limited' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%amk\\_rl\\_watch%'" ); // phpcs:ignore WordPress.DB

// Report: Skipped flags, summary, CSV, reset, admin actions.
AMK_Test::section( 'Progress report (1.2.0)' );
AMK_Watch::set_complete( $wt_s2, $wt_l['a'], true, 'admin' );
$wt_rows = array();
foreach ( AMK_Progress::lessons( $wt_s2, $wt_c ) as $r ) {
	$wt_rows[ $r['lesson'] ] = $r;
}
AMK_Test::ok( 0 === strpos( $wt_rows[ $wt_l['a'] ]['flag'], 'Marked complete by an admin at 50%' ) && 'admin' === $wt_rows[ $wt_l['a'] ]['how'], 'Skipped: completed by an admin below the minimum' );
AMK_Test::ok( 0 === strpos( $wt_rows[ $wt_l['y'] ]['flag'], 'Completed before watch tracking' ), 'Skipped: completed before watch tracking, below the minimum' );
AMK_Test::ok( 0 === strpos( $wt_rows[ $wt_l['b'] ]['flag'], 'Passed: a later lesson is complete' ), 'Skipped: passed over while a later lesson is complete' );
AMK_Test::ok( '' === $wt_rows[ $wt_l['c'] ]['flag'] && $wt_rows[ $wt_l['c'] ]['completed'], 'No flag for a lesson without a video' );
AMK_Test::ok( $wt_rows[ $wt_l['b'] ]['estimated'] || 'api' === AMK_Watch::kind( $wt_l['b'] ), 'Estimated time is marked in the report rows' );
$wt_sum = AMK_Progress::summary( array_values( $wt_rows ) );
AMK_Test::ok( 3 === $wt_sum['done'] && 6 === $wt_sum['lessons'] && $wt_sum['skipped'] >= 3, 'Course summary: lessons complete, skipped count' );
wp_update_user( array( 'ID' => $wt_s2, 'display_name' => '=HYPERLINK("http://evil.example","x")' ) );
list( $wt_h, $wt_csv_rows ) = AMK_Progress::csv_rows( array( 'student' => $wt_s2, 'course' => $wt_c, 'group' => 0, 'from' => '', 'to' => '' ) );
$wt_csv = amk_build_csv( $wt_h, $wt_csv_rows );
AMK_Test::ok( 6 === count( $wt_csv_rows ) && false !== strpos( $wt_csv, "'=HYPERLINK" ) && false === strpos( $wt_csv, ',=HYPERLINK' ) && false === strpos( $wt_csv, "\n=HYPERLINK" ), 'CSV: one row per lesson; a name starting with = cannot run as a formula' );
AMK_Test::ok( false !== strpos( $wt_csv, 'Marked complete by an admin' ) && false !== strpos( $wt_csv, 'By an admin' ), 'CSV: how completed and the Skipped reason' );
$wt_g = AMK_Test::post( array( 'post_type' => 'amk_class_group', 'post_title' => 'WT group' ) );
update_user_meta( $wt_s, 'amk_class_groups', array( $wt_g ) );
$wt_in = AMK_Progress::students( array( 'student' => 0, 'course' => 0, 'group' => $wt_g, 'from' => '', 'to' => '' ) );
AMK_Test::ok( in_array( $wt_s, $wt_in, true ) && ! in_array( $wt_s2, $wt_in, true ), 'Filter by class group' );
list( , $wt_d1 ) = AMK_Progress::csv_rows( array( 'student' => $wt_s2, 'course' => $wt_c, 'group' => 0, 'from' => '2001-01-01', 'to' => '2001-01-02' ) );
AMK_Test::eq( count( $wt_d1 ), 0, 'Filter by date (last watched)' );

// Admin actions: capability and nonce.
$wt_act = function ( $uid, $op, $nonce = null ) use ( $wt_s2, $wt_l ) {
	amk_test_as( $uid );
	$_POST = $_REQUEST = array( 'op' => $op, 'student' => $wt_s2, 'lesson' => $wt_l['a'], 'amk_nonce' => null === $nonce ? wp_create_nonce( 'amk_progress_' . $op . '_' . $wt_s2 . '_' . $wt_l['a'] ) : $nonce, '_wp_http_referer' => '/' );
	$r = amk_test_run( array( 'AMK_Progress', 'handle' ) );
	$_POST = $_REQUEST = array();
	return $r;
};
AMK_Test::ok( 0 === strpos( $wt_act( $wt_s, 'reset' ), 'die:' ) && AMK_Watch::get( $wt_s2, $wt_l['a'] )['exists'], 'Reset refused for a student (capability)' );
AMK_Test::ok( 0 === strpos( $wt_act( $admin_id, 'reset', 'bad' ), 'die:' ) && AMK_Watch::get( $wt_s2, $wt_l['a'] )['exists'], 'Reset refused with a wrong nonce' );
AMK_Test::ok( 0 === strpos( $wt_act( $admin_id, 'reset' ), 'redirect:' ) && ! AMK_Watch::get( $wt_s2, $wt_l['a'] )['exists'] && ! in_array( $wt_l['a'], AMK_LMS::completed( $wt_s2, $wt_c ), true ), 'An admin resets a student\'s lesson: watched time and completion removed' );
AMK_Test::ok( 0 === strpos( $wt_act( $admin_id, 'complete' ), 'redirect:' ) && 'admin' === AMK_Watch::get( $wt_s2, $wt_l['a'] )['completion_method'], 'An admin marks a lesson complete (recorded as "by an admin")' );
amk_test_as( $wt_s );
$_GET = $_REQUEST = array( '_wpnonce' => wp_create_nonce( 'amk_progress_csv' ) );
AMK_Test::ok( 0 === strpos( amk_test_run( array( 'AMK_Progress', 'export' ) ), 'die:' ), 'CSV export refused for a student' );
$_GET = $_REQUEST = array();
$wt_sm = AMK_Test::user( 'amk_site_manager' );
AMK_Test::ok( user_can( $wt_sm, 'manage_amk_students' ), 'AMK Site Manager can open AMK Students → Progress' );

// Parents see the same summary, read only.
$wt_html = AMK_Progress::parent_html( $wt_s2 );
AMK_Test::ok( false !== strpos( $wt_html, 'WT course' ) && false !== strpos( $wt_html, 'lessons complete' ) && false !== strpos( $wt_html, 'Skipped' ) && false === strpos( $wt_html, '<form' ) && false === strpos( $wt_html, '<button' ), 'Parent dashboard: course summary per child with Skipped flags, no buttons (read only)' );
AMK_Test::ok( false !== strpos( $wt_html, 'Estimated (Drive)' ) || false === strpos( wp_json_encode( AMK_Progress::lessons( $wt_s2, $wt_c ) ), '"estimated":true' ), 'Parent view says when time is "Estimated (Drive)"' );
$wt_hub = file_get_contents( AMK_DIR . 'includes/class-hub.php' );
AMK_Test::ok( false !== strpos( $wt_hub, 'AMK_Progress::parent_html( $cid )' ), 'Parent dashboard uses the progress summary for each linked child' );

// Clean-up of rows for deleted lessons / users.
foreach ( array( $wt_s, $wt_s2 ) as $u ) {
	foreach ( $wt_l as $l ) {
		AMK_Watch::reset( $u, $l );
	}
}
delete_user_meta( $wt_s2, AMK_Player::VIMEO_PROG );

/* ------------------------------------------------------------------ */
require __DIR__ . '/account.php';

/* ------------------------------------------------------------------ */
require __DIR__ . '/studio.php';

// Clean up (also runs on shutdown, see amk_test_cleanup()).
amk_test_cleanup();

$total = AMK_Test::$pass + count( AMK_Test::$fail );
echo "\n" . AMK_Test::$pass . " of {$total} checks passed.\n";
if ( AMK_Test::$fail ) {
	echo "FAILED:\n - " . implode( "\n - ", AMK_Test::$fail ) . "\n";
	exit( 1 );
}
