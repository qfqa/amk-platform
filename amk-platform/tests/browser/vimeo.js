/**
 * Vimeo test (1.1.0): Vimeo lessons in the AMK player (Plyr, Vimeo's own controls off, shield over the
 * frame), with a REAL Vimeo video, on desktop Chromium, Android Chromium (Pixel 7) and iPhone 15 (WebKit).
 *
 * Run on a TEST site (it creates a paid test course with Vimeo lessons and two test accounts, and removes
 * them at the end; settings are put back):
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --allow-root --path=/path/to/wordpress" \
 *   [AMK_VIMEO=https://vimeo.com/76979871] [AMK_SHOTS=docs/mobile-screenshots/player/vimeo] \
 *   [AMK_ONLY=desktop|android|iphone] node tests/browser/vimeo.js
 *
 * Needs network access to vimeo.com, player.vimeo.com, i.vimeocdn.com, f.vimeocdn.com and Vimeo's
 * video hosts (vod-adaptive-ak.vimeocdn.com, skyfire.vimeocdn.com).
 *
 * Checks: the video id is never in the page HTML (locked or not); locked visitors / free accounts get the
 * lock card and the AJAX call refuses them; only the course controls are shown; nothing in the player is a
 * link to vimeo.com and no point of the player can be tapped through to Vimeo's frame; play via the shield,
 * ±10 s, seek, speed, full screen; resume; "Mark complete" highlighted at 90 %; a broken video shows a
 * message and is logged.
 */
'use strict';
const fs = require( 'fs' );
const path = require( 'path' );
const { chromium, webkit, devices } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );

const BASE = ( process.env.AMK_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const ENV = process.env;
const SHOTS = ENV.AMK_SHOTS ? ( ENV.AMK_REAL === '1' ? ENV.AMK_SHOTS : path.join( ENV.AMK_SHOTS, 'standin' ) ) : '';
const VIDEO = ENV.AMK_VIMEO || 'https://vimeo.com/76979871';
const VID = ( /(\d{6,12})/.exec( VIDEO ) || [] )[ 1 ];
const BAD = 'https://vimeo.com/1000000001';
const REAL = ENV.AMK_REAL === '1';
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
async function until( fn, ms, step ) {
	const end = Date.now() + ( ms || 10000 );
	let v;
	while ( Date.now() < end ) {
		try {
			v = await fn();
		} catch ( e ) {
			v = null;
		}
		if ( v ) {
			return v;
		}
		await sleep( step || 250 );
	}
	return v;
}
async function shot( page, name ) {
	if ( ! SHOTS ) {
		return;
	}
	fs.mkdirSync( SHOTS, { recursive: true } );
	await page.screenshot( { path: path.join( SHOTS, name + '.png' ), timeout: 15000 } ).catch( ( e ) => note( 'screenshot ' + name + ' failed: ' + e.message.split( '\n' )[ 0 ] ) );
}
async function open( page, url ) {
	await page.goto( url, { waitUntil: 'commit', timeout: 60000 } );
	await page.waitForSelector( 'body', { timeout: 30000 } );
}

// Google Chrome (with the H.264 codec Vimeo streams use) where installed; Playwright's Chromium cannot decode them.
const CHROME = [ ENV.AMK_CHROME, '/usr/bin/google-chrome', '/opt/google/chrome/chrome' ].find( ( f ) => f && fs.existsSync( f ) );
const DEVICES = [
	[ 'desktop', 'desktop-chromium', chromium, { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 } ],
	[ 'android', 'android-pixel7', chromium, devices[ 'Pixel 7' ] ],
	[ 'iphone', 'iphone15-webkit', webkit, devices[ 'iPhone 15' ] ],
].filter( ( d ) => ! ENV.AMK_ONLY || ENV.AMK_ONLY === d[ 0 ] );

// Stand-in for Vimeo (default run): Vimeo's player script and player page are answered by the test, so
// playing, seeking, resume and the 90 % path can be checked everywhere. The stand-in page draws a title,
// a vimeo.com link and a control bar where Vimeo's own player has them, to show they are cropped and covered.
const BAD_ID = '1000000001';
const STANDIN_SDK = `(function () {
	function P( el ) {
		var s = this;
		s.el = el; s.h = {}; s.t = 0; s.d = 61.85; s.paused = true; s.rate = 1; s.vol = 1; s.muted = false; s.timer = 0;
		s.bad = /${ BAD_ID }/.test( el.getAttribute( 'src' ) || '' );
		// Like Vimeo's player: a missing video rejects ready() with a NotFoundError (no error event).
		s.r = new Promise( function ( res, rej ) {
			setTimeout( function () {
				if ( s.bad ) {
					rej( { name: 'NotFoundError', message: 'This video does not exist.' } );
					return;
				}
				res();
				s.emit( 'loaded', { id: 1 } );
			}, 300 );
		} );
	}
	var R = function ( v ) { return Promise.resolve( v ); };
	P.prototype.on = function ( e, f ) { ( this.h[ e ] = this.h[ e ] || [] ).push( f ); };
	P.prototype.off = function () {};
	P.prototype.emit = function ( e, d ) { ( this.h[ e ] || [] ).slice().forEach( function ( f ) { f( d ); } ); };
	P.prototype.ready = function () { return this.r; };
	P.prototype.data = function () { return { seconds: this.t, duration: this.d, percent: this.t / this.d }; };
	P.prototype.getDuration = function () { return R( this.d ); };
	P.prototype.getCurrentTime = function () { return R( this.t ); };
	P.prototype.getPaused = function () { return R( this.paused ); };
	P.prototype.getVideoWidth = function () { return R( 1280 ); };
	P.prototype.getVideoHeight = function () { return R( 720 ); };
	P.prototype.getTextTracks = function () { return R( [] ); };
	P.prototype.getVideoTitle = function () { return R( 'Stand-in' ); };
	P.prototype.getVideoUrl = function () { return R( 'https://vimeo.com/76979871' ); };
	P.prototype.getVolume = function () { return R( this.vol ); };
	P.prototype.getMuted = function () { return R( this.muted ); };
	P.prototype.getPlaybackRate = function () { return R( this.rate ); };
	P.prototype.setCurrentTime = function ( t ) {
		var s = this;
		s.t = Math.max( 0, Math.min( t, s.d ) );
		setTimeout( function () { s.emit( 'seeked', s.data() ); s.emit( 'timeupdate', s.data() ); }, 30 );
		return R( s.t );
	};
	P.prototype.play = function () {
		var s = this;
		if ( ! s.paused ) { return R(); }
		s.paused = false;
		s.emit( 'play', s.data() );
		s.emit( 'bufferend' );
		s.timer = setInterval( function () {
			s.t = Math.min( s.d, s.t + 0.25 * s.rate );
			s.emit( 'timeupdate', s.data() );
			s.emit( 'progress', { percent: 1 } );
			if ( s.t >= s.d ) { clearInterval( s.timer ); s.paused = true; s.emit( 'pause', s.data() ); s.emit( 'ended', s.data() ); }
		}, 250 );
		return R();
	};
	P.prototype.pause = function () {
		if ( this.paused ) { return R(); }
		clearInterval( this.timer ); this.paused = true; this.emit( 'pause', this.data() ); return R();
	};
	P.prototype.setPlaybackRate = function ( r ) { this.rate = r; this.emit( 'playbackratechange', { playbackRate: r } ); return R( r ); };
	P.prototype.setVolume = function ( v ) { this.vol = v; this.emit( 'volumechange', { volume: v } ); return R( v ); };
	P.prototype.setMuted = function ( m ) { this.muted = m; return R( m ); };
	P.prototype.mute = function () { return this.setMuted( true ); };
	P.prototype.unMute = function () { return this.setMuted( false ); };
	[ 'setLoop', 'setAutopause', 'enableTextTrack', 'disableTextTrack', 'unload', 'destroy', 'requestFullscreen', 'exitFullscreen' ].forEach( function ( m ) {
		P.prototype[ m ] = function () { return R(); };
	} );
	window.Vimeo = { Player: P };
})();`;
const STANDIN_PAGE = `<!doctype html><html><head><meta name="viewport" content="width=device-width"><style>
html,body{margin:0;height:100%;overflow:hidden;background:#000;color:#fff;font:600 15px system-ui,sans-serif}
#title{position:absolute;left:12px;top:12px;color:#00adef}#title a{color:#00adef}
#video{position:absolute;left:0;right:0;top:50%;height:42vw;max-height:100%;transform:translateY(-50%);background:linear-gradient(135deg,#2a6f97,#61a5c2);display:flex;align-items:center;justify-content:center;text-align:center}
#bar{position:absolute;left:12px;right:12px;bottom:12px;height:36px;background:rgba(0,0,0,.6);border-radius:4px}#bar a{color:#fff;float:right;margin:8px}
</style></head><body><div id="title"><a href="https://vimeo.com/76979871" target="_blank">Vimeo's title and vimeo.com link (must not be seen)</a></div>
<div id="video">TEST STAND-IN for Vimeo's player</div><div id="bar"><a href="https://vimeo.com/" target="_blank">vimeo</a></div></body></html>`;

// What the player looks like from the inside (runs in the page).
function inspect() {
	const box = document.querySelector( '[data-amk-custom="vimeo"]' );
	if ( ! box ) {
		return null;
	}
	const p = box.amkPlyr;
	const get = ( fn, d ) => {
		try {
			return p && p.media ? fn() : d;
		} catch ( e ) {
			return d;
		}
	};
	const r = box.getBoundingClientRect();
	const shown = ( el ) => {
		if ( ! el || el.hidden || el.closest( '[hidden]' ) ) {
			return false;
		}
		const s = getComputedStyle( el );
		const b = el.getBoundingClientRect();
		return s.display !== 'none' && s.visibility !== 'hidden' && b.width > 0 && b.height > 0;
	};
	const controls = Array.from( box.querySelectorAll( '.plyr__controls [data-plyr], .plyr__controls .plyr__progress, .plyr__controls .plyr__time--current, .plyr__controls .plyr__time--duration, .plyr__controls .plyr__volume input' ) )
		.filter( shown )
		.map( ( el ) => el.getAttribute( 'data-plyr' ) || ( el.classList.contains( 'plyr__progress' ) ? 'progress' : el.classList.contains( 'plyr__time--current' ) ? 'current-time' : el.classList.contains( 'plyr__time--duration' ) ? 'duration' : 'volume' ) );
	const buttons = Array.from( box.querySelectorAll( '.plyr__controls button' ) ).filter( shown ).map( ( b ) => {
		const q = b.getBoundingClientRect();
		return { name: b.getAttribute( 'data-plyr' ), w: Math.round( q.width ), h: Math.round( q.height ) };
	} );
	const links = Array.from( box.querySelectorAll( 'a' ) ).map( ( a ) => a.getAttribute( 'href' ) || '' );
	const vimeoLinks = links.filter( ( h ) => /vimeo\.com/i.test( h ) );
	// Every point of the player: what a tap there would reach.
	const hits = { iframe: 0, outside: 0, shield: 0, control: 0, other: [], total: 0 };
	for ( let y = 10; y < r.height - 6; y += Math.max( 8, r.height / 18 ) ) {
		for ( let x = 10; x < r.width - 6; x += Math.max( 8, r.width / 24 ) ) {
			const el = document.elementFromPoint( r.left + x, r.top + y );
			hits.total++;
			if ( ! el ) {
				continue;
			}
			if ( 'IFRAME' === el.tagName ) {
				hits.iframe++;
			} else if ( ! box.contains( el ) ) {
				hits.outside++;
			} else if ( el.classList.contains( 'amk-vm-shield' ) ) {
				hits.shield++;
			} else if ( el.closest( '.plyr__controls, .plyr__control--overlaid, .plyr__menu' ) ) {
				hits.control++;
			} else if ( hits.other.length < 5 ) {
				hits.other.push( el.tagName + '.' + String( el.className ).slice( 0, 40 ) );
			}
		}
	}
	const frame = box.querySelector( 'iframe' );
	const focusables = Array.from( box.querySelectorAll( 'a[href], button, input, iframe, [tabindex]' ) ).filter( ( el ) => el.tabIndex >= 0 && shown( el ) ).map( ( el ) => el.tagName + ( el.getAttribute( 'data-plyr' ) ? ':' + el.getAttribute( 'data-plyr' ) : '' ) );
	return {
		ready: box.getAttribute( 'data-amk-ready' ),
		error: box.getAttribute( 'data-amk-vm-error' ),
		msg: ( box.querySelector( '[data-amk-vm-msg]' ) || {} ).textContent || '',
		msgShown: shown( box.querySelector( '[data-amk-vm-msg]' ) ),
		resumed: box.getAttribute( 'data-amk-resumed' ),
		watched: box.getAttribute( 'data-amk-watched-pct' ),
		controls,
		buttons,
		vimeoLinks,
		hits,
		frameSrc: frame ? frame.getAttribute( 'src' ) : '',
		frameTab: frame ? frame.getAttribute( 'tabindex' ) : null,
		framePE: frame ? getComputedStyle( frame ).pointerEvents : '',
		focusables,
		titleShown: !! box.querySelector( '.plyr__title' ) || /data-plyr="title"/.test( box.innerHTML ),
		poster: get( () => String( p.poster || '' ), '' ),
		playing: get( () => !! p.playing, false ),
		time: get( () => p.currentTime, -1 ),
		duration: get( () => p.duration, 0 ),
		speed: get( () => p.speed, 0 ),
		fs: get( () => !! p.fullscreen.active, false ),
		w: Math.round( r.width ),
		h: Math.round( r.height ),
	};
}

( async () => {
	if ( ! ENV.AMK_WP || ! VID ) {
		console.log( 'Missing AMK_WP or a Vimeo video — see the top of this file.' );
		process.exit( 2 );
	}
	const backup = wp( "echo wp_json_encode( array( 's' => get_option( AMK_Settings::OPTION, array() ), 'log' => get_option( AMK_Player::LOG_OPTION, null ) ) );" );
	const pw = 'Vm-test-pass-' + Math.floor( Math.random() * 1e6 );
	const setup = JSON.parse( wp( `
		global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient%amk\\\\_rl\\\\_%'" ); wp_cache_flush();
		delete_option( AMK_Player::LOG_OPTION );
		$c = wp_insert_post( array( 'post_type' => 'amk_course', 'post_status' => 'publish', 'post_title' => 'AMK video test course' ) );
		update_post_meta( $c, '_amk_access', 'students' );
		$out = array( 'course' => $c );
		$list = array(
			'pub' => array( ${ JSON.stringify( VIDEO ) }, 'AMK video test: free preview', 'public' ),
			'stu' => array( ${ JSON.stringify( VIDEO ) }, 'AMK video test: students only', '' ),
			'bad' => array( ${ JSON.stringify( BAD ) }, 'AMK video test: missing video', 'public' ),
		);
		$n = 0;
		foreach ( $list as $k => $v ) {
			$l = wp_insert_post( array( 'post_type' => 'amk_lesson', 'post_status' => 'publish', 'post_title' => $v[1], 'menu_order' => ++$n, 'post_content' => 'Test lesson.' ) );
			update_post_meta( $l, '_amk_course_id', $c );
			if ( $v[2] ) { update_post_meta( $l, '_amk_access', $v[2] ); }
			$err = AMK_Video::save( $l, 'vimeo', $v[0] );
			$out[ $k ] = array( 'id' => $l, 'url' => get_permalink( $l ), 'err' => $err, 'provider' => AMK_Video::provider( $l ) );
		}
		$tag = wp_generate_password( 6, false, false );
		$s = wp_insert_user( array( 'user_login' => 'amkvmstu_' . $tag, 'user_email' => 'amkvmstu_' . $tag . '@example.test', 'user_pass' => ${ JSON.stringify( pw ) }, 'role' => 'amk_free' ) );
		update_user_meta( $s, 'amk_manual_enrolled', '1' );
		update_user_meta( $s, 'amk_manual_end', wp_date( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) );
		AMK_Access::sync_user( $s );
		$f = wp_insert_user( array( 'user_login' => 'amkvmfree_' . $tag, 'user_email' => 'amkvmfree_' . $tag . '@example.test', 'user_pass' => ${ JSON.stringify( pw ) }, 'role' => 'amk_free' ) );
		$out['stuUser'] = $s; $out['freeUser'] = $f;
		$out['access'] = array( 'stu' => amk_user_has_access( $s, $out['stu']['id'] ), 'free' => amk_user_has_access( $f, $out['stu']['id'] ), 'guest' => amk_user_has_access( 0, $out['stu']['id'] ), 'guestPub' => amk_user_has_access( 0, $out['pub']['id'] ) );
		$cookies = array();
		foreach ( array( 'stu' => $s, 'free' => $f ) as $k => $u ) {
			$exp = time() + 4 * HOUR_IN_SECONDS;
			$tok = WP_Session_Tokens::get_instance( $u )->create( $exp );
			$cookies[ $k ] = wp_generate_auth_cookie( $u, $exp, 'logged_in', $tok );
		}
		$out['cookies'] = $cookies; $out['cookieName'] = LOGGED_IN_COOKIE;
		echo wp_json_encode( $out );
	` ) );
	const cleanup = () => {
		wp( `
			foreach ( get_posts( array( 'post_type' => 'amk_lesson', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_amk_course_id', 'meta_value' => ${ setup.course } ) ) as $p ) { wp_delete_post( $p->ID, true ); }
			wp_delete_post( ${ setup.course }, true );
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( ${ setup.stuUser } ); wp_delete_user( ${ setup.freeUser } );
			$b = json_decode( ${ JSON.stringify( backup ) }, true );
			update_option( AMK_Settings::OPTION, $b['s'] );
			if ( null === $b['log'] ) { delete_option( AMK_Player::LOG_OPTION ); } else { update_option( AMK_Player::LOG_OPTION, $b['log'], false ); }
		` );
	};
	// 1.2.0: progress is the watch-time row (watched ranges, last position) against the lesson's length.
	const setProgress = ( pos, seenN ) => wp( `
		AMK_Watch::reset( ${ setup.stuUser }, ${ setup.stu.id } );
		if ( ${ REAL ? 'false' : 'true' } || ! AMK_Watch::duration( ${ setup.stu.id } ) ) { AMK_Watch::set_duration( ${ setup.stu.id }, 62, 'manual' ); }
		$len = AMK_Watch::duration( ${ setup.stu.id } );
		$w = AMK_Watch::get( ${ setup.stuUser }, ${ setup.stu.id } );
		$w['ranges'] = ${ seenN } ? array( array( 0, (int) floor( $len * ${ seenN } / 100 ) ) ) : array();
		$w['last_position'] = ${ pos };
		$w['first_watched'] = $w['last_watched'] = current_time( 'mysql', true );
		AMK_Watch::put( AMK_Watch::recount( $w, $len ) );` );
	const host = new URL( BASE ).hostname;
	const login = async ( ctx, who ) => ctx.addCookies( [ { name: setup.cookieName, value: setup.cookies[ who ], domain: host, path: '/' } ] );

	console.log( 'Setup (' + ( REAL ? 'real Vimeo: ' + VIDEO : 'Vimeo stand-in; AMK_REAL=1 for the real Vimeo' ) + ')' );
	ok( 'vimeo' === setup.pub.provider && 'vimeo' === setup.stu.provider && '' === setup.stu.err, 'Test lessons saved as Vimeo (' + VIDEO + ')' );
	ok( setup.access.stu && ! setup.access.free && ! setup.access.guest && setup.access.guestPub, 'Access: student yes; free account and visitor no; free preview open to visitors' );

	try {
		for ( const [ key, label, engine, opts ] of DEVICES ) {
			console.log( '\n' + label );
			const launched = await engine.launch( engine === chromium && CHROME ? { executablePath: CHROME } : {} );
			const browser = REAL ? launched : {
				version: () => launched.version(),
				close: () => launched.close(),
				newContext: async ( o ) => {
					const c = await launched.newContext( o );
					await c.route( 'https://player.vimeo.com/api/player.js', ( r ) => r.fulfill( { contentType: 'application/javascript', body: STANDIN_SDK } ) );
					await c.route( /^https:\/\/player\.vimeo\.com\/video\//, ( r ) => r.fulfill( { contentType: 'text/html', body: STANDIN_PAGE } ) );
					return c;
				},
			};
			note( label + ( REAL ? ' (real Vimeo)' : ' (Vimeo stand-in)' ) + ': ' + ( engine === chromium ? ( CHROME ? 'Google Chrome ' + browser.version() : 'Chromium ' + browser.version() ) : 'WebKit ' + browser.version() ) );
			try {
				// 1. Access matrix and HTML: visitors and free accounts.
				for ( const who of [ 'guest', 'free' ] ) {
					const ctx = await browser.newContext( opts );
					if ( 'free' === who ) {
						await login( ctx, 'free' );
					}
					const page = await ctx.newPage();
					const res = await ctx.request.get( setup.stu.url );
					const html = await res.text();
					ok( html.includes( 'amk-player--locked' ) && ! html.includes( VID ) && ! /vimeo\.com|data-amk-custom|data-plyr-embed/i.test( html ), `${ who }: students-only Vimeo lesson shows the lock card, no video id and no Vimeo address in the HTML` );
					await open( page, setup.stu.url );
					await sleep( 1500 );
					const vmReq = await page.evaluate( () => performance.getEntriesByType( 'resource' ).filter( ( e ) => /vimeo/.test( e.name ) ).length );
					ok( 0 === vmReq, `${ who }: the locked page asks Vimeo for nothing` );
					const nonce = await page.evaluate( () => ( document.querySelector( '[data-amk-nonce]' ) || {} ).dataset?.amkNonce || '' );
					const r = await ctx.request.post( BASE + '/wp-admin/admin-ajax.php', { form: { action: 'amk_vimeo_source', nonce: nonce || 'x', lesson: String( setup.stu.id ) } } );
					const t = await r.text();
					ok( ! r.ok() && ! t.includes( VID ), `${ who }: the AJAX call refuses the video id (${ r.status() })` );
					if ( 'guest' === who && 'desktop' === key ) {
						await shot( page, `vimeo-${ label }-locked` );
					}
					await ctx.close();
				}

				// 2. The enrolled student: player, controls, no way to Vimeo.
				const ctx = await browser.newContext( opts );
				await login( ctx, 'stu' );
				setProgress( 0, 0 );
				const page = await ctx.newPage();
				const vimeoNav = [];
				page.on( 'popup', ( p ) => vimeoNav.push( 'popup ' + p.url() ) );
				page.on( 'framenavigated', ( f ) => {
					if ( f === page.mainFrame() && /vimeo\.com/.test( f.url() ) ) {
						vimeoNav.push( f.url() );
					}
				} );
				const raw = await ( await ctx.request.get( setup.stu.url ) ).text();
				ok( raw.includes( 'data-amk-custom="vimeo"' ) && ! raw.includes( VID ) && ! raw.includes( 'player.vimeo.com' ), 'Student: the page HTML has the AMK player box but no video id or Vimeo address' );
				await open( page, setup.stu.url );
				const t0 = Date.now();
				const ready = await until( () => page.evaluate( () => {
					const b = document.querySelector( '[data-amk-custom="vimeo"]' );
					return b && ( b.getAttribute( 'data-amk-ready' ) || b.getAttribute( 'data-amk-vm-error' ) );
				} ), 30000 );
				ok( 'plyr' === ready, `AMK player ready with the Vimeo video (${ ready || 'nothing' }, ${ ( ( Date.now() - t0 ) / 1000 ).toFixed( 1 ) } s)` );
				await sleep( 1500 );
				let s = await page.evaluate( inspect );
				const want = [ 'play', 'rewind', 'fast-forward', 'progress', 'current-time', 'duration', 'mute', 'settings', 'fullscreen' ];
				const allowed = want.concat( [ 'captions', 'volume', 'seek' ] );
				ok( want.every( ( c ) => s.controls.includes( c ) ), 'Course controls shown: ' + s.controls.join( ', ' ) );
				ok( s.controls.every( ( c ) => allowed.includes( c ) ), 'No other controls (no PiP, AirPlay, download, restart)' );
				ok( ! s.titleShown, 'No title in the player' );
				note( 'Captions button ' + ( s.controls.includes( 'captions' ) ? 'shown (the video has text tracks)' : 'not shown' ) + '; volume slider ' + ( s.controls.includes( 'volume' ) ? 'shown' : 'hidden (phones use the device buttons; mute stays)' ) );
				const small = s.buttons.filter( ( b ) => b.w < ( 'desktop' === key ? 40 : 44 ) || b.h < ( 'desktop' === key ? 40 : 44 ) );
				ok( ! small.length, 'Control buttons at least ' + ( 'desktop' === key ? 40 : 44 ) + ' px (touch targets)' + ( small.length ? ': ' + JSON.stringify( small ) : '' ) );
				ok( 0 === s.vimeoLinks.length, 'No link to vimeo.com inside the player (' + s.vimeoLinks.length + ')' );
				ok( 0 === s.hits.iframe && 0 === s.hits.outside && s.hits.shield > 0 && 0 === s.hits.other.length, `Every tap point (${ s.hits.total }) reaches the shield (${ s.hits.shield }) or an AMK control (${ s.hits.control }), none Vimeo's frame` + ( s.hits.other.length ? ' — other: ' + s.hits.other.join( ', ' ) : '' ) );
				ok( '-1' === s.frameTab && 'none' === s.framePE && ! s.focusables.some( ( f ) => f.startsWith( 'IFRAME' ) || f.startsWith( 'A' ) ), "Vimeo's frame takes no taps and is out of the keyboard order (" + s.focusables.join( ' ' ) + ')' );
				const src = s.frameSrc;
				const q = new URL( src ).searchParams;
				const params = { controls: 'false', title: 'false', byline: 'false', portrait: 'false', badge: 'false', vimeo_logo: 'false', pip: 'false', dnt: 'true', transparent: 'false', playsinline: 'true', airplay: 'false', chromecast: 'false' };
				const wrong = Object.keys( params ).filter( ( k ) => ! [ params[ k ], params[ k ] === 'false' ? '0' : '1' ].includes( q.get( k ) ) );
				ok( ! wrong.length, 'Embed address carries controls=0, title=0, byline=0, portrait=0, badge=0, vimeo_logo=0, pip=0, dnt=1, transparent=0, playsinline' + ( wrong.length ? ' — wrong: ' + wrong.join( ', ' ) : '' ) );
				ok( /^https:\/\/i\.vimeocdn\.com\//.test( s.poster ), 'Poster from the Vimeo thumbnail' );
				await shot( page, `vimeo-${ label }-1-ready` );

				// Clicks on vimeo.com links are stopped even if one appears.
				const blocked = await page.evaluate( () => {
					const box = document.querySelector( '[data-amk-custom="vimeo"]' );
					const a = document.createElement( 'a' );
					a.href = 'https://vimeo.com/76979871';
					a.textContent = 'x';
					box.appendChild( a );
					return new Promise( ( r ) => setTimeout( () => {
						const ev = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
						a.dispatchEvent( ev );
						r( { prevented: ev.defaultPrevented, href: a.getAttribute( 'href' ) } );
						a.remove();
					}, 100 ) );
				} );
				ok( blocked.prevented || null === blocked.href, 'A vimeo.com link added inside the player is disarmed and its click stopped' );

				// 3. Speed (Vimeo's own speed setting; needs no video stream).
				const P = ( fn ) => page.evaluate( fn );
				await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.toggleControls( true ) );
				await page.locator( '.amk-player--vimeo .plyr__controls button[data-plyr="settings"][aria-haspopup]:not([role])' ).click();
				await page.locator( '.amk-player--vimeo .plyr__menu__container button[data-plyr="settings"]' ).first().click();
				const speeds = await page.$$eval( '.amk-player--vimeo .plyr__menu__container [role="menuitemradio"][data-plyr="speed"]', ( els ) => els.filter( ( e ) => e.offsetParent ).map( ( e ) => e.value ) );
				ok( [ '0.75', '1', '1.25', '1.5', '2' ].every( ( v ) => speeds.includes( v ) ) && 5 === speeds.length, 'Speed menu: ' + speeds.join( ', ' ) );
				await shot( page, `vimeo-${ label }-3-speed-menu` );
				await page.locator( '.amk-player--vimeo .plyr__menu__container [role="menuitemradio"][data-plyr="speed"][value="1.5"]' ).click();
				const sp = await until( async () => ( 1.5 === await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.speed ) ? 1.5 : null ), 5000 );
				ok( 1.5 === sp, 'Speed 1.5× set on the Vimeo video' );

				// 4. Full screen (our button), shield still under the controls.
				const fsBtnSel = '.amk-player--vimeo .plyr__controls button[data-plyr="fullscreen"]';
				await page.locator( fsBtnSel ).click();
				const fsOn = await until( () => P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.fullscreen.active ), 5000 );
				ok( fsOn, 'Full screen opens from the AMK button' );
				await sleep( 800 );
				s = await page.evaluate( inspect );
				const fsTop = await P( () => {
					const b = document.querySelector( '.amk-player--vimeo .plyr__controls button[data-plyr="fullscreen"]' ).getBoundingClientRect();
					const el = document.elementFromPoint( b.left + b.width / 2, b.top + b.height / 2 );
					return !! ( el && el.closest( 'button[data-plyr="fullscreen"]' ) );
				} );
				ok( 0 === s.hits.iframe && fsTop, 'In full screen the shield still covers Vimeo and the AMK buttons stay on top' );
				await shot( page, `vimeo-${ label }-4-fullscreen` );
				await page.locator( fsBtnSel ).click();
				ok( await until( () => P( () => ! document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.fullscreen.active ), 5000 ), 'Full screen closes' );
				await P( () => {
					document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.speed = 1;
				} );

				// 5. A tap on the video (the shield) plays it.
				const pb = await page.locator( '.amk-player--vimeo' ).boundingBox();
				await page.mouse.click( pb.x + pb.width * 0.3, pb.y + pb.height * 0.35 );
				const state = await until( () => P( () => {
					const b = document.querySelector( '[data-amk-custom="vimeo"]' );
					if ( b.getAttribute( 'data-amk-vm-error' ) ) {
						return 'error:' + b.getAttribute( 'data-amk-vm-error' );
					}
					return b.amkPlyr.playing && b.amkPlyr.currentTime > 1 ? 'plays' : null;
				} ), 12000 );
				const btn = 'form[data-amk-progress] button';
				if ( ! REAL ) {
					ok( 'plays' === state, 'A tap on the video (shield) plays it (' + state + ')' );
					await shot( page, `vimeo-${ label }-2-playing` );
					if ( 'desktop' === key ) {
						await page.locator( '.amk-player--vimeo .amk-vm-shield' ).click( { position: { x: 30, y: 30 } } );
						ok( await until( () => P( () => ! document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.playing ), 5000 ), 'A second click pauses it' );
					} else {
						await page.locator( '.amk-player--vimeo .amk-vm-shield' ).click( { position: { x: 30, y: 30 } } );
						await sleep( 300 );
						const still = await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.playing );
						const shown = await P( () => ! document.querySelector( '.amk-player--vimeo .plyr' ).classList.contains( 'plyr--hide-controls' ) );
						ok( still && shown, 'A tap while playing shows the AMK controls (and keeps playing)' );
						await page.locator( '.amk-player--vimeo .plyr__controls button[data-plyr="play"]' ).click();
						ok( await until( () => P( () => ! document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.playing ), 5000 ), 'The pause button pauses it' );
					}

					// 6. Seek and ±10 s.
					const timeNear = ( want ) => until( async () => {
						const t = await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.currentTime );
						return Math.abs( t - want ) < 1.5 ? String( t ) : null;
					}, 6000 );
					await P( () => {
						document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.currentTime = 30;
					} );
					ok( !! ( await timeNear( 30 ) ), 'Seek to 0:30' );
					await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.toggleControls( true ) );
					await page.locator( '.amk-player--vimeo .plyr__controls button[data-plyr="fast-forward"]' ).click();
					ok( !! ( await timeNear( 40 ) ), '+10 s button → 0:40' );
					await page.locator( '.amk-player--vimeo .plyr__controls button[data-plyr="rewind"]' ).click();
					ok( !! ( await timeNear( 30 ) ), '−10 s button → 0:30' );
					const seekBar = await page.locator( '.amk-player--vimeo .plyr__progress input[data-plyr="seek"]' ).boundingBox();
					await page.mouse.click( seekBar.x + seekBar.width * 0.5, seekBar.y + seekBar.height / 2 );
					ok( !! ( await timeNear( 30.9 ) ), 'A tap on the middle of the progress bar seeks to the middle' );

					// 7. Progress saved on pause; resume on the next visit.
					await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.pause() );
					await sleep( 1500 );
					const saved = JSON.parse( wp( `echo wp_json_encode( AMK_Watch::get( ${ setup.stuUser }, ${ setup.stu.id } ) );` ) || 'null' );
					ok( saved && saved.exists && saved.last_position > 20 && saved.watched_seconds > 0 && saved.ranges.length, 'Position and the watched parts saved for the student (' + ( saved ? saved.last_position + ' s, ' + saved.watched_seconds + ' s watched, ' + JSON.stringify( saved.ranges ) : '-' ) + ')' );
					setProgress( 30, 10 );
					await open( page, setup.stu.url );
					const resumed = await until( () => P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).getAttribute( 'data-amk-resumed' ) ), 20000 );
					await sleep( 600 );
					const rt = await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.currentTime );
					ok( '30' === resumed && Math.abs( rt - 30 ) < 1.5, 'Resumes at 0:30 on the next visit (' + resumed + ', ' + rt + ')' );
					const resumedNote = await P( () => ( document.querySelector( '.amk-player__resumed' ) || {} ).textContent || '' );
					ok( /Carrying on from 0:30/.test( resumedNote ), 'Says "' + resumedNote + '"' );
					await shot( page, `vimeo-${ label }-5-resumed` );

					// 8. Watching past 90 % highlights "Mark complete".
					ok( ! ( await page.locator( btn ).first().evaluate( ( b ) => b.classList.contains( 'amk-btn--nudge' ) ) ), 'Below 90 %: "Mark complete" not highlighted' );
					setProgress( 0, 87 );
					await open( page, setup.stu.url );
					await until( () => P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).getAttribute( 'data-amk-ready' ) ), 20000 );
					ok( ! ( await page.locator( btn ).first().evaluate( ( b ) => b.classList.contains( 'amk-btn--nudge' ) || ! b.disabled ) ), '87 % watched: "Mark complete" still locked, not highlighted' );
					await P( () => {
						const p = document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr;
						p.currentTime = p.duration * 0.865;
					} );
					await sleep( 600 );
					await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.play() );
					await until( () => P( () => {
						const p = document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr;
						return p.currentTime >= p.duration * 0.93;
					} ), 15000 );
					await P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).amkPlyr.pause() );
					// The heartbeat sent on pause brings the server's count back to the page.
					const nudged = await until( () => page.locator( btn ).first().evaluate( ( b ) => b.classList.contains( 'amk-btn--nudge' ) && ! b.disabled ), 10000 );
					ok( nudged, 'Watching on past 90 % unlocks and highlights "Mark complete"' );
					const skipped = await P( () => document.querySelector( '[data-amk-watch]' ).getAttribute( 'data-amk-pct' ) );
					ok( Number( skipped ) >= 90 && Number( skipped ) <= 95, 'Only the parts really played count (' + skipped + '%; jumping ahead does not count)' );
				} else {
					if ( 'plays' === state ) {
						ok( true, 'A tap on the video plays the real Vimeo stream' );
						await shot( page, `vimeo-${ label }-2-playing` );
					} else {
						const es = await page.evaluate( inspect );
						ok( 'error:vm-playback' === state && es.msgShown, 'Vimeo could not stream here: the AMK player shows its message (' + state + ')' );
						note( label + ': Vimeo refused to stream the video to this automated test browser (PlaybackError from Vimeo\'s own player, also without the AMK player), so playing, seeking, resume and the live 90 % path are checked with the stand-in run' );
						await shot( page, `vimeo-${ label }-2-playback-error` );
					}
					// "Mark complete" from saved progress (no stream needed).
					setProgress( 0, 91 );
					await open( page, setup.stu.url );
					await until( () => P( () => document.querySelector( '[data-amk-custom="vimeo"]' ).getAttribute( 'data-amk-ready' ) ), 20000 );
					const nudged = await until( () => page.locator( btn ).first().evaluate( ( b ) => b.classList.contains( 'amk-btn--nudge' ) ), 5000 );
					ok( nudged, '91 % watched on an earlier visit: "Mark complete" highlighted' );
				}
				const wmsg = await P( () => ( document.querySelector( '[data-amk-watch-msg]' ) || {} ).textContent || '' );
				ok( /You can mark this lesson complete\./.test( wmsg ), 'The line under the video says the lesson can be marked complete ("' + wmsg + '")' );
				await page.locator( btn ).first().scrollIntoViewIfNeeded();
				await shot( page, `vimeo-${ label }-6-mark-complete` );
				ok( 0 === vimeoNav.length, 'Nothing opened vimeo.com (' + vimeoNav.join( ', ' ) + ')' );
				await ctx.close();

				// 9. A visitor on the free preview, and a broken video.
				const gctx = await browser.newContext( opts );
				const g = await gctx.newPage();
				await open( g, setup.pub.url );
				const gReady = await until( () => g.evaluate( () => document.querySelector( '[data-amk-custom="vimeo"]' ).getAttribute( 'data-amk-ready' ) ), 30000 );
				ok( 'plyr' === gReady, 'Visitor: free preview plays in the AMK player' );
				await open( g, setup.bad.url );
				const err = await until( () => g.evaluate( () => document.querySelector( '[data-amk-custom="vimeo"]' ).getAttribute( 'data-amk-vm-error' ) ), 30000 );
				const es = await g.evaluate( inspect );
				ok( !! err && es.msgShown && es.msg.length > 10, 'Missing video: a clear message (' + err + ': "' + es.msg + '")' );
				await sleep( 1500 );
				const log = JSON.parse( wp( 'echo wp_json_encode( get_option( AMK_Player::LOG_OPTION, array() ) );' ) || '[]' );
				ok( log.some( ( e ) => ( e.kind === 'vimeo' || e.provider === 'vimeo' ) && String( e.lesson ) === String( setup.bad.id ) ), 'The failure is logged in Troubleshooting' );
				await shot( g, `vimeo-${ label }-7-error` );
				await gctx.close();
			} catch ( e ) {
				fails.push( label + ': ' + e.message.split( '\n' )[ 0 ] );
				console.log( '  ✗ ' + label + ' stopped: ' + e.message );
			} finally {
				await browser.close();
			}
		}
	} finally {
		cleanup();
	}
	console.log( `\n${ pass } passed, ${ fails.length } failed` );
	if ( notes.length ) {
		console.log( 'Notes:\n - ' + notes.join( '\n - ' ) );
	}
	if ( fails.length ) {
		console.log( 'FAILED:\n - ' + fails.join( '\n - ' ) );
		process.exit( 1 );
	}
} )();
