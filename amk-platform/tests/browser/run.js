/**
 * AMK browser tests (Playwright, Chromium).
 *
 * Run against a TEST site where AMK Settings → Setup has been run:
 *   AMK_URL=http://localhost:8088 node tests/browser/run.js
 * Optional, for the student checks (dashboard, wp-admin block, lesson page):
 *   AMK_STUDENT_USER=<email or username> AMK_STUDENT_PASS=<password>   (logs in through /login/)
 *   or AMK_STUDENT_COOKIE="wordpress_logged_in_xxx=..." (no wp-admin check).
 * Forms need the site to accept mail; on a machine without a mail server copy
 * tests/fixtures/amk-test-mail.php into wp-content/mu-plugins/ first.
 */
'use strict';
const { chromium } = require( 'playwright' );

const BASE = ( process.env.AMK_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const PAGES = [ '/', '/about/', '/classes/', '/courses/', '/resources/', '/testimonials/', '/contact/', '/login/', '/privacy-policy/', '/cookie-policy/', '/terms-and-conditions/' ];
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
const wait = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

( async () => {
	const browser = await chromium.launch();

	console.log( '\nLayout: no horizontal scroll, no script errors' );
	for ( const w of [ 360, 390, 768, 1024, 1440 ] ) {
		const ctx = await browser.newContext( { viewport: { width: w, height: 900 } } );
		const page = await ctx.newPage();
		const errors = [];
		page.on( 'pageerror', ( e ) => errors.push( e.message ) );
		let wide = [];
		for ( const p of PAGES ) {
			await page.goto( BASE + p, { waitUntil: 'networkidle' } );
			const r = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
			if ( r > 0 ) {
				wide.push( p + ' +' + r + 'px' );
			}
		}
		ok( wide.length === 0, `${ w }px: no page scrolls sideways ${ wide.join( ', ' ) }` );
		ok( errors.length === 0, `${ w }px: no JavaScript errors ${ errors.slice( 0, 2 ).join( ' | ' ) }` );
		await ctx.close();
	}

	console.log( '\nMobile menu' );
	{
		const ctx = await browser.newContext( { viewport: { width: 390, height: 844 } } );
		const page = await ctx.newPage();
		await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
		const toggle = page.locator( '.amk-header__toggle' ).first();
		ok( await toggle.isVisible(), 'Menu button visible on a phone' );
		ok( ! ( await page.locator( '.amk-nav' ).first().isVisible() ), 'Menu closed at first' );
		await toggle.click();
		ok( ( await toggle.getAttribute( 'aria-expanded' ) ) === 'true', 'aria-expanded becomes true' );
		ok( await page.locator( '.amk-nav' ).first().isVisible(), 'Menu opens' );
		const box = await toggle.boundingBox();
		ok( box.width >= 44 && box.height >= 44, 'Menu button is at least 44×44px' );
		await page.keyboard.press( 'Escape' );
		ok( ! ( await page.locator( '.amk-nav' ).first().isVisible() ), 'Escape closes the menu' );
		await ctx.close();
	}
	{
		const ctx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
		const page = await ctx.newPage();
		await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
		ok( ! ( await page.locator( '.amk-header__toggle' ).first().isVisible() ), 'Desktop: no menu button' );
		ok( await page.locator( '.amk-nav' ).first().isVisible(), 'Desktop: navigation visible' );

		console.log( '\nTheme conflict (Hello Elementor buttons)' );
		const gold = page.locator( '.amk-btn--gold' ).first();
		const bg = await gold.evaluate( ( e ) => getComputedStyle( e ).backgroundColor );
		ok( bg === 'rgb(242, 176, 53)', 'Gold button keeps its colour (' + bg + ')' );
		await gold.hover();
		await wait( 300 );
		const hbg = await gold.evaluate( ( e ) => getComputedStyle( e ).backgroundColor );
		ok( hbg === 'rgb(224, 158, 30)', 'Gold button hover is ours, not the theme\'s (' + hbg + ')' );
		const navyBtn = page.locator( '.amk-acc__btn' ).nth( 1 );
		const nb = await navyBtn.evaluate( ( e ) => getComputedStyle( e ).backgroundColor );
		ok( nb === 'rgba(0, 0, 0, 0)', 'FAQ button not painted by the theme' );

		console.log( '\nFAQ accordion' );
		const second = page.locator( '.amk-acc__btn' ).nth( 1 );
		ok( ( await second.getAttribute( 'aria-expanded' ) ) === 'false', 'Second question closed' );
		await second.click();
		ok( ( await second.getAttribute( 'aria-expanded' ) ) === 'true', 'Click opens it (aria-expanded)' );
		const panelId = await second.getAttribute( 'aria-controls' );
		ok( await page.locator( '#' + panelId ).isVisible(), 'Answer is visible' );
		await second.focus();
		await page.keyboard.press( 'Enter' );
		ok( ( await second.getAttribute( 'aria-expanded' ) ) === 'false', 'Keyboard (Enter) closes it again' );

		console.log( '\nCourse filter' );
		await page.goto( BASE + '/courses/', { waitUntil: 'networkidle' } );
		const all = await page.locator( '.amk-course-card:visible' ).count();
		await page.locator( '[data-filter="free"]' ).first().click();
		const free = await page.locator( '.amk-course-card:visible' ).count();
		ok( all === 6 && free === 3, `Free filter shows 3 of 6 courses (${ free }/${ all })` );
		ok( /3/.test( await page.locator( '[data-amk-count]' ).first().innerText() ), 'Course count updates' );

		console.log( '\nContact page' );
		await page.goto( BASE + '/contact/?enquiry=discovery-call#enquiry-form', { waitUntil: 'networkidle' } );
		ok( ( await page.locator( 'select[name="topic"]' ).inputValue() ) === 'discovery-call', 'Topic pre-selected from the link' );
		const tabs = page.locator( '.amk-help [role="tab"]' );
		if ( await tabs.count() > 1 ) {
			await tabs.nth( 1 ).click();
			const pid = await tabs.nth( 1 ).getAttribute( 'aria-controls' );
			ok( await page.locator( '#' + pid ).isVisible(), 'Help tabs switch to Terms' );
			ok( ( await tabs.nth( 1 ).getAttribute( 'aria-selected' ) ) === 'true', 'aria-selected follows the tab' );
		}
		const form = page.locator( 'form.amk-form--enquiry' );
		await form.locator( 'button[type="submit"]' ).click();
		await wait( 300 );
		ok( ( await form.locator( '[aria-invalid="true"]' ).count() ) >= 3, 'Empty submit shows field errors' );
		await form.locator( 'input[name="name"]' ).fill( 'Browser Test' );
		await form.locator( 'input[name="email"]' ).fill( 'browser-test@example.test' );
		await form.locator( 'textarea[name="message"]' ).fill( 'Automated browser test message.' );
		await form.locator( 'input[name="consent"]' ).check();
		await wait( 3200 ); // Humans take more than 3 seconds.
		await form.locator( 'button[type="submit"]' ).click();
		await page.waitForSelector( 'form.amk-form--enquiry .amk-form__status.is-ok, form.amk-form--enquiry .amk-form__status.is-error', { timeout: 15000 } ).catch( () => {} );
		const st = form.locator( '.amk-form__status' );
		ok( ( await st.getAttribute( 'class' ) ).includes( 'is-ok' ), 'Enquiry sends (AJAX): ' + ( await st.innerText() ).slice( 0, 60 ) );
		ok( [ 'polite', 'assertive' ].includes( await st.getAttribute( 'aria-live' ) ) || ( await st.getAttribute( 'role' ) ) === 'status', 'Status is announced to screen readers' );

		console.log( '\nNewsletter' );
		const nl = page.locator( 'form.amk-form--newsletter' ).first();
		await nl.locator( 'input[type="email"]' ).fill( 'nl-' + Date.now() + '@example.test' );
		await wait( 3200 );
		await nl.locator( 'button[type="submit"]' ).click();
		await page.waitForSelector( 'form.amk-form--newsletter .amk-form__status.is-ok', { timeout: 15000 } ).catch( () => {} );
		ok( ( await nl.locator( '.amk-form__status' ).getAttribute( 'class' ) ).includes( 'is-ok' ), 'Footer newsletter sign-up works' );

		console.log( '\nLog in / sign up' );
		await page.goto( BASE + '/login/', { waitUntil: 'networkidle' } );
		await page.fill( '#amk-l-email', 'nobody-' + Date.now() );
		await page.fill( '#amk-l-pass', 'wrong-password' );
		await page.locator( '#amk-auth-login button[type="submit"]' ).click();
		await page.waitForSelector( '#amk-auth-login .amk-form__status.is-error', { timeout: 15000 } ).catch( () => {} );
		ok( ( await page.locator( '#amk-auth-login .amk-form__status' ).innerText() ).length > 5, 'Wrong password shows a message' );
		await page.locator( '[data-auth-tab="signup"]' ).first().click();
		ok( await page.locator( '#amk-auth-signup' ).isVisible(), 'Create account tab opens' );
		ok( await page.locator( '#amk-s-pemail' ).isVisible(), 'Student sign-up asks for a parent email' );
		await page.selectOption( '#amk-s-type', 'parent' );
		ok( ! ( await page.locator( '#amk-s-pemail' ).isVisible() ), 'Parent sign-up hides student-only fields' );

		console.log( '\nLink audit' );
		const seen = new Map();
		const bad = [];
		for ( const p of PAGES ) {
			await page.goto( BASE + p, { waitUntil: 'domcontentloaded' } );
			const links = await page.$$eval( 'a', ( as ) => as.map( ( a ) => a.getAttribute( 'href' ) ) );
			links.forEach( ( h ) => {
				if ( h === null || h === '' || h === '#' ) {
					bad.push( p + ' → "' + h + '"' );
				} else if ( ! seen.has( h ) ) {
					seen.set( h, p );
				}
			} );
		}
		ok( bad.length === 0, 'No empty or "#" links ' + bad.slice( 0, 3 ).join( ', ' ) );
		const broken = [];
		for ( const [ h, from ] of seen ) {
			if ( ! h.startsWith( BASE ) || h.includes( 'add-to-cart' ) || h.includes( 'amk_join' ) || h.includes( 'logout' ) ) {
				continue;
			}
			const res = await page.request.get( h.split( '#' )[ 0 ], { maxRedirects: 5 } ).catch( () => null );
			if ( ! res || res.status() >= 400 ) {
				broken.push( h + ' (' + ( res ? res.status() : 'error' ) + ') on ' + from );
			}
		}
		ok( broken.length === 0, `All ${ seen.size } internal links work ${ broken.slice( 0, 3 ).join( ', ' ) }` );
		const tel = [ ...seen.keys() ].filter( ( h ) => h.startsWith( 'tel:' ) );
		ok( tel.length > 0 && tel.every( ( h ) => h === 'tel:+447515533822' ), 'Phone links use tel:+447515533822' );
		await ctx.close();
	}

	console.log( '\nReduced motion and no JavaScript' );
	{
		const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' } );
		const page = await ctx.newPage();
		await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
		const anim = await page.locator( '.amk-rise, .amk-bob' ).first().evaluate( ( e ) => getComputedStyle( e ).animationName );
		ok( anim === 'none', 'prefers-reduced-motion turns animations off' );
		await ctx.close();
		const ctx2 = await browser.newContext( { viewport: { width: 1280, height: 900 }, javaScriptEnabled: false } );
		const p2 = await ctx2.newPage();
		await p2.goto( BASE + '/', { waitUntil: 'load' } );
		ok( await p2.locator( '.amk-acc__panel' ).nth( 2 ).isVisible(), 'Without JavaScript every FAQ answer is readable' );
		ok( await p2.locator( '.amk-nav' ).first().isVisible(), 'Without JavaScript the navigation is visible' );
		const form = await p2.locator( 'form.amk-form--enquiry, form.amk-form--newsletter' ).first().getAttribute( 'action' );
		ok( !! form && form.includes( 'admin-post.php' ), 'Forms post normally without JavaScript' );
		await ctx2.close();
	}

	console.log( '\nTheme conflict: buttons, inputs, hover and focus (Hello Elementor)' );
	{
		const ctx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
		const page = await ctx.newPage();
		const css = ( loc, prop ) => loc.evaluate( ( e, p ) => getComputedStyle( e )[ p ], prop );
		const THEME_PINK = 'rgb(204, 51, 102)'; // Hello Elementor's own button/link colour.
		await page.goto( BASE + '/courses/', { waitUntil: 'networkidle' } );
		const navy = page.locator( '.amk .amk-btn--navy:visible' ).first();
		ok( ( await css( navy, 'backgroundColor' ) ) === 'rgb(18, 35, 63)', 'Navy button keeps its colour' );
		await navy.hover();
		await wait( 300 );
		ok( ( await css( navy, 'backgroundColor' ) ) === 'rgb(27, 47, 82)', 'Navy button hover is ours (' + ( await css( navy, 'backgroundColor' ) ) + ')' );
		const outline = page.locator( '.amk .amk-btn--outline:visible' ).first();
		ok( ( await css( outline, 'backgroundColor' ) ) === 'rgba(0, 0, 0, 0)' && ( await css( outline, 'borderTopColor' ) ) === 'rgb(18, 35, 63)', 'Outline button: clear with a navy border' );
		await outline.hover();
		await wait( 300 );
		ok( ( await css( outline, 'backgroundColor' ) ) === 'rgb(18, 35, 63)' && ( await css( outline, 'color' ) ) === 'rgb(255, 255, 255)', 'Outline button hover fills navy with white text' );
		const seg = page.locator( '.amk [data-filter]' ).first();
		ok( ( await css( seg, 'borderTopColor' ) ) !== THEME_PINK && ( await css( seg, 'color' ) ) !== THEME_PINK, 'Filter buttons are not painted by the theme' );

		await page.goto( BASE + '/contact/', { waitUntil: 'networkidle' } );
		const input = page.locator( 'form.amk-form--enquiry input[name="name"]' );
		ok( ( await css( input, 'borderTopColor' ) ) === 'rgb(203, 210, 224)' && ( await css( input, 'borderTopLeftRadius' ) ) === '12px', 'Text input: our border and rounded corners (not the theme\'s)' );
		ok( ( await css( input, 'fontSize' ) ) === '16px' && parseFloat( await css( input, 'height' ) ) >= 48, 'Text input: 16px text, at least 48px tall' );
		await input.focus();
		await wait( 300 );
		ok( ( await css( input, 'borderTopColor' ) ) === 'rgb(18, 35, 63)' && ( await css( input, 'boxShadow' ) ).includes( 'rgba(242, 176, 53' ), 'Text input focus: navy border with a gold ring' );
		const select = page.locator( 'form.amk-form--enquiry select[name="topic"]' );
		ok( ( await css( select, 'borderTopColor' ) ) === 'rgb(203, 210, 224)' && ( await css( select, 'borderTopLeftRadius' ) ) === '12px', 'Drop-down matches the text inputs' );
		const submit = page.locator( 'form.amk-form--enquiry button[type="submit"]' );
		const sbg = await css( submit, 'backgroundColor' );
		await submit.hover();
		await wait( 300 );
		const shbg = await css( submit, 'backgroundColor' );
		ok( sbg !== THEME_PINK && shbg !== THEME_PINK && sbg !== 'rgba(0, 0, 0, 0)', 'Form button: our colour, also on hover (' + sbg + ' → ' + shbg + ')' );
		// Keyboard focus ring on a button link.
		await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
		let ring = null;
		for ( let i = 0; i < 40 && ! ring; i++ ) {
			await page.keyboard.press( 'Tab' );
			ring = await page.evaluate( () => {
				const a = document.activeElement;
				if ( ! a || ! a.classList.contains( 'amk-btn' ) ) {
					return null;
				}
				const s = getComputedStyle( a );
				return s.outlineStyle + ' ' + s.outlineColor + ' ' + s.outlineWidth;
			} );
		}
		ok( ring === 'solid rgb(242, 176, 53) 3px', 'Keyboard focus shows a 3px gold ring on buttons (' + ring + ')' );
		const pink = await page.evaluate( ( P ) => [ ...document.querySelectorAll( '.amk *' ) ].filter( ( e ) => {
			const s = getComputedStyle( e );
			return s.color === P || s.backgroundColor === P || s.borderTopColor === P;
		} ).length, THEME_PINK );
		ok( pink === 0, 'No theme pink anywhere inside the AMK sections (' + pink + ')' );
		await ctx.close();
	}

	console.log( '\nAnimations' );
	{
		const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		const page = await ctx.newPage();
		await page.goto( BASE + '/', { waitUntil: 'networkidle' } );
		const el = page.locator( '.amk-w .amk-rise' ).first();
		ok( ( await el.evaluate( ( e ) => getComputedStyle( e ).animationName ) ) === 'amk-rise', 'Design animation runs (rise-in on the home page)' );
		ok( ( await page.locator( '.amk-w .amk-reveal' ).count() ) > 0 && ( await page.locator( '.amk-w .amk-lift' ).count() ) > 0, 'Scroll reveal and hover-lift effects are on the page' );
		const off = await el.evaluate( ( e ) => {
			e.closest( '.amk-w' ).classList.add( 'amk-noanim' );
			return getComputedStyle( e ).animationName;
		} );
		ok( off === 'none', 'Widget switch "Animations: off" stops them (amk-noanim)' );
		await ctx.close();
	}

	if ( process.env.AMK_STUDENT_USER || process.env.AMK_STUDENT_COOKIE ) {
		console.log( '\nStudent account' );
		const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		const page = await ctx.newPage();
		if ( process.env.AMK_STUDENT_USER ) {
			// Log in through the site's own form, like a real student.
			await page.goto( BASE + '/login/', { waitUntil: 'networkidle' } );
			await page.fill( '#amk-l-email', process.env.AMK_STUDENT_USER );
			await page.fill( '#amk-l-pass', process.env.AMK_STUDENT_PASS || '' );
			await Promise.all( [ page.waitForURL( /\/dashboard/, { timeout: 20000 } ).catch( () => {} ), page.locator( '#amk-auth-login button[type="submit"]' ).click() ] );
		} else {
			const [ name, ...rest ] = process.env.AMK_STUDENT_COOKIE.split( '=' );
			const url = new URL( BASE );
			await ctx.addCookies( [ { name, value: decodeURIComponent( rest.join( '=' ) ), domain: url.hostname, path: '/' } ] );
		}
		await page.goto( BASE + '/dashboard/', { waitUntil: 'networkidle' } );
		ok( page.url().includes( '/dashboard' ), 'Student reaches the dashboard' );
		ok( ( await page.locator( '#wpadminbar' ).count() ) === 0, 'Student has no admin bar' );
		if ( process.env.AMK_STUDENT_USER ) {
			const adm = await page.goto( BASE + '/wp-admin/', { waitUntil: 'load' } );
			ok( page.url().includes( '/dashboard' ) && adm.ok(), 'Student is sent from wp-admin to the dashboard (' + page.url().replace( BASE, '' ) + ')' );
			await page.goto( BASE + '/dashboard/', { waitUntil: 'networkidle' } );
		}
		const lessonLink = page.locator( 'a[href*="/lesson/"]' ).first();
		const href = ( await lessonLink.count() ) ? await lessonLink.getAttribute( 'href' ) : null;
		if ( href ) {
			await page.goto( href, { waitUntil: 'networkidle' } );
			const btn = page.locator( 'form[data-amk-progress] button' );
			const before = await btn.getAttribute( 'aria-pressed' );
			await btn.click();
			await page.waitForFunction( ( b ) => document.querySelector( 'form[data-amk-progress] button' ).getAttribute( 'aria-pressed' ) !== b, before, { timeout: 10000 } ).catch( () => {} );
			ok( ( await btn.getAttribute( 'aria-pressed' ) ) !== before, 'Mark complete toggles' );
			await btn.click(); // Put it back.
			await wait( 1000 );
		} else {
			ok( false, 'Dashboard links to a lesson' );
		}
		await ctx.close();
	}

	await browser.close();
	console.log( `\n${ pass } of ${ pass + fails.length } browser checks passed.` );
	if ( fails.length ) {
		console.log( 'FAILED:\n - ' + fails.join( '\n - ' ) );
		process.exit( 1 );
	}
} )();
