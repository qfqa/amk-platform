/**
 * AMK lesson player — visual test (1.0.6). Checks what Google Drive actually DRAWS, not the iframe's box.
 *
 * Run on a TEST site (it creates one course with one public Drive lesson and removes it at the end):
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --allow-root --path=/path/to/wordpress" \
 *   AMK_DRIVE_VIDEO=<public Drive video link> [AMK_REAL=1] [AMK_SHOTS=dir] [AMK_LABEL=after] \
 *   node tests/browser/player-visual.js
 *
 * Devices: desktop Chromium 1440 × 900, Android Chromium (Pixel 7), iPhone 15 (WebKit).
 * Scenarios, each made as hard as we can for the player:
 *   plain        — normal page load;
 *   css-hidden   — the plugin's stylesheet arrives 2 seconds late AND the player starts inside a hidden
 *                  (display: none) container that opens 2.5 seconds after the page is ready;
 *   css-zero     — the same, but the container starts 0 px wide instead of hidden.
 * After the box is shown, the test presses play, waits, saves a normal screenshot, then paints markers
 * inside Drive's own page and takes a second screenshot to measure:
 *   - a green square is drawn where Drive laid out its "Pop-out" button → its top-right corner must be within 80 px of the
 *     box's top-right corner;
 *   - Drive's page background is painted magenta (and so is the box behind the iframe) → the
 *     thumbnail / video must cover at least 90 % of the box's pixels;
 *   - a cyan line is drawn along the bottom edge of Drive's player → it must be visible at the bottom
 *     of the box (if it is missing, Drive's player is taller than the box and the video is cut off).
 * All three are counted from screenshot pixels.
 *
 * AMK_REAL=1 uses the real Drive player (needs drive.google.com, www.gstatic.com, ssl.gstatic.com,
 * youtube.googleapis.com, apis.google.com, play.google.com, lh3.googleusercontent.com). Without it, Drive
 * is replaced by a stand-in that behaves like the bug report: it lays its player out ONCE, at the size its
 * frame has when it loads, never again, and never shorter than 300 px (like Drive).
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
const LABEL = ENV.AMK_LABEL || '';
const DRIVE = ENV.AMK_DRIVE_VIDEO || 'https://drive.google.com/file/d/1AmkStandInDriveVideo000000000000/view';
const ONLY = ENV.AMK_ONLY || '';
let pass = 0;
const fails = [];
const results = [];
function ok( cond, name ) {
	if ( cond ) {
		pass++;
		console.log( '  ✓ ' + name );
	} else {
		fails.push( name );
		console.log( '  ✗ ' + name );
	}
	return cond;
}
function wp( code ) {
	const cmd = ENV.AMK_WP.trim().split( /\s+/ );
	return execFileSync( cmd[ 0 ], cmd.slice( 1 ).concat( [ 'eval', code ] ), { encoding: 'utf8' } ).trim();
}
const wait = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

// Stand-in: lays out once (like the reported bug) and never below 300 px tall (like Drive).
const STANDIN = `<!doctype html><html><head><meta name="viewport" content="width=device-width"><style>
html,body{margin:0;height:100%;overflow:hidden;background:#202124}
#amk-standin-player{position:absolute;left:0;top:0;overflow:hidden;background:repeating-linear-gradient(45deg,#c86a3c 0 18px,#6b8f4e 18px 36px,#e8e2d6 36px 54px)}
#amk-standin-player.playing{background:repeating-linear-gradient(-45deg,#2f5d8a 0 14px,#d9b44a 14px 28px,#f2f2f2 28px 42px)}
#play{position:absolute;left:50%;top:50%;width:64px;height:64px;margin:-32px 0 0 -32px;background:#111c;border-radius:14px}
.pop{position:absolute;top:12px;width:40px;height:40px;background:#0009}
#label{position:absolute;left:12px;bottom:12px;color:#fff;font:600 13px system-ui;background:#0008;padding:2px 6px}
</style></head><body><div id="amk-standin-player"><div id="play"></div><div id="label">TEST STAND-IN (lays out once)</div></div><div class="pop" aria-label="Pop-out"></div>
<script>
var p=document.getElementById('amk-standin-player'),W=innerWidth,H=Math.max(innerHeight,300);
p.style.width=W+'px';p.style.height=H+'px';document.querySelector('.pop').style.left=(W-52)+'px';
document.getElementById('play').addEventListener('click',function(){p.classList.add('playing');this.style.display='none';});
</script></body></html>`;

const DEVICES = [
	[ 'desktop-chromium', chromium, { viewport: { width: 1440, height: 900 } } ],
	[ 'android-chromium', chromium, devices[ 'Pixel 7' ] ],
	[ 'iphone15-webkit', webkit, devices[ 'iPhone 15' ] ],
];
const SCENARIOS = [ 'plain', 'css-hidden', 'css-zero' ];

// Wraps the player in a hidden or zero-width holder before the plugin's script runs, opens it later.
function holdScript( kind ) {
	return `(function(){
		if (!${ JSON.stringify( kind ) }) return;
		document.addEventListener('DOMContentLoaded', function(){
			var box = document.querySelector('.amk-player'); if (!box) return;
			var holder = document.createElement('div'); holder.className = 'amk-test-holder';
			holder.style.cssText = ${ JSON.stringify( kind ) } === 'hidden' ? 'display:none' : 'width:0;overflow:hidden';
			box.parentNode.insertBefore(holder, box); holder.appendChild(box);
			window.__amkHeld = Date.now();
			setTimeout(function(){ holder.style.cssText = 'display:block;width:auto'; window.__amkOpened = Date.now(); }, 2500);
		});
	})();`;
}

// Decodes a PNG in the browser and counts marker colours inside the box (rounded corners left out).
async function measure( page, png, dpr ) {
	return page.evaluate( async ( { b64, dpr } ) => {
		const img = new Image();
		img.src = 'data:image/png;base64,' + b64;
		await img.decode();
		const c = document.createElement( 'canvas' );
		c.width = img.width;
		c.height = img.height;
		const g = c.getContext( '2d' );
		g.drawImage( img, 0, 0 );
		const d = g.getImageData( 0, 0, c.width, c.height ).data;
		const R = Math.round( 18 * dpr );
		let total = 0, magenta = 0;
		const green = { n: 0, minX: 1e9, maxX: -1, minY: 1e9, maxY: -1 };
		const cyan = { n: 0, minY: 1e9, maxY: -1, minX: 1e9, maxX: -1 };
		for ( let y = 0; y < c.height; y++ ) {
			for ( let x = 0; x < c.width; x++ ) {
				const inCorner = ( x < R || x >= c.width - R ) && ( y < R || y >= c.height - R );
				if ( inCorner ) {
					continue;
				}
				const i = ( y * c.width + x ) * 4, r = d[ i ], gg = d[ i + 1 ], b = d[ i + 2 ];
				total++;
				if ( r > 200 && gg < 70 && b > 200 ) {
					magenta++;
				} else if ( r < 90 && gg > 190 && b < 90 ) {
					green.n++; green.minX = Math.min( green.minX, x ); green.maxX = Math.max( green.maxX, x ); green.minY = Math.min( green.minY, y ); green.maxY = Math.max( green.maxY, y );
				} else if ( r < 90 && gg > 190 && b > 190 ) {
					cyan.n++; cyan.minY = Math.min( cyan.minY, y ); cyan.maxY = Math.max( cyan.maxY, y ); cyan.minX = Math.min( cyan.minX, x ); cyan.maxX = Math.max( cyan.maxX, x );
				}
			}
		}
		const s = ( v ) => v / dpr;
		return {
			w: s( c.width ), h: s( c.height ),
			cover: 1 - magenta / total,
			pop: green.n ? { right: s( green.maxX + 1 ), top: s( green.minY ), w: s( green.maxX - green.minX + 1 ), h: s( green.maxY - green.minY + 1 ) } : null,
			bottom: cyan.n ? { y: s( cyan.maxY + 1 ), w: s( cyan.maxX - cyan.minX + 1 ) } : null,
		};
	}, { b64: png.toString( 'base64' ), dpr } );
}

// Paints the markers inside Drive's page (or the stand-in) and behind the iframe.
async function paintMarkers( page, frame ) {
	await page.addStyleTag( { content: '.amk .amk-player,.amk-player{background:#ff00ff !important}.amk-player>iframe{background:transparent !important}.amk-player__shield{display:none !important}' } );
	await frame.evaluate( () => {
		const st = document.createElement( 'style' );
		st.textContent = 'html,body{background:#ff00ff !important}' +
			'body *:not(img):not(iframe):not(video):not(canvas):not([aria-label="Pop-out"]):not([id="amk-bottom-marker"]):not([id="amk-pop-marker"]){background-color:transparent !important;background-image:none !important}' +
			'#amk-standin-player{background-image:repeating-linear-gradient(45deg,#c86a3c 0 18px,#6b8f4e 18px 36px,#e8e2d6 36px 54px) !important}' +
			'#amk-standin-player.playing{background-image:repeating-linear-gradient(-45deg,#2f5d8a 0 14px,#d9b44a 14px 28px,#f2f2f2 28px 42px) !important}' +
			'[aria-label="Pop-out"]{background:#00ff00 !important;opacity:1 !important;visibility:visible !important;border-radius:0 !important}' +
			'[aria-label="Pop-out"] *{visibility:hidden !important}';
		document.head.appendChild( st );
		// Drive fades its top bar out after play and puts the video layer over it, so a green square is drawn
		// on top of everything at the exact place where Drive laid out its pop-out button.
		const pop = document.querySelector( '[aria-label="Pop-out"]' );
		const pr = pop ? pop.getBoundingClientRect() : null;
		if ( pr && pr.width > 0 ) {
			const mark = document.createElement( 'div' );
			mark.id = 'amk-pop-marker';
			mark.style.cssText = 'position:fixed;z-index:2147483647;pointer-events:none;background:#00ff00;left:' + pr.left + 'px;top:' + pr.top + 'px;width:' + pr.width + 'px;height:' + pr.height + 'px';
			document.body.appendChild( mark );
		}
		// Drive's player: the embedded video frame (or the preview image), or the stand-in's player.
		const cands = Array.prototype.slice.call( document.querySelectorAll( 'iframe[src*="youtube"], img[aria-label="Preview image"], #amk-standin-player' ) )
			.map( ( e ) => e.getBoundingClientRect() ).filter( ( r ) => r.width > 0 && r.height > 0 );
		const r = cands.sort( ( a, b ) => b.width * b.height - a.width * a.height )[ 0 ];
		if ( r ) {
			const line = document.createElement( 'div' );
			line.id = 'amk-bottom-marker';
			line.style.cssText = 'position:fixed;z-index:2147483647;pointer-events:none;background:#00ffff;left:' + r.left + 'px;width:' + r.width + 'px;top:' + ( r.bottom - 6 ) + 'px;height:6px';
			document.body.appendChild( line );
			document.documentElement.setAttribute( 'data-amk-player-rect', [ r.left, r.top, r.width, r.height ].map( Math.round ).join( ',' ) );
		}
	} );
	await wait( 300 );
}

( async () => {
	if ( ! ENV.AMK_WP ) {
		console.log( 'Missing AMK_WP — see the top of this file.' );
		process.exit( 2 );
	}
	const version = wp( 'echo AMK_VERSION;' );
	// 1.0.7: this test checks Drive's iframe player (now also the AMK player's fallback), so the AMK player
	// (AMK Settings → Video) is switched off while it runs and put back afterwards.
	const amkPlayer = wp( "$s = get_option( AMK_Settings::OPTION, array() ); echo isset( $s['custom_player'] ) ? $s['custom_player'] : 'on';" );
	// 1.0.8: phones would get the mobile theatre (a poster) instead of the Drive player on the page; that has
	// its own test (theatre.js), so it is switched off here as well.
	const amkTheatre = wp( "$s = get_option( AMK_Settings::OPTION, array() ); echo isset( $s['drive_theatre'] ) ? $s['drive_theatre'] : 'on';" );
	wp( "$s = get_option( AMK_Settings::OPTION, array() ); $s['custom_player'] = 'off'; $s['drive_theatre'] = 'off'; update_option( AMK_Settings::OPTION, $s );" );
	const ids = JSON.parse( wp( `
		$c = wp_insert_post( array( 'post_type' => 'amk_course', 'post_status' => 'publish', 'post_title' => 'Player visual test course' ) );
		update_post_meta( $c, '_amk_access', 'free' ); update_post_meta( $c, '_amk_login', 'none' );
		$l = wp_insert_post( array( 'post_type' => 'amk_lesson', 'post_status' => 'publish', 'post_title' => 'Player visual test: drive', 'menu_order' => 1, 'post_content' => 'Player visual test lesson.' ) );
		update_post_meta( $l, '_amk_course_id', $c );
		$err = AMK_Video::save( $l, 'drive', ${ JSON.stringify( DRIVE ) } );
		update_post_meta( $l, '_amk_access', 'public' );
		if ( is_wp_error( $err ) ) { echo json_encode( array( 'error' => $err->get_error_message() ) ); return; }
		echo json_encode( array( 'course' => $c, 'lesson' => $l, 'url' => get_permalink( $l ) ) );
	` ) );
	if ( ids.error ) {
		console.log( 'Could not create the test lesson: ' + ids.error );
		process.exit( 2 );
	}
	console.log( `Plugin ${ version } at ${ BASE } — ${ REAL ? 'REAL Google Drive' : 'stand-in that lays out once' }` );
	const prefix = ( REAL ? 'real' : 'standin' ) + ( LABEL ? '-' + LABEL : '' );
	if ( SHOTS ) {
		fs.mkdirSync( SHOTS, { recursive: true } );
	}

	try {
		for ( const [ dname, engine, opts ] of DEVICES ) {
			if ( ONLY && dname.indexOf( ONLY ) === -1 ) {
				continue;
			}
			const browser = await engine.launch();
			for ( const scen of SCENARIOS ) {
				console.log( `\n${ dname } · ${ scen }` );
				const ctx = await browser.newContext( opts );
				const page = await ctx.newPage();
				const dpr = opts.deviceScaleFactor || 1;
				if ( ! REAL ) {
					await ctx.route( /^https:\/\/drive\.google\.com\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: STANDIN } ) );
				}
				if ( scen !== 'plain' ) {
					await ctx.route( /\/assets\/css\/amk\.css/, async ( r ) => {
						await wait( 2000 );
						r.continue();
					} );
				}
				await page.addInitScript( holdScript( scen === 'css-hidden' ? 'hidden' : scen === 'css-zero' ? 'zero' : '' ) );
				await page.goto( ids.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
				if ( scen !== 'plain' ) {
					await page.waitForFunction( () => window.__amkOpened, null, { timeout: 30000 } );
				}
				const box = page.locator( '.amk-player' );
				await box.scrollIntoViewIfNeeded();
				await wait( REAL ? 5000 : 2000 );
				const tag = `${ prefix }-${ dname }-${ scen }`;
				if ( SHOTS ) {
					await box.screenshot( { path: path.join( SHOTS, tag + '-1-before-play.png' ) } );
				}
				const info = await page.evaluate( () => {
					const b = document.querySelector( '.amk-player' ), f = b.querySelector( 'iframe' );
					return { lazy: f.getAttribute( 'loading' ), dataSrc: f.hasAttribute( 'data-src' ), loaded: b.getAttribute( 'data-amk-loaded' ), reloads: b.getAttribute( 'data-amk-reloads' ) || '0', fit: b.getAttribute( 'data-amk-fit' ) || '' };
				} );
				const bb = await box.boundingBox();
				await page.mouse.click( bb.x + bb.width / 2, bb.y + bb.height / 2 );
				await wait( REAL ? 4000 : 800 );
				if ( SHOTS ) {
					await box.screenshot( { path: path.join( SHOTS, tag + '-2-after-play.png' ) } );
				}
				const frame = page.frames().find( ( f ) => /drive\.google\.com\/file/.test( f.url() ) );
				if ( ! ok( !! frame, `${ dname } ${ scen }: Drive frame loaded` ) ) {
					await ctx.close();
					continue;
				}
				const inner = await frame.evaluate( () => ( { w: innerWidth, h: innerHeight, player: document.documentElement.getAttribute( 'data-amk-player-rect' ) } ) );
				await paintMarkers( page, frame );
				const png = await box.screenshot( SHOTS ? { path: path.join( SHOTS, tag + '-3-markers.png' ) } : {} );
				const m = await measure( page, png, dpr );
				const dist = m.pop ? Math.hypot( m.w - m.pop.right, m.pop.top ) : null;
				const row = { device: dname, scenario: scen, box: Math.round( m.w ) + '×' + Math.round( m.h ), cover: Math.round( m.cover * 1000 ) / 10, popDist: dist === null ? null : Math.round( dist ), bottom: m.bottom ? Math.round( m.bottom.y ) : null, frame: inner.w + '×' + inner.h, ...info };
				results.push( row );
				console.log( '    ' + JSON.stringify( row ) );
				ok( m.cover >= 0.9, `${ dname } ${ scen }: thumbnail/video covers ≥ 90% of the box (${ row.cover }%)` );
				ok( dist !== null && dist <= 80, `${ dname } ${ scen }: Drive's pop-out within 80 px of the box's top-right (${ dist === null ? 'not visible' : Math.round( dist ) + ' px' })` );
				ok( !! m.bottom && m.bottom.y >= m.h - 12 && m.bottom.w >= ( m.w - 36 ) * 0.95, `${ dname } ${ scen }: bottom edge of Drive's player visible at the bottom of the box (video not cut off)` );
				await ctx.close();
			}
			await browser.close();
		}
	} finally {
		wp( `$s = get_option( AMK_Settings::OPTION, array() ); $s['custom_player'] = ${ JSON.stringify( amkPlayer ) }; $s['drive_theatre'] = ${ JSON.stringify( amkTheatre ) }; update_option( AMK_Settings::OPTION, $s );` );
		wp( `wp_delete_post( ${ ids.lesson }, true ); wp_delete_post( ${ ids.course }, true );` );
	}
	if ( ENV.AMK_JSON ) {
		fs.writeFileSync( ENV.AMK_JSON, JSON.stringify( { version, real: REAL, results, fails }, null, 1 ) );
	}
	console.log( `\n${ pass } passed, ${ fails.length } failed` );
	if ( fails.length ) {
		console.log( fails.map( ( f ) => ' - ' + f ).join( '\n' ) );
	}
	process.exit( fails.length ? 1 : 0 );
} )();
