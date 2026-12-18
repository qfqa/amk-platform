/**
 * AMK mobile audit (Playwright, Chromium). Runs on every version.
 *
 * Every page in every state at 360, 375, 390, 414 and 768 px. For each one it checks:
 *   - clipped content: an element with overflow hidden/clip, or a fixed aspect ratio, whose
 *     content is bigger than the box (scrollHeight > clientHeight + 1 or scrollWidth > clientWidth + 1)
 *   - elements outside the viewport, and horizontal scroll (scrollWidth must equal the viewport)
 *   - buttons that sit on top of nearby text, and text that sticks out of its own box
 *   - tap targets at least 44×44 px (links inside a sentence are allowed, as in WCAG 2.5.8)
 *   - form fields at least 16 px (no zoom on iPhone)
 *   - h1 ≤ 40 px and h2 ≤ 34 px on phones
 *   - tables stacked as cards on phones (no table rows wider than two columns)
 *   - text at least 16 px from the screen edges (20 px side padding)
 *   - images not stretched
 *   - fixed or sticky elements no taller than a quarter of the screen (they cover content)
 *   - the "coming soon" dialog fits on the screen
 *
 * TEST SITES ONLY: it creates users, lessons, products, an order and folder files, and
 * removes them at the end (tests/fixtures/mobile-states.php).
 *
 *   AMK_URL=http://localhost:8088 AMK_WP="wp --path=/path/to/wordpress" node tests/browser/mobile.js
 * Optional: AMK_SHOTS=<folder> saves a full-page screenshot of every page and state at 390 px.
 *           AMK_WIDTHS=360,390 to check fewer widths.
 *           AMK_ONLY=lesson to check only the scenarios whose name matches.
 */
'use strict';
const { chromium } = require( 'playwright' );
const { execSync } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );

const BASE = ( process.env.AMK_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const WP = process.env.AMK_WP;
const SHOTS = process.env.AMK_SHOTS || '';
const WIDTHS = ( process.env.AMK_WIDTHS || '360,375,390,414,768' ).split( ',' ).map( Number );
const FIXTURE = path.join( __dirname, '..', 'fixtures', 'mobile-states.php' );

if ( ! WP ) {
	console.log( 'Set AMK_WP to the WP-CLI command for the test site, e.g. AMK_WP="wp --path=/var/www/test".' );
	process.exit( 2 );
}
function wp( args ) {
	const out = execSync( WP + ' eval-file ' + JSON.stringify( FIXTURE ) + ' ' + args, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } );
	const line = out.trim().split( '\n' ).filter( ( l ) => l.startsWith( '{' ) ).pop();
	return line ? JSON.parse( line ) : {};
}

/* Runs inside the page. Returns a list of problems. */
function audit( opts ) {
	// A phone browser widens its layout viewport when the page is too wide,
	// so window.innerWidth can hide horizontal scroll. Use the real screen size.
	const vw = opts.width || window.innerWidth;
	const vh = opts.height || window.innerHeight;
	const phone = vw < 600;
	const issues = [];
	const de = document.documentElement;
	function sel( el ) {
		const parts = [];
		let e = el;
		while ( e && e.nodeType === 1 && parts.length < 4 ) {
			let s = e.tagName.toLowerCase();
			if ( e.id ) {
				s += '#' + e.id;
				parts.unshift( s );
				break;
			}
			const cls = Array.from( e.classList ).filter( ( c ) => ! /^(is-|elementor-element-[0-9a-f]{6,}|e-con|amk-rise|amk-d\d)/.test( c ) ).slice( 0, 2 );
			if ( cls.length ) {
				s += '.' + cls.join( '.' );
			}
			parts.unshift( s );
			e = e.parentElement;
		}
		return parts.join( ' > ' );
	}
	function visible( el, cs ) {
		if ( cs.display === 'none' || cs.visibility === 'hidden' || parseFloat( cs.opacity ) === 0 ) {
			return false;
		}
		if ( el.closest( '[hidden], [aria-hidden="true"], #wpadminbar, .screen-reader-text, .amk-sr, .sr-only, template, noscript' ) ) {
			return false;
		}
		const r = el.getBoundingClientRect();
		return r.width > 1 && r.height > 1;
	}
	function clippedByAncestor( el ) {
		let p = el.parentElement;
		while ( p && p !== document.body ) {
			const cs = getComputedStyle( p );
			if ( /(hidden|clip|auto|scroll)/.test( cs.overflowX ) ) {
				return p;
			}
			p = p.parentElement;
		}
		return null;
	}
	// Background decoration (rings, background photos: absolutely positioned
	// and hidden from screen readers, or pointer-events: none) may be cut off
	// on purpose. Anything else in the flow, icons included, may not.
	function decorative( d ) {
		const dcs = getComputedStyle( d );
		if ( dcs.position !== 'absolute' && dcs.position !== 'fixed' ) {
			return false;
		}
		if ( dcs.pointerEvents === 'none' || ( d.tagName === 'IMG' && d.getAttribute( 'alt' ) === '' ) ) {
			return true;
		}
		for ( let e = d; e && e !== document.body; e = e.parentElement ) {
			if ( e.getAttribute( 'aria-hidden' ) === 'true' ) {
				return true;
			}
		}
		return false;
	}
	function realOverflow( box, br, axis ) {
		const list = box.querySelectorAll( '*' );
		for ( let i = 0; i < list.length && i < 4000; i++ ) {
			const d = list[ i ];
			if ( d.closest( 'svg' ) && d.tagName.toLowerCase() !== 'svg' ) {
				continue;
			}
			const dr = d.getBoundingClientRect();
			if ( dr.width < 1 || dr.height < 1 ) {
				continue;
			}
			const out = 'x' === axis ? ( dr.right > br.right + 1 || dr.left < br.left - 1 ) : ( dr.bottom > br.bottom + 1 || dr.top < br.top - 1 );
			if ( out && ! decorative( d ) ) {
				return true;
			}
		}
		return false;
	}
	if ( de.scrollWidth > vw ) {
		issues.push( { type: 'horizontal-scroll', where: 'page', detail: de.scrollWidth + 'px wide in a ' + vw + 'px screen' } );
	}
	const modalOpen = !! document.querySelector( '#amk-feature-modal:not([hidden])' );
	const menuOpen = !! document.querySelector( '.amk-header__toggle[aria-expanded="true"]' );
	const all = document.body.querySelectorAll( '*' );
	for ( const el of all ) {
		if ( el.closest( 'svg' ) && el.tagName.toLowerCase() !== 'svg' ) {
			continue;
		}
		if ( /^(SCRIPT|STYLE|LINK|META|BR|OPTION|SOURCE|PATH)$/.test( el.tagName ) ) {
			continue;
		}
		const cs = getComputedStyle( el );
		if ( ! visible( el, cs ) ) {
			continue;
		}
		const r = el.getBoundingClientRect();
		const s = sel( el );
		// 1. Clipped content.
		const clipX = /(hidden|clip)/.test( cs.overflowX );
		const clipY = /(hidden|clip)/.test( cs.overflowY );
		const fixedBox = cs.aspectRatio && cs.aspectRatio !== 'auto' && el.tagName !== 'IMG' && el.tagName !== 'IFRAME' && el.tagName !== 'VIDEO';
		if ( ( clipY || fixedBox ) && el.scrollHeight > el.clientHeight + 1 && el.clientHeight > 0 && ( fixedBox || realOverflow( el, r, 'y' ) ) ) {
			issues.push( { type: 'clipped', where: s, detail: 'content ' + el.scrollHeight + 'px tall in a ' + el.clientHeight + 'px box' + ( fixedBox ? ' (aspect-ratio ' + cs.aspectRatio + ')' : '' ) } );
		} else if ( clipX && el.scrollWidth > el.clientWidth + 1 && el.clientWidth > 0 && cs.textOverflow !== 'ellipsis' && realOverflow( el, r, 'x' ) ) {
			issues.push( { type: 'clipped', where: s, detail: 'content ' + el.scrollWidth + 'px wide in a ' + el.clientWidth + 'px box' } );
		}
		// 2. Outside the viewport.
		if ( cs.position !== 'fixed' && ( r.right > vw + 1 || r.left < -1 ) && ! clippedByAncestor( el ) ) {
			issues.push( { type: 'off-screen', where: s, detail: 'left ' + Math.round( r.left ) + ', right ' + Math.round( r.right ) + ' (screen ' + vw + ')' } );
		}
		// 3. Tap targets.
		const interactive = el.matches( 'a[href], button, input[type="submit"], input[type="button"], select, summary, [role="button"], [role="tab"], input[type="checkbox"], input[type="radio"]' );
		if ( interactive && phone ) {
			let target = r;
			if ( el.matches( 'input[type="checkbox"], input[type="radio"]' ) ) {
				const lab = el.closest( 'label' ) || ( el.id && document.querySelector( 'label[for="' + el.id + '"]' ) );
				target = lab ? lab.getBoundingClientRect() : r;
			}
			let inline = false;
			if ( el.tagName === 'A' && cs.display === 'inline' ) {
				const parentText = ( el.parentElement ? el.parentElement.textContent : '' ).trim();
				inline = parentText.length > el.textContent.trim().length + 3;
			}
			if ( ! inline && ( target.height < 44 - 0.5 || target.width < 44 - 0.5 ) ) {
				issues.push( { type: 'tap-target', where: s, detail: Math.round( target.width ) + '×' + Math.round( target.height ) + 'px "' + ( el.textContent || el.value || el.getAttribute( 'aria-label' ) || '' ).trim().slice( 0, 30 ) + '"' } );
			}
		}
		// 3b. Buttons must not sit on top of nearby text (e.g. floated notice buttons).
		if ( el.matches( 'a.button, button, .amk-btn, input[type="submit"]' ) && cs.position !== 'fixed' && ! el.closest( '#amk-feature-modal' ) && el.parentElement ) {
			const scope = el.parentElement.parentElement || el.parentElement;
			const walker = document.createTreeWalker( scope, NodeFilter.SHOW_TEXT );
			let tn;
			let hit = '';
			while ( ! hit && ( tn = walker.nextNode() ) ) {
				if ( ! tn.textContent.trim() || el.contains( tn ) || ! tn.parentElement || ! visible( tn.parentElement, getComputedStyle( tn.parentElement ) ) ) {
					continue;
				}
				const range = document.createRange();
				range.selectNodeContents( tn );
				for ( const tr of range.getClientRects() ) {
					const ox = Math.min( tr.right, r.right ) - Math.max( tr.left, r.left );
					const oy = Math.min( tr.bottom, r.bottom ) - Math.max( tr.top, r.top );
					if ( ox > 2 && oy > 2 ) {
						hit = tn.textContent.trim().slice( 0, 30 );
						break;
					}
				}
			}
			if ( hit ) {
				issues.push( { type: 'overlap', where: s, detail: 'button covers the text "' + hit + '"' } );
			}
		}
		// 3c. Text that spills out of its own box (e.g. a squeezed date badge).
		if ( cs.display !== 'inline' && cs.display !== 'contents' && r.width > 0 && ! el.closest( 'svg' ) ) {
			for ( const tn of el.childNodes ) {
				if ( tn.nodeType !== 3 || ! tn.textContent.trim() ) {
					continue;
				}
				const range = document.createRange();
				range.selectNodeContents( tn );
				const tr = range.getBoundingClientRect();
				if ( tr.width > 0 && ( tr.left < r.left - 2 || tr.right > r.right + 2 ) ) {
					issues.push( { type: 'spill', where: s, detail: 'text "' + tn.textContent.trim().slice( 0, 20 ) + '" sticks out of its ' + Math.round( r.width ) + 'px box' } );
					break;
				}
			}
		}
		// 4. Form fields: 16 px or more.
		if ( el.matches( 'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"]):not([type="file"]):not([type="range"]), select, textarea' ) && parseFloat( cs.fontSize ) < 16 ) {
			issues.push( { type: 'input-font', where: s, detail: cs.fontSize + ' (iPhone zooms in under 16px)' } );
		}
		// 5. Headings.
		if ( phone && /^H[12]$/.test( el.tagName ) ) {
			const max = el.tagName === 'H1' ? 40 : 34;
			if ( parseFloat( cs.fontSize ) > max ) {
				issues.push( { type: 'heading-size', where: s, detail: cs.fontSize + ' (max ' + max + 'px on phones)' } );
			}
		}
		// 6. Tables stacked on phones.
		if ( phone && el.tagName === 'TR' ) {
			const cells = Array.from( el.children ).filter( ( c ) => getComputedStyle( c ).display !== 'none' );
			if ( cs.display === 'table-row' && cells.length > 2 ) {
				issues.push( { type: 'table-not-stacked', where: sel( el.closest( 'table' ) || el ), detail: cells.length + ' columns side by side' } );
			}
		}
		// 7. Side padding: text and buttons at least 16px from the edges.
		if ( phone && /^(P|H1|H2|H3|H4|LI|BUTTON|LABEL|BLOCKQUOTE)$/.test( el.tagName ) && el.textContent.trim() && ! el.closest( '#amk-feature-modal, .amk-nav, table' ) && ! clippedByAncestor( el ) ) {
			if ( r.left < 15.5 || r.right > vw - 15.5 ) {
				issues.push( { type: 'edge', where: s, detail: 'text ' + Math.round( r.left ) + 'px / ' + Math.round( vw - r.right ) + 'px from the edges' } );
			}
		}
		// 8. Stretched images.
		if ( el.tagName === 'IMG' && el.complete && el.naturalWidth > 0 && cs.objectFit === 'fill' && r.height > 0 ) {
			const want = el.naturalWidth / el.naturalHeight;
			const got = r.width / r.height;
			if ( Math.abs( got - want ) / want > 0.03 ) {
				issues.push( { type: 'stretched-image', where: s, detail: 'shown ' + got.toFixed( 2 ) + ':1, file ' + want.toFixed( 2 ) + ':1' } );
			}
		}
		// 9. Fixed or sticky elements covering content.
		if ( ( cs.position === 'fixed' || cs.position === 'sticky' ) && ! modalOpen && ! menuOpen && ! el.closest( '#amk-feature-modal' ) && r.height > vh * 0.25 && r.top < vh && r.bottom > 0 && cs.position === 'fixed' ) {
			issues.push( { type: 'fixed-cover', where: s, detail: Math.round( r.height ) + 'px tall fixed element' } );
		}
	}
	// 10. The dialog fits.
	if ( modalOpen ) {
		const box = document.querySelector( '.amk-fmodal__box' ).getBoundingClientRect();
		if ( box.top < 0 || box.bottom > vh + 1 || box.left < 0 || box.right > vw + 1 ) {
			issues.push( { type: 'modal-fit', where: '.amk-fmodal__box', detail: 'dialog does not fit the screen' } );
		}
	}
	// Ignore anything WordPress or WooCommerce hides from people (e.g. skip links).
	return issues.filter( ( i ) => ! /skip-link|screen-reader/.test( i.where ) );
}

( async () => {
	console.log( 'Setting up states…' );
	const F = wp( 'setup' );
	const rel = ( u ) => ( u || '' ).replace( BASE, '' );
	const scenarios = [
		// [ name, path, user, state, action, selectors that must be visible ]
		[ 'home', '/', null ],
		[ 'home-menu-open', '/', null, null, 'menu' ],
		[ 'about', '/about/', null ],
		[ 'classes', '/classes/', null ],
		[ 'courses', '/courses/', null, null, null, [ '.amk-tag--students', '.amk-tag--free_account', '.amk-tag--public' ] ],
		[ 'course-page', rel( F.course_member ), null ],
		// 1.0.8: at these widths a Drive lesson shows the theatre poster (the Drive player opens on a tap).
		[ 'lesson-guest-open', rel( F.lesson_public ), null, null, 'open-lessons', [ '.amk-player [data-amk-theatre]', '.amk-guest-note a', '.amk-alabel--public' ] ],
		[ 'lesson-guest-free-preview', rel( F.lesson_preview ), null, null, 'open-lessons', [ '.amk-player [data-amk-theatre]', '.amk-guest-note', '.amk-alabel--preview', '.amk-alabel--students' ] ],
		[ 'lesson-free-user-free-preview', rel( F.lesson_preview ), 'free', null, 'open-lessons', [ '.amk-player [data-amk-theatre]', '[data-amk-progress] button', '.amk-alabel--preview' ] ],
		[ 'lesson-guest-login-off-opening-soon', rel( F.lesson_free ), null, 'feature-off', null, [ '.amk-player--locked', '.amk-lockcard .amk-btn' ] ],
		[ 'lesson-guest-login-off-public', rel( F.lesson_public ), null, 'feature-off', null, [ '.amk-player [data-amk-theatre]', '.amk-guest-note' ] ],
		[ 'lesson-guest-free-locked', rel( F.lesson_free ), null, null, 'open-lessons', [ '.amk-player--locked', '.amk-alabel--free_account' ] ],
		[ 'lesson-guest-student-locked', rel( F.lesson_member ), null ],
		[ 'lesson-free-user-student-locked', rel( F.lesson_member ), 'free' ],
		[ 'lesson-student-unlocked', rel( F.lesson_member ), 'student' ],
		[ 'lesson-student-video-coming-soon', rel( F.lesson_soon ), 'student' ],
		[ 'resources-with-products', '/resources/', null ],
		[ 'resources-empty-coming-soon', '/resources/', null, 'resources-empty' ],
		[ 'testimonials-with-items', '/testimonials/', null ],
		[ 'testimonials-hidden', '/testimonials/', null, 'testimonials-hidden' ],
		[ 'contact-faq-tab', '/contact/', null ],
		[ 'contact-terms-tab', '/contact/', null, null, 'terms-tab' ],
		[ 'login', '/login/', null ],
		[ 'signup', '/login/?tab=signup', null ],
		[ 'dashboard-free-user', '/dashboard/', 'free' ],
		[ 'dashboard-student-overview', '/dashboard/', 'student' ],
		[ 'dashboard-student-folder-empty', '/dashboard/?view=folder', 'student' ],
		[ 'dashboard-student-folder-files', '/dashboard/?view=folder', 'student', 'folder-files' ],
		[ 'dashboard-parent-overview', '/dashboard/', 'parent' ],
		[ 'dashboard-parent-folder-files', '/dashboard/?view=folder&student=' + F.student.id, 'parent', 'folder-files' ],
		[ 'basket', rel( F.basket ), 'student', null, 'add-to-basket' ],
		[ 'checkout', rel( F.checkout ), 'student', null, 'add-to-basket' ],
		[ 'my-account', rel( F.account ), 'student' ],
		[ 'my-account-orders', rel( F.account ) + 'orders/', 'student' ],
		[ 'order-received', rel( F.order_received ), 'student' ],
		[ 'privacy-policy', '/privacy-policy/', null ],
		[ 'cookie-policy', '/cookie-policy/', null ],
		[ 'terms-and-conditions', '/terms-and-conditions/', null ],
		[ 'coming-soon-dialog', '/?amk_feature=login', null, 'feature-off' ],
	].filter( ( s ) => s[ 1 ] !== '' && ( ! process.env.AMK_ONLY || new RegExp( process.env.AMK_ONLY ).test( s[ 0 ] ) ) );

	const browser = await chromium.launch();
	const contexts = {};
	async function ctxFor( width, who ) {
		const k = width + ':' + ( who || 'guest' );
		if ( contexts[ k ] ) {
			return contexts[ k ];
		}
		const ctx = await browser.newContext( { viewport: { width, height: 800 }, hasTouch: width < 1024, isMobile: width < 768, deviceScaleFactor: 1 } );
		if ( who ) {
			const p = await ctx.newPage();
			await p.goto( BASE + '/login/', { waitUntil: 'load' } );
			await p.fill( '#amk-l-email', F[ who ].user );
			await p.fill( '#amk-l-pass', F[ who ].pass );
			await Promise.all( [ p.waitForURL( /dashboard|my-account/, { timeout: 20000 } ).catch( () => {} ), p.locator( '#amk-auth-login button[type="submit"]' ).click() ] );
			await p.close();
		}
		contexts[ k ] = ctx;
		return ctx;
	}

	const results = [];
	const states = [ null, 'resources-empty', 'testimonials-hidden', 'folder-files', 'feature-off' ];
	if ( SHOTS ) {
		fs.mkdirSync( SHOTS, { recursive: true } );
	}
	try {
		for ( const state of states ) {
			const group = scenarios.filter( ( s ) => ( s[ 3 ] || null ) === state );
			if ( ! group.length ) {
				continue;
			}
			if ( state ) {
				wp( 'state ' + state + ' on' );
			}
			for ( const width of WIDTHS ) {
				for ( const [ name, url, who, , action, expect ] of group ) {
					const ctx = await ctxFor( width, who );
					const page = await ctx.newPage();
					const errors = [];
					page.on( 'pageerror', ( e ) => errors.push( e.message ) );
					try {
						if ( action === 'add-to-basket' ) {
							await page.goto( BASE + rel( F.basket ) + '?add-to-cart=' + F.product, { waitUntil: 'load' } );
						}
						await page.goto( BASE + url, { waitUntil: 'load' } );
						await page.waitForTimeout( 700 );
						if ( action === 'menu' ) {
							const t = page.locator( '.amk-header__toggle' ).first();
							if ( await t.isVisible() ) {
								await t.click();
								await page.waitForTimeout( 400 );
							}
						} else if ( action === 'open-lessons' ) {
							// The lesson list is folded on phones: open it so its labels are checked too.
							const d = page.locator( 'details.amk-lessons__fold' ).first();
							if ( ! ( await d.evaluate( ( e ) => e.open ) ) ) {
								await page.locator( '.amk-lessons__title' ).first().click();
								await page.waitForTimeout( 300 );
							}
						} else if ( action === 'terms-tab' ) {
							await page.locator( '[role="tab"][data-tab="terms"]' ).first().click();
							await page.waitForTimeout( 300 );
						}
						// Let entrance animations finish so positions are final.
						await page.evaluate( () => document.documentElement.classList.add( 'amk-audit' ) );
						await page.addStyleTag( { content: '*,*::before,*::after{animation-duration:0s!important;animation-delay:0s!important;transition:none!important}' } );
						await page.waitForTimeout( 100 );
						const issues = await page.evaluate( audit, { width, height: 800 } );
						// Things this page must show (e.g. the access labels).
						for ( const want of expect || [] ) {
							if ( ! ( await page.locator( want ).first().isVisible().catch( () => false ) ) ) {
								issues.push( { type: 'missing', where: want, detail: 'expected on this page but not visible' } );
							}
						}
						for ( const e of errors ) {
							issues.push( { type: 'js-error', where: 'page', detail: e.slice( 0, 120 ) } );
						}
						results.push( { name, width, issues } );
						if ( SHOTS && width === 390 ) {
							await page.screenshot( { path: path.join( SHOTS, name + '.png' ), fullPage: true } );
						}
					} catch ( e ) {
						results.push( { name, width, issues: [ { type: 'load-error', where: url, detail: e.message.split( '\n' )[ 0 ] } ] } );
					}
					await page.close();
				}
			}
			if ( state ) {
				wp( 'state ' + state + ' off' );
			}
		}
	} finally {
		await browser.close();
		wp( 'teardown' );
	}

	// Report: one line per problem, with the widths it happens at.
	let fails = 0;
	const byScenario = {};
	for ( const r of results ) {
		byScenario[ r.name ] = byScenario[ r.name ] || {};
		for ( const i of r.issues ) {
			const k = i.type + ' | ' + i.where;
			byScenario[ r.name ][ k ] = byScenario[ r.name ][ k ] || { i, widths: [] };
			byScenario[ r.name ][ k ].widths.push( r.width );
		}
	}
	let pass = 0;
	for ( const [ name ] of scenarios ) {
		const probs = Object.values( byScenario[ name ] || {} );
		if ( ! probs.length ) {
			pass++;
			console.log( '  ✓ ' + name + ' (' + WIDTHS.join( ', ' ) + ' px)' );
			continue;
		}
		fails += probs.length;
		console.log( '  ✗ ' + name );
		for ( const p of probs ) {
			console.log( '      ' + p.i.type + ' @' + p.widths.join( ',' ) + ': ' + p.i.where + ' — ' + p.i.detail );
		}
	}
	console.log( `\n${ pass } of ${ scenarios.length } pages/states pass at ${ WIDTHS.join( ', ' ) } px (${ fails } problems).` );
	if ( process.env.AMK_AUDIT_JSON ) {
		fs.writeFileSync( process.env.AMK_AUDIT_JSON, JSON.stringify( results, null, 1 ) );
	}
	process.exit( fails ? 1 : 0 );
} )();
