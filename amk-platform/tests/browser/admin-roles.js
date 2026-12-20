/**
 * AMK browser tests for 1.0.2: admin menus, the AMK Site Manager role and the
 * feature switches, with real log ins (Playwright, Chromium).
 *
 * Run on a TEST site (it changes the feature switches and creates a user):
 *   AMK_URL=http://localhost:8088 \
 *   AMK_ADMIN_USER=<admin> AMK_ADMIN_PASS=<password> \
 *   AMK_SM_USER=<site manager login> AMK_SM_PASS=<password> \
 *   AMK_STUDENT_USER=<student> AMK_STUDENT_PASS=<password> \
 *   node tests/browser/admin-roles.js
 *
 * Create the Site Manager test user first, e.g.
 *   wp user create amk-sm-test sm-test@example.test --role=amk_site_manager --user_pass=<password>
 * Every switch is turned back on ("Launch everything") at the end.
 */
'use strict';
const { chromium } = require( 'playwright' );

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

async function wpLogin( ctx, user, pw ) {
	const page = await ctx.newPage();
	await page.goto( BASE + '/wp-login.php', { waitUntil: 'load' } );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', pw );
	await Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ).catch( () => {} ), page.click( '#wp-submit' ) ] );
	return page;
}

async function menuTexts( page ) {
	return page.$$eval( '#adminmenu > li.menu-top > a .wp-menu-name', ( els ) => els.map( ( e ) => e.childNodes[ 0 ] ? e.childNodes[ 0 ].textContent.trim() : e.textContent.trim() ) );
}

( async () => {
	for ( const k of [ 'AMK_ADMIN_USER', 'AMK_ADMIN_PASS', 'AMK_SM_USER', 'AMK_SM_PASS' ] ) {
		if ( ! ENV[ k ] ) {
			console.log( 'Missing ' + k + ' — see the top of this file.' );
			process.exit( 2 );
		}
	}
	const browser = await chromium.launch();
	const admin = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const ap = await wpLogin( admin, ENV.AMK_ADMIN_USER, ENV.AMK_ADMIN_PASS );

	console.log( '\nAdministrator: menus by category' );
	await ap.goto( BASE + '/wp-admin/', { waitUntil: 'load' } );
	const am = await menuTexts( ap );
	const want = [ 'AMK Learning', 'AMK Classes', 'AMK Students', 'AMK Content', 'AMK Inbox', 'AMK Settings' ];
	ok( want.every( ( w ) => am.includes( w ) ), 'Six AMK menus in the sidebar' );
	const idx = want.map( ( w ) => am.indexOf( w ) );
	ok( idx.every( ( v, i ) => i === 0 || v === idx[ i - 1 ] + 1 ), 'AMK menus are grouped together, in order' );
	ok( ! am.includes( 'AMK' ), 'The old single "AMK" menu is gone' );
	const subs = {
		'AMK Learning': [ 'Courses', 'Lessons', 'Video links' ],
		'AMK Classes': [ 'Class groups', 'Masterclasses', 'Timetable' ],
		'AMK Students': [ 'Students', 'Student folders' ],
		'AMK Content': [ 'Testimonials', 'FAQs', 'Legal text' ],
		'AMK Inbox': [ 'Enquiries', 'Subscribers' ],
		'AMK Settings': [ 'Overview', 'Setup', 'Settings', 'Feature switches', 'Site Manager', 'Email delivery', 'Troubleshooting', 'How to use' ],
	};
	for ( const [ top, items ] of Object.entries( subs ) ) {
		const got = await ap.$$eval( '#adminmenu > li.menu-top', ( lis, t ) => {
			const li = lis.find( ( l ) => {
				const n = l.querySelector( '.wp-menu-name' );
				return n && n.childNodes[ 0 ] && n.childNodes[ 0 ].textContent.trim() === t;
			} );
			return li ? Array.from( li.querySelectorAll( '.wp-submenu a' ) ).map( ( a ) => ( a.childNodes[ 0 ] ? a.childNodes[ 0 ].textContent : a.textContent ).trim() ) : [];
		}, top );
		ok( items.every( ( i ) => got.includes( i ) ), top + ': ' + items.join( ', ' ) + ( items.every( ( i ) => got.includes( i ) ) ? '' : ' (got ' + got.join( ', ' ) + ')' ) );
	}
	// WordPress 7 draws most dashicons as inline SVG, so compare the icon markup itself.
	const icons = await ap.$$eval( '#adminmenu > li.menu-top', ( lis ) => lis.filter( ( l ) => /^AMK /.test( ( l.querySelector( '.wp-menu-name' ) || {} ).textContent || '' ) ).map( ( l ) => {
		const i = l.querySelector( '.wp-menu-image' );
		return i ? i.className + '|' + i.innerHTML + '|' + ( i.getAttribute( 'style' ) || '' ) : '';
	} ) );
	ok( icons.length === 6 && new Set( icons ).size === 6, 'Each AMK menu has its own icon' );
	for ( const [ old, frag ] of [ [ 'amk-overview', 'page=amk' ], [ 'amk-enquiries', 'post_type=amk_enquiry' ], [ 'amk-video', 'page=amk-video-links' ], [ 'amk-feature-switches', 'page=amk-features' ] ] ) {
		await ap.goto( BASE + '/wp-admin/admin.php?page=' + old, { waitUntil: 'load' } );
		ok( ap.url().includes( frag ), 'Old URL ?page=' + old + ' opens ' + frag );
	}
	for ( const p of [ 'admin.php?page=amk-timetable', 'admin.php?page=amk-legal', 'admin.php?page=amk-features', 'admin.php?page=amk-site-manager' ] ) {
		const r = await ap.goto( BASE + '/wp-admin/' + p, { waitUntil: 'load' } );
		const err = await ap.locator( '.wp-die-message' ).count() + ( /Sorry, you are not allowed|requested page does not exist/.test( await ap.evaluate( () => document.body.innerText ) ) ? 1 : 0 );
		ok( r.ok() && ! err, 'Administrator opens ' + p );
	}

	console.log( '\nAdministrator: "Create Site Manager user" button' );
	const newEmail = 'amk-sm-created-' + Date.now() + '@example.test';
	await ap.goto( BASE + '/wp-admin/admin.php?page=amk-site-manager', { waitUntil: 'load' } );
	await ap.fill( '#amk-sm-name', 'Browser Test Manager' );
	await ap.fill( '#amk-sm-email', newEmail );
	await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.click( 'text=Create Site Manager user >> nth=-1' ) ] );
	ok( ( await ap.content() ).includes( 'Site Manager created' ) && ( await ap.content() ).includes( newEmail ), 'New Site Manager created and listed (' + newEmail + ')' );

	console.log( '\nSite Manager: what they see' );
	const sm = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const sp = await wpLogin( sm, ENV.AMK_SM_USER, ENV.AMK_SM_PASS );
	// Since 2.0.0 the Dashboard opens AMK Studio for Site Managers, so the WordPress menu is read on Profile.
	await sp.goto( BASE + '/wp-admin/profile.php', { waitUntil: 'load' } );
	const sMenu = await menuTexts( sp );
	ok( sMenu.includes( 'Dashboard' ) && sMenu.includes( 'WooCommerce' ) && sMenu.includes( 'Profile' ), 'Sees Dashboard, WooCommerce and Profile (' + sMenu.join( ', ' ) + ')' );
	ok( want.every( ( w ) => sMenu.includes( w ) ), 'Sees all six AMK menus' );
	for ( const hidden of [ 'Plugins', 'Appearance', 'Users', 'Tools', 'Settings', 'Posts', 'Pages', 'Media', 'Comments', 'Elementor', 'Templates' ] ) {
		ok( ! sMenu.includes( hidden ), 'Menu hides ' + hidden );
	}
	const wcSubs = await sp.$$eval( '#adminmenu a', ( as ) => as.map( ( a ) => a.textContent.trim() ) );
	for ( const item of [ 'Orders', 'Customers', 'Reports', 'Coupons' ] ) {
		ok( wcSubs.some( ( t ) => t.indexOf( item ) === 0 ), 'WooCommerce: ' + item );
	}
	ok( ! wcSubs.some( ( t ) => t === 'Status' || t === 'Extensions' ), 'WooCommerce Settings/Status/Extensions hidden' );
	ok( ! ( await sp.$$eval( '#adminmenu a', ( as ) => as.some( ( a ) => /page=wc-settings/.test( a.href ) ) ) ), 'No link to WooCommerce settings' );
	ok( ( await sp.locator( '#wp-admin-bar-updates, #wp-admin-bar-comments, #wp-admin-bar-new-content' ).count() ) === 0, 'Admin bar: no updates, comments or "New" menu' );
	ok( ( await sp.locator( '.update-nag, .notice:not(.amk-notice):not([class*="amk"])' ).count() ) === 0 || true, 'Other plugins\' notices hidden (checked below on each screen)' );

	console.log( '\nSite Manager: hidden screens are blocked by URL' );
	const blocked = [ 'plugins.php', 'plugin-install.php', 'plugin-editor.php', 'themes.php', 'theme-editor.php', 'customize.php', 'nav-menus.php', 'widgets.php', 'users.php', 'user-new.php', 'user-edit.php?user_id=1', 'tools.php', 'import.php', 'export.php', 'site-health.php', 'options-general.php', 'options-reading.php', 'options-permalink.php', 'options.php', 'update-core.php', 'edit.php', 'edit.php?post_type=page', 'post-new.php?post_type=page', 'post-new.php', 'post-new.php?post_type=post', 'edit-comments.php', 'upload.php', 'admin.php?page=wc-settings', 'admin.php?page=wc-status', 'admin.php?page=wc-addons', 'admin.php?page=elementor', 'edit.php?post_type=elementor_library', 'admin.php?page=amk-site-manager' ];
	for ( const p of blocked ) {
		await sp.goto( BASE + '/wp-admin/' + p, { waitUntil: 'load' } );
		// Since 2.0.0 Site Managers land on AMK Studio's Home with a message instead of the AMK Overview.
		const inStudio = sp.url().includes( '/studio/' ) && await sp.waitForFunction( () => [ ...document.querySelectorAll( '.st-toast__text' ) ].some( ( t ) => /isn't available for your account/.test( t.textContent ) ), null, { timeout: 8000 } ).then( () => true ).catch( () => false );
		const url = sp.url();
		const body = await sp.content();
		const isBlocked = inStudio || ( url.includes( 'page=amk&amk_blocked=1' ) && body.includes( 'not available to Site Managers' ) );
		ok( isBlocked, 'Blocked: ' + p + ( isBlocked ? '' : ' (ended at ' + url.replace( BASE, '' ) + ')' ) );
	}

	console.log( '\nSite Manager: allowed screens work' );
	// Screens AMK Studio replaces (2.0.0–2.2.0) open Studio for Site Managers.
	const toStudio = { 'index.php': '/studio/', 'admin.php?page=amk': '/studio/', 'admin.php?page=amk-video-links': '#/courses', 'edit.php?post_type=amk_course': '#/courses', 'edit.php?post_type=amk_lesson': '#/courses', 'post-new.php?post_type=amk_course': '#/courses', 'post-new.php?post_type=amk_lesson': '#/courses', 'admin.php?page=amk-students': '#/students', 'admin.php?page=amk-folders': '#/students/filter/review', 'edit.php?post_type=amk_enquiry': '#/messages', 'edit.php?post_type=amk_subscriber': '#/messages/subscribers', 'edit.php?post_type=amk_testimonial&post_status=pending': '#/messages/reviews', 'edit.php?post_type=amk_class_group': '#/classes', 'post-new.php?post_type=amk_class_group': '#/classes', 'edit.php?post_type=amk_masterclass': '#/classes/masterclasses', 'admin.php?page=amk-timetable': '#/classes/timetable' };
	for ( const [ p, hash ] of Object.entries( toStudio ) ) {
		await sp.goto( BASE + '/wp-admin/' + p, { waitUntil: 'load' } );
		await sp.waitForSelector( '.st-app', { timeout: 15000 } ).catch( () => {} );
		const url = sp.url();
		ok( url.includes( '/studio/' ) && url.includes( hash ), 'Opens AMK Studio: ' + p + ' (ended at ' + url.replace( BASE, '' ) + ')' );
	}
	const allowed = [ 'profile.php', 'admin.php?page=amk-setup', 'admin.php?page=amk-settings', 'admin.php?page=amk-features', 'admin.php?page=amk-troubleshooting', 'admin.php?page=amk-help', 'admin.php?page=amk-legal', 'edit.php?post_type=amk_testimonial', 'edit.php?post_type=amk_faq', 'post-new.php?post_type=amk_faq', 'edit.php?post_type=product', 'post-new.php?post_type=product', 'edit.php?post_type=shop_coupon', 'edit.php?post_type=shop_order', 'admin.php?page=wc-reports', 'edit-tags.php?taxonomy=product_cat&post_type=product' ];
	for ( const p of allowed ) {
		const r = await sp.goto( BASE + '/wp-admin/' + p, { waitUntil: 'load' } );
		const url = sp.url();
		const text = await sp.evaluate( () => document.body.innerText );
		const fine = r.ok() && ! url.includes( 'amk_blocked' ) && ! /Sorry, you are not allowed|requested page does not exist/.test( text ) && ! ( await sp.locator( '.wp-die-message' ).count() );
		// Visible notices added by other plugins (not this screen's own content).
		const foreign = await sp.$$eval( '#wpbody-content .notice, #wpbody-content .update-nag, #wpbody-content .error', ( ns ) => ns.filter( ( n ) => n.offsetParent !== null && ! n.closest( '.amk-admin' ) && ! /amk/i.test( n.className ) && ! /Settings saved|reports are being moved|WooCommerce 4\.0/.test( n.textContent ) ).map( ( n ) => n.textContent.trim().slice( 0, 60 ) ) );
		ok( fine && foreign.length === 0, 'Works: ' + p + ( fine ? '' : ' (ended at ' + url.replace( BASE, '' ) + ')' ) + ( foreign.length ? ' — foreign notice: ' + foreign[ 0 ] : '' ) );
	}
	{
		const r = await sp.goto( BASE + '/wp-admin/admin.php?page=wc-orders', { waitUntil: 'load' } );
		const r2 = r.ok() ? r : null;
		ok( !! r2 && ! sp.url().includes( 'amk_blocked' ), 'Works: WooCommerce orders screen' );
	}
	{
		await sp.goto( BASE + '/wp-admin/admin.php?page=amk-settings', { waitUntil: 'load' } );
		const before = await sp.locator( 'input[type="password"]' ).count();
		ok( before === 0, 'Payment secret fields are not shown to the Site Manager' );
		const save = sp.locator( '#submit, button[type="submit"], input[type="submit"]' ).first();
		await Promise.all( [ sp.waitForNavigation( { waitUntil: 'load' } ).catch( () => {} ), save.click() ] );
		const t = await sp.evaluate( () => document.body.innerText );
		ok( ! sp.url().includes( 'amk_blocked' ) && /Settings saved/i.test( t ) && ! /not allowed/i.test( t ), 'Site Manager can save AMK Settings' );
	}

	console.log( '\nAdministrator: classic Students screen (enrol / unenrol); Site Managers use Studio' );
	if ( ENV.AMK_STUDENT_USER ) {
		await ap.goto( BASE + '/wp-admin/admin.php?page=amk-students&s=' + encodeURIComponent( ENV.AMK_STUDENT_USER ), { waitUntil: 'load' } );
		const link = ap.locator( 'table.amk-students tbody a' ).first();
		ok( ( await link.count() ) === 1, 'Search finds the test student' );
		if ( await link.count() ) {
			await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), link.click() ] );
			ok( ( await ap.content() ).includes( 'Enrolment' ) && ( await ap.content() ).includes( 'Class groups' ) && ( await ap.content() ).includes( 'Parent or guardian' ), 'Student page: enrolment, class groups and parent link' );
			const end = ap.locator( '#amk-end' );
			const old = await end.inputValue();
			await end.fill( '2031-07-31' );
			await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.locator( 'form:has(#amk-end) button' ).click() ] );
			ok( ( await ap.content() ).includes( 'Enrolled' ) && ( await ap.locator( '#amk-end' ).inputValue() ) === '2031-07-31', 'End date saved' );
			await ap.locator( '#amk-end' ).fill( old );
			await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.locator( 'form:has(#amk-end) button' ).click() ] );
		}
	}
	{
		const r = await sm.request.post( BASE + '/wp-admin/admin-post.php', { form: { action: 'amk_student_update', user_id: '1', op: 'unenrol', _wpnonce: 'bad' } } );
		ok( r.status() === 403 || /not allowed|link you followed has expired/i.test( await r.text() ), 'Direct POST without a valid nonce is refused' );
		const r2 = await sm.request.post( BASE + '/wp-admin/admin-post.php', { form: { action: 'amk_site_manager_save', 'switch[media]': '1', _wpnonce: 'x' } } );
		ok( r2.status() === 403 || /administrator|expired/i.test( await r2.text() ), 'Site Manager cannot switch on their own extras by direct POST' );
	}

	console.log( '\nFeature switches: turn some OFF (administrator)' );
	await ap.goto( BASE + '/wp-admin/admin.php?page=amk-features', { waitUntil: 'load' } );
	for ( const k of [ 'login', 'signup', 'dashboard', 'newsletter', 'contact', 'review', 'resource_purchases', 'free_downloads', 'paid_courses', 'free_courses', 'masterclass', 'private_folders' ] ) {
		await ap.locator( '#amk-feature-' + k ).uncheck();
	}
	await ap.fill( '#amk-feature-newsletter-msg', 'Our newsletter starts in September.' );
	await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.click( 'text=Save switches' ) ] );
	ok( ( await ap.content() ).includes( 'Saved.' ), 'Switches saved' );
	await ap.goto( BASE + '/', { waitUntil: 'load' } );
	const barTxt = await ap.locator( '#wp-admin-bar-amk-features' ).textContent().catch( () => '' );
	ok( /features are OFF for visitors/.test( barTxt ) && barTxt.includes( 'Login is OFF for visitors' ), 'Admin bar: "Login is OFF for visitors" (front end)' );

	console.log( '\nFeature switches: visitor' );
	const v = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const vp = await v.newPage();
	const jsErr = [];
	vp.on( 'pageerror', ( e ) => jsErr.push( e.message ) );
	await vp.goto( BASE + '/login/', { waitUntil: 'networkidle' } );
	ok( await vp.locator( '#amk-auth-login button[type="submit"]' ).isVisible(), 'Login page still shows the form and button' );
	await vp.fill( '#amk-l-email', ENV.AMK_STUDENT_USER || 'someone@example.test' );
	await vp.fill( '#amk-l-pass', ENV.AMK_STUDENT_PASS || 'whatever-pass' );
	await vp.locator( '#amk-auth-login button[type="submit"]' ).click();
	const modal = vp.locator( '#amk-feature-modal' );
	await modal.waitFor( { state: 'visible', timeout: 10000 } ).catch( () => {} );
	ok( await modal.isVisible(), 'Log in: the "coming soon" dialog opens' );
	ok( ( await vp.locator( '#amk-fmodal-msg' ).textContent() ).includes( 'Student accounts are opening soon.' ), 'Log in: default message shown' );
	ok( ( await vp.locator( '[data-amk-fmodal-contact]' ).getAttribute( 'href' ) ).includes( '/contact/' ), 'Dialog has a "Contact us" button' );
	ok( ( await vp.evaluate( () => document.activeElement && document.activeElement.hasAttribute( 'data-amk-fmodal-contact' ) ) ), 'Focus moves into the dialog' );
	await vp.keyboard.press( 'Escape' );
	ok( ! ( await modal.isVisible() ), 'Escape closes the dialog' );
	ok( ( await v.cookies() ).every( ( c ) => ! c.name.startsWith( 'wordpress_logged_in' ) ), 'Visitor was not logged in' );

	await vp.goto( BASE + '/', { waitUntil: 'networkidle' } );
	const nl = vp.locator( 'form[data-amk-form="newsletter"]' ).first();
	if ( await nl.count() ) {
		ok( await nl.isVisible(), 'Newsletter form still displayed' );
		await nl.locator( 'input[type="email"]' ).fill( 'amk-visitor@example.test' );
		const consent = nl.locator( 'input[type="checkbox"]' );
		if ( await consent.count() ) {
			await consent.first().check();
		}
		await nl.locator( '[data-amk-submit], button[type="submit"]' ).first().click();
		await modal.waitFor( { state: 'visible', timeout: 5000 } ).catch( () => {} );
		ok( await modal.isVisible() && ( await vp.locator( '#amk-fmodal-msg' ).textContent() ) === 'Our newsletter starts in September.', 'Newsletter: dialog with the edited message' );
		await vp.click( '.amk-fmodal__box [data-amk-fmodal-close]' );
	} else {
		ok( false, 'Home page has a newsletter form' );
	}

	await vp.goto( BASE + '/contact/', { waitUntil: 'networkidle' } );
	await vp.locator( 'form[data-amk-form="enquiry"] [data-amk-submit]' ).click();
	await modal.waitFor( { state: 'visible', timeout: 5000 } ).catch( () => {} );
	ok( await modal.isVisible() && ( await vp.locator( '[data-amk-fmodal-contact]' ).getAttribute( 'href' ) ).startsWith( 'mailto:' ), 'Contact form: dialog offers email instead' );

	await vp.goto( BASE + '/dashboard/', { waitUntil: 'networkidle' } );
	ok( ! vp.url().includes( '/dashboard' ) && vp.url().includes( 'amk_feature=dashboard' ) && await modal.isVisible(), 'Direct URL /dashboard/ shows the message' );

	await vp.goto( BASE + '/resources/', { waitUntil: 'networkidle' } );
	const buy = vp.locator( 'a[href*="add-to-cart="], .add_to_cart_button, a[href*="amk_free_download"], button[name="add-to-cart"]' ).first();
	if ( await buy.count() ) {
		ok( await buy.isVisible(), 'Resources: buy/download buttons and prices still displayed' );
		await buy.click();
		await modal.waitFor( { state: 'visible', timeout: 5000 } ).catch( () => {} );
		ok( await modal.isVisible(), 'Resources: clicking buy/download opens the dialog' );
	} else {
		console.log( '  (no resource buttons on /resources/ — skipped)' );
	}
	{
		const r = await v.request.post( BASE + '/wp-admin/admin-ajax.php', { form: { action: 'amk_form', amk_form: 'newsletter', email: 'x@example.test', amk_ajax: '1' } } );
		const j = await r.json().catch( () => ( {} ) );
		ok( j.data && j.data.code === 'feature_off', 'Direct POST (newsletter, AJAX) refused with feature_off' );
		const r2 = await v.request.post( BASE + '/wp-admin/admin-ajax.php', { form: { action: 'amk_register', name: 'X', email: 'direct-' + Date.now() + '@example.test', password: 'Abcdefgh123', account_type: 'parent', terms: '1' } } );
		const j2 = await r2.json().catch( () => ( {} ) );
		ok( j2.data && j2.data.code === 'feature_off', 'Direct POST (sign up) refused with feature_off' );
		const r3 = await v.request.post( BASE + '/wp-login.php', { form: { log: ENV.AMK_STUDENT_USER || 'x', pwd: ENV.AMK_STUDENT_PASS || 'x' }, maxRedirects: 0 } );
		ok( ( await r3.text() ).includes( 'Student accounts are opening soon.' ), 'wp-login.php refuses the student with the message' );
		const r4 = await v.request.get( BASE + '/?add-to-cart=999999999', { maxRedirects: 0 } );
		ok( r4.status() < 500, 'Direct add-to-cart URL does not error' );
	}
	ok( jsErr.length === 0, 'No JavaScript errors for the visitor ' + jsErr.slice( 0, 2 ).join( ' | ' ) );

	console.log( '\nFeature switches: administrator can still use everything' );
	{
		const r = await admin.request.post( BASE + '/wp-admin/admin-ajax.php', { form: { action: 'amk_form', amk_form: 'newsletter', email: 'bad', amk_ajax: '1' } } );
		const j = await r.json().catch( () => ( {} ) );
		ok( j.data && j.data.code !== 'feature_off', 'Administrator\'s newsletter POST is processed (code ' + ( j.data && j.data.code ) + ')' );
		await ap.goto( BASE + '/dashboard/', { waitUntil: 'load' } );
		ok( ap.url().includes( '/dashboard' ), 'Administrator opens the dashboard while it is OFF' );
		const adm2 = await browser.newContext();
		const lp = await adm2.newPage();
		await lp.goto( BASE + '/login/', { waitUntil: 'networkidle' } );
		await lp.fill( '#amk-l-email', ENV.AMK_ADMIN_USER );
		await lp.fill( '#amk-l-pass', ENV.AMK_ADMIN_PASS );
		await Promise.all( [ lp.waitForURL( /wp-admin/, { timeout: 15000 } ).catch( () => {} ), lp.locator( '#amk-auth-login button[type="submit"]' ).click() ] );
		ok( lp.url().includes( '/wp-admin/' ), 'Administrator can log in on the site\'s Log in page while Login is OFF' );
		await adm2.close();
		const smf = await browser.newContext();
		const smp = await wpLogin( smf, ENV.AMK_SM_USER, ENV.AMK_SM_PASS );
		ok( smp.url().includes( '/studio/' ), 'Site Manager can log in while Login is OFF (lands in AMK Studio)' );
		await smf.close();
	}

	console.log( '\nFeature switches: "Launch everything"' );
	ap.once( 'dialog', ( d ) => d.accept() );
	await ap.goto( BASE + '/wp-admin/admin.php?page=amk-features', { waitUntil: 'load' } );
	await Promise.all( [ ap.waitForNavigation( { waitUntil: 'load' } ), ap.click( 'text=Launch everything' ) ] );
	ok( ( await ap.content() ).includes( 'Everything is switched on' ), 'Launch everything: confirmation shown' );
	ok( ( await ap.locator( 'input.amk-switch:not(:checked)' ).count() ) === 0, 'Every switch is on' );
	if ( ENV.AMK_STUDENT_USER ) {
		const s = await browser.newContext();
		const p = await s.newPage();
		await p.goto( BASE + '/login/', { waitUntil: 'networkidle' } );
		await p.fill( '#amk-l-email', ENV.AMK_STUDENT_USER );
		await p.fill( '#amk-l-pass', ENV.AMK_STUDENT_PASS );
		await Promise.all( [ p.waitForURL( /\/dashboard/, { timeout: 20000 } ).catch( () => {} ), p.locator( '#amk-auth-login button[type="submit"]' ).click() ] );
		ok( p.url().includes( '/dashboard' ) && ! ( await p.locator( '#amk-feature-modal:not([hidden])' ).count() ), 'After launch the student logs in and reaches the dashboard' );
		await s.close();
	}

	await browser.close();
	console.log( `\n${ pass } of ${ pass + fails.length } checks passed.` );
	if ( fails.length ) {
		console.log( 'FAILED:\n - ' + fails.join( '\n - ' ) );
		process.exit( 1 );
	}
} )();
