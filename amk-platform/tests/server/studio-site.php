<?php
/**
 * AMK Studio phase 5 (2.4.0): Website content and Settings.
 * Loaded by studio.php (uses AMK_Test, amk_st_req and the users made there).
 *
 * @package AMK
 */

defined( 'ABSPATH' ) || exit;

// Everything this file changes is put back at its end. If the run stops part-way, the
// shutdown function puts back this file's own options; settings and feature switches are
// then put back by run.php's clean-up (which holds the values from before the whole run, so
// they must not be overwritten here afterwards).
$p5_backup = array();
foreach ( array( AMK_Studio_Site::OPTION, AMK_Legal::OPTION, AMK_Features::OPTION, AMK_Settings::OPTION, 'amk_studio_video_tests', 'amk_test_email_ok' ) as $p5_o ) {
	$p5_backup[ $p5_o ] = get_option( $p5_o, null );
}
$p5_faqs    = array();
$p5_restore = function ( $all ) use ( &$p5_backup, &$p5_faqs ) {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	foreach ( $p5_backup as $o => $v ) {
		if ( ! $all && in_array( $o, array( AMK_Features::OPTION, AMK_Settings::OPTION ), true ) ) {
			continue;
		}
		if ( null === $v ) {
			delete_option( $o );
		} else {
			update_option( $o, $v );
		}
	}
	foreach ( array_filter( $p5_faqs ) as $id ) {
		wp_delete_post( $id, true );
	}
};
register_shutdown_function( $p5_restore, false );
delete_option( AMK_Studio_Site::OPTION );

/* ---------------------------------------------------------------------
 * Who may use the routes (the matrix in studio.php covers every route).
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.4.0): who may use Website content and Settings' );
foreach ( array( '/site', '/site/faqs', '/site/legal', '/settings' ) as $p ) {
	AMK_Test::eq( amk_st_req( 0, 'GET', $p )->get_status(), 401, 'Guest: GET ' . $p . ' answers 401' );
	foreach ( array( 'Student' => $st_stu, 'Free account' => $st_free, 'Parent' => $st_par, 'Inbox-only staff' => $st_inbox ) as $who => $uid ) {
		AMK_Test::eq( amk_st_req( $uid, 'GET', $p )->get_status(), 403, $who . ': GET ' . $p . ' answers 403' );
	}
	AMK_Test::eq( amk_st_req( $st_sm, 'GET', $p )->get_status(), 200, 'Site Manager: GET ' . $p . ' answers 200' );
	AMK_Test::eq( amk_st_req( $st_admin, 'GET', $p )->get_status(), 200, 'Administrator: GET ' . $p . ' answers 200' );
}
AMK_Test::eq( amk_st_req( $st_stu, 'POST', '/site/home', array( 'title' => 'Hacked' ) )->get_status(), 403, 'Student cannot change the Home page' );
AMK_Test::ok( empty( get_option( AMK_Studio_Site::OPTION ) ), '… and nothing was stored' );
AMK_Test::eq( amk_st_req( $st_par, 'POST', '/settings/features/launch' )->get_status(), 403, 'Parent cannot press "Launch everything"' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/settings/video', array( 'driveKey' => str_repeat( 'A', 39 ) ) )->get_status(), 403, 'Site Manager cannot change video keys (administrators only)' );
AMK_Test::eq( amk_st_req( $st_sm, 'POST', '/settings/managers', array( 'name' => 'X', 'email' => 'x-sm@example.test' ) )->get_status(), 403, 'Site Manager cannot add Site Managers (administrators only)' );
AMK_Test::ok( ! email_exists( 'x-sm@example.test' ), '… and no account was made' );
$p5_set = amk_st_req( $st_sm, 'GET', '/settings' )->get_data();
AMK_Test::ok( null === $p5_set['users'] && false === $p5_set['admin'], 'Site Manager: the Settings answer has no user list' );
AMK_Test::ok( false === strpos( wp_json_encode( $p5_set ), (string) amk_setting( 'drive_api_key' ) ?: '§none§' ), 'Settings never send a saved key to the browser' );
$p5_nav = ( function () use ( $st_sm ) {
	amk_test_as( $st_sm );
	$out = array();
	foreach ( AMK_Studio::boot()['nav'] as $n ) {
		$out[ $n['key'] ] = $n['built'];
	}
	return $out;
} )();
AMK_Test::ok( ! empty( $p5_nav['website'] ) && ! empty( $p5_nav['settings'] ), 'Studio menu: Website content and Settings are built' );

/* ---------------------------------------------------------------------
 * Website content: validation
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.4.0): Website content checks what is typed' );
$p5_site = amk_st_req( $st_sm, 'GET', '/site' )->get_data();
$p5_home = array(
	'title' => 'Test heading *in gold*',
	'text'  => 'Test text.',
	'btn1'  => 'Book a call',
	'btn2'  => 'See classes',
	'stats' => array( array( 'value' => '8–10', 'label' => 'students per group' ) ),
);
foreach ( array(
	'home, no heading'          => array( '/site/home', array_merge( $p5_home, array( 'title' => '' ) ), 'title' ),
	'home, no main button'      => array( '/site/home', array_merge( $p5_home, array( 'btn1' => ' ' ) ), 'btn1' ),
	'home, 5 key numbers'       => array( '/site/home', array_merge( $p5_home, array( 'stats' => array_fill( 0, 5, array( 'value' => '1', 'label' => 'x' ) ) ) ), 'stats' ),
	'home, 13-character number' => array( '/site/home', array_merge( $p5_home, array( 'stats' => array( array( 'value' => str_repeat( '9', 13 ), 'label' => 'x' ) ) ) ), 'stats.0.value' ),
	'about, years "abc"'        => array( '/site/about', array( 'title' => 'About', 'years' => 'abc' ), 'years' ),
	'about, [example] qualification' => array( '/site/about', array( 'title' => 'About', 'quals' => array( array( 'short' => '[PGCE]', 'what' => '' ) ) ), 'quals.0.short' ),
	'contact, phone with letters' => array( '/site/contact', array( 'phone' => 'call me', 'email' => 'a@example.test', 'cta' => 'Book' ), 'phone' ),
	'contact, no email'         => array( '/site/contact', array( 'phone' => '', 'email' => '', 'cta' => 'Book' ), 'email' ),
	'social, Instagram link to another site' => array( '/site/social', array( 'instagram' => 'https://example.test/me', 'facebook' => '', 'linkedin' => '' ), 'instagram' ),
	'legal, date in the future' => array( '/site/legal/terms', array( 'sections' => array( array( 'title' => 'A', 'body' => 'B' ) ), 'updated' => gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS ) ), 'updated' ),
	'legal, no sections'        => array( '/site/legal/terms', array( 'sections' => array(), 'updated' => '' ), 'sections' ),
) as $case => $c ) {
	$r = amk_st_req( $st_sm, 'POST', $c[0], $c[1] );
	$d = $r->get_data();
	AMK_Test::ok( 422 === $r->get_status() && isset( $d['data']['field'] ) && $c[2] === $d['data']['field'], 'Refused, naming the field: ' . $case . ' (' . $r->get_status() . ' ' . ( $d['data']['field'] ?? '' ) . ')' );
}
AMK_Test::ok( empty( get_option( AMK_Studio_Site::OPTION ) ), 'Nothing was stored by the refused changes' );

/* ---------------------------------------------------------------------
 * Website content: change → the site shows it
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.4.0): a change in Studio shows on the website' );
$p5_hp = amk_page_id( 'home' );
$p5_ap = amk_page_id( 'about' );
$r     = amk_st_req( $st_sm, 'POST', '/site/home', $p5_home );
AMK_Test::eq( $r->get_status(), 200, 'Home: saved' );
AMK_Test::eq( $r->get_data()['home']['title'], 'Test heading *in gold*', '… and Studio shows the new heading' );
$p5_s = AMK_Studio_Site::apply( 'amk-hero', array( 'amk_studio' => 'yes', 'title' => 'Elementor heading', 'stats' => array() ), $p5_hp );
AMK_Test::ok( 'Test heading *in gold*' === $p5_s['title'] && 'Book a call' === $p5_s['btn1'] && '8–10' === $p5_s['stats'][0]['value'], 'The Home hero widget draws the Studio heading, button and number' );
$p5_s = AMK_Studio_Site::apply( 'amk-hero', array( 'amk_studio' => '', 'title' => 'Elementor heading' ), $p5_hp );
AMK_Test::eq( $p5_s['title'], 'Elementor heading', 'Switch "Use the text from AMK Studio" off in Elementor: the widget keeps its own text' );
$p5_s = AMK_Studio_Site::apply( 'amk-hero', array( 'amk_studio' => 'yes', 'title' => 'Another page heading' ), $p5_ap );
AMK_Test::eq( $p5_s['title'], 'Another page heading', 'The same widget on another page keeps its own text (Studio only fills its own page)' );

$r = amk_st_req(
	$st_sm,
	'POST',
	'/site/about',
	array(
		'title'      => 'About {tutor}',
		'text'       => 'Intro.',
		'homeIntro'  => 'Short intro.',
		'storyTitle' => 'My story',
		'paras'      => array( 'One.', 'Two.' ),
		'years'      => '12',
		'quals'      => array( array( 'short' => 'PGCE', 'what' => 'Qualified teacher' ) ),
	)
);
AMK_Test::eq( $r->get_status(), 200, 'About: saved' );
$p5_s = AMK_Studio_Site::apply( 'amk-page-hero', array( 'amk_studio' => 'yes', 'badge_value' => '[X]+' ), $p5_ap );
AMK_Test::eq( $p5_s['badge_value'], '12+ years', 'About: "years teaching" fills the badge as "12+ years"' );
$p5_s     = AMK_Studio_Site::apply( 'amk-stat-cards', array( 'amk_studio' => 'yes', 'cards' => array( array( 'value' => '[X]+', 'label' => 'Years teaching' ), array( 'value' => '[QTS]', 'label' => '[Qualified teacher]' ) ) ), $p5_ap );
$p5_cards = wp_json_encode( $p5_s['cards'] );
AMK_Test::ok( false !== strpos( $p5_cards, 'PGCE' ) && false !== strpos( $p5_cards, '12+' ) && false === strpos( $p5_cards, '[QTS]' ), 'About facts: the real qualification and years replace the example cards' );
$r = amk_st_req( $st_sm, 'POST', '/site/about', array( 'title' => 'About', 'years' => '', 'quals' => array() ) );
$p5_s = AMK_Studio_Site::apply( 'amk-stat-cards', array( 'amk_studio' => 'yes', 'cards' => array( array( 'value' => '[X]+', 'label' => 'Years teaching' ), array( 'value' => '[QTS]', 'label' => '[Qualified teacher]' ) ) ), $p5_ap );
AMK_Test::eq( count( $p5_s['cards'] ), 0, 'Empty years and qualifications: no card is shown (nothing invented)' );

$r = amk_st_req( $st_sm, 'POST', '/site/topbar', array( 'on' => true, 'label' => 'New:', 'text' => 'Test announcement', 'link' => 'amk:page:classes' ) );
AMK_Test::ok( 200 === $r->get_status() && 'Test announcement' === amk_setting( 'topbar_text' ) && amk_setting_on( 'topbar_on' ), 'Top bar: saved to the setting the header reads' );
$r = amk_st_req( $st_sm, 'POST', '/site/social', array( 'instagram' => 'instagram.com/amk.test', 'facebook' => '', 'linkedin' => '' ) );
AMK_Test::eq( amk_setting( 'social_instagram' ), 'https://instagram.com/amk.test', 'Social: a link typed without https:// is saved with it' );
$r = amk_st_req( $st_sm, 'POST', '/site/aqa', array( 'on' => false, 'tag' => 'AQA', 'badge' => 'Examiner', 'cardTitle' => 'AQA Examiner', 'cardText' => '' ) );
$p5_s = AMK_Studio_Site::apply( 'amk-hero', array( 'amk_studio' => 'yes', 'badge' => 'AQA examiner', 'card_on' => 'yes' ), $p5_hp );
AMK_Test::ok( 200 === $r->get_status() && '' === $p5_s['badge'] && '' === $p5_s['card_on'], 'AQA badge switched off: the Home hero hides the badge and the card' );

// Photos: upload, alt text, back to the original.
$p5_tmp = trailingslashit( get_temp_dir() ) . 'amk-p5-' . wp_generate_password( 6, false );
wp_mkdir_p( $p5_tmp );
$p5_png = $p5_tmp . '/hero.png';
file_put_contents( $p5_png, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$p5_txt = $p5_tmp . '/hero.png.php';
file_put_contents( $p5_txt, '<?php echo 1;' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
amk_test_as( $st_sm );
$p5_req = new WP_REST_Request( 'POST', '/amk/v1/site/photos/hero' );
$p5_req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
$p5_req->set_file_params( array( 'image' => array( 'name' => 'hero.php', 'tmp_name' => $p5_txt, 'error' => 0, 'size' => 13 ) ) );
AMK_Test::eq( rest_do_request( $p5_req )->get_status(), 422, 'Photos: a PHP file is refused' );
$p5_req = new WP_REST_Request( 'POST', '/amk/v1/site/photos/hero' );
$p5_req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
$p5_req->set_param( 'alt', 'A student writing' );
$p5_req->set_file_params( array( 'image' => array( 'name' => 'hero.png', 'tmp_name' => $p5_png, 'error' => 0, 'size' => filesize( $p5_png ) ) ) );
$r      = rest_do_request( $p5_req );
$p5_ph  = 200 === $r->get_status() ? wp_list_filter( $r->get_data()['photos'], array( 'key' => 'hero' ) ) : array();
$p5_ph  = $p5_ph ? array_values( $p5_ph )[0] : array();
AMK_Test::ok( ! empty( $p5_ph['changed'] ) && 'A student writing' === $p5_ph['alt'] && false !== strpos( (string) $p5_ph['url'], '/uploads/' ), 'Photos: a PNG replaces the Home photo, with its description' );
$p5_att = (int) ( get_option( AMK_Studio_Site::OPTION )['home_hero']['image']['id'] ?? 0 );
AMK_Test::ok( $p5_att && 'attachment' === get_post_type( $p5_att ), '… stored in the media library' );
$r = amk_st_req( $st_sm, 'DELETE', '/site/photos/hero' );
$p5_ph = array_values( wp_list_filter( $r->get_data()['photos'], array( 'key' => 'hero' ) ) )[0];
AMK_Test::ok( empty( $p5_ph['changed'] ), 'Photos: "Use the original photo" puts the original back' );
if ( $p5_att ) {
	wp_delete_attachment( $p5_att, true );
}
foreach ( array( $p5_png, $p5_txt ) as $f ) {
	wp_delete_file( $f );
}
@rmdir( $p5_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

/* ---------------------------------------------------------------------
 * FAQs
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.4.0): FAQs (add, edit, reorder, delete with undo)' );
$r = amk_st_req( $st_sm, 'POST', '/site/faqs', array( 'q' => '', 'a' => 'x', 'group' => 'general', 'published' => true ) );
AMK_Test::ok( 422 === $r->get_status() && 'q' === $r->get_data()['data']['field'], 'A question is required' );
$r        = amk_st_req( $st_sm, 'POST', '/site/faqs', array( 'q' => 'P5 question one?', 'a' => 'Answer one.', 'group' => 'classes', 'published' => true ) );
$p5_q1    = (int) ( $r->get_data()['id'] ?? 0 );
$p5_faqs[] = $p5_q1;
$r = amk_st_req( $st_sm, 'POST', '/site/faqs', array( 'q' => 'P5 question two?', 'a' => 'Answer two.', 'group' => 'nonsense', 'published' => false ) );
AMK_Test::ok( 422 === $r->get_status() && 'group' === $r->get_data()['data']['field'], 'An unknown group is refused' );
$r        = amk_st_req( $st_sm, 'POST', '/site/faqs', array( 'q' => 'P5 question two?', 'a' => 'Answer two.', 'group' => 'general', 'published' => false ) );
$p5_q2    = (int) ( $r->get_data()['id'] ?? 0 );
$p5_faqs[] = $p5_q2;
AMK_Test::ok( $p5_q1 && 'amk_faq' === get_post_type( $p5_q1 ) && 'classes' === get_post_meta( $p5_q1, '_amk_group', true ), 'Added: a published FAQ in the Classes group' );
AMK_Test::ok( $p5_q2 && 'publish' !== get_post_status( $p5_q2 ) && 'general' === get_post_meta( $p5_q2, '_amk_group', true ), 'Added hidden, in the General group' );
$p5_list = wp_list_pluck( amk_st_req( $st_sm, 'GET', '/site/faqs' )->get_data()['faqs'], 'id' );
AMK_Test::ok( array_search( $p5_q1, $p5_list, true ) < array_search( $p5_q2, $p5_list, true ) && end( $p5_list ) === $p5_q2, 'New questions are added at the end' );
$p5_ids = array_values( array_diff( $p5_list, array( $p5_q2 ) ) );
array_unshift( $p5_ids, $p5_q2 );
$r = amk_st_req( $st_sm, 'POST', '/site/faqs/order', array( 'ids' => $p5_ids ) );
AMK_Test::eq( wp_list_pluck( $r->get_data()['faqs'], 'id' )[0], $p5_q2, 'Reorder: question two is now first' );
AMK_Test::ok( (int) get_post_field( 'menu_order', $p5_q2 ) < (int) get_post_field( 'menu_order', $p5_q1 ), '… and the website order (menu_order) follows' );
$r = amk_st_req( $st_sm, 'POST', '/site/faqs/' . $p5_q1, array( 'q' => 'P5 question one, edited?', 'a' => 'Answer <script>x</script> one.', 'group' => 'payments', 'published' => true ) );
AMK_Test::ok( 200 === $r->get_status() && 'P5 question one, edited?' === get_post_field( 'post_title', $p5_q1 ) && false === strpos( get_post_field( 'post_content', $p5_q1 ), '<script' ), 'Edit: saved, with no HTML kept' );
amk_st_req( $st_sm, 'DELETE', '/site/faqs/' . $p5_q1 );
AMK_Test::eq( get_post_status( $p5_q1 ), 'trash', 'Delete: the question goes to the bin' );
amk_st_req( $st_sm, 'POST', '/site/faqs/' . $p5_q1 . '/restore' );
AMK_Test::eq( get_post_status( $p5_q1 ), 'publish', 'Undo: it comes back published' );
AMK_Test::ok( in_array( $p5_q1, wp_list_pluck( AMK_CPTs::faqs( 'all', 200 ), 'ID' ), true ) && ! in_array( $p5_q2, wp_list_pluck( AMK_CPTs::faqs( 'all', 200 ), 'ID' ), true ), 'The website FAQ list includes it, and not the hidden question' );

/* ---------------------------------------------------------------------
 * Legal pages
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.4.0): legal pages' );
$p5_day = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
$r      = amk_st_req( $st_sm, 'POST', '/site/legal/cookies', array( 'sections' => array( array( 'title' => 'Cookies we use', 'body' => 'Only the ones needed to log in.' ) ), 'updated' => $p5_day ) );
$p5_doc = 200 === $r->get_status() ? array_values( wp_list_filter( $r->get_data()['docs'], array( 'key' => 'cookies' ) ) )[0] : array();
AMK_Test::ok( ! empty( $p5_doc['edited'] ) && $p5_day === $p5_doc['updated'] && 1 === count( $p5_doc['sections'] ), 'Cookie Policy: saved with its own text and date' );
$p5_s = AMK_Studio_Site::apply( 'amk-legal', array( 'amk_studio' => 'yes', 'preset' => 'cookies', 'updated' => '' ) );
AMK_Test::eq( $p5_s['updated'], AMK_Legal::updated( 'cookies' ), 'The legal widget shows the "Last updated" date from Studio' );
$r      = amk_st_req( $st_sm, 'POST', '/site/legal/cookies/reset' );
$p5_doc = array_values( wp_list_filter( $r->get_data()['docs'], array( 'key' => 'cookies' ) ) )[0];
AMK_Test::ok( empty( $p5_doc['edited'] ), 'Back to the starter text' );

/* ---------------------------------------------------------------------
 * Settings
 * ------------------------------------------------------------------- */
AMK_Test::section( 'AMK Studio (2.4.0): Settings' );
$r = amk_st_req( $st_sm, 'POST', '/settings/features', array( 'on' => array( 'newsletter' => false, 'contact' => false, 'nonsense' => false ) ) );
AMK_Test::ok( 200 === $r->get_status() && ! AMK_Features::on( 'newsletter' ) && ! AMK_Features::on( 'contact' ) && AMK_Features::on( 'login' ), 'Feature switches: Newsletter and Contact form off, the rest untouched' );
AMK_Test::eq( $r->get_data()['features']['off'], 2, '… and the card says 2 are off' );
amk_test_as( 0 );
AMK_Test::ok( AMK_Features::blocked( 'newsletter' ) && AMK_Features::blocked( 'contact' ) && ! AMK_Features::blocked( 'login' ), 'Switched off: visitors are refused the newsletter and contact forms' );
amk_test_as( $st_sm );
AMK_Test::ok( ! AMK_Features::blocked( 'newsletter' ), '… while the Site Manager can still use them' );
$r = amk_st_req( $st_sm, 'POST', '/settings/features/launch' );
AMK_Test::ok( AMK_Features::on( 'newsletter' ) && AMK_Features::on( 'contact' ) && 0 === $r->get_data()['features']['off'], '"Launch everything" switches every part on' );

foreach ( array(
	'watch 0'    => array( array( 'watchPct' => '0', 'quizPass' => '70' ), 'watchPct' ),
	'watch 101'  => array( array( 'watchPct' => '101', 'quizPass' => '70' ), 'watchPct' ),
	'pass "abc"' => array( array( 'watchPct' => '90', 'quizPass' => 'abc' ), 'quizPass' ),
) as $case => $c ) {
	$r = amk_st_req( $st_sm, 'POST', '/settings/learning', $c[0] );
	AMK_Test::ok( 422 === $r->get_status() && $c[1] === $r->get_data()['data']['field'], 'Learning rules refused: ' . $case );
}
$r = amk_st_req( $st_sm, 'POST', '/settings/learning', array( 'watchPct' => '85', 'quizPass' => '60', 'lockComplete' => true, 'lockNext' => true ) );
AMK_Test::ok( 200 === $r->get_status() && 85 === (int) amk_setting( 'watch_min_pct' ) && 60 === (int) amk_setting( 'quiz_pass_pct' ) && amk_setting_on( 'watch_lock_next' ), 'Learning rules saved: 85% watched, pass mark 60%, next lesson locked' );

$r = amk_st_req( $st_sm, 'POST', '/settings/email', array( 'fromName' => 'AMK Test', 'recipients' => 'one@example.test, not-an-email', 'notify' => array() ) );
AMK_Test::ok( 422 === $r->get_status() && 'recipients' === $r->get_data()['data']['field'], 'Email: a wrong address in the list is refused' );
$r = amk_st_req( $st_sm, 'POST', '/settings/email', array( 'fromName' => 'AMK Test', 'recipients' => 'one@example.test, two@example.test', 'notify' => array( 'notify_new_member' => true, 'notify_new_enquiry' => false ) ) );
AMK_Test::ok( 200 === $r->get_status() && 'one@example.test, two@example.test' === amk_setting( 'enquiry_recipients' ) && ! amk_setting_on( 'notify_new_enquiry' ), 'Email settings saved' );
AMK_Test::$mail = array();
$r              = amk_st_req( $st_sm, 'POST', '/settings/email/test' );
AMK_Test::ok( 200 === $r->get_status() && 1 === count( AMK_Test::$mail ) && in_array( 'two@example.test', (array) AMK_Test::$mail[0]['to'], true ), 'Test email: sent to the people who get the website\'s emails' );

// Notifications.
AMK_Test::$mail = array();
amk_test_as( 0 );
AMK_Studio_Settings::new_member_email( $st_stu );
AMK_Test::ok( 1 === count( AMK_Test::$mail ) && false !== strpos( AMK_Test::$mail[0]['subject'], 'New member' ), 'New member (joined by themselves): you get an email' );
AMK_Test::$mail = array();
amk_test_as( $st_sm );
AMK_Studio_Settings::new_member_email( $st_stu );
AMK_Test::eq( count( AMK_Test::$mail ), 0, 'New member added by staff: no email' );
AMK_Test::settings( array( 'notify_new_member' => '0' ) );
amk_test_as( 0 );
AMK_Studio_Settings::new_member_email( $st_stu );
AMK_Test::eq( count( AMK_Test::$mail ), 0, 'New member email switched off: none sent' );
$p5_ok = AMK_Forms::process_enquiry(
	array(
		'amk_form'  => 'enquiry',
		'amk_token' => AMK_Test::token_ok( 'enquiry' ),
		'name'      => 'P5 Parent',
		'email'     => 'p5-parent@example.test',
		'phone'     => '',
		'method'    => 'email',
		'topic'     => 'discovery-call',
		'message'   => 'Hello, a test enquiry.',
		'consent'   => '1',
	)
);
$p5_to_you = array_filter( AMK_Test::$mail, fn( $m ) => in_array( 'one@example.test', (array) $m['to'], true ) );
AMK_Test::ok( ! empty( $p5_ok['ok'] ) && ! empty( $p5_ok['id'] ) && ! $p5_to_you, 'Enquiry email off: the enquiry is kept in Messages and no email is sent to you' );
if ( ! empty( $p5_ok['id'] ) ) {
	wp_delete_post( (int) $p5_ok['id'], true );
}

// Tour and profile.
amk_test_as( $st_sm );
delete_user_meta( $st_sm, AMK_Studio_Settings::TOUR_META );
AMK_Test::ok( false === AMK_Studio::boot()['user']['tourDone'], 'Tour: shown on the first visit' );
amk_st_req( $st_sm, 'POST', '/settings/tour', array( 'done' => true ) );
amk_test_as( $st_sm );
AMK_Test::ok( true === AMK_Studio::boot()['user']['tourDone'], 'Tour: finished or skipped is remembered' );
amk_st_req( $st_sm, 'POST', '/settings/tour', array( 'done' => false ) );
amk_test_as( $st_sm );
AMK_Test::ok( false === AMK_Studio::boot()['user']['tourDone'], 'Tour: "Start the tour again" shows it again' );
$r = amk_st_req( $st_sm, 'POST', '/settings/profile', array( 'name' => '' ) );
AMK_Test::eq( $r->get_status(), 422, 'Profile: an empty name is refused' );
$r = amk_st_req( $st_sm, 'POST', '/settings/profile', array( 'name' => 'Pat Manager' ) );
AMK_Test::ok( 200 === $r->get_status() && 'Pat Manager' === get_userdata( $st_sm )->display_name, 'Profile: the name is saved' );

// Site Manager users (administrators).
$r      = amk_st_req( $st_admin, 'POST', '/settings/managers', array( 'name' => 'P5 Helper', 'email' => 'p5-helper@example.test' ) );
$p5_new = (int) email_exists( 'p5-helper@example.test' );
AMK_Test::ok( 200 === $r->get_status() && $p5_new && in_array( AMK_Caps::ROLE, get_userdata( $p5_new )->roles, true ), 'Administrator adds a Site Manager' );
$r = amk_st_req( $st_admin, 'POST', '/settings/managers', array( 'name' => 'P5 Helper', 'email' => 'p5-helper@example.test' ) );
AMK_Test::ok( 422 === $r->get_status() && 'email' === $r->get_data()['data']['field'], 'The same email twice is refused' );
$r = amk_st_req( $st_admin, 'DELETE', '/settings/managers/' . $p5_new );
AMK_Test::ok( 200 === $r->get_status() && ! in_array( AMK_Caps::ROLE, get_userdata( $p5_new )->roles, true ) && ! user_can( $p5_new, 'manage_amk_content' ), 'Remove: their Site Manager access is gone (the account stays)' );
AMK_Test::eq( amk_st_req( $st_admin, 'DELETE', '/settings/managers/' . $st_admin )->get_status(), 404, 'An administrator is not a Site Manager to remove' );
if ( $p5_new ) {
	wp_delete_user( $p5_new );
}

// Video tests answer without keys (nothing is sent anywhere without a key).
$r = amk_st_req( $st_sm, 'POST', '/settings/video/test/youtube' );
AMK_Test::ok( 200 === $r->get_status() && isset( $r->get_data()['ok'], $r->get_data()['title'] ), 'Video services: the YouTube test answers in plain words' );
AMK_Test::settings( array( 'bunny_api_key' => '', 'bunny_library_id' => '' ) );
$r = amk_st_req( $st_sm, 'POST', '/settings/video/test/bunny' );
AMK_Test::ok( 200 === $r->get_status() && false === $r->get_data()['ok'] && false !== strpos( $r->get_data()['title'], 'not connected' ), 'Video services: Bunny without a key says "not connected"' );
$r = amk_st_req( $st_admin, 'POST', '/settings/video', array( 'driveKey' => 'bad key!' ) );
AMK_Test::ok( 422 === $r->get_status() && 'driveKey' === $r->get_data()['data']['field'], 'Video keys: a key with spaces or symbols is refused' );

// Home attention item.
$p5_home_att = wp_list_pluck( amk_st_req( $st_sm, 'GET', '/home' )->get_data()['attention'], 'route' );
AMK_Test::eq( in_array( 'website', $p5_home_att, true ), count( AMK_Studio_Site::placeholders() ) > 0, 'Home: "still has example text" appears exactly when something is left to fill in' );

$p5_restore( true );
