/**
 * AMK Studio: Settings. Guided cards, each with its status: payments, feature switches,
 * video services, learning rules, email, Site Manager users (administrators) and your profile.
 */
import { html, useState, useEffect } from '../vendor/preact/standalone.module.js';
import { get, post, del, upload, boot } from './api.js';
import { Icon, Spinner, toast, toastError, confirmBox, TextInput, Toggle, go } from './ui.js';

const Pill = ( { tone, children } ) => html`<span class=${ 'st-pill st-pill--' + ( tone || 'grey' ) }>${ children }</span>`;
const Done = ( { ok, yes = 'Done', no = 'Needs action' } ) => ( ok ? html`<${ Pill } tone="teal"><${ Icon } name="check" size=${ 14 } /> ${ yes }<//>` : html`<${ Pill } tone="gold">${ no }<//>` );
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const cards = ( d ) => [
	{ key: 'payments', title: 'Payments', text: 'Card and PayPal payments, and the membership price.', ok: d.payments.done, show: d.woo, status: d.payments.done ? 'Connected' : 'Not connected' },
	{ key: 'features', title: 'Feature switches', text: 'Switch parts of the website on or off while you get ready.', ok: 0 === d.features.off, status: d.features.off ? d.features.off + ' switched off' : 'Everything on' },
	{ key: 'video', title: 'Video services', text: 'Where your lesson videos come from, with a Test button for each.', ok: d.video.list.every( ( v ) => ! v.lessons || ( v.last ? v.last.ok : v.keySaved ) ), status: '' },
	{ key: 'learning', title: 'Learning rules', text: 'How much of a video counts as watched, the quiz pass mark and what stays locked.', ok: true, status: d.learning.watchPct + '% watched · pass mark ' + d.learning.quizPass + '%' },
	{ key: 'email', title: 'Email', text: 'Who gets the website\'s emails, the sender name and which emails you get.', ok: '' !== d.email.sendsTo && '' !== d.email.lastTest, status: d.email.lastTest ? 'Test email sent ' + d.email.lastTest : 'Send a test email' },
	{ key: 'users', title: 'Site Manager users', text: 'People who can run the website with AMK Studio.', ok: true, show: d.admin, status: d.users ? d.users.length + ( 1 === d.users.length ? ' Site Manager' : ' Site Managers' ) : '' },
	{ key: 'profile', title: 'Your profile', text: 'Your name and photo in AMK Studio.', ok: true, status: d.profile.name },
].filter( ( c ) => false !== c.show );

const Back = () => html`<a class="st-back st-back--always" href="#/settings"><${ Icon } name="back" size=${ 18 } /> All settings</a>`;

/* ---------------------------------------------------------------------
 * Cards
 * ------------------------------------------------------------------- */

const Overview = ( { data } ) => html`<ul class="st-grid-cards st-wsections" aria-label="Settings">
	${ cards( data ).map( ( c ) => html`<li class="st-card st-stack st-setcard">
		<div class="st-spread"><h2 class="st-h2">${ c.title }</h2><${ Done } ok=${ c.ok } /></div>
		<p class="st-muted">${ c.text }</p>
		${ c.status && html`<p class="st-small"><strong>${ c.status }</strong></p>` }
		<p><a class="st-btn st-btn--navy" href=${ '#/settings/' + c.key }>Open<span class="st-sr"> ${ c.title }</span></a></p>
	</li>` ) }
</ul>`;

const Payments = ( { data } ) => {
	const p = data.payments;
	return html`<section class="st-card st-stack" aria-label="Payments">
		<h2 class="st-h2">Payments</h2>
		<ul class="st-checks">
			<li><${ Done } ok=${ p.stripe } yes="Connected" no="Not connected" /> <strong>Stripe</strong>: cards, Apple Pay and Google Pay.</li>
			<li><${ Done } ok=${ p.paypal } yes="Connected" no="Not connected" /> <strong>PayPal</strong>.</li>
			<li>${ p.plan ? html`<${ Pill } tone="navy">${ p.plan.price || 'No price' }<//> <strong>${ p.plan.name }</strong>: the membership the Join buttons sell.` : html`<${ Pill } tone="gold">Needs action<//> No membership plan is chosen yet.` }</li>
		</ul>
		<p class="st-muted st-small">Only the website administrator can connect Stripe or PayPal: they open the official setup screens from "Payment connections".</p>
		<div class="st-formfoot">
			<a class="st-btn st-btn--navy" href="#/orders/payments">Payment connections</a>
			<a class="st-btn st-btn--ghost" href="#/orders/plans">Change the membership price</a>
		</div>
	</section>`;
};

const Features = ( { data, onSaved } ) => {
	const [ busy, setBusy ] = useState( '' );
	const flip = async ( f, on ) => {
		setBusy( f.key );
		try {
			onSaved( await post( 'settings/features', { on: { [ f.key ]: on } } ) );
			toast( on ? f.label + ' is on.' : f.label + ' is off. Visitors see the message instead.', {
				undo: async () => onSaved( await post( 'settings/features', { on: { [ f.key ]: ! on } } ) ),
			} );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( '' );
	};
	const launch = async () => {
		const yes = await confirmBox( { title: 'Launch everything?', text: 'Every part of the website switches on at once: logging in, signing up, courses, the shop, booking and the forms.', yes: 'Launch everything' } );
		if ( ! yes ) {
			return;
		}
		const before = {};
		data.features.list.forEach( ( f ) => {
			before[ f.key ] = f.on;
		} );
		try {
			onSaved( await post( 'settings/features/launch' ) );
			toast( 'Everything is switched on. Your website is open.', { undo: async () => onSaved( await post( 'settings/features', { on: before } ) ) } );
		} catch ( e ) {
			toastError( e );
		}
	};
	return html`<section class="st-card st-stack" aria-label="Feature switches">
		<div class="st-spread">
			<h2 class="st-h2">Feature switches</h2>
			${ data.features.off > 0 && html`<button type="button" class="st-btn st-btn--gold" onClick=${ launch }>Launch everything</button>` }
		</div>
		<p class="st-muted">Switch a part off while you get it ready. Visitors then see a short "coming soon" message, and you can still use everything yourself.</p>
		<ul class="st-switches">${ data.features.list.map( ( f ) => html`<li class="st-switch">
			<${ Toggle } label=${ f.label } checked=${ f.on } onChange=${ ( v ) => busy !== f.key && flip( f, v ) } hint=${ f.desc + ( f.on ? '' : ' Visitors see: "' + f.msg + '"' ) } />
		</li>` ) }</ul>
		${ data.features.admin && html`<p class="st-small"><a class="st-link" href=${ data.features.admin }>Change the "coming soon" messages <${ Icon } name="external" size=${ 14 } /></a></p>` }
	</section>`;
};

const VIDEO_HELP = {
	drive: 'Videos stored in Google Drive. With an API key they play in the AMK player; without one, in the Google Drive player.',
	youtube: 'Public or Unlisted YouTube videos. No key is needed.',
	vimeo: 'Videos stored in Vimeo. A token lets the AMK player check and play them.',
	bunny: 'Videos stored in Bunny Stream. Only needed if your videos are there.',
};

const VideoRow = ( { v, onTested } ) => {
	const [ busy, setBusy ] = useState( false );
	const [ res, setRes ] = useState( v.last );
	const test = async () => {
		setBusy( true );
		try {
			const r = await post( 'settings/video/test/' + v.key );
			setRes( r );
			onTested();
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	return html`<li class="st-vrow">
		<div class="st-spread">
			<h3 class="st-h3">${ v.label }</h3>
			${ res ? html`<${ Done } ok=${ res.ok } yes="Works" no="Needs action" />` : 'youtube' === v.key ? html`<${ Pill } tone="teal">No key needed<//>` : html`<${ Pill } tone=${ v.keySaved ? 'navy' : 'grey' }>${ v.keySaved ? 'Key saved' : 'Not connected' }<//>` }
		</div>
		<p class="st-muted st-small">${ VIDEO_HELP[ v.key ] } ${ v.lessons ? v.lessons + ( 1 === v.lessons ? ' lesson uses it.' : ' lessons use it.' ) : 'No lesson uses it yet.' }</p>
		${ res && html`<div class=${ 'st-result ' + ( res.ok ? 'is-ok' : 'is-no' ) } role="status">
			<strong>${ res.title }</strong>${ res.detail && html` <span>${ res.detail }</span>` }
			<span class="st-muted st-small">${ res.lesson ? 'Tested with "' + res.lesson + '", ' : 'Tested ' }${ res.time }.</span>
		</div>` }
		<div><button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy } onClick=${ test }>${ busy ? 'Testing…' : 'Test' }<span class="st-sr"> ${ v.label }</span></button></div>
	</li>`;
};

const VideoKeys = ( { onSaved } ) => {
	const blank = { driveKey: '', vimeoToken: '', bunnyLibrary: '', bunnyKey: '', bunnyTokenKey: '' };
	const [ f, setF ] = useState( blank );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const save = async ( e ) => {
		e.preventDefault();
		if ( ! Object.values( f ).some( ( v ) => v.trim() ) ) {
			setErr( { driveKey: 'Paste at least one key, or leave this form.' } );
			return;
		}
		setBusy( true );
		try {
			onSaved( await post( 'settings/video', f ) );
			setF( blank );
			setErr( {} );
			toast( 'Saved. Press Test to check it.' );
		} catch ( er ) {
			setErr( er.field ? { [ er.field ]: er.message } : {} );
			toastError( er );
		}
		setBusy( false );
	};
	const set = ( k, v ) => {
		setF( { ...f, [ k ]: v } );
		setErr( { ...err, [ k ]: '' } );
	};
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="Video keys">
		<h2 class="st-h2">Keys and tokens</h2>
		<p class="st-muted st-small">Only administrators see this. Saved keys are never shown again: paste a new one to replace it. The full step-by-step guide is in WordPress admin → AMK Settings → Video.</p>
		<${ TextInput } label="Google Drive API key" optional=${ true } type="password" value=${ f.driveKey } onInput=${ ( v ) => set( 'driveKey', v ) } error=${ err.driveKey } max=${ 80 } />
		<${ TextInput } label="Vimeo token" optional=${ true } type="password" value=${ f.vimeoToken } onInput=${ ( v ) => set( 'vimeoToken', v ) } error=${ err.vimeoToken } max=${ 80 } />
		<div class="st-two">
			<${ TextInput } label="Bunny library ID" optional=${ true } inputMode="numeric" value=${ f.bunnyLibrary } onInput=${ ( v ) => set( 'bunnyLibrary', v ) } error=${ err.bunnyLibrary } max=${ 12 } />
			<${ TextInput } label="Bunny API key" optional=${ true } type="password" value=${ f.bunnyKey } onInput=${ ( v ) => set( 'bunnyKey', v ) } error=${ err.bunnyKey } max=${ 80 } />
		</div>
		<div class="st-formfoot"><span class="st-grow"></span><button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : 'Save keys' }</button></div>
	</form>`;
};

const Video = ( { data, onSaved, reload } ) => html`<div class="st-stack">
	<section class="st-card st-stack" aria-label="Video services">
		<h2 class="st-h2">Video services</h2>
		<ul class="st-vrows">${ data.video.list.map( ( v ) => html`<${ VideoRow } key=${ v.key + JSON.stringify( v.last ) } v=${ v } onTested=${ reload } />` ) }</ul>
		<p class="st-muted st-small"><strong>Mux</strong> is not used by this website. Lesson videos can come from Google Drive, YouTube, Vimeo or Bunny Stream.</p>
	</section>
	${ data.admin && html`<${ VideoKeys } onSaved=${ onSaved } />` }
</div>`;

const pctError = ( v ) => ( /^\d{1,3}$/.test( String( v ).trim() ) && Number( v ) >= 1 && Number( v ) <= 100 ? '' : 'Type a whole number from 1 to 100.' );

const Learning = ( { data, onSaved } ) => {
	const l = data.learning;
	const [ f, setF ] = useState( { watchPct: String( l.watchPct ), quizPass: String( l.quizPass ), lockComplete: l.lockComplete, lockNext: l.lockNext } );
	const [ busy, setBusy ] = useState( false );
	const err = { watchPct: pctError( f.watchPct ), quizPass: pctError( f.quizPass ) };
	const save = async ( e ) => {
		e.preventDefault();
		if ( err.watchPct || err.quizPass ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		try {
			onSaved( await post( 'settings/learning', f ) );
			toast( 'Saved. The rules apply to every course unless a course has its own.' );
		} catch ( er ) {
			toastError( er );
		}
		setBusy( false );
	};
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="Learning rules">
		<h2 class="st-h2">Learning rules</h2>
		<p class="st-muted st-small">These are the rules for every course. A course can have its own in Courses & videos → the course → Course settings.</p>
		<div class="st-two">
			<${ TextInput } label="Watched to complete a lesson (%)" inputMode="numeric" value=${ f.watchPct } onInput=${ ( v ) => setF( { ...f, watchPct: v } ) } error=${ err.watchPct } max=${ 3 } hint="Only the parts really played count. Usually 90." />
			<${ TextInput } label="Quiz pass mark (%)" inputMode="numeric" value=${ f.quizPass } onInput=${ ( v ) => setF( { ...f, quizPass: v } ) } error=${ err.quizPass } max=${ 3 } hint="Usually 70." />
		</div>
		<${ Toggle } label='Lock "Mark complete" until enough is watched' checked=${ f.lockComplete } onChange=${ ( v ) => setF( { ...f, lockComplete: v } ) } />
		<${ Toggle } label="Lock the next lesson until this one is complete" checked=${ f.lockNext } onChange=${ ( v ) => setF( { ...f, lockNext: v } ) } />
		<div class="st-formfoot"><span class="st-grow"></span><button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : 'Save' }</button></div>
	</form>`;
};

const NOTIFY = [
	[ 'notify_new_enquiry', 'Email you each new enquiry', 'Enquiries are always kept in Messages as well.' ],
	[ 'notify_admin_upload', 'Email you when a student uploads work', '' ],
	[ 'notify_new_member', 'Email you when someone becomes a member', 'Not when you add a student yourself.' ],
	[ 'notify_failed_payment', 'Email you when a membership payment fails', '' ],
	[ 'newsletter_notify', 'Email you for each new newsletter subscriber', '' ],
	[ 'autoreply_on', 'Send people who make an enquiry an automatic "we got your message" reply', '' ],
];

const Email = ( { data, onSaved } ) => {
	const m = data.email;
	const [ f, setF ] = useState( { fromName: m.fromName, recipients: m.recipients, notify: { ...m.notify } } );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( '' );
	const check = ( n ) => {
		const e = {};
		if ( ! n.fromName.trim() ) {
			e.fromName = 'Type the name people see when you email them, e.g. your business name.';
		}
		const bad = n.recipients.split( ',' ).map( ( s ) => s.trim() ).filter( Boolean ).find( ( s ) => ! EMAIL.test( s ) );
		if ( bad ) {
			e.recipients = '"' + bad + '" is not an email address. Separate addresses with commas.';
		}
		return e;
	};
	const set = ( k, v ) => {
		const n = { ...f, [ k ]: v };
		setF( n );
		setErr( check( n ) );
	};
	const save = async ( e ) => {
		e.preventDefault();
		const bad = check( f );
		setErr( bad );
		if ( Object.keys( bad ).length ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( 'save' );
		try {
			onSaved( await post( 'settings/email', f ) );
			toast( 'Email settings saved.' );
		} catch ( er ) {
			setErr( er.field ? { [ er.field ]: er.message } : {} );
			toastError( er );
		}
		setBusy( '' );
	};
	const test = async () => {
		setBusy( 'test' );
		try {
			const r = await post( 'settings/email/test' );
			toast( r.message, { seconds: 12 } );
			onSaved( await get( 'settings' ) );
		} catch ( er ) {
			toastError( er );
		}
		setBusy( '' );
	};
	return html`<div class="st-stack">
		<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="Email">
			<h2 class="st-h2">Email</h2>
			<${ TextInput } label="Sender name" value=${ f.fromName } onInput=${ ( v ) => set( 'fromName', v ) } error=${ err.fromName } max=${ 80 } hint=${ 'Emails come from ' + ( m.sender || 'your website' ) + '.' } />
			<${ TextInput } label="Who gets the website's emails" optional=${ true } value=${ f.recipients } onInput=${ ( v ) => set( 'recipients', v ) } error=${ err.recipients } placeholder=${ m.sendsTo } hint="Separate addresses with commas. Leave empty to use your public email from Website content → Contact." />
			<fieldset class="st-fieldset st-fieldset--box">
				<legend class="st-field__label">Emails the website sends</legend>
				${ NOTIFY.map( ( [ k, label, hint ] ) => html`<${ Toggle } label=${ label } hint=${ hint } checked=${ f.notify[ k ] } onChange=${ ( v ) => set( 'notify', { ...f.notify, [ k ]: v } ) } />` ) }
			</fieldset>
			<div class="st-formfoot"><span class="st-grow"></span><button type="submit" class="st-btn st-btn--navy" disabled=${ !! busy }>${ 'save' === busy ? 'Saving…' : 'Save' }</button></div>
		</form>
		<section class="st-card st-stack" aria-label="Test email">
			<h2 class="st-h2">Test email</h2>
			<p class="st-muted">Sends a short email to ${ m.sendsTo || 'the people who get the website\'s emails' }, so you know enquiries will arrive.${ m.lastTest ? ' Last sent ' + m.lastTest + '.' : '' }</p>
			${ ! m.smtp && data.admin && html`<p class="st-muted st-small">Tip: an email-sending plugin such as WP Mail SMTP makes emails much less likely to land in spam.</p>` }
			<div><button type="button" class="st-btn st-btn--ghost" disabled=${ !! busy } onClick=${ test }>${ 'test' === busy ? 'Sending…' : 'Send a test email' }</button></div>
		</section>
	</div>`;
};

const Users = ( { data, onSaved } ) => {
	const [ f, setF ] = useState( { name: '', email: '' } );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( k, v ) => {
		const n = { ...f, [ k ]: v };
		setF( n );
		setErr( { ...err, [ k ]: 'email' === k && v.trim() && ! EMAIL.test( v.trim() ) ? 'Type their email address, e.g. name@gmail.com.' : '' } );
	};
	const add = async ( e ) => {
		e.preventDefault();
		const bad = {};
		if ( ! f.name.trim() ) {
			bad.name = 'Type their name.';
		}
		if ( ! EMAIL.test( f.email.trim() ) ) {
			bad.email = 'Type their email address, e.g. name@gmail.com.';
		}
		setErr( bad );
		if ( Object.keys( bad ).length ) {
			return;
		}
		setBusy( true );
		try {
			onSaved( await post( 'settings/managers', f ) );
			toast( f.name + ' is a Site Manager. WordPress has emailed them a link to set their password.' );
			setF( { name: '', email: '' } );
		} catch ( er ) {
			setErr( er.field ? { [ er.field ]: er.message } : {} );
			toastError( er );
		}
		setBusy( false );
	};
	const remove = async ( u ) => {
		const yes = await confirmBox( { title: 'Take away ' + u.name + '\'s access?', text: 'They can no longer open AMK Studio or change the website. Their account itself stays, without any access.', yes: 'Take away access', danger: true } );
		if ( ! yes ) {
			return;
		}
		try {
			onSaved( await del( 'settings/managers/' + u.id ) );
			toast( u.name + ' is no longer a Site Manager.' );
		} catch ( er ) {
			toastError( er );
		}
	};
	return html`<div class="st-stack">
		<section class="st-card st-stack" aria-label="Site Managers">
			<h2 class="st-h2">Site Manager users</h2>
			<p class="st-muted">Site Managers run the website with AMK Studio: courses, students, classes, messages, the shop and the website's words. They can't change payment connections, plugins or other people's access.</p>
			${ data.users.length ? html`<ul class="st-faqs">${ data.users.map( ( u ) => html`<li class="st-faq"><div class="st-faq__row">
				<div class="st-faq__text"><strong>${ u.name }${ u.self ? ' (you)' : '' }</strong><span class="st-muted st-small">${ u.email }</span></div>
				${ ! u.self && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => remove( u ) }>Remove<span class="st-sr"> ${ u.name }</span></button>` }
			</div></li>` ) }</ul>` : html`<p class="st-empty">No Site Managers yet. Add the person who will run the website day to day.</p>` }
		</section>
		<form class="st-card st-stack" onSubmit=${ add } novalidate aria-label="Add a Site Manager">
			<h2 class="st-h2">Add a Site Manager</h2>
			<div class="st-two">
				<${ TextInput } label="Name" value=${ f.name } onInput=${ ( v ) => set( 'name', v ) } error=${ err.name } max=${ 60 } />
				<${ TextInput } label="Email" type="email" value=${ f.email } onInput=${ ( v ) => set( 'email', v ) } error=${ err.email } />
			</div>
			<p class="st-muted st-small">WordPress emails them a link to choose their own password.</p>
			<div class="st-formfoot"><span class="st-grow"></span><button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Adding…' : 'Add Site Manager' }</button></div>
		</form>
	</div>`;
};

const Profile = ( { data, onSaved } ) => {
	const p = data.profile;
	const [ name, setName ] = useState( p.name );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const after = ( d ) => {
		onSaved( d );
		boot.user.photo = d.profile.photo;
		boot.user.name = d.profile.name.split( ' ' )[ 0 ];
		window.dispatchEvent( new Event( 'amk-studio-user' ) );
	};
	const save = async ( e ) => {
		e.preventDefault();
		if ( ! name.trim() ) {
			setErr( 'Type your name.' );
			return;
		}
		setBusy( true );
		try {
			const fd = new FormData();
			fd.append( 'name', name );
			after( await upload( 'settings/profile', fd ) );
			toast( 'Saved.' );
		} catch ( er ) {
			setErr( er.field ? er.message : '' );
			toastError( er );
		}
		setBusy( false );
	};
	const photo = async ( file ) => {
		if ( ! file ) {
			return;
		}
		if ( ! /\.(jpe?g|png)$/i.test( file.name ) || file.size > 10 * 1024 * 1024 ) {
			toast( 'Choose a JPG or PNG picture up to 10 MB.', { tone: 'error' } );
			return;
		}
		const fd = new FormData();
		fd.append( 'image', file );
		setBusy( true );
		try {
			after( await upload( 'settings/profile', fd ) );
			toast( 'Photo saved.' );
		} catch ( er ) {
			toastError( er );
		}
		setBusy( false );
	};
	const removePhoto = async () => {
		try {
			after( await del( 'settings/profile/photo' ) );
			toast( 'Photo removed.' );
		} catch ( er ) {
			toastError( er );
		}
	};
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label="Your profile">
		<h2 class="st-h2">Your profile</h2>
		<div class="st-profile">
			<span class="st-avatar st-avatar--big" aria-hidden="true">${ p.photo ? html`<img src=${ p.photo } alt="" />` : boot.user.initials }</span>
			<div class="st-stack">
				<label class=${ 'st-btn st-btn--ghost st-filebtn' + ( busy ? ' is-busy' : '' ) }>
					<input type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="st-sr" disabled=${ busy } onChange=${ ( e ) => photo( e.currentTarget.files[ 0 ] ) } />
					${ p.photo ? 'Change photo' : 'Add a photo' }
				</label>
				${ p.photo && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ removePhoto }>Remove photo</button>` }
			</div>
		</div>
		<${ TextInput } label="Your name" value=${ name } onInput=${ ( v ) => {
			setName( v );
			setErr( v.trim() ? '' : 'Type your name.' );
		} } error=${ err } max=${ 60 } hint="Shown in AMK Studio, e.g. in the greeting on Home." />
		<p class="st-muted st-small">Signed in as ${ p.email }.</p>
		<div class="st-formfoot"><span class="st-grow"></span><button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : 'Save' }</button></div>
	</form>`;
};

/* ---------------------------------------------------------------------
 * The screen
 * ------------------------------------------------------------------- */

export const Settings = ( { parts } ) => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const load = () => {
		setFailed( '' );
		get( 'settings' ).then( setData ).catch( ( e ) => setFailed( e.message ) );
	};
	useEffect( load, [] );
	const tab = parts[ 0 ] || '';
	let body;
	if ( failed ) {
		body = html`<section class="st-card"><p class="st-error">${ failed }</p><button type="button" class="st-btn st-btn--navy" onClick=${ load }>Try again</button></section>`;
	} else if ( ! data ) {
		body = html`<${ Spinner } />`;
	} else {
		const card = cards( data ).find( ( c ) => c.key === tab );
		const View = { payments: Payments, features: Features, video: Video, learning: Learning, email: Email, users: Users, profile: Profile }[ tab ];
		if ( tab && ( ! card || ! View ) ) {
			go( 'settings' );
		}
		body = card && View ? html`<div class="st-stack"><${ Back } /><${ View } data=${ data } onSaved=${ setData } reload=${ () => get( 'settings' ).then( setData ).catch( () => {} ) } /></div>` : html`<${ Overview } data=${ data } />`;
	}
	return html`<div class="st-page">
		<header class="st-pagehead"><div>
			<h1 class="st-serif st-h1">Settings</h1>
			<p class="st-muted">How the website works behind the scenes. Each card shows whether it is done or needs action.</p>
		</div></header>
		${ body }
	</div>`;
};
