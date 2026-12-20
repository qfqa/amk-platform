/**
 * AMK Studio: Announcements (write, choose who gets it, send now or schedule, history).
 */
import { html, useState, useEffect } from '../vendor/preact/standalone.module.js';
import { get, post, del } from './api.js';
import { Icon, Spinner, toast, toastError, confirmBox, TextInput, TextArea, Select, Choices, Toggle, Pager, useDebounced } from './ui.js';

const AUDIENCE_DESC = {
	everyone: 'Students, free accounts and parents.',
	members: 'Students with a membership or free access.',
	group: 'The students in one class group.',
	group_parents: 'Parents linked to the students in one class group.',
};

const STATE_TONE = { scheduled: 'navy', sending: 'gold', sent: 'teal', cancelled: 'grey' };

const pad = ( n ) => String( n ).padStart( 2, '0' );
const nowLocal = ( plusMinutes = 0 ) => {
	const d = new Date( Date.now() + plusMinutes * 60000 );
	return d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() ) + 'T' + pad( d.getHours() ) + ':' + pad( d.getMinutes() );
};

const blank = () => ( { subject: '', message: '', audience: 'everyone', group: '', important: false, when: 'now', sendAt: nowLocal( 60 ) } );

const check = ( f ) => {
	const e = {};
	if ( ! f.subject.trim() ) {
		e.subject = 'Give the announcement a subject. It is the email\'s subject line too.';
	}
	if ( ! f.message.trim() ) {
		e.message = 'Write the message.';
	} else if ( f.message.length > 5000 ) {
		e.message = 'Keep the message under 5,000 characters.';
	}
	if ( ( 'group' === f.audience || 'group_parents' === f.audience ) && ! f.group ) {
		e.group = 'Choose the class group.';
	}
	if ( 'later' === f.when ) {
		if ( ! /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test( f.sendAt ) ) {
			e.sendAt = 'Choose the date and time to send it.';
		} else if ( f.sendAt <= nowLocal( 1 ) ) {
			e.sendAt = 'Choose a time that is still to come, or send it now.';
		}
	}
	return e;
};

const Write = ( { data, onSent } ) => {
	const [ f, setF ] = useState( blank() );
	const [ touched, setTouched ] = useState( {} );
	const [ tried, setTried ] = useState( false );
	const [ server, setServer ] = useState( {} );
	const [ count, setCount ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const all = check( f );
	const err = ( k ) => ( tried || touched[ k ] ? all[ k ] : '' ) || server[ k ] || '';
	const set = ( k ) => ( v ) => {
		setF( ( o ) => ( { ...o, [ k ]: v } ) );
		setTouched( ( t ) => ( { ...t, [ k ]: true } ) );
		setServer( ( s ) => ( { ...s, [ k ]: '' } ) );
	};
	const needsGroup = 'group' === f.audience || 'group_parents' === f.audience;
	const key = useDebounced( f.audience + '|' + f.group + '|' + f.important, 250 );
	useEffect( () => {
		if ( needsGroup && ! f.group ) {
			setCount( null );
			return;
		}
		let live = true;
		post( 'announcements/count', { audience: f.audience, group: Number( f.group ) || 0, important: f.important } ).then( ( c ) => live && setCount( c ) ).catch( () => live && setCount( null ) );
		return () => {
			live = false;
		};
	}, [ key ] );
	const groups = { '': 'Choose a class group' };
	data.groups.forEach( ( g ) => {
		groups[ String( g.id ) ] = g.title;
	} );
	const send = async ( e ) => {
		e.preventDefault();
		setTried( true );
		if ( Object.keys( all ).length ) {
			toast( 'Not sent yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		if ( count && ! count.people ) {
			toast( 'No one would get this announcement: there is no one in that audience yet.', { tone: 'error' } );
			return;
		}
		const people = count ? count.people + ' ' + ( 1 === count.people ? 'person' : 'people' ) : 'everyone chosen';
		const yes = await confirmBox( 'later' === f.when ? {
			title: 'Schedule this announcement?',
			text: 'It will go to ' + people + ' at the time you chose. You can cancel it until then.',
			yes: 'Schedule',
		} : {
			title: 'Send this announcement now?',
			text: 'It goes to ' + people + ' straight away, on their dashboard and by email. Emails can\'t be unsent.',
			yes: 'Send now',
		} );
		if ( ! yes ) {
			return;
		}
		setBusy( true );
		try {
			const d = await post( 'announcements', { ...f, group: Number( f.group ) || 0, sendAt: f.sendAt.replace( 'T', ' ' ) } );
			toast( d.message );
			setF( blank() );
			setTouched( {} );
			setTried( false );
			onSent();
		} catch ( er ) {
			if ( er.field ) {
				setServer( { [ er.field ]: er.message } );
				toast( 'Not sent: check the highlighted field.', { tone: 'error' } );
			} else {
				toastError( er );
			}
		}
		setBusy( false );
	};
	let reach = '';
	if ( count ) {
		reach = count.people ? 'This goes to ' + count.people + ' ' + ( 1 === count.people ? 'person' : 'people' ) + ': ' + count.emails + ' by email' + ( count.optedOut ? ', ' + count.optedOut + ' unsubscribed from emails (they still see it on their dashboard)' : '' ) + '.' : 'No one is in this audience yet.';
	}
	return html`<form class="st-card st-stack" onSubmit=${ send } novalidate aria-label="Write an announcement">
		<h2 class="st-h2">Write an announcement</h2>
		<${ TextInput } label="Subject" value=${ f.subject } onInput=${ set( 'subject' ) } error=${ err( 'subject' ) } max=${ 120 } placeholder="No class on Monday 15 February" />
		<${ TextArea } label="Message" value=${ f.message } onInput=${ set( 'message' ) } error=${ err( 'message' ) } rows=${ 7 } max=${ 5000 } hint=${ f.message.length + ' of 5,000 characters. Plain text: links are shown as typed.' } />
		<fieldset class="st-fieldset st-stack">
			<legend class="st-h3">Who gets it</legend>
			<${ Choices } label="Who gets it" name="audience" value=${ f.audience } onChange=${ set( 'audience' ) } options=${ Object.entries( data.audiences ).map( ( [ k, l ] ) => ( { value: k, label: l, desc: AUDIENCE_DESC[ k ] } ) ) } />
			${ needsGroup && ( data.groups.length ? html`<${ Select } label="Class group" value=${ f.group } onChange=${ set( 'group' ) } error=${ err( 'group' ) } options=${ groups } />` : html`<p class="st-warn">There are no class groups yet. Add one in Classes & attendance first.</p>` ) }
			${ err( 'audience' ) && html`<p class="st-field__error" role="alert">${ err( 'audience' ) }</p>` }
			<p class="st-note" aria-live="polite">${ reach || ( needsGroup && ! f.group ? 'Choose a class group to see how many people get it.' : 'Counting…' ) }</p>
		</fieldset>
		<${ Toggle } label="Important class information" checked=${ f.important } onChange=${ set( 'important' ) } hint="For things everyone must know, such as a cancelled class. It goes to everyone, even people who unsubscribed, and has no unsubscribe link." />
		<fieldset class="st-fieldset st-stack">
			<legend class="st-h3">When</legend>
			<${ Choices } label="When to send" name="when" value=${ f.when } onChange=${ set( 'when' ) } options=${ [ { value: 'now', label: 'Send now' }, { value: 'later', label: 'Schedule for later', desc: 'Up to 90 days ahead.' } ] } />
			${ 'later' === f.when && html`<${ TextInput } label="Date and time" type="datetime-local" value=${ f.sendAt } onInput=${ set( 'sendAt' ) } error=${ err( 'sendAt' ) } hint=${ 'Website time zone: ' + data.timezone } />` }
		</fieldset>
		<div class="st-formfoot"><button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Sending…' : 'later' === f.when ? 'Schedule announcement' : 'Send announcement' }</button></div>
	</form>`;
};

const Item = ( { a, onChange, onGone } ) => {
	const [ open, setOpen ] = useState( false );
	const cancel = async () => {
		if ( ! ( await confirmBox( { title: 'Cancel this announcement?', text: 'It will not be sent. You can write it again later if you need to.', yes: 'Cancel announcement', no: 'Keep it', danger: true } ) ) ) {
			return;
		}
		try {
			onChange( ( await post( 'announcements/' + a.id + '/cancel' ) ).item );
			toast( 'Cancelled. It will not be sent.' );
		} catch ( e ) {
			toastError( e );
		}
	};
	const remove = async () => {
		try {
			await del( 'announcements/' + a.id );
			onGone();
			toast( '"' + a.subject + '" deleted from the history and from dashboards. Emails already sent can\'t be recalled.', { undo: async () => {
				await post( 'announcements/' + a.id + '/restore' );
				onGone();
			} } );
		} catch ( e ) {
			toastError( e );
		}
	};
	let stats = '';
	if ( 'sent' === a.state || 'sending' === a.state ) {
		stats = a.people + ' ' + ( 1 === a.people ? 'person' : 'people' ) + ' · ' + a.sent + ' of ' + a.emails + ( 1 === a.emails ? ' email sent' : ' emails sent' ) + ( a.failed ? ' · ' + a.failed + ' failed' : '' ) + ( a.optedOut ? ' · ' + a.optedOut + ' unsubscribed' : '' );
	}
	return html`<li class="st-annrow">
		<div class="st-annrow__top">
			<div class="st-annrow__main">
				<strong>${ a.subject }</strong>
				<span class="st-muted st-small">${ a.audienceLabel } · ${ 'scheduled' === a.state ? 'Sends ' : '' }${ a.when }</span>
			</div>
			<span class="st-annrow__pills">${ a.important && html`<span class="st-pill st-pill--gold">Important</span>` }<span class=${ 'st-pill st-pill--' + ( STATE_TONE[ a.state ] || 'grey' ) }>${ a.stateLabel }</span></span>
		</div>
		${ stats && html`<p class=${ 'st-small ' + ( a.failed ? 'st-error' : 'st-muted' ) }>${ stats }${ a.left ? ' · the rest go out over the next few minutes' : '' }</p>` }
		<div class="st-annrow__tools">
			<button type="button" class="st-btn st-btn--ghost st-btn--sm" aria-expanded=${ open ? 'true' : 'false' } onClick=${ () => setOpen( ! open ) }>${ open ? 'Hide message' : 'Show message' }</button>
			${ 'scheduled' === a.state && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ cancel }>Cancel</button>` }
			${ ( 'sent' === a.state || 'cancelled' === a.state ) && html`<button type="button" class="st-btn st-btn--text-danger st-btn--sm" onClick=${ remove } aria-label=${ 'Delete ' + a.subject }><${ Icon } name="trash" size=${ 16 } /> Delete</button>` }
		</div>
		${ open && html`<p class="st-annrow__msg">${ a.message }</p>` }
	</li>`;
};

export const Announcements = () => {
	const [ data, setData ] = useState( null );
	const [ page, setPage ] = useState( 1 );
	const [ failed, setFailed ] = useState( '' );
	const load = ( p = page ) => get( 'announcements?page=' + p ).then( ( d ) => {
		setData( d );
		setFailed( '' );
	} ).catch( ( e ) => setFailed( e.message ) );
	useEffect( () => {
		load( page );
	}, [ page ] );
	const sending = data && data.items.some( ( a ) => 'sending' === a.state );
	useEffect( () => {
		if ( ! sending ) {
			return undefined;
		}
		const t = setInterval( () => load( page ), 20000 );
		return () => clearInterval( t );
	}, [ sending, page ] );
	return html`<div class="st-page">
		<header class="st-pagehead"><div>
			<h1 class="st-serif st-h1">Announcements</h1>
			<p class="st-muted">Send news to students and parents. It shows on their dashboard and goes by email.</p>
		</div></header>
		${ failed ? html`<section class="st-card"><p class="st-error">${ failed }</p><button type="button" class="st-btn st-btn--navy" onClick=${ () => load( page ) }>Try again</button></section>` : ! data ? html`<${ Spinner } />` : html`<div class="st-annwrap">
			<${ Write } data=${ data } onSent=${ () => ( 1 === page ? load( 1 ) : setPage( 1 ) ) } />
			<section class="st-card st-stack" aria-label="History">
				<h2 class="st-h2">History${ data.total ? ' (' + data.total + ')' : '' }</h2>
				${ data.items.length ? html`<ul class="st-annlist">${ data.items.map( ( a ) => html`<${ Item } key=${ a.id } a=${ a } onChange=${ ( n ) => setData( { ...data, items: data.items.map( ( x ) => ( x.id === n.id ? n : x ) ) } ) } onGone=${ () => load( page ) } />` ) }</ul>` : html`<p class="st-empty">No announcements yet. The ones you send or schedule appear here, with how many emails went out.</p>` }
				<${ Pager } page=${ page } pages=${ data.pages } onPage=${ setPage } label="Announcement pages" />
			</section>
		</div>` }
	</div>`;
};
