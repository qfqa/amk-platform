/**
 * AMK mobile theatre for Google Drive (1.0.8, layout 1.0.9) — browser test.
 *
 * Run on a TEST site (it creates one course with one public Drive lesson and removes it at the end):
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --allow-root --path=/path/to/wordpress" \
 *   [AMK_DRIVE_VIDEO=<public Drive video link>] [AMK_REAL=1] [AMK_SHOTS=dir] node tests/browser/theatre.js
 *
 * Devices: Android Chromium (Pixel 7) and iPhone 15 (WebKit), each in portrait and landscape, plus desktop
 * Chromium 1440 × 900 (must stay the inline Drive player). For each phone view:
 *   - the poster shows (16:9, picture, gold play button ≥ 72 px, "Tap to watch" + duration, no Drive link,
 *     no Drive frame on the page);
 *   - a tap opens the layer: fixed, full viewport, black, above everything, dialog + aria-modal, page
 *     scroll locked, ✕ ≥ 48 px top-left, title, rotate hint in portrait only (gone after 3 s), focus trap;
 *   - the Drive frame is created only now and fills the layer correctly: portrait = the whole safe area
 *     below a 64 px top bar (✕, title, hint), landscape = the whole safe area right of a 64 px strip for ✕,
 *     built at least 484 px tall (1.0.11; scaled down to fit when shorter) so Drive uses its one-row layout
 *     (all buttons in one row at the bottom, seek bar just above, only the bottom shaded); no rounded corners; on Android the
 *     layer is in full screen;
 *   - Drive's own controls (revealed for the check) all lie inside the frame and none is under ✕, the
 *     title or the hint (1.0.8 cut off Drive's play row in portrait: its frame was 300 px tall);
 *   - pixel check (as in player-visual.js): Drive's pop-out button is drawn within 80 px of the video area's
 *     top-right corner (in landscape that is the layer's top-right corner), the video covers ≥ 90 % of the
 *     area and the bottom edge of Drive's player is visible (not cut off);
 *   - turning the phone while open resizes the frame without loading it again (1.0.10: the video keeps
 *     playing); on Android, if the phone leaves full screen while turning, the layer stays open and a Full
 *     screen button brings it back, while leaving full screen without turning (Back) still closes it;
 *   - ✕, the Back button and Esc each close it: the frame is removed (playback stops), the page does not
 *     jump, focus returns to the play button, and "Mark complete / Next lesson" ends up in view.
 * Computers (no theatre): desktop 1440 px, a touch-screen laptop (1366 px with touch) and a 900 px desktop window
 * keep the Drive player on the page. With AMK_SHOTS and AMK_ONLY=desktop AMK_LABEL=before on 1.0.7, then
 * AMK_LABEL=after on 1.0.8, the 1440 px screenshots of both are compared pixel by pixel.
 * Screenshots: AMK_SHOTS (e.g. docs/mobile-screenshots/player/theatre).
 *
 * AMK_REAL=1 uses the real Drive player (drive.google.com and Google's script hosts must be reachable).
 * Without it, Drive is replaced by a stand-in that, like Drive, lays its player out at the size of its frame
 * (again when the frame is resized), never shorter than 300 px, and (like Drive's landscape phone layout) puts its
 * control row 420 px down in a landscape frame up to 480 px tall, so a shorter frame cuts it off, with its
 * Settings button floating higher up (as Drive's phone-landscape layout does): only a frame taller than 480 px
 * gets one row of buttons.
 */
'use strict';
const fs = require( 'fs' );
const path = require( 'path' );
const { chromium, webkit, devices } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );

const ENV = process.env;
const REAL = ENV.AMK_REAL === '1';
const SHOTS = ENV.AMK_SHOTS || '';
const DRIVE = ENV.AMK_DRIVE_VIDEO || 'https://drive.google.com/file/d/1AmkStandInDriveVideo000000000000/view';
const ONLY = ENV.AMK_ONLY || '';
const LABEL = ENV.AMK_LABEL || 'after';
const DURATION = '12:30';
let pass = 0;
const fails = [];
const rows = [];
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
function setting( key, value ) {
	return wp( `$s = get_option( AMK_Settings::OPTION, array() ); echo isset( $s[ ${ JSON.stringify( key ) } ] ) ? $s[ ${ JSON.stringify( key ) } ] : '__unset'; ` +
		( undefined === value ? '' : ( '__unset' === value ? `unset( $s[ ${ JSON.stringify( key ) } ] );` : `$s[ ${ JSON.stringify( key ) } ] = ${ JSON.stringify( value ) };` ) + ' update_option( AMK_Settings::OPTION, $s );' ) );
}
const wait = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

// Stand-in: never below 300 px tall (like Drive), and laid out again when its frame is resized, as Drive's
// phone layouts are (measured with the real Drive player for 1.0.10). Its label text is kept as it was, so the
// desktop screenshots of older versions still compare pixel for pixel.
const STANDIN = `<!doctype html><html><head><meta name="viewport" content="width=device-width"><style>
html,body{margin:0;height:100%;overflow:hidden;background:#202124}
#amk-standin-player{position:absolute;left:0;top:0;overflow:hidden;background:repeating-linear-gradient(45deg,#c86a3c 0 18px,#6b8f4e 18px 36px,#e8e2d6 36px 54px)}
#amk-standin-player.playing{background:repeating-linear-gradient(-45deg,#2f5d8a 0 14px,#d9b44a 14px 28px,#f2f2f2 28px 42px)}
#play{position:absolute;left:50%;top:50%;width:64px;height:64px;margin:-32px 0 0 -32px;background:#111c;border-radius:14px}
.pop{position:absolute;top:12px;width:40px;height:40px;background:#0009}
#label{position:absolute;left:12px;bottom:12px;color:#fff;font:600 13px system-ui;background:#0008;padding:2px 6px}
</style></head><body><div id="amk-standin-player"><div id="play"></div><div id="label">TEST STAND-IN (lays out once)</div></div><div class="pop" aria-label="Pop-out"></div>
<section class="VUN2V qHQLBe" style="position:absolute;left:0;right:0;top:0;height:0"><button aria-label="Play" style="position:absolute;left:16px;width:96px;height:48px;border:0;background:#fff"></button><button aria-label="Settings" style="position:absolute;right:16px;width:48px;height:48px;border:0;background:#fff"></button></section>
<style>section.qHQLBe{display:none}</style>
<script>
var p=document.getElementById('amk-standin-player');
function lay(){var W=innerWidth,H=Math.max(innerHeight,300);p.style.width=W+'px';p.style.height=H+'px';document.querySelector('.pop').style.left=(W-52)+'px';
var land=W>innerHeight&&innerHeight<=480,need=land?420:300;document.querySelectorAll('section.VUN2V button').forEach(function(b){b.style.top=(land&&'Settings'===b.getAttribute('aria-label')?Math.round(innerHeight*0.55):Math.max(innerHeight,need)-60)+'px';});}
lay();addEventListener('resize',lay);var W=innerWidth,H=Math.max(innerHeight,300);
document.documentElement.setAttribute('data-built',W+'x'+H);
document.getElementById('play').addEventListener('click',function(){p.classList.add('playing');this.style.display='none';parent.postMessage('amk-standin-playing','*');});
</script></body></html>`;
// Stand-in for Drive's thumbnail (a picture, so the poster has something to show).
const THUMB = `<svg xmlns="http://www.w3.org/2000/svg" width="1280" height="720" viewBox="0 0 1280 720"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3d6b8f"/><stop offset="1" stop-color="#c8a36a"/></linearGradient></defs><rect width="1280" height="720" fill="url(#g)"/><circle cx="980" cy="210" r="120" fill="#f4e3b5" opacity=".7"/><rect x="140" y="420" width="560" height="40" rx="8" fill="#fff" opacity=".55"/><rect x="140" y="480" width="380" height="30" rx="8" fill="#fff" opacity=".4"/><text x="140" y="120" font-family="sans-serif" font-size="44" fill="#fff" opacity=".85">TEST THUMBNAIL</text></svg>`;

const VIEWS = [
	[ 'android-pixel7', chromium, devices[ 'Pixel 7' ] ],
	[ 'iphone15-webkit', webkit, devices[ 'iPhone 15' ] ],
];

// Decodes a PNG in the browser and counts marker colours (no rounded corners in the theatre).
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
		let total = 0, magenta = 0;
		const green = { n: 0, minX: 1e9, maxX: -1, minY: 1e9, maxY: -1 };
		const cyan = { n: 0, minY: 1e9, maxY: -1, minX: 1e9, maxX: -1 };
		for ( let y = 0; y < c.height; y++ ) {
			for ( let x = 0; x < c.width; x++ ) {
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
			pop: green.n ? { right: s( green.maxX + 1 ), top: s( green.minY ) } : null,
			bottom: cyan.n ? { y: s( cyan.maxY + 1 ), w: s( cyan.maxX - cyan.minX + 1 ) } : null,
		};
	}, { b64: png.toString( 'base64' ), dpr } );
}

// Paints the markers inside Drive's page (or the stand-in) and behind the frame (see player-visual.js).
async function paintMarkers( page, frame ) {
	await page.addStyleTag( { content: '.amk-theatre__video{background:#ff00ff !important}.amk-theatre__video>iframe{background:transparent !important}' } );
	await frame.evaluate( () => {
		const st = document.createElement( 'style' );
		st.textContent = 'html,body{background:#ff00ff !important}' +
			'body *:not(img):not(iframe):not(video):not(canvas):not([aria-label="Pop-out"]):not([id="amk-bottom-marker"]):not([id="amk-pop-marker"]){background-color:transparent !important;background-image:none !important}' +
			'#amk-standin-player{background-image:repeating-linear-gradient(45deg,#c86a3c 0 18px,#6b8f4e 18px 36px,#e8e2d6 36px 54px) !important}' +
			'#amk-standin-player.playing{background-image:repeating-linear-gradient(-45deg,#2f5d8a 0 14px,#d9b44a 14px 28px,#f2f2f2 28px 42px) !important}' +
			'[aria-label="Pop-out"]{background:#00ff00 !important;opacity:1 !important;visibility:visible !important;border-radius:0 !important}' +
			'[aria-label="Pop-out"] *{visibility:hidden !important}';
		document.head.appendChild( st );
		const pop = document.querySelector( '[aria-label="Pop-out"]' );
		const pr = pop ? pop.getBoundingClientRect() : null;
		if ( pr && pr.width > 0 ) {
			const mark = document.createElement( 'div' );
			mark.id = 'amk-pop-marker';
			mark.style.cssText = 'position:fixed;z-index:2147483647;pointer-events:none;background:#00ff00;left:' + pr.left + 'px;top:' + pr.top + 'px;width:' + pr.width + 'px;height:' + pr.height + 'px';
			document.body.appendChild( mark );
		}
		const cands = Array.prototype.slice.call( document.querySelectorAll( 'iframe[src*="youtube"], img[aria-label="Preview image"], #amk-standin-player' ) )
			.map( ( e ) => e.getBoundingClientRect() ).filter( ( r ) => r.width > 0 && r.height > 0 );
		const r = cands.sort( ( a, b ) => b.width * b.height - a.width * a.height )[ 0 ];
		if ( r ) {
			const line = document.createElement( 'div' );
			line.id = 'amk-bottom-marker';
			line.style.cssText = 'position:fixed;z-index:2147483647;pointer-events:none;background:#00ffff;left:' + r.left + 'px;width:' + r.width + 'px;top:' + ( r.bottom - 6 ) + 'px;height:6px';
			document.body.appendChild( line );
		}
	} );
	await wait( 300 );
}

// Records every scroll position from now on (to catch a jump to the top while closing).
async function recordScroll( page ) {
	await page.evaluate( () => {
		window.__amkScroll = [];
		// Only once the layer is gone (while it is open the page is fixed in place and reads 0).
		const rec = () => {
			if ( ! document.querySelector( '.amk-theatre' ) ) {
				window.__amkScroll.push( Math.round( window.pageYOffset ) );
			}
		};
		window.addEventListener( 'scroll', rec, { passive: true } );
		// The position at the very moment the layer is removed (before any smooth scrolling starts).
		const mo = new MutationObserver( () => {
			if ( ! document.querySelector( '.amk-theatre' ) ) {
				mo.disconnect();
				window.__amkScroll.unshift( Math.round( window.pageYOffset ) );
			}
		} );
		mo.observe( document.body, { childList: true } );
		let n = 0;
		requestAnimationFrame( function tick() {
			rec();
			if ( window.__amkScroll.length < 90 && ++n < 2000 ) {
				requestAnimationFrame( tick );
			}
		} );
	} );
}

async function state( page ) {
	return page.evaluate( () => {
		const L = document.querySelector( '.amk-theatre' );
		const r = ( el ) => {
			if ( ! el ) {
				return null;
			}
			const b = el.getBoundingClientRect();
			return { x: Math.round( b.left ), y: Math.round( b.top ), w: Math.round( b.width ), h: Math.round( b.height ) };
		};
		if ( ! L ) {
			return { open: false };
		}
		const cs = getComputedStyle( L );
		const f = L.querySelector( 'iframe' );
		const hint = L.querySelector( '.amk-theatre__hint' );
		const close = L.querySelector( '.amk-theatre__close' );
		return {
			open: true,
			role: L.getAttribute( 'role' ), modal: L.getAttribute( 'aria-modal' ), label: L.getAttribute( 'aria-label' ),
			layer: r( L ), vw: innerWidth, vh: innerHeight,
			position: cs.position, z: parseInt( cs.zIndex, 10 ), bg: cs.backgroundColor, anim: cs.animationName,
			stage: r( L.querySelector( '.amk-theatre__stage' ) ),
			video: r( L.querySelector( '.amk-theatre__video' ) ),
			videoRadius: getComputedStyle( L.querySelector( '.amk-theatre__video' ) ).borderTopLeftRadius,
			frame: f ? { src: f.getAttribute( 'src' ), radius: getComputedStyle( f ).borderTopLeftRadius, transform: f.style.transform, w: f.offsetWidth, h: f.offsetHeight } : null,
			close: r( close ), closeLabel: close && close.getAttribute( 'aria-label' ), closeColour: close && getComputedStyle( close ).color, closeBg: close && getComputedStyle( close ).backgroundColor,
			title: ( L.querySelector( '.amk-theatre__title' ) || {} ).textContent,
			titleBox: r( L.querySelector( '.amk-theatre__title' ) ),
			hintBox: hint && 'none' !== getComputedStyle( hint ).display ? r( hint ) : null,
			hint: hint ? { text: hint.textContent, display: getComputedStyle( hint ).display, opacity: getComputedStyle( hint ).opacity } : null,
			active: document.activeElement === close ? 'close' : document.activeElement === f ? 'frame' : ( document.activeElement && document.activeElement.className ) || '',
			bodyFixed: getComputedStyle( document.body ).position === 'fixed',
			inert: document.querySelectorAll( '[data-amk-inert]' ).length,
			fullscreen: ( document.fullscreenElement || document.webkitFullscreenElement ) === L,
			reloads: L.getAttribute( 'data-amk-reloads' ) || '0',
			turns: L.getAttribute( 'data-amk-turns' ) || '0',
			fsBtn: L.querySelector( '.amk-theatre__fs:not([hidden])' ) ? r( L.querySelector( '.amk-theatre__fs' ) ) : null,
			fsBtnLabel: ( L.querySelector( '.amk-theatre__fs' ) || { getAttribute: () => '' } ).getAttribute( 'aria-label' ),
			built: L.getAttribute( 'data-amk-built' ),
			portrait: L.classList.contains( 'is-portrait' ),
		};
	} );
}

const MIN_H = 420; // Portrait (and any frame) is built at least this tall.
const LAND_H = 484; // Landscape (1.0.11): at least this tall, so Drive uses its one-row layout.
const minFor = ( v ) => ( v.w > v.h ? LAND_H : MIN_H );

// Shows Drive's own controls (Drive hides them until the video is touched: class qHQLBe on its control
// section) and checks that every one lies inside the frame and none is under ✕, the title or the hint.
async function checkControls( page, frame, s, tag, shotName, cdp ) {
	// Right after a reload the old frame can still be listed for a moment: wait for the live one.
	for ( let i = 0; i < 20; i++ ) {
		const live = driveFrame( page );
		const el = live && ! live.isDetached() ? await live.frameElement().catch( () => null ) : null;
		if ( el && await el.evaluate( ( f ) => f.isConnected ) ) {
			frame = live;
			break;
		}
		await wait( 250 );
	}
	const c = await frame.evaluate( () => new Promise( ( res ) => {
		const sec = document.querySelector( 'section.VUN2V' );
		if ( ! sec ) {
			res( null );
			return;
		}
		const had = sec.classList.contains( 'qHQLBe' );
		sec.classList.remove( 'qHQLBe' );
		setTimeout( () => {
			const list = [];
			sec.querySelectorAll( 'button, input, [role="button"]' ).forEach( ( e ) => {
				const q = e.getBoundingClientRect();
				if ( q.width > 0 && q.height > 0 && 'hidden' !== getComputedStyle( e ).visibility ) {
					list.push( { name: e.getAttribute( 'aria-label' ) || e.tagName.toLowerCase(), x: q.left, y: q.top, w: q.width, h: q.height } );
				}
			} );
			// Drive's seek bar (a thin line across the player) and its shade (the darker layer behind the controls).
			let seekTop = -1, shadeH = -1;
			sec.querySelectorAll( 'div' ).forEach( ( e ) => {
				const q = e.getBoundingClientRect();
				if ( seekTop < 0 && q.height > 0 && q.height <= 6 && q.width >= innerWidth * 0.5 ) {
					seekTop = q.top;
				}
				if ( shadeH < 0 && q.width >= innerWidth * 0.95 && q.height >= 60 ) {
					shadeH = q.height;
				}
			} );
			res( { list, iw: innerWidth, ih: innerHeight, had, seekTop, shadeH } );
		}, 600 );
	} ) );
	if ( ! ok( !! c && c.list.length >= ( REAL ? 5 : 2 ), `${ tag }: Drive's controls found (${ c ? c.list.length : 0 })` ) ) {
		return;
	}
	await shot( page, shotName, cdp );
	// Frame → page: the frame may be scaled down (transform), so map with its drawn size.
	const fb = await page.evaluate( () => {
		const f = document.querySelector( '.amk-theatre iframe[data-amk-theatre-frame]' );
		const b = f.getBoundingClientRect();
		return { x: b.left, y: b.top, k: b.width / f.offsetWidth };
	} );
	// A control counts as shown when its centre and at least 60 % of it are inside the frame. (Drive itself
	// lets the seek slider's 48 px touch area hang 16 px off the left edge when the video is at 0:00.)
	const clip = ( q ) => {
		const x1 = Math.max( q.x, 0 ), y1 = Math.max( q.y, 0 ), x2 = Math.min( q.x + q.w, c.iw ), y2 = Math.min( q.y + q.h, c.ih );
		return { x: x1, y: y1, w: Math.max( x2 - x1, 0 ), h: Math.max( y2 - y1, 0 ) };
	};
	const outside = c.list.filter( ( q ) => {
		const v = clip( q ), cx = q.x + q.w / 2, cy = q.y + q.h / 2;
		return cx < 0 || cy < 0 || cx > c.iw || cy > c.ih || ( v.w * v.h ) < 0.6 * q.w * q.h;
	} );
	const lowest = Math.max.apply( null, c.list.map( ( q ) => q.y + q.h ) );
	ok( 0 === outside.length, `${ tag }: all ${ c.list.length } Drive controls inside the frame (lowest ends at ${ Math.round( lowest ) } of ${ c.ih } px)${ outside.length ? ' — cut off: ' + outside.map( ( q ) => q.name ).join( ', ' ) : '' }` );
	if ( ! s.portrait ) {
		// 1.0.11: in landscape Drive must use its normal layout (frame at least 481 px tall): every button in one
		// row at the bottom, the seek bar just above that row (not along the top) and only the bottom strip
		// shaded (not the whole video). Its phone-landscape layout (frame up to 480 px) put the seek bar at the
		// top, the play button in the middle of the bottom and the other buttons floating on the right.
		// Drive's seek slider is the knob on the seek bar, just above the row (checked below): leave it out.
		const row = c.list.filter( ( q ) => ! /seek/i.test( q.name ) );
		const tops = row.map( ( q ) => q.y + q.h / 2 );
		const spread = Math.max.apply( null, tops ) - Math.min.apply( null, tops );
		const high = row.filter( ( q ) => q.y < c.ih * 0.6 ).map( ( q ) => q.name + '@' + Math.round( q.y ) + ' ' + Math.round( q.w ) + '×' + Math.round( q.h ) );
		ok( row.length >= 2 && spread <= 24 && ! high.length, `${ tag }: Drive's buttons in one row at the bottom (${ row.length } buttons, centres within ${ Math.round( spread ) } px)${ high.length ? ' — higher up: ' + high.join( ', ' ) : '' }` );
		if ( c.seekTop >= 0 ) {
			ok( c.seekTop >= c.ih * 0.6, `${ tag }: Drive's seek bar at the bottom, above the buttons (at ${ Math.round( c.seekTop ) } of ${ c.ih } px)` );
		}
		if ( c.shadeH >= 0 ) {
			ok( c.shadeH <= c.ih * 0.4, `${ tag }: only the bottom strip is shaded, not the whole video (${ Math.round( c.shadeH ) } of ${ c.ih } px)` );
		}
	}
	const ours = [ s.close, s.titleBox, s.hintBox ].filter( Boolean );
	// Only the part inside the frame can be touched.
	const hit = c.list.map( clip ).map( ( q, i ) => Object.assign( { name: c.list[ i ].name }, q ) ).filter( ( q ) => {
		const x = fb.x + q.x * fb.k, y = fb.y + q.y * fb.k, w = q.w * fb.k, h = q.h * fb.k;
		// The landscape title fades after 3 seconds and lets taps through: only ✕ counts there.
		return ( s.portrait ? ours : [ s.close ] ).some( ( o ) => x < o.x + o.w && x + w > o.x && y < o.y + o.h && y + h > o.y );
	} );
	ok( 0 === hit.length, `${ tag }: no Drive control under ✕${ s.portrait ? ', the title or the hint' : '' }${ hit.length ? ' — covered: ' + hit.map( ( q ) => q.name ).join( ', ' ) : '' }` );
	await frame.evaluate( ( had ) => {
		const sec = document.querySelector( 'section.VUN2V' );
		if ( sec && had ) {
			sec.classList.add( 'qHQLBe' );
		}
	}, c.had );
}

function driveFrame( page ) {
	return page.frames().filter( ( f ) => ! f.isDetached() && /drive\.google\.com\/file/.test( f.url() ) ).pop();
}

async function waitFrame( page ) {
	await page.waitForFunction( () => {
		const f = document.querySelector( '.amk-theatre iframe[data-amk-theatre-frame]' );
		return f && /drive\.google\.com/.test( f.getAttribute( 'src' ) || '' );
	}, null, { timeout: 15000 } );
	for ( let i = 0; i < 60 && ! driveFrame( page ); i++ ) {
		await wait( 200 );
	}
	await wait( REAL ? 5000 : 800 );
}

// With cdp (Android, phone turned through the device emulation): Playwright's own screenshot would put
// its viewport back (turning the phone back), so the picture is taken through CDP instead.
async function shot( page, name, cdp ) {
	if ( SHOTS ) {
		if ( cdp ) {
			const r = await cdp.send( 'Page.captureScreenshot', { format: 'png' } );
			fs.writeFileSync( path.join( SHOTS, name + '.png' ), Buffer.from( r.data, 'base64' ) );
		} else {
			await page.screenshot( { path: path.join( SHOTS, name + '.png' ) } );
		}
	}
}

// What the student sees after a close: nothing left over, no jump, focus back, the next step in view.
async function checkClosed( page, tag, how, savedY ) {
	await wait( 1500 );
	const s = await page.evaluate( () => ( {
		layer: !! document.querySelector( '.amk-theatre' ),
		frames: document.querySelectorAll( 'iframe[src*="drive.google.com"]' ).length,
		bodyFixed: getComputedStyle( document.body ).position === 'fixed',
		cls: document.documentElement.classList.contains( 'amk-theatre-open' ),
		inert: document.querySelectorAll( '[inert]' ).length,
		focus: document.activeElement && document.activeElement.hasAttribute( 'data-amk-theatre' ),
		scroll: window.__amkScroll || [],
		y: Math.round( window.pageYOffset ),
		actions: ( () => {
			const a = document.querySelector( '.amk-panel__actions' );
			if ( ! a ) {
				return null;
			}
			const r = a.getBoundingClientRect();
			return r.top >= -1 && r.bottom <= innerHeight + 1;
		} )(),
		state: history.state && history.state.amkTheatre ? 'theatre' : 'page',
		url: location.href,
		fs: !! ( document.fullscreenElement || document.webkitFullscreenElement ),
	} ) );
	ok( ! s.layer && 0 === s.frames && ! driveFrame( page ), `${ tag }: ${ how } closes the layer and removes the Drive frame (playback stops)` );
	ok( ! s.bodyFixed && ! s.cls && 0 === s.inert && ! s.fs, `${ tag }: ${ how }: page scroll unlocked, nothing left inert, full screen left` );
	ok( s.focus, `${ tag }: ${ how }: focus is back on the play button` );
	const min = s.scroll.length ? Math.min.apply( null, s.scroll ) : s.y;
	ok( savedY > 100 && s.scroll.length && Math.abs( s.scroll[ 0 ] - savedY ) <= 2 && min >= savedY - 2, `${ tag }: ${ how }: no scroll jump (back at ${ s.scroll[ 0 ] } px, saved ${ savedY } px, lowest ${ min } px)` );
	ok( true === s.actions, `${ tag }: ${ how }: "Mark complete / Next lesson" in view (now at ${ s.y } px)` );
	ok( 'page' === s.state && /amk_lesson|lesson/.test( s.url ), `${ tag }: ${ how }: still on the lesson, theatre history entry gone` );
}

async function openTheatre( page ) {
	const poster = page.locator( '[data-amk-theatre]' );
	await poster.scrollIntoViewIfNeeded();
	// Scroll the page so the poster is 12 px from the top (then a jump to the top on closing would show).
	await page.evaluate( () => {
		const b = document.querySelector( '[data-amk-theatre]' ).getBoundingClientRect();
		window.scrollBy( 0, b.top - 12 );
	} );
	await wait( 300 );
	const savedY = await page.evaluate( () => Math.round( window.pageYOffset ) );
	// Tap the play button where it is on screen (locator.tap() could scroll the page first).
	const pb = await page.locator( '.amk-theatre-poster__play' ).boundingBox();
	await page.touchscreen.tap( pb.x + pb.width / 2, pb.y + pb.height / 2 );
	// The rotate hint, read straight away (it goes after 3 seconds).
	await page.waitForSelector( '.amk-theatre', { timeout: 5000 } );
	const hint = await page.evaluate( () => {
		const h = document.querySelector( '.amk-theatre__hint' );
		return h ? { text: h.textContent, display: getComputedStyle( h ).display, opacity: getComputedStyle( h ).opacity } : null;
	} );
	await waitFrame( page );
	return { savedY, hint };
}

async function runView( browser, dname, base, orient, ids ) {
	const opts = Object.assign( {}, base );
	if ( 'landscape' === orient ) {
		opts.viewport = { width: base.viewport.height, height: base.viewport.width };
		opts.screen = base.screen ? { width: base.screen.height, height: base.screen.width } : undefined;
	}
	const tag = `${ dname } ${ orient }`;
	const file = `theatre-${ dname }-${ orient }`;
	console.log( `\n${ tag }` );
	const ctx = await browser.newContext( opts );
	const dpr = opts.deviceScaleFactor || 1;
	if ( ! REAL ) {
		await ctx.route( /^https:\/\/drive\.google\.com\/thumbnail/, ( r ) => r.fulfill( { status: 200, contentType: 'image/svg+xml', body: THUMB } ) );
		await ctx.route( /^https:\/\/drive\.google\.com\/file\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: STANDIN } ) );
	}
	const page = await ctx.newPage();
	if ( 'iphone15-webkit' === dname ) {
		await page.addInitScript( () => {
			Object.defineProperty( Navigator.prototype, 'maxTouchPoints', { get: () => 5 } );
		} );
	}
	await page.goto( ids.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
	await page.waitForSelector( '[data-amk-theatre-ready]', { timeout: 20000 } );
	await page.waitForFunction( () => {
		const i = document.querySelector( '.amk-theatre-poster__img' );
		return i && i.complete && i.naturalWidth > 0;
	}, null, { timeout: 20000 } ).catch( () => {} );

	// 1. The poster.
	const p = await page.evaluate( () => {
		const box = document.querySelector( '.amk-player' );
		const btn = box.querySelector( '[data-amk-theatre]' );
		const img = btn.querySelector( 'img' );
		const play = btn.querySelector( '.amk-theatre-poster__play' );
		const r = box.getBoundingClientRect(), pr = play.getBoundingClientRect(), br = btn.getBoundingClientRect();
		const ps = getComputedStyle( play );
		return {
			tag: btn.tagName, hidden: btn.hidden, visible: br.width > 0 && br.height > 0 && getComputedStyle( btn ).display !== 'none',
			ratio: r.width / r.height, fills: Math.abs( br.width - r.width ) < 1 && Math.abs( br.height - r.height ) < 1,
			img: img.currentSrc || img.src, loaded: img.naturalWidth > 0,
			play: { w: pr.width, h: pr.height, bg: ps.backgroundColor, cx: pr.left + pr.width / 2 - r.left, cy: pr.top + pr.height / 2 - r.top },
			box: { w: r.width, h: r.height },
			label: btn.getAttribute( 'aria-label' ),
			text: btn.querySelector( '.amk-theatre-poster__label' ).textContent,
			links: btn.querySelectorAll( 'a' ).length + box.querySelectorAll( 'a[href*="drive.google"]' ).length,
			frames: document.querySelectorAll( 'iframe[src*="drive.google.com"], iframe[data-amk-frame]' ).length,
			shield: box.querySelectorAll( '.amk-player__shield' ).length,
			shade: getComputedStyle( btn.querySelector( '.amk-theatre-poster__shade' ) ).backgroundImage,
		};
	} );
	ok( p.tag === 'BUTTON' && ! p.hidden && p.visible && p.fills, `${ tag }: poster shows over the whole box (a button)` );
	ok( Math.abs( p.ratio - 16 / 9 ) < 0.02, `${ tag }: poster box is 16:9 (${ p.ratio.toFixed( 3 ) })` );
	ok( p.loaded && ( REAL ? /lh3\.googleusercontent\.com|drive\.google\.com\/thumbnail/ : /drive\.google\.com\/thumbnail/ ).test( p.img ), `${ tag }: poster picture is Drive's thumbnail and loaded` );
	ok( p.play.w >= 72 && p.play.h >= 72 && 'rgb(242, 176, 53)' === p.play.bg && Math.abs( p.play.cx - p.box.w / 2 ) < 2 && Math.abs( p.play.cy - p.box.h / 2 ) < 2, `${ tag }: gold play button ${ Math.round( p.play.w ) } px, centred` );
	ok( /Tap to watch/.test( p.text ) && p.text.indexOf( DURATION ) !== -1, `${ tag }: "Tap to watch" and the duration (${ p.text.trim() })` );
	ok( /linear-gradient/.test( p.shade ), `${ tag }: dark gradient at the bottom` );
	ok( 0 === p.links && 0 === p.frames && 0 === p.shield, `${ tag }: no Drive link, no Drive frame and no pop-out cover on the page` );
	ok( /^Play video: /.test( p.label || '' ), `${ tag }: poster has an aria-label (${ p.label })` );
	await shot( page, file + '-1-poster' );

	// 2. Open with a tap (✕ closes this one).
	await recordScroll( page );
	const first = await openTheatre( page );
	let savedY = first.savedY;
	const s = await state( page );
	s.hint = first.hint;
	const portrait = 'portrait' === orient;
	ok( s.open && 'dialog' === s.role && 'true' === s.modal && /^Video: /.test( s.label || '' ), `${ tag }: a tap opens the layer (role=dialog, aria-modal, "${ s.label }")` );
	ok( s.position === 'fixed' && s.layer.x === 0 && s.layer.y === 0 && s.layer.w === s.vw && s.layer.h === s.vh && s.z >= 2147483000 && 'rgb(0, 0, 0)' === s.bg, `${ tag }: layer fixed over the whole viewport (${ s.layer.w }×${ s.layer.h } of ${ s.vw }×${ s.vh }), black, z-index ${ s.z }` );
	ok( s.bodyFixed && s.inert > 0, `${ tag }: page scroll locked and the page behind is inert (${ s.inert })` );
	ok( s.close && s.close.w >= 48 && s.close.h >= 48 && s.close.x - s.stage.x < 24 && s.close.y - s.stage.y < 24 && 'Close video' === s.closeLabel && 'rgb(255, 255, 255)' === s.closeColour, `${ tag }: ✕ ${ s.close && s.close.w }×${ s.close && s.close.h } px at top-left, white, aria-label "Close video"` );
	ok( s.title === ids.title, `${ tag }: lesson title shown (${ s.title })` );
	ok( 'close' === s.active, `${ tag }: focus moved to ✕` );
	if ( portrait ) {
		ok( s.hint && /Rotate your phone for full screen/.test( s.hint.text ) && 'none' !== s.hint.display && parseFloat( s.hint.opacity ) > 0.9, `${ tag }: rotate hint shown in portrait` );
	} else {
		ok( s.hint && 'none' === s.hint.display, `${ tag }: no rotate hint in landscape` );
	}
	ok( 'android-pixel7' === dname ? s.fullscreen : ! s.fullscreen, `${ tag }: ${ 'android-pixel7' === dname ? 'Fullscreen API used for the layer' : 'CSS layer only (no element full screen on iPhone)' }` );
	// The frame's place: portrait = the safe area below the 64 px top bar; landscape = right of the 64 px ✕ strip.
	const v = s.video, st = s.stage;
	if ( portrait ) {
		ok( v.x === st.x && v.y === st.y + 64 && v.w === st.w && Math.abs( v.h - ( st.h - 64 ) ) <= 1, `${ tag }: video area fills the safe area below the 64 px top bar (${ v.w }×${ v.h } in ${ st.w }×${ st.h })` );
		const tb = s.titleBox, hb = s.hintBox;
		ok( tb && tb.y + tb.h <= v.y && ( ! hb || hb.y + hb.h <= v.y ) && s.close.y + s.close.h <= v.y, `${ tag }: ✕, title and rotate hint are in the top bar, above the video (title ${ tb && tb.y }–${ tb && tb.y + tb.h }, hint ${ hb ? hb.y + '–' + ( hb.y + hb.h ) : '-' }, video from ${ v.y })` );
	} else {
		ok( v.x === st.x + 64 && v.y === st.y && Math.abs( v.w - ( st.w - 64 ) ) <= 1 && v.h === st.h, `${ tag }: video area fills the safe area right of the 64 px ✕ strip (${ v.w }×${ v.h } in ${ st.w }×${ st.h })` );
		ok( s.close.x + s.close.w <= v.x, `${ tag }: ✕ is in its own strip, not over the video (✕ ends at ${ s.close.x + s.close.w }, video from ${ v.x })` );
	}
	ok( '0px' === s.videoRadius && s.frame && '0px' === s.frame.radius, `${ tag }: no rounded corners` );
	const frame = driveFrame( page );
	ok( !! frame, `${ tag }: Drive frame created after the tap` );
	// 1.1.1: on Android the layer is in full screen, so Drive's frame gets no full-screen permission and Drive
	// leaves out its own Full screen button (it put the frame alone in full screen at the screen's height, where
	// Drive's cramped phone-landscape layout came back). iPhone keeps the permission, as before.
	const perm = await page.evaluate( () => {
		const f = document.querySelector( '.amk-theatre iframe[data-amk-theatre-frame]' );
		return f ? { allowfs: f.hasAttribute( 'allowfullscreen' ), allow: f.getAttribute( 'allow' ) || '' } : null;
	} );
	const android = 'android-pixel7' === dname;
	ok( !! perm && ( android ? ! perm.allowfs && ! /fullscreen/.test( perm.allow ) && /autoplay/.test( perm.allow ) && /encrypted-media/.test( perm.allow ) : perm.allowfs && /fullscreen/.test( perm.allow ) ), `${ tag }: Drive's frame ${ android ? 'has no full-screen permission (the layer is already in full screen)' : 'keeps its full-screen permission (iPhone, as before)' } (allow="${ perm && perm.allow }"${ perm && perm.allowfs ? ', allowfullscreen' : '' })` );
	let inner = null;
	if ( frame ) {
		inner = await frame.evaluate( () => ( { w: innerWidth, h: innerHeight, built: document.documentElement.getAttribute( 'data-built' ) } ) );
		const mh = minFor( v );
		const expectH = Math.max( v.h, mh ), expectW = v.h < mh ? Math.round( v.w * mh / v.h ) : v.w;
		ok( Math.abs( inner.w - expectW ) <= 2 && Math.abs( inner.h - expectH ) <= 2, `${ tag }: Drive builds its player at full size (${ inner.w }×${ inner.h }${ v.h < mh ? ', scaled to ' + v.w + '×' + v.h + ' because Drive needs ' + mh + ' px for these controls' : '' })` );
	}
	await shot( page, file + '-2-open' );
	if ( frame ) {
		await checkControls( page, frame, s, tag, file + '-2b-controls' );
		// Drive's controls are drawn by now (checked above), so its own Full screen button would be there too.
		const fsInDrive = await frame.evaluate( () => ( {
			btn: !! document.querySelector( 'button[aria-label^="Full screen"]' ),
			ctl: document.querySelectorAll( 'section.VUN2V button' ).length,
		} ) ).catch( () => null );
		if ( REAL && android ) {
			ok( !! fsInDrive && fsInDrive.ctl >= 5 && ! fsInDrive.btn, `${ tag }: Drive shows no Full screen button of its own (${ fsInDrive ? fsInDrive.ctl : 0 } Drive buttons)` );
		} else if ( REAL && fsInDrive ) {
			console.log( `  · ${ tag }: Drive's own Full screen button ${ fsInDrive.btn ? 'shown' : 'not shown' } (iPhone: left as before)` );
		}
	}
	// Press play inside Drive.
	await page.mouse.click( v.x + v.w / 2, v.y + v.h / 2 );
	await wait( REAL ? 4000 : 800 );
	await shot( page, file + '-3-playing' );
	if ( frame ) {
		await paintMarkers( page, frame );
		const png = await page.screenshot( { clip: { x: v.x, y: v.y, width: v.w, height: v.h } } );
		if ( SHOTS ) {
			await page.screenshot( { path: path.join( SHOTS, file + '-4-markers.png' ) } );
		}
		const m = await measure( page, png, dpr );
		const dist = m.pop ? Math.hypot( m.w - m.pop.right, m.pop.top ) : null;
		// Distance from the layer's own top-right corner as well (landscape: the same corner, give or take the safe area).
		const layerDist = m.pop ? Math.hypot( s.layer.w - ( v.x + m.pop.right ), v.y + m.pop.top ) : null;
		const row = { view: tag, layer: s.layer.w + '×' + s.layer.h, video: v.w + '×' + v.h, drive: inner ? inner.w + '×' + inner.h : null, cover: Math.round( m.cover * 1000 ) / 10, popFromVideoCorner: dist === null ? null : Math.round( dist ), popFromLayerCorner: layerDist === null ? null : Math.round( layerDist ), bottom: m.bottom ? Math.round( m.bottom.y ) : null };
		rows.push( row );
		console.log( '    ' + JSON.stringify( row ) );
		ok( m.cover >= 0.9, `${ tag }: video covers ≥ 90 % of its area (${ row.cover } %)` );
		ok( dist !== null && dist <= 80, `${ tag }: Drive's pop-out drawn within 80 px of the video area's top-right (${ dist === null ? 'not visible' : Math.round( dist ) + ' px' })` );
		if ( ! portrait ) {
			ok( layerDist !== null && layerDist <= 100, `${ tag }: … which is the layer's top-right corner in landscape (${ layerDist === null ? '-' : Math.round( layerDist ) + ' px' })` );
		}
		ok( !! m.bottom && m.bottom.y >= m.h - 12 && m.bottom.w >= m.w * 0.95, `${ tag }: bottom edge of Drive's player visible (not cut off)` );
		await page.evaluate( () => {
			const x = document.querySelectorAll( 'style' );
			x[ x.length - 1 ].remove();
		} );
	}
	// Rotate hint goes after 3 seconds.
	if ( portrait ) {
		await page.waitForFunction( () => {
			const h = document.querySelector( '.amk-theatre__hint' );
			return h && parseFloat( getComputedStyle( h ).opacity ) < 0.05;
		}, null, { timeout: 6000 } ).then( () => ok( true, `${ tag }: rotate hint gone after 3 seconds` ), () => ok( false, `${ tag }: rotate hint gone after 3 seconds` ) );
	}
	// Focus trap: Tab and Shift+Tab stay between ✕ and the video.
	await page.evaluate( () => document.querySelector( '.amk-theatre__close' ).focus() );
	await page.keyboard.press( 'Tab' );
	const t1 = ( await state( page ) ).active;
	await page.evaluate( () => document.querySelector( '.amk-theatre__close' ).focus() );
	await page.keyboard.press( 'Shift+Tab' );
	const t2 = ( await state( page ) ).active;
	ok( 'frame' === t1 && 'frame' === t2, `${ tag }: focus trap (Tab → ${ t1 }, Shift+Tab → ${ t2 })` );
	await page.evaluate( () => document.querySelector( '.amk-theatre__close' ).focus() );

	// Turn the phone while open (1.0.10): the frame is only resized, never loaded again, so the video keeps
	// playing; Drive lays its controls out again for the new shape. Even after two quick resizes.
	const turned = { width: opts.viewport.height, height: opts.viewport.width };
	// Chromium: the layer is in full screen, where the window cannot be resized, so the phone is turned
	// through the device emulation (as a real rotation: new size + orientation).
	const cdp = 'android-pixel7' === dname ? await ctx.newCDPSession( page ) : null;
	async function resize( size ) {
		if ( cdp ) {
			const land = size.width > size.height;
			await cdp.send( 'Emulation.setDeviceMetricsOverride', { width: size.width, height: size.height, deviceScaleFactor: dpr, mobile: true, screenOrientation: { type: land ? 'landscapePrimary' : 'portraitPrimary', angle: land ? 90 : 0 } } );
		} else {
			await page.setViewportSize( size );
		}
	}
	const before = driveFrame( page );
	const mark = before ? await before.evaluate( () => {
		window.__amkMark = 'same-document';
		const pl = document.getElementById( 'amk-standin-player' );
		return { playing: !! ( pl && pl.classList.contains( 'playing' ) ) };
	} ) : null;
	await resize( { width: Math.round( ( turned.width + opts.viewport.width ) / 2 ), height: Math.round( ( turned.height + opts.viewport.height ) / 2 ) } );
	await wait( 120 );
	await resize( turned );
	await wait( 1200 );
	const r = await state( page );
	const fr = driveFrame( page );
	const rin = fr ? await fr.evaluate( () => ( { w: innerWidth, h: innerHeight, mark: window.__amkMark || '', playing: !! ( document.getElementById( 'amk-standin-player' ) || { classList: { contains: () => false } } ).classList.contains( 'playing' ) } ) ) : null;
	const rv = r.video;
	const rmh = minFor( rv );
	const rExpH = Math.max( rv.h, rmh ), rExpW = rv.h < rmh ? Math.round( rv.w * rmh / rv.h ) : rv.w;
	ok( '0' === r.reloads && !! rin && 'same-document' === rin.mark && fr === before && r.portrait === ! portrait, `${ tag }: turned while open → the same Drive player, not loaded again (reloads ${ r.reloads }, turns ${ r.turns })` );
	ok( !! rin && Math.abs( rin.w - rExpW ) <= 2 && Math.abs( rin.h - rExpH ) <= 2, `${ tag }: … resized to the new shape (${ rin ? rin.w + '×' + rin.h : '-' }, video ${ rv.w }×${ rv.h })` );
	if ( ! REAL ) {
		ok( mark && mark.playing && rin && rin.playing, `${ tag }: … and the video keeps playing (no restart)` );
	}
	await shot( page, file + '-5-turned', cdp );
	if ( fr ) {
		await checkControls( page, fr, r, tag + ' (turned)', file + '-5b-turned-controls', cdp );
	}
	if ( 'android-pixel7' === dname ) {
		// Some phones leave full screen when they are turned: the layer stays open, the video keeps playing,
		// and in landscape a Full screen button brings full screen back. Portrait stays exactly as in 1.0.9
		// (no button there). Turned back here, leaving full screen at once.
		await resize( opts.viewport );
		await wait( 150 );
		await page.evaluate( () => document.exitFullscreen() );
		await wait( 1200 );
		let x = await state( page );
		const fx = driveFrame( page );
		const fxm = fx ? await fx.evaluate( () => window.__amkMark || '' ) : '';
		ok( x.open && ! x.fullscreen && 'same-document' === fxm, `${ tag }: full screen left just after turning → layer stays open with the same video` );
		if ( portrait ) {
			ok( ! x.fsBtn, `${ tag }: … no Full screen button in portrait (portrait unchanged)` );
			await resize( turned );
			await wait( 1200 );
			x = await state( page );
		}
		ok( ! x.portrait && x.fsBtn && x.fsBtn.w >= 48 && x.fsBtn.h >= 48 && 'Full screen' === x.fsBtnLabel, `${ tag }: … in landscape a Full screen button ${ x.fsBtn ? x.fsBtn.w + '×' + x.fsBtn.h : '-' } appears` );
		const ov = x.video, fb = x.fsBtn;
		ok( !! fb && fb.x + fb.w <= ov.x, `${ tag }: … in the ✕ strip beside the video, not over Drive's controls` );
		await shot( page, file + '-5c-fullscreen-button', cdp );
		if ( fb ) {
			await page.touchscreen.tap( fb.x + fb.w / 2, fb.y + fb.h / 2 );
			await wait( 1200 );
		}
		const y = await state( page );
		ok( y.open && y.fullscreen && ! y.fsBtn, `${ tag }: … a tap on it puts the layer back in full screen (button hidden again)` );
		if ( portrait ) {
			await resize( opts.viewport );
			await wait( 1200 );
		}
		// Leaving full screen without turning the phone is the Back button: that closes the video.
		await wait( 2000 );
		await page.evaluate( () => document.exitFullscreen() );
		await wait( 1500 );
		ok( ! ( await state( page ) ).open, `${ tag }: full screen left without turning (Android Back) → the layer closes` );
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
		savedY = ( await openTheatre( page ) ).savedY;
		await waitFrame( page );
	} else {
		await resize( opts.viewport );
		await wait( 1200 );
	}

	// Close with ✕.
	await recordScroll( page );
	await page.locator( '.amk-theatre__close' ).tap();
	await checkClosed( page, tag, '✕', savedY );
	await shot( page, file + '-6-closed' );

	// Open again, close with the Back button.
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	savedY = ( await openTheatre( page ) ).savedY;
	ok( ( await state( page ) ).open, `${ tag }: opens again` );
	await recordScroll( page );
	await page.goBack( { waitUntil: 'commit', timeout: 5000 } ).catch( () => {} );
	await checkClosed( page, tag, 'Back', savedY );

	// Open again, close with Esc (and reduced motion: no animation).
	await page.emulateMedia( { reducedMotion: 'reduce' } );
	savedY = ( await openTheatre( page ) ).savedY;
	const rm = await state( page );
	ok( rm.open && 'none' === rm.anim, `${ tag }: prefers-reduced-motion respected (animation ${ rm.anim })` );
	await recordScroll( page );
	await page.keyboard.press( 'Escape' );
	await checkClosed( page, tag, 'Esc', savedY );
	await ctx.close();
}

( async () => {
	if ( ! ENV.AMK_WP ) {
		console.log( 'Missing AMK_WP — see the top of this file.' );
		process.exit( 2 );
	}
	const version = wp( 'echo AMK_VERSION;' );
	// The theatre is for Drive's own player: the AMK player is switched off while this runs, theatre on.
	const before = { custom_player: setting( 'custom_player' ), drive_theatre: setting( 'drive_theatre' ), drive_popout: setting( 'drive_popout' ) };
	setting( 'custom_player', 'off' );
	setting( 'drive_theatre', 'on' );
	setting( 'drive_popout', 'all' );
	const ids = JSON.parse( wp( `
		$c = wp_insert_post( array( 'post_type' => 'amk_course', 'post_status' => 'publish', 'post_title' => 'Theatre test course' ) );
		update_post_meta( $c, '_amk_access', 'free' ); update_post_meta( $c, '_amk_login', 'none' );
		$l = wp_insert_post( array( 'post_type' => 'amk_lesson', 'post_status' => 'publish', 'post_title' => 'Theatre test: present perfect', 'menu_order' => 1, 'post_content' => str_repeat( '<p>Theatre test lesson. Watch the video, then mark it complete.</p>', 12 ) ) );
		$l2 = wp_insert_post( array( 'post_type' => 'amk_lesson', 'post_status' => 'publish', 'post_title' => 'Theatre test: next', 'menu_order' => 2 ) );
		foreach ( array( $l, $l2 ) as $x ) { update_post_meta( $x, '_amk_course_id', $c ); update_post_meta( $x, '_amk_access', 'public' ); }
		update_post_meta( $l, '_amk_duration', ${ JSON.stringify( DURATION ) } );
		$err = AMK_Video::save( $l, 'drive', ${ JSON.stringify( DRIVE ) } );
		if ( is_wp_error( $err ) ) { echo json_encode( array( 'error' => $err->get_error_message() ) ); return; }
		echo json_encode( array( 'course' => $c, 'lesson' => $l, 'lesson2' => $l2, 'url' => get_permalink( $l ), 'title' => get_the_title( $l ) ) );
	` ) );
	if ( ids.error ) {
		console.log( 'Could not create the test lesson: ' + ids.error );
		process.exit( 2 );
	}
	console.log( `Plugin ${ version } at ${ ids.url } — ${ REAL ? 'REAL Google Drive' : 'stand-in that lays out once' }` );
	if ( SHOTS ) {
		fs.mkdirSync( SHOTS, { recursive: true } );
	}
	try {
		for ( const [ dname, engine, base ] of VIEWS ) {
			if ( ONLY && dname.indexOf( ONLY ) === -1 ) {
				continue;
			}
			const browser = await engine.launch();
			for ( const orient of [ 'portrait', 'landscape' ] ) {
				if ( ENV.AMK_ORIENT && ENV.AMK_ORIENT !== orient ) {
					continue;
				}
				try {
					await runView( browser, dname, base, orient, ids );
				} catch ( e ) {
					ok( false, `${ dname } ${ orient }: ran to the end (${ String( e.message || e ).split( '\n' )[ 0 ] })` );
				}
			}
			await browser.close();
		}

		if ( ! ONLY || 'desktop'.indexOf( ONLY ) !== -1 ) {
			console.log( `\ncomputers (no theatre) — ${ LABEL }` );
			const browser = await chromium.launch();
			// What a computer shows: the box, its frame and their sizes, and two screenshots. Run once on 1.0.7
			// with AMK_LABEL=before and once on 1.0.8 (AMK_LABEL=after): the "after" run compares the pictures.
			const CASES = [
				[ 'desktop-1440', { viewport: { width: 1440, height: 900 } }, 'desktop 1440 px, mouse' ],
				[ 'touch-laptop-1366', { viewport: { width: 1366, height: 768 }, hasTouch: true }, 'touch-screen laptop 1366 px' ],
				[ 'narrow-window-900', { viewport: { width: 900, height: 800 } }, 'desktop window 900 px wide, mouse' ],
			];
			for ( const [ cname, copts, cdesc ] of CASES ) {
				const ctx = await browser.newContext( copts );
				let thumbs = 0;
				await ctx.route( /^https:\/\/drive\.google\.com\/thumbnail/, ( r ) => {
					thumbs++;
					r.fulfill( { status: 200, contentType: 'image/svg+xml', body: THUMB } );
				} );
				if ( ! REAL ) {
					await ctx.route( /^https:\/\/drive\.google\.com\/file\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: STANDIN } ) );
				}
				const page = await ctx.newPage();
				await page.goto( ids.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
				await page.waitForFunction( () => document.querySelector( '.amk-player[data-amk-loaded]' ), null, { timeout: 20000 } ).catch( () => {} );
				await page.evaluate( () => {
					const b = document.querySelector( '.amk-player' ).getBoundingClientRect();
					window.scrollTo( 0, Math.max( 0, window.pageYOffset + b.top - 24 ) );
				} );
				await wait( REAL ? 5000 : 1500 );
				const d = await page.evaluate( () => {
					const box = document.querySelector( '.amk-player' );
					const f = box.querySelector( 'iframe' );
					const r = ( el ) => {
						const b = el.getBoundingClientRect();
						return [ Math.round( b.left ), Math.round( b.top ), Math.round( b.width ), Math.round( b.height ) ].join( ',' );
					};
					return {
						coarse: matchMedia( '(pointer: coarse)' ).matches,
						poster: document.querySelectorAll( '[data-amk-theatre]' ).length,
						layer: document.querySelectorAll( '.amk-theatre' ).length,
						frame: f ? f.src : '',
						frameAttr: f ? f.getAttribute( 'data-amk-frame' ) !== null : false,
						box: r( box ), frameBox: f ? r( f ) : '', fit: box.getAttribute( 'data-amk-fit' ) || '', loaded: box.getAttribute( 'data-amk-loaded' ),
						shield: !! box.querySelector( '.amk-player__shield' ),
						cls: box.className,
					};
				} );
				console.log( '    ' + JSON.stringify( d ) );
				ok( 0 === d.poster && 0 === d.layer && /drive\.google\.com\/file/.test( d.frame ) && d.frameAttr && d.shield && 0 === thumbs, `${ cdesc } (pointer ${ d.coarse ? 'coarse' : 'fine' }): Drive player on the page as before — no poster, no layer, no thumbnail download` );
				// A tap or click on the video does not open any layer.
				const bb = await page.locator( '.amk-player' ).boundingBox();
				await page.mouse.click( bb.x + bb.width / 2, bb.y + bb.height / 2 );
				await wait( 600 );
				ok( 0 === ( await page.locator( '.amk-theatre' ).count() ), `${ cdesc }: clicking the video plays it in the page (no layer)` );
				rows.push( Object.assign( { view: cname, label: LABEL }, d ) );
				if ( SHOTS && 'desktop-1440' === cname ) {
					// Fresh load for the pictures, so "before" and "after" show exactly the same moment.
					await page.goto( ids.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
					await page.waitForFunction( () => document.querySelector( '.amk-player[data-amk-loaded]' ), null, { timeout: 20000 } ).catch( () => {} );
					await page.evaluate( () => {
						const b = document.querySelector( '.amk-player' ).getBoundingClientRect();
						window.scrollTo( 0, Math.max( 0, window.pageYOffset + b.top - 24 ) );
					} );
					await page.addStyleTag( { content: '*,*::before,*::after{animation-duration:0s!important;animation-delay:0s!important;transition:none!important;caret-color:transparent!important}' } );
					await wait( REAL ? 6000 : 1500 );
					const shotFile = path.join( SHOTS, `theatre-desktop-1440-${ LABEL }.png` );
					await page.screenshot( { path: shotFile } );
					fs.writeFileSync( path.join( SHOTS, `theatre-desktop-1440-${ LABEL }.json` ), JSON.stringify( d, null, 1 ) );
					const beforeFile = path.join( SHOTS, 'theatre-desktop-1440-before.png' );
					if ( 'after' === LABEL && fs.existsSync( beforeFile ) ) {
						const cmp = await page.evaluate( async ( { a, b } ) => {
							const load = async ( b64 ) => {
								const im = new Image();
								im.src = 'data:image/png;base64,' + b64;
								await im.decode();
								const c = document.createElement( 'canvas' );
								c.width = im.width;
								c.height = im.height;
								const g = c.getContext( '2d' );
								g.drawImage( im, 0, 0 );
								return { w: im.width, h: im.height, d: g.getImageData( 0, 0, im.width, im.height ).data };
							};
							const A = await load( a ), B = await load( b );
							if ( A.w !== B.w || A.h !== B.h ) {
								return { size: false, diff: -1, total: A.w * A.h };
							}
							let diff = 0;
							for ( let i = 0; i < A.d.length; i += 4 ) {
								if ( A.d[ i ] !== B.d[ i ] || A.d[ i + 1 ] !== B.d[ i + 1 ] || A.d[ i + 2 ] !== B.d[ i + 2 ] ) {
									diff++;
								}
							}
							return { size: true, diff, total: A.w * A.h };
						}, { a: fs.readFileSync( beforeFile ).toString( 'base64' ), b: fs.readFileSync( shotFile ).toString( 'base64' ) } );
						const before = JSON.parse( fs.readFileSync( path.join( SHOTS, 'theatre-desktop-1440-before.json' ), 'utf8' ) );
						const same = [ 'box', 'frameBox', 'fit', 'loaded', 'shield', 'cls', 'poster' ].every( ( k ) => before[ k ] === d[ k ] );
						ok( same, `desktop 1440: box, frame size, classes and loading the same as 1.0.7 (${ same ? 'identical' : JSON.stringify( { before, after: d } ) })` );
						ok( cmp.size && ( REAL ? cmp.diff / cmp.total < 0.01 : 0 === cmp.diff ), `desktop 1440: screenshot before (1.0.7) and after (${ wp( "echo AMK_VERSION;" ) }) — ${ cmp.diff } of ${ cmp.total } pixels differ${ REAL ? ' (real Drive: its own loading state may differ, < 1 % allowed)' : '' }` );
					}
				}
				await ctx.close();
			}
			await browser.close();
		}

		if ( ! ONLY || 'other'.indexOf( ONLY ) !== -1 ) {
			console.log( '\nother checks' );
			const browser = await chromium.launch();
			let ctx, page;
			// Thumbnail missing: the course picture is used instead.
			ctx = await browser.newContext( devices[ 'Pixel 7' ] );
			await ctx.route( /^https:\/\/drive\.google\.com\/thumbnail/, ( r ) => r.fulfill( { status: 404, contentType: 'text/plain', body: 'no' } ) );
			page = await ctx.newPage();
			await page.goto( ids.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
			await page.waitForSelector( '[data-amk-theatre-ready]', { timeout: 20000 } );
			await page.waitForFunction( () => {
				const i = document.querySelector( '.amk-theatre-poster__img' );
				return i && i.src === i.getAttribute( 'data-amk-alt-src' ) && i.complete && i.naturalWidth > 0;
			}, null, { timeout: 15000 } ).then( () => ok( true, 'Pixel 7: no Drive thumbnail → the course picture is shown' ), () => ok( false, 'Pixel 7: no Drive thumbnail → the course picture is shown' ) );
			if ( SHOTS ) {
				await page.locator( '.amk-player' ).screenshot( { path: path.join( SHOTS, 'theatre-android-pixel7-poster-course-picture.png' ) } );
			}
			await ctx.close();

			// Setting off: phones get the Drive player on the page again.
			setting( 'drive_theatre', 'off' );
			ctx = await browser.newContext( devices[ 'Pixel 7' ] );
			if ( ! REAL ) {
				await ctx.route( /^https:\/\/drive\.google\.com\/file\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: STANDIN } ) );
			}
			page = await ctx.newPage();
			await page.goto( ids.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
			await page.waitForFunction( () => document.querySelector( '.amk-player[data-amk-loaded]' ), null, { timeout: 20000 } ).catch( () => {} );
			const off = await page.evaluate( () => ( { poster: document.querySelectorAll( '[data-amk-theatre]' ).length, frame: ( document.querySelector( '.amk-player iframe[data-amk-frame]' ) || {} ).src || '' } ) );
			ok( 0 === off.poster && /drive\.google\.com\/file/.test( off.frame ), 'Setting off: Pixel 7 shows the Drive player on the page (no poster)' );
			await ctx.close();
			setting( 'drive_theatre', 'on' );

			// AMK player on, but the file cannot play in it (Google refuses: downloads off) → Drive's player,
			// and on a phone that is the theatre poster.
			setting( 'custom_player', 'on' );
			const key = setting( 'drive_api_key' );
			setting( 'drive_api_key', 'AIzaTheatreTestKey000000000000000000000' );
			wp( `delete_post_meta( ${ ids.lesson }, '_amk_drive_check' );` );
			ctx = await browser.newContext( devices[ 'Pixel 7' ] );
			await ctx.route( /^https:\/\/www\.googleapis\.com\//, ( r ) => r.fulfill( { status: 403, contentType: 'application/json', body: '{"error":{"code":403,"message":"cannotDownloadFile"}}' } ) );
			await ctx.route( /^https:\/\/drive\.google\.com\/thumbnail/, ( r ) => r.fulfill( { status: 200, contentType: 'image/svg+xml', body: THUMB } ) );
			await ctx.route( /^https:\/\/drive\.google\.com\/file\//, ( r ) => r.fulfill( { status: 200, contentType: 'text/html', body: STANDIN } ) );
			page = await ctx.newPage();
			await page.goto( ids.url, { waitUntil: 'domcontentloaded', timeout: 60000 } );
			const fb = await page.waitForSelector( '.amk-player[data-amk-fallback] [data-amk-theatre]:not([hidden])', { timeout: 20000 } ).then( () => true, () => false );
			ok( fb, 'AMK player → Drive player fallback on a phone shows the theatre poster' );
			if ( fb ) {
				await page.locator( '[data-amk-theatre]' ).tap();
				await waitFrame( page );
				ok( ( await state( page ) ).open && !! driveFrame( page ), '… and a tap opens the theatre' );
			}
			await ctx.close();
			setting( 'drive_api_key', key );
			await browser.close();
		}
	} finally {
		Object.keys( before ).forEach( ( k ) => setting( k, before[ k ] ) );
		wp( `delete_post_meta( ${ ids.lesson }, '_amk_drive_check' ); wp_delete_post( ${ ids.lesson }, true ); wp_delete_post( ${ ids.lesson2 }, true ); wp_delete_post( ${ ids.course }, true );
			$log = (array) get_option( 'amk_player_log', array() );
			update_option( 'amk_player_log', array_values( array_filter( $log, function ( $e ) { return (int) ( isset( $e['lesson'] ) ? $e['lesson'] : 0 ) !== ${ ids.lesson }; } ) ), false );` );
	}
	if ( ENV.AMK_JSON ) {
		fs.writeFileSync( ENV.AMK_JSON, JSON.stringify( { version, real: REAL, rows, fails }, null, 1 ) );
	}
	console.log( `\n${ pass } passed, ${ fails.length } failed` );
	if ( fails.length ) {
		console.log( fails.map( ( f ) => ' - ' + f ).join( '\n' ) );
	}
	process.exit( fails.length ? 1 : 0 );
} )();
