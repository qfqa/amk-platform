<?php
/**
 * AMK Studio (2.0.0): REST permission matrix, validation, undo, the /studio page and Site Manager redirects.
 * Loaded by run.php (uses AMK_Test, amk_test_run, amk_test_as).
 *
 * @package AMK
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

AMK_Test::section( 'AMK Studio (2.0.0): REST permission matrix' );

$st_admin = AMK_Test::user( 'administrator' );
$st_sm    = AMK_Test::user( 'amk_site_manager' );
$st_stu   = AMK_Test::user( 'amk_student' );
$st_free  = AMK_Test::user( 'amk_free' );
$st_par   = AMK_Test::user( 'amk_parent' );
$st_inbox = AMK_Test::user( 'subscriber' );
get_userdata( $st_inbox )->add_cap( 'manage_amk_inbox' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );

// Sample course + lessons for the routes.
$st_c = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'ST course' ), array( '_amk_access' => 'students', '_amk_subject' => 'language' ) );
$st_l = array();
foreach ( array( 'One', 'Two', 'Three' ) as $i => $t ) {
	$st_l[] = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'ST ' . $t, 'menu_order' => $i + 1 ), array( '_amk_course_id' => $st_c ) );
}

/**
 * Dispatch a Studio request as a user.
 *
 * @param int         $uid    User (0 = guest).
 * @param string      $method Method.
 * @param string      $path   Path after amk/v1.
 * @param array|null  $body   JSON body.
 * @param string|bool $nonce  true = valid nonce, false = none, string = that nonce.
 * @return WP_REST_Response
 */
function amk_st_req( $uid, $method, $path, $body = null, $nonce = true ) {
	amk_test_as( $uid );
	$query = array();
	if ( false !== strpos( $path, '?' ) ) {
		list( $path, $qs ) = explode( '?', $path, 2 );
		wp_parse_str( $qs, $query );
	}
	$r = new WP_REST_Request( $method, '/amk/v1' . $path );
	$r->set_query_params( $query );
	if ( true === $nonce ) {
		$r->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
	} elseif ( is_string( $nonce ) ) {
		$r->set_header( 'X-WP-Nonce', $nonce );
	}
	if ( null !== $body ) {
		$r->set_header( 'Content-Type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $r );
}

/**
 * Start a test user's Studio change allowance afresh (the suite makes far
 * more changes per minute than a person could; the limit itself is tested above).
 *
 * @param int ...$uids Users.
 */
function amk_st_fresh_limits( ...$uids ) {
	foreach ( $uids as $uid ) {
		foreach ( array( 'write', 'check', 'upload' ) as $b ) {
			delete_transient( 'amk_rl_studio_' . $b . '_' . substr( hash( 'sha256', amk_ip_hash() . '|u' . $uid ), 0, 32 ) );
		}
	}
}

// Every route, every method: who may pass the permission check (no side effects: the check alone).
$st_routes = rest_get_server()->get_routes( 'amk/v1' );
$st_pairs  = AMK_Studio_API::route_caps();
AMK_Test::ok( count( $st_pairs ) >= 19, 'Studio registers its REST routes under amk/v1 (' . count( $st_pairs ) . ' route/method pairs)' );
$st_matrix = array(
	'guest'               => array( 0, true, false ),
	'student'             => array( $st_stu, true, false ),
	'free account'        => array( $st_free, true, false ),
	'parent'              => array( $st_par, true, false ),
	'admin without nonce' => array( $st_admin, false, false ),
	'admin, wrong nonce'  => array( $st_admin, 'abc123', false ),
	'Site Manager'        => array( $st_sm, true, true ),
	'administrator'       => array( $st_admin, true, true ),
);
// Administrator-only routes (2.4.0): video keys and Site Manager users. Site Managers are refused there.
$st_admin_only = array( '/amk/v1/settings/video', '/amk/v1/settings/managers', '/amk/v1/settings/managers/(?P<id>\\d+)' );
foreach ( $st_matrix as $who => $m ) {
	$bad = array();
	foreach ( $st_routes as $path => $handlers ) {
		if ( '/amk/v1' === $path ) {
			continue; // WordPress's own list of routes in the namespace (no data).
		}
		foreach ( $handlers as $h ) {
			foreach ( array_keys( $h['methods'] ) as $method ) {
				amk_test_as( $m[0] );
				$req = new WP_REST_Request( $method, $path );
				if ( true === $m[1] ) {
					$req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
				} elseif ( is_string( $m[1] ) ) {
					$req->set_header( 'X-WP-Nonce', $m[1] );
				}
				$ok   = true === call_user_func( $h['permission_callback'], $req );
				$want = $m[2] && ! ( 'Site Manager' === $who && in_array( $path, $st_admin_only, true ) );
				if ( $ok !== $want ) {
					$bad[] = $method . ' ' . $path;
				}
			}
		}
	}
	AMK_Test::ok( ! $bad, 'Permission matrix: ' . $who . ' ' . ( $m[2] ? 'passes' : 'is refused on' ) . ' every route' . ( 'Site Manager' === $who ? ' (except the ' . count( $st_admin_only ) . ' administrator-only ones, where it is refused)' : '' ) . ( $bad ? ' (wrong: ' . implode( ', ', array_slice( $bad, 0, 4 ) ) . ')' : '' ) );
}
// A staff member with only the inbox capability: Home yes, Courses no.
amk_test_as( $st_inbox );
$st_req = new WP_REST_Request( 'GET', '/amk/v1/home' );
$st_req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
AMK_Test::ok( true === AMK_Studio_API::check( $st_req, 'amk_studio' ) && is_wp_error( AMK_Studio_API::check( $st_req, 'manage_amk_learning' ) ), 'Inbox-only staff: may open Studio Home, refused on Courses (capability per route)' );
AMK_Test::eq( amk_st_req( $st_inbox, 'GET', '/courses' )->get_status(), 403, 'Inbox-only staff: GET /courses answers 403' );
$st_h = amk_st_req( $st_inbox, 'GET', '/home' )->get_data();
AMK_Test::ok( isset( $st_h['badges'] ) && ! isset( $st_h['badges']['courses'] ) && false === strpos( wp_json_encode( $st_h['numbers'] ), 'Lessons with video' ), 'Inbox-only staff: Home shows no learning numbers or course badge' );

// Real requests: status codes.
AMK_Test::eq( amk_st_req( 0, 'GET', '/courses' )->get_status(), 401, 'Guest: GET /courses answers 401' );
AMK_Test::eq( amk_st_req( $st_stu, 'GET', '/courses' )->get_status(), 403, 'Student: GET /courses answers 403' );
AMK_Test::eq( amk_st_req( $st_admin, 'GET', '/courses', null, false )->get_status(), 403, 'Administrator without the nonce: 403 (nonce required on every route)' );
AMK_Test::eq( amk_st_req( $st_stu, 'POST', '/lessons/' . $st_l[0], array( 'title' => 'Hacked' ) )->get_status(), 403, 'Student cannot change a lesson' );
AMK_Test::eq( get_the_title( $st_l[0] ), 'ST One', '… and the lesson title is unchanged' );

// Rate limit on changes.
amk_test_as( $st_sm );
$st_req = new WP_REST_Request( 'POST', '/amk/v1/video/detect' );
$st_req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
$st_rl = AMK_Test::user( 'amk_site_manager' );
amk_test_as( $st_rl );
$st_req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
for ( $i = 0; $i < 120; $i++ ) {
	AMK_Studio_API::check( $st_req, 'manage_amk_learning', 'write' );
}
$st_e = AMK_Studio_API::check( $st_req, 'manage_amk_learning', 'write' );
AMK_Test::ok( is_wp_error( $st_e ) && 429 === $st_e->get_error_data()['status'], 'Changes are rate-limited per user (121st change in a minute: 429)' );
AMK_Test::ok( true === AMK_Studio_API::check( $st_req, 'manage_amk_learning' ), '… reading is not limited' );
AMK_Test::ok( true === AMK_Studio_API::check( $st_req, 'manage_amk_learning', 'check' ), '… link checks while typing have their own allowance' );
for ( $i = 0; $i < 299; $i++ ) {
	AMK_Studio_API::check( $st_req, 'manage_amk_learning', 'check' );
}
$st_e = AMK_Studio_API::check( $st_req, 'manage_amk_learning', 'check' );
AMK_Test::ok( is_wp_error( $st_e ) && 429 === $st_e->get_error_data()['status'], '… which is limited too (301st link check in a minute: 429)' );

AMK_Test::section( 'AMK Studio: courses (wizard, settings, rules, order, delete and undo)' );

$r = amk_st_req( $st_sm, 'POST', '/courses', array( 'title' => '  ' ) );
AMK_Test::ok( 422 === $r->get_status() && 'title' === $r->get_data()['data']['field'], 'New course without a name: 422 on the "title" field' );
$r = amk_st_req( $st_sm, 'POST', '/courses', array( 'title' => 'ST', 'subject' => 'maths' ) );
AMK_Test::ok( 422 === $r->get_status() && 'subject' === $r->get_data()['data']['field'], 'Unknown subject refused' );
$r = amk_st_req(
	$st_sm,
	'POST',
	'/courses',
	array(
		'title'        => 'ST wizard <script>alert(1)</script>',
		'subject'      => 'literature',
		'summary'      => 'A short summary',
		'type'         => 'free',
		'login'        => 'none',
		'previewFirst' => true,
		'lessons'      => array( 'First lesson', '', 'Second lesson', 'Third <b>bold</b>' ),
		'status'       => 'draft',
	)
);
$st_new = $r->get_data();
if ( isset( $st_new['id'] ) ) {
	AMK_Test::$posts[] = $st_new['id'];
	foreach ( $st_new['lessonList'] as $x ) {
		AMK_Test::$posts[] = $x['id'];
	}
}
AMK_Test::ok( 200 === $r->get_status() && 'draft' === get_post_status( $st_new['id'] ) && 'literature' === get_post_meta( $st_new['id'], '_amk_subject', true ) && 'free' === get_post_meta( $st_new['id'], '_amk_access', true ) && 'none' === get_post_meta( $st_new['id'], '_amk_login', true ), 'Wizard creates a draft course with subject, type and login' );
AMK_Test::ok( false === strpos( get_the_title( $st_new['id'] ), '<script' ), 'Course name is sanitised (no script tag stored)' );
AMK_Test::eq( wp_list_pluck( $st_new['lessonList'], 'title' ), array( 'First lesson', 'Second lesson', 'Third bold' ), 'Wizard adds the lessons in order (empty lines skipped, tags removed)' );
AMK_Test::ok( 'draft' === get_post_status( $st_new['lessonList'][0]['id'] ), 'Lessons of a draft course start as drafts' );
$r = amk_st_req( $st_sm, 'POST', '/courses', array( 'title' => 'ST paid', 'type' => 'students', 'login' => 'none' ) );
$st_paid = $r->get_data()['id'];
AMK_Test::$posts[] = $st_paid;
AMK_Test::eq( get_post_meta( $st_paid, '_amk_login', true ), '', 'A paid course never gets "No login needed" (stays students only)' );
$r = amk_st_req( $st_sm, 'POST', '/courses', array( 'title' => 'ST many', 'lessons' => array_fill( 0, 61, 'x' ) ) );
AMK_Test::eq( $r->get_status(), 422, 'Wizard: more than 60 lessons refused' );

$r = amk_st_req( $st_sm, 'POST', '/courses/' . $st_c, array( 'rules' => array( 'min' => '150' ) ) );
AMK_Test::ok( 422 === $r->get_status() && 'rules.min' === $r->get_data()['data']['field'], 'Completion rule: minimum 150% refused' );
$st_before_rules = AMK_Watch::rules( $st_c );
$r = amk_st_req( $st_sm, 'POST', '/courses/' . $st_c, array( 'title' => 'ST course renamed', 'rules' => array( 'min' => '80', 'lock_next' => 'on', 'no_skip' => 'bogus' ) ) );
$st_rules = AMK_Watch::rules( $st_c );
AMK_Test::ok( 200 === $r->get_status() && 80 === $st_rules['min'] && true === $st_rules['lock_next'] && '' === get_post_meta( $st_c, '_amk_watch_no_skip', true ), 'Course settings: per-course completion rules saved (unknown values become "same as AMK Settings")' );
$st_b = $r->get_data()['before'];
AMK_Test::ok( 'ST course' === $st_b['title'] && '' === $st_b['rules']['min'], 'Course settings answer with the old values (for Undo)' );
amk_st_req( $st_sm, 'POST', '/courses/' . $st_c, $st_b );
AMK_Test::ok( 'ST course' === get_the_title( $st_c ) && AMK_Watch::rules( $st_c ) === $st_before_rules, 'Undo: sending the old values back restores the course and its rules' );

// Order.
$r = amk_st_req( $st_sm, 'POST', '/courses/' . $st_c . '/order', array( 'ids' => array( $st_l[0], $st_l[1] ) ) );
AMK_Test::eq( $r->get_status(), 422, 'Order: a list that does not match the course is refused' );
$r = amk_st_req( $st_sm, 'POST', '/courses/' . $st_c . '/order', array( 'ids' => array_reverse( $st_l ) ) );
AMK_Test::eq( AMK_LMS::lesson_ids( $st_c, false ), array_reverse( $st_l ), 'Order: lessons reordered' );
amk_st_req( $st_sm, 'POST', '/courses/' . $st_c . '/order', array( 'ids' => $r->get_data()['before'] ) );
AMK_Test::eq( AMK_LMS::lesson_ids( $st_c, false ), $st_l, 'Order: Undo puts the old order back' );
$st_other_l = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'ST other' ), array( '_amk_course_id' => $st_paid ) );
$r = amk_st_req( $st_sm, 'POST', '/courses/' . $st_c . '/order', array( 'ids' => array( $st_l[0], $st_l[1], $st_other_l ) ) );
AMK_Test::eq( $r->get_status(), 422, 'Order: a lesson from another course cannot be slipped in' );

// Delete + restore course.
$r = amk_st_req( $st_sm, 'DELETE', '/courses/' . $st_new['id'] );
AMK_Test::ok( 200 === $r->get_status() && 'trash' === get_post_status( $st_new['id'] ) && 'trash' === get_post_status( $st_new['lessonList'][0]['id'] ), 'Delete course: the course and its lessons go to the bin' );
AMK_Test::eq( amk_st_req( $st_sm, 'GET', '/courses/' . $st_new['id'] )->get_status(), 404, 'A deleted course answers 404' );
$r = amk_st_req( $st_sm, 'POST', '/courses/' . $st_new['id'] . '/restore' );
AMK_Test::ok( 200 === $r->get_status() && 'draft' === get_post_status( $st_new['id'] ) && 'draft' === get_post_status( $st_new['lessonList'][2]['id'] ) && 3 === count( $r->get_data()['lessonList'] ), 'Undo delete: course and lessons back, with their old status' );
AMK_Test::eq( amk_st_req( $st_stu, 'POST', '/courses/' . $st_new['id'] . '/restore' )->get_status(), 403, 'Restore refused for a student' );

AMK_Test::section( 'AMK Studio: lessons (editor, video, length, access, duplicate, move, delete, files)' );

$st_lid = $st_l[0];
$r      = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'title' => '' ) );
AMK_Test::ok( 422 === $r->get_status() && 'title' === $r->get_data()['data']['field'], 'Empty lesson title refused (422, field "title")' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'title' => str_repeat( 'x', 151 ) ) );
AMK_Test::eq( $r->get_status(), 422, 'Lesson title over 150 characters refused' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'title' => 'ST One <img src=x onerror=alert(1)>', 'summary' => "Line one\nLine <script>x</script>two" ) );
AMK_Test::ok( 200 === $r->get_status() && false === strpos( get_the_title( $st_lid ), '<img' ) && false === strpos( get_post_field( 'post_content', $st_lid ), '<script' ) && false !== strpos( get_post_field( 'post_content', $st_lid ), "\n" ), 'Title and summary are sanitised (no HTML stored, line breaks kept)' );
AMK_Test::eq( $r->get_data()['before']['title'], 'ST One', 'Lesson save answers with the old values (for Undo)' );

$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'link' => 'https://youtu.be/dQw4w9WgXcQ' ) );
AMK_Test::ok( 200 === $r->get_status() && 'youtube' === get_post_meta( $st_lid, '_amk_video_provider', true ) && 'dQw4w9WgXcQ' === get_post_meta( $st_lid, '_amk_video', true ) && $r->get_data()['lesson']['hasVideo'], 'Pasting a YouTube link saves the video (provider detected)' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'link' => 'https://stream.mux.com/abc123.m3u8' ) );
AMK_Test::ok( 422 === $r->get_status() && false !== strpos( $r->get_data()['message'], 'Mux' ) && 'dQw4w9WgXcQ' === get_post_meta( $st_lid, '_amk_video', true ), 'A Mux link is refused with a plain message (Mux is not connected); the old video stays' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'link' => 'https://example.com/video' ) );
AMK_Test::ok( 422 === $r->get_status() && 'link' === $r->get_data()['data']['field'], 'An unknown link is refused (field "link")' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'link' => 'https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUvWxYz012345' ) );
AMK_Test::eq( $r->get_status(), 422, 'A Google Drive folder link is refused' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'link' => 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345/view?usp=sharing', 'hms' => array( 'h' => '1', 'm' => '2', 's' => '3' ) ) );
AMK_Test::ok( 200 === $r->get_status() && 'drive' === AMK_Video::provider( $st_lid ) && 3723 === AMK_Watch::duration( $st_lid ) && 'manual' === AMK_Watch::duration_source( $st_lid ), 'Drive link + typed length (1:02:03) saved as a manual length' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'hms' => array( 'h' => '0', 'm' => '61', 's' => '0' ) ) );
AMK_Test::ok( 422 === $r->get_status() && 'hms' === $r->get_data()['data']['field'] && 3723 === AMK_Watch::duration( $st_lid ), 'Length with 61 minutes refused; the old length stays' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'hms' => array( 'h' => 'a', 'm' => '', 's' => '' ) ) );
AMK_Test::eq( $r->get_status(), 422, 'Length with letters refused' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'gdoc' => 'https://evil.example/doc' ) );
AMK_Test::eq( $r->get_status(), 422, 'Live Google Doc link must be a docs.google.com address' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'gdoc' => 'javascript:alert(1)' ) );
AMK_Test::eq( $r->get_status(), 422, 'A javascript: address is refused' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'access' => 'everyone' ) );
AMK_Test::eq( $r->get_status(), 422, 'Unknown "Who can watch" value refused' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'access' => 'public', 'status' => 'publish', 'editMe' => true ) );
AMK_Test::ok( 200 === $r->get_status() && 'public' === get_post_meta( $st_lid, '_amk_access', true ) && 'publish' === get_post_status( $st_lid ) && '1' === get_post_meta( $st_lid, '_amk_edit_me', true ) && 'Free preview' === $r->get_data()['lesson']['accessLabel'], 'Who can watch + publish + "needs checking" saved; the label says "Free preview"' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'link' => '' ) );
AMK_Test::ok( 200 === $r->get_status() && ! AMK_Video::has_video( $st_lid ) && 3723 === AMK_Watch::duration( $st_lid ), 'Clearing the link removes the video (a typed length is kept)' );
amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid, array( 'link' => 'https://youtu.be/dQw4w9WgXcQ' ) );

// Detect.
$d = amk_st_req( $st_sm, 'POST', '/video/detect', array( 'link' => '<iframe src="https://player.vimeo.com/video/76979871?h=8272103f6e"></iframe>' ) )->get_data();
AMK_Test::ok( $d['ok'] && 'vimeo' === $d['provider'] && $d['lengthAuto'], 'Detect: a pasted Vimeo embed code is recognised (length filled in automatically)' );
$d = amk_st_req( $st_sm, 'POST', '/video/detect', array( 'link' => 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345/view' ) )->get_data();
AMK_Test::ok( $d['ok'] && 'drive' === $d['provider'] && ! $d['lengthAuto'], 'Detect: Google Drive recognised (length typed by hand)' );
$d = amk_st_req( $st_sm, 'POST', '/video/detect', array( 'link' => 'hello' ) )->get_data();
AMK_Test::ok( ! $d['ok'] && '' !== $d['error'], 'Detect: something that is not a video link gets a plain message' );

// Create, duplicate, move, delete.
$r     = amk_st_req( $st_sm, 'POST', '/courses/' . $st_c . '/lessons', array( 'title' => '' ) );
$st_nl = $r->get_data()['id'];
AMK_Test::$posts[] = $st_nl;
$st_after_add = AMK_LMS::lesson_ids( $st_c, false );
AMK_Test::ok( 'draft' === get_post_status( $st_nl ) && end( $st_after_add ) === $st_nl && 'New lesson' === get_the_title( $st_nl ), 'Add lesson: a draft "New lesson" at the end of the course' );
$st_ids_before = AMK_LMS::lesson_ids( $st_c, false );
$r             = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid . '/duplicate' );
$st_dup        = $r->get_data()['id'];
AMK_Test::$posts[] = $st_dup;
$st_ids        = AMK_LMS::lesson_ids( $st_c, false );
AMK_Test::ok( 'draft' === get_post_status( $st_dup ) && $st_ids[1] === $st_dup && 'dQw4w9WgXcQ' === get_post_meta( $st_dup, '_amk_video', true ) && false !== strpos( get_the_title( $st_dup ), '(copy)' ), 'Duplicate: a draft copy with the same video, straight after the original' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_dup . '/move', array( 'course' => $st_paid ) );
AMK_Test::ok( 200 === $r->get_status() && $st_paid === AMK_LMS::course_of( $st_dup ) && $st_c === $r->get_data()['before']['course'], 'Move: the lesson goes to the other course (old course returned for Undo)' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_dup . '/move', array( 'course' => 999999 ) );
AMK_Test::eq( $r->get_status(), 422, 'Move to a course that does not exist: refused' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_dup . '/move', array( 'course' => $st_l[1] ) );
AMK_Test::eq( $r->get_status(), 422, 'Move "into" a lesson (not a course): refused' );
$r = amk_st_req( $st_sm, 'DELETE', '/lessons/' . $st_lid );
AMK_Test::ok( 200 === $r->get_status() && 'trash' === get_post_status( $st_lid ), 'Delete lesson: to the bin' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid . '/restore' );
AMK_Test::ok( 200 === $r->get_status() && 'publish' === get_post_status( $st_lid ), 'Undo delete: the lesson is back and still published' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/lessons/' . $st_c . '/duplicate' )->get_status(), 404, 'A course id on a lesson route: 404' );

// Files.
$st_pdf = amk_test_pdf( 'Studio worksheet' );
$st_f   = AMK_LMS::add_file( $st_lid, $st_pdf, 'worksheet.pdf', 'view' );
$r      = amk_st_req( $st_sm, 'GET', '/lessons/' . $st_lid );
$st_fl  = $r->get_data()['files'];
AMK_Test::ok( 1 === count( $st_fl ) && 'worksheet.pdf' === $st_fl[0]['name'] && false !== strpos( $st_fl[0]['url'], '_wpnonce' ) && ! isset( $st_fl[0]['stored'] ), 'Lesson files listed with a protected link (no storage path shown)' );
AMK_Test::eq( amk_st_req( $st_stu, 'DELETE', '/lessons/' . $st_lid . '/files/' . $st_f['id'] )->get_status(), 403, 'A student cannot remove a lesson file' );
$r = amk_st_req( $st_sm, 'DELETE', '/lessons/' . $st_lid . '/files/' . $st_f['id'] );
AMK_Test::ok( 200 === $r->get_status() && ! AMK_LMS::files( $st_lid ) && ! file_exists( AMK_Storage::lesson_dir( $st_lid ) . $st_f['stored'] ), 'Remove file: gone from the lesson and from storage' );
AMK_Test::eq( amk_st_req( $st_sm, 'DELETE', '/lessons/' . $st_lid . '/files/' . $st_f['id'] )->get_status(), 404, 'Removing it again: 404' );
$r = amk_st_req( $st_sm, 'POST', '/lessons/' . $st_lid . '/files', array() );
AMK_Test::ok( 422 === $r->get_status() && 'file' === $r->get_data()['data']['field'], 'Upload without a file: 422 with a plain message' );

AMK_Test::section( 'AMK Studio: Home and badges' );
list( $st_with, $st_total ) = AMK_Admin::video_counts();
$r  = amk_st_req( $st_sm, 'GET', '/home' );
$st_home = $r->get_data();
AMK_Test::ok( 200 === $r->get_status() && $st_home['badges']['courses'] === $st_total - $st_with, 'Courses badge = lessons without a video' );
AMK_Test::ok( false !== strpos( wp_json_encode( $st_home['numbers'] ), $st_with . '\/' . $st_total ), 'At a glance: "lessons with video" uses the real counts' );
AMK_Test::ok( ! $st_home['attention'] || isset( $st_home['attention'][0]['title'], $st_home['attention'][0]['action'] ), 'Needs your attention: each item has a title and an action' );
AMK_Test::eq( amk_st_req( $st_par, 'GET', '/home' )->get_status(), 403, 'Parents cannot open Studio Home' );

AMK_Test::section( 'AMK Studio: the /studio page and Site Manager redirects' );
AMK_Test::ok( AMK_Studio::can_open( $st_sm ) && AMK_Studio::can_open( $st_admin ) && ! AMK_Studio::can_open( $st_stu ) && ! AMK_Studio::can_open( $st_par ) && ! AMK_Studio::can_open( $st_free ) && ! AMK_Studio::can_open( 0 ), 'Studio opens for administrators and Site Managers only' );
AMK_Test::ok( 0 === strpos( AMK_Studio::url(), home_url() ) && false !== strpos( AMK_Studio::url( 'courses/5' ), '#/courses/5' ), 'Studio address, with screens after #/' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'index.php', array() ), 'home', 'Site Manager: the wp-admin dashboard opens Studio Home' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'edit.php', array( 'post_type' => 'amk_lesson' ) ), 'courses', 'Site Manager: the Lessons list opens Studio Courses' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'admin.php', array( 'page' => 'amk-video-links' ) ), 'courses', 'Site Manager: Video links opens Studio Courses' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'post.php', array( 'post' => $st_lid, 'action' => 'edit' ) ), 'courses/' . $st_c . '/lesson/' . $st_lid, 'Site Manager: editing a lesson opens it in Studio' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'admin.php', array( 'page' => 'amk', 'amk_blocked' => '1' ) ), 'blocked', 'A blocked screen still tells the Site Manager why (in Studio)' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'admin.php', array( 'page' => 'amk-settings' ) ), '', 'Screens Studio does not fully cover stay in wp-admin (AMK Settings)' );
amk_test_as( $st_sm );
$GLOBALS['pagenow']           = 'index.php';
$_SERVER['REQUEST_METHOD']    = 'GET';
$r = amk_test_run( array( 'AMK_Studio', 'redirect_site_manager' ) );
AMK_Test::ok( 0 === strpos( $r, 'redirect:' . AMK_Studio::url() ), 'Site Manager opening wp-admin is sent to Studio' );
amk_test_as( $st_admin );
AMK_Test::eq( amk_test_run( array( 'AMK_Studio', 'redirect_site_manager' ) ), 'returned', 'Administrators stay in wp-admin' );
AMK_Test::eq( AMK_Studio::login_redirect( admin_url(), '', get_userdata( $st_sm ) ), AMK_Studio::url(), 'Site Manager logging in lands in Studio' );
AMK_Test::eq( AMK_Studio::login_redirect( admin_url(), '', get_userdata( $st_admin ) ), admin_url(), 'Administrators log in as before' );
AMK_Test::eq( AMK_Auth::redirect_for( '', get_userdata( $st_sm ) ), AMK_Studio::url(), 'AMK log-in form: Site Manager lands in Studio' );

// The page shell.
amk_test_as( $st_sm );
$st_name = function () {
	return 'AMK </script><b>x</b>';
};
add_filter( 'pre_option_blogname', $st_name );
ob_start();
AMK_Studio::render();
$st_html = ob_get_clean();
remove_filter( 'pre_option_blogname', $st_name );
AMK_Test::ok( false === strpos( $st_html, '</script><b>' ) && false !== strpos( $st_html, 'window.AMK_STUDIO' ), 'Studio page: start data is escaped inside the script tag' );
AMK_Test::ok( false !== strpos( $st_html, 'type="importmap"' ) && false !== strpos( $st_html, 'standalone.module.js?ver=' . AMK_VERSION ) && false === strpos( $st_html, 'unpkg' ) && false === strpos( $st_html, 'cdn.' ), 'Studio scripts are bundled with the plugin (no CDN), versioned' );
AMK_Test::ok( false !== strpos( $st_html, 'noindex' ), 'Studio page is not indexed by search engines' );
$st_boot = AMK_Studio::boot();
AMK_Test::ok( '' === $st_boot['wpAdmin'] && in_array( 'courses', wp_list_pluck( $st_boot['nav'], 'key' ), true ), 'Site Manager: no "Open WordPress admin" link; Courses in the menu' );
amk_test_as( $st_admin );
AMK_Test::ok( '' !== AMK_Studio::boot()['wpAdmin'], 'Administrators get the "Open WordPress admin" link' );
amk_test_as( $st_stu );
set_query_var( AMK_Studio::QV, '1' );
$r = amk_test_run( array( 'AMK_Studio', 'maybe_render' ) );
AMK_Test::ok( 0 === strpos( $r, 'die:' ) && false !== strpos( $r, 'does not have access' ), 'A student opening /studio gets a polite "no access" page' );
amk_test_as( 0 );
$r = amk_test_run( array( 'AMK_Studio', 'maybe_render' ) );
AMK_Test::ok( 0 === strpos( $r, 'redirect:' ) && false !== strpos( $r, 'wp-login.php' ), 'A visitor opening /studio is asked to log in' );
set_query_var( AMK_Studio::QV, '' );

// Every Studio PHP file starts with the ABSPATH check; JS has no eval and no remote code.
foreach ( array( 'includes/class-studio.php', 'includes/class-studio-api.php', 'includes/class-studio-shop.php', 'includes/class-studio-site.php', 'includes/class-studio-settings.php' ) as $f ) {
	AMK_Test::ok( false !== strpos( substr( file_get_contents( AMK_DIR . $f ), 0, 600 ), "defined( 'ABSPATH' ) || exit;" ), $f . ': ABSPATH check at the top' );
}
$st_js = '';
foreach ( glob( AMK_DIR . 'assets/studio/*.js' ) as $f ) {
	$st_js .= file_get_contents( $f );
}
AMK_Test::ok( ! preg_match( '/\beval\s*\(|new Function\s*\(|innerHTML\s*=|https?:\/\/(?!docs\.google\.com|meet\.google\.com\/abc-defg-hij)/', $st_js ), 'Studio JS: no eval, no innerHTML, no remote addresses (only example text in hints)' );

amk_st_fresh_limits( $st_sm, $st_admin );
require __DIR__ . '/studio-people.php';
amk_st_fresh_limits( $st_sm, $st_admin );
require __DIR__ . '/studio-phase3.php';
amk_st_fresh_limits( $st_sm, $st_admin );
require __DIR__ . '/studio-shop.php';
amk_st_fresh_limits( $st_sm, $st_admin );
require __DIR__ . '/studio-site.php';

amk_test_as( $admin_id );
