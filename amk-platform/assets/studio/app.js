/**
 * AMK Studio: the app frame (sidebar, top bar, routing by #/screen).
 */
import { html, render, useState, useEffect, useRef } from '../vendor/preact/standalone.module.js';
import { boot, get } from './api.js';
import { Icon, Overlays, toast } from './ui.js';
import { Home } from './home.js';
import { Courses } from './courses.js';
import { Students } from './students.js';
import { Classes } from './classes.js';
import { Announcements } from './announcements.js';
import { Messages } from './messages.js';
import { Resources } from './resources.js';
import { Orders } from './orders.js';
import { Website } from './website.js';
import { Settings } from './settings.js';
import { Tour, restartTour } from './tour.js';
import { HelpPanel, HelpCentre, GUIDES } from './help.js';

const route = () => {
	const h = ( window.location.hash || '' ).replace( /^#\/?/, '' );
	const parts = h.split( '/' ).filter( Boolean );
	return parts.length ? parts : [ 'home' ];
};

const Sidebar = ( { active, badges, onNavigate } ) => html`<div class="st-side__inner">
	<a href="#/home" class="st-brand" onClick=${ onNavigate }>
		<span class="st-brand__mark st-serif" aria-hidden="true">A</span>
		<span class="st-brand__text"><span class="st-serif">AMK Studio</span><span>Manage your website</span></span>
	</a>
	<nav aria-label="Studio">
		<ul class="st-nav">
			${ boot.nav.map( ( n ) => html`<li><a href=${ '#/' + n.key } class=${ 'st-nav__a' + ( active === n.key ? ' is-on' : '' ) } aria-current=${ active === n.key ? 'page' : null } onClick=${ onNavigate }>
				<${ Icon } name=${ n.key } />
				<span class="st-nav__label">${ n.label }</span>
				${ badges[ n.key ] ? html`<span class="st-badge"><span class="st-sr">, </span>${ badges[ n.key ] }<span class="st-sr"> need${ 1 === badges[ n.key ] ? 's' : '' } action</span></span>` : null }
			</a></li>` ) }
		</ul>
	</nav>
	<div class="st-side__foot">
		<div class="st-needhelp">
			<strong>Need help?</strong>
			<span>Step-by-step guides for every task.</span>
			<a href="#/help" onClick=${ onNavigate }>Open guides →</a>
		</div>
		<a class="st-side__link" href=${ boot.site.url } target="_blank" rel="noopener"><${ Icon } name="external" size=${ 18 } /> View website</a>
		${ boot.wpAdmin && html`<a class="st-side__link" href=${ boot.wpAdmin }><${ Icon } name="settings" size=${ 18 } /> Open WordPress admin</a>` }
		<a class="st-side__link" href=${ boot.logout }><${ Icon } name="back" size=${ 18 } /> Log out</a>
	</div>
</div>`;

const Soon = ( { item } ) => html`<div class="st-page">
	<header class="st-pagehead"><div><h1 class="st-serif st-h1">${ item.label }</h1></div></header>
	<section class="st-card st-soon">
		<h2 class="st-h2">Coming to Studio soon</h2>
		<p>This part of Studio is being built. Until it's ready, you can do the same jobs in the classic screens, where everything works as before.</p>
		${ item.classic ? html`<a class="st-btn st-btn--navy" href=${ item.classic }>Open the classic screen <${ Icon } name="external" size=${ 16 } /></a>` : html`<p class="st-muted">There is no classic screen for this yet.</p>` }
	</section>
</div>`;

const App = () => {
	const [ parts, setParts ] = useState( route() );
	const [ badges, setBadges ] = useState( {} );
	const [ help, setHelp ] = useState( '' );
	const [ menu, setMenu ] = useState( false );
	const [ tour, setTour ] = useState( ! boot.user.tourDone );
	const [ , setUserRev ] = useState( 0 );
	useEffect( () => {
		const again = () => {
			setHelp( '' );
			setMenu( false );
			setTour( true );
		};
		const user = () => setUserRev( ( n ) => n + 1 );
		window.addEventListener( 'amk-studio-tour', again );
		window.addEventListener( 'amk-studio-user', user );
		return () => {
			window.removeEventListener( 'amk-studio-tour', again );
			window.removeEventListener( 'amk-studio-user', user );
		};
	}, [] );
	const mainRef = useRef();
	useEffect( () => {
		const on = () => {
			const p = route();
			setParts( p );
			setMenu( false );
			if ( mainRef.current && ! [ 'courses', 'students', 'classes', 'messages', 'orders', 'website', 'settings' ].includes( p[ 0 ] ) ) {
				mainRef.current.scrollTop = 0;
			}
		};
		window.addEventListener( 'hashchange', on );
		return () => window.removeEventListener( 'hashchange', on );
	}, [] );
	useEffect( () => {
		// Sidebar numbers on any first screen (Home refreshes them too).
		get( 'badges' ).then( setBadges ).catch( () => {} );
	}, [] );
	useEffect( () => {
		if ( 'blocked' === parts[ 0 ] ) {
			window.location.replace( '#/home' );
			toast( 'That screen isn\'t available for your account. Studio has everything you need for your jobs.', { tone: 'info', seconds: 8 } );
		}
	}, [ parts[ 0 ] ] );
	const key = parts[ 0 ];
	const item = boot.nav.find( ( n ) => n.key === key );
	let screen;
	let guide = 'help';
	if ( 'home' === key || 'blocked' === key ) {
		screen = html`<${ Home } badges=${ badges } onBadges=${ setBadges } />`;
		guide = 'home';
	} else if ( 'courses' === key && item ) {
		screen = html`<${ Courses } parts=${ parts.slice( 1 ) } onBadges=${ setBadges } />`;
		guide = 'new' === parts[ 1 ] ? 'wizard' : 'courses';
	} else if ( 'students' === key && item ) {
		screen = html`<${ Students } parts=${ parts.slice( 1 ) } onBadges=${ setBadges } />`;
		guide = { new: 'addstudent', import: 'import', parents: 'parents' }[ parts[ 1 ] ] || 'students';
	} else if ( 'classes' === key && item ) {
		screen = html`<${ Classes } parts=${ parts.slice( 1 ) } onBadges=${ setBadges } />`;
		guide = { register: 'register', masterclasses: 'masterclasses', term: 'term' }[ parts[ 1 ] ] || 'classes';
	} else if ( 'announcements' === key && item ) {
		screen = html`<${ Announcements } parts=${ parts.slice( 1 ) } />`;
		guide = 'announcements';
	} else if ( 'messages' === key && item ) {
		screen = html`<${ Messages } parts=${ parts.slice( 1 ) } onBadges=${ setBadges } />`;
		guide = 'messages';
	} else if ( 'resources' === key && item ) {
		screen = html`<${ Resources } parts=${ parts.slice( 1 ) } />`;
		guide = 'new' === parts[ 1 ] ? 'resourcewizard' : 'resources';
	} else if ( 'orders' === key && item ) {
		screen = html`<${ Orders } parts=${ parts.slice( 1 ) } />`;
		guide = { subscriptions: 'subscriptions', plans: 'plans', coupons: 'coupons', payments: 'payments' }[ parts[ 1 ] ] || ( /^\d+$/.test( parts[ 1 ] || '' ) ? 'refund' : 'orders' );
	} else if ( 'website' === key && item ) {
		screen = html`<${ Website } parts=${ parts.slice( 1 ) } />`;
		guide = { topbar: 'topbar', home: 'webhome', about: 'about', contact: 'contact', faqs: 'faqs', legal: 'legal', photos: 'photos' }[ parts[ 1 ] ] || 'website';
	} else if ( 'settings' === key && item ) {
		screen = html`<${ Settings } parts=${ parts.slice( 1 ) } />`;
		guide = { features: 'features', video: 'video', email: 'email', users: 'users', payments: 'settings', learning: 'learning', profile: 'settings' }[ parts[ 1 ] ] || 'settings';
	} else if ( 'help' === key ) {
		screen = html`<${ HelpCentre } onHelp=${ setHelp } onTour=${ () => restartTour().catch( () => setTour( true ) ) } />`;
	} else if ( item ) {
		screen = html`<${ Soon } item=${ item } />`;
		guide = 'soon';
	} else {
		screen = html`<div class="st-page"><h1 class="st-serif st-h1">Not found</h1><p>That part of Studio doesn't exist, or your account can't open it.</p><a class="st-btn st-btn--navy" href="#/home">Go to Home</a></div>`;
	}
	useEffect( () => {
		const label = item ? item.label : 'help' === key ? 'Help centre' : 'Home';
		document.title = label + ' · AMK Studio';
	}, [ key ] );
	const active = 'blocked' === key ? 'home' : key;
	return html`<div class=${ 'st-app' + ( menu ? ' menu-open' : '' ) }>
		<aside class="st-side" id="st-side" aria-label="Studio menu">
			<${ Sidebar } active=${ active } badges=${ badges } onNavigate=${ () => setMenu( false ) } />
		</aside>
		${ menu && html`<div class="st-drawer-bg" onClick=${ () => setMenu( false ) }></div>` }
		<div class="st-body">
			<header class="st-top">
				<button type="button" class="st-iconbtn st-top__menu" aria-controls="st-side" aria-expanded=${ menu ? 'true' : 'false' } onClick=${ () => setMenu( ! menu ) } aria-label="Menu"><${ Icon } name="menu" /></button>
				<span class="st-top__title st-serif">${ item ? item.label : 'help' === key ? 'Help' : 'AMK Studio' }</span>
				<span class="st-top__spacer"></span>
				<button type="button" class="st-help-btn" onClick=${ () => setHelp( guide ) } aria-label=${ 'How to: ' + ( GUIDES[ guide ] || GUIDES.help ).title }>?</button>
				<span class="st-avatar" aria-hidden="true">${ boot.user.photo ? html`<img src=${ boot.user.photo } alt="" />` : boot.user.initials }</span>
			</header>
			<main id="st-main" class="st-main" ref=${ mainRef } tabIndex="-1">${ screen }</main>
		</div>
		${ help && html`<${ HelpPanel } screen=${ help } onClose=${ () => setHelp( '' ) } />` }
		${ tour && 'blocked' !== key && html`<${ Tour } onDone=${ () => setTour( false ) } />` }
		<${ Overlays } />
	</div>`;
};

const root = document.getElementById( 'amk-studio' );
root.textContent = '';
render( html`<${ App } />`, root );
