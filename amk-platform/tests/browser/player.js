/**
 * AMK lesson player test (1.0.5, updated 1.0.6): Google Drive and YouTube on desktop Chromium,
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
	// 1.0.7: this test checks the Drive / YouTube iframe players (now also the AMK player's fallback), so the
	// AMK player (AMK Settings → Video) is switched off while it runs and put back afterwards.
	const amkPlayer = wp( "$s = get_option( AMK_Settings::OPTION, array() ); echo isset( $s['custom_player'] ) ? $s['custom_player'] : 'on';" );
	// 1.0.8: phones would get the mobile theatre (a poster) instead of the Drive player on the page; that has
	// its own test (theatre.js), so it is switched off here as well.
	const amkTheatre = wp( "$s = get_option( AMK_Settings::OPTION, array() ); echo isset( $s['drive_theatre'] ) ? $s['drive_theatre'] : 'on';" );
	wp( "$s = get_option( AMK_Settings::OPTION, array() ); $s['custom_player'] = 'off'; $s['drive_theatre'] = 'off'; update_option( AMK_Settings::OPTION, $s );" );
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
					const fit = parseFloat( b.getAttribute( 'data-amk-fit' ) || '1' );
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
						fit,
						lazy: f.getAttribute( 'loading' ),
						src: f.getAttribute( 'src' ),
						loaded: parseInt( b.getAttribute( 'data-amk-loaded' ) || '0', 10 ),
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
					if ( g.fit > 1 ) {
						// Drive never makes its player shorter than 300 px: in a shorter box it is built at a
						// 16:9 size 300 px tall and scaled down to the box (1.0.6).
						ok( prov === 'drive' && inner && near( inner[ 1 ], 300, 1 ) && near( inner[ 0 ], g.box[ 2 ] * g.fit, 2 ) && near( inner[ 0 ] / inner[ 1 ], g.box[ 2 ] / g.box[ 3 ], 0.02 ), `Drive is built at ${ inner ? inner.join( '×' ) : '?' } (300 px tall, same 16:9 shape) and scaled ×${ ( 1 / g.fit ).toFixed( 3 ) } to fit the box` );
					} else {
						ok( inner && near( inner[ 0 ], g.box[ 2 ], 1 ) && near( inner[ 1 ], g.box[ 3 ], 1 ), `The player inside sees the same size (${ inner ? inner.join( '×' ) : '?' }), so it centres its video` );
					}
				}
				if ( prov === 'drive' ) {
					ok( g.lazy === null && g.src && g.loaded > 0, `Drive: no loading="lazy"; src set by amk.js once the box was ${ g.loaded } px wide` );
					ok( phone ? g.fit > 1 : g.fit === 1, phone ? `Phone: box is under 300 px tall, so Drive is fitted (×${ g.fit })` : 'Computer: box is 300 px or taller, no fitting needed' );
					// Width changes by more than 80 px: Drive loads again once (after a pause), while untouched.
					const vp = page.viewportSize();
					await page.setViewportSize( { width: phone ? vp.height : 760, height: phone ? vp.width : vp.height } );
					await page.waitForTimeout( REAL ? 2500 : 900 );
					const r1 = await page.evaluate( () => [ document.querySelector( '.amk-player' ).getAttribute( 'data-amk-reloads' ), Math.round( document.querySelector( '.amk-player' ).getBoundingClientRect().width ) ] );
					ok( r1[ 0 ] === '1', `${ phone ? 'Turned sideways' : 'Window made narrower' } (box ${ g.loaded } → ${ r1[ 1 ] } px): Drive reloaded once (${ r1[ 0 ] || 0 })` );
					await page.setViewportSize( vp );
					await page.waitForTimeout( REAL ? 2500 : 900 );
					const r2 = await page.evaluate( () => document.querySelector( '.amk-player' ).getAttribute( 'data-amk-reloads' ) );
					ok( r2 === '2', `Back to the first size: reloaded once more (${ r2 })` );
					await page.waitForTimeout( REAL ? 3000 : 300 );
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
				const k = g.fit || 1; // taps land in the player's own (unscaled) pixels
				// Taps are read from every frame inside the player: Drive puts its video in a YouTube frame of its
				// own, at 0,0 and the same size, so a tap on the video lands there, not in Drive's page.
				const allTaps = async () => ( await Promise.all( page.frames().filter( ( f ) => f !== page.mainFrame() ).map( ( f ) => f.evaluate( () => window.__amkTaps || [] ).catch( () => [] ) ) ) ).flat();
				let taps = await allTaps();
				const hit = taps.find( ( t ) => near( t.x, ( r.width / 2 ) * k, 3 * k ) && near( t.y, ( r.height / 2 ) * k, 3 * k ) );
				ok( !! hit, `${ phone ? 'Tap' : 'Click' } on the centre arrives inside the player (${ taps.map( ( t ) => t.type ).join( ',' ) || 'nothing' })` );
				await shot( '2-after-play' );
				if ( prov === 'drive' ) {
					// After someone has used the player, a size change must not reload it (that would stop the video).
					const vp = page.viewportSize();
					await page.setViewportSize( { width: phone ? vp.height : 760, height: phone ? vp.width : vp.height } );
					await page.waitForTimeout( 900 );
					const r3 = await page.evaluate( () => document.querySelector( '.amk-player' ).getAttribute( 'data-amk-reloads' ) );
					ok( r3 === '2', `After play, a size change does not reload the player (${ r3 })` );
					await page.setViewportSize( vp );
					await page.waitForTimeout( 600 );
				}
				// Full screen corner: only check the event arrives (do not leave full screen open).
				await page.evaluate( () => {
					window.__amkFsExit = () => document.fullscreenElement && document.exitFullscreen();
					document.addEventListener( 'fullscreenchange', window.__amkFsExit );
				} );
				if ( phone ) {
					await page.touchscreen.tap( r.x + r.width - 22, r.y + r.height - 22 );
				} else {
					await page.mouse.click( r.x + r.width - 22, r.y + r.height - 22 );
				}
				await page.waitForTimeout( 400 );
				taps = await allTaps();
				const cornerHit = taps.some( ( t ) => near( t.x, ( r.width - 22 ) * k, 3 * k ) && near( t.y, ( r.height - 22 ) * k, 3 * k ) );
				ok( cornerHit, `${ phone ? 'Tap' : 'Click' } on the full-screen corner arrives inside the player` + ( cornerHit ? '' : ' (taps seen: ' + taps.map( ( t ) => t.type + '@' + t.x + ',' + t.y ).join( ' ' ) + '; at the corner: ' + await page.evaluate( ( [ x, y ] ) => { const e = document.elementFromPoint( x, y ); return e ? e.tagName + '.' + e.className : 'none'; }, [ r.x + r.width - 22 - ( await page.evaluate( () => window.scrollX ) ), r.y + r.height - 22 - ( await page.evaluate( () => window.scrollY ) ) ] ) + ')' ) );
				// Full screen of the frame itself: the browser must show it over the whole screen, unscaled.
				const fsr = await page.evaluate( async () => {
					document.removeEventListener( 'fullscreenchange', window.__amkFsExit );
					const f = document.querySelector( '.amk-player iframe' );
					if ( ! f.requestFullscreen ) {
						return 'no element full screen in this browser';
					}
					try {
						await f.requestFullscreen();
					} catch ( e ) {
						return 'refused: ' + e.message;
					}
					await new Promise( ( res ) => setTimeout( res, 400 ) );
					const q = f.getBoundingClientRect();
					const out = [ Math.round( q.width ), Math.round( q.height ), window.innerWidth, window.innerHeight, getComputedStyle( f ).transform ];
					await document.exitFullscreen();
					await new Promise( ( res ) => setTimeout( res, 300 ) );
					return out;
				} );
				if ( Array.isArray( fsr ) ) {
					ok( near( fsr[ 0 ], fsr[ 2 ], 1 ) && near( fsr[ 1 ], fsr[ 3 ], 1 ) && fsr[ 4 ] === 'none', `Full screen fills the screen, unscaled (${ fsr[ 0 ] }×${ fsr[ 1 ] } of ${ fsr[ 2 ] }×${ fsr[ 3 ] }, transform ${ fsr[ 4 ] })` );
				} else {
					notes.push( `${ dname } ${ prov }: full screen of the frame not checked — ${ fsr }` );
				}
				await ctx.close();
			}
			await browser.close();
		}
	} finally {
		wp( `$s = get_option( AMK_Settings::OPTION, array() ); $s['custom_player'] = ${ JSON.stringify( amkPlayer ) }; $s['drive_theatre'] = ${ JSON.stringify( amkTheatre ) }; update_option( AMK_Settings::OPTION, $s );` );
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
