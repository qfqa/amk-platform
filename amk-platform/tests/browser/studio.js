/**
 * AMK Studio (2.0.0) end-to-end test.
 *
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --allow-root --path=/path/to/wordpress" \
 *   AMK_SM_USER=… AMK_SM_PASS=… AMK_ADMIN_USER=… AMK_ADMIN_PASS=… AMK_STUDENT_USER=… AMK_STUDENT_PASS=… \
 *   [AMK_SHOTS=docs/studio-screenshots] node tests/browser/studio.js
 *
 * Run on a TEST site: it creates a course with lessons through Studio and deletes it at the end.
 *
 * Workflows (desktop 1440 px, as the AMK Site Manager):
 *  log in → lands in Studio; wp-admin → Studio; Home; the "?" guide; new-course wizard (validation as you
 *  type); lesson editor (autosave, link detection, Drive length, Who can watch with Undo, file upload and
 *  removal with a confirm dialog, Save & next); reorder with Undo; duplicate; move; delete with Undo;
 *  course settings and completion rules with Undo; delete course with Undo; a section not built yet.
 * Phone (390 px, Chromium and iPhone WebKit): menu drawer, course list → lessons → editor, no sideways
 * scrolling, 44 px targets. Administrators: "Open WordPress admin". Students: no access.
 * No JavaScript errors on any Studio page.
 */
'use strict';
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { chromium, webkit, devices } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );

const BASE = ( process.env.AMK_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const ENV = process.env;
const SHOTS = ENV.AMK_SHOTS || '';
const STUDIO = BASE + '/studio/';
let pass = 0;
const fails = [];
function ok( cond, name ) {
	if ( cond ) {
		pass++;
		console.log( '  ✓ ' + name );
	} else {
		fails.push( name );
		console.log( '  ✗ ' + name );
	}
}
function wp( code ) {
	const cmd = ENV.AMK_WP.trim().split( /\s+/ );
	return execFileSync( cmd[ 0 ], cmd.slice( 1 ).concat( [ 'eval', code ] ), { encoding: 'utf8' } ).trim();
}
const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );
const resetRate = () => wp( `global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%amk_rl_studio%'" );` );
if ( ! ENV.AMK_WP || ! ENV.AMK_SM_USER || ! ENV.AMK_SM_PASS || ! ENV.AMK_ADMIN_USER || ! ENV.AMK_ADMIN_PASS || ! ENV.AMK_STUDENT_USER ) {
	console.log( 'Missing AMK_WP / AMK_SM_USER / AMK_SM_PASS / AMK_ADMIN_USER / AMK_ADMIN_PASS / AMK_STUDENT_USER — see the top of this file.' );
	process.exit( 2 );
}
if ( SHOTS ) {
	fs.mkdirSync( SHOTS, { recursive: true } );
}
const shot = async ( page, name ) => SHOTS && page.screenshot( { path: path.join( SHOTS, name + '.png' ), fullPage: false } );

function pdf() {
	const f = path.join( fs.mkdtempSync( path.join( os.tmpdir(), 'amk-st-' ) ), 'Paper 1 worksheet.pdf' );
	fs.writeFileSync( f, '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n' );
	return f;
}

async function login( ctx, user, pass, expectStudio ) {
	const page = await ctx.newPage();
	await page.goto( BASE + '/wp-login.php' );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', pass );
	await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
	if ( expectStudio ) {
		await page.waitForSelector( '.st-app', { timeout: 15000 } ).catch( () => {} );
	}
	return page;
}

const errorsOf = ( page ) => {
	const errs = [];
	page.on( 'pageerror', ( e ) => errs.push( 'pageerror: ' + e.message ) );
	page.on( 'response', ( r ) => {
		if ( r.url().includes( '/amk/v1/' ) && r.status() >= 400 ) {
			r.text().then( ( t ) => console.log( '    · API ' + r.status() + ' ' + r.request().method() + ' ' + r.url().replace( /.*amk\/v1/, '' ) + ' ' + t.slice( 0, 160 ) ) ).catch( () => {} );
		}
	} );
	page.on( 'console', ( m ) => {
		if ( 'error' === m.type() && page.url().includes( '/studio' ) && ! /ERR_TUNNEL_CONNECTION_FAILED|gravatar/i.test( m.text() ) ) {
			errs.push( m.text() );
		}
	} );
	return errs;
};
const toastText = ( page ) => page.locator( '.st-toast' ).last().innerText().catch( () => '' );
const waitToast = ( page, re ) => page.waitForFunction( ( src ) => [ ...document.querySelectorAll( '.st-toast__text' ) ].some( ( t ) => new RegExp( src ).test( t.textContent ) ), re.source, { timeout: 10000 } ).then( () => true ).catch( () => false );
const saved = ( page ) => page.waitForFunction( () => {
	const s = document.querySelector( '.st-savestate' );
	return s && 'All changes saved' === s.textContent.trim();
}, null, { timeout: 10000 } ).then( () => true ).catch( () => false );

// Click the newest Undo and wait for a new "Undone." message (an older one may still be showing).
const undoLast = async ( page ) => {
	const before = await page.locator( '.st-toast__text', { hasText: /^Undone\.$/ } ).count();
	await page.locator( '.st-toast__undo' ).last().click();
	return page.waitForFunction( ( n ) => [ ...document.querySelectorAll( '.st-toast__text' ) ].filter( ( t ) => 'Undone.' === t.textContent.trim() ).length > n, before, { timeout: 10000 } ).then( () => true ).catch( () => false );
};
const openStep = async ( page, label ) => {
	await page.click( `.st-step:has-text("${ label }")` );
	await page.waitForSelector( `.st-step.is-on:has-text("${ label }")`, { timeout: 8000 } );
	await page.waitForTimeout( 150 );
};

// Small targets and sideways scrolling.
const smallTargets = ( page ) => page.evaluate( () => {
	const out = [];
	document.querySelectorAll( '.st-app button, .st-app a, .st-app input:not([type=checkbox]):not([type=file]), .st-app select, .st-app [role=tab], .st-app [role=radio]' ).forEach( ( el ) => {
		const r = el.getBoundingClientRect();
		const cs = getComputedStyle( el );
		if ( ! r.width || ! r.height || 'hidden' === cs.visibility || el.closest( '.st-sr' ) || el.classList.contains( 'st-sr' ) || el.classList.contains( 'st-skip' ) ) {
			return;
		}
		if ( r.height < 43.5 && r.width < 43.5 || r.height < 43.5 && ! el.closest( 'p' ) ) {
			out.push( ( el.textContent || el.getAttribute( 'aria-label' ) || el.tagName ).trim().slice( 0, 40 ) + ' ' + Math.round( r.width ) + '×' + Math.round( r.height ) );
		}
	} );
	return out;
} );
const sideways = ( page ) => page.evaluate( () => document.scrollingElement.scrollWidth - window.innerWidth );

( async () => {
	const smId = parseInt( wp( `echo (int) get_user_by( 'login', '${ ENV.AMK_SM_USER }' )->ID;` ), 10 );
	ok( smId > 0 && 'yes' === wp( `echo AMK_Caps::is_site_manager( ${ smId } ) ? 'yes' : 'no';` ), 'Test user is an AMK Site Manager' );
	const other = parseInt( wp( `$p = get_posts( array( 'post_type' => 'amk_course', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) ); echo $p ? (int) $p[0] : 0;` ), 10 );
	resetRate();
	const browser = await chromium.launch();

	/* ---------------- Desktop, Site Manager ---------------- */
	console.log( '\nDesktop 1440 px: AMK Site Manager' );
	const ctx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const page = await login( ctx, ENV.AMK_SM_USER, ENV.AMK_SM_PASS, true );
	const errs = errorsOf( page );
	ok( page.url().startsWith( STUDIO ), 'Site Manager logs in and lands in Studio (' + page.url().replace( BASE, '' ) + ')' );
	await page.goto( BASE + '/wp-admin/' );
	await page.waitForSelector( '.st-app', { timeout: 15000 } ).catch( () => {} );
	ok( page.url().startsWith( STUDIO ), 'Opening wp-admin sends the Site Manager to Studio' );
	await page.goto( BASE + '/wp-admin/edit.php?post_type=amk_lesson' );
	await page.waitForSelector( '.st-courses', { timeout: 15000 } ).catch( () => {} );
	ok( /#\/courses/.test( page.url() ), 'The classic Lessons list opens Studio Courses' );

	// Home.
	await page.goto( STUDIO + '#/home' );
	await page.waitForSelector( '.st-attn, .st-home .st-empty', { timeout: 15000 } );
	const h1 = await page.locator( '.st-home h1' ).innerText();
	ok( /^Good (morning|afternoon|evening), /.test( h1 ), 'Home greets the user: "' + h1 + '"' );
	ok( await page.locator( '.st-tile' ).count() >= 2, 'Home: quick-action tiles' );
	const lessonsWithout = parseInt( wp( `list( $w, $t ) = AMK_Admin::video_counts(); echo $t - $w;` ), 10 );
	const badge = await page.locator( '.st-nav__a[href="#/courses"] .st-badge' ).innerText().catch( () => '' );
	ok( ( lessonsWithout ? String( lessonsWithout ) : '' ) === badge.replace( /\D+/g, '' ), 'Sidebar badge on Courses = lessons without a video (' + lessonsWithout + ')' );
	ok( 0 === await page.locator( 'a:has-text("Open WordPress admin")' ).count(), 'Site Manager: no "Open WordPress admin" link' );
	ok( await page.locator( 'a:has-text("View website")' ).count() === 1, '"View website" link in the sidebar' );
	await shot( page, 'desktop-1440-home' );

	// Help.
	await page.click( '.st-help-btn' );
	ok( await page.locator( '.st-help' ).isVisible() && /How to: Home/.test( await page.locator( '.st-help h2' ).innerText() ), 'The "?" button opens the guide for this screen' );
	await shot( page, 'desktop-1440-help' );
	await page.keyboard.press( 'Escape' );
	ok( 0 === await page.locator( '.st-help' ).count() && await page.evaluate( () => document.activeElement.classList.contains( 'st-help-btn' ) ), 'Escape closes the guide and focus goes back to "?"' );

	// Wizard.
	await page.goto( STUDIO + '#/courses/new' );
	await page.waitForSelector( '.st-wizard' );
	await page.click( 'button:has-text("Next →")' );
	ok( /Give the course a name/.test( await page.locator( '.st-field__error' ).first().innerText().catch( () => '' ) ), 'Wizard: "Next" without a name shows "Give the course a name."' );
	const name = 'Studio test course ' + Date.now();
	await page.fill( '.st-wizard input.st-input', name );
	ok( 0 === await page.locator( '.st-field__error' ).count(), 'Wizard: the message goes as soon as a name is typed (validation as you type)' );
	await page.selectOption( '.st-wizard select', 'language' );
	await shot( page, 'desktop-1440-wizard-1' );
	await page.click( 'button:has-text("Next →")' );
	await page.click( '.st-choice:has-text("Free course")' );
	await shot( page, 'desktop-1440-wizard-2' );
	await page.click( 'button:has-text("Next →")' );
	await page.fill( '.st-wizard textarea', 'Lesson A\nLesson B\n\nLesson C' );
	ok( /3 lessons will be added/.test( await page.locator( '.st-wizard .st-field__hint' ).innerText() ), 'Wizard: counts the lesson titles as you type' );
	await shot( page, 'desktop-1440-wizard-3' );
	await page.click( 'button:has-text("Create course")' );
	await page.waitForSelector( '.st-coursehead', { timeout: 15000 } );
	const courseId = parseInt( page.url().match( /#\/courses\/(\d+)/ )[ 1 ], 10 );
	ok( courseId > 0 && 3 === await page.locator( '.st-lrow' ).count() && 'draft' === wp( `echo get_post_status( ${ courseId } );` ), 'Wizard creates the course as a draft with 3 lessons and opens it' );
	ok( await waitToast( page, /Course created as a draft/ ), 'Toast: "Course created as a draft."' );
	const lessonIds = JSON.parse( wp( `echo wp_json_encode( AMK_LMS::lesson_ids( ${ courseId }, false ) );` ) );

	// Lesson editor: details + autosave.
	await page.click( '.st-lrow >> nth=0 >> .st-lrow__main' );
	await page.waitForSelector( '.st-editor .st-steps' );
	const title = page.locator( '.st-editor input.st-input' ).first();
	await title.fill( '' );
	ok( /Give the lesson a title/.test( await page.locator( '.st-editor .st-field__error' ).first().innerText().catch( () => '' ) ), 'Editor: an empty title is flagged as you type' );
	await title.fill( 'How Paper 1 works' );
	await page.fill( '.st-editor textarea', 'What the exam looks like and how to plan your time.' );
	ok( await saved( page ), 'Editor: changes save by themselves ("All changes saved")' );
	ok( 'How Paper 1 works' === wp( `echo get_the_title( ${ lessonIds[ 0 ] } );` ), '… and the new title is on the server' );
	await shot( page, 'desktop-1440-lesson-details' );
	await page.fill( '.st-editor input[type=url]', 'https://example.com/notes' );
	ok( /Paste a Google Docs link/.test( await page.locator( '.st-editor .st-field__error' ).first().innerText().catch( () => '' ) ), 'Editor: a Google Doc link that is not from Google Docs is flagged as you type' );
	await openStep( page, 'Video' );
	await page.waitForFunction( () => /check the Details step/.test( ( document.querySelector( '.st-savestate' ) || {} ).textContent || '' ), null, { timeout: 8000 } ).catch( () => {} );
	ok( /check the Details step/.test( await page.locator( '.st-savestate' ).innerText() ) && 1 === await page.locator( '.st-step.is-bad:has-text("Details")' ).count(), 'Editor: a problem on another step names that step and marks it' );
	await openStep( page, 'Details' );
	await page.fill( '.st-editor input[type=url]', '' );
	ok( await saved( page ) && 0 === await page.locator( '.st-step.is-bad' ).count(), '… and the message goes once it is put right' );

	// Video step.
	await openStep( page, 'Video' );
	const link = page.locator( '.st-editor input[type=url]' );
	await link.fill( 'https://example.com/my-video' );
	await page.waitForSelector( '.st-editor .st-field__error', { timeout: 8000 } ).catch( () => {} );
	ok( /not recognised/.test( await page.locator( '.st-editor .st-field__error' ).innerText().catch( () => '' ) ), 'Video: an unknown link gets a plain message straight away' );
	await link.fill( 'https://stream.mux.com/abc123.m3u8' );
	await page.waitForFunction( () => /Mux/.test( ( document.querySelector( '.st-editor .st-field__error' ) || {} ).textContent || '' ), null, { timeout: 8000 } ).catch( () => {} );
	ok( /Mux videos are not connected/.test( await page.locator( '.st-editor .st-field__error' ).innerText().catch( () => '' ) ), 'Video: a Mux link says Mux is not connected yet' );
	await link.fill( 'https://drive.google.com/file/d/1StudioTestDriveVideo0000000000001/view?usp=sharing' );
	await page.waitForSelector( '.st-detect__ok', { timeout: 8000 } ).catch( () => {} );
	ok( /Google Drive video recognised/.test( await page.locator( '.st-detect__ok' ).innerText().catch( () => '' ) ), 'Video: a Google Drive link is recognised live' );
	ok( await page.locator( '.st-hms' ).isVisible(), 'Video: Drive asks for the length (hours, minutes, seconds)' );
	await page.locator( '.st-hms input' ).nth( 1 ).fill( '75' );
	ok( /up to 59/.test( await page.locator( '.st-length .st-field__error' ).innerText().catch( () => '' ) ), 'Video: 75 minutes is flagged as you type' );
	await page.locator( '.st-hms input' ).nth( 1 ).fill( '12' );
	await page.locator( '.st-hms input' ).nth( 2 ).fill( '30' );
	ok( await saved( page ), 'Video: link and length save by themselves' );
	ok( 'drive|750|manual' === wp( `echo AMK_Video::provider( ${ lessonIds[ 0 ] } ) . '|' . AMK_Watch::duration( ${ lessonIds[ 0 ] } ) . '|' . AMK_Watch::duration_source( ${ lessonIds[ 0 ] } );` ), '… server: Google Drive video, length 12:30 typed by hand' );
	await shot( page, 'desktop-1440-lesson-video' );

	// Who can watch + Undo.
	await openStep( page, 'Who can watch' );
	await page.click( '.st-choice:has-text("No login needed")' );
	ok( await waitToast( page, /^Saved: No login needed/ ), 'Who can watch: saved, with a message' );
	ok( 'public' === wp( `echo get_post_meta( ${ lessonIds[ 0 ] }, '_amk_access', true );` ), '… server: free preview' );
	await shot( page, 'desktop-1440-lesson-access' );
	ok( await undoLast( page ), 'Undo button in the message' );
	ok( '' === wp( `echo get_post_meta( ${ lessonIds[ 0 ] }, '_amk_access', true );` ), '… server: back to "Use course setting"' );

	// Files.
	await openStep( page, 'Files' );
	await page.setInputFiles( '.st-drop input[type=file]', pdf() );
	await page.waitForSelector( '.st-files li', { timeout: 15000 } ).catch( () => {} );
	ok( /Paper.1.worksheet\.pdf/.test( await page.locator( '.st-files' ).innerText().catch( () => '' ) ), 'Files: a PDF uploads and is listed' );
	await shot( page, 'desktop-1440-lesson-files' );
	await page.click( '.st-files button:has-text("Remove")' );
	ok( await page.locator( '[role=alertdialog]' ).isVisible() && /cannot be undone/.test( await page.locator( '[role=alertdialog]' ).innerText() ), 'Files: removing asks first (it cannot be undone)' );
	await shot( page, 'desktop-1440-confirm' );
	await page.click( '[role=alertdialog] button:has-text("Remove file")' );
	await page.waitForFunction( () => ! document.querySelector( '.st-files' ), null, { timeout: 10000 } ).catch( () => {} );
	ok( '0' === wp( `echo count( AMK_LMS::files( ${ lessonIds[ 0 ] } ) );` ), '… and it is removed' );

	// Save & next.
	await page.click( 'button:has-text("Save & next lesson")' );
	await page.waitForFunction( ( id ) => location.hash.includes( '/lesson/' + id ), lessonIds[ 1 ], { timeout: 10000 } ).catch( () => {} );
	ok( page.url().includes( '/lesson/' + lessonIds[ 1 ] ), '"Save & next lesson" opens the next lesson' );

	// Reorder + Undo.
	await page.click( '.st-lrow >> nth=0 >> button[aria-label*="down"]' );
	ok( await waitToast( page, /moved down/ ), 'Reorder: arrow button moves a lesson, with a message' );
	const afterMove = JSON.parse( wp( `echo wp_json_encode( AMK_LMS::lesson_ids( ${ courseId }, false ) );` ) );
	ok( afterMove[ 0 ] === lessonIds[ 1 ] && afterMove[ 1 ] === lessonIds[ 0 ], '… server: new order' );
	await undoLast( page );
	ok( JSON.stringify( lessonIds ) === wp( `echo wp_json_encode( AMK_LMS::lesson_ids( ${ courseId }, false ) );` ), 'Undo puts the old order back' );
	// Drag and drop.
	await page.dragAndDrop( '.st-lrow >> nth=2', '.st-lrow >> nth=0' );
	await waitToast( page, /New order saved/ );
	const dragged = JSON.parse( wp( `echo wp_json_encode( AMK_LMS::lesson_ids( ${ courseId }, false ) );` ) );
	ok( dragged[ 0 ] === lessonIds[ 2 ], 'Reorder by dragging ⋮⋮' );
	await undoLast( page );

	// Duplicate, delete with undo, move.
	await page.click( '.st-lrow >> nth=0 >> button[aria-haspopup=menu]' );
	await shot( page, 'desktop-1440-lesson-menu' );
	await page.click( '[role=menuitem]:has-text("Duplicate")' );
	ok( await waitToast( page, /Copy made/ ), 'Duplicate: a copy is made' );
	await page.waitForFunction( () => 4 === document.querySelectorAll( '.st-lrow' ).length, null, { timeout: 10000 } ).catch( () => {} );
	ok( 4 === await page.locator( '.st-lrow' ).count() && /\(copy\)/.test( await page.locator( '.st-lrow >> nth=1' ).innerText() ), '… straight after the original' );
	await page.click( '.st-lrow >> nth=1 >> button[aria-haspopup=menu]' );
	await page.click( '[role=menuitem]:has-text("Delete")' );
	ok( await waitToast( page, /Lesson deleted/ ), 'Delete lesson: message with Undo' );
	await page.waitForFunction( () => 3 === document.querySelectorAll( '.st-lrow' ).length, null, { timeout: 10000 } ).catch( () => {} );
	await undoLast( page );
	await page.waitForFunction( () => 4 === document.querySelectorAll( '.st-lrow' ).length, null, { timeout: 10000 } ).catch( () => {} );
	ok( 4 === await page.locator( '.st-lrow' ).count(), 'Undo brings the deleted lesson back' );
	if ( other ) {
		await page.click( '.st-lrow >> nth=1 >> button[aria-haspopup=menu]' );
		await page.click( '[role=menuitem]:has-text("Move to another course")' );
		await page.selectOption( '[role=dialog] select', String( other ) );
		await shot( page, 'desktop-1440-move' );
		await page.click( '[role=dialog] button:has-text("Move lesson")' );
		ok( await waitToast( page, /^Moved to/ ), 'Move to another course: done, with a message' );
		const moved = parseInt( wp( `$ids = AMK_LMS::lesson_ids( ${ other }, false ); echo (int) end( $ids );` ), 10 );
		ok( /\(copy\)/.test( wp( `echo get_the_title( ${ moved } );` ) ), '… the lesson is now at the end of the other course' );
		wp( `wp_delete_post( ${ moved }, true );` );
	}

	// Course settings + rules + undo.
	await page.goto( STUDIO + '#/courses/' + courseId + '/settings' );
	await page.waitForSelector( '.st-rules' );
	const min = page.locator( '.st-rules input' );
	await min.fill( '150' );
	ok( /1 to 100/.test( await page.locator( '.st-rules .st-field__error' ).innerText().catch( () => '' ) ), 'Course settings: 150% is flagged as you type' );
	await min.fill( '85' );
	await page.locator( '.st-rules select' ).nth( 1 ).selectOption( 'on' );
	await shot( page, 'desktop-1440-course-settings' );
	await page.click( 'button:has-text("Save course settings")' );
	ok( await waitToast( page, /Course settings saved/ ), 'Course settings saved' );
	ok( '85|1' === wp( `$r = AMK_Watch::rules( ${ courseId } ); echo $r['min'] . '|' . (int) $r['lock_next'];` ), '… server: watch at least 85%, next lesson locked (this course only)' );
	await undoLast( page );
	ok( '' === wp( `echo get_post_meta( ${ courseId }, '_amk_watch_min', true ) . get_post_meta( ${ courseId }, '_amk_watch_lock_next', true );` ), 'Undo: back to the site-wide rules' );

	// Delete course + undo.
	await page.click( 'button:has-text("Delete this course")' );
	await page.click( '[role=alertdialog] button:has-text("Delete course")' );
	ok( await waitToast( page, /Course deleted/ ), 'Delete course: asks first, then a message with Undo' );
	ok( 'trash' === wp( `echo get_post_status( ${ courseId } );` ), '… server: in the bin' );
	await undoLast( page );
	ok( 'draft' === wp( `echo get_post_status( ${ courseId } );` ) && 'draft' === wp( `echo get_post_status( ${ lessonIds[ 2 ] } );` ), 'Undo: course and lessons are back' );

	// A section that is not built yet.
	await page.goto( STUDIO + '#/students' );
	await page.waitForSelector( '.st-soon' );
	ok( /Coming to Studio soon/.test( await page.locator( '.st-soon' ).innerText() ) && await page.locator( '.st-soon a[href*="wp-admin"]' ).count() === 1, 'Students (not built yet): "Coming to Studio soon" with the classic screen' );
	await page.goto( STUDIO + '#/help' );
	await page.waitForSelector( '.st-grid-cards' );
	ok( await page.locator( '.st-grid-cards .st-card' ).count() >= 3, 'Help centre lists the guides' );
	await shot( page, 'desktop-1440-help-centre' );
	await page.goto( STUDIO + '#/courses/' + courseId );
	await page.waitForSelector( '.st-lrow' );
	await shot( page, 'desktop-1440-courses' );
	const dsmall = await smallTargets( page );
	ok( 0 === dsmall.length, 'Desktop: every button and link is at least 44 px' + ( dsmall.length ? ' (' + dsmall.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );
	ok( 0 === errs.length, 'No JavaScript errors on Studio pages (desktop)' + ( errs.length ? ': ' + errs.slice( 0, 3 ).join( ' | ' ) : '' ) );
	await ctx.close();

	/* ---------------- Administrator ---------------- */
	console.log( '\nAdministrator' );
	const actx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const ap = await login( actx, ENV.AMK_ADMIN_USER, ENV.AMK_ADMIN_PASS, false );
	ok( ap.url().includes( '/wp-admin' ), 'Administrators still land in wp-admin after logging in' );
	ok( await ap.locator( '#wp-admin-bar-amk-studio a' ).count() === 1, 'Toolbar: "AMK Studio" link' );
	await ap.goto( STUDIO );
	await ap.waitForSelector( '.st-app' );
	ok( await ap.locator( 'a:has-text("Open WordPress admin")' ).count() === 1, 'Studio: administrators get "Open WordPress admin"' );
	await actx.close();

	/* ---------------- Student ---------------- */
	console.log( '\nStudent' );
	const sctx = await browser.newContext();
	const sp = await login( sctx, ENV.AMK_STUDENT_USER, ENV.AMK_STUDENT_PASS, false );
	const res = await sp.goto( STUDIO );
	ok( 403 === res.status() && /does not have access/.test( await sp.content() ), 'A student opening /studio gets 403 "no access"' );
	const api = await sp.evaluate( async ( u ) => ( await fetch( u + 'wp-json/amk/v1/courses', { credentials: 'same-origin' } ) ).status, BASE + '/' );
	ok( 401 === api || 403 === api, 'A student calling the Studio API directly is refused (' + api + ')' );
	await sctx.close();
	const gctx = await browser.newContext();
	const gp = await gctx.newPage();
	await gp.goto( STUDIO );
	ok( gp.url().includes( 'wp-login.php' ), 'A visitor opening /studio is asked to log in' );
	await gctx.close();

	/* ---------------- Phones ---------------- */
	for ( const [ label, engine, device ] of [ [ 'phone-390', chromium, { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 } ], [ 'iphone-15', webkit, devices[ 'iPhone 15' ] ] ] ) {
		console.log( '\nPhone: ' + label );
		const b = engine === chromium ? browser : await webkit.launch();
		const pctx = await b.newContext( device );
		const pp = await login( pctx, ENV.AMK_SM_USER, ENV.AMK_SM_PASS, true );
		// One test user makes a few minutes' worth of changes in seconds: start each phone with a fresh
		// rate-limit allowance (the limit itself is tested in tests/server/studio.php).
		resetRate();
		const perrs = errorsOf( pp );
		await pp.goto( STUDIO + '#/home' );
		await pp.waitForSelector( '.st-attn, .st-home .st-empty', { timeout: 15000 } );
		ok( ! await pp.locator( '.st-side' ).evaluate( ( el ) => el.getBoundingClientRect().right > 0 ), label + ': the menu is tucked away' );
		ok( await sideways( pp ) <= 0, label + ': Home has no sideways scrolling' );
		await shot( pp, label + '-home' );
		await pp.click( '.st-top__menu' );
		await sleep( 400 );
		ok( await pp.locator( '.st-side' ).evaluate( ( el ) => el.getBoundingClientRect().left >= 0 ), label + ': the menu button opens the menu' );
		await shot( pp, label + '-menu' );
		await pp.click( '.st-nav__a[href="#/courses"]' );
		await pp.waitForSelector( '.st-clist .st-citem', { timeout: 10000 } );
		// The menu slides away (a short animation), so give it a moment.
		ok( await pp.waitForFunction( () => document.querySelector( '.st-side' ).getBoundingClientRect().right <= 1, null, { timeout: 3000 } ).then( () => true ).catch( () => false ), label + ': choosing a screen closes the menu' );
		ok( await sideways( pp ) <= 0, label + ': course list has no sideways scrolling' );
		await shot( pp, label + '-courses' );
		await pp.goto( STUDIO + '#/courses/' + courseId );
		await pp.waitForSelector( '.st-lrow' );
		ok( ! await pp.locator( '.st-clist' ).isVisible() && await pp.locator( '.st-back' ).first().isVisible(), label + ': one column at a time, with a Back link' );
		ok( await sideways( pp ) <= 0, label + ': lessons have no sideways scrolling' );
		await shot( pp, label + '-lessons' );
		await pp.click( '.st-lrow >> nth=0 >> .st-lrow__main' );
		await pp.waitForSelector( '.st-editor .st-steps' );
		await openStep( pp, 'Video' );
		await pp.waitForSelector( '.st-hms', { timeout: 10000 } ).catch( () => {} );
		ok( await sideways( pp ) <= 0, label + ': lesson editor has no sideways scrolling' );
		await shot( pp, label + '-lesson-video' );
		const small = await smallTargets( pp );
		ok( 0 === small.length, label + ': buttons and links are at least 44 px' + ( small.length ? ' (' + small.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );
		await openStep( pp, 'Who can watch' );
		await pp.click( '.st-choice:has-text("Students only")' );
		await waitToast( pp, /^Saved/ );
		const tb = await pp.locator( '.st-toast' ).last().boundingBox();
		ok( tb && tb.x >= 0 && tb.x + tb.width <= 390 + 1, label + ': the message with Undo fits the screen' );
		await shot( pp, label + '-toast' );
		await undoLast( pp );
		await pp.goto( STUDIO + '#/courses/new' );
		await pp.waitForSelector( '.st-wizard' );
		ok( await sideways( pp ) <= 0, label + ': new-course wizard has no sideways scrolling' );
		await shot( pp, label + '-wizard' );
		ok( 0 === perrs.length, label + ': no JavaScript errors' + ( perrs.length ? ': ' + perrs.slice( 0, 3 ).join( ' | ' ) : '' ) );
		await pctx.close();
		if ( b !== browser ) {
			await b.close();
		}
	}

	// Reduced motion is respected.
	const rctx = await browser.newContext( { reducedMotion: 'reduce' } );
	const rp = await login( rctx, ENV.AMK_SM_USER, ENV.AMK_SM_PASS, true );
	await rp.goto( STUDIO + '#/home' );
	await rp.waitForSelector( '.st-tile' );
	const dur = await rp.locator( '.st-tile' ).first().evaluate( ( el ) => getComputedStyle( el ).transitionDuration );
	ok( dur.split( ',' ).every( ( d ) => parseFloat( d ) * ( /ms$/.test( d.trim() ) ? 0.001 : 1 ) < 0.001 ), 'Reduced motion: animations switched off (' + dur + ')' );
	await rctx.close();

	// Clean up.
	wp( `foreach ( AMK_LMS::lesson_ids( ${ courseId }, false ) as $l ) { wp_delete_post( $l, true ); } wp_delete_post( ${ courseId }, true );` );
	await browser.close();
	console.log( '\n' + pass + ' of ' + ( pass + fails.length ) + ' checks passed.' );
	if ( fails.length ) {
		console.log( 'FAILED:\n - ' + fails.join( '\n - ' ) );
		process.exit( 1 );
	}
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
