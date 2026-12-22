<?php
/**
 * AMK Studio phase 3 (2.2.0): quizzes, classes & attendance, announcements.
 * Loaded by studio.php (uses AMK_Test, amk_st_req and the users made there).
 *
 * @package AMK
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'amk_st_mail' ) ) {
	/** The last captured email to one address, or null. */
	function amk_st_mail( $email ) {
		$found = null;
		foreach ( AMK_Test::$mail as $m ) {
			$to = is_array( $m['to'] ) ? $m['to'] : array_map( 'trim', explode( ',', (string) $m['to'] ) );
			if ( in_array( $email, $to, true ) ) {
				$found = $m;
			}
		}
		return $found;
	}
}

/* ---------------------------------------------------------------------
 * Who may use the new routes (the matrix in studio.php covers every route
 * for guest / student / free / parent / Site Manager / administrator).
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.2.0): who may use the Classes and Announcements routes' );
$p3_classes = AMK_Test::user( 'subscriber' );
get_userdata( $p3_classes )->add_cap( 'manage_amk_classes' );
foreach ( array( '/classes', '/classes/timetable', '/classes/students' ) as $p ) {
	AMK_Test::eq( amk_st_req( 0, 'GET', $p )->get_status(), 401, 'Guest: GET ' . $p . ' answers 401' );
	AMK_Test::eq( amk_st_req( $st_stu, 'GET', $p )->get_status(), 403, 'Student: GET ' . $p . ' answers 403' );
	AMK_Test::eq( amk_st_req( $st_par, 'GET', $p )->get_status(), 403, 'Parent: GET ' . $p . ' answers 403' );
	AMK_Test::eq( amk_st_req( $st_sm, 'GET', $p )->get_status(), 200, 'Site Manager: GET ' . $p . ' answers 200' );
}
AMK_Test::eq( amk_st_req( $p3_classes, 'GET', '/classes' )->get_status(), 200, 'Staff with only the Classes capability: GET /classes answers 200' );
AMK_Test::eq( amk_st_req( $p3_classes, 'GET', '/announcements' )->get_status(), 403, 'Staff with only the Classes capability: GET /announcements answers 403 (it needs Students)' );
AMK_Test::eq( amk_st_req( $st_inbox, 'GET', '/classes' )->get_status(), 403, 'Inbox-only staff: GET /classes answers 403' );
AMK_Test::eq( amk_st_req( 0, 'GET', '/announcements' )->get_status(), 401, 'Guest: GET /announcements answers 401' );
AMK_Test::eq( amk_st_req( $st_free, 'POST', '/announcements', array( 'subject' => 'x', 'message' => 'x', 'audience' => 'everyone' ) )->get_status(), 403, 'Free account: POST /announcements answers 403' );
AMK_Test::eq( amk_st_req( $st_sm, 'GET', '/announcements' )->get_status(), 200, 'Site Manager: GET /announcements answers 200' );
$p3_boot = ( function () use ( $p3_classes ) {
	amk_test_as( $p3_classes );
	return wp_list_pluck( AMK_Studio::boot()['nav'], 'key' );
} )();
AMK_Test::ok( in_array( 'classes', $p3_boot, true ) && ! in_array( 'announcements', $p3_boot, true ), 'Studio menu for Classes-only staff: Classes & attendance, no Announcements' );

/* ---------------------------------------------------------------------
 * Quizzes
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.2.0): lesson quizzes' );
$p3_q = function ( $n, $correct = 0 ) {
	$out = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$out[] = array(
			'q'       => 'Question ' . $i,
			'answers' => array( 'Right ' . $i, 'Wrong ' . $i ),
			'correct' => $correct,
			'explain' => 'Because ' . $i,
		);
	}
	return $out;
};
$p3_bad = array(
	'11 questions'          => array( array( 'questions' => $p3_q( 11 ) ), 'up to 10 questions' ),
	'one answer'            => array( array( 'questions' => array( array( 'q' => 'Q', 'answers' => array( 'A' ), 'correct' => 0 ) ) ), 'at least two answers' ),
	'five answers'          => array( array( 'questions' => array( array( 'q' => 'Q', 'answers' => array( 'A', 'B', 'C', 'D', 'E' ), 'correct' => 0 ) ) ), 'up to four answers' ),
	'same answer twice'     => array( array( 'questions' => array( array( 'q' => 'Q', 'answers' => array( 'Yes', 'yes' ), 'correct' => 0 ) ) ), 'two answers are the same' ),
	'no correct answer'     => array( array( 'questions' => array( array( 'q' => 'Q', 'answers' => array( 'A', 'B' ) ) ) ), 'choose the correct answer' ),
	'empty question'        => array( array( 'questions' => array( array( 'q' => '', 'answers' => array( 'A', 'B' ), 'correct' => 0 ) ) ), 'type the question' ),
	'pass mark 150'         => array( array( 'questions' => $p3_q( 1 ), 'pass' => '150' ), 'pass mark is a whole number' ),
	'tries 99'              => array( array( 'questions' => $p3_q( 1 ), 'tries' => '99' ), 'Tries' ),
	'must pass, no question' => array( array( 'questions' => array(), 'must_pass' => true ), 'at least one question' ),
);
foreach ( $p3_bad as $label => $case ) {
	$r = AMK_Quiz::sanitize( $case[0] );
	AMK_Test::ok( is_wp_error( $r ) && false !== stripos( $r->get_error_message(), $case[1] ), 'Quiz check refuses: ' . $label . ( is_wp_error( $r ) ? ' ("' . $r->get_error_message() . '")' : '' ) );
}
$p3_good = AMK_Quiz::sanitize( array( 'questions' => $p3_q( 2 ), 'pass' => '', 'tries' => '2', 'must_pass' => true ) );
AMK_Test::ok( ! is_wp_error( $p3_good ) && 2 === count( $p3_good['questions'] ) && 2 === $p3_good['tries'] && $p3_good['must_pass'], 'A good quiz is accepted (2 questions, 2 tries, must pass)' );

AMK_Test::settings( array( 'quiz_pass_pct' => 70 ) );
$p3_course = AMK_Test::post( array( 'post_type' => 'amk_course', 'post_title' => 'P3 quiz course' ), array( '_amk_access' => 'students' ) );
$p3_lesson = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'P3 quiz lesson' ), array( '_amk_course_id' => $p3_course ) );
$p3_res    = amk_st_req( $st_sm, 'POST', '/lessons/' . $p3_lesson, array( 'quiz' => array( 'questions' => $p3_q( 2 ), 'pass' => '', 'tries' => '2', 'must_pass' => true ) ) );
AMK_Test::eq( $p3_res->get_status(), 200, 'Studio saves a quiz on the lesson (POST /lessons/{id} with quiz)' );
$p3_res = amk_st_req( $st_sm, 'POST', '/lessons/' . $p3_lesson, array( 'quiz' => array( 'questions' => $p3_q( 11 ) ) ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'quiz' === $p3_res->get_data()['data']['field'], 'Studio refuses a quiz with 11 questions (422, field "quiz")' );
AMK_Test::eq( AMK_Quiz::pass_mark( $p3_lesson ), 70, 'Empty pass mark uses AMK Settings (70%)' );
$p3_html = AMK_Quiz::panel( $st_stu, $p3_lesson );
AMK_Test::ok( false !== strpos( $p3_html, 'Question 1' ) && false === strpos( $p3_html, 'Because 1' ) && false === strpos( $p3_html, 'data-correct' ), 'Lesson page shows the questions, never the correct answers or explanations before an attempt' );
AMK_Test::ok( AMK_Quiz::blocks( $st_stu, $p3_lesson ) && ! AMK_Watch::can_complete( $st_stu, $p3_lesson ), '"Must pass to complete": the lesson cannot be completed before passing' );
$p3_r = AMK_Quiz::submit( $st_stu, $p3_lesson, array( 0 ) );
AMK_Test::ok( is_wp_error( $p3_r ) && false !== strpos( $p3_r->get_error_message(), 'question 2' ), 'An unanswered question is refused: "' . ( is_wp_error( $p3_r ) ? $p3_r->get_error_message() : '' ) . '"' );
$p3_r = AMK_Quiz::submit( $st_stu, $p3_lesson, array( 0, 1 ) );
AMK_Test::ok( ! is_wp_error( $p3_r ) && 50 === $p3_r['percent'] && ! $p3_r['passed'] && 1 === $p3_r['triesLeft'] && null === $p3_r['marks'][1]['correct'] && '' === $p3_r['marks'][1]['explain'], 'Fail (50%): one try left, the correct answer stays hidden' );
AMK_Test::ok( ! in_array( $p3_lesson, AMK_LMS::completed( $st_stu, $p3_course ), true ), 'A failed attempt does not complete the lesson' );
$p3_r = AMK_Quiz::submit( $st_stu, $p3_lesson, array( 0, 0 ) );
AMK_Test::ok( ! is_wp_error( $p3_r ) && $p3_r['passed'] && $p3_r['justDone'] && 0 === $p3_r['marks'][1]['correct'] && 'Because 2' === $p3_r['marks'][1]['explain'], 'Pass (100%): the lesson is completed and the answers with explanations are shown' );
AMK_Test::ok( in_array( $p3_lesson, AMK_LMS::completed( $st_stu, $p3_course ), true ), 'Passing completes the lesson (it is in the student\'s completed list)' );
$p3_r = AMK_Quiz::submit( $st_stu, $p3_lesson, array( 0, 0 ) );
AMK_Test::ok( is_wp_error( $p3_r ) && 409 === $p3_r->get_error_data()['status'], 'All tries used: another attempt is refused (409)' );
$p3_best = AMK_Quiz::result( $st_stu, $p3_lesson );
AMK_Test::ok( 2 === $p3_best['tries'] && 100 === (int) $p3_best['best'] && $p3_best['passed'], 'Best score kept: 100%, passed, 2 tries' );
$p3_prog = amk_st_req( $st_sm, 'GET', '/students/' . $st_stu . '/progress' )->get_data();
$p3_row  = null;
foreach ( $p3_prog['courses'] as $c ) {
	foreach ( $c['rows'] as $row ) {
		if ( (int) $row['id'] === $p3_lesson ) {
			$p3_row = $row;
		}
	}
}
AMK_Test::ok( $p3_row && $p3_row['quiz'] && 100 === (int) $p3_row['quiz']['best'] && $p3_prog['quizzes'], 'Studio Students → Progress shows the quiz score' );
$p3_parent_view = AMK_Progress::parent_html( $st_stu );
AMK_Test::ok( false !== strpos( $p3_parent_view, 'Quiz' ) || false !== strpos( $p3_parent_view, 'quiz' ), 'Parent summary mentions the quiz result' );
amk_st_req( $st_sm, 'POST', '/students/' . $st_stu . '/lessons/' . $p3_lesson, array( 'op' => 'quizreset' ) );
AMK_Test::eq( AMK_Quiz::result( $st_stu, $p3_lesson )['tries'], 0, 'Studio "Reset quiz" clears the attempts' );
$p3_lesson2 = AMK_Test::post( array( 'post_type' => 'amk_lesson', 'post_title' => 'P3 optional quiz' ), array( '_amk_course_id' => $p3_course ) );
AMK_Quiz::save( $p3_lesson2, AMK_Quiz::sanitize( array( 'questions' => $p3_q( 1 ), 'tries' => '0' ) ) );
AMK_Test::ok( ! AMK_Quiz::blocks( $st_stu, $p3_lesson2 ) && null === AMK_Quiz::tries_left( $st_stu, $p3_lesson2 ), 'Quiz without "must pass": completion is not blocked; tries 0 = no limit' );
AMK_Watch::set_complete( $st_stu, $p3_lesson, false );

/* ---------------------------------------------------------------------
 * Classes & attendance
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.2.0): class groups, register and attendance %' );
amk_st_fresh_limits( $st_sm, $p3_classes );
$p3_breaks_backup = get_option( AMK_Attendance::BREAKS, false );
AMK_Test::settings( array( 'term_name' => 'Test term', 'term_start' => '2027-01-04', 'term_end' => '2027-03-26' ) );
$p3_res = amk_st_req( $p3_classes, 'POST', '/groups', array( 'title' => 'P3 group', 'day' => 'monday', 'start' => '18:00', 'end' => '17:00' ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'end' === $p3_res->get_data()['data']['field'], 'Class group: end time before start time is refused (field "end")' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/groups', array( 'title' => 'P3 group', 'day' => 'monday', 'start' => '17:00', 'end' => '18:00', 'meetUrl' => 'http://meet.google.com/abc' ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'meetUrl' === $p3_res->get_data()['data']['field'], 'Class group: a Meet link without https:// is refused' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/groups', array( 'title' => 'P3 group', 'subject' => 'language', 'year' => 'year-11', 'day' => 'monday', 'start' => '17:00', 'end' => '18:00', 'placesTotal' => '6', 'status' => 'auto', 'meetUrl' => 'https://meet.google.com/abc-defg-hij' ) );
$p3_g   = (int) $p3_res->get_data()['id'];
AMK_Test::$posts[] = $p3_g;
AMK_Test::ok( 200 === $p3_res->get_status() && $p3_g && 'Monday, 5:00–6:00 pm' === $p3_res->get_data()['when'], 'Class group created from Studio (Monday, 5:00–6:00 pm)' );
$p3_g2 = AMK_Test::post( array( 'post_type' => 'amk_class_group', 'post_title' => 'P3 other group' ), array( '_amk_day' => 'tuesday', '_amk_start' => '17:00' ) );
$p3_s1 = AMK_Test::user( 'amk_student', array( 'display_name' => 'Pat Present', 'first_name' => 'Pat' ) );
$p3_s2 = AMK_Test::user( 'amk_student', array( 'display_name' => 'Ola Other' ) );
$p3_pa = AMK_Test::user( 'amk_parent' );
$p3_po = AMK_Test::user( 'amk_parent' );
AMK_Access::link_parent( $p3_pa, $p3_s1 );
AMK_Access::link_parent( $p3_po, $p3_s2 );
AMK_Test::eq( amk_st_req( $p3_classes, 'POST', '/groups/' . $p3_g . '/members', array( 'user' => $p3_pa, 'add' => true ) )->get_status(), 404, 'A parent account cannot be added to a class group' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/groups/' . $p3_g . '/members', array( 'user' => $p3_s1, 'add' => true ) );
AMK_Test::ok( 200 === $p3_res->get_status() && 1 === count( $p3_res->get_data()['members'] ), 'Student added to the group from Studio' );
amk_st_req( $p3_classes, 'POST', '/groups/' . $p3_g2 . '/members', array( 'user' => $p3_s2, 'add' => true ) );
AMK_Test::ok( in_array( $p3_g, AMK_Access::groups_of( $p3_s1 ), true ) && ! in_array( $p3_g, AMK_Access::groups_of( $p3_s2 ), true ), 'Membership is stored on the student (groups_of)' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/register', array( 'group' => $p3_g, 'date' => '2099-01-05', 'marks' => array() ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'date' === $p3_res->get_data()['data']['field'], 'Register for a future date is refused' );
$p3_res = amk_st_req(
	$p3_classes,
	'POST',
	'/register',
	array(
		'group' => $p3_g,
		'date'  => '2026-11-30',
		'marks' => array(
			array( 'user' => $p3_s1, 'status' => 'present', 'note' => '=SUM(A1:A9)' ),
			array( 'user' => $p3_s2, 'status' => 'present' ),
		),
	)
);
AMK_Test::ok( 200 === $p3_res->get_status() && 1 === $p3_res->get_data()['counts']['present'], 'Register saved; a student from another group is ignored' );
amk_st_req( $p3_classes, 'POST', '/register', array( 'group' => $p3_g, 'date' => '2026-12-07', 'marks' => array( array( 'user' => $p3_s1, 'status' => 'late', 'note' => 'Bus' ) ) ) );
amk_st_req( $p3_classes, 'POST', '/register', array( 'group' => $p3_g, 'date' => '2026-12-14', 'marks' => array( array( 'user' => $p3_s1, 'status' => 'absent' ) ) ) );
amk_st_req( $p3_classes, 'POST', '/register', array( 'group' => $p3_g, 'date' => '2026-12-14', 'marks' => array( array( 'user' => $p3_s1, 'status' => 'present' ) ) ) );
amk_st_req( $p3_classes, 'POST', '/register', array( 'group' => $p3_g, 'date' => '2026-11-23', 'marks' => array( array( 'user' => $p3_s1, 'status' => 'absent' ) ) ) );
$p3_sum = AMK_Attendance::summary( $p3_s1 );
AMK_Test::ok( $p3_sum && 4 === $p3_sum['total'] && 75 === $p3_sum['percent'] && 1 === $p3_sum['late'], 'Attendance %: present + late out of every class marked (3 of 4 = 75%); a changed mark replaces the old one' );
AMK_Test::eq( AMK_Attendance::summary( $p3_s2 ), null, 'No marks: no attendance % (not 0%)' );
AMK_Test::eq( AMK_Attendance::group_percent( $p3_g ), 75, 'Group attendance % (75%)' );
$p3_prog = amk_st_req( $st_sm, 'GET', '/students/' . $p3_s1 . '/progress' )->get_data();
AMK_Test::ok( isset( $p3_prog['attendance']['percent'] ) && 75 === $p3_prog['attendance']['percent'] && 4 === count( $p3_prog['attendance']['recent'] ), 'Studio Students → Progress shows attendance 75% with the recent classes' );
$p3_dash = ( function () use ( $p3_pa ) {
	amk_test_as( $p3_pa );
	return amk_test_dashboard() . amk_test_dashboard( array( 'view' => 'attendance' ) );
} )();
AMK_Test::ok( false !== strpos( $p3_dash, 'Class attendance' ) && false !== strpos( $p3_dash, '75%' ) && false !== strpos( $p3_dash, 'Bus' ), 'Parent dashboard shows the child\'s attendance (75%); the Attendance section has the notes' );
$p3_dash_o = ( function () use ( $p3_po ) {
	amk_test_as( $p3_po );
	return amk_test_dashboard();
} )();
AMK_Test::ok( false === strpos( $p3_dash_o, 'Pat Present' ) && false === strpos( $p3_dash_o, '75%' ), 'Another parent does not see that child\'s attendance' );
$p3_csv = amk_st_req( $p3_classes, 'GET', '/attendance/export?group=' . $p3_g )->get_data();
AMK_Test::ok( 4 === $p3_csv['count'] && false !== strpos( $p3_csv['csv'], "'=SUM(A1:A9)" ) && false === strpos( $p3_csv['csv'], ',=SUM' ), 'Attendance CSV: 4 marks; a note starting with "=" is escaped against formulas' );
AMK_Test::eq( amk_st_req( $p3_classes, 'GET', '/attendance/export?from=2026-12-10&to=2026-12-01' )->get_status(), 422, 'Attendance CSV: "to" before "from" is refused' );

// Holidays and term dates.
$p3_res = amk_st_req( $p3_classes, 'POST', '/term', array( 'name' => 'Test term', 'start' => '2027-01-04', 'end' => '2027-03-26', 'breaks' => array( array( 'name' => '', 'from' => '2027-02-15' ) ) ) );
AMK_Test::eq( $p3_res->get_status(), 422, 'Term: a holiday without a name is refused' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/term', array( 'name' => 'Test term', 'start' => '2027-03-26', 'end' => '2027-01-04' ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'end' === $p3_res->get_data()['data']['field'], 'Term: last day before the first day is refused' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/term', array( 'name' => 'Test term', 'start' => '2027-01-04', 'end' => '2027-03-26', 'breaks' => array( array( 'name' => 'Half term', 'from' => '2027-02-15', 'to' => '2027-02-19' ) ) ) );
AMK_Test::ok( 200 === $p3_res->get_status() && 1 === count( AMK_Attendance::breaks() ), 'Term dates and a half term saved' );
AMK_Test::ok( AMK_Attendance::meets_on( $p3_g, '2027-02-08' ) && ! AMK_Attendance::meets_on( $p3_g, '2027-02-15' ) && ! AMK_Attendance::meets_on( $p3_g, '2027-04-05' ), 'A Monday group meets in term, not in half term or after the term' );
$p3_reg = amk_st_req( $p3_classes, 'GET', '/register?group=' . $p3_g . '&date=2027-02-15' )->get_data();
AMK_Test::ok( false !== strpos( $p3_reg['reason'], 'Half term' ) && false !== strpos( $p3_reg['reason'], 'No register is needed' ), 'Register on a holiday: "No register is needed"' );
$p3_now = function ( $when ) {
	return function () use ( $when ) {
		return new DateTimeImmutable( $when, wp_timezone() );
	};
};
$p3_cb = $p3_now( '2027-01-11 17:30' );
add_filter( 'amk_now', $p3_cb );
amk_test_as( $st_sm );
AMK_Test::ok( in_array( $p3_g, wp_list_pluck( AMK_Attendance::due_today(), 'ID' ), true ), 'Monday 17:30 in term with no register: the class is due' );
$p3_home = amk_st_req( $st_sm, 'GET', '/home' )->get_data();
AMK_Test::ok( false !== strpos( wp_json_encode( $p3_home['attention'] ), 'without attendance taken' ) && $p3_home['badges']['classes'] >= 1, 'Home "Needs your attention": classes today without attendance taken, and the sidebar badge' );
amk_st_req( $p3_classes, 'POST', '/register', array( 'group' => $p3_g, 'date' => '2027-01-11', 'marks' => array( array( 'user' => $p3_s1, 'status' => 'present' ) ) ) );
AMK_Test::ok( ! in_array( $p3_g, wp_list_pluck( AMK_Attendance::due_today(), 'ID' ), true ), 'After the register is taken, the class is no longer due' );
remove_filter( 'amk_now', $p3_cb );
$p3_cb = $p3_now( '2027-01-11 12:00' );
add_filter( 'amk_now', $p3_cb );
AMK_Attendance::save( $p3_g, '2027-01-11', array( array( 'user' => $p3_s1, 'status' => '' ) ) );
AMK_Test::ok( ! in_array( $p3_g, wp_list_pluck( AMK_Attendance::due_today(), 'ID' ), true ), 'Before the class starts it is not flagged yet' );
remove_filter( 'amk_now', $p3_cb );
$p3_cb = $p3_now( '2027-02-15 18:30' );
add_filter( 'amk_now', $p3_cb );
AMK_Test::ok( ! in_array( $p3_g, wp_list_pluck( AMK_Attendance::due_today(), 'ID' ), true ), 'Half term Monday: no register is due' );
remove_filter( 'amk_now', $p3_cb );
$p3_cb = $p3_now( '2027-02-12 19:00' );
add_filter( 'amk_now', $p3_cb );
$p3_nc = AMK_LMS::next_class( $p3_s1 );
AMK_Test::ok( $p3_nc && '2027-02-22' === $p3_nc['start']->format( 'Y-m-d' ), 'Next live class skips half term (Monday 22 February)' );
remove_filter( 'amk_now', $p3_cb );

// Delete with undo, and tidying up.
amk_st_req( $p3_classes, 'DELETE', '/groups/' . $p3_g2 );
AMK_Test::eq( get_post_status( $p3_g2 ), 'trash', 'Deleting a class group puts it in the bin' );
amk_st_req( $p3_classes, 'POST', '/groups/' . $p3_g2 . '/restore' );
AMK_Test::eq( get_post_status( $p3_g2 ), 'publish', 'Undo puts the class group back' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/groups/' . $p3_g . '/members', array( 'user' => $p3_s1, 'add' => false ) );
AMK_Test::ok( 0 === count( $p3_res->get_data()['members'] ) && 4 === AMK_Attendance::summary( $p3_s1 )['total'], 'Taking a student out of a group keeps their past marks' );
$p3_reg = AMK_Attendance::register( $p3_g, '2026-12-07' );
AMK_Test::ok( 1 === count( $p3_reg ) && $p3_reg[0]['left'], 'An old register still lists the student, marked "no longer in this group"' );
global $wpdb;
$p3_t = AMK_Attendance::table();
wp_delete_post( $p3_g, true );
AMK_Test::eq( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p3_t} WHERE group_id = %d", $p3_g ) ), 0, 'Deleting a class group for good removes its registers' ); // phpcs:ignore

// Masterclasses.
AMK_Test::section( 'AMK Studio (2.2.0): masterclasses' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/masterclasses', array( 'title' => 'P3 past', 'date' => '2020-01-01', 'start' => '10:00', 'price' => '10' ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'date' === $p3_res->get_data()['data']['field'], 'Masterclass with a date in the past is refused' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/masterclasses', array( 'title' => 'P3 mc', 'date' => '2099-03-01', 'start' => '10:00', 'price' => 'ten' ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'price' === $p3_res->get_data()['data']['field'], 'Masterclass price that is not a number is refused' );
$p3_res = amk_st_req( $p3_classes, 'POST', '/masterclasses', array( 'title' => 'P3 mc', 'date' => '2099-03-01', 'start' => '10:00', 'end' => '11:30', 'price' => '£12.50', 'capacity' => '2', 'description' => 'Test', 'shown' => true ) );
$p3_mc  = (int) $p3_res->get_data()['id'];
AMK_Test::$posts[] = $p3_mc;
AMK_Test::ok( 200 === $p3_res->get_status() && '12.50' === $p3_res->get_data()['price'] && 'publish' === get_post_status( $p3_mc ), 'Masterclass created and shown (price 12.50)' );
if ( class_exists( 'WooCommerce' ) ) {
	$p3_pid            = (int) get_post_meta( $p3_mc, '_amk_product_id', true );
	AMK_Test::$posts[] = $p3_pid;
	$p3_prod           = wc_get_product( $p3_pid );
	AMK_Test::ok( $p3_prod && '12.5' === $p3_prod->get_regular_price() && 2 === (int) $p3_prod->get_stock_quantity(), 'Its booking product follows the price and places' );
	$p3_order = wc_create_order();
	$p3_order->add_product( $p3_prod, 1 );
	$p3_order->set_billing_first_name( 'Booked' );
	$p3_order->set_billing_last_name( 'Person' );
	$p3_order->set_billing_email( 'booked@example.test' );
	$p3_order->calculate_totals();
	$p3_order->set_status( 'processing' );
	$p3_order->save();
	$p3_m = amk_st_req( $p3_classes, 'GET', '/masterclasses/' . $p3_mc )->get_data();
	AMK_Test::ok( 1 === $p3_m['booked'] && 'Booked Person' === $p3_m['attendees'][0]['name'], 'Attendee list comes from paid orders (Booked Person)' );
	amk_st_req( $p3_classes, 'DELETE', '/masterclasses/' . $p3_mc );
	AMK_Test::ok( 'trash' === get_post_status( $p3_mc ) && 'draft' === get_post_status( $p3_pid ), 'Deleting a masterclass stops its booking product selling' );
	amk_st_req( $p3_classes, 'POST', '/masterclasses/' . $p3_mc . '/restore' );
	AMK_Test::ok( 'publish' === get_post_status( $p3_mc ) && 'publish' === get_post_status( $p3_pid ), 'Undo brings the masterclass and its booking back' );
	$p3_order->delete( true );
}
amk_st_req( $p3_classes, 'POST', '/masterclasses/' . $p3_mc, array( 'title' => 'P3 mc', 'date' => '2099-03-01', 'start' => '10:00', 'price' => '0', 'shown' => false ) );
$p3_list = amk_st_req( $p3_classes, 'GET', '/classes' )->get_data();
$p3_ids  = wp_list_pluck( $p3_list['masterclasses']['upcoming'], 'id' );
AMK_Test::ok( in_array( $p3_mc, $p3_ids, true ) && ! in_array( $p3_mc, wp_list_pluck( AMK_LMS::upcoming_masterclasses( 50 ), 'ID' ), true ), 'A hidden masterclass is listed in Studio but not on the website' );
$p3_tt = amk_st_req( $p3_classes, 'GET', '/classes/timetable' )->get_data();
AMK_Test::ok( isset( $p3_tt['rows'] ) && in_array( 'P3 other group', wp_list_pluck( $p3_tt['rows'], 'title' ), true ), 'Timetable preview lists the class groups as the website does' );

/* ---------------------------------------------------------------------
 * Announcements
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.2.0): announcements' );
amk_st_fresh_limits( $st_sm, $p3_classes );
global $wpdb;
$p3_first = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ); // phpcs:ignore
$p3_pt    = get_post_type_object( AMK_Announcements::PT );
AMK_Test::ok( $p3_pt && ! $p3_pt->public && ! $p3_pt->publicly_queryable && ! $p3_pt->show_in_rest && ! $p3_pt->show_ui && 'do_not_allow' === $p3_pt->cap->create_posts, 'Announcements are a private post type (not public, no REST, no screen, create_posts do_not_allow)' );
$p3_ga = AMK_Test::post( array( 'post_type' => 'amk_class_group', 'post_title' => 'P3 announce group' ), array( '_amk_day' => 'monday', '_amk_start' => '17:00' ) );
$p3_a1 = AMK_Test::user( 'amk_student', array( 'first_name' => 'Ann' ) );
$p3_a2 = AMK_Test::user( 'amk_student' );
$p3_af = AMK_Test::user( 'amk_free' );
$p3_ap = AMK_Test::user( 'amk_parent' );
AMK_Attendance::set_member( $p3_ga, $p3_a1, true );
AMK_Access::link_parent( $p3_ap, $p3_a1 );
$p3_c = amk_st_req( $st_sm, 'POST', '/announcements/count', array( 'audience' => 'group', 'group' => $p3_ga ) )->get_data();
AMK_Test::eq( $p3_c['people'], 1, 'Count while writing: the group has 1 person' );
$p3_ev = AMK_Announcements::recipients( 'everyone' );
$p3_mb = AMK_Announcements::recipients( 'members' );
AMK_Test::ok( in_array( $p3_af, $p3_ev, true ) && in_array( $p3_ap, $p3_ev, true ) && ! in_array( $st_sm, $p3_ev, true ), 'Everyone: students, free accounts and parents, never staff' );
AMK_Test::ok( in_array( $p3_a2, $p3_mb, true ) && ! in_array( $p3_af, $p3_mb, true ) && ! in_array( $p3_ap, $p3_mb, true ), 'Members only: no free accounts or parents' );
AMK_Test::eq( AMK_Announcements::recipients( 'group_parents', $p3_ga ), array( $p3_ap ), 'Parents of a group: only the linked parent' );
$p3_res = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => '', 'message' => 'x', 'audience' => 'everyone' ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'subject' === $p3_res->get_data()['data']['field'], 'No subject: refused' );
$p3_res = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'x', 'message' => 'x', 'audience' => 'group', 'group' => 999999 ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'group' === $p3_res->get_data()['data']['field'], 'A class group that does not exist: refused' );
$p3_empty = AMK_Test::post( array( 'post_type' => 'amk_class_group', 'post_title' => 'P3 empty group' ), array( '_amk_day' => 'friday', '_amk_start' => '17:00' ) );
$p3_res   = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'x', 'message' => 'x', 'audience' => 'group', 'group' => $p3_empty ) );
AMK_Test::ok( 422 === $p3_res->get_status() && false !== strpos( $p3_res->get_data()['message'], 'No one' ), 'An audience with no one in it: refused' );
AMK_Test::$mail = array();
$p3_res = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 group news & <b>more</b>', 'message' => "Line one\nLine <script>two</script>", 'audience' => 'group', 'group' => $p3_ga ) );
$p3_aid = (int) $p3_res->get_data()['item']['id'];
AMK_Test::$posts[] = $p3_aid;
$p3_m1  = amk_st_mail( get_userdata( $p3_a1 )->user_email );
AMK_Test::ok( 200 === $p3_res->get_status() && 'sent' === $p3_res->get_data()['item']['state'] && 1 === $p3_res->get_data()['item']['sent'], 'Send now to a group: sent (1 email)' );
AMK_Test::ok( $p3_m1 && 1 === count( AMK_Test::$mail ) && ! amk_st_mail( get_userdata( $p3_a2 )->user_email ) && ! amk_st_mail( get_userdata( $p3_ap )->user_email ), 'Only that group gets the email (not other students, not parents)' );
AMK_Test::ok( $p3_m1 && false !== strpos( $p3_m1['message'], 'Hello Ann' ) && false !== strpos( $p3_m1['message'], 'amk_unsub=' . $p3_a1 ) && false === strpos( $p3_m1['message'], '<script>' ), 'Branded email: greeting, unsubscribe link, no script tags' );
AMK_Test::ok( $p3_m1 && preg_grep( '/^List-Unsubscribe: </', (array) $p3_m1['headers'] ) && preg_grep( '/^List-Unsubscribe-Post: List-Unsubscribe=One-Click$/', (array) $p3_m1['headers'] ), 'Email carries List-Unsubscribe and one-click headers' );
$p3_d1 = ( function () use ( $p3_a1 ) {
	amk_test_as( $p3_a1 );
	return amk_test_dashboard();
} )();
$p3_d2 = ( function () use ( $p3_a2 ) {
	amk_test_as( $p3_a2 );
	return amk_test_dashboard();
} )();
AMK_Test::ok( false !== strpos( $p3_d1, 'P3 group news &amp; more' ) && false === strpos( $p3_d1, '<script>' ), 'The group member\'s dashboard shows it (escaped)' );
AMK_Test::ok( false === strpos( $p3_d2, 'P3 group news' ), 'A student outside the group does not see it' );
// Parents of the group.
AMK_Test::$mail = array();
amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 for parents', 'message' => 'x', 'audience' => 'group_parents', 'group' => $p3_ga ) );
AMK_Test::ok( amk_st_mail( get_userdata( $p3_ap )->user_email ) && ! amk_st_mail( get_userdata( $p3_a1 )->user_email ), 'Parents of a group: the parent gets it, the student does not' );
// Unsubscribe.
$p3_url = AMK_Announcements::unsubscribe_url( $p3_a1 );
wp_parse_str( (string) wp_parse_url( $p3_url, PHP_URL_QUERY ), $p3_q );
AMK_Test::ok( AMK_Announcements::token_ok( $p3_a1, $p3_q['t'] ) && ! AMK_Announcements::token_ok( $p3_a2, $p3_q['t'] ) && ! AMK_Announcements::token_ok( $p3_a1, 'x' . substr( $p3_q['t'], 1 ) ), 'Unsubscribe link is signed per person (another person or a changed token is refused)' );
$_GET                      = $p3_q;
$_SERVER['REQUEST_METHOD'] = 'GET';
$p3_out                    = amk_test_run( array( 'AMK_Announcements', 'unsubscribe_page' ) );
AMK_Test::ok( false !== strpos( $p3_out, 'Unsubscribe from announcement emails?' ) && ! AMK_Announcements::opted_out( $p3_a1 ), 'Opening the link only asks (link scanners change nothing)' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST                     = array( 'List-Unsubscribe' => 'One-Click' );
$p3_out                    = amk_test_run( array( 'AMK_Announcements', 'unsubscribe_page' ) );
AMK_Test::ok( false !== strpos( $p3_out, 'You are unsubscribed' ) && AMK_Announcements::opted_out( $p3_a1 ), 'One-click POST from the email app unsubscribes' );
$_GET                      = array( 'amk_unsub' => $p3_a1, 't' => 'forged' );
$p3_out                    = amk_test_run( array( 'AMK_Announcements', 'unsubscribe_page' ) );
AMK_Test::ok( false !== strpos( $p3_out, 'not valid' ), 'A forged link is refused' );
$_GET                      = array();
$_POST                     = array();
$_SERVER['REQUEST_METHOD'] = 'GET';
AMK_Test::$mail = array();
amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 normal', 'message' => 'x', 'audience' => 'group', 'group' => $p3_ga ) );
AMK_Test::ok( ! amk_st_mail( get_userdata( $p3_a1 )->user_email ), 'After unsubscribing: no email for a normal announcement' );
$p3_d1 = ( function () use ( $p3_a1 ) {
	amk_test_as( $p3_a1 );
	return amk_test_dashboard();
} )();
AMK_Test::ok( false !== strpos( $p3_d1, 'P3 normal' ), '…but it still shows on their dashboard' );
amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 important', 'message' => 'x', 'audience' => 'group', 'group' => $p3_ga, 'important' => true ) );
$p3_mi = amk_st_mail( get_userdata( $p3_a1 )->user_email );
AMK_Test::ok( $p3_mi && ! preg_grep( '/^List-Unsubscribe/', (array) $p3_mi['headers'] ) && false === strpos( $p3_mi['message'], 'amk_unsub=' ), 'Important class information still reaches them, without an unsubscribe link' );
// Schedule, cancel, overdue.
$p3_res = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 later', 'message' => 'x', 'audience' => 'group', 'group' => $p3_ga, 'when' => 'later', 'sendAt' => wp_date( 'Y-m-d H:i', time() - 600 ) ) );
AMK_Test::ok( 422 === $p3_res->get_status() && 'sendAt' === $p3_res->get_data()['data']['field'], 'Scheduling in the past is refused' );
$p3_res = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 later', 'message' => 'x', 'audience' => 'group', 'group' => $p3_ga, 'when' => 'later', 'sendAt' => wp_date( 'Y-m-d H:i', time() + 200 * DAY_IN_SECONDS ) ) );
AMK_Test::eq( $p3_res->get_status(), 422, 'Scheduling more than 90 days ahead is refused' );
$p3_res = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 later', 'message' => 'x', 'audience' => 'group', 'group' => $p3_ga, 'when' => 'later', 'sendAt' => wp_date( 'Y-m-d H:i', time() + 3600 ) ) );
$p3_sid = (int) $p3_res->get_data()['item']['id'];
AMK_Test::$posts[] = $p3_sid;
AMK_Test::ok( 'scheduled' === $p3_res->get_data()['item']['state'] && wp_next_scheduled( 'amk_announce_send', array( $p3_sid ) ), 'Scheduled: state "Scheduled" with a single cron event' );
AMK_Test::eq( amk_st_req( $st_sm, 'DELETE', '/announcements/' . $p3_sid )->get_status(), 422, 'A scheduled announcement must be cancelled before deleting' );
amk_st_req( $st_sm, 'POST', '/announcements/' . $p3_sid . '/cancel' );
AMK_Test::ok( 'cancelled' === get_post_meta( $p3_sid, '_amk_state', true ) && ! wp_next_scheduled( 'amk_announce_send', array( $p3_sid ) ), 'Cancel: not sent, cron event removed' );
$p3_res = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 overdue', 'message' => 'x', 'audience' => 'group', 'group' => $p3_ga, 'when' => 'later', 'sendAt' => wp_date( 'Y-m-d H:i', time() + 3600 ) ) );
$p3_oid = (int) $p3_res->get_data()['item']['id'];
AMK_Test::$posts[] = $p3_oid;
wp_clear_scheduled_hook( 'amk_announce_send', array( $p3_oid ) );
update_post_meta( $p3_oid, '_amk_send_at', time() - 5 );
AMK_Announcements::catch_up();
AMK_Test::eq( get_post_meta( $p3_oid, '_amk_state', true ), 'sent', 'An overdue scheduled announcement is sent by the daily catch-up (when WP-Cron missed it)' );
// Batches.
$p3_batch = array();
for ( $i = 0; $i < AMK_Announcements::BATCH + 3; $i++ ) {
	$u = AMK_Test::user( 'amk_student' );
	AMK_Attendance::set_member( $p3_ga, $u, true );
	$p3_batch[] = $u;
}
AMK_Test::$mail = array();
$p3_res = amk_st_req( $st_sm, 'POST', '/announcements', array( 'subject' => 'P3 batch', 'message' => 'x', 'audience' => 'group', 'group' => $p3_ga, 'important' => true ) );
$p3_bid = (int) $p3_res->get_data()['item']['id'];
AMK_Test::$posts[] = $p3_bid;
AMK_Test::ok( 'sending' === get_post_meta( $p3_bid, '_amk_state', true ) && AMK_Announcements::BATCH === count( AMK_Test::$mail ) && wp_next_scheduled( 'amk_announce_batch', array( $p3_bid ) ), 'Large audience: the first ' . AMK_Announcements::BATCH . ' emails go at once, the rest are queued' );
wp_clear_scheduled_hook( 'amk_announce_batch', array( $p3_bid ) );
AMK_Announcements::run_batch( $p3_bid );
$p3_row = AMK_Announcements::row( get_post( $p3_bid ) );
AMK_Test::ok( 'sent' === $p3_row['state'] && $p3_row['sent'] === $p3_row['emails'] && 0 === $p3_row['left'] && 0 === $p3_row['failed'], 'The next batch finishes it: history shows ' . $p3_row['sent'] . ' of ' . $p3_row['emails'] . ' sent, 0 failed' );
// History, delete and undo.
$p3_hist = amk_st_req( $st_sm, 'GET', '/announcements' )->get_data();
AMK_Test::ok( $p3_hist['total'] >= 6 && AMK_Announcements::PER_PAGE >= count( $p3_hist['items'] ) && $p3_hist['pages'] >= 1, 'History lists announcements in pages' );
amk_st_req( $st_sm, 'DELETE', '/announcements/' . $p3_aid );
$p3_d1 = ( function () use ( $p3_a1 ) {
	amk_test_as( $p3_a1 );
	return amk_test_dashboard();
} )();
AMK_Test::ok( 'trash' === get_post_status( $p3_aid ) && false === strpos( $p3_d1, 'P3 group news' ), 'Deleting an announcement removes it from dashboards' );
amk_st_req( $st_sm, 'POST', '/announcements/' . $p3_aid . '/restore' );
AMK_Test::eq( get_post_status( $p3_aid ), 'private', 'Undo puts it back' );
$p3_old = AMK_Test::post( array( 'post_type' => AMK_Announcements::PT, 'post_status' => 'private', 'post_title' => 'P3 old news' ), array( '_amk_state' => 'sent', '_amk_sent_at' => time() - 61 * DAY_IN_SECONDS ) );
update_user_meta( $p3_a1, AMK_Announcements::INBOX, array_merge( array( $p3_old ), (array) get_user_meta( $p3_a1, AMK_Announcements::INBOX, true ) ) );
AMK_Test::ok( ! in_array( $p3_old, wp_list_pluck( AMK_Announcements::for_user( $p3_a1, 10 ), 'ID' ), true ) && count( AMK_Announcements::for_user( $p3_a1 ) ) <= 3, 'Dashboard shows the last 60 days only, at most 3' );

// Clean up (every announcement made above, and its cron events).
foreach ( get_posts( array( 'post_type' => AMK_Announcements::PT, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $p3_id ) {
	if ( $p3_id > $p3_first ) {
		wp_clear_scheduled_hook( 'amk_announce_send', array( $p3_id ) );
		wp_clear_scheduled_hook( 'amk_announce_batch', array( $p3_id ) );
		AMK_Test::$posts[] = $p3_id;
	}
}
if ( false === $p3_breaks_backup ) {
	delete_option( AMK_Attendance::BREAKS );
} else {
	update_option( AMK_Attendance::BREAKS, $p3_breaks_backup );
}
wp_clear_scheduled_hook( 'amk_announce_batch' );
