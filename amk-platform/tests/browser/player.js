/**
 * AMK lesson player test (1.0.5): Google Drive and YouTube on desktop Chromium,
 * Android Chromium (Pixel 7) and iPhone 15 (WebKit, Safari's engine).
 *
 * Run on a TEST site (it creates one course with two public lessons and removes them at the end):
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --allow-root --path=/path/to/wordpress" \
 *   AMK_DRIVE_VIDEO=<public Drive video link> AMK_YOUTUBE_VIDEO=<YouTube link> \
 *   [AMK_REAL=1] [AMK_SHOTS=docs/mobile-screenshots/player] node tests/browser/player.js
 *
 * AMK_REAL=1 loads the real Drive and YouTube players (needs drive.google.com, www.youtube-nocookie.com
 * and their asset hosts). Without it, Drive and YouTube are replaced by a local stand-in page with the
 * same button positions, so the page layout and the tap paths can be checked offline. Screenshots are
 * named real-… or standin-… so the two are never confused.
 *
 * Checks per device and provider: the box is 16:9 and centred, the iframe fills it exactly, the page
 * inside the iframe sees that same size, nothing (no tint, poster or cover) sits over the video,
 * a tap on the centre and on the full-screen corner reaches the iframe, Drive's pop-out corner is
 * covered only where the setting says, and on phones the page uses the safe area.
 */
'use strict';
const fs = require( 'fs' );
const path = require( 'path' );
const { chromium, webkit, devices } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );

const BASE = ( process.env.AMK_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const ENV = process.env;
const REAL = ENV.AMK_REAL === '1';
const SHOTS = ENV.AMK_SHOTS || '';
const DRIVE = ENV.AMK_DRIVE_VIDEO || 'https://drive.google.com/file/d/1AmkStandInDriveVideo000000000000/view';
const YOUTUBE = ENV.AMK_YOUTUBE_VIDEO || 'https://youtu.be/AmkStandIn1';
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
function wp( code ) {
	const cmd = ENV.AMK_WP.trim().split( /\s+/ );
	return execFileSync( cmd[ 0 ], cmd.slice( 1 ).concat( [ 'eval', code ] ), { encoding: 'utf8' } ).trim();
}
const near = ( a, b, d ) => Math.abs( a - b ) <= ( d || 1 );

// Stand-in for Drive / YouTube: same layout idea (pop-out top right, play in the centre,
// controls along the bottom with full screen bottom right). Clearly labelled as a stand-in.
const STANDIN = `<!doctype html><html><head><meta name="viewport" content="width=device-width"><style>
html,body{margin:0;height:100%;overflow:hidden;background:#111;color:#fff;font:600 14px system-ui,sans-serif}
#label{position:absolute;left:12px;top:12px;opacity:.8}#pop{position:absolute;top:12px;right:12px;width:40px;height:40px;border:2px solid #fff;box-sizing:border-box}
#play{position:absolute;left:50%;top:50%;width:68px;height:48px;margin:-24px 0 0 -34px;background:#e33;border-radius:12px}
#bar{position:absolute;left:12px;right:60px;bottom:22px;height:4px;background:#888}#fs{position:absolute;right:10px;bottom:8px;width:36px;height:36px;border:2px solid #fff;box-sizing:border-box}
body.playing{background:#1d4d2b}body.playing #play{background:#2c2}</style></head>
<body><div id="label">TEST STAND-IN (not the real player)</div><div id="pop"></div><div id="play"></div><div id="bar"></div><div id="fs"></div>
<script>document.getElementById('play').addEventListener('click',function(){document.body.classList.add('playing')});</script></body></html>`;

const DEVICES = [
	[ 'desktop-chromium', chromium, { viewport: { width: 1440, height: 900 } } ],
	[ 'android-chromium', chromium, devices[ 'Pixel 7' ] ],
	[ 'iphone15-webkit', webkit, devices[ 'iPhone 15' ] ],
];

( async () => {
	if ( ! ENV.AMK_WP ) {
		console.log( 'Missing AMK_WP — see the top of this file.' );
		process.exit( 2 );
	}
	const setting = wp( "$s = get_option( AMK_Settings::OPTION, array() ); echo isset( $s['drive_popout'] ) ? $s['drive_popout'] : 'desktop';" );
	const ids = JSON.parse( wp( `
		$c = wp_insert_post( array( 'post_type' => 'amk_course', 'post_status' => 'publish', 'post_title' => 'Player test course' ) );
		update_post_meta( $c, '_amk_access', 'free' ); update_post_meta( $c, '_amk_login', 'none' );
		$out = array( 'course' => $c );
		foreach ( array( 'drive' => ${ JSON.stringify( DRIVE ) }, 'youtube' => ${ JSON.stringify( YOUTUBE ) } ) as $k => $link ) {
			$l = wp_insert_post( array( 'post_type' => 'amk_lesson', 'post_status' => 'publish', 'post_title' => 'Player test: ' . $k, 'menu_order' => 'drive' === $k ? 1 : 2, 'post_content' => 'Player test lesson.' ) );
			update_post_meta( $l, '_amk_course_id', $c );
			$err = AMK_Video::save( $l, $k, $link );
			$out[ $k ] = array( 'id' => $l, 'url' => get_permalink( $l ), 'err' => $err, 'provider' => AMK_Video::provider( $l ) );
		}
		echo wp_json_encode( $out );
	` ) );
	if ( SHOTS ) {
		fs.mkdirSync( SHOTS, { recursive: true } );
	}
	try {
		for ( const p of [ 'drive', 'youtube' ] ) {
			ok( ! ids[ p ].err && ids[ p ].provider === p, `Test lesson for ${ p } saved (provider detected: ${ ids[ p ].provider })` );
		}
		for ( const [ dname, engine, opts ] of DEVICES ) {
			let browser;
			try {
				browser = await engine.launch();
			} catch ( e ) {
				notes.push( `${ dname }: browser not available here (${ e.message.split( '\n' )[ 0 ].slice( 0, 90 ) })` );
				console.log( `\n${ dname }: SKIPPED — browser not installed` );
				continue;
			}
			const phone = !! opts.isMobile;
			for ( const prov of [ 'drive', 'youtube' ] ) {
				console.log( `\n${ dname } · ${ prov } · ${ REAL ? 'real player' : 'stand-in player' }` );
				const ctx = await browser.newContext( opts );
				if ( ! REAL ) {
					await ctx.route( /^https:\/\/(drive\.google\.com|www\.youtube-nocookie\.com)\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: STANDIN } ) );
				}
				// Record taps inside the video frame (runs in every frame, the cross-origin player too).
				await ctx.addInitScript( () => {
					if ( window.top === window ) {
						return;
					}
					window.__amkTaps = [];
					const rec = ( e ) => {
						const pt = e.touches && e.touches[ 0 ] ? e.touches[ 0 ] : e;
						window.__amkTaps.push( { type: e.type, x: Math.round( pt.clientX ), y: Math.round( pt.clientY ) } );
					};
					[ 'pointerdown', 'touchstart', 'mousedown', 'click' ].forEach( ( t ) => window.addEventListener( t, rec, true ) );
				} );
				const page = await ctx.newPage();
				await page.goto( ids[ prov ].url, { waitUntil: 'load' } );
				const box = page.locator( '.amk-player' ).first();
				await box.scrollIntoViewIfNeeded();
				await page.waitForTimeout( REAL ? 4000 : 800 );
				const g = await page.evaluate( () => {
					const b = document.querySelector( '.amk-player' );
					const f = b.querySelector( 'iframe' );
					const r = b.getBoundingClientRect();
					const q = f.getBoundingClientRect();
					// The video's column: the main column on wide screens; on phones that column is
					// "display: contents", so the page container.
					const col = b.closest( '.amk-player-main' );
					const cont = col && col.getBoundingClientRect().width > 0 ? col : ( b.closest( '.amk-container' ) || document.body );
					const cr = cont.getBoundingClientRect();
					const cs = getComputedStyle( cont );
					// Anything on top of the video, or any tint on the way up?
					let dim = '';
					for ( let e = f; e && e !== document.documentElement; e = e.parentElement ) {
						const s = getComputedStyle( e );
						if ( parseFloat( s.opacity ) < 1 || ( s.filter && s.filter !== 'none' ) ) {
							dim = e.className || e.tagName;
						}
					}
					const at = ( x, y ) => {
						const el = document.elementFromPoint( x, y );
						return el === f ? 'iframe' : ( el ? el.className || el.tagName : 'none' );
					};
					const shield = b.querySelector( '.amk-player__shield' );
					const sr = shield ? shield.getBoundingClientRect() : null;
					return {
						box: [ r.left, r.top, r.width, r.height ],
						frame: [ q.left, q.top, q.width, q.height ],
						inner: [ cr.left + parseFloat( cs.paddingLeft ), cr.right - parseFloat( cs.paddingRight ) ],
						vw: document.documentElement.clientWidth,
						dim,
						centre: at( r.left + r.width / 2, r.top + r.height / 2 ),
						fullscreen: at( r.right - 22, r.bottom - 22 ),
						progress: at( r.left + r.width * 0.4, r.bottom - 24 ),
						corner: at( r.right - 28, r.top + 28 ),
						cornerOut: at( r.right - 70, r.top + 28 ),
						shield: sr && sr.width ? [ Math.round( sr.width ), Math.round( sr.height ), getComputedStyle( shield ).backgroundColor ] : null,
						cover: document.documentElement.classList.contains( 'amk-cover' ),
						viewport: ( document.querySelector( 'meta[name="viewport"]' ) || {} ).content || '',
					};
				} );
				ok( near( g.box[ 3 ], g.box[ 2 ] * 9 / 16, 1.5 ), `Box is 16:9 (${ Math.round( g.box[ 2 ] ) }×${ Math.round( g.box[ 3 ] ) })` );
				ok( g.frame.every( ( v, i ) => near( v, g.box[ i ], 0.6 ) ), 'Iframe fills the box exactly' );
				ok( near( g.box[ 0 ], g.inner[ 0 ], 1 ) && near( g.box[ 0 ] + g.box[ 2 ], g.inner[ 1 ], 1 ), 'Video uses the full width of its column, no side gaps' );
				if ( phone ) {
					ok( near( g.box[ 0 ], g.vw - ( g.box[ 0 ] + g.box[ 2 ] ), 1 ), `Centred on the phone (${ Math.round( g.box[ 0 ] ) } px each side)` );
				}
				const frame = page.frames().find( ( f ) => f !== page.mainFrame() && /drive\.google|youtube/.test( f.url() ) );
				ok( !! frame, 'Player frame loaded: ' + ( frame ? frame.url().replace( /\?.*/, '' ).slice( 0, 70 ) : 'none' ) );
				if ( frame ) {
					const inner = await frame.evaluate( () => [ window.innerWidth, window.innerHeight ] ).catch( () => null );
					ok( inner && near( inner[ 0 ], g.box[ 2 ], 1 ) && near( inner[ 1 ], g.box[ 3 ], 1 ), `The player inside sees the same size (${ inner ? inner.join( '×' ) : '?' }), so it centres its video` );
				}
				ok( ! g.dim, 'No tint or fading over the video' + ( g.dim ? ' (' + g.dim + ')' : '' ) );
				ok( g.centre === 'iframe', 'Centre (play) reaches the iframe: ' + g.centre );
				ok( g.fullscreen === 'iframe', 'Full-screen corner reaches the iframe: ' + g.fullscreen );
				ok( g.progress === 'iframe', 'Progress bar reaches the iframe: ' + g.progress );
				ok( g.cornerOut === 'iframe', 'Next to the pop-out corner reaches the iframe' );
				const wantShield = prov === 'drive' && ( setting === 'all' || ( setting === 'desktop' && ! phone ) );
				ok( wantShield ? g.corner === 'amk-player__shield' : g.corner === 'iframe', `Pop-out corner: ${ wantShield ? 'covered' : 'not covered' } (setting "${ setting }", ${ phone ? 'touch' : 'mouse' })` );
				if ( g.shield ) {
					ok( g.shield[ 0 ] === 56 && g.shield[ 1 ] === 56 && /rgba\(0, 0, 0, 0\)|transparent/.test( g.shield[ 2 ] ), 'Cover is 56×56 px and fully transparent' );
				}
				if ( phone ) {
					ok( g.cover && /viewport-fit=cover/.test( g.viewport ), 'Phone: page reaches the safe area (viewport-fit=cover) so bottom padding uses env(safe-area-inset-bottom)' );
				}
				const shot = ( step ) => SHOTS ? page.screenshot( { path: path.join( SHOTS, `${ REAL ? 'real' : 'standin' }-${ dname }-${ prov }-${ step }.png` ) } ) : null;
				await shot( '1-before-play' );
				// Tap / click the centre, then the full-screen corner: the frame must receive both.
				const r = await box.boundingBox();
				const cx = r.x + r.width / 2;
				const cy = r.y + r.height / 2;
				if ( phone ) {
					await page.touchscreen.tap( cx, cy );
				} else {
					await page.mouse.click( cx, cy );
				}
				await page.waitForTimeout( REAL ? 3000 : 400 );
				let taps = frame ? await frame.evaluate( () => window.__amkTaps || [] ).catch( () => [] ) : [];
				const hit = taps.find( ( t ) => near( t.x, r.width / 2, 3 ) && near( t.y, r.height / 2, 3 ) );
				ok( !! hit, `${ phone ? 'Tap' : 'Click' } on the centre arrives inside the player (${ taps.map( ( t ) => t.type ).join( ',' ) || 'nothing' })` );
				await shot( '2-after-play' );
				const before = taps.length;
				// Full screen corner: only check the event arrives (do not leave full screen open).
				await page.evaluate( () => {
					document.addEventListener( 'fullscreenchange', () => document.fullscreenElement && document.exitFullscreen() );
				} );
				if ( phone ) {
					await page.touchscreen.tap( r.x + r.width - 22, r.y + r.height - 22 );
				} else {
					await page.mouse.click( r.x + r.width - 22, r.y + r.height - 22 );
				}
				await page.waitForTimeout( 400 );
				taps = frame ? await frame.evaluate( () => window.__amkTaps || [] ).catch( () => [] ) : [];
				ok( taps.slice( before ).some( ( t ) => near( t.x, r.width - 22, 3 ) && near( t.y, r.height - 22, 3 ) ), `${ phone ? 'Tap' : 'Click' } on the full-screen corner arrives inside the player` );
				await ctx.close();
			}
			await browser.close();
		}
	} finally {
		wp( `foreach ( array( ${ ids.course }, ${ ids.drive.id }, ${ ids.youtube.id } ) as $i ) { wp_delete_post( $i, true ); }` );
	}
	for ( const n of notes ) {
		console.log( '\nNote: ' + n );
	}
	console.log( `\n${ pass } of ${ pass + fails.length } checks passed (${ REAL ? 'real players' : 'stand-in players' }).` );
	if ( fails.length ) {
		console.log( 'FAILED:\n - ' + fails.join( '\n - ' ) );
		process.exit( 1 );
	}
} )();
