/**
 * Watch-time tracking test (1.2.0), with stand-in players: nothing leaves the machine.
 *
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --allow-root --path=/path/to/wordpress" \
 *   AMK_STUDENT_USER=… AMK_STUDENT_PASS=… AMK_ADMIN_USER=… AMK_ADMIN_PASS=… \
 *   [AMK_SHOTS=docs/mobile-screenshots/watch] node tests/browser/watch.js
 *
 * Run on a TEST site: it changes the Learning settings, creates a course with test lessons and the
 * student's progress on them, and puts the settings back and deletes the course at the end.
 *
 * - Google Drive in the AMK player: a 20 s MP4 made with ffmpeg answers the Drive API address (as in
 *   custom-player.js). Checks: 50% watched → "Mark complete" locked (and refused by the server); 90% →
 *   unlocked; skipping forward does not count; 2× counts, faster does not; the mute rule; resume; skipping
 *   ahead blocked when that rule is on; "Lock Next lesson".
 * - Google Drive's own player (the AMK player falls back): the "Estimated (Drive)" path.
 * - Bunny Stream: a stand-in page that speaks player.js (postMessage) like Bunny's player. Real Bunny is
 *   not reached from here.
 * - Phone layout of the new messages (Pixel 7 Chromium, iPhone 15 WebKit).
 * - The heartbeat refuses visitors who are not logged in and a wrong nonce.
 * - AMK Students → Progress: the student's rows, the "Estimated (Drive)" label, the CSV download.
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
const KEY = 'AIzaAmkTestKeyNotReal00000000000000000';
const ID_OK = '1AmkWatchOkVideo00000000000000001';
const ID_ERR = '1AmkWatchErrVideo0000000000000002';
const BUNNY = 'https://iframe.mediadelivery.net/embed/12345/0b7a3c52-1d2e-4f3a-9b8c-1234567890ab';
let pass = 0;
const fails = [];
const notes = [];
function ok( cond, name ) {
	if ( cond ) {
		pass++;
		console.log( '  ✓ ' + name );
	} else {
		fails.push( name );
		console.log( '  ✗ ' + name );
	}
}
function note( t ) {
	notes.push( t );
	console.log( '  · ' + t );
}
function wp( code ) {
	const cmd = ENV.AMK_WP.trim().split( /\s+/ );
	return execFileSync( cmd[ 0 ], cmd.slice( 1 ).concat( [ 'eval', code ] ), { encoding: 'utf8' } ).trim();
}
const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

function makeMp4() {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'amk-watch-' ) );
	const mp4 = path.join( dir, 'lesson.mp4' );
	execFileSync( 'ffmpeg', [ '-loglevel', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc=size=640x360:rate=25:duration=20', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=20', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-profile:v', 'main', '-preset', 'veryfast', '-crf', '30', '-c:a', 'aac', '-b:a', '64k', '-movflags', '+faststart', '-shortest', mp4 ] );
	return fs.readFileSync( mp4 );
}

// A stand-in for Bunny's player: speaks player.js like it (ready, then the events asked for with
// addEventListener; timeupdate carries seconds and duration). The test drives it with window.amkPlay().
const BUNNY_STANDIN = `<!doctype html><html><head><style>html,body{margin:0;height:100%;background:#111;color:#fff;font:600 14px system-ui}</style></head>
<body><div style="padding:12px">TEST STAND-IN for Bunny Stream's player (player.js)</div><script>
var DUR = 30, cur = 0, playing = false, rate = 1, want = {}, timer = 0, last = 0;
function send( ev, value ) { if ( want[ ev ] || 'ready' === ev ) { parent.postMessage( JSON.stringify( { context: 'player.js', version: '0.0.11', event: ev, value: value, listener: ev } ), '*' ); } }
window.addEventListener( 'message', function ( e ) {
	var d; try { d = JSON.parse( e.data ); } catch ( x ) { return; }
	if ( ! d || 'player.js' !== d.context ) { return; }
	if ( 'addEventListener' === d.method ) { want[ d.value ] = true; }
	if ( 'setCurrentTime' === d.method ) { cur = Math.max( 0, Math.min( DUR, +d.value ) ); send( 'seeked', {} ); }
} );
function tick() {
	var now = Date.now() / 1000; cur = Math.min( DUR, cur + ( now - last ) * rate ); last = now;
	send( 'timeupdate', { seconds: cur, duration: DUR } );
	if ( cur >= DUR ) { window.amkPause(); send( 'ended', {} ); }
}
window.amkPlay = function ( r ) { rate = r || 1; if ( playing ) { return; } playing = true; last = Date.now() / 1000; send( 'play', {} ); timer = setInterval( tick, 250 ); };
window.amkPause = function () { if ( ! playing ) { return; } tick(); playing = false; clearInterval( timer ); send( 'pause', {} ); };
window.amkSeek = function ( t ) { cur = t; send( 'seeked', {} ); send( 'timeupdate', { seconds: cur, duration: DUR } ); };
window.amkState = function () { return { cur: cur, playing: playing, want: Object.keys( want ) }; };
send( 'ready', {} );
</script></body></html>`;
const DRIVE_STANDIN = '<!doctype html><html><body style="margin:0;background:#111;color:#fff;font:600 14px system-ui"><div style="padding:12px">TEST STAND-IN for Google Drive\'s own player</div></body></html>';

( async () => {
	if ( ! ENV.AMK_WP || ! ENV.AMK_STUDENT_USER || ! ENV.AMK_STUDENT_PASS ) {
		console.log( 'Missing AMK_WP / AMK_STUDENT_USER / AMK_STUDENT_PASS — see the top of this file.' );
		process.exit( 2 );
	}
	const MP4 = makeMp4();
	const backup = wp( "echo wp_json_encode( get_option( AMK_Settings::OPTION, array() ) );" );
	const SU = JSON.stringify( ENV.AMK_STUDENT_USER );
	const setRules = ( r ) => wp( `$s = get_option( AMK_Settings::OPTION, array() ); foreach ( ${ JSON.stringify( r ).replace( /\{/g, 'array(' ).replace( /\}/g, ')' ).replace( /":/g, '" =>' ) } as $k => $v ) { $s[ $k ] = $v; } update_option( AMK_Settings::OPTION, $s ); wp_cache_flush(); echo 'ok';` );
	const ids = JSON.parse( wp( `
		global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient%amk\\\\_rl\\\\_%'" );
		$s = get_option( AMK_Settings::OPTION, array() );
		$s['custom_player'] = 'on'; $s['drive_api_key'] = ${ JSON.stringify( KEY ) }; $s['drive_theatre'] = 'off';
		$s['watch_min_pct'] = 90; $s['watch_lock_complete'] = '1'; $s['watch_lock_next'] = '0'; $s['watch_no_skip'] = '0'; $s['watch_muted'] = '0'; $s['watch_drive_manual'] = '0';
		update_option( AMK_Settings::OPTION, $s );
		$c = wp_insert_post( array( 'post_type' => 'amk_course', 'post_status' => 'publish', 'post_title' => 'AMK watch test course' ) );
		update_post_meta( $c, '_amk_access', 'free' ); update_post_meta( $c, '_amk_login', 'none' );
		$out = array( 'course' => $c, 'student' => get_user_by( 'login', ${ SU } )->ID );
		$list = array(
			'drv'   => array( 'drive', 'https://drive.google.com/file/d/${ ID_OK }/view', 'Watch test: Drive in the AMK player', 20 ),
			'next'  => array( 'drive', 'https://drive.google.com/file/d/${ ID_OK }/view', 'Watch test: the next lesson', 20 ),
			'est'   => array( 'drive', 'https://drive.google.com/file/d/${ ID_ERR }/view', 'Watch test: Drive own player (estimate)', 10 ),
			'bunny' => array( 'bunny', ${ JSON.stringify( BUNNY ) }, 'Watch test: Bunny Stream', 0 ),
		);
		$n = 0;
		foreach ( $list as $k => $v ) {
			$l = wp_insert_post( array( 'post_type' => 'amk_lesson', 'post_status' => 'publish', 'post_title' => $v[2], 'menu_order' => ++$n, 'post_content' => 'AMK watch test lesson.' ) );
			update_post_meta( $l, '_amk_course_id', $c );
			$err = AMK_Video::save( $l, $v[0], $v[1] );
			if ( $v[3] ) { AMK_Watch::set_duration( $l, $v[3], 'manual' ); }
			$out[ $k ] = array( 'id' => $l, 'url' => get_permalink( $l ), 'err' => $err, 'provider' => AMK_Video::provider( $l ) );
		}
		echo wp_json_encode( $out );
	` ) );
	const reset = () => wp( `foreach ( array( ${ [ 'drv', 'next', 'est', 'bunny' ].map( ( k ) => ids[ k ].id ).join( ',' ) } ) as $l ) { AMK_Watch::reset( ${ ids.student }, $l ); } global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient%amk\\\\_rl\\\\_%'" ); echo 'ok';` );
	const row = ( k ) => JSON.parse( wp( `$w = AMK_Watch::get( ${ ids.student }, ${ ids[ k ].id } ); $w['done'] = in_array( ${ ids[ k ].id }, AMK_LMS::completed( ${ ids.student }, ${ ids.course } ), true ); echo wp_json_encode( $w );` ) );
	if ( SHOTS ) {
		fs.mkdirSync( SHOTS, { recursive: true } );
	}
	const shot = async ( loc, name ) => {
		if ( SHOTS ) {
			await loc.screenshot( { path: path.join( SHOTS, 'watch-' + name + '.png' ), timeout: 10000 } ).catch( ( e ) => note( 'screenshot ' + name + ' not taken: ' + e.message.split( '\n' )[ 0 ].slice( 0, 60 ) ) );
		}
	};

	const newCtx = async ( browser, opts ) => {
		const ctx = await browser.newContext( opts || { viewport: { width: 1280, height: 900 } } );
		await ctx.route( /^https:\/\/www\.googleapis\.com\/drive\/v3\/files\//, async ( route ) => {
			const url = route.request().url();
			if ( url.includes( '/files/' + ID_OK + '?' ) ) {
				const size = MP4.length;
				const range = route.request().headers().range;
				const head = { 'content-type': 'video/mp4', 'accept-ranges': 'bytes', 'access-control-allow-origin': '*' };
				if ( range ) {
					const m = /bytes=(\d+)-(\d*)/.exec( range );
					const s = +m[ 1 ];
					const e = Math.min( m[ 2 ] ? +m[ 2 ] : size - 1, size - 1 );
					return route.fulfill( { status: 206, headers: Object.assign( head, { 'content-range': `bytes ${ s }-${ e }/${ size }`, 'content-length': String( e - s + 1 ) } ), body: MP4.subarray( s, e + 1 ) } );
				}
				return route.fulfill( { status: 200, headers: Object.assign( head, { 'content-length': String( size ) } ), body: MP4 } );
			}
			return route.fulfill( { status: 403, contentType: 'application/json', body: JSON.stringify( { error: { code: 403, message: 'The download quota for this file has been exceeded.', errors: [ { reason: 'downloadQuotaExceeded' } ] } } ) } );
		} );
		await ctx.route( /^https:\/\/drive\.google\.com\/thumbnail/, ( r ) => r.abort() );
		await ctx.route( /^https:\/\/drive\.google\.com\/file\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: DRIVE_STANDIN } ) );
		await ctx.route( /^https:\/\/iframe\.mediadelivery\.net\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: BUNNY_STANDIN } ) );
		return ctx;
	};
	const login = async ( ctx, user, pass ) => {
		const p = await ctx.newPage();
		await p.goto( BASE + '/wp-login.php', { waitUntil: 'domcontentloaded', timeout: 60000 } );
		await p.fill( '#user_login', user );
		await p.fill( '#user_pass', pass );
		await Promise.all( [ p.waitForNavigation( { timeout: 60000 } ).catch( () => {} ), p.click( '#wp-submit' ) ] );
		await p.close();
	};
	const panelState = ( page ) => page.evaluate( () => {
		const p = document.querySelector( '[data-amk-watch]' );
		const b = document.querySelector( 'form[data-amk-progress] button' );
		const n = document.querySelector( 'a[data-amk-next]' );
		return p ? {
			beats: +( p.getAttribute( 'data-amk-beats' ) || 0 ),
			tracking: p.getAttribute( 'data-amk-tracking' ),
			pct: +( p.getAttribute( 'data-amk-pct' ) || 0 ),
			msg: ( p.querySelector( '[data-amk-watch-msg]' ) || {} ).textContent || '',
			tag: !! p.querySelector( '.amk-watch__tag' ),
			bar: p.querySelector( '[data-amk-watch-bar]' ) ? p.querySelector( '[data-amk-watch-bar]' ).style.width : '',
			btnDisabled: b ? b.disabled : null,
			btnLocked: b ? b.classList.contains( 'is-locked' ) : null,
			btnDescribed: b ? b.getAttribute( 'aria-describedby' ) : '',
			next: n ? { href: n.getAttribute( 'href' ), locked: n.classList.contains( 'is-locked' ) } : null,
			resumed: ( document.querySelector( '[data-amk-player]' ) || { getAttribute: () => null } ).getAttribute( 'data-amk-resumed' ),
			blocked: p.getAttribute( 'data-amk-blocked-seek' ),
			ignored: p.getAttribute( 'data-amk-ignored' ),
		} : null;
	} );
	const waitBeat = async ( page, after, ms ) => {
		const end = Date.now() + ( ms || 20000 );
		while ( Date.now() < end ) {
			const s = await panelState( page );
			if ( s && s.beats > after ) {
				return s;
			}
			await sleep( 200 );
		}
		return panelState( page );
	};
	const plyrReady = ( page ) => page.waitForSelector( '[data-amk-player][data-amk-ready]', { timeout: 15000 } ).then( () => page.waitForFunction( () => {
		const p = document.querySelector( '[data-amk-watch]' );
		return p && p.getAttribute( 'data-amk-tracking' );
	}, null, { timeout: 5000 } ) ).catch( () => {} );
	// Play with the browser's own gesture (the big play button), then steer through Plyr.
	const play = async ( page, phone ) => {
		await page.waitForFunction( () => {
			const b = document.querySelector( '[data-amk-player]' );
			return b && b.amkPlyr && b.getAttribute( 'data-amk-ready' );
		}, null, { timeout: 20000 } );
		const big = page.locator( '.plyr__control--overlaid' ).first();
		if ( await big.isVisible().catch( () => false ) ) {
			await ( phone ? big.tap() : big.click() );
		} else {
			await page.evaluate( () => document.querySelector( '[data-amk-player]' ).amkPlyr.play() );
		}
		await page.waitForFunction( () => document.querySelector( '[data-amk-player]' ).amkPlyr.playing, null, { timeout: 10000 } );
	};
	const vid = ( page, fn, arg ) => page.evaluate( fn, arg );
	const until = ( page, t ) => page.waitForFunction( ( x ) => document.querySelector( '[data-amk-player]' ).amkPlyr.currentTime >= x, t, { timeout: 30000, polling: 50 } );
	const pause = ( page ) => vid( page, () => document.querySelector( '[data-amk-player]' ).amkPlyr.pause() );
	const ajax = ( page, data ) => page.evaluate( async ( d ) => {
		const fd = new FormData();
		Object.keys( d ).forEach( ( k ) => fd.append( k, d[ k ] ) );
		const r = await fetch( '/wp-admin/admin-ajax.php', { method: 'POST', credentials: 'same-origin', body: fd } );
		let j = null;
		try {
			j = await r.json();
		} catch ( e ) {}
		return { status: r.status, json: j };
	}, data );

	try {
		for ( const k of [ 'drv', 'next', 'est', 'bunny' ] ) {
			ok( ! ids[ k ].err, `Test lesson "${ k }" saved (${ ids[ k ].provider })` );
		}
		const browser = await chromium.launch();

		/* ---------------- Desktop: Drive in the AMK player ---------------- */
		console.log( '\ndesktop · Drive in the AMK player: 50% locked, 90% unlocked' );
		reset();
		let ctx = await newCtx( browser );
		await login( ctx, ENV.AMK_STUDENT_USER, ENV.AMK_STUDENT_PASS );
		let page = await ctx.newPage();
		await page.goto( ids.drv.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
		await plyrReady( page );
		let st = await panelState( page );
		ok( st && 'api' === st.tracking, `Panel under the video, tracking the AMK player (${ st && st.tracking })` );
		ok( st && st.btnDisabled && st.btnLocked && /amk-watch-msg-/.test( st.btnDescribed || '' ), '"Mark complete" locked before watching (disabled, lock, described by the message)' );
		ok( st && /^Press play: your progress is saved as you watch\. Watch at least 90% to complete this lesson\.$/.test( st.msg ), `First message: "${ st && st.msg }"` );
		await play( page, false );
		await until( page, 10.2 );
		await pause( page );
		st = await waitBeat( page, 0 );
		let w = row( 'drv' );
		ok( w.watched_seconds >= 9 && w.watched_seconds <= 11 && st.pct >= 45 && st.pct <= 55, `Half watched: ${ w.watched_seconds } s saved, ${ st.pct }% shown` );
		ok( /Watched 0:\d\d of 0:20 \(\d+%\)\. Watch at least 90% to complete this lesson\./.test( st.msg ), `Friendly line: "${ st.msg }"` );
		ok( st.btnDisabled, '"Mark complete" still locked at 50%' );
		const nonceLms = await page.evaluate( () => document.querySelector( 'form[data-amk-progress] [name="nonce"]' ).value );
		let r = await ajax( page, { action: 'amk_progress', lesson: ids.drv.id, done: 1, nonce: nonceLms } );
		ok( 403 === r.status && r.json && ! r.json.success && /90%/.test( ( r.json.data && r.json.data.message ) || '' ), `Server refuses "complete" at 50% (${ r.status })` );
		ok( ! row( 'drv' ).done, 'Lesson not complete' );
		await shot( page.locator( '.amk-player-main' ), 'desktop-50' );

		// Forged data: a browser that claims more than could have played is cut down; a repeated heartbeat changes nothing.
		const sess = await ajax( page, { action: 'amk_watch', op: 'start', lesson: ids.drv.id, nonce: await page.getAttribute( '[data-amk-watch]', 'data-amk-nonce' ) } );
		r = await ajax( page, { action: 'amk_watch', op: 'beat', lesson: ids.drv.id, nonce: await page.getAttribute( '[data-amk-watch]', 'data-amk-nonce' ), sid: sess.json.data.sid, seq: 1, ranges: JSON.stringify( [ [ 10, 20 ] ] ), percent: 100, watched: 20 } );
		w = row( 'drv' );
		ok( r.json && r.json.success && 'too-fast' === r.json.data.ignored && w.watched_seconds < 17, `Forged heartbeat (10 s of video straight after start, "percent: 100") cut down: ${ w.watched_seconds } s, ${ w.percent }%` );
		const before = w.watched_seconds;
		r = await ajax( page, { action: 'amk_watch', op: 'beat', lesson: ids.drv.id, nonce: await page.getAttribute( '[data-amk-watch]', 'data-amk-nonce' ), sid: sess.json.data.sid, seq: 1, ranges: JSON.stringify( [ [ 10, 20 ] ] ) } );
		ok( r.json && 'replay' === r.json.data.ignored && row( 'drv' ).watched_seconds === before, 'The same heartbeat sent again is ignored (replay)' );

		// Watch on to the end: 90% reached.
		reset();
		await page.reload( { waitUntil: 'domcontentloaded' } );
		await plyrReady( page );
		await play( page, false );
		await vid( page, () => {
			document.querySelector( '[data-amk-player]' ).amkPlyr.speed = 2;
		} );
		await page.waitForFunction( () => document.querySelector( '[data-amk-player]' ).amkPlyr.ended, null, { timeout: 30000 } );
		st = await waitBeat( page, 0 );
		w = row( 'drv' );
		ok( w.watched_seconds >= 18 && st.pct >= 90, `Watched at 2× to the end: ${ w.watched_seconds } s, ${ st.pct }% (2× counts)` );
		ok( ! st.btnDisabled && ! st.btnLocked, '"Mark complete" unlocked at 90%' );
		ok( /You can mark this lesson complete\./.test( st.msg ), `Message: "${ st.msg }"` );
		await page.click( 'form[data-amk-progress] button' );
		await page.waitForFunction( () => 'true' === document.querySelector( 'form[data-amk-progress] button' ).getAttribute( 'aria-pressed' ), null, { timeout: 10000 } );
		w = row( 'drv' );
		ok( w.done && 'student' === w.completion_method && w.completed_at, 'Completed by the student (saved with how and when)' );
		const bar = await page.evaluate( () => document.querySelector( '[data-amk-pct-label]' ).textContent );
		ok( /\d+% complete/.test( bar ) && ! /^0%/.test( bar ), `Course bar counts it: "${ bar }"` );
		await shot( page.locator( '.amk-player-main' ), 'desktop-90' );

		/* Forward seek does not count; faster than 2× does not count. */
		console.log( '\ndesktop · seeking forward, rewatching, speed' );
		reset();
		await page.reload( { waitUntil: 'domcontentloaded' } );
		await plyrReady( page );
		await play( page, false );
		await until( page, 3 );
		await vid( page, () => {
			document.querySelector( '[data-amk-player]' ).amkPlyr.currentTime = 15;
		} );
		await sleep( 300 );
		await until( page, 17 );
		await pause( page );
		st = await waitBeat( page, 0 );
		w = row( 'drv' );
		ok( w.watched_seconds >= 4 && w.watched_seconds <= 7, `Seeking from 0:03 to 0:15: only what played counts (${ w.watched_seconds } s, ranges ${ JSON.stringify( w.ranges ) })` );
		const beats1 = st.beats;
		await vid( page, () => {
			document.querySelector( '[data-amk-player]' ).amkPlyr.currentTime = 0;
		} );
		await play( page, false );
		await until( page, 3 );
		await pause( page );
		st = await waitBeat( page, beats1 );
		ok( row( 'drv' ).watched_seconds === w.watched_seconds, 'Watching 0:00–0:03 again adds nothing' );
		const beats2 = st.beats;
		await vid( page, () => {
			const v = document.querySelector( 'video.amk-player__video' );
			v.playbackRate = 4;
		} );
		await play( page, false );
		await sleep( 1500 );
		await pause( page );
		st = await waitBeat( page, beats2 );
		const w4 = row( 'drv' );
		ok( w4.watched_seconds <= w.watched_seconds + 1, `At 4× (not a player speed) nothing counts (${ w.watched_seconds } → ${ w4.watched_seconds } s)` );

		/* Resume. */
		console.log( '\ndesktop · resume' );
		reset();
		await page.reload( { waitUntil: 'domcontentloaded' } );
		await plyrReady( page );
		await play( page, false );
		await until( page, 8 );
		await pause( page );
		await waitBeat( page, 0 );
		const pos = row( 'drv' ).last_position;
		await page.reload( { waitUntil: 'domcontentloaded' } );
		await plyrReady( page );
		await page.waitForFunction( () => document.querySelector( '[data-amk-player]' ).hasAttribute( 'data-amk-resumed' ), null, { timeout: 8000 } ).catch( () => {} );
		st = await panelState( page );
		const cur = await vid( page, () => document.querySelector( '[data-amk-player]' ).amkPlyr.currentTime );
		ok( pos >= 7 && Math.abs( cur - pos ) <= 1 && st.resumed, `Opens again at the last position (${ pos } s → player at ${ cur.toFixed( 1 ) } s)` );

		/* Mute rule. */
		console.log( '\ndesktop · mute rule' );
		setRules( { watch_muted: '1' } );
		reset();
		await page.reload( { waitUntil: 'domcontentloaded' } );
		await plyrReady( page );
		await vid( page, () => {
			document.querySelector( '[data-amk-player]' ).amkPlyr.muted = true;
		} );
		await play( page, false );
		await until( page, 4 );
		await pause( page );
		await sleep( 1500 );
		w = row( 'drv' );
		ok( 0 === ( w.watched_seconds || 0 ), `Muted the whole time: nothing counts (${ w.watched_seconds || 0 } s)` );
		await vid( page, () => {
			const p = document.querySelector( '[data-amk-player]' ).amkPlyr;
			p.muted = false;
			p.volume = 1;
		} );
		await play( page, false );
		await until( page, 7 );
		await pause( page );
		await waitBeat( page, ( await panelState( page ) ).beats );
		w = row( 'drv' );
		ok( w.watched_seconds >= 6, `Once the sound is on, the muted part counts too (${ w.watched_seconds } s)` );
		setRules( { watch_muted: '0' } );

		/* Skipping ahead blocked. */
		console.log( '\ndesktop · skipping ahead blocked' );
		setRules( { watch_no_skip: '1' } );
		reset();
		await page.reload( { waitUntil: 'domcontentloaded' } );
		await plyrReady( page );
		await play( page, false );
		await until( page, 3 );
		await vid( page, () => {
			document.querySelector( '[data-amk-player]' ).amkPlyr.currentTime = 15;
		} );
		await sleep( 800 );
		const after = await vid( page, () => document.querySelector( '[data-amk-player]' ).amkPlyr.currentTime );
		st = await panelState( page );
		ok( after < 6 && st.blocked, `A jump to 0:15 goes back to the furthest point watched (${ after.toFixed( 1 ) } s)` );
		ok( await page.locator( '.amk-watch__noskip' ).isVisible(), 'The student is told why' );
		await vid( page, () => {
			document.querySelector( '[data-amk-player]' ).amkPlyr.currentTime = 1;
		} );
		await sleep( 500 );
		const back = await vid( page, () => document.querySelector( '[data-amk-player]' ).amkPlyr.currentTime );
		ok( back < 2, `Going back is allowed (${ back.toFixed( 1 ) } s)` );
		await pause( page );
		setRules( { watch_no_skip: '0' } );

		/* Lock Next lesson. */
		console.log( '\ndesktop · Lock Next lesson' );
		setRules( { watch_lock_next: '1' } );
		reset();
		await page.goto( ids.drv.url, { waitUntil: 'domcontentloaded' } );
		const goodNonce = await page.getAttribute( '[data-amk-watch]', 'data-amk-nonce' );
		await page.goto( ids.next.url, { waitUntil: 'domcontentloaded' } );
		ok( await page.locator( '.amk-player--sequence' ).isVisible() && 0 === await page.locator( 'video.amk-player__video' ).count() && 0 === await page.locator( '[data-amk-watch]' ).count(), 'The next lesson is locked until this one is complete (no video, no tracking on the page)' );
		r = await ajax( page, { action: 'amk_watch', op: 'start', lesson: ids.next.id, nonce: goodNonce } );
		ok( 403 === r.status && r.json && 'access' === r.json.data.code, `Heartbeat for the locked lesson refused with a valid nonce (${ r.status } ${ r.json && r.json.data.code })` );
		await page.goto( ids.drv.url, { waitUntil: 'domcontentloaded' } );
		await plyrReady( page );
		st = await panelState( page );
		ok( st.next && st.next.locked && ! st.next.href, '"Next lesson" locked on this lesson' );
		await play( page, false );
		await vid( page, () => {
			document.querySelector( '[data-amk-player]' ).amkPlyr.speed = 2;
		} );
		await page.waitForFunction( () => document.querySelector( '[data-amk-player]' ).amkPlyr.ended, null, { timeout: 30000 } );
		await waitBeat( page, 0 );
		await page.click( 'form[data-amk-progress] button' );
		await page.waitForFunction( () => ! document.querySelector( 'a[data-amk-next]' ).classList.contains( 'is-locked' ), null, { timeout: 10000 } ).catch( () => {} );
		st = await panelState( page );
		ok( st.next && ! st.next.locked && st.next.href === ids.next.url, '"Next lesson" opens as soon as the lesson is complete' );
		await page.goto( ids.next.url, { waitUntil: 'domcontentloaded' } );
		ok( 0 === await page.locator( '.amk-player--sequence' ).count() && 1 === await page.locator( '[data-amk-watch]' ).count(), 'The next lesson now plays' );
		setRules( { watch_lock_next: '0' } );

		/* Drive's own player: estimate. */
		console.log( '\ndesktop · Drive own player: Estimated (Drive)' );
		reset();
		await page.goto( ids.est.url, { waitUntil: 'domcontentloaded' } );
		await page.waitForSelector( '[data-amk-player][data-amk-fallback]', { timeout: 15000 } ).catch( () => {} );
		await page.waitForFunction( () => 'estimate' === document.querySelector( '[data-amk-watch]' ).getAttribute( 'data-amk-tracking' ), null, { timeout: 5000 } ).catch( () => {} );
		st = await panelState( page );
		ok( 'estimate' === st.tracking && st.tag, `The AMK player fell back to Drive's own player: tracked as an estimate, labelled "Estimated (Drive)" (${ st.tracking })` );
		ok( st.btnDisabled, '"Mark complete" locked at first' );
		st = await waitBeat( page, 0, 25000 );
		w = row( 'est' );
		ok( w.est_seconds >= 9 && w.estimated && st.pct >= 90, `After a heartbeat: ${ w.est_seconds } s page time counted (estimated), ${ st.pct }%` );
		ok( /Time on this video \(estimated\)/.test( st.msg ) && ! st.btnDisabled, `Honest line and "Mark complete" unlocked: "${ st.msg }"` );
		await shot( page.locator( '.amk-player-main' ), 'desktop-estimate' );
		reset();
		setRules( { watch_drive_manual: '1' } );
		await page.reload( { waitUntil: 'domcontentloaded' } );
		st = await panelState( page );
		ok( ! st.btnDisabled, 'With "Allow manual completion for Drive lessons" on, "Mark complete" is open straight away' );
		setRules( { watch_drive_manual: '0' } );

		/* Bunny (stand-in speaking player.js). */
		console.log( '\ndesktop · Bunny Stream (player.js stand-in)' );
		reset();
		await page.goto( ids.bunny.url, { waitUntil: 'domcontentloaded' } );
		const bframe = page.frameLocator( 'iframe[src*="mediadelivery.net"]' );
		await page.waitForFunction( () => 'api' === document.querySelector( '[data-amk-watch]' ).getAttribute( 'data-amk-tracking' ), null, { timeout: 8000 } ).catch( () => {} );
		const f = page.frames().find( ( x ) => x.url().includes( 'mediadelivery.net' ) );
		await page.waitForTimeout( 1500 );
		const want = f ? await f.evaluate( () => window.amkState().want ) : [];
		ok( want.includes( 'timeupdate' ) && want.includes( 'pause' ), `The page asked Bunny's player for its events (${ want.join( ', ' ) })` );
		await f.evaluate( () => window.amkPlay( 1 ) );
		await sleep( 6000 );
		await f.evaluate( () => window.amkPause() );
		st = await waitBeat( page, 0 );
		w = row( 'bunny' );
		ok( w.watched_seconds >= 5 && w.watched_seconds <= 7, `Bunny: ${ w.watched_seconds } s watched` );
		const rep30 = wp( `echo wp_json_encode( get_post_meta( ${ ids.bunny.id }, '_amk_duration_reported', true ) );` );
		ok( /30/.test( rep30 ) && 0 === row( 'bunny' ).duration, `The length Bunny's player reports (0:30) is noted, and saved only once a second student's player agrees (or Bunny's API answers): ${ rep30 }` );
		const beatsB = st.beats;
		await f.evaluate( () => window.amkSeek( 20 ) );
		await f.evaluate( () => window.amkPlay( 1 ) );
		await sleep( 2500 );
		await f.evaluate( () => window.amkPause() );
		await waitBeat( page, beatsB );
		const wb = row( 'bunny' );
		ok( wb.watched_seconds - w.watched_seconds <= 3, `Bunny: a jump to 0:20 adds only what played after it (${ w.watched_seconds } → ${ wb.watched_seconds } s)` );
		void bframe;

		/* Heartbeat access checks. */
		console.log( '\nheartbeat access' );
		const n = await ( async () => {
			await page.goto( ids.drv.url, { waitUntil: 'domcontentloaded' } );
			return page.getAttribute( '[data-amk-watch]', 'data-amk-nonce' );
		} )();
		r = await ajax( page, { action: 'amk_watch', op: 'start', lesson: ids.drv.id, nonce: 'wrong' } );
		ok( 403 === r.status && 'nonce' === r.json.data.code, `Wrong nonce refused (${ r.status })` );
		const guest = await newCtx( browser );
		const gp = await guest.newPage();
		await gp.goto( ids.drv.url, { waitUntil: 'domcontentloaded' } );
		ok( 0 === await gp.locator( '[data-amk-watch]' ).count(), 'No watch panel for visitors who are not logged in' );
		r = await ajax( gp, { action: 'amk_watch', op: 'start', lesson: ids.drv.id, nonce: n } );
		ok( 403 === r.status && 'login' === r.json.data.code, `Heartbeat from a visitor who is not logged in refused (${ r.status })` );
		await guest.close();
		await ctx.close();

		/* Phones: layout of the new messages. */
		for ( const [ dname, engine, dev ] of [ [ 'android-chromium', chromium, devices[ 'Pixel 7' ] ], [ 'iphone15-webkit', webkit, devices[ 'iPhone 15' ] ] ] ) {
			console.log( `\n${ dname } · layout` );
			let b2 = browser;
			if ( engine !== chromium ) {
				try {
					b2 = await engine.launch();
				} catch ( e ) {
					note( dname + ': browser not available here' );
					continue;
				}
			}
			reset();
			const pc = await newCtx( b2, dev );
			await login( pc, ENV.AMK_STUDENT_USER, ENV.AMK_STUDENT_PASS );
			const pp = await pc.newPage();
			await pp.goto( ids.drv.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
			await plyrReady( pp );
			wp( `$w = AMK_Watch::get( ${ ids.student }, ${ ids.drv.id } ); $w['ranges'] = array( array( 0, 14 ) ); $w['user_id'] = ${ ids.student }; $w['lesson_id'] = ${ ids.drv.id }; $w['course_id'] = ${ ids.course }; $w = AMK_Watch::recount( $w, 20 ); AMK_Watch::put( $w ); echo 'ok';` );
			await pp.reload( { waitUntil: 'domcontentloaded' } );
			await plyrReady( pp );
			const lay = await pp.evaluate( () => {
				const vw = document.documentElement.clientWidth;
				const p = document.querySelector( '[data-amk-watch]' ).getBoundingClientRect();
				const m = document.querySelector( '[data-amk-watch-msg]' );
				const b = document.querySelector( 'form[data-amk-progress] button' ).getBoundingClientRect();
				const v = document.querySelector( '[data-amk-player]' ).getBoundingClientRect();
				return { vw, sw: document.documentElement.scrollWidth, p: [ p.left, p.right, p.top ], vb: v.bottom, msg: m.textContent, fs: parseFloat( getComputedStyle( m ).fontSize ), b: [ b.left, b.right, b.height ] };
			} );
			ok( lay.sw <= lay.vw + 1, `No sideways scrolling (${ lay.sw } ≤ ${ lay.vw })` );
			ok( lay.p[ 0 ] >= 0 && lay.p[ 1 ] <= lay.vw + 0.5 && lay.p[ 2 ] >= lay.vb - 1, `Panel fits the screen under the video (${ lay.p.map( Math.round ).join( ', ' ) })` );
			ok( /Watched 0:14 of 0:20 \(70%\)\. Watch at least 90% to complete this lesson\./.test( lay.msg ) && lay.fs >= 13, `Message readable: "${ lay.msg }" (${ lay.fs }px)` );
			ok( lay.b[ 2 ] >= 44 && lay.b[ 1 ] - lay.b[ 0 ] >= lay.vw * 0.6, `"Mark complete" is a full-width touch target (${ Math.round( lay.b[ 1 ] - lay.b[ 0 ] ) }×${ Math.round( lay.b[ 2 ] ) })` );
			await shot( pp.locator( '.amk-player-main' ), dname );
			await pc.close();
			if ( b2 !== browser ) {
				await b2.close();
			}
		}

		/* Admin report. */
		if ( ENV.AMK_ADMIN_USER && ENV.AMK_ADMIN_PASS ) {
			console.log( '\nAMK Students → Progress' );
			reset();
			wp( `
				$w = AMK_Watch::get( ${ ids.student }, ${ ids.drv.id } ); $w['ranges'] = array( array( 0, 10 ) ); $w['last_watched'] = $w['first_watched'] = current_time( 'mysql', true ); $w = AMK_Watch::recount( $w, 20 ); AMK_Watch::put( $w );
				AMK_Watch::set_complete( ${ ids.student }, ${ ids.drv.id }, true, 'admin' );
				$e = AMK_Watch::get( ${ ids.student }, ${ ids.est.id } ); $e['est_seconds'] = 6; $e['last_watched'] = $e['first_watched'] = current_time( 'mysql', true ); $e = AMK_Watch::recount( $e, 10 ); AMK_Watch::put( $e );
				echo 'ok';` );
			const ac = await newCtx( browser );
			await login( ac, ENV.AMK_ADMIN_USER, ENV.AMK_ADMIN_PASS );
			const ap = await ac.newPage();
			await ap.goto( BASE + '/wp-admin/admin.php?page=amk-progress&student=' + ids.student + '&course=' + ids.course, { waitUntil: 'load', timeout: 60000 } );
			const rep = await ap.evaluate( () => document.querySelector( '.amk-progress-admin' ).innerText );
			ok( /Watch test: Drive in the AMK player/.test( rep ) && /0:10/.test( rep ) && /50%/.test( rep ) && /By an admin/.test( rep ), 'Lesson row: length, watched, %, completed by an admin' );
			ok( /Skipped:\s*Marked complete by an admin at 50%/.test( rep ), '⚠️ Skipped flag for a lesson completed below the minimum' );
			ok( /Estimated \(Drive\)/.test( rep ), '"Estimated (Drive)" label on the Drive estimate' );
			await shot( ap.locator( '.amk-progress-admin' ), 'admin-report' );
			const csvUrl = await ap.getAttribute( 'a[href*="amk_progress_csv"]', 'href' );
			const resp = await ap.request.get( csvUrl );
			const csv = ( await resp.text() ).replace( /^\uFEFF/, '' );
			ok( 200 === resp.status() && /text\/csv/.test( resp.headers()[ 'content-type' ] || '' ) && /^student,email,class_groups,course,lesson,length,watched,percent,estimated/.test( csv ), 'CSV download (header row)' );
			const line = ( csv.split( '\n' ).find( ( l ) => l.includes( 'Watch test: Drive in the AMK player' ) ) || '' );
			ok( /,0:20,0:10,50,/.test( line ) && /Estimated \(Drive\)/.test( csv ), 'CSV rows: watched, %, estimate label — ' + line.slice( 0, 160 ) );
			const bad = await ap.request.get( csvUrl.replace( /_wpnonce=[^&]+/, '_wpnonce=wrong' ) );
			ok( 200 !== bad.status() || ! /^student,/.test( await bad.text() ), 'CSV refused with a wrong nonce' );
			// Reset from the report.
			ap.on( 'dialog', ( d ) => d.accept() );
			await Promise.all( [ ap.waitForNavigation( { timeout: 30000 } ), ap.locator( 'form.amk-inline:has(input[name="op"][value="reset"]):has(input[name="lesson"][value="' + ids.drv.id + '"]) button' ).click() ] );
			w = row( 'drv' );
			const notice = await ap.locator( '.notice-success' ).first().innerText().catch( () => '' );
			ok( ! w.exists && ! w.done && /Progress reset/.test( notice ), `An admin can reset a student's lesson (watched time and completion gone; exists ${ w.exists }, done ${ w.done }, "${ notice.trim() }")` );
			await ac.close();
		} else {
			note( 'AMK_ADMIN_USER / AMK_ADMIN_PASS not given: the report was not checked' );
		}
		await browser.close();
	} catch ( e ) {
		fails.push( 'Test stopped: ' + e.message.split( '\n' )[ 0 ] );
		console.log( e );
	} finally {
		wp( `
			update_option( AMK_Settings::OPTION, json_decode( ${ JSON.stringify( backup ) }, true ) );
			foreach ( get_posts( array( 'post_type' => 'amk_lesson', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_amk_course_id', 'meta_value' => ${ ids.course } ) ) as $l ) { AMK_Watch::reset( ${ ids.student }, $l ); wp_delete_post( $l, true ); }
			wp_delete_post( ${ ids.course }, true ); echo 'ok';` );
	}
	console.log( `\n${ pass } of ${ pass + fails.length } checks passed.` );
	if ( notes.length ) {
		console.log( 'Notes:\n - ' + notes.join( '\n - ' ) );
	}
	if ( fails.length ) {
		console.log( 'FAILED:\n - ' + fails.join( '\n - ' ) );
		process.exit( 1 );
	}
} )();
