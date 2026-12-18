/**
 * AMK player test (1.0.7): Google Drive videos in the AMK player (HTML5 <video> + Plyr) and YouTube in Plyr,
 * on desktop Chromium, Android Chromium (Pixel 7) and iPhone 15 (WebKit, Safari's engine).
 *
 * Run on a TEST site (it saves a test API key, creates one public course with test lessons, and puts
 * everything back at the end):
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --allow-root --path=/path/to/wordpress" \
 *   [AMK_REAL=1] [AMK_DRIVE_VIDEO=<public Drive video link>] [AMK_ADMIN_USER=… AMK_ADMIN_PASS=…] \
 *   [AMK_SHOTS=docs/mobile-screenshots/player] node tests/browser/custom-player.js
 *
 * The test video is an MP4 (H.264/AAC, 20 s) made with ffmpeg when the test starts (or AMK_MP4=<file>).
 * Browser requests for the Drive API address of the test file are answered with that MP4, with real
 * byte-range (206) answers, exactly as Google answers them: no real API key is needed. The test key in
 * the settings is not a real key.
 *
 * AMK_REAL=1 also uses the real services: the "forced error" lesson points at AMK_DRIVE_VIDEO and the
 * browser asks the real Drive API with the test (invalid) key, so Google's own error triggers the
 * fallback to the real Drive player; YouTube lessons load the real YouTube player through Plyr; the
 * admin checks ask Google from the server. Without it nothing leaves the machine: Drive / YouTube
 * players are replaced by a labelled stand-in page.
 */
'use strict';
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { chromium, webkit, devices } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );

const BASE = ( process.env.AMK_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const ENV = process.env;
const REAL = ENV.AMK_REAL === '1';
const SHOTS = ENV.AMK_SHOTS || '';
const KEY = 'AIzaAmkTestKeyNotReal00000000000000000';
const ID_OK = '1AmkTestOkVideo000000000000000001';
const ID_HANG = '1AmkTestHangVideo0000000000000003';
const REAL_DRIVE = ( /\/d\/([A-Za-z0-9_-]{20,})/.exec( ENV.AMK_DRIVE_VIDEO || '' ) || [] )[ 1 ];
const ID_ERR = REAL && REAL_DRIVE ? REAL_DRIVE : '1AmkTestErrVideo00000000000000002';
const FAKE_IDS = [ ID_OK, ID_HANG, '1AmkTestErrVideo00000000000000002' ];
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
const near = ( a, b, d ) => Math.abs( a - b ) <= ( d || 1 );
const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

const STANDIN = `<!doctype html><html><head><meta name="viewport" content="width=device-width"><style>
html,body{margin:0;height:100%;overflow:hidden;background:#111;color:#fff;font:600 14px system-ui,sans-serif}
#label{position:absolute;left:12px;top:12px;opacity:.8}#play{position:absolute;left:50%;top:50%;width:68px;height:48px;margin:-24px 0 0 -34px;background:#e33;border-radius:12px}
</style></head><body><div id="label">TEST STAND-IN for the provider's own player (fallback)</div><div id="play"></div></body></html>`;

function makeMedia() {
	if ( ENV.AMK_MP4 ) {
		return { mp4: fs.readFileSync( ENV.AMK_MP4 ), poster: null };
	}
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'amk-player-' ) );
	const mp4 = path.join( dir, 'lesson.mp4' );
	const jpg = path.join( dir, 'poster.jpg' );
	execFileSync( 'ffmpeg', [ '-loglevel', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc=size=1280x720:rate=30:duration=20', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=20', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-profile:v', 'main', '-preset', 'veryfast', '-crf', '28', '-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart', '-shortest', mp4 ] );
	execFileSync( 'ffmpeg', [ '-loglevel', 'error', '-y', '-ss', '3', '-i', mp4, '-frames:v', '1', '-q:v', '4', jpg ] );
	return { mp4: fs.readFileSync( mp4 ), poster: fs.readFileSync( jpg ) };
}

const DEVICES = [
	[ 'desktop-chromium', chromium, { viewport: { width: 1440, height: 900 } }, 'Linux · Chrome' ],
	[ 'android-chromium', chromium, devices[ 'Pixel 7' ], 'Android · Chrome' ],
	[ 'iphone15-webkit', webkit, devices[ 'iPhone 15' ], 'iPhone · Safari' ],
];

( async () => {
	if ( ! ENV.AMK_WP ) {
		console.log( 'Missing AMK_WP — see the top of this file.' );
		process.exit( 2 );
	}
	const media = makeMedia();
	const MP4 = media.mp4;
	const backup = wp( "echo wp_json_encode( array( 's' => get_option( AMK_Settings::OPTION, array() ), 'log' => get_option( AMK_Player::LOG_OPTION, null ) ) );" );
	const resetRate = "global $wpdb; $wpdb->query( \"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient%amk\\\\_rl\\\\_player\\\\_log%'\" ); wp_cache_flush();";
	const ids = JSON.parse( wp( `
		${ resetRate }
		delete_option( AMK_Player::LOG_OPTION );
		$s = get_option( AMK_Settings::OPTION, array() );
		$s['custom_player'] = 'on'; $s['drive_api_key'] = ${ JSON.stringify( KEY ) };
		// 1.0.8: the fallback checks look at the Drive player on the page; on phones the mobile theatre would show
		// its poster instead (tested in theatre.js), so it is off while this runs (all settings are put back).
		$s['drive_theatre'] = 'off';
		update_option( AMK_Settings::OPTION, $s );
		$c = wp_insert_post( array( 'post_type' => 'amk_course', 'post_status' => 'publish', 'post_title' => 'AMK player test course' ) );
		update_post_meta( $c, '_amk_access', 'free' ); update_post_meta( $c, '_amk_login', 'none' );
		$out = array( 'course' => $c );
		$list = array(
			'ok'     => array( 'drive', 'https://drive.google.com/file/d/${ ID_OK }/view?usp=sharing', 'AMK player test: Drive MP4' ),
			'err'    => array( 'drive', 'https://drive.google.com/file/d/${ ID_ERR }/view?usp=sharing', 'AMK player test: Drive forced error' ),
			'hang'   => array( 'drive', 'https://drive.google.com/file/d/${ ID_HANG }/view', 'AMK player test: Drive no answer' ),
			'yt'     => array( 'youtube', 'https://youtu.be/aqz-KE-bpKQ', 'AMK player test: YouTube' ),
			'ytbad'  => array( 'youtube', 'https://youtu.be/AmkNoSuch01', 'AMK player test: YouTube missing video' ),
		);
		$n = 0;
		foreach ( $list as $k => $v ) {
			$l = wp_insert_post( array( 'post_type' => 'amk_lesson', 'post_status' => 'publish', 'post_title' => $v[2], 'menu_order' => ++$n, 'post_content' => 'AMK player test lesson.' ) );
			update_post_meta( $l, '_amk_course_id', $c );
			$err = AMK_Video::save( $l, $v[0], $v[1] );
			$out[ $k ] = array( 'id' => $l, 'url' => get_permalink( $l ), 'err' => $err, 'provider' => AMK_Video::provider( $l ) );
		}
		echo wp_json_encode( $out );
	` ) );
	if ( SHOTS ) {
		fs.mkdirSync( SHOTS, { recursive: true } );
	}
	const shot = async ( page, name, el ) => {
		if ( ! SHOTS ) {
			return;
		}
		const file = path.join( SHOTS, 'custom-' + name + '.png' ); // 1.0.7 AMK player (the 1.0.5 files in the same folder are the iframe players).
		try {
			if ( el ) {
				await el.screenshot( { path: file, timeout: 10000 } );
			} else {
				await page.screenshot( { path: file, timeout: 10000 } );
			}
		} catch ( e ) {
			note( `screenshot ${ name } not taken (${ e.message.split( '\n' )[ 0 ].slice( 0, 80 ) })` );
		}
	};
	const label = REAL ? 'real' : 'standin';
	try {
		for ( const k of [ 'ok', 'err', 'hang', 'yt', 'ytbad' ] ) {
			ok( ! ids[ k ].err, `Test lesson "${ k }" saved (${ ids[ k ].provider })` );
		}
		for ( const [ dname, engine, devOpts, devLabel ] of DEVICES ) {
			let browser;
			try {
				browser = await engine.launch();
			} catch ( e ) {
				note( `${ dname }: browser not available here (${ e.message.split( '\n' )[ 0 ].slice( 0, 90 ) })` );
				continue;
			}
			const phone = !! devOpts.isMobile;
			const opts = Object.assign( {}, devOpts, phone ? {} : { deviceScaleFactor: SHOTS ? 2 : 1 } );
			const leaks = [];
			const ranges = [];
			const hanging = [];
			const newCtx = async ( extra ) => {
				const ctx = await browser.newContext( opts );
				if ( dname.startsWith( 'iphone' ) ) {
					// A real iPhone reports 5 touch points; Playwright's WebKit reports fewer. Plyr uses this to
					// recognise iOS (and then hands full screen to iOS's own video player).
					await ctx.addInitScript( () => Object.defineProperty( Navigator.prototype, 'maxTouchPoints', { get: () => 5 } ) );
				}
				ctx.on( 'request', ( r ) => {
					if ( /noembed\.com|cdn\.plyr\.io|cdn\.jsdelivr|unpkg\.com/.test( r.url() ) ) {
						leaks.push( r.url() );
					}
				} );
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
							ranges.push( s );
							return route.fulfill( { status: 206, headers: Object.assign( head, { 'content-range': `bytes ${ s }-${ e }/${ size }`, 'content-length': String( e - s + 1 ) } ), body: MP4.subarray( s, e + 1 ) } );
						}
						return route.fulfill( { status: 200, headers: Object.assign( head, { 'content-length': String( size ) } ), body: MP4 } );
					}
					if ( url.includes( '/files/' + ID_HANG + '?' ) ) {
						hanging.push( route ); // Never answered: the "does not load within 8 seconds" case.
						return undefined;
					}
					if ( REAL && url.includes( '/files/' + ID_ERR + '?' ) ) {
						return route.continue(); // The real Drive API, with the test (invalid) key.
					}
					return route.fulfill( { status: 403, contentType: 'application/json', body: JSON.stringify( { error: { code: 403, message: 'The download quota for this file has been exceeded.', errors: [ { reason: 'downloadQuotaExceeded' } ] } } ) } );
				} );
				await ctx.route( /^https:\/\/drive\.google\.com\/thumbnail/, ( route ) => {
					const u = route.request().url();
					if ( ! REAL || FAKE_IDS.some( ( id ) => u.includes( id ) ) ) {
						return media.poster ? route.fulfill( { status: 200, contentType: 'image/jpeg', body: media.poster } ) : route.abort();
					}
					return route.continue();
				} );
				if ( ! REAL ) {
					await ctx.route( /^https:\/\/(drive\.google\.com\/file|www\.youtube-nocookie\.com)\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: STANDIN } ) );
					await ctx.route( /^https:\/\/www\.youtube\.com\//, ( r ) => r.abort() );
				}
				if ( extra ) {
					await extra( ctx );
				}
				return ctx;
			};

			/* ---------------- Drive MP4: plays in the AMK player ---------------- */
			console.log( `\n${ dname } · Drive MP4 in the AMK player` );
			let ctx = await newCtx();
			let page = await ctx.newPage();
			await page.goto( ids.ok.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
			const box = page.locator( '.amk-player[data-amk-custom="drive"]' ).first();
			await page.waitForSelector( '.amk-player[data-amk-custom="drive"][data-amk-ready]', { timeout: 10000 } ).catch( () => {} );
			let st = await box.evaluate( ( b ) => {
				const v = b.querySelector( 'video' );
				const p = b.querySelector( '.plyr' );
				const br = b.getBoundingClientRect();
				const pr = p ? p.getBoundingClientRect() : null;
				const big = b.querySelector( '.plyr__control--overlaid' );
				const poster = b.querySelector( '.plyr__poster' );
				return {
					ready: b.getAttribute( 'data-amk-ready' ),
					fallback: b.getAttribute( 'data-amk-fallback' ),
					src: v ? v.currentSrc || v.src : '',
					playsinline: v ? v.hasAttribute( 'playsinline' ) : false,
					cl: v ? v.getAttribute( 'controlslist' ) : '',
					box: [ br.width, br.height ],
					plyr: pr ? [ pr.left - br.left, pr.top - br.top, pr.width, pr.height ] : null,
					controls: [ 'play', 'progress', 'current-time', 'duration', 'mute', 'volume', 'settings', 'fullscreen' ].map( ( c ) => ( { c, el: !! b.querySelector( c === 'progress' ? '.plyr__progress input' : c === 'current-time' ? '.plyr__time--current' : c === 'duration' ? '.plyr__time--duration' : c === 'volume' ? '.plyr__volume input' : `[data-plyr="${ c }"]` ) } ) ),
					bigBg: big ? getComputedStyle( big ).backgroundColor : '',
					poster: poster ? getComputedStyle( poster ).backgroundImage : '',
					barBg: b.querySelector( '.plyr__controls' ) ? getComputedStyle( b.querySelector( '.plyr__controls' ) ).backgroundImage : '',
				};
			} );
			ok( 'plyr' === st.ready && ! st.fallback, 'AMK player (Plyr) is ready, no fallback' );
			ok( st.src.includes( 'https://www.googleapis.com/drive/v3/files/' + ID_OK + '?alt=media' ) && st.src.includes( 'key=' + KEY ), 'Video src is the Drive API address with alt=media and the key' );
			ok( st.playsinline && 'nodownload' === st.cl, 'playsinline and controlsList="nodownload"' );
			ok( st.plyr && near( st.plyr[ 0 ], 0 ) && near( st.plyr[ 1 ], 0 ) && near( st.plyr[ 2 ], st.box[ 0 ] ) && near( st.plyr[ 3 ], st.box[ 1 ] ) && near( st.box[ 0 ] / st.box[ 1 ], 16 / 9, 0.02 ), `Player fills the 16:9 box exactly (${ Math.round( st.box[ 0 ] ) }×${ Math.round( st.box[ 1 ] ) })` );
			// iOS lets only the phone's buttons set the volume, so Plyr shows no volume slider there (mute stays).
			const ios = dname.startsWith( 'iphone' );
			const missing = st.controls.filter( ( c ) => ! c.el && ! ( ios && 'volume' === c.c ) ).map( ( c ) => c.c );
			ok( 0 === missing.length, 'Controls: play, progress, time, length, mute, ' + ( ios ? '(no volume slider on iPhone: the phone\'s buttons), ' : 'volume, ' ) + 'speed (settings), full screen' + ( missing.length ? ' — missing ' + missing.join( ', ' ) : '' ) );
			ok( 'rgb(242, 176, 53)' === st.bigBg, `Big play button is AMK gold (${ st.bigBg })` );
			ok( st.barBg.includes( '18, 35, 63' ), 'Control bar shades into AMK navy' );
			ok( /thumbnail\?id=/.test( st.poster ), 'Poster = Drive thumbnail' );
			ok( false === ( await box.locator( 'video' ).evaluate( ( v ) => v.dispatchEvent( new MouseEvent( 'contextmenu', { bubbles: true, cancelable: true } ) ) ) ), 'Right-click menu is switched off on the video' );
			await shot( page, `${ dname }-drive-ready-${ label }`, box );
			// Play.
			const tapOrClick = async ( loc ) => ( phone ? loc.tap() : loc.click() );
			// Plyr hides the control bar while a video plays: show it as a person would (move the mouse / tap the video).
			const showControls = async ( pg, scope ) => {
				const hidden = () => scope.evaluate( ( b ) => b.matches( '.plyr--hide-controls' ) || !! b.querySelector( '.plyr--hide-controls' ) );
				const r = await scope.boundingBox();
				if ( phone ) {
					await pg.touchscreen.tap( r.x + r.width / 2, r.y + r.height * 0.3 );
				} else {
					await pg.mouse.move( r.x + r.width / 2, r.y + r.height * 0.4 );
					await pg.mouse.move( r.x + r.width / 2 + 5, r.y + r.height * 0.45 );
				}
				await pg.waitForFunction( ( el ) => ! el.matches( '.plyr--hide-controls' ) && ! el.querySelector( '.plyr--hide-controls' ), await scope.elementHandle(), { timeout: 3000 } ).catch( () => {} );
				await sleep( 500 ); // The bar slides in (0.4 s).
				return ! ( await hidden() );
			};
			await tapOrClick( box.locator( '.plyr__control--overlaid' ) );
			const played = await page.waitForFunction( () => {
				const v = document.querySelector( '.amk-player video' );
				return v && ! v.paused && v.currentTime > 0.8;
			}, null, { timeout: 12000 } ).then( () => true ).catch( () => false );
			ok( played, 'Play: the video plays' );
			if ( ! played ) {
				note( `${ dname }: video state ` + JSON.stringify( await box.locator( 'video' ).evaluate( ( v ) => ( { paused: v.paused, t: v.currentTime, rs: v.readyState, ns: v.networkState, err: v.error && v.error.code } ) ) ) );
			}
			// Seek by tapping the middle of the progress bar.
			ok( await showControls( page, box ), phone ? 'A tap on the playing video shows the control bar' : 'Moving the mouse over the playing video shows the control bar' );
			const prog = box.locator( '.plyr__progress input' );
			const pb = await prog.boundingBox();
			if ( pb ) {
				if ( phone ) {
					await page.touchscreen.tap( pb.x + pb.width * 0.5, pb.y + pb.height / 2 );
				} else {
					await page.mouse.click( pb.x + pb.width * 0.5, pb.y + pb.height / 2 );
				}
			}
			await sleep( 1200 );
			const t1 = await box.locator( 'video' ).evaluate( ( v ) => v.currentTime );
			await sleep( 1500 );
			const t2 = await box.locator( 'video' ).evaluate( ( v ) => ( { t: v.currentTime, paused: v.paused } ) );
			ok( t1 >= 8.5 && t1 <= 12.5, `Seek: a tap in the middle of the bar jumps to ~10 s (${ t1.toFixed( 1 ) } s)` );
			ok( ! t2.paused && t2.t > t1 + 0.5, `Seek: it keeps playing after the jump (${ t1.toFixed( 1 ) } → ${ t2.t.toFixed( 1 ) } s)` );
			if ( ranges.some( ( s ) => s > 0 ) ) {
				note( `${ dname }: the browser asked for byte ranges starting at ${ [ ...new Set( ranges ) ].slice( 0, 6 ).join( ', ' ) }` );
			}
			// Speed menu.
			await showControls( page, box );
			await tapOrClick( box.locator( 'button[data-plyr="settings"][aria-haspopup="true"]:not([role])' ) );
			const speedItem = box.locator( '.plyr__menu__container [role="menu"] button', { hasText: /speed/i } ).first();
			if ( ! phone ) {
				await speedItem.hover();
				await sleep( 250 );
				const hov = await speedItem.evaluate( ( el ) => [ getComputedStyle( el ).backgroundColor, getComputedStyle( el ).color ] );
				ok( 'rgb(253, 240, 213)' === hov[ 0 ] && 'rgb(18, 35, 63)' === hov[ 1 ], `Menu: a hovered item is light gold with navy text, not the theme's button colour (${ hov.join( ' / ' ) })` );
			}
			await tapOrClick( speedItem );
			await tapOrClick( box.locator( '.plyr__menu__container button[data-plyr="speed"][value="1.5"]' ) );
			await sleep( 300 );
			const rate = await box.locator( 'video' ).evaluate( ( v ) => v.playbackRate );
			ok( 1.5 === rate, `Speed menu: 1.5× (${ rate })` );
			if ( 1.5 !== rate ) {
				note( `${ dname }: speed menu state ` + JSON.stringify( await box.evaluate( ( b ) => ( { menuHidden: b.querySelector( '.plyr__menu__container' ).hidden, hide: !! b.querySelector( '.plyr--hide-controls' ), sel: b.amkPlyr && b.amkPlyr.speed } ) ) ) );
			}
			await sleep( 300 );
			await showControls( page, box );
			await shot( page, `${ dname }-drive-playing-${ label }` );
			// Full screen.
			await page.evaluate( () => {
				window.__amkNativeFs = 0;
				const proto = HTMLVideoElement.prototype;
				if ( proto.webkitEnterFullscreen ) {
					const orig = proto.webkitEnterFullscreen;
					proto.webkitEnterFullscreen = function () {
						window.__amkNativeFs++;
						try {
							return orig.apply( this, arguments );
						} catch ( e ) {}
					};
				}
			} );
			await showControls( page, box );
			await tapOrClick( box.locator( 'button[data-plyr="fullscreen"]' ) );
			await sleep( 800 );
			const fs1 = await page.evaluate( () => {
				const b = document.querySelector( '.amk-player[data-amk-custom]' );
				const v = b.querySelector( 'video' );
				const p = b.querySelector( '.plyr' );
				const r = p.getBoundingClientRect();
				return {
					active: !! ( b.amkPlyr && b.amkPlyr.fullscreen.active ),
					native: !! ( document.fullscreenElement || document.webkitFullscreenElement || ( v && v.webkitDisplayingFullscreen ) ),
					fallback: p.classList.contains( 'plyr--fullscreen-fallback' ),
					rect: [ r.width, r.height ],
					vp: [ innerWidth, innerHeight ],
					iosNative: window.__amkNativeFs || 0,
				};
			} );
			if ( dname.startsWith( 'iphone' ) && fs1.iosNative && ! fs1.native ) {
				// On an iPhone, Plyr hands the video to iOS's own full-screen player (webkitEnterFullscreen). That
				// player is part of iOS: Playwright's WebKit (Linux) has no such player, so it is checked as a call.
				ok( true, 'Full screen on iPhone: the button asks iOS for its full-screen video player (webkitEnterFullscreen)' );
				note( 'iPhone: iOS\'s own full-screen player cannot open in Playwright WebKit on Linux; the request to open it was checked (check on a real iPhone)' );
			} else {
				ok( fs1.active && ( fs1.native || fs1.fallback ) && near( fs1.rect[ 0 ], fs1.vp[ 0 ], 2 ) && near( fs1.rect[ 1 ], fs1.vp[ 1 ], 2 ), `Full screen: the player fills the screen (${ fs1.native ? 'browser full screen' : 'full-window mode' }, ${ Math.round( fs1.rect[ 0 ] ) }×${ Math.round( fs1.rect[ 1 ] ) })` );
			}
			const fsBox = page.locator( '.plyr' ).first();
			await showControls( page, fsBox );
			await shot( page, `${ dname }-drive-fullscreen-${ label }` );
			await showControls( page, fsBox );
			await tapOrClick( page.locator( 'button[data-plyr="fullscreen"]' ).first() );
			await sleep( 800 );
			const fs2 = await page.evaluate( () => {
				const b = document.querySelector( '.amk-player[data-amk-custom]' );
				return ! ( b.amkPlyr && b.amkPlyr.fullscreen.active ) && ! document.fullscreenElement && ! document.webkitFullscreenElement;
			} );
			ok( fs2, 'Full screen: the same button leaves full screen' );
			await ctx.close();

			/* ---------------- Forced error → Drive player ---------------- */
			console.log( `\n${ dname } · forced error → Drive player` );
			ctx = await newCtx();
			page = await ctx.newPage();
			await page.goto( ids.err.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
			const fb = await page.waitForSelector( '.amk-player[data-amk-custom][data-amk-fallback]', { timeout: 10000 } ).then( () => true ).catch( () => false );
			await page.waitForSelector( '.amk-player iframe[data-amk-frame][src]', { timeout: 5000 } ).catch( () => {} );
			const ferr = await page.evaluate( () => {
				const b = document.querySelector( '.amk-player[data-amk-custom]' );
				const f = b.querySelector( 'iframe[data-amk-frame]' );
				const r = b.getBoundingClientRect();
				const fr = f ? f.getBoundingClientRect() : null;
				return { reason: b.getAttribute( 'data-amk-fallback' ), video: !! b.querySelector( 'video' ), plyr: !! b.querySelector( '.plyr' ), src: f ? f.getAttribute( 'src' ) : '', custom: b.classList.contains( 'amk-player--custom' ), fill: fr ? [ fr.width / r.width, fr.height / r.height ] : null, fit: b.getAttribute( 'data-amk-fit' ) };
			} );
			ok( fb && /^error(-\d)?$/.test( ferr.reason || '' ), `Error from Google → switches by itself (reason ${ ferr.reason })` );
			ok( ! ferr.video && ! ferr.plyr && ! ferr.custom, 'The AMK player is removed' );
			ok( ( ferr.src || '' ).startsWith( 'https://drive.google.com/file/d/' + ID_ERR + '/preview' ), 'The Drive player loads in its place' );
			ok( ferr.fill && ( ferr.fit || ( near( ferr.fill[ 0 ], 1, 0.01 ) && near( ferr.fill[ 1 ], 1, 0.01 ) ) ), 'The Drive player is sized as in 1.0.6 (fills the box, or the 300 px fit on phones)' );
			await sleep( REAL ? 4000 : 500 );
			await shot( page, `${ dname }-drive-fallback-error-${ label }`, page.locator( '.amk-player' ).first() );
			await ctx.close();

			/* ---------------- No answer → Drive player after 8 seconds ---------------- */
			console.log( `\n${ dname } · no answer → Drive player after 8 s` );
			ctx = await newCtx();
			page = await ctx.newPage();
			const t0 = Date.now();
			await page.goto( ids.hang.url, { waitUntil: 'domcontentloaded' } );
			let got = await page.waitForSelector( '.amk-player[data-amk-custom][data-amk-fallback]', { timeout: 11000 } ).then( () => true ).catch( () => false );
			let waited = ( Date.now() - t0 ) / 1000;
			if ( ! got ) {
				// Some browsers (iPhone) load nothing before play is pressed: press play, then wait.
				note( `${ dname }: no loading before play (no timeout yet after ${ waited.toFixed( 1 ) } s) — pressing play` );
				const p0 = Date.now();
				await tapOrClick( page.locator( '.plyr__control--overlaid' ) ).catch( () => {} );
				got = await page.waitForSelector( '.amk-player[data-amk-custom][data-amk-fallback]', { timeout: 11000 } ).then( () => true ).catch( () => false );
				waited = ( Date.now() - p0 ) / 1000;
			}
			const hreason = await page.evaluate( () => document.querySelector( '.amk-player[data-amk-custom]' ).getAttribute( 'data-amk-fallback' ) );
			ok( got && /^timeout-(load|play)$/.test( hreason || '' ) && waited >= 7.5, `No answer from Google → Drive player after 8 s (${ hreason }, ${ waited.toFixed( 1 ) } s)` );
			await page.waitForSelector( '.amk-player iframe[data-amk-frame][src]', { timeout: 5000 } ).catch( () => {} );
			ok( ( await page.locator( 'iframe[data-amk-frame]' ).getAttribute( 'src' ) || '' ).includes( '/file/d/' + ID_HANG + '/preview' ), 'The Drive player loads in its place' );
			await shot( page, `${ dname }-drive-fallback-timeout-${ label }`, page.locator( '.amk-player' ).first() );
			hanging.forEach( ( r ) => r.abort().catch( () => {} ) );
			await ctx.close();

			/* ---------------- YouTube in the same player ---------------- */
			console.log( `\n${ dname } · YouTube in the AMK player` );
			ctx = await newCtx();
			page = await ctx.newPage();
			await page.goto( ids.yt.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
			if ( REAL ) {
				const ready = await page.waitForSelector( '.amk-player[data-amk-custom="youtube"][data-amk-ready="plyr"]', { timeout: 12000 } ).then( () => true ).catch( () => false );
				const y = await page.evaluate( () => {
					const b = document.querySelector( '.amk-player[data-amk-custom]' );
					const p = b.querySelector( '.plyr' );
					const f = b.querySelector( 'iframe' );
					const br = b.getBoundingClientRect();
					const pr = p ? p.getBoundingClientRect() : null;
					const fr = f ? f.getBoundingClientRect() : null;
					return { yt: !! b.querySelector( '.plyr--youtube' ), src: f ? f.src : '', bars: !! b.querySelector( '.plyr__controls [data-plyr="fullscreen"]' ) && !! b.querySelector( '.plyr__progress input' ), fill: pr && fr ? [ pr.width - br.width, pr.height - br.height, fr.width - br.width, fr.height - br.height ] : null, fb: b.getAttribute( 'data-amk-fallback' ) };
				} );
				ok( ready && y.yt && ! y.fb, 'YouTube video loads in the AMK player (Plyr), no fallback' );
				ok( y.src.startsWith( 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ' ), 'YouTube: privacy-enhanced (youtube-nocookie.com) player' );
				ok( y.bars, 'YouTube: the same AMK controls (progress, full screen…)' );
				ok( y.fill && y.fill.every( ( d ) => Math.abs( d ) <= 1 ), 'YouTube: fills the 16:9 box' );
				await sleep( 1500 );
				await shot( page, `${ dname }-youtube-${ label }`, page.locator( '.amk-player' ).first() );
			} else {
				const fbk = await page.waitForSelector( '.amk-player[data-amk-custom="youtube"][data-amk-fallback]', { timeout: 11000 } ).then( () => true ).catch( () => false );
				const r = await page.evaluate( () => {
					const b = document.querySelector( '.amk-player[data-amk-custom]' );
					const f = b.querySelector( 'iframe' );
					return { reason: b.getAttribute( 'data-amk-fallback' ), src: f ? f.getAttribute( 'src' ) : '' };
				} );
				ok( fbk && 'yt-timeout' === r.reason && r.src.startsWith( 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ' ), 'YouTube unreachable → YouTube\'s own player after 8 s (yt-timeout)' );
				await shot( page, `${ dname }-youtube-fallback-${ label }`, page.locator( '.amk-player' ).first() );
			}
			await ctx.close();
			if ( REAL ) {
				console.log( `\n${ dname } · YouTube: missing video → YouTube's own player` );
				ctx = await newCtx();
				page = await ctx.newPage();
				await page.goto( ids.ytbad.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
				await page.waitForSelector( '.amk-player[data-amk-custom][data-amk-fallback]', { timeout: 12000 } ).catch( () => {} );
				const rb = await page.evaluate( () => document.querySelector( '.amk-player[data-amk-custom]' ).getAttribute( 'data-amk-fallback' ) );
				ok( /^yt-(error-\d+|timeout)$/.test( rb || '' ), `YouTube error → YouTube's own player (${ rb })` );
				await ctx.close();
			}

			/* ---------------- Plyr blocked (desktop only) ---------------- */
			if ( ! phone ) {
				console.log( `\n${ dname } · player script blocked` );
				ctx = await newCtx( ( c ) => c.route( /plyr\.min\.js/, ( r ) => r.abort() ) );
				page = await ctx.newPage();
				await page.goto( ids.ok.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
				await sleep( 500 );
				const nat = await page.evaluate( () => {
					const b = document.querySelector( '.amk-player[data-amk-custom]' );
					const v = b.querySelector( 'video' );
					return { ready: b.getAttribute( 'data-amk-ready' ), controls: v ? v.controls : false, fb: b.getAttribute( 'data-amk-fallback' ) };
				} );
				ok( 'native' === nat.ready && nat.controls && ! nat.fb, 'Drive: without Plyr the same video plays with the browser\'s own controls' );
				await page.goto( ids.yt.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
				await page.waitForSelector( '.amk-player[data-amk-custom][data-amk-fallback]', { timeout: 5000 } ).catch( () => {} );
				const yb = await page.evaluate( () => document.querySelector( '.amk-player[data-amk-custom]' ).getAttribute( 'data-amk-fallback' ) );
				ok( 'no-plyr' === yb, 'YouTube: without Plyr → YouTube\'s own player (no-plyr)' );
				await ctx.close();
			}
			ok( 0 === leaks.length, 'No request to noembed.com or any CDN' + ( leaks.length ? ': ' + leaks.slice( 0, 3 ).join( ', ' ) : '' ) );

			// The reports reached AMK → Troubleshooting.
			await sleep( 500 );
			const log = JSON.parse( wp( 'echo wp_json_encode( get_option( AMK_Player::LOG_OPTION, array() ) );' ) || '[]' );
			const mine = log.filter( ( e ) => e.device === devLabel );
			const has = ( lesson, re ) => mine.some( ( e ) => e.lesson === lesson && re.test( e.reason ) );
			const want = [ [ ids.err.id, /^error/ ], [ ids.hang.id, /^timeout-/ ] ];
			want.push( REAL ? [ ids.ytbad.id, /^yt-/ ] : [ ids.yt.id, /^yt-timeout$/ ] );
			if ( ! phone ) {
				want.push( [ ids.yt.id, /^no-plyr$/ ] );
			}
			ok( want.every( ( w ) => has( w[ 0 ], w[ 1 ] ) ), `Each switch is logged in AMK → Troubleshooting with the device ("${ devLabel }": ${ mine.map( ( e ) => e.reason ).join( ', ' ) })` );
			wp( resetRate );
			await browser.close();
		}

		/* ---------------- Admin screens (with AMK_ADMIN_USER) ---------------- */
		if ( ENV.AMK_ADMIN_USER ) {
			console.log( '\nadmin · Troubleshooting log, Video links status, Test key' );
			const browser = await chromium.launch();
			const ctx = await browser.newContext( { viewport: { width: 1440, height: 900 }, deviceScaleFactor: SHOTS ? 2 : 1 } );
			const ap = await ctx.newPage();
			await ap.goto( BASE + '/wp-login.php', { waitUntil: 'domcontentloaded', timeout: 60000 } );
			await ap.fill( '#user_login', ENV.AMK_ADMIN_USER );
			await ap.fill( '#user_pass', ENV.AMK_ADMIN_PASS || '' );
			await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ).catch( () => {} ), ap.click( '#wp-submit' ) ] );
			await ap.goto( BASE + '/wp-admin/admin.php?page=amk-troubleshooting', { waitUntil: 'domcontentloaded', timeout: 60000 } );
			const rows = await ap.locator( '.amk-player-log tbody tr' ).count();
			ok( rows > 0 && ( await ap.locator( '.amk-player-log' ).innerText() ).includes( 'AMK player test: Drive forced error' ), `Troubleshooting lists the switches (${ rows } rows)` );
			await shot( ap, 'admin-troubleshooting-log', ap.locator( '#amk-player-log' ).locator( 'xpath=..' ) );
			if ( REAL ) {
				await ap.goto( BASE + '/wp-admin/admin.php?page=amk-video-links', { waitUntil: 'domcontentloaded', timeout: 60000 } );
				await ap.waitForFunction( () => ! document.querySelector( '[data-amk-drivecheck]' ), null, { timeout: 40000 } ).catch( () => {} );
				const cell = ap.locator( `[data-amk-player-check="${ ids.ok.id }"]` );
				const txt = ( await cell.count() ) ? await cell.innerText() : '';
				ok( /Drive – (custom|fallback) player/.test( txt ), `Video links: per-lesson status after a quick check ("${ txt.replace( /\s+/g, ' ' ).slice( 0, 90 ) }")` );
				const yt = ap.locator( `[data-amk-player-check="${ ids.yt.id }"]` );
				ok( ( await yt.count() ) && ( await yt.innerText() ).includes( 'YouTube – AMK player ✓' ), 'Video links: YouTube lessons show "YouTube – AMK player ✓"' );
				const row = ap.locator( `#lesson-${ ids.ok.id }` );
				await shot( ap, 'admin-video-links-status', ( await row.count() ) ? row : cell );
				await ap.goto( BASE + '/wp-admin/admin.php?page=amk-settings&tab=video', { waitUntil: 'domcontentloaded', timeout: 60000 } );
				await ap.selectOption( '#amk-key-test-lesson', String( ids.ok.id ) );
				await ap.click( '[data-amk-key-test-run]' );
				await ap.waitForFunction( () => {
					const r = document.querySelector( '[data-amk-key-test-result]' );
					return r && r.innerText && ! /Checking/.test( r.innerText );
				}, null, { timeout: 20000 } ).catch( () => {} );
				const res = await ap.locator( '[data-amk-key-test-result]' ).innerText();
				ok( /not valid|does not work/i.test( res ), `Test key: Google's real answer for the test key is explained ("${ res.replace( /\s+/g, ' ' ).slice( 0, 80 ) }")` );
				await shot( ap, 'admin-settings-video-test-key', ap.locator( '[data-amk-key-test]' ) );
				await ap.evaluate( () => document.querySelector( '.amk-key-help' ).scrollIntoView() );
				await shot( ap, 'admin-settings-video-guide', ap.locator( '.amk-key-help' ) );
			}
			await browser.close();
		}
	} finally {
		wp( `
			$b = json_decode( ${ JSON.stringify( backup ) }, true );
			update_option( AMK_Settings::OPTION, $b['s'] );
			if ( null === $b['log'] ) { delete_option( AMK_Player::LOG_OPTION ); } else { update_option( AMK_Player::LOG_OPTION, $b['log'], false ); }
			foreach ( ${ JSON.stringify( [ 'ok', 'err', 'hang', 'yt', 'ytbad' ].map( ( k ) => ids[ k ].id ) ) } as $l ) { wp_delete_post( $l, true ); }
			wp_delete_post( ${ ids.course }, true );
			${ resetRate }
		` );
	}
	console.log( `\n${ pass } of ${ pass + fails.length } checks passed.` );
	if ( notes.length ) {
		console.log( 'Notes:\n - ' + notes.join( '\n - ' ) );
	}
	if ( fails.length ) {
		console.log( 'FAILED:\n - ' + fails.join( '\n - ' ) );
		process.exit( 1 );
	}
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
