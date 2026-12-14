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
$driver_backup   = AMK_Subscriptions::driver();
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

// Lesson override inside a students-only course.
update_post_meta( $l_stu, '_amk_access', 'free_account' );
AMK_Test::eq( amk_user_has_access( $u_free, $l_stu ), true, 'Lesson-level access overrides the course level' );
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
AMK_Test::section( 'Content updates' );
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
	echo "  (skipped: run AMK → Setup first)\n";
}

/* ------------------------------------------------------------------ */
// Clean up.
foreach ( array_unique( AMK_Test::$posts ) as $p ) {
	wp_delete_post( $p, true );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( array_unique( AMK_Test::$users ) as $u ) {
	if ( $u && ! is_wp_error( $u ) ) {
		wp_delete_user( $u );
	}
}
update_option( AMK_Settings::OPTION, $settings_backup );

$total = AMK_Test::$pass + count( AMK_Test::$fail );
echo "\n" . AMK_Test::$pass . " of {$total} checks passed.\n";
if ( AMK_Test::$fail ) {
	echo "FAILED:\n - " . implode( "\n - ", AMK_Test::$fail ) . "\n";
	exit( 1 );
}
