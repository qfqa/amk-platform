/**
 * AMK Studio: Website content (top bar, Home, About, contact, social links, AQA badge,
 * FAQs, legal pages and photos). Each form saves when you press its Save button.
 */
import { html, useState, useEffect } from '../vendor/preact/standalone.module.js';
import { get, post, del, upload } from './api.js';
import { Icon, Spinner, toast, toastError, confirmBox, TextInput, TextArea, Select, Toggle, Tabs, go } from './ui.js';

const TABS = [
	{ key: 'overview', label: 'Overview' },
	{ key: 'topbar', label: 'Top bar' },
	{ key: 'home', label: 'Home' },
	{ key: 'about', label: 'About' },
	{ key: 'contact', label: 'Contact & social' },
	{ key: 'faqs', label: 'FAQs' },
	{ key: 'legal', label: 'Legal pages' },
	{ key: 'photos', label: 'Photos' },
];

const Pill = ( { tone, children } ) => html`<span class=${ 'st-pill st-pill--' + ( tone || 'grey' ) }>${ children }</span>`;
const Failed = ( { text, onRetry } ) => html`<section class="st-card"><p class="st-error">${ text }</p><button type="button" class="st-btn st-btn--navy" onClick=${ onRetry }>Try again</button></section>`;
const Preview = ( { url, label = 'Preview' } ) => ( url ? html`<a class="st-btn st-btn--ghost" href=${ url } target="_blank" rel="noopener">${ label } <${ Icon } name="external" size=${ 16 } /><span class="st-sr"> (opens in a new tab)</span></a>` : null );
const BRACKETS = /\[[^\]]{1,200}\]/;
const URLISH = /^(https?:\/\/)?[^\s/]+\.[^\s]{2,}/i;

/**
 * A form with its own Save button: f (values), err (by field), save() posts to `path`.
 */
const useForm = ( start, path, check, onSaved, done = 'Saved.' ) => {
	const [ f, setF ] = useState( start );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( k, v ) => {
		const n = { ...f, [ k ]: v };
		setF( n );
		setErr( ( e ) => {
			const out = { ...e, [ k ]: ( check( n )[ k ] || '' ) };
			Object.keys( out ).forEach( ( key ) => 0 === key.indexOf( k + '.' ) && delete out[ key ] );
			return out;
		} );
	};
	const save = async ( e ) => {
		if ( e ) {
			e.preventDefault();
		}
		const bad = check( f );
		setErr( bad );
		if ( Object.keys( bad ).length ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		try {
			const r = await post( path, f );
			onSaved( r );
			toast( done );
		} catch ( er ) {
			if ( er.field ) {
				setErr( { [ er.field ]: er.message } );
			}
			toastError( er );
		}
		setBusy( false );
	};
	return { f, set, err, busy, save, setF };
};

const Foot = ( { busy, preview, label = 'Save' } ) => html`<div class="st-formfoot">
	<${ Preview } url=${ preview } />
	<span class="st-grow"></span>
	<button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : label }</button>
</div>`;

const Notes = ( { part } ) => html`${ ! part.onPage && html`<p class="st-warn st-small">This section is not on the page at the moment (it may have been removed in Elementor), so these texts are not shown on the website.</p>` }
	${ part.onPage && ! part.studioOn && html`<p class="st-warn st-small">An administrator has switched "Use the text from AMK Studio" off for this section in Elementor, so these changes will not show until it is switched on again.</p>` }`;

/* ---------------------------------------------------------------------
 * Overview
 * ------------------------------------------------------------------- */

const SECTIONS = [
	[ 'topbar', 'Top bar', 'The announcement strip at the very top of every page.', 'Edit the top bar' ],
	[ 'home', 'Home', 'The big heading, text, buttons and key numbers at the top of the Home page.', 'Edit the Home page' ],
	[ 'about', 'About', 'Your introduction, story, years teaching and qualifications.', 'Edit the About page' ],
	[ 'contact', 'Contact & social', 'Phone, email, reply time, booking link, social links and the AQA badge.', 'Edit contact details' ],
	[ 'faqs', 'FAQs', 'Questions and answers on the Home and Contact pages.', 'Edit the FAQs' ],
	[ 'legal', 'Legal pages', 'Terms & Conditions, Privacy Policy and Cookie Policy.', 'Edit the legal pages' ],
	[ 'photos', 'Photos', 'The main photos on the Home and About pages.', 'Change photos' ],
];

const Overview = ( { data } ) => html`<div class="st-stack">
	${ data.placeholders.length > 0 && html`<section class="st-card st-stack st-todo" aria-label="Still to fill in">
		<h2 class="st-h2">Still to fill in</h2>
		<p class="st-muted st-small">These parts of the website still show example text in [square brackets]. Visitors never see the bracketed text, so the part stays hidden until you replace it.</p>
		<ul class="st-todo__list">${ data.placeholders.map( ( p ) => html`<li><span>${ p.label }</span><a class="st-btn st-btn--ghost st-btn--sm" href=${ '#/website/' + p.section }>Fill in</a></li>` ) }</ul>
	</section>` }
	${ ! data.elementor && html`<p class="st-warn">Elementor is not active, so the Home and About texts are not shown on the website at the moment. The top bar, contact details, FAQs and legal pages still work.</p>` }
	<ul class="st-grid-cards st-wsections">
		${ SECTIONS.map( ( [ k, t, d, act ] ) => html`<li class="st-card st-stack">
			<h2 class="st-h2">${ t }</h2>
			<p class="st-muted">${ d }</p>
			<p><a class="st-btn st-btn--navy" href=${ '#/website/' + k }>${ act }</a></p>
		</li>` ) }
	</ul>
</div>`;

/* ---------------------------------------------------------------------
 * Top bar
 * ------------------------------------------------------------------- */

const topbarCheck = ( f ) => {
	const e = {};
	if ( f.on && ! f.text.trim() ) {
		e.text = 'Write the announcement, or switch the bar off.';
	}
	if ( 'custom' === f.pick && f.custom.trim() && ! URLISH.test( f.custom.trim() ) ) {
		e.link = 'This doesn\'t look like a web address. Copy it from your browser\'s address bar.';
	}
	return e;
};

const TopBar = ( { data, onSaved } ) => {
	const t = data.topbar;
	const known = t.links.some( ( l ) => l.value === t.link );
	const start = { on: t.on, label: t.label, text: t.text, pick: '' === t.link ? '' : known ? t.link : 'custom', custom: known ? '' : t.link };
	const [ f, setF ] = useState( start );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( k, v ) => {
		const n = { ...f, [ k ]: v };
		setF( n );
		setErr( topbarCheck( n ) );
	};
	const save = async ( e ) => {
		e.preventDefault();
		const bad = topbarCheck( f );
		setErr( bad );
		if ( Object.keys( bad ).length ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		try {
			onSaved( await post( 'site/topbar', { on: f.on, label: f.label, text: f.text, link: 'custom' === f.pick ? f.custom : f.pick } ) );
			toast( f.on ? 'Saved. The top bar shows on every page.' : 'Saved. The top bar is hidden.' );
		} catch ( er ) {
			setErr( er.field ? { [ er.field ]: er.message } : {} );
			toastError( er );
		}
		setBusy( false );
	};
	const options = { '': 'No link' };
	t.links.forEach( ( l ) => {
		options[ l.value ] = l.label;
	} );
	options.custom = 'Another web address…';
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="Top bar">
		<h2 class="st-h2">Top bar</h2>
		<div class="st-topbar-demo" aria-hidden="true"><strong>${ f.label }</strong> ${ f.text || 'Your announcement' }${ f.pick ? ' →' : '' }</div>
		<${ Toggle } label="Show the announcement bar" checked=${ f.on } onChange=${ ( v ) => set( 'on', v ) } />
		<div class="st-two">
			<${ TextInput } label="Small label" optional=${ true } value=${ f.label } onInput=${ ( v ) => set( 'label', v ) } max=${ 20 } hint='Shown in gold before the text, e.g. "New:".' />
			<${ Select } label="When people click it, open" value=${ f.pick } onChange=${ ( v ) => set( 'pick', v ) } options=${ options } />
		</div>
		${ 'custom' === f.pick && html`<${ TextInput } label="Web address" value=${ f.custom } onInput=${ ( v ) => set( 'custom', v ) } error=${ err.link } placeholder="https://" inputMode="url" />` }
		<${ TextInput } label="Announcement" value=${ f.text } onInput=${ ( v ) => set( 'text', v ) } error=${ err.text } max=${ 120 } hint="One short sentence, e.g. Spring Term 2027 masterclasses: places now open." />
		<${ Foot } busy=${ busy } preview=${ data.preview.home } />
	</form>`;
};

/* ---------------------------------------------------------------------
 * Home
 * ------------------------------------------------------------------- */

const homeCheck = ( f ) => {
	const e = {};
	if ( ! f.title.trim() ) {
		e.title = 'Write the big heading.';
	}
	if ( ! f.btn1.trim() ) {
		e.btn1 = 'Write the text of the main button.';
	}
	f.stats.forEach( ( s, i ) => {
		if ( ! s.value.trim() && s.label.trim() ) {
			e[ 'stats.' + i + '.value' ] = 'Type the big text (e.g. 8–10), or remove this number.';
		} else if ( s.value.length > 12 ) {
			e[ 'stats.' + i + '.value' ] = 'Keep the big text short: 12 characters at most.';
		}
	} );
	return e;
};

const Home = ( { data, onSaved } ) => {
	const h = data.home;
	const { f, set, err, busy, save } = useForm( { title: h.title, text: h.text, btn1: h.btn1, btn2: h.btn2, stats: h.stats.map( ( s ) => ( { ...s } ) ) }, 'site/home', homeCheck, onSaved, 'Saved. Preview the Home page to see it.' );
	const setStat = ( i, k, v ) => set( 'stats', f.stats.map( ( s, j ) => ( j === i ? { ...s, [ k ]: v } : s ) ) );
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="Home page">
		<h2 class="st-h2">Top of the Home page</h2>
		<${ Notes } part=${ h } />
		<${ TextArea } label="Big heading" value=${ f.title } onInput=${ ( v ) => set( 'title', v ) } error=${ err.title } rows=${ 2 } max=${ 160 } hint="Put *stars* around words to show them in gold, e.g. taught by someone who *marks the exam.*" />
		<${ TextArea } label="Text under the heading" optional=${ true } value=${ f.text } onInput=${ ( v ) => set( 'text', v ) } error=${ err.text } rows=${ 3 } max=${ 500 } />
		<div class="st-two">
			<${ TextInput } label="Main button" value=${ f.btn1 } onInput=${ ( v ) => set( 'btn1', v ) } error=${ err.btn1 } max=${ 50 } hint="Opens your booking link or the contact form." />
			<${ TextInput } label="Second button" optional=${ true } value=${ f.btn2 } onInput=${ ( v ) => set( 'btn2', v ) } error=${ err.btn2 } max=${ 50 } hint="Opens the Classes page. Leave empty to hide it." />
		</div>
		<fieldset class="st-fieldset st-fieldset--box">
			<legend class="st-field__label">Key numbers under the buttons</legend>
			<p class="st-muted st-small">Real facts only, e.g. "8–10 · students per group". Up to 4.</p>
			<ul class="st-rows">${ f.stats.map( ( s, i ) => html`<li class="st-row3">
				<${ TextInput } label=${ 'Big text ' + ( i + 1 ) } value=${ s.value } onInput=${ ( v ) => setStat( i, 'value', v ) } error=${ err[ 'stats.' + i + '.value' ] } max=${ 12 } />
				<${ TextInput } label=${ 'Small text ' + ( i + 1 ) } value=${ s.label } onInput=${ ( v ) => setStat( i, 'label', v ) } error=${ err[ 'stats.' + i + '.label' ] } max=${ 40 } />
				<button type="button" class="st-btn st-btn--ghost st-btn--sm st-row3__x" onClick=${ () => set( 'stats', f.stats.filter( ( x, j ) => j !== i ) ) }>Remove<span class="st-sr"> number ${ i + 1 }</span></button>
			</li>` ) }</ul>
			${ f.stats.length < 4 && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => set( 'stats', [ ...f.stats, { value: '', label: '' } ] ) }>+ Add a number</button>` }
		</fieldset>
		<p class="st-muted st-small">The main photo is in the Photos tab, and the AQA badge in Contact & social.</p>
		<${ Foot } busy=${ busy } preview=${ data.preview.home } />
	</form>`;
};

/* ---------------------------------------------------------------------
 * About
 * ------------------------------------------------------------------- */

const aboutCheck = ( f ) => {
	const e = {};
	if ( ! f.title.trim() ) {
		e.title = 'Write the heading.';
	}
	if ( '' !== String( f.years ).trim() && ( ! /^\d{1,2}$/.test( String( f.years ).trim() ) || Number( f.years ) < 1 ) ) {
		e.years = 'Type a whole number of years (e.g. 12), or leave it empty to hide it.';
	}
	f.quals.forEach( ( q, i ) => {
		if ( ! q.short.trim() && q.what.trim() ) {
			e[ 'quals.' + i + '.short' ] = 'Type the short name (e.g. PGCE), or remove this qualification.';
		} else if ( BRACKETS.test( q.short + ' ' + q.what ) ) {
			e[ 'quals.' + i + '.short' ] = 'Replace the [example text] with your real qualification.';
		}
	} );
	return e;
};

const About = ( { data, onSaved } ) => {
	const a = data.about;
	const { f, set, err, busy, save } = useForm( { title: a.title, text: a.text, homeIntro: a.homeIntro, storyTitle: a.storyTitle, paras: [ ...a.paras ], years: a.years, quals: a.quals.map( ( q ) => ( { ...q } ) ) }, 'site/about', aboutCheck, onSaved, 'Saved. Preview the About page to see it.' );
	const setPara = ( i, v ) => set( 'paras', f.paras.map( ( p, j ) => ( j === i ? v : p ) ) );
	const setQual = ( i, k, v ) => set( 'quals', f.quals.map( ( q, j ) => ( j === i ? { ...q, [ k ]: v } : q ) ) );
	const bracketHint = ( v, hint ) => ( BRACKETS.test( v ) ? '⚠ Still example text: replace the words in [square brackets]. Until then this is hidden from visitors.' : hint );
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="About page">
		<h2 class="st-h2">About page</h2>
		<${ Notes } part=${ a } />
		<${ TextArea } label="Heading" value=${ f.title } onInput=${ ( v ) => set( 'title', v ) } error=${ err.title } rows=${ 2 } max=${ 160 } hint="{tutor} shows your first name. Put *stars* around words to show them in gold." />
		<${ TextArea } label="Introduction under the heading" optional=${ true } value=${ f.text } onInput=${ ( v ) => set( 'text', v ) } error=${ err.text } hint=${ bracketHint( f.text ) } rows=${ 3 } max=${ 600 } />
		<${ TextArea } label='Short introduction on the Home page ("Meet your tutor")' optional=${ true } value=${ f.homeIntro } onInput=${ ( v ) => set( 'homeIntro', v ) } error=${ err.homeIntro } hint=${ bracketHint( f.homeIntro ) } rows=${ 3 } max=${ 400 } />
		<fieldset class="st-fieldset st-fieldset--box">
			<legend class="st-field__label">Your story</legend>
			<${ TextInput } label="Story heading" optional=${ true } value=${ f.storyTitle } onInput=${ ( v ) => set( 'storyTitle', v ) } error=${ err.storyTitle } max=${ 120 } />
			<ol class="st-rows">${ f.paras.map( ( p, i ) => html`<li class="st-stack">
				<${ TextArea } label=${ 'Paragraph ' + ( i + 1 ) } value=${ p } onInput=${ ( v ) => setPara( i, v ) } error=${ err[ 'paras.' + i ] } hint=${ bracketHint( p ) } rows=${ 4 } max=${ 1500 } />
				<div class="st-formfoot"><button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => set( 'paras', f.paras.filter( ( x, j ) => j !== i ) ) }>Remove paragraph ${ i + 1 }</button></div>
			</li>` ) }</ol>
			${ f.paras.length < 8 && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => set( 'paras', [ ...f.paras, '' ] ) }>+ Add a paragraph</button>` }
		</fieldset>
		<fieldset class="st-fieldset st-fieldset--box">
			<legend class="st-field__label">Facts about you</legend>
			<p class="st-muted st-small">Shown as cards on the About page. A card only appears when it is filled in.</p>
			<div class="st-two">
				<${ TextInput } label="Years teaching" optional=${ true } inputMode="numeric" value=${ f.years } onInput=${ ( v ) => set( 'years', v ) } error=${ err.years } max=${ 2 } hint='Shown as "12+ years" on the About page and the Home page.' />
			</div>
			<ul class="st-rows">${ f.quals.map( ( q, i ) => html`<li class="st-row3">
				<${ TextInput } label=${ 'Qualification ' + ( i + 1 ) } value=${ q.short } onInput=${ ( v ) => setQual( i, 'short', v ) } error=${ err[ 'quals.' + i + '.short' ] } max=${ 16 } placeholder="e.g. PGCE" />
				<${ TextInput } label="What it is" optional=${ true } value=${ q.what } onInput=${ ( v ) => setQual( i, 'what', v ) } error=${ err[ 'quals.' + i + '.what' ] } max=${ 60 } placeholder="e.g. Qualified teacher" />
				<button type="button" class="st-btn st-btn--ghost st-btn--sm st-row3__x" onClick=${ () => set( 'quals', f.quals.filter( ( x, j ) => j !== i ) ) }>Remove<span class="st-sr"> qualification ${ i + 1 }</span></button>
			</li>` ) }</ul>
			${ f.quals.length < 3 && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => set( 'quals', [ ...f.quals, { short: '', what: '' } ] ) }>+ Add a qualification</button>` }
			${ a.otherCards.length > 0 && html`<p class="st-muted st-small">Also on the page: ${ a.otherCards.join( '; ' ) }.</p>` }
		</fieldset>
		<p class="st-muted st-small">Your photo is in the Photos tab.</p>
		<${ Foot } busy=${ busy } preview=${ data.preview.about } />
	</form>`;
};

/* ---------------------------------------------------------------------
 * Contact & social, AQA badge
 * ------------------------------------------------------------------- */

const contactCheck = ( f ) => {
	const e = {};
	if ( f.phone.trim() && ! /^[0-9 +()-]{7,30}$/.test( f.phone.trim() ) ) {
		e.phone = 'Type the phone number with digits and spaces only, e.g. 07123 456789.';
	}
	if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( f.email.trim() ) ) {
		e.email = 'Type the email address people should write to, e.g. name@gmail.com.';
	}
	if ( f.booking.trim() && ! URLISH.test( f.booking.trim() ) ) {
		e.booking = 'This doesn\'t look like a web address. Copy it from your browser\'s address bar.';
	}
	if ( ! f.cta.trim() ) {
		e.cta = 'Write the text of the booking button.';
	}
	return e;
};

const Contact = ( { data, onSaved } ) => {
	const c = data.contact;
	const { f, set, err, busy, save } = useForm( { ...c }, 'site/contact', contactCheck, onSaved, 'Contact details saved.' );
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="Contact details">
		<h2 class="st-h2">Contact details</h2>
		<p class="st-muted st-small">Shown on the Contact page, in the footer and on the buttons that call or email you.</p>
		<div class="st-two">
			<${ TextInput } label="Phone" optional=${ true } type="tel" value=${ f.phone } onInput=${ ( v ) => set( 'phone', v ) } error=${ err.phone } max=${ 30 } />
			<${ TextInput } label="Email" type="email" value=${ f.email } onInput=${ ( v ) => set( 'email', v ) } error=${ err.email } hint=${ /@gmail\.co\.uk$/i.test( f.email ) ? 'Please check: Gmail addresses normally end in @gmail.com.' : '' } />
		</div>
		<${ TextInput } label="How quickly you reply" optional=${ true } value=${ f.replyTime } onInput=${ ( v ) => set( 'replyTime', v ) } error=${ err.replyTime } max=${ 80 } placeholder="Usually within one working day" />
		<${ TextInput } label="Booking link (Calendly or Microsoft Bookings)" optional=${ true } value=${ f.booking } onInput=${ ( v ) => set( 'booking', v ) } error=${ err.booking } inputMode="url" placeholder="https://" hint='Leave empty: the "Book a discovery call" buttons open the contact form instead.' />
		<${ TextInput } label="Booking button text" value=${ f.cta } onInput=${ ( v ) => set( 'cta', v ) } error=${ err.cta } max=${ 60 } />
		<${ Foot } busy=${ busy } preview=${ data.preview.contact } />
	</form>`;
};

const socialCheck = ( f ) => {
	const e = {};
	[ [ 'instagram', 'instagram.com', 'Instagram' ], [ 'facebook', 'facebook.com', 'Facebook' ], [ 'linkedin', 'linkedin.com', 'LinkedIn' ] ].forEach( ( [ k, host, name ] ) => {
		const v = f[ k ].trim();
		if ( v && ! URLISH.test( v ) ) {
			e[ k ] = 'This doesn\'t look like a web address. Copy it from your browser\'s address bar.';
		} else if ( v && -1 === v.toLowerCase().indexOf( host ) ) {
			e[ k ] = 'This isn\'t a ' + name + ' link. Open your page there and copy the address.';
		}
	} );
	return e;
};

const Social = ( { data, onSaved } ) => {
	const { f, set, err, busy, save } = useForm( { ...data.social }, 'site/social', socialCheck, onSaved, 'Social links saved.' );
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="Social links">
		<h2 class="st-h2">Social links</h2>
		<p class="st-muted st-small">The icons in the footer. An icon without a link is hidden.</p>
		<${ TextInput } label="Instagram" optional=${ true } value=${ f.instagram } onInput=${ ( v ) => set( 'instagram', v ) } error=${ err.instagram } inputMode="url" placeholder="https://www.instagram.com/…" />
		<${ TextInput } label="Facebook" optional=${ true } value=${ f.facebook } onInput=${ ( v ) => set( 'facebook', v ) } error=${ err.facebook } inputMode="url" placeholder="https://www.facebook.com/…" />
		<${ TextInput } label="LinkedIn" optional=${ true } value=${ f.linkedin } onInput=${ ( v ) => set( 'linkedin', v ) } error=${ err.linkedin } inputMode="url" placeholder="https://www.linkedin.com/in/…" />
		<${ Foot } busy=${ busy } preview=${ data.preview.home } />
	</form>`;
};

const aqaCheck = ( f ) => {
	const e = {};
	if ( f.on && ! f.badge.trim() ) {
		e.badge = 'Write the badge text, or hide the badge.';
	}
	if ( f.on && ! f.cardTitle.trim() ) {
		e.cardTitle = 'Write the card title, or hide the badge.';
	}
	return e;
};

const Aqa = ( { data, onSaved } ) => {
	const { f, set, err, busy, save } = useForm( { ...data.aqa }, 'site/aqa', aqaCheck, onSaved, 'AQA badge saved.' );
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="AQA badge">
		<h2 class="st-h2">AQA badge</h2>
		<p class="st-muted st-small">The small badge above the Home page heading and the "AQA Examiner" card on the photo.</p>
		<${ Toggle } label="Show the AQA badge" checked=${ f.on } onChange=${ ( v ) => set( 'on', v ) } />
		${ f.on && html`<div class="st-stack">
			<div class="st-two">
				<${ TextInput } label="Small tag" optional=${ true } value=${ f.tag } onInput=${ ( v ) => set( 'tag', v ) } error=${ err.tag } max=${ 10 } />
				<${ TextInput } label="Badge text" value=${ f.badge } onInput=${ ( v ) => set( 'badge', v ) } error=${ err.badge } max=${ 80 } />
			</div>
			<div class="st-two">
				<${ TextInput } label="Card title" value=${ f.cardTitle } onInput=${ ( v ) => set( 'cardTitle', v ) } error=${ err.cardTitle } max=${ 40 } />
				<${ TextInput } label="Card text" optional=${ true } value=${ f.cardText } onInput=${ ( v ) => set( 'cardText', v ) } error=${ err.cardText } max=${ 60 } />
			</div>
		</div>` }
		<${ Foot } busy=${ busy } preview=${ data.preview.home } />
	</form>`;
};

/* ---------------------------------------------------------------------
 * Photos
 * ------------------------------------------------------------------- */

const PhotoCard = ( { p, onSaved } ) => {
	const [ alt, setAlt ] = useState( p.alt );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	const send = async ( file ) => {
		if ( ! file ) {
			return;
		}
		if ( ! /\.(jpe?g|png)$/i.test( file.name ) ) {
			setErr( 'Choose a JPG or PNG picture.' );
			return;
		}
		if ( file.size > 10 * 1024 * 1024 ) {
			setErr( 'This picture is larger than 10 MB. Choose a smaller one.' );
			return;
		}
		setErr( '' );
		const fd = new FormData();
		fd.append( 'image', file );
		if ( p.hasAlt ) {
			fd.append( 'alt', alt );
		}
		setBusy( true );
		try {
			onSaved( await upload( 'site/photos/' + p.key, fd ) );
			toast( 'Photo replaced. WordPress made the smaller sizes for phones by itself.' );
		} catch ( er ) {
			setErr( er.message );
			toastError( er );
		}
		setBusy( false );
	};
	const saveAlt = async () => {
		setBusy( true );
		try {
			const fd = new FormData();
			fd.append( 'alt', alt );
			onSaved( await upload( 'site/photos/' + p.key, fd ) );
			toast( 'Description saved.' );
		} catch ( er ) {
			toastError( er );
		}
		setBusy( false );
	};
	const reset = async () => {
		const yes = await confirmBox( { title: 'Use the original photo?', text: 'The photo chosen when the page was built comes back. The photo you uploaded stays in the media library.', yes: 'Use the original photo' } );
		if ( ! yes ) {
			return;
		}
		try {
			onSaved( await del( 'site/photos/' + p.key ) );
			toast( 'The original photo is back.' );
		} catch ( er ) {
			toastError( er );
		}
	};
	return html`<li class="st-card st-photo">
		<div class="st-photo__img">${ p.url ? html`<img src=${ p.url } alt="" loading="lazy" />` : html`<span class="st-muted">No photo</span>` }</div>
		<div class="st-stack st-photo__body">
			<h3 class="st-h3">${ p.label }</h3>
			${ ! p.onPage && html`<p class="st-warn st-small">This photo is not on the page at the moment.</p>` }
			<label class=${ 'st-btn st-btn--navy st-filebtn' + ( busy ? ' is-busy' : '' ) }>
				<input type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="st-sr" disabled=${ busy } onChange=${ ( e ) => send( e.currentTarget.files[ 0 ] ) } />
				${ busy ? 'Uploading…' : 'Replace photo' }
			</label>
			<span class="st-field__hint">JPG or PNG, up to 10 MB. Large photos are made smaller by themselves.</span>
			${ err && html`<span class="st-field__error" role="alert">${ err }</span>` }
			${ p.hasAlt && html`<div class="st-stack">
				<${ TextInput } label="Description for screen readers" value=${ alt } onInput=${ setAlt } max=${ 150 } hint="What the photo shows, e.g. The tutor teaching a live online lesson." />
				${ alt !== p.alt && html`<div><button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy } onClick=${ saveAlt }>Save description</button></div>` }
			</div>` }
			<div class="st-formfoot">
				${ p.changed && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ reset }>Use the original photo</button>` }
				<span class="st-grow"></span>
				<${ Preview } url=${ p.preview } />
			</div>
		</div>
	</li>`;
};

const Photos = ( { data, onSaved } ) => html`<div class="st-stack">
	<p class="st-muted">Replace the main photos of the Home and About pages. Use bright, sharp photos in landscape (wider than tall).</p>
	<ul class="st-photos">${ data.photos.map( ( p ) => html`<${ PhotoCard } key=${ p.key + '|' + p.url } p=${ p } onSaved=${ onSaved } />` ) }</ul>
</div>`;

/* ---------------------------------------------------------------------
 * FAQs
 * ------------------------------------------------------------------- */

const faqCheck = ( f ) => {
	const e = {};
	if ( ! f.q.trim() ) {
		e.q = 'Write the question.';
	}
	if ( ! f.a.trim() ) {
		e.a = 'Write the answer.';
	}
	return e;
};

const FaqForm = ( { faq, groups, onSaved, onCancel } ) => {
	const isNew = ! faq;
	const { f, set, err, busy, save } = useForm( faq ? { q: faq.q, a: faq.a, group: faq.group, published: faq.published } : { q: '', a: '', group: 'general', published: true }, isNew ? 'site/faqs' : 'site/faqs/' + faq.id, faqCheck, onSaved, isNew ? 'Question added.' : 'Question saved.' );
	const opts = {};
	groups.forEach( ( g ) => {
		opts[ g.value ] = g.label;
	} );
	return html`<form class="st-stack st-faqform" onSubmit=${ save } novalidate aria-label=${ isNew ? 'New question' : 'Edit question' }>
		<${ TextInput } label="Question" value=${ f.q } onInput=${ ( v ) => set( 'q', v ) } error=${ err.q } max=${ 200 } autoFocus=${ true } />
		<${ TextArea } label="Answer" value=${ f.a } onInput=${ ( v ) => set( 'a', v ) } error=${ err.a } rows=${ 4 } max=${ 3000 } />
		<div class="st-two">
			<${ Select } label="Where it belongs" value=${ f.group } onChange=${ ( v ) => set( 'group', v ) } options=${ opts } />
		</div>
		<${ Toggle } label="Show on the website" checked=${ f.published } onChange=${ ( v ) => set( 'published', v ) } />
		<div class="st-formfoot">
			<button type="button" class="st-btn st-btn--ghost" onClick=${ onCancel }>Cancel</button>
			<span class="st-grow"></span>
			<button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : isNew ? 'Add question' : 'Save question' }</button>
		</div>
	</form>`;
};

const Faqs = () => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ open, setOpen ] = useState( 0 );
	const load = () => {
		setFailed( '' );
		get( 'site/faqs' ).then( setData ).catch( ( e ) => setFailed( e.message ) );
	};
	useEffect( load, [] );
	if ( failed ) {
		return html`<${ Failed } text=${ failed } onRetry=${ load } />`;
	}
	if ( ! data ) {
		return html`<${ Spinner } />`;
	}
	const move = async ( i, by ) => {
		const ids = data.faqs.map( ( x ) => x.id );
		const j = i + by;
		[ ids[ i ], ids[ j ] ] = [ ids[ j ], ids[ i ] ];
		try {
			setData( await post( 'site/faqs/order', { ids } ) );
			toast( 'Order saved.' );
		} catch ( e ) {
			toastError( e );
		}
	};
	const remove = async ( faq ) => {
		try {
			await del( 'site/faqs/' + faq.id );
			setData( { ...data, faqs: data.faqs.filter( ( x ) => x.id !== faq.id ) } );
			toast( 'Question deleted.', {
				undo: async () => {
					await post( 'site/faqs/' + faq.id + '/restore' );
					load();
				},
			} );
		} catch ( e ) {
			toastError( e );
		}
	};
	const saved = ( n ) => {
		const has = data.faqs.some( ( x ) => x.id === n.id );
		setData( { ...data, faqs: has ? data.faqs.map( ( x ) => ( x.id === n.id ? n : x ) ) : [ ...data.faqs, n ] } );
		setOpen( 0 );
	};
	return html`<div class="st-stack">
		<div class="st-spread">
			<p class="st-muted">Questions and answers on the Home page and the Contact page. The order here is the order on the website.</p>
			<div class="st-formfoot">
				<${ Preview } url=${ data.preview } />
				${ 'new' !== open && html`<button type="button" class="st-btn st-btn--navy" onClick=${ () => setOpen( 'new' ) }>+ Add a question</button>` }
			</div>
		</div>
		${ 'new' === open && html`<section class="st-card"><${ FaqForm } groups=${ data.groups } onSaved=${ saved } onCancel=${ () => setOpen( 0 ) } /></section>` }
		${ data.faqs.length ? html`<section class="st-card"><ol class="st-faqs">${ data.faqs.map( ( q, i ) => html`<li key=${ q.id } class="st-faq">
			${ open === q.id ? html`<${ FaqForm } faq=${ q } groups=${ data.groups } onSaved=${ saved } onCancel=${ () => setOpen( 0 ) } />` : html`<div class="st-faq__row">
				<div class="st-faq__text">
					<strong>${ q.q }</strong>
					<span class="st-muted st-small st-faq__a">${ q.a }</span>
					<span class="st-faq__pills"><${ Pill } tone="navy">${ q.groupLabel }<//>${ ! q.published && html`<${ Pill }>Hidden<//>` }${ q.published && q.example && html`<${ Pill } tone="gold">Example answer: hidden until you fill it in<//>` }</span>
				</div>
				<div class="st-faq__acts">
					<button type="button" class="st-iconbtn" disabled=${ 0 === i } onClick=${ () => move( i, -1 ) } aria-label=${ 'Move up: ' + q.q }><${ Icon } name="up" size=${ 18 } /></button>
					<button type="button" class="st-iconbtn" disabled=${ i === data.faqs.length - 1 } onClick=${ () => move( i, 1 ) } aria-label=${ 'Move down: ' + q.q }><${ Icon } name="down" size=${ 18 } /></button>
					<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => setOpen( q.id ) }>Edit<span class="st-sr">: ${ q.q }</span></button>
					<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => remove( q ) }>Delete<span class="st-sr">: ${ q.q }</span></button>
				</div>
			</div>` }
		</li>` ) }</ol></section>` : 'new' !== open && html`<section class="st-card"><p class="st-empty">No questions yet. Add the questions parents ask most, e.g. "How big are the classes?"</p></section>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Legal pages
 * ------------------------------------------------------------------- */

const legalCheck = ( f ) => {
	const e = {};
	f.sections.forEach( ( s, i ) => {
		if ( s.title.trim() && ! s.body.trim() ) {
			e[ 'sections.' + i + '.body' ] = 'Write the text of this section, or remove it.';
		}
	} );
	if ( ! f.sections.some( ( s ) => s.body.trim() ) ) {
		e.sections = 'A legal page needs at least one section.';
	}
	if ( f.updated && f.updated > new Date().toISOString().slice( 0, 10 ) ) {
		e.updated = 'The date can\'t be in the future.';
	}
	return e;
};

const LegalDoc = ( { doc, onSaved } ) => {
	const { f, set, err, busy, save } = useForm( { sections: doc.sections.map( ( s ) => ( { ...s } ) ), updated: doc.updated }, 'site/legal/' + doc.key, legalCheck, onSaved, 'Saved. Preview the page to see it.' );
	const setSec = ( i, k, v ) => set( 'sections', f.sections.map( ( s, j ) => ( j === i ? { ...s, [ k ]: v } : s ) ) );
	const moveSec = ( i, by ) => {
		const n = [ ...f.sections ];
		[ n[ i ], n[ i + by ] ] = [ n[ i + by ], n[ i ] ];
		set( 'sections', n );
	};
	const reset = async () => {
		const yes = await confirmBox( { title: 'Go back to the starter text?', text: 'Your changes to ' + doc.title + ' and its "Last updated" date are removed, and the starter text comes back. This can\'t be undone.', yes: 'Use the starter text', danger: true } );
		if ( ! yes ) {
			return;
		}
		try {
			onSaved( await post( 'site/legal/' + doc.key + '/reset' ) );
			toast( 'The starter text is back.' );
		} catch ( e ) {
			toastError( e );
		}
	};
	const notes = f.sections.reduce( ( n, s ) => n + ( ( s.title + ' ' + s.body ).match( /\[[^\]]{1,400}\]/g ) || [] ).length, 0 );
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label=${ doc.title }>
		<div class="st-spread">
			<h2 class="st-h2">${ doc.title }</h2>
			<span>${ doc.edited ? html`<${ Pill } tone="teal">Your own text<//>` : html`<${ Pill } tone="gold">Starter text<//>` }</span>
		</div>
		<p class="st-warn st-small">Starter text: please have it checked (for example by a solicitor or a template service) before the website opens.</p>
		<p class="st-muted st-small">Text in [square brackets] is a note for you: visitors never see it.${ notes ? ' ' + notes + ( 1 === notes ? ' note is' : ' notes are' ) + ' still in this page.' : '' } {business}, {tutor}, {email} and {phone} are filled in from your details automatically.</p>
		<div class="st-two">
			<${ TextInput } label="Last updated" optional=${ true } type="date" value=${ f.updated } onInput=${ ( v ) => set( 'updated', v ) } error=${ err.updated } hint="The date you last checked this page. Shown at the top of it." />
		</div>
		${ err.sections && html`<p class="st-field__error" role="alert">${ err.sections }</p>` }
		<ol class="st-rows st-legal">${ f.sections.map( ( s, i ) => html`<li class="st-stack st-legal__sec">
			<${ TextInput } label=${ 'Section ' + ( i + 1 ) + ' title' } optional=${ true } value=${ s.title } onInput=${ ( v ) => setSec( i, 'title', v ) } error=${ err[ 'sections.' + i + '.title' ] } max=${ 120 } />
			<${ TextArea } label=${ 'Section ' + ( i + 1 ) + ' text' } value=${ s.body } onInput=${ ( v ) => setSec( i, 'body', v ) } error=${ err[ 'sections.' + i + '.body' ] } rows=${ 6 } max=${ 8000 } hint="Leave an empty line between paragraphs. Start a line with • for a list." />
			<div class="st-formfoot">
				<button type="button" class="st-iconbtn" disabled=${ 0 === i } onClick=${ () => moveSec( i, -1 ) } aria-label=${ 'Move section ' + ( i + 1 ) + ' up' }><${ Icon } name="up" size=${ 18 } /></button>
				<button type="button" class="st-iconbtn" disabled=${ i === f.sections.length - 1 } onClick=${ () => moveSec( i, 1 ) } aria-label=${ 'Move section ' + ( i + 1 ) + ' down' }><${ Icon } name="down" size=${ 18 } /></button>
				<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => set( 'sections', f.sections.filter( ( x, j ) => j !== i ) ) }>Remove section ${ i + 1 }</button>
			</div>
		</li>` ) }</ol>
		<div><button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => set( 'sections', [ ...f.sections, { title: '', body: '' } ] ) }>+ Add a section</button></div>
		<div class="st-formfoot">
			${ doc.edited && html`<button type="button" class="st-btn st-btn--ghost" onClick=${ reset }>Go back to the starter text</button>` }
			<${ Preview } url=${ doc.url } />
			<span class="st-grow"></span>
			<button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : 'Save' }</button>
		</div>
	</form>`;
};

const Legal = ( { which } ) => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const load = () => {
		setFailed( '' );
		get( 'site/legal' ).then( setData ).catch( ( e ) => setFailed( e.message ) );
	};
	useEffect( load, [] );
	if ( failed ) {
		return html`<${ Failed } text=${ failed } onRetry=${ load } />`;
	}
	if ( ! data ) {
		return html`<${ Spinner } />`;
	}
	const key = data.docs.some( ( d ) => d.key === which ) ? which : data.docs[ 0 ].key;
	const doc = data.docs.find( ( d ) => d.key === key );
	return html`<div class="st-stack">
		<div class="st-chips" role="group" aria-label="Legal page">
			${ data.docs.map( ( d ) => html`<a href=${ '#/website/legal/' + d.key } class=${ 'st-chip' + ( d.key === key ? ' is-on' : '' ) } aria-current=${ d.key === key ? 'page' : null }>${ d.title }</a>` ) }
		</div>
		<${ LegalDoc } key=${ key + '|' + doc.edited + '|' + doc.updated + '|' + JSON.stringify( doc.sections ).length } doc=${ doc } onSaved=${ setData } />
	</div>`;
};

/* ---------------------------------------------------------------------
 * The screen
 * ------------------------------------------------------------------- */

export const Website = ( { parts } ) => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ rev, setRev ] = useState( 0 );
	const first = parts[ 0 ] || 'overview';
	const tab = TABS.find( ( t ) => t.key === first ) ? first : 'overview';
	const load = () => {
		setFailed( '' );
		get( 'site' ).then( setData ).catch( ( e ) => setFailed( e.message ) );
	};
	useEffect( load, [] );
	useEffect( () => {
		const on = document.querySelector( '.st-scrolltabs .st-tab.is-on' );
		const row = on && on.parentElement;
		if ( row && row.scrollWidth > row.clientWidth ) {
			row.scrollLeft = on.offsetLeft - ( row.clientWidth - on.offsetWidth ) / 2;
		}
	}, [ tab ] );
	const saved = ( d ) => {
		setData( d );
		setRev( ( r ) => r + 1 );
	};
	let body;
	if ( 'faqs' === tab ) {
		body = html`<${ Faqs } />`;
	} else if ( 'legal' === tab ) {
		body = html`<${ Legal } which=${ parts[ 1 ] || 'terms' } />`;
	} else if ( failed ) {
		body = html`<${ Failed } text=${ failed } onRetry=${ load } />`;
	} else if ( ! data ) {
		body = html`<${ Spinner } />`;
	} else if ( 'topbar' === tab ) {
		body = html`<${ TopBar } key=${ rev } data=${ data } onSaved=${ saved } />`;
	} else if ( 'home' === tab ) {
		body = html`<${ Home } key=${ rev } data=${ data } onSaved=${ saved } />`;
	} else if ( 'about' === tab ) {
		body = html`<${ About } key=${ rev } data=${ data } onSaved=${ saved } />`;
	} else if ( 'contact' === tab ) {
		body = html`<div class="st-stack">
			<${ Contact } key=${ 'c' + rev } data=${ data } onSaved=${ saved } />
			<${ Social } key=${ 's' + rev } data=${ data } onSaved=${ saved } />
			<${ Aqa } key=${ 'a' + rev } data=${ data } onSaved=${ saved } />
		</div>`;
	} else if ( 'photos' === tab ) {
		body = html`<${ Photos } data=${ data } onSaved=${ saved } />`;
	} else {
		body = html`<${ Overview } data=${ data } />`;
	}
	return html`<div class="st-page">
		<header class="st-pagehead"><div>
			<h1 class="st-serif st-h1">Website content</h1>
			<p class="st-muted">Change the words and photos on your website. Press Save, then Preview to see the page.</p>
		</div></header>
		<div class="st-scrolltabs"><${ Tabs } label="Website content" tabs=${ TABS } value=${ tab } onPick=${ ( k ) => go( 'overview' === k ? 'website' : 'website/' + k ) } idBase="st-web" /></div>
		<div id="st-web-panel" role="tabpanel" aria-labelledby=${ 'st-web-tab-' + tab }>${ body }</div>
	</div>`;
};
