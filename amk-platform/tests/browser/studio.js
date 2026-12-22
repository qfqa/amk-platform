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
// Marks the "Undone." messages already shown, so an older one leaving at the same moment can't hide the new one.
const undoLast = async ( page ) => {
	await page.evaluate( () => document.querySelectorAll( '.st-toast__text' ).forEach( ( t ) => t.setAttribute( 'data-seen', '1' ) ) );
	await page.locator( '.st-toast__undo' ).last().click();
	return page.waitForFunction( () => [ ...document.querySelectorAll( '.st-toast__text:not([data-seen])' ) ].some( ( t ) => 'Undone.' === t.textContent.trim() ), null, { timeout: 15000 } ).then( () => true ).catch( () => false );
};
// A Studio field by its label ("(optional)" may follow it).
const lab = ( page, text ) => page.getByLabel( new RegExp( '^' + text.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '( \\(optional\\))?$' ) );
// Close every message (for a tidy screenshot).
const closeToasts = async ( page ) => {
	while ( await page.locator( '.st-toast__x' ).count() ) {
		await page.locator( '.st-toast__x' ).first().click().catch( () => {} );
		await page.waitForTimeout( 120 );
	}
};
// Close the "?" guide with Escape once it has focus (its key handler is added as it opens).
const closeHelp = async ( page ) => {
	await page.waitForFunction( () => document.activeElement && document.activeElement.classList.contains( 'st-help' ), null, { timeout: 5000 } ).catch( () => {} );
	await page.keyboard.press( 'Escape' );
	return page.waitForFunction( () => ! document.querySelector( '.st-help' ), null, { timeout: 5000 } ).then( () => true ).catch( () => false );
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
	// The first-login tour: shown to the Site Manager now; administrators have seen it.
	const adminId = parseInt( wp( `echo (int) get_user_by( 'login', '${ ENV.AMK_ADMIN_USER }' )->ID;` ), 10 );
	wp( `delete_user_meta( ${ smId }, 'amk_studio_tour' ); update_user_meta( ${ adminId }, 'amk_studio_tour', 'done' );` );
	const browser = await chromium.launch();

	/* ---------------- Desktop, Site Manager ---------------- */
	console.log( '\nDesktop 1440 px: AMK Site Manager' );
	const ctx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const page = await login( ctx, ENV.AMK_SM_USER, ENV.AMK_SM_PASS, true );
	const errs = errorsOf( page );
	ok( page.url().startsWith( STUDIO ), 'Site Manager logs in and lands in Studio (' + page.url().replace( BASE, '' ) + ')' );
	await page.waitForSelector( '.st-tour', { timeout: 8000 } ).catch( () => {} );
	ok( await page.locator( '.st-tour' ).isVisible() && /Welcome to AMK Studio/.test( await page.locator( '.st-tour' ).innerText() ), 'First login: the guided tour opens' );
	await shot( page, 'desktop-1440-tour' );
	await page.click( '.st-tour button:has-text("Next")' );
	await page.waitForSelector( '.st-side .st-nav__a.is-tour', { timeout: 5000 } ).catch( () => {} );
	ok( /Step 2 of/.test( await page.locator( '.st-tour' ).innerText() ) && await page.locator( '.st-side .is-tour' ).count() === 1 && await page.locator( '.st-side .st-nav__a.is-tour' ).count() === 1, 'Tour: "Next" moves on and points at the menu item' );
	await page.click( '.st-tour button:has-text("Skip tour")' );
	await page.waitForFunction( () => ! document.querySelector( '.st-tour' ), null, { timeout: 5000 } ).catch( () => {} );
	ok( await page.locator( '.st-tour' ).count() === 0 && 'done' === wp( `echo get_user_meta( ${ smId }, 'amk_studio_tour', true );` ), 'Tour: "Skip tour" closes it for good' );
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
	// A slow host: the link is still saving while the length is typed. The typed length must not be lost.
	const lessonSave = ( u ) => /amk\/v1\/lessons\/\d+(\?|&|$)/.test( decodeURIComponent( u.toString() ) );
	let slowOpen = 0;
	const slowSave = async ( route ) => {
		slowOpen++;
		if ( 'POST' === route.request().method() ) {
			await new Promise( ( r ) => setTimeout( r, 2500 ) );
		}
		await route.continue().catch( () => {} );
		slowOpen--;
	};
	await page.route( lessonSave, slowSave );
	await link.fill( 'https://drive.google.com/file/d/1StudioTestDriveVideo0000000000001/view?usp=sharing' );
	await page.waitForSelector( '.st-detect__ok', { timeout: 8000 } ).catch( () => {} );
	ok( /Google Drive video recognised/.test( await page.locator( '.st-detect__ok' ).innerText().catch( () => '' ) ), 'Video: a Google Drive link is recognised live' );
	ok( await page.locator( '.st-hms' ).isVisible(), 'Video: Drive asks for the length (hours, minutes, seconds)' );
	const sawSaving = await page.waitForFunction( () => 'Saving…' === ( document.querySelector( '.st-savestate' ) || {} ).textContent, null, { timeout: 8000 } ).then( () => true ).catch( () => false );
	await page.locator( '.st-hms input' ).nth( 1 ).fill( '12' );
	await page.locator( '.st-hms input' ).nth( 2 ).fill( '30' );
	const stillSaving = 'Saving…' === await page.locator( '.st-savestate' ).innerText().catch( () => '' );
	await page.waitForFunction( () => 'Saving…' !== ( document.querySelector( '.st-savestate' ) || {} ).textContent, null, { timeout: 10000 } ).catch( () => {} );
	const kept = [ await page.locator( '.st-hms input' ).nth( 1 ).inputValue(), await page.locator( '.st-hms input' ).nth( 2 ).inputValue() ].join( ':' );
	ok( sawSaving && stillSaving && '12:30' === kept, 'Video: a length typed while the link is still saving is kept' + ( '12:30' === kept && sawSaving && stillSaving ? '' : ' (saw saving: ' + sawSaving + ', typed during it: ' + stillSaving + ', fields after: ' + kept + ')' ) );
	await saved( page );
	for ( let i = 0; slowOpen > 0 && i < 50; i++ ) {
		await page.waitForTimeout( 200 );
	}
	await page.unroute( lessonSave, slowSave );
	await page.locator( '.st-hms input' ).nth( 1 ).fill( '75' );
	ok( /up to 59/.test( await page.locator( '.st-length .st-field__error' ).innerText().catch( () => '' ) ), 'Video: 75 minutes is flagged as you type' );
	await page.locator( '.st-hms input' ).nth( 1 ).fill( '12' );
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

	// Every section is built (2.4.0): nothing shows "Coming to Studio soon".
	ok( 'yes' === wp( `echo count( array_filter( AMK_Studio::sections(), function ( $s ) { return ! $s[2]; } ) ) ? 'no' : 'yes';` ), 'Every Studio section is built (none says "Coming to Studio soon")' );
	await page.goto( STUDIO + '#/website' );
	await page.waitForSelector( '.st-wsections, .st-soon' );
	ok( await page.locator( '.st-soon' ).count() === 0, 'Website content opens its own screen, not "Coming to Studio soon"' );

	/* ---------------- Students and Messages (2.1.0) ---------------- */
	console.log( '\nStudents and Messages (2.1.0)' );
	resetRate();
	const tag = Date.now().toString( 36 );
	const kidEmail = 'st2-kid-' + tag + '@example.test';
	const parEmail = 'st2-par-' + tag + '@example.test';
	const kidPass = 'Kid-test-pass-' + tag;
	const settingsBackup = wp( `echo base64_encode( serialize( get_option( AMK_Settings::OPTION ) ) );` );
	const capsBackup = wp( `echo base64_encode( serialize( get_option( AMK_Caps::OPTION ) ) );` );
	wp( `$o = (array) get_option( AMK_Settings::OPTION, array() ); $o['notify_student_feedback'] = '1'; $o['notify_parent_feedback'] = '1'; if ( empty( $o['enquiry_recipients'] ) ) { $o['enquiry_recipients'] = 'tutor@example.test'; } update_option( AMK_Settings::OPTION, $o ); update_option( AMK_Caps::OPTION, array() ); delete_option( 'amk_test_mail_log' );` );
	const kid = parseInt( wp( `$id = wp_insert_user( array( 'user_login' => 'st2kid${ tag }', 'user_email' => '${ kidEmail }', 'user_pass' => '${ kidPass }', 'first_name' => 'Ella', 'last_name' => 'Brook${ tag }', 'display_name' => 'Ella Brook${ tag }', 'role' => 'amk_free' ) ); echo (int) $id;` ), 10 );
	const par = parseInt( wp( `$id = wp_insert_user( array( 'user_login' => 'st2par${ tag }', 'user_email' => '${ parEmail }', 'user_pass' => wp_generate_password(), 'display_name' => 'Sarah Brook${ tag }', 'role' => 'amk_parent' ) ); AMK_Access::link_parent( (int) $id, ${ kid } ); echo (int) $id;` ), 10 );
	const fileId = parseInt( wp( `$t = wp_tempnam( 'amk' ); file_put_contents( $t, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n" ); echo (int) AMK_Folders::add_file( ${ kid }, ${ kid }, $t, 'Macbeth essay draft.pdf', filesize( $t ) );` ), 10 );
	const enqId = parseInt( wp( `echo (int) AMK_Submissions::save_enquiry( array( 'Name' => 'Priya ${ tag }', 'Email' => 'enq-${ tag }@example.test', 'Message' => 'Do you have space for a Year 10 student?' ), array( 'name' => 'Priya ${ tag }', 'email' => 'enq-${ tag }@example.test', 'topic_label' => 'GCSE English' ) );` ), 10 );
	const revText = 'Studio review ' + tag + ': the lessons are clear and well paced.';
	const revId = parseInt( wp( `echo (int) wp_insert_post( array( 'post_type' => 'amk_testimonial', 'post_status' => 'pending', 'post_title' => 'Mia ${ tag }', 'post_content' => '${ revText }' ) );` ), 10 );
	const subId = parseInt( wp( `echo (int) wp_insert_post( array( 'post_type' => 'amk_subscriber', 'post_status' => 'private', 'post_title' => 'news-${ tag }@example.test', 'meta_input' => array( '_amk_email' => 'news-${ tag }@example.test', '_amk_source' => 'form' ) ) );` ), 10 );
	ok( kid > 0 && par > 0 && fileId > 0 && enqId > 0 && revId > 0 && subId > 0, 'Test data: a student with a parent and an uploaded file, an enquiry, a review, a subscriber' );
	const mailTo = ( email ) => 'yes' === wp( `foreach ( (array) get_option( 'amk_test_mail_log', array() ) as $m ) { if ( in_array( '${ email }', (array) $m['to'], true ) || false !== strpos( (string) ( is_array( $m['to'] ) ? implode( ',', $m['to'] ) : $m['to'] ), '${ email }' ) ) { echo 'yes'; return; } } echo 'no';` );

	// The classic screens open Studio for the Site Manager.
	await page.goto( BASE + '/wp-admin/admin.php?page=amk-students' );
	await page.waitForSelector( '.st-people', { timeout: 15000 } ).catch( () => {} );
	ok( /#\/students$/.test( page.url() ), 'The classic Students screen opens Studio Students' );
	await page.goto( BASE + '/wp-admin/edit.php?post_type=amk_enquiry' );
	await page.waitForSelector( '.st-messages', { timeout: 15000 } ).catch( () => {} );
	ok( /#\/messages$/.test( page.url() ), 'The classic Enquiries list opens Studio Messages' );

	// List, filters, search, badge.
	await page.goto( STUDIO + '#/students' );
	await page.waitForSelector( '.st-plist__rows .st-prow' );
	const awaiting = parseInt( wp( `echo AMK_Folders::count_awaiting();` ), 10 );
	const sbadge = await page.locator( '.st-nav__a[href="#/students"] .st-badge' ).innerText().catch( () => '' );
	ok( String( awaiting ) === sbadge.replace( /\D+/g, '' ), 'Sidebar badge on Students = files waiting for feedback (' + awaiting + ')' );
	await page.click( '.st-chip:has-text("Work to review")' );
	await page.waitForSelector( '.st-chip.is-on:has-text("Work to review")' );
	await page.waitForFunction( ( n ) => [ ...document.querySelectorAll( '.st-prow__name strong' ) ].some( ( e ) => e.textContent.includes( n ) ), 'Brook' + tag, { timeout: 10000 } ).catch( () => {} );
	const kidRow = page.locator( '.st-prow', { hasText: 'Brook' + tag } );
	ok( await kidRow.count() === 1 && /file to review/.test( await kidRow.innerText() ), '"Work to review" shows the student with "1 file to review"' );
	await page.click( '.st-chip:has-text("All")' );
	await page.fill( '.st-search input', 'Brook' + tag );
	await page.waitForFunction( () => 1 === document.querySelectorAll( '.st-plist__rows .st-prow' ).length, null, { timeout: 10000 } ).catch( () => {} );
	ok( 1 === await page.locator( '.st-plist__rows .st-prow' ).count(), 'Search finds the student by name' );
	await shot( page, 'desktop-1440-students' );

	// Review a file → feedback email → the student sees it.
	await kidRow.first().click();
	await page.waitForSelector( '.st-fcard' );
	ok( /\/folder$/.test( page.url() ) && /Waiting for you/.test( await page.locator( '.st-fcard' ).first().innerText() ), 'A student with work to review opens on "Private folder": the file is "Waiting for you"' );
	ok( 'true' === await page.locator( '[role=tab][aria-selected=true]' ).innerText().then( ( t ) => String( /Private folder/.test( t ) ) ), 'The Private folder tab is selected' );
	const openHref = await page.locator( '.st-fcard a:has-text("Open file")' ).getAttribute( 'href' );
	const fileRes = await page.request.get( openHref );
	ok( 200 === fileRes.status() && ( await fileRes.body() ).toString().startsWith( '%PDF' ), '"Open file" opens the student\'s file' );
	await page.click( '.st-fcard button:has-text("Send feedback")' );
	ok( /Write your feedback/.test( await page.locator( '.st-fcard .st-field__error' ).innerText().catch( () => '' ) ), 'Sending empty feedback says what to do (no request)' );
	await page.fill( '.st-fcard textarea', 'Strong opening, ' + tag + '. Add one more quotation in paragraph 2.' );
	await page.click( '.st-fcard button:has-text("Send feedback")' );
	ok( await waitToast( page, /Feedback sent\. We emailed the student and their parent/ ), 'Send feedback: "Feedback sent. We emailed the student and their parent."' );
	await shot( page, 'desktop-1440-student-folder' );
	ok( 'feedback' === wp( `echo AMK_Folders::get( ${ fileId } )->status;` ), '… the file is now "Feedback sent"' );
	ok( mailTo( kidEmail ) && mailTo( parEmail ), '… an email went to the student and to the parent' );

	// Progress tab.
	await page.click( '[role=tab]:has-text("Progress")' );
	await page.waitForFunction( () => /Real watch time/.test( ( document.querySelector( '.st-pdetail__panel' ) || {} ).textContent || '' ), null, { timeout: 10000 } ).catch( () => {} );
	ok( /\/progress$/.test( page.url() ) && /Real watch time/.test( await page.locator( '.st-pdetail__panel' ).innerText() ), 'Progress tab: real watch time for each lesson' );
	await shot( page, 'desktop-1440-student-progress' );

	// Account tab: edit + undo, free access + remove (confirm) + undo, password email.
	await page.click( '[role=tab]:has-text("Account")' );
	await page.waitForSelector( '.st-acard' );
	await page.fill( '.st-acard input[type=email]', 'not-an-email' );
	ok( /full email address/.test( await page.locator( '.st-acard .st-field__error' ).first().innerText().catch( () => '' ) ), 'Account: a wrong email is flagged as you type' );
	await page.fill( '.st-acard input[type=email]', kidEmail );
	const lastName = page.locator( '.st-acard .st-field', { hasText: 'Last name' } ).locator( 'input' );
	await lastName.fill( 'Brooks' + tag );
	await page.click( '.st-acard button:has-text("Save changes")' );
	ok( await waitToast( page, /^Details saved/ ) && ( 'Ella Brooks' + tag ) === wp( `echo get_userdata( ${ kid } )->display_name;` ), 'Account: name saved' );
	ok( await undoLast( page ) && ( 'Ella Brook' + tag ) === wp( `echo get_userdata( ${ kid } )->display_name;` ), '… and Undo puts it back' );
	const until = wp( `echo wp_date( 'Y-m-d', time() + 20 * DAY_IN_SECONDS );` );
	await page.locator( '.st-acard', { hasText: 'Membership' } ).locator( 'input[type=date]' ).fill( until );
	await page.click( '.st-acard button:has-text("Give free access")' );
	ok( await waitToast( page, /^Free access given until/ ) && 'yes' === wp( `echo AMK_Access::is_student( ${ kid } ) ? 'yes' : 'no';` ), 'Give free access until a date: the student can watch members-only courses' );
	await page.waitForSelector( '.st-acard button:has-text("Remove free access")' );
	await page.click( '.st-acard button:has-text("Remove free access")' );
	await page.waitForSelector( '.st-modal' );
	ok( /Remove free access\?/.test( await page.locator( '.st-modal' ).innerText() ), 'Removing access asks first' );
	await shot( page, 'desktop-1440-confirm-remove-access' );
	await page.click( '.st-modal button:has-text("Remove access")' );
	ok( await waitToast( page, /Access removed/ ) && 'no' === wp( `echo AMK_Access::is_student( ${ kid } ) ? 'yes' : 'no';` ), '… then removes it' );
	const accUndo = await undoLast( page );
	const accBack = wp( `echo AMK_Access::is_student( ${ kid } ) ? 'yes' : 'no';` ) + '|' + wp( `echo get_user_meta( ${ kid }, 'amk_manual_end', true );` );
	ok( accUndo && 'yes|' + until === accBack, '… and Undo gives it back with the same end date' + ( accUndo && 'yes|' + until === accBack ? '' : ' (undone: ' + accUndo + ', now: ' + accBack + ', expected end: ' + until + ')' ) );
	const kctx = await browser.newContext();
	const kp = await login( kctx, 'st2kid' + tag, kidPass, false );
	await kp.goto( wp( `echo get_permalink( amk_page_id( 'dashboard' ) );` ) );
	ok( ( await kp.content() ).includes( 'Strong opening, ' + tag ), 'The student (now with access) sees the feedback on their dashboard' );
	await kctx.close();
	wp( `delete_option( 'amk_test_mail_log' );` );
	await page.click( '.st-acard button:has-text("Send a password reset email")' );
	await page.click( '.st-modal button:has-text("Send email")' );
	ok( await waitToast( page, /Password email sent/ ) && mailTo( kidEmail ), 'Password reset email sent to the student' );
	ok( /Sarah Brook/.test( await page.locator( '.st-plinks' ).innerText().catch( () => '' ) ), 'Account: the linked parent is shown' );
	await page.locator( '.st-acard textarea' ).fill( 'Exam board: AQA.' );
	await page.click( '.st-acard button:has-text("Save notes")' );
	ok( await waitToast( page, /^Notes saved/ ) && 'Exam board: AQA.' === wp( `echo get_user_meta( ${ kid }, 'amk_staff_notes', true );` ), 'Private notes saved' );
	await shot( page, 'desktop-1440-student-account' );

	// Parents list.
	await page.goto( STUDIO + '#/students/parents' );
	await page.fill( '.st-search input', 'Brook' + tag );
	await page.waitForFunction( ( n ) => [ ...document.querySelectorAll( '.st-parents li' ) ].some( ( e ) => e.textContent.includes( n ) ), 'Sarah Brook' + tag, { timeout: 10000 } ).catch( () => {} );
	ok( await page.locator( '.st-parents li', { hasText: 'Sarah Brook' + tag } ).locator( 'a', { hasText: 'Ella Brook' + tag } ).count() === 1, 'Parents: the parent with a link to their child' );
	await shot( page, 'desktop-1440-parents' );

	// Report.
	await page.goto( STUDIO + '#/students' );
	await page.waitForSelector( '.st-plist__rows .st-prow' );
	const [ dl ] = await Promise.all( [ page.waitForEvent( 'download' ), page.click( 'button:has-text("Download report")' ) ] );
	const csvText = fs.readFileSync( await dl.path(), 'utf8' );
	ok( /\.csv$/.test( dl.suggestedFilename() ) && csvText.includes( 'Name,Email,Membership' ) && csvText.includes( kidEmail ), 'Download report: a CSV with the students' );

	// Add a student (validation as you type, then the account and its email).
	await page.goto( STUDIO + '#/students/new' );
	await page.waitForSelector( 'form .st-choices' );
	await page.click( 'button:has-text("Add student")' );
	ok( await page.locator( '.st-field__error' ).count() >= 2, 'Add student: empty form shows what is missing' );
	const newEmail = 'st2-new-' + tag + '@example.test';
	await page.locator( '.st-field', { hasText: 'First name' } ).locator( 'input' ).fill( 'Leo' );
	await page.locator( '.st-field', { hasText: 'Last name' } ).locator( 'input' ).fill( 'Hughes' + tag );
	await page.locator( '.st-field', { hasText: /^Email/ } ).locator( 'input' ).fill( newEmail );
	await shot( page, 'desktop-1440-add-student' );
	await page.click( 'button:has-text("Add student")' );
	ok( await waitToast( page, /Account created\. We emailed/ ), 'Add student: "Account created. We emailed … a link to set a password."' );
	await page.waitForSelector( '.st-pdetail__head', { timeout: 10000 } ).catch( () => {} );
	const newId = parseInt( wp( `echo (int) email_exists( '${ newEmail }' );` ), 10 );
	ok( newId > 0 && /\/account$/.test( page.url() ) && 'yes' === wp( `echo AMK_Access::is_student( ${ newId } ) ? 'yes' : 'no';` ) && mailTo( newEmail ), '… the account exists with student access, opens on Account, and the email went out' );

	// Import from a spreadsheet: check first, then add.
	await page.goto( STUDIO + '#/students/import' );
	await page.waitForSelector( '#st-imp-file' );
	const impEmail = 'st2-imp-' + tag + '@example.test';
	const csvFile = path.join( fs.mkdtempSync( path.join( os.tmpdir(), 'amk-imp-' ) ), 'students.csv' );
	fs.writeFileSync( csvFile, 'First name,Last name,Email,Access until\r\nNoah,Patel' + tag + ',' + impEmail + ',31/07/2030\r\nBad,Row,not-an-email,\r\n' );
	await page.setInputFiles( '#st-imp-file', csvFile );
	await page.click( 'button:has-text("Check the file")' );
	await page.waitForSelector( '.st-table' );
	const impText = await page.locator( '.st-card', { hasText: 'Add the students' } ).innerText();
	ok( /1 student is ready to add\. 1 line has a problem/.test( impText ) && 0 === parseInt( wp( `echo (int) email_exists( '${ impEmail }' );` ), 10 ), 'Import: "Check the file" lists 1 ready and 1 problem, and adds nobody yet' );
	await shot( page, 'desktop-1440-import' );
	await page.click( 'button:has-text("Add 1 student")' );
	await page.click( '.st-modal button:has-text("Add students")' );
	ok( await waitToast( page, /1 student added/ ), 'Import: "Add 1 student" adds them' );
	const impId = parseInt( wp( `echo (int) email_exists( '${ impEmail }' );` ), 10 );
	ok( impId > 0 && '2030-07-31' === wp( `echo get_user_meta( ${ impId }, 'amk_manual_end', true );` ), '… with free access until 31/07/2030' );

	// Messages: enquiry read → reply → done → delete with undo.
	wp( `delete_option( 'amk_test_mail_log' );` );
	await page.goto( STUDIO + '#/messages' );
	await page.waitForSelector( '.st-enqs' );
	const enqRow = page.locator( '.st-enq', { hasText: 'Priya ' + tag } );
	ok( await enqRow.count() === 1 && /is-unread/.test( await enqRow.getAttribute( 'class' ) ), 'Enquiries: the new enquiry is listed as unread' );
	await enqRow.click();
	await page.waitForSelector( '.st-fields' );
	ok( /Do you have space for a Year 10 student\?/.test( await page.locator( '.st-fields' ).innerText() ), 'Opening it shows the message' );
	await page.waitForFunction( () => ! document.querySelector( '.st-enq.is-on.is-unread' ), null, { timeout: 8000 } ).catch( () => {} );
	ok( '1' === wp( `echo get_post_meta( ${ enqId }, '_amk_read', true );` ), '… and marks it as read' );
	await page.click( '.st-enq__tools button:has-text("Reply")' );
	await page.waitForSelector( '.st-reply' );
	await page.click( '.st-reply button:has-text("Send reply")' );
	ok( /Write your reply/.test( await page.locator( '.st-reply' ).innerText() ), 'Reply: empty text is caught before sending' );
	await page.fill( '.st-reply textarea', 'Hello Priya,\nYes, I have space on Thursdays.' );
	await shot( page, 'desktop-1440-enquiry-reply' );
	await page.click( '.st-reply button:has-text("Send reply")' );
	ok( await waitToast( page, /Reply sent to enq-/ ) && mailTo( 'enq-' + tag + '@example.test' ), 'Reply sent by email through the website' );
	ok( 'replied' === wp( `echo get_post_meta( ${ enqId }, '_amk_status', true );` ) && /Replies sent/.test( await page.locator( '.st-pdetail' ).innerText() ), '… marked "Replied", with a copy of the reply' );
	await page.click( '.st-enq__tools button:has-text("Mark done")' );
	ok( await waitToast( page, /Marked as done/ ) && 'closed' === wp( `echo get_post_meta( ${ enqId }, '_amk_status', true );` ), 'Mark done' );
	ok( await undoLast( page ) && 'replied' === wp( `echo get_post_meta( ${ enqId }, '_amk_status', true );` ), '… Undo' );
	await page.click( '.st-enq__tools button:has-text("Delete")' );
	ok( await waitToast( page, /Enquiry deleted/ ) && 'trash' === wp( `echo get_post_status( ${ enqId } );` ), 'Delete an enquiry' );
	ok( await undoLast( page ) && 'private' === wp( `echo get_post_status( ${ enqId } );` ), '… Undo brings it back' );
	await page.waitForSelector( '.st-fields' );
	await shot( page, 'desktop-1440-messages' );

	// Reviews: without the switch → explained, buttons off; with it → approve → on the website.
	await page.goto( STUDIO + '#/messages/reviews' );
	await page.waitForSelector( '.st-reviews, .st-empty' );
	const revCard = page.locator( '.st-review', { hasText: 'Mia ' + tag } );
	ok( await revCard.count() === 1 && /cannot approve or hide/.test( await page.locator( '.st-note' ).innerText().catch( () => '' ) ) && await revCard.locator( 'button:has-text("Approve")' ).isDisabled(), 'Reviews: Site Manager without the switch sees why Approve is off' );
	await shot( page, 'desktop-1440-reviews-no-switch' );
	wp( `update_option( AMK_Caps::OPTION, array( 'testimonials' => 1 ) );` );
	await page.reload();
	await page.waitForSelector( '.st-review' );
	await revCard.locator( 'button:has-text("Edit")' ).click();
	await revCard.locator( 'textarea' ).fill( revText.replace( 'clear', 'very clear' ) );
	await revCard.locator( 'button:has-text("Save")' ).click();
	ok( await waitToast( page, /^Review saved/ ) && wp( `echo get_post_field( 'post_content', ${ revId } );` ).includes( 'very clear' ), 'Edit a review to fix wording' );
	await page.locator( '.st-review', { hasText: 'Mia ' + tag } ).locator( 'button:has-text("Approve")' ).click();
	ok( await waitToast( page, /Approved\. The review now shows on the website/ ) && 'publish' === wp( `echo get_post_status( ${ revId } );` ), 'Approve: the review is published' );
	const site = await page.request.get( wp( `echo get_permalink( amk_page_id( 'testimonials' ) );` ) );
	ok( ( await site.text() ).includes( revText.replace( 'clear', 'very clear' ).slice( 0, 30 ) ), '… and it appears on the website\'s Reviews page' );
	await shot( page, 'desktop-1440-reviews' );

	// Subscribers: search, remove + undo, download.
	await page.goto( STUDIO + '#/messages/subscribers' );
	await page.waitForSelector( '.st-subs, .st-empty' );
	await page.fill( '.st-search input', 'news-' + tag );
	await page.waitForFunction( () => 1 === document.querySelectorAll( '.st-subs li' ).length, null, { timeout: 10000 } ).catch( () => {} );
	ok( 1 === await page.locator( '.st-subs li' ).count(), 'Subscribers: search by email' );
	await shot( page, 'desktop-1440-subscribers' );
	await page.click( '.st-subs button:has-text("Remove")' );
	ok( await waitToast( page, /removed from the list/ ) && 'trash' === wp( `echo get_post_status( ${ subId } );` ), 'Remove a subscriber' );
	ok( await undoLast( page ) && 'private' === wp( `echo get_post_status( ${ subId } );` ), '… Undo' );
	const [ dl2 ] = await Promise.all( [ page.waitForEvent( 'download' ), page.click( 'button:has-text("Download list")' ) ] );
	ok( fs.readFileSync( await dl2.path(), 'utf8' ).includes( 'news-' + tag + '@example.test' ), 'Download the subscriber list (CSV)' );

	// Help for the new screens.
	await page.goto( STUDIO + '#/students' );
	await page.waitForSelector( '.st-plist' );
	await page.click( '.st-help-btn' );
	ok( /How to: Students/.test( await page.locator( '.st-help h2' ).innerText() ), 'The "?" on Students opens the Students guide' );
	ok( await closeHelp( page ), '… and Escape closes it' );
	const p2small = await smallTargets( page );
	ok( 0 === p2small.length, 'Students: every button and link is at least 44 px' + ( p2small.length ? ' (' + p2small.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );

	// Clean up phase 2 data.
	wp( `foreach ( array( ${ kid }, ${ par }, ${ newId || 0 }, ${ impId || 0 } ) as $u ) { if ( $u ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $u ); } } foreach ( array( ${ enqId }, ${ revId }, ${ subId } ) as $p ) { wp_delete_post( $p, true ); } $s = unserialize( base64_decode( '${ settingsBackup }' ), array( 'allowed_classes' => false ) ); update_option( AMK_Settings::OPTION, is_array( $s ) ? $s : array() ); $c = unserialize( base64_decode( '${ capsBackup }' ), array( 'allowed_classes' => false ) ); if ( is_array( $c ) ) { update_option( AMK_Caps::OPTION, $c ); } else { delete_option( AMK_Caps::OPTION ); }` );
	resetRate();

	/* ---------------- Quizzes, Classes & attendance, Announcements (2.2.0) ---------------- */
	console.log( '\nQuizzes, Classes & attendance, Announcements (2.2.0)' );
	resetRate();
	const t3 = Date.now().toString( 36 );
	const p3Pass = 'P3-test-pass-' + t3;
	const p3Settings = wp( `echo base64_encode( serialize( get_option( AMK_Settings::OPTION ) ) );` );
	wp( `delete_option( 'amk_test_mail_log' ); delete_option( AMK_Attendance::BREAKS ); $o = (array) get_option( AMK_Settings::OPTION, array() ); $o['term_start'] = ''; $o['term_end'] = ''; update_option( AMK_Settings::OPTION, $o );` );
	const mkUser = ( login, role, first ) => parseInt( wp( `echo (int) wp_insert_user( array( 'user_login' => '${ login }${ t3 }', 'user_email' => '${ login }-${ t3 }@example.test', 'user_pass' => '${ p3Pass }', 'first_name' => '${ first }', 'last_name' => 'P3${ t3 }', 'display_name' => '${ first } P3${ t3 }', 'role' => '${ role }' ) );` ), 10 );
	const kidA = mkUser( 'p3a', 'amk_student', 'Ava' );
	const kidB = mkUser( 'p3b', 'amk_student', 'Ben' );
	const parA = mkUser( 'p3p', 'amk_parent', 'Paula' );
	wp( `AMK_Students::enrol( ${ kidA }, '' ); AMK_Students::enrol( ${ kidB }, '' ); AMK_Access::link_parent( ${ parA }, ${ kidA } );` );
	const qCourse = parseInt( wp( `echo (int) wp_insert_post( array( 'post_type' => 'amk_course', 'post_status' => 'publish', 'post_title' => 'P3 quiz course ${ t3 }', 'meta_input' => array( '_amk_access' => 'students' ) ) );` ), 10 );
	const qLesson = parseInt( wp( `echo (int) wp_insert_post( array( 'post_type' => 'amk_lesson', 'post_status' => 'publish', 'post_title' => 'P3 quiz lesson ${ t3 }', 'meta_input' => array( '_amk_course_id' => ${ qCourse } ) ) );` ), 10 );
	ok( kidA > 0 && kidB > 0 && parA > 0 && qCourse > 0 && qLesson > 0, 'Test data: two students, a parent of the first, a course with a lesson' );
	const p3Mail = ( email ) => 'yes' === wp( `foreach ( (array) get_option( 'amk_test_mail_log', array() ) as $m ) { if ( false !== strpos( is_array( $m['to'] ) ? implode( ',', $m['to'] ) : (string) $m['to'], '${ email }' ) ) { echo 'yes'; return; } } echo 'no';` );

	// Quiz: written in Studio.
	await page.goto( STUDIO + '#/courses/' + qCourse + '/lesson/' + qLesson );
	await page.waitForSelector( '.st-editor .st-steps' );
	await openStep( page, 'Quiz' );
	ok( /No quiz on this lesson yet/.test( await page.locator( '.st-editor' ).innerText() ), 'Quiz step: "No quiz on this lesson yet"' );
	for ( const [ i, q, a, b ] of [ [ 0, 'Which word is a verb?', 'run', 'blue' ], [ 1, 'Which is a simile?', 'as brave as a lion', 'the lion roared' ] ] ) {
		await page.click( 'button:has-text("+ Add a question")' );
		const li = page.locator( '.st-quizq' ).nth( i );
		await li.locator( 'textarea' ).first().fill( q );
		await li.locator( '.st-quiza input.st-input' ).nth( 0 ).fill( a );
		if ( 0 === i ) {
			ok( /fill in every answer/i.test( await li.innerText() ), 'Quiz step: an empty answer is flagged as you type' );
		}
		await li.locator( '.st-quiza input.st-input' ).nth( 1 ).fill( b );
		if ( 0 === i ) {
			const flagged = await li.locator( 'text=/choose the correct answer/i' ).waitFor( { timeout: 3000 } ).then( () => true ).catch( () => false );
			ok( flagged, 'Quiz step: a question without a correct answer is flagged' + ( flagged ? '' : ' (shows: ' + ( await li.innerText().catch( () => '' ) ).replace( /\s+/g, ' ' ).slice( 0, 300 ) + ' | quiz step text: ' + ( await page.locator( '.st-editor' ).innerText().catch( () => '' ) ).replace( /\s+/g, ' ' ).slice( 0, 300 ) + ')' ) );
		}
		await li.locator( 'input[type=radio]' ).nth( 0 ).check();
		await li.locator( 'textarea' ).nth( 1 ).fill( 'Explanation ' + ( i + 1 ) + ' ' + t3 );
	}
	await lab( page, 'Tries' ).fill( '2' );
	await page.locator( '.st-toggle', { hasText: 'Must pass to complete' } ).click();
	const qSaved = await saved( page );
	ok( qSaved, 'Quiz step: saves by itself ("All changes saved")' + ( qSaved ? '' : ' (shows: ' + await page.locator( '.st-savestate' ).innerText().catch( () => '' ) + ')' ) );
	await page.waitForTimeout( 600 );
	await saved( page );
	ok( '2|2|1' === wp( `$z = AMK_Quiz::get( ${ qLesson } ); echo count( $z['questions'] ) . '|' . $z['tries'] . '|' . (int) $z['must_pass'];` ), '… server: 2 questions, 2 tries, must pass to complete' );
	await shot( page, 'desktop-1440-lesson-quiz' );

	// Quiz: the student fails, then passes → the lesson is complete.
	const qctx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const qp = await login( qctx, 'p3a' + t3, p3Pass, false );
	const qerrs = [];
	qp.on( 'pageerror', ( e ) => qerrs.push( e.message ) );
	const lessonUrl = wp( `echo get_permalink( ${ qLesson } );` );
	await qp.goto( lessonUrl + ( lessonUrl.includes( '?' ) ? '&' : '?' ) + 'tab=quiz#amk-lesson-tabs' );
	await qp.waitForSelector( '[data-amk-quiz] form', { timeout: 15000 } );
	const qhtml = await qp.content();
	ok( ! qhtml.includes( 'Explanation 1 ' + t3 ) && ! /data-correct/.test( qhtml ), 'Lesson page: the quiz shows, without the answers or explanations in the page' );
	ok( /Pass this quiz to complete the lesson/.test( await qp.locator( '[data-amk-quiz]' ).innerText() ), 'Lesson page: "Pass this quiz to complete the lesson."' );
	await qp.locator( '.amk-quiz__a', { hasText: /^run$/ } ).click();
	await qp.locator( '.amk-quiz__form button[type=submit]' ).click();
	ok( /Please answer question 2/.test( await qp.locator( '[data-amk-quiz-status]' ).innerText() ), 'Submitting with a question unanswered: "Please answer question 2."' );
	await qp.locator( '.amk-quiz__a', { hasText: 'the lion roared' } ).click();
	await qp.locator( '.amk-quiz__form button[type=submit]' ).click();
	await qp.waitForFunction( () => /%/.test( document.querySelector( '[data-amk-quiz-status]' ).textContent ), null, { timeout: 10000 } ).catch( () => {} );
	const failText = await qp.locator( '[data-amk-quiz-status]' ).innerText();
	ok( /50%/.test( failText ) && /1 try left/.test( await qp.locator( '[data-amk-quiz]' ).innerText() ), 'Fail: 50%, "1 try left" (' + failText.replace( /\s+/g, ' ' ).slice( 0, 80 ) + ')' );
	ok( ! await qp.locator( '[data-amk-q-explain]:not([hidden])' ).count(), '… the correct answers and explanations stay hidden' );
	ok( 'no' === wp( `echo in_array( ${ qLesson }, AMK_LMS::completed( ${ kidA }, ${ qCourse } ), true ) ? 'yes' : 'no';` ), '… server: the lesson is not complete' );
	await shot( qp, 'site-1440-quiz-failed' );
	await qp.locator( '.amk-quiz__a', { hasText: 'as brave as a lion' } ).click();
	await qp.locator( '.amk-quiz__form button[type=submit]' ).click();
	await qp.waitForFunction( () => /100%/.test( document.querySelector( '[data-amk-quiz-status]' ).textContent ), null, { timeout: 10000 } ).catch( () => {} );
	ok( /100%/.test( await qp.locator( '[data-amk-quiz-status]' ).innerText() ) && await qp.locator( '[data-amk-q-explain]:not([hidden])' ).count() === 2, 'Pass: 100%, and the explanations now show' );
	ok( 'yes' === wp( `echo in_array( ${ qLesson }, AMK_LMS::completed( ${ kidA }, ${ qCourse } ), true ) ? 'yes' : 'no';` ), '… server: passing completed the lesson' );
	await shot( qp, 'site-1440-quiz-passed' );
	ok( 0 === qerrs.length, 'Lesson page: no JavaScript errors' + ( qerrs.length ? ': ' + qerrs.slice( 0, 2 ).join( ' | ' ) : '' ) );

	// Classes: a new group in Studio, a student added, the register taken.
	const regDate = wp( `echo wp_date( 'Y-m-d', time() - 2 * DAY_IN_SECONDS );` );
	const regDay = wp( `echo strtolower( wp_date( 'l', time() - 2 * DAY_IN_SECONDS ) );` );
	await page.goto( BASE + '/wp-admin/edit.php?post_type=amk_class_group' );
	await page.waitForSelector( '.st-gcards, .st-page .st-empty', { timeout: 15000 } ).catch( () => {} );
	ok( /#\/classes$/.test( page.url() ), 'The classic Class groups list opens Studio Classes' );
	await page.goto( STUDIO + '#/classes/groups/new' );
	await page.waitForSelector( 'h2:has-text("New class group")' );
	await page.click( 'button:has-text("Add class group")' );
	ok( /Give the class a name|class a name/i.test( await page.locator( '.st-field__error' ).first().innerText().catch( () => '' ) ), 'New group: saving with nothing filled in shows what is missing' );
	await lab( page, 'Class name' ).fill( 'P3 Group ' + t3 );
	await lab( page, 'Day' ).selectOption( regDay );
	await lab( page, 'Start time' ).fill( '17:00' );
	await lab( page, 'End time' ).fill( '16:00' );
	ok( /after the start time/.test( await page.locator( '.st-field', { hasText: 'End time' } ).innerText() ), 'New group: an end time before the start time is flagged as you type' );
	await lab( page, 'End time' ).fill( '18:00' );
	await lab( page, 'Places in total' ).fill( '6' );
	await lab( page, 'Google Meet link' ).fill( 'http://meet.google.com/abc' );
	ok( /starts with https/.test( await page.locator( '.st-field', { hasText: 'Google Meet link' } ).innerText() ), 'New group: a Meet link without https is flagged' );
	await lab( page, 'Google Meet link' ).fill( 'https://meet.google.com/abc-defg-hij' );
	await page.click( 'button:has-text("Add class group")' );
	await page.waitForURL( /#\/classes\/groups\/\d+$/, { timeout: 10000 } ).catch( () => {} );
	const gid = parseInt( ( page.url().match( /groups\/(\d+)$/ ) || [ 0, 0 ] )[ 1 ], 10 );
	ok( gid > 0 && regDay === wp( `echo get_post_meta( ${ gid }, '_amk_day', true );` ), 'New group saved and opened (' + regDay + ', 5–6 pm)' );
	await lab( page, 'Find a student' ).fill( 'P3' + t3 );
	await page.waitForSelector( `button[aria-label="Add Ava P3${ t3 }"]`, { timeout: 10000 } );
	await page.click( `button[aria-label="Add Ava P3${ t3 }"]` );
	await page.waitForSelector( `button[aria-label="Take Ava P3${ t3 } out of this group"]`, { timeout: 10000 } );
	await closeToasts( page );
	ok( 'yes' === wp( `echo in_array( ${ gid }, AMK_Access::groups_of( ${ kidA } ), true ) ? 'yes' : 'no';` ), 'Add a student to the group' );
	await shot( page, 'desktop-1440-group-editor' );
	await page.goto( STUDIO + '#/classes/register/' + gid + '/' + regDate );
	await page.waitForSelector( '.st-reglist .st-regrow', { timeout: 10000 } );
	ok( /Not taken yet/.test( await page.locator( '.st-regwrap' ).innerText() ), 'Register: "Not taken yet"' );
	await page.locator( '.st-regrow', { hasText: 'Ava' } ).locator( '.st-mark--late' ).click();
	await page.locator( '.st-regrow', { hasText: 'Ava' } ).locator( 'input[type=text]' ).fill( 'Bus was late ' + t3 );
	await page.click( 'button:has-text("Save register")' );
	ok( await waitToast( page, /Register saved/ ), 'Save register: a message with Undo' );
	ok( 'late' === wp( `$m = AMK_Attendance::marks( ${ gid }, '${ regDate }' ); echo isset( $m[ ${ kidA } ] ) ? $m[ ${ kidA } ]['status'] : '';` ), '… server: Ava is marked Late' );
	await closeToasts( page );
	await page.locator( '.st-reglist' ).scrollIntoViewIfNeeded();
	await shot( page, 'desktop-1440-register' );
	const pctx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const pp3 = await login( pctx, 'p3p' + t3, p3Pass, false );
	// 2.5.0: the parent Hub shows the register in its Attendance section.
	await pp3.goto( BASE + '/dashboard/?view=attendance' );
	await pp3.waitForSelector( '.amk-patt2', { timeout: 15000 } ).catch( () => {} );
	const patt = ( await pp3.locator( '[data-amk-stat="attendance"]' ).innerText().catch( () => '' ) ) + '\n' + ( await pp3.locator( '.amk-patt2' ).innerText().catch( () => '' ) );
	ok( /Late/.test( patt ) && patt.includes( 'Bus was late ' + t3 ) && /100%/.test( patt ), 'The parent sees it on their dashboard (Attendance): Late, the note, attendance 100%' );
	await pp3.locator( '.amk-patt' ).scrollIntoViewIfNeeded().catch( () => {} );
	await shot( pp3, 'site-1440-parent-attendance' );
	await pctx.close();
	await page.goto( STUDIO + '#/students/' + kidA + '/progress' );
	await page.waitForSelector( '.st-psum', { timeout: 10000 } ).catch( () => {} );
	const psum = await page.locator( '.st-psum' ).innerText().catch( () => '' );
	ok( /attendance/i.test( psum ) && /100%/.test( psum ) && /quizzes/i.test( psum ) && /1 \/ 1/.test( psum ), 'Studio Students → Progress: attendance 100% and quizzes 1 / 1' );
	await closeToasts( page );
	await shot( page, 'desktop-1440-student-progress-quiz-attendance' );

	// Masterclasses, term dates, timetable.
	await page.goto( STUDIO + '#/classes/masterclasses/new' );
	await page.waitForSelector( 'h2:has-text("New masterclass")' );
	await lab( page, 'Title' ).fill( 'P3 Masterclass ' + t3 );
	await lab( page, 'Date' ).fill( '2020-01-01' );
	ok( /still to come/.test( await page.locator( '.st-field', { hasText: 'Date' } ).first().innerText() ), 'Masterclass: a date in the past is flagged' );
	await lab( page, 'Date' ).fill( wp( `echo wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS );` ) );
	await lab( page, 'Start time' ).fill( '10:00' );
	await lab( page, 'Price (£)' ).fill( 'ten' );
	ok( /price in pounds/.test( await page.locator( '.st-field', { hasText: 'Price' } ).innerText() ), 'Masterclass: a price that is not a number is flagged' );
	await lab( page, 'Price (£)' ).fill( '12.50' );
	await page.locator( '.st-toggle', { hasText: 'Show on the website' } ).click();
	await page.click( 'button:has-text("Add masterclass")' );
	await page.waitForURL( /#\/classes\/masterclasses\/\d+$/, { timeout: 10000 } ).catch( () => {} );
	const mcId = parseInt( ( page.url().match( /masterclasses\/(\d+)$/ ) || [ 0, 0 ] )[ 1 ], 10 );
	ok( mcId > 0 && 'draft' === wp( `echo get_post_status( ${ mcId } );` ), 'Masterclass added (hidden while it is got ready)' );
	await shot( page, 'desktop-1440-masterclass' );
	await page.goto( STUDIO + '#/classes/masterclasses' );
	await page.waitForSelector( '.st-mclist, .st-page .st-empty' );
	await shot( page, 'desktop-1440-masterclasses' );
	await page.goto( STUDIO + '#/classes/term' );
	await page.waitForSelector( 'h2:has-text("Term dates")' );
	await page.click( 'button:has-text("Add a holiday")' );
	await page.locator( '.st-break input[type=date]' ).first().fill( wp( `echo wp_date( 'Y-m-d', time() + 60 * DAY_IN_SECONDS );` ) );
	await page.click( 'button:has-text("Save term dates")' );
	ok( /Give this holiday a name/.test( await page.locator( 'form' ).innerText() ), 'Term dates: a holiday without a name is flagged' );
	await page.locator( '.st-break button' ).click();
	await shot( page, 'desktop-1440-term' );
	await page.goto( STUDIO + '#/classes/timetable' );
	await page.waitForSelector( '.st-ttable, .st-page .st-empty' );
	ok( ( await page.locator( '.st-page' ).innerText() ).includes( 'P3 Group ' + t3 ), 'Timetable preview lists the new group' );
	await shot( page, 'desktop-1440-timetable' );
	await page.goto( STUDIO + '#/classes' );
	await page.waitForSelector( '.st-gcards' );
	await shot( page, 'desktop-1440-classes' );

	// Announcements: to one class group → only that group.
	resetRate();
	wp( `delete_option( 'amk_test_mail_log' );` );
	await page.goto( STUDIO + '#/announcements' );
	await page.waitForSelector( 'form[aria-label="Write an announcement"]' );
	await page.click( 'button:has-text("Send announcement")' );
	ok( /subject/i.test( await page.locator( '.st-field__error' ).first().innerText().catch( () => '' ) ), 'Announcement: sending an empty form says what is missing' );
	await lab( page, 'Subject' ).fill( 'P3 news ' + t3 );
	await lab( page, 'Message' ).fill( 'Bring your poetry anthology on Monday.' );
	await page.click( '.st-choice:has-text("A class group")' );
	await lab( page, 'Class group' ).selectOption( String( gid ) );
	await page.waitForFunction( () => /goes to 1 person/.test( document.querySelector( 'form[aria-label="Write an announcement"]' ).textContent ), null, { timeout: 10000 } ).catch( () => {} );
	ok( /goes to 1 person/.test( await page.locator( 'form[aria-label="Write an announcement"]' ).innerText() ), 'Announcement: the live count says "goes to 1 person"' );
	await shot( page, 'desktop-1440-announcement-write' );
	await page.click( 'button:has-text("Send announcement")' );
	await page.click( '[role=alertdialog] button:has-text("Send now")' );
	ok( await waitToast( page, /Sent to 1 person/ ), 'Send: "Sent to 1 person"' );
	ok( p3Mail( 'p3a-' + t3 + '@example.test' ) && ! p3Mail( 'p3b-' + t3 + '@example.test' ) && ! p3Mail( 'p3p-' + t3 + '@example.test' ), '… only the group member was emailed (not the other student, not the parent)' );
	await page.waitForSelector( '.st-annrow' );
	await closeToasts( page );
	await page.locator( '.st-annlist' ).scrollIntoViewIfNeeded();
	await shot( page, 'desktop-1440-announcements' );
	for ( const [ who, sees ] of [ [ 'p3a', true ], [ 'p3b', false ] ] ) {
		const c = await browser.newContext();
		const sp3 = await login( c, who + t3, p3Pass, false );
		await sp3.goto( BASE + '/dashboard/' );
		await sp3.waitForSelector( '.amk-dash, .amk-hub, main', { timeout: 15000 } ).catch( () => {} );
		const has = ( await sp3.content() ).includes( 'P3 news ' + t3 );
		ok( has === sees, ( sees ? 'The group member sees the announcement on their dashboard' : 'A student outside the group does not see it' ) );
		if ( sees ) {
			await sp3.locator( '.amk-ann' ).scrollIntoViewIfNeeded().catch( () => {} );
			await shot( sp3, 'site-1440-student-announcement' );
		}
		await c.close();
	}
	await qctx.close();

	// Help for the new screens.
	for ( const [ hash, re ] of [ [ 'classes', /How to: Classes & attendance/ ], [ 'classes/register/' + gid, /How to: Take the register/ ], [ 'announcements', /How to: Announcements/ ] ] ) {
		await page.goto( STUDIO + '#/' + hash );
		await page.waitForSelector( '.st-help-btn' );
		await page.waitForTimeout( 300 );
		await page.click( '.st-help-btn' );
		ok( re.test( await page.locator( '.st-help h2' ).innerText() ), 'The "?" on ' + hash.replace( /\/\d+$/, '' ) + ' opens its guide (' + await page.locator( '.st-help h2' ).innerText() + ')' );
		await closeHelp( page );
	}
	await page.goto( STUDIO + '#/classes/register/' + gid + '/' + regDate );
	await page.waitForSelector( '.st-reglist' );
	const p3small = await smallTargets( page );
	ok( 0 === p3small.length, 'Register: every button and link is at least 44 px' + ( p3small.length ? ' (' + p3small.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );
	const p3cleanup = `require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( array( ${ kidA }, ${ kidB }, ${ parA } ) as $u ) { wp_delete_user( $u ); } foreach ( array( ${ qLesson }, ${ qCourse }, ${ gid || 0 }, ${ mcId || 0 } ) as $p ) { if ( $p ) { $pid = (int) get_post_meta( $p, '_amk_product_id', true ); wp_delete_post( $p, true ); if ( $pid ) { wp_delete_post( $pid, true ); } } } foreach ( get_posts( array( 'post_type' => AMK_Announcements::PT, 'post_status' => 'any', 'numberposts' => -1, 's' => '${ t3 }', 'fields' => 'ids' ) ) as $p ) { wp_delete_post( $p, true ); } delete_option( AMK_Attendance::BREAKS ); $s = unserialize( base64_decode( '${ p3Settings }' ), array( 'allowed_classes' => false ) ); update_option( AMK_Settings::OPTION, is_array( $s ) ? $s : array() );`;
	/* ---------------- Resources, Orders & payments (2.3.0) ---------------- */
	console.log( '\nResources, Orders & payments (2.3.0)' );
	resetRate();
	const t4 = Date.now().toString( 36 );
	const r4Title = 'P4 Browser Pack ' + t4;
	const p4Dir = fs.mkdtempSync( path.join( os.tmpdir(), 'amk-st4-' ) );
	const cover = path.join( p4Dir, 'cover.png' );
	fs.writeFileSync( cover, Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64' ) );
	const notes = path.join( p4Dir, 'notes.txt' );
	fs.writeFileSync( notes, 'Not a PDF' );
	const p4Backup = wp( `echo base64_encode( serialize( get_option( 'woocommerce_cheque_settings', false ) ) );` );
	const p4Wps = 'wps' === wp( `echo AMK_Subscriptions::driver()->id();` );
	let r4Id = 0;
	let p4Order = 0;
	let p4Coupon = 0;
	let p4Sub = [ 0, 0, 0 ];

	// Upload wizard → WooCommerce product.
	await page.goto( STUDIO + '#/resources' );
	await page.waitForSelector( '.st-rgrid, .st-page .st-empty' );
	await shot( page, 'desktop-1440-resources' );
	await page.locator( 'a.st-btn:has-text("Upload a resource")' ).first().click();
	await page.waitForSelector( '.st-wizard' );
	await page.click( 'button:has-text("Next →")' );
	ok( /title/i.test( await page.locator( '.st-field__error' ).first().innerText().catch( () => '' ) ), 'Upload wizard: asks for a title first' );
	await lab( page, 'Title' ).fill( r4Title );
	await lab( page, 'Short description' ).fill( 'Ten model answers with examiner notes.' );
	await page.click( 'button:has-text("Next →")' );
	await page.click( '.st-choice:has-text("Literature Paper 2")' );
	await page.click( 'button:has-text("Next →")' );
	await page.click( '.st-choice:has-text("Premium")' );
	await lab( page, 'Price (£)' ).fill( '2.75' );
	await page.click( 'button:has-text("Next →")' );
	await page.setInputFiles( '.st-wizard input[type=file]', notes );
	ok( /Choose a PDF/.test( await page.locator( '.st-field__error' ).first().innerText().catch( () => '' ) ), 'Upload wizard: a text file is refused ("Choose a PDF file")' );
	await page.setInputFiles( '.st-wizard input[type=file]', pdf() );
	await page.click( 'button:has-text("Next →")' );
	await page.setInputFiles( '.st-wizard input[type=file]', cover );
	await page.waitForSelector( '.st-rcover img' );
	await shot( page, 'desktop-1440-resource-wizard' );
	await page.click( 'button:has-text("Next →")' );
	ok( /Literature Paper 2/.test( await page.locator( '.st-summary' ).innerText().catch( () => '' ) ) && /£2\.75/.test( await page.locator( '.st-summary' ).innerText().catch( () => '' ) ), 'Upload wizard: the last step sums it up (category, £2.75)' );
	await shot( page, 'desktop-1440-resource-wizard-publish' );
	await page.click( '.st-wizard button.st-btn--gold' );
	await page.waitForSelector( '.st-reditor', { timeout: 30000 } ).catch( () => {} );
	r4Id = parseInt( ( page.url().match( /#\/resources\/(\d+)/ ) || [ 0, 0 ] )[ 1 ], 10 );
	ok( r4Id > 0 && await waitToast( page, /is on the website/ ), 'Upload wizard: publishes and opens the new resource' );
	ok( 'yes' === wp( `$p = wc_get_product( ${ r4Id } ); echo $p && 'publish' === $p->get_status() && $p->is_purchasable() && $p->is_downloadable() && '2.75' === $p->get_price() && has_term( 'literature-paper-2', 'product_cat', ${ r4Id } ) && $p->get_image_id() ? 'yes' : 'no';` ), '… server: a published, purchasable, downloadable WooCommerce product at £2.75 in Literature Paper 2, with its cover' );
	await closeToasts( page );
	await lab( page, 'Downloads per buyer' ).fill( '5' );
	await page.click( 'button:has-text("Save changes")' );
	ok( await waitToast( page, /^Resource saved/ ) && '5' === wp( `echo wc_get_product( ${ r4Id } )->get_download_limit();` ), 'Resource editor: download limit saved (5 per buyer)' );
	await closeToasts( page );
	await shot( page, 'desktop-1440-resource-editor' );
	const r4small = await smallTargets( page );
	ok( 0 === r4small.length, 'Resource editor: every button and link is at least 44 px' + ( r4small.length ? ' (' + r4small.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );
	await page.click( 'button:has-text("Delete resource")' );
	await page.click( '[role=alertdialog] button.st-btn--danger' );
	ok( await waitToast( page, /deleted\./ ) && 'trash' === wp( `echo get_post_status( ${ r4Id } );` ), 'Delete resource: asks first, then it goes to the bin' );
	ok( await undoLast( page ) && 'publish' === wp( `echo get_post_status( ${ r4Id } );` ), 'Undo: the resource is back on the website' );
	await page.goto( STUDIO + '#/resources' );
	await page.waitForSelector( '.st-rcard' );
	ok( await page.locator( '.st-rcard', { hasText: r4Title } ).count() === 1, 'Resources grid lists it' );

	// A student finds it on the website and puts it in the basket (an empty basket to start with).
	wp( `global $wpdb; $u = get_user_by( 'login', '${ ENV.AMK_STUDENT_USER }' ); if ( $u ) { delete_user_meta( $u->ID, '_woocommerce_persistent_cart_' . get_current_blog_id() ); $wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => (string) $u->ID ) ); }` );
	const bctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const bp = await login( bctx, ENV.AMK_STUDENT_USER, ENV.AMK_STUDENT_PASS, false );
	const resPage = wp( `echo amk_page_url( 'resources' );` );
	const cartUrl = wp( 'echo wc_get_cart_url();' );
	await bp.goto( resPage );
	ok( ( await bp.content() ).includes( r4Title ), 'The new resource is on the website\'s Resources page' );
	await bp.goto( BASE + '/?add-to-cart=' + r4Id );
	await bp.goto( cartUrl );
	ok( /£2\.75/.test( await bp.locator( '.order-total' ).innerText().catch( () => '' ) ) && ( await bp.content() ).includes( r4Title ), 'Basket: the resource can be bought (£2.75)' );

	// Discount code made in Studio.
	await page.goto( STUDIO + '#/orders/coupons' );
	await page.waitForSelector( '.st-codes, .st-page .st-empty' );
	await page.click( 'button:has-text("New discount code")' );
	await lab( page, 'Code' ).fill( 'p4b' + t4 );
	const code = ( 'p4b' + t4 ).toUpperCase();
	ok( code === await lab( page, 'Code' ).inputValue(), 'Discount code: typed in capitals' );
	await lab( page, 'Percentage off (%)' ).fill( '20' );
	await page.locator( '.st-check', { hasText: r4Title } ).locator( 'input' ).check();
	await shot( page, 'desktop-1440-coupon-form' );
	const csmall = await smallTargets( page );
	ok( 0 === csmall.length, 'Discount code form: every button and link is at least 44 px' + ( csmall.length ? ' (' + csmall.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );
	await page.click( 'button:has-text("Create code")' );
	ok( await waitToast( page, /is ready to use at checkout/ ), 'Discount code: created ("ready to use at checkout")' );
	p4Coupon = parseInt( wp( `echo wc_get_coupon_id_by_code( '${ code }' );` ), 10 );
	ok( p4Coupon > 0 && 'percent|20|' + r4Id === wp( `$c = new WC_Coupon( ${ p4Coupon } ); echo $c->get_discount_type() . '|' . (float) $c->get_amount() . '|' . implode( ',', $c->get_product_ids() );` ), '… server: a WooCommerce coupon, 20% off this resource only' );
	await closeToasts( page );
	await shot( page, 'desktop-1440-coupons' );

	// It works at checkout (paid by cheque on the test site).
	await bp.goto( cartUrl );
	await bp.fill( '#coupon_code', code.toLowerCase() );
	await bp.click( 'button[name=apply_coupon]' );
	await bp.waitForFunction( () => /£2\.20/.test( ( document.querySelector( '.order-total' ) || {} ).textContent || '' ), null, { timeout: 15000 } ).catch( () => {} );
	ok( /£2\.20/.test( await bp.locator( '.order-total' ).innerText().catch( () => '' ) ), 'Basket: the code takes 20% off (£2.75 → £2.20)' );
	wp( `$c = (array) get_option( 'woocommerce_cheque_settings', array() ); $c['enabled'] = 'yes'; update_option( 'woocommerce_cheque_settings', $c ); update_option( 'amk_test_offline_payments', 1 );` );
	await bp.goto( wp( 'echo wc_get_checkout_url();' ) );
	await bp.waitForSelector( '#billing_first_name' );
	await bp.fill( '#billing_first_name', 'Sam' );
	await bp.fill( '#billing_last_name', 'Checkout' + t4 );
	if ( await bp.locator( '#billing_postcode' ).count() ) {
		await bp.fill( '#billing_postcode', 'SW1A 1AA' );
	}
	await bp.waitForFunction( () => /£2\.20/.test( ( document.querySelector( '.order-total' ) || {} ).textContent || '' ), null, { timeout: 15000 } ).catch( () => {} );
	ok( /£2\.20/.test( await bp.locator( '.order-total' ).innerText().catch( () => '' ) ), 'Checkout: total £2.20 with the code' );
	await bp.waitForSelector( '#payment_method_cheque', { state: 'attached', timeout: 15000 } ).catch( () => {} );
	if ( await bp.locator( '#payment_method_cheque' ).isVisible() ) {
		await bp.check( '#payment_method_cheque' );
	}
	if ( await bp.locator( '#terms' ).count() ) {
		await bp.check( '#terms' );
	}
	await Promise.all( [ bp.waitForURL( /order-received/, { timeout: 30000 } ).catch( () => {} ), bp.click( '#place_order' ) ] );
	p4Order = parseInt( ( bp.url().match( /order-received\/(\d+)/ ) || [ 0, 0 ] )[ 1 ], 10 );
	ok( p4Order > 0 && '2.20|' + code.toLowerCase() === wp( `$o = wc_get_order( ${ p4Order } ); echo $o ? wc_format_decimal( $o->get_total(), 2 ) . '|' . implode( ',', $o->get_coupon_codes() ) : '';` ), 'Checkout: order placed for £2.20 with the code used' );
	await bctx.close();
	wp( `update_option( 'amk_test_offline_payments', 0 ); $o = wc_get_order( ${ p4Order } ); if ( $o ) { $o->payment_complete(); }` );

	// The order in Studio: receipt, note, part refund, full refund.
	resetRate();
	wp( `delete_option( 'amk_test_mail_log' );` );
	await page.goto( STUDIO + '#/orders' );
	await page.waitForSelector( '.st-olist' );
	await shot( page, 'desktop-1440-orders' );
	await page.locator( '.st-orow', { hasText: '#' + p4Order } ).first().click();
	await page.waitForSelector( '.st-odetail' );
	ok( ( await page.locator( '.st-odetail' ).innerText() ).includes( r4Title ) && /£2\.20/.test( await page.locator( '.st-otable' ).innerText() ), 'Order detail: shows the item and the £2.20 total' );
	await page.click( 'button:has-text("Resend receipt")' );
	ok( await waitToast( page, /^Receipt emailed to/ ) && 'yes' === wp( `foreach ( (array) get_option( 'amk_test_mail_log', array() ) as $m ) { if ( false !== strpos( implode( ',', (array) $m['to'] ), '@' ) && false !== strpos( $m['subject'], '${ p4Order }' ) ) { echo 'yes'; return; } } echo 'no';` ), 'Resend receipt: the order email is sent again' );
	await lab( page, 'Add a private note' ).fill( 'Checked the cheque ' + t4 );
	await page.click( 'button:has-text("Add note")' );
	ok( await waitToast( page, /^Note added/ ) && ( await page.locator( '.st-notes' ).innerText() ).includes( 'Checked the cheque ' + t4 ), 'Private note: added and listed' );
	await closeToasts( page );
	await page.click( '.st-choice:has-text("Part refund")' );
	await lab( page, 'Amount (£)' ).fill( '5' );
	await page.click( 'section[aria-label="Refund"] button.st-btn--danger' );
	ok( /up to £2\.20/i.test( await page.locator( 'section[aria-label="Refund"] .st-field__error' ).first().innerText().catch( () => '' ) ), 'Part refund: more than was paid is refused before anything is sent' );
	await lab( page, 'Amount (£)' ).fill( '1' );
	await lab( page, 'Reason' ).fill( 'Wrong paper' );
	await page.click( 'section[aria-label="Refund"] button.st-btn--danger' );
	await page.waitForSelector( '[role=alertdialog]' );
	ok( /Refund £1 to/.test( await page.locator( '[role=alertdialog]' ).innerText() ) && /can't be undone/.test( await page.locator( '[role=alertdialog]' ).innerText() ), 'Refund: asks first (it can\'t be undone)' );
	await shot( page, 'desktop-1440-confirm-refund' );
	await page.click( '[role=alertdialog] button:has-text("Refund £1")' );
	ok( await waitToast( page, /Refund of £1 recorded/ ) && '1.00|completed' === wp( `$o = wc_get_order( ${ p4Order } ); echo wc_format_decimal( $o->get_total_refunded(), 2 ) . '|' . $o->get_status();` ), 'Part refund of £1: recorded through WooCommerce (cheque: the money is sent back by hand)' );
	await page.waitForSelector( 'section[aria-label="Refunds"]' );
	ok( /Part refunded/.test( await page.locator( '.st-ohead' ).innerText().catch( () => '' ) ) && /Wrong paper/.test( await page.locator( 'section[aria-label="Refunds"]' ).innerText() ), '… the order shows "Part refunded" and the refund with its reason' );
	await closeToasts( page );
	await page.evaluate( () => document.querySelector( '.st-ohead' ).scrollIntoView( { block: 'start' } ) );
	await shot( page, 'desktop-1440-order' );
	const osmall = await smallTargets( page );
	ok( 0 === osmall.length, 'Order detail: every button and link is at least 44 px' + ( osmall.length ? ' (' + osmall.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );
	await page.click( '.st-choice:has-text("Full refund")' );
	await page.click( 'section[aria-label="Refund"] button.st-btn--danger' );
	await page.click( '[role=alertdialog] button:has-text("Refund £1.20")' );
	ok( await waitToast( page, /Refund of £1\.20 recorded/ ) && 'refunded' === wp( `echo wc_get_order( ${ p4Order } )->get_status();` ), 'Full refund of the rest (£1.20): the order is Refunded' );
	ok( /refunded in full/.test( await page.locator( '.st-odetail' ).innerText() ), '… and Studio says it has been refunded in full' );

	// Failed membership payment → reminder.
	if ( p4Wps ) {
		p4Sub = wp( `$u = wp_insert_user( array( 'user_login' => 'p4mem${ t4 }', 'user_email' => 'p4mem${ t4 }@example.test', 'user_pass' => wp_generate_password( 16 ), 'role' => 'amk_free', 'first_name' => 'Mo', 'last_name' => 'Member' ) ); $mp = AMK_Subscriptions::membership_product_id(); $s = new WPS_Subscription(); $s->set_customer_id( $u ); $s->save(); $sid = $s->get_id(); foreach ( array( 'wps_customer_id' => $u, 'product_id' => $mp, 'product_name' => get_the_title( $mp ), 'wps_subscription_status' => 'on-hold', 'wps_recurring_total' => wc_get_product( $mp )->get_regular_price(), 'wps_sfw_subscription_number' => 1, 'wps_sfw_subscription_interval' => 'month', 'wps_schedule_start' => time() - 40 * DAY_IN_SECONDS, 'wps_next_payment_date' => time() + 20 * DAY_IN_SECONDS ) as $k => $v ) { wps_sfw_update_meta_data( $sid, $k, $v ); } $o = wc_create_order( array( 'customer_id' => $u ) ); $o->add_product( wc_get_product( $mp ), 1 ); $o->set_billing_first_name( 'Mo' ); $o->set_billing_email( 'p4mem${ t4 }@example.test' ); $o->calculate_totals(); $o->update_meta_data( 'wps_sfw_renewal_order', 'yes' ); $o->update_meta_data( 'wps_sfw_subscription', $sid ); $o->set_status( 'failed' ); $o->save(); wps_sfw_update_meta_data( $sid, 'wps_wsp_last_renewal_order_id', $o->get_id() ); echo $u . ',' . $sid . ',' . $o->get_id();` ).split( ',' ).map( Number );
		await page.goto( STUDIO + '#/home' );
		await page.waitForSelector( '.st-home__attention' );
		ok( await page.waitForSelector( '.st-attn a[href="#/orders/subscriptions/failed"]', { timeout: 10000 } ).then( () => true ).catch( () => false ) && /membership payment failed/.test( await page.locator( '.st-attn' ).innerText() ), 'Home: a "membership payment failed" item that opens Failed renewals' );
		await page.goto( STUDIO + '#/orders' );
		await page.waitForSelector( '.st-olist, .st-page .st-empty' );
		ok( await page.locator( 'a:has-text("Send payment reminders")' ).count() === 1, 'Orders: a banner about failed membership payments' );
		await page.click( 'a:has-text("Send payment reminders")' );
		await page.waitForSelector( '.st-srow' );
		const srow = page.locator( '.st-srow', { hasText: 'p4mem' + t4 } );
		ok( await srow.count() === 1 && /Failed renewal|failed/i.test( await srow.innerText() ), 'Subscriptions → Failed renewal lists the member' );
		ok( /tried again|not tried again|retr/i.test( await page.locator( '.st-page' ).innerText() ), 'Failed renewals say when (or whether) the payment is tried again' );
		wp( `delete_option( 'amk_test_mail_log' );` );
		await srow.locator( 'button:has-text("Send payment reminder")' ).click();
		ok( await waitToast( page, /^Payment reminder emailed to/ ) && mailTo( 'p4mem' + t4 + '@example.test' ), 'Send payment reminder: the member gets an email' );
		ok( '' !== wp( `echo wps_sfw_get_meta_data( ${ p4Sub[ 1 ] }, '_amk_reminded', true );` ), '… and Studio records when it was sent' );
		await closeToasts( page );
		await shot( page, 'desktop-1440-subscriptions' );
		// Plans: changing the price warns about existing members.
		await page.goto( STUDIO + '#/orders/plans' );
		await page.waitForSelector( '.st-plan' );
		const main = page.locator( 'form.st-plan' ).first();
		const oldPrice = await main.getByLabel( /^Price/ ).inputValue();
		await main.getByLabel( /^Price/ ).fill( String( parseFloat( oldPrice ) + 1 ) );
		await main.locator( 'button[type=submit]' ).click();
		await page.waitForSelector( '[role=alertdialog]' );
		ok( /already pay/.test( await page.locator( '[role=alertdialog]' ).innerText() ), 'Plans: changing the price warns that existing members keep their price' );
		await shot( page, 'desktop-1440-confirm-plan-price' );
		await page.click( '[role=alertdialog] button:has-text("Cancel")' );
		ok( parseFloat( oldPrice ) === parseFloat( wp( `echo wc_get_product( AMK_Subscriptions::membership_product_id() )->get_regular_price();` ) ), '… Cancel changes nothing' );
		await main.getByLabel( /^Price/ ).fill( oldPrice );
		await shot( page, 'desktop-1440-plans' );
	}
	await page.goto( STUDIO + '#/orders/payments' );
	await page.waitForSelector( '.st-pays' );
	ok( /Only the website administrator can connect/.test( await page.locator( '.st-page' ).innerText() ) && await page.locator( 'a:has-text("Connect Stripe")' ).count() === 0, 'Payments: the Site Manager sees the status, and is told the administrator connects accounts' );
	ok( await page.locator( 'a[href^="https://dashboard.stripe.com/"]' ).count() >= 1 && await page.locator( 'a[href^="https://www.paypal.com/"]' ).count() >= 1, 'Payments: payouts and fees link to the Stripe and PayPal dashboards' );
	await shot( page, 'desktop-1440-payments' );
	for ( const [ hash, re ] of [ [ 'resources', /Resources/ ], [ 'resources/new', /Upload a resource/ ], [ 'orders', /Orders/ ], [ 'orders/' + p4Order, /refunds, receipts and notes/ ], [ 'orders/coupons', /Discount codes/ ], [ 'orders/payments', /Payment connections/ ] ] ) {
		await page.goto( STUDIO + '#/' + hash );
		await page.waitForSelector( '.st-help-btn' );
		await page.waitForTimeout( 300 );
		await page.click( '.st-help-btn' );
		ok( re.test( await page.locator( '.st-help h2' ).innerText() ), 'The "?" on ' + hash.replace( /\/\d+$/, '' ) + ' opens its guide (' + await page.locator( '.st-help h2' ).innerText() + ')' );
		await closeHelp( page );
	}
	const p4cleanup = `foreach ( array( ${ p4Order }, ${ p4Sub[ 2 ] } ) as $i ) { $o = $i ? wc_get_order( $i ) : null; if ( $o ) { foreach ( $o->get_refunds() as $r ) { $r->delete( true ); } $o->delete( true ); } } if ( ${ p4Sub[ 1 ] } ) { $s = wc_get_order( ${ p4Sub[ 1 ] } ); if ( $s ) { $s->delete( true ); } } if ( ${ p4Sub[ 0 ] } ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ p4Sub[ 0 ] } ); } if ( ${ p4Coupon } ) { wp_delete_post( ${ p4Coupon }, true ); } if ( ${ r4Id } ) { $img = get_post_thumbnail_id( ${ r4Id } ); wp_delete_post( ${ r4Id }, true ); if ( $img ) { wp_delete_attachment( $img, true ); } } delete_option( 'amk_test_offline_payments' ); $b = unserialize( base64_decode( '${ p4Backup }' ), array( 'allowed_classes' => false ) ); if ( false === $b ) { delete_option( 'woocommerce_cheque_settings' ); } else { update_option( 'woocommerce_cheque_settings', $b ); }`;

	/* ---------------- Website content and Settings (2.4.0) ---------------- */
	console.log( '\nWebsite content and Settings (2.4.0)' );
	resetRate();
	const t5 = Date.now().toString( 36 );
	const p5Backup = wp( `echo base64_encode( serialize( array( get_option( 'amk_site_content', null ), get_option( AMK_Settings::OPTION, null ), get_option( AMK_Features::OPTION, null ), get_option( AMK_Legal::OPTION, null ) ) ) );` );
	const p5cleanup = `foreach ( get_posts( array( 'post_type' => 'amk_faq', 'post_status' => 'any', 'numberposts' => 20, 's' => 'Studio test question ${ t5 }', 'fields' => 'ids' ) ) as $f ) { wp_delete_post( $f, true ); } $b = unserialize( base64_decode( '${ p5Backup }' ), array( 'allowed_classes' => false ) ); foreach ( array( 'amk_site_content', AMK_Settings::OPTION, AMK_Features::OPTION, AMK_Legal::OPTION ) as $i => $o ) { if ( null === $b[ $i ] ) { delete_option( $o ); } else { update_option( $o, $b[ $i ] ); } }`;
	const guest5 = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const gv = await guest5.newPage();

	// The classic FAQ and legal screens open Studio.
	await page.goto( BASE + '/wp-admin/edit.php?post_type=amk_faq' );
	await page.waitForSelector( '.st-faqs, .st-page .st-empty', { timeout: 15000 } ).catch( () => {} );
	ok( /#\/website\/faqs$/.test( page.url() ), 'The classic FAQ list opens Studio Website content → FAQs' );
	await page.goto( BASE + '/wp-admin/admin.php?page=amk-legal&doc=privacy' );
	await page.waitForSelector( 'form[aria-label="Privacy Policy"]', { timeout: 15000 } ).catch( () => {} );
	ok( /#\/website\/legal\/privacy$/.test( page.url() ), 'The classic Legal text screen opens Studio → Legal pages (Privacy Policy)' );

	// Overview.
	await page.goto( STUDIO + '#/website' );
	await page.waitForSelector( '.st-wsections' );
	ok( await page.locator( '.st-wsections > li' ).count() === 7, 'Website content: seven sections to edit' );
	await shot( page, 'desktop-1440-website' );

	// Home: live check, save, the website shows it.
	const heading = 'Studio test heading ' + t5;
	await page.goto( STUDIO + '#/website/home' );
	await page.waitForSelector( 'form[aria-label="Home page"]' );
	const oldHeading = await lab( page, 'Big heading' ).inputValue();
	await lab( page, 'Big heading' ).fill( '' );
	ok( /Write the big heading/.test( await page.locator( 'form[aria-label="Home page"] .st-field__error' ).first().innerText().catch( () => '' ) ), 'Home: an empty heading is flagged as you type' );
	await lab( page, 'Big heading' ).fill( heading + ' *in gold*' );
	await page.click( 'form[aria-label="Home page"] button[type=submit]' );
	ok( await waitToast( page, /^Saved/ ), 'Home: "Saved" message' );
	await shot( page, 'desktop-1440-website-home' );
	await gv.goto( BASE + '/', { waitUntil: 'domcontentloaded' } );
	const heroH1 = await gv.locator( 'h1' ).first().innerText().catch( () => '' );
	ok( heroH1.includes( heading ) && heroH1.includes( 'in gold' ) && ! heroH1.includes( '*' ), 'Change the hero text in Studio → the Home page shows it (gold words without the stars)' );
	ok( await page.locator( 'form[aria-label="Home page"] a:has-text("Preview")' ).getAttribute( 'href' ) === BASE + '/', 'Home: "Preview" opens the Home page' );
	await lab( page, 'Big heading' ).fill( oldHeading );
	await page.click( 'form[aria-label="Home page"] button[type=submit]' );
	await waitToast( page, /^Saved/ );

	// FAQs: add → on the website, reorder, delete with Undo.
	const q5 = 'Studio test question ' + t5 + '?';
	await page.goto( STUDIO + '#/website/faqs' );
	await page.waitForSelector( '.st-faqs, .st-page .st-empty' );
	await page.click( 'button:has-text("+ Add a question")' );
	await page.click( 'button:has-text("Add question")' );
	ok( /Write the question/.test( await page.locator( '.st-faqform' ).innerText() ), 'FAQs: an empty question is refused with a reason' );
	await page.getByRole( 'textbox', { name: 'Question' } ).fill( q5 );
	await page.getByRole( 'textbox', { name: 'Answer' } ).fill( 'A Studio test answer.' );
	await page.click( 'button:has-text("Add question")' );
	await page.waitForSelector( '.st-faq:has-text("' + q5 + '")' );
	ok( await waitToast( page, /Question added/ ), 'FAQs: question added' );
	const lastBefore = await page.locator( '.st-faq strong' ).last().innerText();
	await page.click( 'button[aria-label="Move up: ' + q5 + '"]' );
	await page.waitForFunction( ( q ) => { const s = [ ...document.querySelectorAll( '.st-faq strong' ) ].map( ( e ) => e.textContent ); return s.indexOf( q ) === s.length - 2; }, q5, { timeout: 8000 } ).catch( () => {} );
	const order = await page.locator( '.st-faq strong' ).allInnerTexts();
	ok( lastBefore === q5 && order[ order.length - 2 ] === q5, 'FAQs: "Move up" changes the order' );
	let onSite = false;
	for ( const u of [ wp( `echo amk_page_url( 'contact' );` ), BASE + '/' ] ) {
		await gv.goto( u, { waitUntil: 'domcontentloaded' } );
		onSite = onSite || ( await gv.locator( 'text=' + q5 ).count() ) > 0;
	}
	ok( onSite, 'Add an FAQ in Studio → the website shows it' );
	await page.locator( '.st-faq', { hasText: q5 } ).locator( 'button', { hasText: 'Delete' } ).click();
	await page.waitForFunction( ( q ) => ! [ ...document.querySelectorAll( '.st-faq strong' ) ].some( ( e ) => e.textContent === q ), q5, { timeout: 8000 } ).catch( () => {} );
	ok( 'trash' === wp( `$p = get_posts( array( 'post_type' => 'amk_faq', 'post_status' => 'trash', 's' => '${ t5 }', 'numberposts' => 1 ) ); echo $p ? 'trash' : 'none';` ), 'FAQs: Delete moves it to the bin' );
	await undoLast( page );
	await page.waitForSelector( '.st-faq:has-text("' + q5 + '")', { timeout: 8000 } ).catch( () => {} );
	ok( await page.locator( '.st-faq:has-text("' + q5 + '")' ).count() === 1, 'FAQs: Undo brings it back' );
	await shot( page, 'desktop-1440-website-faqs' );

	// Legal pages: date, then back to the starter text (with a confirm).
	const yday = wp( `echo wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );` );
	await page.goto( STUDIO + '#/website/legal/cookies' );
	await page.waitForSelector( 'form[aria-label="Cookie Policy"]' );
	await lab( page, 'Last updated' ).fill( '2099-01-01' );
	ok( /can't be in the future/.test( await page.locator( 'form[aria-label="Cookie Policy"]' ).innerText() ), 'Legal: a future date is flagged as you type' );
	await lab( page, 'Last updated' ).fill( yday );
	const sec1 = lab( page, 'Section 1 text' );
	await sec1.fill( ( await sec1.inputValue() ) + '\n\nStudio test line ' + t5 + '.' );
	await page.click( 'form[aria-label="Cookie Policy"] button[type=submit]' );
	ok( await waitToast( page, /^Saved/ ), 'Legal: Cookie Policy saved with a "Last updated" date' );
	await gv.goto( wp( `echo amk_page_url( 'cookies' );` ), { waitUntil: 'domcontentloaded' } );
	const shown = wp( `echo wp_date( 'j F Y', strtotime( '${ yday }' ) );` );
	const legalText = await gv.locator( 'body' ).innerText();
	ok( legalText.includes( shown ) && legalText.includes( 'Studio test line ' + t5 ), 'The Cookie Policy page shows the new text and "Last updated ' + shown + '"' );
	await shot( page, 'desktop-1440-website-legal' );
	await page.waitForSelector( 'form[aria-label="Cookie Policy"] button:has-text("Go back to the starter text")' );
	await page.click( 'button:has-text("Go back to the starter text")' );
	await page.waitForSelector( '[role=alertdialog]' );
	ok( /can't be undone/.test( await page.locator( '[role=alertdialog]' ).innerText() ), 'Legal: going back to the starter text asks first' );
	await page.click( '[role=alertdialog] button:has-text("Use the starter text")' );
	ok( await waitToast( page, /starter text is back/ ) && '' === wp( `$o = get_option( AMK_Legal::OPTION, array() ); echo isset( $o['cookies'] ) ? 'saved' : '';` ), 'Legal: the starter text is back (and the date is cleared)' );

	// Photos and the other tabs render.
	for ( const [ hash, sel, name ] of [ [ 'website/topbar', 'form[aria-label="Top bar"]', 'website-topbar' ], [ 'website/about', 'form[aria-label="About page"]', 'website-about' ], [ 'website/contact', 'form[aria-label="Contact details"]', 'website-contact' ], [ 'website/photos', '.st-photos', 'website-photos' ] ] ) {
		await page.goto( STUDIO + '#/' + hash );
		await page.waitForSelector( sel, { timeout: 15000 } ).catch( () => {} );
		ok( await page.locator( sel ).count() === 1, 'Website content: ' + name.replace( 'website-', '' ) + ' opens' );
		await shot( page, 'desktop-1440-' + name );
	}
	ok( await page.locator( '.st-photo' ).count() >= 5, 'Photos: every key photo has a card with "Replace photo"' );

	// Settings: feature switch OFF → the website, then "Launch everything".
	await page.goto( STUDIO + '#/settings' );
	await page.waitForSelector( '.st-setcard' );
	ok( await page.locator( '.st-setcard' ).count() >= 6 && await page.locator( '.st-setcard .st-pill' ).count() >= 6, 'Settings: guided cards, each with a status' );
	ok( await page.locator( '.st-setcard:has-text("Site Manager users")' ).count() === 0, 'Settings: Site Manager users are for administrators only' );
	await shot( page, 'desktop-1440-settings' );
	await page.goto( STUDIO + '#/settings/features' );
	await page.waitForSelector( '.st-switches' );
	await page.locator( '.st-switch' ).filter( { hasText: /^Newsletter/ } ).locator( 'label.st-toggle' ).click();
	ok( await waitToast( page, /Newsletter is off/ ), 'Feature switches: Newsletter OFF, with a message' );
	ok( 'off' === wp( `echo AMK_Features::on( 'newsletter' ) ? 'on' : 'off';` ), '… saved' );
	await gv.goto( BASE + '/', { waitUntil: 'networkidle' } );
	const nl5 = gv.locator( 'form[data-amk-form="newsletter"]' ).first();
	if ( await nl5.count() ) {
		await nl5.locator( 'input[type="email"]' ).fill( 'amk-visitor5@example.test' );
		const c5 = nl5.locator( 'input[type="checkbox"]' );
		if ( await c5.count() ) {
			await c5.first().check();
		}
		await nl5.locator( '[data-amk-submit], button[type="submit"]' ).first().click();
		await gv.locator( '#amk-feature-modal' ).waitFor( { state: 'visible', timeout: 5000 } ).catch( () => {} );
		ok( await gv.locator( '#amk-feature-modal' ).isVisible(), 'Feature switch OFF in Studio → a visitor signing up to the newsletter sees the "coming soon" message' );
	} else {
		ok( false, 'Home page has a newsletter form' );
	}
	ok( 'none' === wp( `echo AMK_Submissions::find_subscriber( 'amk-visitor5@example.test' ) ? 'found' : 'none';` ), '… and nobody was subscribed' );
	await shot( page, 'desktop-1440-settings-features' );
	await page.click( 'button:has-text("Launch everything")' );
	await page.waitForSelector( '[role=alertdialog]' );
	await page.click( '[role=alertdialog] button:has-text("Launch everything")' );
	ok( await waitToast( page, /Everything is switched on/ ), '"Launch everything" (after a confirm) switches every part on' );
	ok( 'on' === wp( `echo AMK_Features::on( 'newsletter' ) ? 'on' : 'off';` ), '… Newsletter is on again' );

	// Learning rules: checked as you type.
	await page.goto( STUDIO + '#/settings/learning' );
	await page.waitForSelector( 'form[aria-label="Learning rules"]' );
	const oldPct = await lab( page, 'Watched to complete a lesson (%)' ).inputValue();
	await lab( page, 'Watched to complete a lesson (%)' ).fill( '150' );
	ok( /from 1 to 100/.test( await page.locator( 'form[aria-label="Learning rules"]' ).innerText() ), 'Learning rules: 150% is flagged as you type' );
	await lab( page, 'Watched to complete a lesson (%)' ).fill( oldPct );
	await shot( page, 'desktop-1440-settings-learning' );

	// Email: test email; Video: YouTube test.
	await page.goto( STUDIO + '#/settings/email' );
	await page.waitForSelector( 'form[aria-label="Email"]' );
	await page.click( 'button:has-text("Send a test email")' );
	ok( await waitToast( page, /Test email sent|could not send/ ), 'Email: "Send a test email" answers in plain words' );
	await shot( page, 'desktop-1440-settings-email' );
	await page.goto( STUDIO + '#/settings/video' );
	await page.waitForSelector( '.st-vrows' );
	ok( await page.locator( '.st-vrow' ).count() === 4 && /Mux/.test( await page.locator( '.st-page' ).innerText() ), 'Video services: Google Drive, YouTube, Vimeo and Bunny, each with Test (Mux explained)' );
	await page.locator( '.st-vrow' ).filter( { hasText: 'YouTube' } ).locator( 'button:has-text("Test")' ).click();
	await page.waitForSelector( '.st-vrow .st-result', { timeout: 10000 } ).catch( () => {} );
	ok( await page.locator( '.st-vrow .st-result' ).count() >= 1, 'Video services: Test shows the result on the card' );
	ok( await page.locator( 'form[aria-label="Video keys"]' ).count() === 0, 'Video services: keys can only be changed by an administrator' );
	await shot( page, 'desktop-1440-settings-video' );
	for ( const [ hash, name ] of [ [ 'settings/payments', 'settings-payments' ], [ 'settings/profile', 'settings-profile' ] ] ) {
		await page.goto( STUDIO + '#/' + hash );
		await page.waitForSelector( '.st-back--always' );
		await shot( page, 'desktop-1440-' + name );
	}

	// The tour can be started again from the Help centre.
	await page.goto( STUDIO + '#/help' );
	await page.waitForSelector( 'button:has-text("Start the tour again")' );
	await page.click( 'button:has-text("Start the tour again")' );
	await page.waitForSelector( '.st-tour', { timeout: 8000 } ).catch( () => {} );
	ok( await page.locator( '.st-tour' ).isVisible() && 'no' === wp( `echo get_user_meta( ${ smId }, 'amk_studio_tour', true ) ? 'yes' : 'no';` ), 'Help centre: "Start the tour again" opens the tour' );
	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( () => ! document.querySelector( '.st-tour' ), null, { timeout: 5000 } ).catch( () => {} );
	ok( await page.locator( '.st-tour' ).count() === 0 && 'yes' === wp( `echo get_user_meta( ${ smId }, 'amk_studio_tour', true ) ? 'yes' : 'no';` ), 'Escape closes the tour and remembers it' );

	// "?" guides for the new screens.
	for ( const [ hash, re ] of [ [ 'website', /Website content/ ], [ 'website/faqs', /FAQs/ ], [ 'website/legal', /Legal pages/ ], [ 'settings', /Settings/ ], [ 'settings/features', /Feature switches/ ], [ 'settings/video', /Video services/ ] ] ) {
		await page.goto( STUDIO + '#/' + hash );
		await page.waitForSelector( '.st-help-btn' );
		await page.waitForTimeout( 300 );
		await page.click( '.st-help-btn' );
		await page.waitForSelector( '#st-help-t' );
		const gt = await page.locator( '#st-help-t' ).innerText();
		ok( re.test( gt ), 'The "?" on ' + hash + ' opens its guide (' + gt + ')' );
		await closeHelp( page );
	}
	await guest5.close();
	wp( p5cleanup );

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
		await pp.goto( STUDIO + '#/students' );
		await pp.waitForSelector( '.st-plist__rows .st-prow' );
		ok( await sideways( pp ) <= 0, label + ': students list has no sideways scrolling' );
		await shot( pp, label + '-students' );
		await pp.locator( '.st-plist__rows .st-prow' ).first().click();
		await pp.waitForSelector( '.st-pdetail__head' );
		ok( ! await pp.locator( '.st-plist' ).isVisible() && await pp.locator( '.st-pdetail .st-back' ).isVisible(), label + ': a student opens on its own, with "All students"' );
		await pp.click( '[role=tab]:has-text("Account")' );
		await pp.waitForSelector( '.st-acard' );
		ok( await sideways( pp ) <= 0, label + ': student account has no sideways scrolling' );
		await shot( pp, label + '-student-account' );
		const ssmall = await smallTargets( pp );
		ok( 0 === ssmall.length, label + ': student screen buttons are at least 44 px' + ( ssmall.length ? ' (' + ssmall.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );
		await pp.goto( STUDIO + '#/messages' );
		await pp.waitForSelector( '.st-enqs, .st-messages .st-empty' );
		ok( await sideways( pp ) <= 0, label + ': messages have no sideways scrolling' );
		await shot( pp, label + '-messages' );
		if ( await pp.locator( '.st-enq' ).count() ) {
			await pp.locator( '.st-enq' ).first().click();
			await pp.waitForSelector( '.st-fields' );
			ok( await sideways( pp ) <= 0 && await pp.locator( '.st-pdetail .st-back' ).isVisible(), label + ': an enquiry opens on its own, no sideways scrolling' );
			await shot( pp, label + '-enquiry' );
		}
		await pp.goto( STUDIO + '#/messages/reviews' );
		await pp.waitForSelector( '.st-reviews, .st-page .st-empty' );
		await shot( pp, label + '-reviews' );
		// 2.2.0 screens.
		resetRate();
		for ( const [ hash, sel, name ] of [
			[ 'classes', '.st-gcards', 'classes' ],
			[ 'classes/groups/' + gid, '.st-geditor', 'group-editor' ],
			[ 'classes/register/' + gid + '/' + regDate, '.st-reglist', 'register' ],
			[ 'classes/masterclasses', '.st-mclist, .st-page .st-empty', 'masterclasses' ],
			[ 'classes/masterclasses/' + mcId, '.st-geditor', 'masterclass' ],
			[ 'classes/term', '.st-narrowform', 'term' ],
			[ 'classes/timetable', '.st-ttable, .st-page .st-empty', 'timetable' ],
			[ 'announcements', 'form[aria-label="Write an announcement"]', 'announcements' ],
			[ 'students/' + kidA + '/progress', '.st-psum', 'student-progress-quiz-attendance' ],
			[ 'resources', '.st-rgrid', 'resources' ],
			[ 'resources/new', '.st-wizard', 'resource-wizard' ],
			[ 'resources/' + r4Id, '.st-reditor', 'resource-editor' ],
			[ 'orders', '.st-olist', 'orders' ],
			[ 'orders/' + p4Order, '.st-odetail', 'order' ],
			[ 'orders/subscriptions', '.st-slist, .st-page .st-empty', 'subscriptions' ],
			[ 'orders/plans', '.st-plans', 'plans' ],
			[ 'orders/coupons', '.st-codes, .st-page .st-empty', 'coupons' ],
			[ 'orders/payments', '.st-pays', 'payments' ],
			[ 'website', '.st-wsections', 'website' ],
			[ 'website/topbar', 'form[aria-label="Top bar"]', 'website-topbar' ],
			[ 'website/home', 'form[aria-label="Home page"]', 'website-home' ],
			[ 'website/about', 'form[aria-label="About page"]', 'website-about' ],
			[ 'website/contact', 'form[aria-label="Contact details"]', 'website-contact' ],
			[ 'website/faqs', '.st-faqs, .st-page .st-empty', 'website-faqs' ],
			[ 'website/legal/privacy', 'form[aria-label="Privacy Policy"]', 'website-legal' ],
			[ 'website/photos', '.st-photos', 'website-photos' ],
			[ 'settings', '.st-setcard', 'settings' ],
			[ 'settings/payments', 'section[aria-label="Payments"]', 'settings-payments' ],
			[ 'settings/features', '.st-switches', 'settings-features' ],
			[ 'settings/video', '.st-vrows', 'settings-video' ],
			[ 'settings/learning', 'form[aria-label="Learning rules"]', 'settings-learning' ],
			[ 'settings/email', 'form[aria-label="Email"]', 'settings-email' ],
			[ 'settings/profile', 'form[aria-label="Your profile"]', 'settings-profile' ],
		] ) {
			await pp.goto( STUDIO + '#/' + hash );
			await pp.waitForSelector( sel, { timeout: 15000 } ).catch( () => {} );
			await pp.waitForTimeout( 250 );
			const side = await sideways( pp );
			ok( side <= 0, label + ': ' + name + ' has no sideways scrolling' + ( side > 0 ? ' (' + side + ' px)' : '' ) );
			await shot( pp, label + '-' + name );
			if ( [ 'register', 'announcements', 'order', 'resource-editor', 'coupons', 'website-faqs', 'website-photos', 'settings-features', 'settings-video' ].includes( name ) ) {
				const s3 = await smallTargets( pp );
				ok( 0 === s3.length, label + ': ' + name + ' buttons are at least 44 px' + ( s3.length ? ' (' + s3.slice( 0, 4 ).join( '; ' ) + ')' : '' ) );
			}
		}
		await pp.goto( STUDIO + '#/courses/' + qCourse + '/lesson/' + qLesson );
		await pp.waitForSelector( '.st-editor .st-steps' );
		await openStep( pp, 'Quiz' );
		await pp.waitForSelector( '.st-quizq' );
		ok( await sideways( pp ) <= 0, label + ': quiz step has no sideways scrolling' );
		await shot( pp, label + '-lesson-quiz' );
		// The tour on a phone.
		wp( `delete_user_meta( ${ smId }, 'amk_studio_tour' );` );
		await pp.goto( STUDIO + '#/home' );
		await pp.reload();
		await pp.waitForSelector( '.st-tour', { timeout: 10000 } ).catch( () => {} );
		const tourBox = await pp.locator( '.st-tour' ).boundingBox().catch( () => null );
		ok( tourBox && tourBox.x >= 0 && tourBox.x + tourBox.width <= 390 + 1 && await sideways( pp ) <= 0, label + ': the tour fits the screen' );
		await shot( pp, label + '-tour' );
		await pp.click( '.st-tour button:has-text("Skip tour")' ).catch( () => {} );
		wp( `update_user_meta( ${ smId }, 'amk_studio_tour', 'done' );` );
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
	wp( p3cleanup );
	wp( p4cleanup );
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
