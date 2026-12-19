<?php
/**
 * AMK Studio phase 2 (2.1.0): Students and Messages routes.
 * Loaded by studio.php (uses AMK_Test, amk_st_req and the users made there).
 *
 * @package AMK
 */

defined( 'ABSPATH' ) || exit;

/**
 * Was any mail sent to this address?
 *
 * @param string $email Address.
 * @return array|null The mail.
 */
function amk_st_mail( $email ) {
	foreach ( AMK_Test::$mail as $m ) {
		$to = is_array( $m['to'] ) ? $m['to'] : array_map( 'trim', explode( ',', (string) $m['to'] ) );
		if ( in_array( $email, $to, true ) ) {
			return $m;
		}
	}
	return null;
}

AMK_Test::section( 'AMK Studio (2.1.0): who may use the Students and Messages routes' );
AMK_Test::settings(
	array(
		'enquiry_recipients'      => 'tutor@example.test',
		'notify_student_feedback' => '1',
		'notify_parent_feedback'  => '1',
		'business_name'           => 'AMK English Tutoring',
	)
);
foreach ( array( '/students', '/students/export', '/parents', '/enquiries', '/reviews', '/subscribers', '/subscribers/export' ) as $p ) {
	AMK_Test::eq( amk_st_req( 0, 'GET', $p )->get_status(), 401, 'Guest: GET ' . $p . ' answers 401' );
	AMK_Test::eq( amk_st_req( $st_stu, 'GET', $p )->get_status(), 403, 'Student: GET ' . $p . ' answers 403' );
	AMK_Test::eq( amk_st_req( $st_par, 'GET', $p )->get_status(), 403, 'Parent: GET ' . $p . ' answers 403' );
	AMK_Test::eq( amk_st_req( $st_sm, 'GET', $p )->get_status(), 200, 'Site Manager: GET ' . $p . ' answers 200' );
}
AMK_Test::eq( amk_st_req( $st_inbox, 'GET', '/enquiries' )->get_status(), 200, 'Inbox-only staff: may read enquiries' );
AMK_Test::eq( amk_st_req( $st_inbox, 'GET', '/students' )->get_status(), 403, '… but not students (capability per route)' );
AMK_Test::eq( amk_st_req( $st_stu, 'POST', '/students', array( 'first' => 'X', 'email' => 'x-' . wp_rand() . '@example.test' ) )->get_status(), 403, 'Student cannot create accounts' );
AMK_Test::eq( amk_st_req( $st_free, 'POST', '/students/' . $st_stu . '/access', array( 'op' => 'give' ) )->get_status(), 403, 'Free account cannot give itself access' );
AMK_Test::eq( amk_st_req( $st_sm, 'GET', '/students/' . $st_admin )->get_status(), 404, 'Site Manager cannot open an administrator as a student' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/students/' . $st_admin, array( 'email' => 'taken-over@example.test' ) )->get_status(), 404, '… or change an administrator\'s email' );
AMK_Test::ok( 'taken-over@example.test' !== get_userdata( $st_admin )->user_email, '… which is unchanged' );

AMK_Test::section( 'AMK Studio: add a student, change details, undo' );
AMK_Test::$mail = array();
$e1 = 'studio-new-' . strtolower( wp_generate_password( 6, false ) ) . '@example.test';
$r  = amk_st_req( $st_sm, 'POST', '/students', array( 'first' => '', 'email' => $e1 ) );
AMK_Test::ok( 422 === $r->get_status() && 'first' === $r->get_data()['data']['field'], 'Add student: no first name → 422 on the first-name field' );
$r = amk_st_req( $st_sm, 'POST', '/students', array( 'first' => 'Ella', 'email' => 'not-an-email' ) );
AMK_Test::ok( 422 === $r->get_status() && 'email' === $r->get_data()['data']['field'], 'Add student: bad email → 422 on the email field' );
$r = amk_st_req( $st_sm, 'POST', '/students', array( 'first' => 'Ella', 'email' => get_userdata( $st_stu )->user_email ) );
AMK_Test::ok( 422 === $r->get_status() && false !== stripos( $r->get_data()['message'], 'already' ), 'Add student: an email already in use → 422, says so' );
$r = amk_st_req( $st_sm, 'POST', '/students', array( 'first' => 'Ella', 'email' => $e1, 'until' => '2001-01-01' ) );
AMK_Test::ok( 422 === $r->get_status() && 'until' === $r->get_data()['data']['field'], 'Add student: access end date in the past → 422' );
$par_email = 'studio-par-' . strtolower( wp_generate_password( 6, false ) ) . '@example.test';
$pid       = AMK_Test::user( 'amk_parent', array( 'user_email' => $par_email ) );
$until     = wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS );
$r         = amk_st_req( $st_sm, 'POST', '/students', array( 'first' => 'Ella', 'last' => 'Morgan', 'email' => $e1, 'type' => 'student', 'until' => $until, 'groups' => array(), 'parent' => $par_email ) );
$new       = $r->get_data();
$ns        = isset( $new['student']['id'] ) ? (int) $new['student']['id'] : 0;
if ( $ns ) {
	AMK_Test::$users[] = $ns;
}
AMK_Test::ok( 200 === $r->get_status() && $ns && 'Ella Morgan' === get_userdata( $ns )->display_name, 'Add student: account created with the name' );
AMK_Test::ok( AMK_Access::is_student( $ns ) && $until === get_user_meta( $ns, 'amk_manual_end', true ), '… with free access until the chosen date' );
AMK_Test::ok( null !== amk_st_mail( $e1 ), '… and an email to set a password (no password shown to staff)' );
AMK_Test::ok( false === strpos( wp_json_encode( $new ), 'user_pass' ) && false === strpos( wp_json_encode( $new ), 'user_login' ), '… the answer holds no password or username' );
AMK_Test::ok( in_array( $pid, AMK_Access::parents_of( $ns ), true ), '… and the existing parent account is linked' );
$e2 = 'studio-new2-' . strtolower( wp_generate_password( 6, false ) ) . '@example.test';
$n2 = (int) amk_st_req( $st_sm, 'POST', '/students', array( 'first' => 'Noah', 'email' => $e2, 'type' => 'free', 'parent' => 'later-parent@example.test' ) )->get_data()['student']['id'];
AMK_Test::$users[] = $n2;
AMK_Test::ok( $n2 && ! AMK_Access::is_student( $n2 ) && 'later-parent@example.test' === get_user_meta( $n2, 'amk_parent_email', true ) && ! email_exists( 'later-parent@example.test' ), 'Free account: no student access; a parent email with no account is kept for when they sign up (no account made for them)' );

$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns, array( 'first' => 'Ellie', 'notes' => 'Prefers morning lessons.' ) );
$d = $r->get_data();
AMK_Test::ok( 200 === $r->get_status() && 'Ellie Morgan' === get_userdata( $ns )->display_name && 'Prefers morning lessons.' === get_user_meta( $ns, 'amk_staff_notes', true ), 'Change name and private notes' );
AMK_Test::ok( isset( $d['before']['first'], $d['before']['notes'] ) && 'Ella' === $d['before']['first'] && '' === $d['before']['notes'], '… the answer has the old values for Undo' );
amk_st_req( $st_sm, 'POST', '/students/' . $ns, $d['before'] );
AMK_Test::ok( 'Ella Morgan' === get_userdata( $ns )->display_name && '' === get_user_meta( $ns, 'amk_staff_notes', true ), 'Undo puts the old name and notes back' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns, array( 'groups' => array( 999999 ) ) );
AMK_Test::ok( 422 === $r->get_status() && 'groups' === $r->get_data()['data']['field'], 'A class group that does not exist → 422' );
$grp = AMK_Test::post( array( 'post_type' => 'amk_class_group', 'post_title' => 'ST Group Wed' ) );
$r   = amk_st_req( $st_sm, 'POST', '/students/' . $ns, array( 'groups' => array( $grp ) ) );
AMK_Test::ok( 200 === $r->get_status() && array( $grp ) === array_map( 'intval', AMK_Access::groups_of( $ns ) ), 'Class group saved' );
$r = amk_st_req( $st_sm, 'GET', '/students?filter=group-' . $grp );
AMK_Test::ok( 1 === $r->get_data()['total'] && $ns === $r->get_data()['rows'][0]['id'], 'List filter by class group shows only that group' );
$r = amk_st_req( $st_sm, 'GET', '/students?search=' . rawurlencode( $e1 ) );
AMK_Test::ok( 1 === $r->get_data()['total'] && 'Ella Morgan' === $r->get_data()['rows'][0]['name'], 'Search by email finds the student' );
AMK_Test::ok( ! isset( $r->get_data()['rows'][0]['login'] ) && isset( $r->get_data()['rows'][0]['mem']['label'], $r->get_data()['rows'][0]['progress']['text'] ), 'Row: membership label and progress in words' );

AMK_Test::section( 'AMK Studio: access, password email, parents' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/access', array( 'op' => 'remove' ) );
$d = $r->get_data();
AMK_Test::ok( 200 === $r->get_status() && ! AMK_Access::is_student( $ns ) && 'free' === $d['student']['mem']['key'], 'Remove free access: the account becomes a free account' );
amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/access', array( 'op' => 'restore', 'manual' => $d['before']['manual'], 'until' => $d['before']['until'] ) );
AMK_Test::ok( AMK_Access::is_student( $ns ) && $until === get_user_meta( $ns, 'amk_manual_end', true ), 'Undo gives the access back with the same end date' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/access', array( 'op' => 'give', 'until' => '2001-02-03' ) );
AMK_Test::ok( 422 === $r->get_status() && 'until' === $r->get_data()['data']['field'], 'Give access until a past date → 422' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/access', array( 'op' => 'give', 'until' => '31/07/2027' ) );
AMK_Test::eq( $r->get_status(), 422, 'A date not from the calendar → 422' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/access', array( 'op' => 'give', 'until' => '' ) );
AMK_Test::ok( 200 === $r->get_status() && '' === get_user_meta( $ns, 'amk_manual_end', true ) && false !== stripos( $r->get_data()['message'], 'no end date' ), 'Give access with no end date' );
AMK_Test::$mail = array();
$codes = array();
for ( $i = 0; $i < 4; $i++ ) {
	$codes[] = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/password' )->get_status();
}
AMK_Test::eq( $codes, array( 200, 200, 200, 429 ), 'Password email: sent, and limited to 3 an hour per student' );
AMK_Test::ok( null !== amk_st_mail( $e1 ), '… the reset email goes to the student' );
$r = amk_st_req( $st_sm, 'DELETE', '/students/' . $ns . '/parents/' . $pid );
AMK_Test::ok( 200 === $r->get_status() && ! in_array( $pid, AMK_Access::parents_of( $ns ), true ), 'Unlink a parent' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/parents', array( 'parent' => $pid ) );
AMK_Test::ok( 200 === $r->get_status() && in_array( $pid, AMK_Access::parents_of( $ns ), true ), 'Undo links the same parent again' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/parents', array( 'parent' => $st_admin ) );
AMK_Test::eq( $r->get_status(), 422, 'An administrator cannot be linked as a parent' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/parents', array( 'email' => 'nope' ) );
AMK_Test::ok( 422 === $r->get_status() && 'email' === $r->get_data()['data']['field'], 'Parent email checked' );
$r = amk_st_req( $st_sm, 'GET', '/parents?search=' . rawurlencode( $par_email ) );
AMK_Test::ok( 1 === $r->get_data()['total'] && $ns === $r->get_data()['rows'][0]['children'][0]['id'], 'Parents list shows the linked child' );

AMK_Test::section( 'AMK Studio: progress (watch time, complete, reset)' );
$r = amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/lessons/' . $st_l[1], array( 'op' => 'complete' ) );
AMK_Test::ok( 200 === $r->get_status() && in_array( $st_l[1], AMK_LMS::completed( $ns ), true ), 'Mark a lesson complete' );
$rows = array();
foreach ( $r->get_data()['courses'] as $c ) {
	if ( $st_c === $c['id'] ) {
		$rows = $c['rows'];
	}
}
AMK_Test::ok( $rows && wp_list_filter( $rows, array( 'id' => $st_l[1], 'completed' => true ) ), 'Progress lists the course and the completed lesson' );
AMK_Test::ok( array_key_exists( 'quizzes', $r->get_data() ) && null === $r->get_data()['quizzes'], 'Quiz scores and attendance are not in Studio yet (phase 3): answered as null, not made up' );
amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/lessons/' . $st_l[1], array( 'op' => 'uncomplete' ) );
AMK_Test::ok( ! in_array( $st_l[1], AMK_LMS::completed( $ns ), true ), 'Undo: not complete again' );
amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/lessons/' . $st_l[1], array( 'op' => 'complete' ) );
amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/lessons/' . $st_l[1], array( 'op' => 'reset' ) );
AMK_Test::ok( ! in_array( $st_l[1], AMK_LMS::completed( $ns ), true ), 'Reset clears completion' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/lessons/' . $st_c, array( 'op' => 'reset' ) )->get_status(), 404, 'Reset needs a real lesson' );

AMK_Test::section( 'AMK Studio: private folder (review a file → student sees feedback and gets an email)' );
$tmp = amk_test_pdf( 'studio' );
$fid = AMK_Folders::add_file( $ns, $ns, $tmp, 'Macbeth essay.pdf', filesize( $tmp ) );
$r   = amk_st_req( $st_sm, 'GET', '/students?filter=review' );
AMK_Test::ok( in_array( $ns, wp_list_pluck( $r->get_data()['rows'], 'id' ), true ), '"Work to review" lists the student with a waiting file' );
$b = amk_st_req( $st_sm, 'GET', '/badges' )->get_data();
AMK_Test::ok( isset( $b['students'] ) && $b['students'] >= 1, 'Students badge counts files waiting for feedback' );
$files = amk_st_req( $st_sm, 'GET', '/students/' . $ns . '/files' )->get_data()['files'];
AMK_Test::ok( 1 === count( $files ) && 'awaiting' === $files[0]['status'] && 'Waiting for you' === $files[0]['statusLabel'] && false !== strpos( $files[0]['url'], 'amk_file=' . $fid . '&_wpnonce=' ), 'Folder: the file, "Waiting for you", with a protected link (a plain address, not HTML-escaped)' );
$r = amk_st_req( $st_sm, 'POST', '/folder-files/' . $fid, array( 'feedback' => '   ' ) );
AMK_Test::ok( 422 === $r->get_status() && 'feedback' === $r->get_data()['data']['field'], 'Empty feedback → 422' );
AMK_Test::$mail = array();
$r = amk_st_req( $st_sm, 'POST', '/folder-files/' . $fid, array( 'feedback' => 'Strong opening. Add a quotation in paragraph 2.' ) );
AMK_Test::ok( 200 === $r->get_status() && 'feedback' === AMK_Folders::get( $fid )->status, 'Send feedback: status becomes "Feedback sent"' );
AMK_Test::ok( null !== amk_st_mail( $e1 ) && null !== amk_st_mail( $par_email ), '… the student and the linked parent are emailed' );
AMK_Test::ok( false !== stripos( $r->get_data()['message'], 'student' ) && false !== stripos( $r->get_data()['message'], 'parent' ), '… and the message says who was emailed' );
amk_test_as( $ns );
AMK_Test::ok( false !== strpos( amk_test_dashboard(), 'Strong opening. Add a quotation' ), '… and the student sees the feedback on their dashboard' );
$r = amk_st_req( $st_sm, 'POST', '/folder-files/' . $fid, array( 'feedback' => 'Strong opening. Add a quotation in paragraph 2.' ) );
AMK_Test::eq( $r->get_status(), 422, 'Sending the same feedback twice is refused (no duplicate email)' );
AMK_Test::eq( amk_st_req( $st_stu, 'POST', '/folder-files/' . $fid, array( 'feedback' => 'x' ) )->get_status(), 403, 'Another student cannot write feedback' );
AMK_Test::eq( amk_st_req( $st_stu, 'DELETE', '/folder-files/' . $fid )->get_status(), 403, '… or delete the file' );
$r = amk_st_req( $st_sm, 'DELETE', '/folder-files/' . $fid );
AMK_Test::ok( 200 === $r->get_status() && ! AMK_Folders::get( $fid ) && array() === $r->get_data()['files'], 'Delete a file' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/students/' . $ns . '/files' )->get_status(), 422, 'Upload with no file → 422 (asks for a file)' );

AMK_Test::section( 'AMK Studio: report (CSV) and the spreadsheet import reader' );
$bad = AMK_Test::user( 'amk_free', array( 'display_name' => '=HYPERLINK("http://x")', 'first_name' => '=HYPERLINK("http://x")' ) );
$r   = amk_st_req( $st_sm, 'GET', '/students/export?search=' . rawurlencode( get_userdata( $bad )->user_email ) );
$csv = $r->get_data()['csv'];
AMK_Test::ok( 200 === $r->get_status() && 1 === $r->get_data()['count'] && false !== strpos( $csv, "'=HYPERLINK" ) && false === strpos( $csv, ',=HYPERLINK' ) && false === strpos( $csv, '"=HYPERLINK' ), 'Report CSV: formulas are neutralised' );
$rd   = new ReflectionMethod( 'AMK_Studio_People', 'read_csv' );
$rd->setAccessible( true );
$tmpc = wp_tempnam( 'amkcsv' );
file_put_contents( $tmpc, "\xEF\xBB\xBFFirst name;Surname;E-mail address;Class group;Access until\nSam;Khan;sam@example.test;ST Group Wed;31/07/2027\n" ); // phpcs:ignore
$rows = $rd->invoke( null, $tmpc );
AMK_Test::ok( is_array( $rows ) && 1 === count( $rows ) && 'Sam' === $rows[0]['first'] && 'Khan' === $rows[0]['last'] && 'sam@example.test' === $rows[0]['email'] && 'ST Group Wed' === $rows[0]['group'], 'Import reader: semicolons, a byte-order mark and other column names are understood' );
$sd = new ReflectionMethod( 'AMK_Studio_People', 'sheet_date' );
$sd->setAccessible( true );
AMK_Test::ok( '2027-07-31' === $sd->invoke( null, '31/07/2027' ) && '2027-07-31' === $sd->invoke( null, '2027-07-31' ) && 'bad' === $sd->invoke( null, '31 July' ) && '' === $sd->invoke( null, '' ), 'Import dates: 31/07/2027 and 2027-07-31 work; words are refused' );
file_put_contents( $tmpc, "Name,Phone\nSam,123\n" ); // phpcs:ignore
$rows = $rd->invoke( null, $tmpc );
AMK_Test::ok( is_wp_error( $rows ), 'Import reader: a sheet with no Email column is refused with a message' );
unlink( $tmpc ); // phpcs:ignore
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/students/import' )->get_status(), 422, 'Import with no file → 422' );

AMK_Test::section( 'AMK Studio: enquiries (read, reply, done, delete and undo)' );
$enq = AMK_Test::post(
	array( 'post_type' => 'amk_enquiry', 'post_status' => 'private', 'post_title' => 'Enquiry from Studio Test' ),
	array(
		'_amk_name'        => 'Studio <b>Test</b>',
		'_amk_email'       => 'enquirer@example.test',
		'_amk_topic_label' => 'GCSE tutoring',
		'_amk_status'      => 'new',
		'_amk_fields'      => array( 'Name' => 'Studio Test', 'Message' => 'Can you help with Paper 2?' ),
	)
);
$r = amk_st_req( $st_sm, 'GET', '/enquiries?view=open&search=Paper%202' );
$row = $r->get_data()['rows'] ? $r->get_data()['rows'][0] : array();
AMK_Test::ok( isset( $row['id'] ) && $enq === $row['id'] && true === $row['unread'] && 'Needs a reply' === $row['statusLabel'], 'Inbox: new enquiry, unread, "Needs a reply"; search finds it' );
$b0 = amk_st_req( $st_sm, 'GET', '/badges' )->get_data()['messages'];
$r  = amk_st_req( $st_sm, 'POST', '/enquiries/' . $enq, array( 'read' => true ) );
AMK_Test::ok( 200 === $r->get_status() && false === $r->get_data()['enquiry']['unread'] && false === $r->get_data()['before']['read'], 'Mark as read (undo value returned)' );
$r = amk_st_req( $st_sm, 'POST', '/enquiries/' . $enq, array( 'status' => 'closed' ) );
AMK_Test::ok( 'closed' === get_post_meta( $enq, '_amk_status', true ) && 'new' === $r->get_data()['before']['status'], 'Mark done' );
AMK_Test::eq( amk_st_req( $st_sm, 'GET', '/badges' )->get_data()['messages'], $b0 - 1, 'Messages badge goes down when an enquiry is done' );
amk_st_req( $st_sm, 'POST', '/enquiries/' . $enq, $r->get_data()['before'] );
AMK_Test::eq( get_post_meta( $enq, '_amk_status', true ), 'new', 'Undo: needs a reply again' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/enquiries/' . $enq, array( 'status' => 'hacked' ) )->get_status(), 422, 'Unknown status → 422' );
$r = amk_st_req( $st_sm, 'POST', '/enquiries/' . $enq . '/reply', array( 'subject' => 'Re: GCSE', 'message' => '' ) );
AMK_Test::ok( 422 === $r->get_status() && 'message' === $r->get_data()['data']['field'], 'Reply with no text → 422' );
AMK_Test::$mail = array();
$r = amk_st_req( $st_sm, 'POST', '/enquiries/' . $enq . '/reply', array( 'subject' => 'Re: your enquiry', 'message' => "Hello,\nYes, I can help with Paper 2." ) );
$m = amk_st_mail( 'enquirer@example.test' );
$h = $m ? implode( "\n", (array) $m['headers'] ) : '';
AMK_Test::ok( 200 === $r->get_status() && $m && 'Re: your enquiry' === $m['subject'], 'Reply: emailed to the person who asked' );
AMK_Test::ok( false !== stripos( $h, 'Reply-To:' ) && false !== strpos( $h, 'tutor@example.test' ), '… with Reply-To the business address (their answer comes back to you)' );
AMK_Test::ok( false !== strpos( $m['message'], 'Can you help with Paper 2?' ) && false !== strpos( $m['message'], 'Yes, I can help' ), '… quoting their message below the reply' );
AMK_Test::ok( 'replied' === get_post_meta( $enq, '_amk_status', true ) && 1 === count( $r->get_data()['enquiry']['replies'] ), '… the enquiry is marked "Replied" and keeps a copy' );
AMK_Test::$mail_ok = false;
$r = amk_st_req( $st_sm, 'POST', '/enquiries/' . $enq . '/reply', array( 'subject' => 'Re: again', 'message' => 'Second reply.' ) );
AMK_Test::$mail_ok = true;
AMK_Test::ok( 502 === $r->get_status() && false !== stripos( $r->get_data()['message'], 'still in the box' ), 'Mail failure: says so and keeps the text (no false "sent")' );
AMK_Test::eq( count( get_post_meta( $enq, '_amk_replies', true ) ), 1, '… and no copy is stored for a reply that was not sent' );
$r = amk_st_req( $st_sm, 'DELETE', '/enquiries/' . $enq );
AMK_Test::ok( 200 === $r->get_status() && 'trash' === get_post_status( $enq ), 'Delete moves the enquiry to the bin' );
amk_st_req( $st_sm, 'POST', '/enquiries/' . $enq . '/restore' );
AMK_Test::eq( get_post_status( $enq ), 'private', 'Undo restores it (still private)' );
AMK_Test::eq( amk_st_req( $st_sm, 'GET', '/enquiries/' . $st_l[0] )->get_status(), 404, 'A lesson ID is not an enquiry (404)' );
AMK_Test::eq( amk_st_req( $st_stu, 'POST', '/enquiries/' . $enq . '/reply', array( 'subject' => 'x', 'message' => 'xx' ) )->get_status(), 403, 'Students cannot send replies' );

AMK_Test::section( 'AMK Studio: reviews (approve → on the website; Site Manager switch)' );
$rev = AMK_Test::post(
	array( 'post_type' => 'amk_testimonial', 'post_status' => 'pending', 'post_title' => 'Studio Reviewer', 'post_content' => 'Andrea helpd my son so much.' ),
	array( '_amk_source' => 'website', '_amk_role' => 'Parent' )
);
$caps_backup = get_option( AMK_Caps::OPTION );
update_option( AMK_Caps::OPTION, array() );
$r = amk_st_req( $st_sm, 'GET', '/reviews?status=pending' );
AMK_Test::ok( in_array( $rev, wp_list_pluck( $r->get_data()['rows'], 'id' ), true ) && false === $r->get_data()['canApprove'], 'Reviews waiting are listed; Site Manager without the switch: canApprove false' );
$rrow = wp_list_filter( $r->get_data()['rows'], array( 'id' => $rev ) );
$rrow = $rrow ? array_shift( $rrow ) : array();
AMK_Test::ok( isset( $rrow['date'] ) && false === strpos( $rrow['date'], '-0001' ) && '' !== $rrow['date'], 'A review waiting for approval shows a real date (' . ( isset( $rrow['date'] ) ? $rrow['date'] : '' ) . ')' );
$r = amk_st_req( $st_sm, 'POST', '/reviews/' . $rev, array( 'status' => 'publish' ) );
AMK_Test::ok( 403 === $r->get_status() && 'pending' === get_post_status( $rev ), '… so approving is refused (403) and nothing changes' );
$r = amk_st_req( $st_sm, 'POST', '/reviews/' . $rev, array( 'text' => 'Andrea helped my son so much.' ) );
AMK_Test::ok( 200 === $r->get_status() && 'Andrea helped my son so much.' === get_post_field( 'post_content', $rev ) && 'pending' === get_post_status( $rev ), '… but fixing a typo is allowed (still waiting)' );
update_option( AMK_Caps::OPTION, array( 'testimonials' => 1 ) );
$r = amk_st_req( $st_sm, 'POST', '/reviews/' . $rev, array( 'status' => 'publish' ) );
AMK_Test::ok( 200 === $r->get_status() && 'publish' === get_post_status( $rev ) && 'pending' === $r->get_data()['before']['status'], 'With the switch on: approve works' );
AMK_Test::ok( in_array( $rev, wp_list_pluck( AMK_CPTs::testimonials( 50 ), 'ID' ), true ), '… and the review is in the website\'s testimonials' );
amk_st_req( $st_sm, 'POST', '/reviews/' . $rev, $r->get_data()['before'] );
AMK_Test::ok( 'pending' === get_post_status( $rev ) && ! in_array( $rev, wp_list_pluck( AMK_CPTs::testimonials( 50 ), 'ID' ), true ), 'Undo: waiting again, off the website' );
$r = amk_st_req( $st_admin, 'POST', '/reviews/' . $rev, array( 'name' => '' ) );
AMK_Test::ok( 422 === $r->get_status() && 'name' === $r->get_data()['data']['field'], 'A review needs a name' );
if ( false === $caps_backup ) {
	delete_option( AMK_Caps::OPTION );
} else {
	update_option( AMK_Caps::OPTION, $caps_backup );
}

AMK_Test::section( 'AMK Studio: newsletter subscribers' );
$sub = AMK_Test::post( array( 'post_type' => 'amk_subscriber', 'post_status' => 'private', 'post_title' => 'sub' ), array( '_amk_email' => '=cmd@example.test', '_amk_source' => 'form' ) );
$r   = amk_st_req( $st_inbox, 'GET', '/subscribers?search=' . rawurlencode( '=cmd' ) );
AMK_Test::ok( 1 === $r->get_data()['total'] && '=cmd@example.test' === $r->get_data()['rows'][0]['email'], 'Search subscribers by email' );
$csv = amk_st_req( $st_inbox, 'GET', '/subscribers/export' )->get_data()['csv'];
AMK_Test::ok( false !== strpos( $csv, "'=cmd@example.test" ) && false === strpos( $csv, "\n=cmd" ), 'Subscriber CSV: formulas neutralised' );
amk_st_req( $st_inbox, 'DELETE', '/subscribers/' . $sub );
AMK_Test::eq( get_post_status( $sub ), 'trash', 'Remove a subscriber (to the bin)' );
AMK_Test::eq( amk_st_req( $st_inbox, 'POST', '/subscribers/' . $sub . '/restore' )->get_status(), 200, 'Undo restores them' );
AMK_Test::eq( get_post_status( $sub ), 'private', '… still private' );
amk_st_req( $st_inbox, 'DELETE', '/subscribers/' . $sub );
$sub2 = AMK_Test::post( array( 'post_type' => 'amk_subscriber', 'post_status' => 'private', 'post_title' => 'sub' ), array( '_amk_email' => '=cmd@example.test' ) );
AMK_Test::eq( amk_st_req( $st_inbox, 'POST', '/subscribers/' . $sub . '/restore' )->get_status(), 409, 'Undo after they subscribed again → 409 (no duplicate)' );

AMK_Test::section( 'AMK Studio: classic screens open Students and Messages for Site Managers' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'admin.php', array( 'page' => 'amk-students' ) ), 'students', 'Students list → Studio Students' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'admin.php', array( 'page' => 'amk-students', 'student' => (string) $ns ) ), 'students/' . $ns, 'One student → that student in Studio' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'admin.php', array( 'page' => 'amk-folders' ) ), 'students/filter/review', 'Student folders → "Work to review"' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'edit.php', array( 'post_type' => 'amk_enquiry' ) ), 'messages', 'Enquiries → Studio Messages' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'post.php', array( 'post' => $enq, 'action' => 'edit' ) ), 'messages/enquiries/' . $enq, 'One enquiry → that enquiry in Studio' );
AMK_Test::eq( AMK_Studio::replaced_screen( 'edit.php', array( 'post_type' => 'amk_subscriber' ) ), 'messages/subscribers', 'Subscribers → Studio Subscribers' );
foreach ( array( 'includes/class-studio-people.php', 'includes/class-studio-inbox.php' ) as $f ) {
	AMK_Test::ok( false !== strpos( substr( file_get_contents( AMK_DIR . $f ), 0, 600 ), "defined( 'ABSPATH' ) || exit;" ), $f . ': ABSPATH check at the top' );
}
