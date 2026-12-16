/**
 * AMK browser tests for 1.0.4: 3-level access control (site → course → lesson)
 * with a real administrator log in (Playwright, Chromium).
 *
 * Run on a TEST site (it creates two courses and two lessons and removes them at the end):
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --allow-root --path=/path/to/wp" \
 *   AMK_ADMIN_USER=<admin> AMK_ADMIN_PASS=<password> \
 *   node tests/browser/access-admin.js
 *
 * Checks: badges with "why" in the Courses list and Video links, Quick Edit of
 * "Login for this course", the paid-course rule on the edit screen and in Quick
 * Edit, "Save all" for lesson access, the site switch, and what a visitor sees.
 * "Free courses require login" is put back to how it was at the end.
 */
'use strict';
const { chromium } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );

const BASE = ( process.env.AMK_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const ENV = process.env;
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
	// No shell, so PHP's $variables reach WP-CLI unchanged.
	const cmd = ENV.AMK_WP.trim().split( /\s+/ );
	return execFileSync( cmd[ 0 ], cmd.slice( 1 ).concat( [ 'eval', code ] ), { encoding: 'utf8' } ).trim();
}

( async () => {
	for ( const k of [ 'AMK_ADMIN_USER', 'AMK_ADMIN_PASS', 'AMK_WP' ] ) {
		if ( ! ENV[ k ] ) {
			console.log( 'Missing ' + k + ' — see the top of this file.' );
			process.exit( 2 );
		}
	}
	const siteBefore = wp( "echo get_option( 'amk_free_login', 'missing' );" );
	wp( "update_option( 'amk_free_login', '1' );" );
	const ids = JSON.parse( wp( `
		$p = function ( $a, $m ) { $id = wp_insert_post( array_merge( array( 'post_status' => 'publish' ), $a ) ); foreach ( $m as $k => $v ) { update_post_meta( $id, $k, $v ); } return $id; };
		$free = $p( array( 'post_type' => 'amk_course', 'post_title' => 'Access test: free course' ), array( '_amk_access' => 'free', '_amk_login' => '' ) );
		$paid = $p( array( 'post_type' => 'amk_course', 'post_title' => 'Access test: paid course' ), array( '_amk_access' => 'students', '_amk_login' => '' ) );
		$lf = $p( array( 'post_type' => 'amk_lesson', 'post_title' => 'Access test: free lesson', 'menu_order' => 1 ), array( '_amk_course_id' => $free ) );
		$lp = $p( array( 'post_type' => 'amk_lesson', 'post_title' => 'Access test: paid lesson', 'menu_order' => 1 ), array( '_amk_course_id' => $paid ) );
		AMK_Video::save( $lf, 'drive', 'https://drive.google.com/file/d/AccessTestFreeVideo0000000000001/view' );
		AMK_Video::save( $lp, 'drive', 'https://drive.google.com/file/d/AccessTestPaidVideo0000000000002/view' );
		echo wp_json_encode( array( 'free' => $free, 'paid' => $paid, 'lf' => $lf, 'lp' => $lp, 'lf_url' => get_permalink( $lf ), 'lp_url' => get_permalink( $lp ) ) );
	` ) );
	const VF = 'AccessTestFreeVideo0000000000001';
	const VP = 'AccessTestPaidVideo0000000000002';
	const browser = await chromium.launch();
	try {
		const admin = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
		const ap = await admin.newPage();
		await ap.goto( BASE + '/wp-login.php', { waitUntil: 'load' } );
		await ap.fill( '#user_login', ENV.AMK_ADMIN_USER );
		await ap.fill( '#user_pass', ENV.AMK_ADMIN_PASS );
		await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ).catch( () => {} ), ap.click( '#wp-submit' ) ] );
		const guest = await browser.newContext( { viewport: { width: 390, height: 800 }, isMobile: true, hasTouch: true } );
		const gp = await guest.newPage();
		const guestSees = async ( url ) => {
			await gp.goto( url, { waitUntil: 'load' } );
			return gp.content();
		};

		console.log( '\nCourses list: badges and Quick Edit' );
		await ap.goto( BASE + '/wp-admin/edit.php?post_type=amk_course', { waitUntil: 'load' } );
		const rowText = async ( id ) => ( await ap.locator( '#post-' + id + ' td.column-amk_access' ).innerText() ).replace( /\s+/g, ' ' ).trim();
		ok( /Login from site/.test( await rowText( ids.free ) ), 'Free course shows "Login · from site" (' + await rowText( ids.free ) + ')' );
		ok( /Students set on course/.test( await rowText( ids.paid ) ), 'Paid course shows "Students · set on course" (' + await rowText( ids.paid ) + ')' );
		ok( await ap.locator( '#post-' + ids.free + ' .amk-access--free_account' ).isVisible(), 'Badge is coloured by level (class amk-access--free_account)' );

		const quickEdit = async ( id ) => {
			await ap.locator( '#post-' + id ).hover();
			await ap.locator( '#post-' + id + ' button.editinline' ).click( { force: true } );
			await ap.locator( '#edit-' + id + ' [data-amk-qe-login]' ).waitFor( { state: 'visible' } );
		};
		await quickEdit( ids.paid );
		// WordPress's hidden template row has the same classes: always use the open editor, #edit-<id>.
		let QE = '#edit-' + ids.paid;
		// (Playwright's isDisabled() does not report <option>, so read the property.)
		const optOff = ( css ) => ap.locator( css ).evaluate( ( o ) => o.disabled );
		ok( await optOff( QE + ' [data-amk-qe-login] option[value="none"]' ), 'Quick Edit, paid course: "No login needed" cannot be chosen' );
		ok( await ap.locator( QE + ' [data-amk-qe-paid]' ).isVisible(), 'Quick Edit, paid course: the free-preview note is shown' );
		await ap.locator( QE + ' button.cancel' ).click();

		await quickEdit( ids.free );
		QE = '#edit-' + ids.free;
		ok( await ap.locator( QE + ' [data-amk-qe-login]' ).inputValue() === '', 'Quick Edit is filled in with the current value (Use site setting)' );
		ok( ! ( await optOff( QE + ' [data-amk-qe-login] option[value="none"]' ) ), 'Quick Edit, free course: "No login needed" can be chosen' );
		await ap.selectOption( QE + ' [data-amk-qe-login]', 'none' );
		await ap.locator( QE + ' button.save' ).click();
		await ap.locator( QE ).waitFor( { state: 'detached', timeout: 15000 } );
		await ap.locator( '#post-' + ids.free + ' .amk-access--public' ).waitFor( { timeout: 10000 } ).catch( () => {} );
		ok( await ap.locator( '#post-' + ids.free + ' td.column-amk_lessons' ).count() === 1, 'After Quick Edit the row keeps all its AMK columns' );
		ok( /Public set on course/.test( await rowText( ids.free ) ), 'After Quick Edit the row shows "Public · set on course" (' + await rowText( ids.free ) + ')' );
		ok( wp( `echo get_post_meta( ${ ids.free }, '_amk_login', true );` ) === 'none', 'Quick Edit saved "No login needed"' );
		let h = await guestSees( ids.lf_url );
		ok( h.includes( VF ) && h.includes( 'amk-guest-note' ), 'Visitor: the free course lesson now plays, with the log-in note' );

		console.log( '\nCourse edit screen' );
		await ap.goto( BASE + '/wp-admin/post.php?post=' + ids.paid + '&action=edit', { waitUntil: 'load' } );
		ok( await optOff( '#amk-f_amk_login option[value="none"]' ), 'Paid course: "No login needed" is disabled' );
		await ap.selectOption( '#amk-f_amk_access', 'free' );
		ok( ! ( await optOff( '#amk-f_amk_login option[value="none"]' ) ), 'Switching the type to Free enables "No login needed"' );
		await ap.selectOption( '#amk-f_amk_access', 'students' );
		ok( await optOff( '#amk-f_amk_login option[value="none"]' ), 'Back to Paid disables it again' );
		ok( /Students/.test( await ap.locator( '.amk-access-now' ).first().innerText() ), 'Edit screen shows the effective access ("Now: Students")' );

		console.log( '\nVideo links → Save all' );
		await ap.goto( BASE + '/wp-admin/admin.php?page=amk-video-links', { waitUntil: 'load' } );
		const sel = 'select[name="access[' + ids.lp + ']"]';
		ok( await ap.locator( sel ).isVisible(), 'The Access dropdown is in the paid lesson\'s row' );
		ok( /Students from course/.test( ( await ap.locator( '#lesson-' + ids.lp + ' .amk-access-now' ).innerText() ).replace( /\s+/g, ' ' ) ), 'Row badge: "Students · from course"' );
		h = await guestSees( ids.lp_url );
		ok( ! h.includes( VP ) && h.includes( 'amk-player--locked' ), 'Visitor: the paid lesson is locked and its video address is not in the page' );
		await ap.selectOption( sel, 'public' );
		await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.locator( '#submit' ).first().click() ] );
		const notice = await ap.locator( '.notice-success' ).first().innerText().catch( () => '' );
		ok( /1 lesson updated\./.test( notice ), 'Save all reports the change ("' + notice.trim() + '")' );
		ok( wp( `echo get_post_meta( ${ ids.lp }, '_amk_access', true );` ) === 'public', 'Save all stored "No login needed (free preview)"' );
		ok( /Public free preview, set on lesson/.test( ( await ap.locator( '#lesson-' + ids.lp + ' .amk-access-now' ).innerText() ).replace( /\s+/g, ' ' ) ), 'Row badge: "Public · free preview, set on lesson"' );
		h = await guestSees( ids.lp_url );
		ok( h.includes( VP ) && h.includes( 'Free preview' ), 'Visitor: the paid course\'s preview lesson plays and is labelled "Free preview"' );
		ok( ! h.includes( 'data-amk-progress' ) && ! h.includes( 'data-amk-note' ), 'Visitor: no Mark complete and no notes (log in needed)' );

		console.log( '\nVideo links: provider detected from the pasted link (1.0.5)' );
		const vin = 'input[name="video[' + ids.lp + ']"]';
		const vsel = 'select[name="provider[' + ids.lp + ']"]';
		const vdet = '#lesson-' + ids.lp + ' [data-amk-detected]';
		await ap.fill( vin, 'https://youtu.be/aqz-KE-bpKQ' );
		ok( await ap.locator( vsel ).inputValue() === 'youtube', 'Pasting a youtu.be link switches the provider to YouTube' );
		ok( ( await ap.locator( vdet ).innerText() ).trim() === 'Detected: YouTube', 'It says "Detected: YouTube" under the link' );
		await ap.fill( vin, 'https://www.youtube.com/shorts/aqz-KE-bpKQ' );
		ok( await ap.locator( vsel ).inputValue() === 'youtube', 'A Shorts link is YouTube too' );
		await ap.fill( vin, 'https://drive.google.com/file/d/1iKIcn_gEK9tABW4n_4X_rtjvyQaOsSSl/view?usp=sharing' );
		ok( await ap.locator( vsel ).inputValue() === 'drive' && /Detected: Google Drive/.test( await ap.locator( vdet ).innerText() ), 'A Drive link switches back to "Google Drive"' );
		await ap.fill( vin, 'https://youtu.be/aqz-KE-bpKQ' );
		await ap.selectOption( vsel, 'drive' );
		await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.locator( '#submit' ).first().click() ] );
		ok( wp( `echo AMK_Video::provider( ${ ids.lp } ) . ' ' . AMK_Video::embed_url( ${ ids.lp } );` ) === 'youtube https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?rel=0&modestbranding=1&playsinline=1', 'Saved with "Google Drive" chosen by hand: the server still stores YouTube (from the link)' );
		ok( /YouTube/.test( await ap.locator( '#lesson-' + ids.lp + ' .amk-provider' ).innerText() ), 'Status column shows the saved provider: YouTube' );

		console.log( '\nSite switch: "Free courses require login"' );
		wp( `update_post_meta( ${ ids.free }, '_amk_login', '' );` );
		h = await guestSees( ids.lf_url );
		ok( ! h.includes( VF ) && h.includes( 'Free with an account' ), 'Site ON: the free lesson asks a visitor to log in, no video address' );
		await ap.goto( BASE + '/wp-admin/admin.php?page=amk-features', { waitUntil: 'load' } );
		ok( await ap.locator( '#amk-free-login' ).isChecked(), 'The switch is on the Feature switches page and ON' );
		await ap.locator( '#amk-free-login' ).uncheck( { force: true } );
		await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.locator( 'p.submit button.button-primary' ).click() ] );
		ok( ! ( await ap.locator( '#amk-free-login' ).isChecked() ), 'Saved as OFF' );
		h = await guestSees( ids.lf_url );
		ok( h.includes( VF ) && h.includes( 'Free – no login' ), 'Site OFF: the same lesson plays for a visitor, labelled "Free – no login"' );
		await ap.goto( BASE + '/wp-admin/edit.php?post_type=amk_course', { waitUntil: 'load' } );
		ok( /Public from site/.test( await rowText( ids.free ) ), 'Courses list: "Public · from site"' );
		await ap.goto( BASE + '/wp-admin/admin.php?page=amk-features', { waitUntil: 'load' } );
		await ap.locator( '#amk-free-login' ).check( { force: true } );
		await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.locator( 'p.submit button.button-primary' ).click() ] );
		ok( await ap.locator( '#amk-free-login' ).isChecked(), 'Switched back ON' );
	} finally {
		await browser.close();
		wp( `foreach ( array( ${ ids.free }, ${ ids.paid }, ${ ids.lf }, ${ ids.lp } ) as $i ) { wp_delete_post( $i, true ); }` );
		if ( 'missing' === siteBefore ) {
			wp( "delete_option( 'amk_free_login' );" );
		} else {
			wp( `update_option( 'amk_free_login', '${ siteBefore === '0' ? '0' : '1' }' );` );
		}
	}
	console.log( `\n${ pass } of ${ pass + fails.length } checks passed.` );
	if ( fails.length ) {
		console.log( 'FAILED:\n - ' + fails.join( '\n - ' ) );
		process.exit( 1 );
	}
} )();
