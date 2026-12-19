/**
 * AMK Studio: Messages (enquiries inbox, reviews waiting for approval, newsletter subscribers).
 */
import { html, useState, useEffect, useRef } from '../vendor/preact/standalone.module.js';
import { get, post, del } from './api.js';
import { Icon, Spinner, toast, toastError, TextInput, TextArea, Pager, Tabs, Chips, SearchBox, saveFile, narrow, toTop, useDebounced, go } from './ui.js';

const refreshBadges = ( onBadges ) => get( 'badges' ).then( onBadges ).catch( () => {} );

const TONE = { new: 'gold', replied: 'teal', closed: 'grey', pending: 'gold', publish: 'teal', draft: 'grey' };
const Pill = ( { status, children } ) => html`<span class=${ 'st-pill st-pill--' + ( TONE[ status ] || 'grey' ) }>${ children }</span>`;

/* ---------------------------------------------------------------------
 * Enquiries
 * ------------------------------------------------------------------- */
const VIEWS = [
	[ 'open', 'Needs a reply' ],
	[ 'replied', 'Replied' ],
	[ 'done', 'Done' ],
	[ 'all', 'All' ],
];

const ReplyForm = ( { e, onSent, onCancel } ) => {
	const [ subject, setSubject ] = useState( e.subject );
	const [ message, setMessage ] = useState( '' );
	const [ errs, setErrs ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const box = useRef();
	useEffect( () => {
		const t = box.current && box.current.querySelector( 'textarea' );
		if ( t ) {
			t.focus();
		}
	}, [] );
	const check = ( s, m ) => ( {
		subject: s.trim() ? ( s.length > 150 ? 'Keep the subject under 150 characters.' : '' ) : 'Give the email a subject.',
		message: m.trim().length > 1 ? '' : 'Write your reply before sending it.',
	} );
	const send = async ( ev ) => {
		ev.preventDefault();
		const c = check( subject, message );
		setErrs( c );
		if ( c.subject || c.message ) {
			return;
		}
		setBusy( true );
		try {
			const d = await post( 'enquiries/' + e.id + '/reply', { subject, message } );
			toast( d.message );
			onSent( d.enquiry );
		} catch ( er ) {
			if ( er.field ) {
				setErrs( { [ er.field ]: er.message } );
			} else {
				toastError( er );
			}
		}
		setBusy( false );
	};
	return html`<form class="st-reply" ref=${ box } onSubmit=${ send } novalidate>
		<h3 class="st-h3">Reply to ${ e.name || e.email }</h3>
		<${ TextInput } label="Subject" value=${ subject } error=${ errs.subject } max=${ 150 } onInput=${ ( v ) => {
			setSubject( v );
			setErrs( { ...errs, subject: check( v, message ).subject } );
		} } />
		<${ TextArea } label="Your reply" value=${ message } rows=${ 7 } max=${ 10000 } error=${ errs.message } hint=${ 'Sent from the website to ' + e.email + '. Their message is included below your reply.' + ( e.replyFrom ? ' If they answer, it goes to ' + e.replyFrom + '.' : '' ) } onInput=${ ( v ) => {
			setMessage( v );
			if ( errs.message ) {
				setErrs( { ...errs, message: check( subject, v ).message } );
			}
		} } />
		<div class="st-formfoot"><button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ onCancel }>Cancel</button><button type="submit" class="st-btn st-btn--navy st-btn--sm" disabled=${ busy }>${ busy ? 'Sending…' : 'Send reply' }</button></div>
	</form>`;
};

const Enquiry = ( { id, onChanged, onGone } ) => {
	const [ e, setE ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ replying, setReplying ] = useState( false );
	const head = useRef();
	useEffect( () => {
		setE( null );
		setFailed( '' );
		setReplying( false );
		get( 'enquiries/' + id ).then( async ( d ) => {
			setE( d );
			if ( head.current && narrow() ) {
				head.current.focus();
			}
			if ( d.unread ) {
				try {
					setE( ( await post( 'enquiries/' + id, { read: true } ) ).enquiry );
					onChanged();
				} catch ( er ) {
					/* Reading still works if marking fails. */
				}
			}
		} ).catch( ( er ) => setFailed( er.message ) );
	}, [ id ] );
	const update = async ( body, text ) => {
		try {
			const d = await post( 'enquiries/' + e.id, body );
			setE( d.enquiry );
			onChanged();
			toast( text, { undo: async () => {
				setE( ( await post( 'enquiries/' + e.id, d.before ) ).enquiry );
				onChanged();
			} } );
		} catch ( er ) {
			toastError( er );
		}
	};
	const remove = async () => {
		try {
			await del( 'enquiries/' + e.id );
			const back = e.id;
			onGone();
			toast( 'Enquiry deleted.', { undo: async () => {
				await post( 'enquiries/' + back + '/restore' );
				onChanged();
				go( 'messages/enquiries/' + back );
			} } );
		} catch ( er ) {
			toastError( er );
		}
	};
	return html`<aside class="st-pdetail" aria-label="Enquiry">
		<a class="st-back" href="#/messages"><${ Icon } name="back" size=${ 18 } /> All enquiries</a>
		${ failed && html`<p class="st-error" role="alert">${ failed }</p>` }
		${ ! e && ! failed && html`<${ Spinner } />` }
		${ e && html`<div class="st-stack">
			<div class="st-pdetail__who">
				<h2 class="st-serif st-h1s" tabIndex="-1" ref=${ head }>${ e.name || e.email }</h2>
				<a class="st-link" href=${ 'mailto:' + e.email }>${ e.email }</a>
				<span class="st-enq__meta"><${ Pill } status=${ e.status }>${ e.statusLabel }<//>${ e.topic && html`<span class="st-pill st-pill--navy">${ e.topic }</span>` }<span class="st-muted st-small">${ e.date }</span></span>
			</div>
			${ e.emailFailed && html`<p class="st-warn">The notification email about this enquiry could not be sent when it arrived. Check AMK Settings → Email delivery.</p>` }
			<dl class="st-fields">${ e.fields.map( ( [ k, v ] ) => html`<div><dt>${ k }</dt><dd>${ v }</dd></div>` ) }</dl>
			${ e.replies.length > 0 && html`<section aria-label="Replies sent"><h3 class="st-h3">Replies sent</h3>
				<ul class="st-replies">${ e.replies.map( ( r ) => html`<li><span class="st-muted st-small">${ r.by ? r.by + ' · ' : '' }${ r.date }</span><strong>${ r.subject }</strong><p>${ r.message }</p></li>` ) }</ul>
			</section>` }
			${ replying ? html`<${ ReplyForm } e=${ e } onCancel=${ () => setReplying( false ) } onSent=${ ( d ) => {
				setE( d );
				setReplying( false );
				onChanged();
			} } />` : html`<div class="st-enq__tools">
				<button type="button" class="st-btn st-btn--navy st-btn--sm" onClick=${ () => setReplying( true ) }>Reply</button>
				${ 'closed' !== e.status ? html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => update( { status: 'closed' }, 'Marked as done.' ) }><${ Icon } name="check" size=${ 16 } /> Mark done</button>` : html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => update( { status: 'new' }, 'Moved back to Needs a reply.' ) }>Needs a reply</button>` }
				<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => update( { read: false }, 'Marked as unread.' ) }>Mark unread</button>
				<span class="st-grow"></span>
				<button type="button" class="st-btn st-btn--text-danger" onClick=${ remove }>Delete</button>
			</div>` }
		</div>` }
	</aside>`;
};

const Enquiries = ( { id, onBadges, onCounts } ) => {
	const [ view, setView ] = useState( 'open' );
	const [ typed, setTyped ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ tick, setTick ] = useState( 0 );
	const search = useDebounced( typed, 350 );
	useEffect( () => setPage( 1 ), [ search, view ] );
	useEffect( () => {
		let live = true;
		get( 'enquiries?view=' + view + '&search=' + encodeURIComponent( search ) + '&page=' + page ).then( ( d ) => {
			if ( live ) {
				setData( d );
				setFailed( '' );
				onCounts( d.counts );
			}
		} ).catch( ( e ) => live && setFailed( e.message ) );
		return () => {
			live = false;
		};
	}, [ view, search, page, tick ] );
	useEffect( () => {
		if ( id && narrow() ) {
			toTop();
		}
	}, [ id ] );
	const changed = () => {
		setTick( ( t ) => t + 1 );
		refreshBadges( onBadges );
	};
	const counts = data ? data.counts : {};
	const empty = {
		open: 'No enquiries need a reply. New messages from the contact form appear here.',
		replied: 'No replied enquiries.',
		done: 'Nothing marked as done yet.',
		all: 'No enquiries yet. Messages from the website\'s contact form appear here.',
	};
	return html`<div class=${ 'st-people' + ( id ? ' is-detail' : '' ) }>
		<section class="st-plist" aria-label="Enquiries">
			<div class="st-toolbar">
				<${ Chips } label="Show" value=${ view } onPick=${ setView } chips=${ VIEWS.map( ( [ k, l ] ) => ( { key: k, label: l, count: 'all' === k ? undefined : counts[ k ] } ) ) } />
				<${ SearchBox } label="Search enquiries" value=${ typed } onInput=${ setTyped } placeholder="Search by name, email or words" />
			</div>
			${ failed && html`<p class="st-card st-error" role="alert">${ failed }</p>` }
			${ ! data && ! failed && html`<${ Spinner } />` }
			${ data && ( data.rows.length ? html`<ul class="st-card st-card--flush st-enqs">${ data.rows.map( ( r ) => html`<li><a href=${ '#/messages/enquiries/' + r.id } class=${ 'st-enq' + ( r.unread ? ' is-unread' : '' ) + ( r.id === id ? ' is-on' : '' ) } aria-current=${ r.id === id ? 'true' : null }>
				<span class="st-enq__top">${ r.unread && html`<span class="st-dot st-dot--gold" aria-hidden="true"></span>` }<strong>${ r.name || r.email }</strong>${ r.unread && html`<span class="st-sr"> (unread)</span>` }<span class="st-grow"></span><span class="st-muted st-small">${ r.date }</span></span>
				<span class="st-enq__meta">${ r.topic && html`<span class="st-small">${ r.topic }</span>` }<${ Pill } status=${ r.status }>${ r.statusLabel }<//></span>
				<span class="st-muted st-small st-enq__ex">${ r.excerpt }</span>
			</a></li>` ) }</ul>` : html`<p class="st-card st-empty">${ search ? 'No enquiries match "' + search + '".' : empty[ view ] }</p>` ) }
			${ data && html`<${ Pager } page=${ data.page } pages=${ data.pages } onPage=${ setPage } label="Enquiry pages" />` }
		</section>
		${ id ? html`<${ Enquiry } key=${ id } id=${ id } onChanged=${ changed } onGone=${ () => {
			changed();
			go( 'messages' );
		} } />` : html`<aside class="st-pdetail st-pdetail--hint" aria-label="Enquiry"><${ Icon } name="messages" size=${ 32 } /><p class="st-muted">Choose an enquiry to read it and reply.</p></aside>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Reviews
 * ------------------------------------------------------------------- */
const RSTATUS = [
	[ 'pending', 'Waiting for approval' ],
	[ 'publish', 'On the website' ],
	[ 'draft', 'Hidden' ],
];

const Review = ( { r, canApprove, onSaved } ) => {
	const [ edit, setEdit ] = useState( false );
	const [ f, setF ] = useState( { name: r.name, role: r.role, text: r.text } );
	const [ errs, setErrs ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const check = ( v ) => ( {
		name: v.name.trim() ? '' : 'Type the reviewer\'s name.',
		text: v.text.trim().length > 1 ? '' : 'The review needs some text.',
	} );
	const send = async ( body, text ) => {
		setBusy( true );
		try {
			const d = await post( 'reviews/' + r.id, body );
			onSaved( d.review );
			setEdit( false );
			toast( text, { undo: async () => onSaved( ( await post( 'reviews/' + r.id, d.before ) ).review ) } );
		} catch ( e ) {
			if ( e.field ) {
				setErrs( { [ e.field ]: e.message } );
			} else {
				toastError( e );
			}
		}
		setBusy( false );
	};
	const save = ( ev ) => {
		ev.preventDefault();
		const c = check( f );
		setErrs( c );
		if ( ! c.name && ! c.text ) {
			send( f, 'Review saved.' );
		}
	};
	return html`<li class="st-review">
		<div class="st-review__top"><strong>${ r.name }</strong>${ r.role && html`<span class="st-muted st-small">${ r.role }</span>` }<span class="st-grow"></span><${ Pill } status=${ r.status }>${ r.statusLabel }<//></div>
		<span class="st-muted st-small">${ r.rating ? html`<span aria-label=${ r.rating + ' out of 5 stars' }>${ '★'.repeat( r.rating ) }${ '☆'.repeat( 5 - r.rating ) }</span> · ` : '' }${ r.fromSite ? 'Sent from the website form' : 'Added by staff' } · ${ r.date }</span>
		${ edit ? html`<form class="st-stack" onSubmit=${ save } novalidate>
			<${ TextInput } label="Name" value=${ f.name } error=${ errs.name } max=${ 80 } onInput=${ ( v ) => {
				const n = { ...f, name: v };
				setF( n );
				setErrs( check( n ) );
			} } />
			<${ TextInput } label="About them" optional value=${ f.role } max=${ 80 } hint="For example: Parent of a Year 11 student." onInput=${ ( v ) => setF( { ...f, role: v } ) } />
			<${ TextArea } label="Review" value=${ f.text } rows=${ 5 } max=${ 3000 } error=${ errs.text } hint="Fix typos only. Don't change what the person said." onInput=${ ( v ) => {
				const n = { ...f, text: v };
				setF( n );
				setErrs( check( n ) );
			} } />
			<div class="st-formfoot"><button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => {
				setEdit( false );
				setF( { name: r.name, role: r.role, text: r.text } );
				setErrs( {} );
			} }>Cancel</button><button type="submit" class="st-btn st-btn--navy st-btn--sm" disabled=${ busy }>Save</button></div>
		</form>` : html`<blockquote class="st-review__text">${ r.text }</blockquote>
		<div class="st-review__tools">
			${ 'publish' !== r.status && html`<button type="button" class="st-btn st-btn--navy st-btn--sm" disabled=${ busy || ! canApprove } onClick=${ () => send( { status: 'publish' }, 'Approved. The review now shows on the website.' ) }><${ Icon } name="check" size=${ 16 } /> Approve<span class="st-sr"> the review from ${ r.name }</span></button>` }
			${ 'draft' !== r.status && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy || ! canApprove } onClick=${ () => send( { status: 'draft' }, 'Hidden. It no longer shows on the website.' ) }>Hide<span class="st-sr"> the review from ${ r.name }</span></button>` }
			<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => setEdit( true ) }>Edit<span class="st-sr"> the review from ${ r.name }</span></button>
		</div>` }
	</li>`;
};

const Reviews = ( { onBadges, onCounts } ) => {
	const [ status, setStatus ] = useState( 'pending' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ tick, setTick ] = useState( 0 );
	useEffect( () => setPage( 1 ), [ status ] );
	useEffect( () => {
		get( 'reviews?status=' + status + '&page=' + page ).then( ( d ) => {
			setData( d );
			onCounts( d.counts );
		} ).catch( toastError );
	}, [ status, page, tick ] );
	const saved = () => {
		setTick( ( t ) => t + 1 );
		refreshBadges( onBadges );
	};
	const counts = data ? data.counts : {};
	const empty = {
		pending: 'No reviews are waiting. When someone sends a review from the website, it waits here until it is approved.',
		publish: 'No reviews are on the website yet.',
		draft: 'No hidden reviews.',
	};
	return html`<div class="st-page st-page--tight">
		<${ Chips } label="Show" value=${ status } onPick=${ setStatus } chips=${ RSTATUS.map( ( [ k, l ] ) => ( { key: k, label: l, count: counts[ k ] } ) ) } />
		${ data && ! data.canApprove && html`<p class="st-note">You can fix typos, but your account cannot approve or hide reviews. An administrator can allow it in AMK Settings → Site Manager.</p>` }
		${ ! data ? html`<${ Spinner } />` : data.rows.length ? html`<ul class="st-reviews">${ data.rows.map( ( r ) => html`<${ Review } key=${ r.id + r.status } r=${ r } canApprove=${ data.canApprove } onSaved=${ saved } />` ) }</ul>` : html`<p class="st-card st-empty">${ empty[ status ] }</p>` }
		${ data && html`<${ Pager } page=${ data.page } pages=${ data.pages } onPage=${ setPage } label="Review pages" />` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Newsletter subscribers
 * ------------------------------------------------------------------- */
const Subscribers = ( { onCounts } ) => {
	const [ typed, setTyped ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ tick, setTick ] = useState( 0 );
	const search = useDebounced( typed, 350 );
	useEffect( () => setPage( 1 ), [ search ] );
	useEffect( () => {
		get( 'subscribers?search=' + encodeURIComponent( search ) + '&page=' + page ).then( ( d ) => {
			setData( d );
			if ( ! search ) {
				onCounts( { subscribers: d.total } );
			}
		} ).catch( toastError );
	}, [ search, page, tick ] );
	const remove = async ( s ) => {
		try {
			await del( 'subscribers/' + s.id );
			setTick( ( t ) => t + 1 );
			toast( s.email + ' removed from the list.', { undo: async () => {
				await post( 'subscribers/' + s.id + '/restore' );
				setTick( ( t ) => t + 1 );
			} } );
		} catch ( e ) {
			toastError( e );
		}
	};
	const exportCsv = async () => {
		try {
			const d = await get( 'subscribers/export' );
			saveFile( d.filename, d.csv );
			toast( 'Downloaded ' + d.count + ( 1 === d.count ? ' subscriber.' : ' subscribers.' ) );
		} catch ( e ) {
			toastError( e );
		}
	};
	return html`<div class="st-page st-page--tight">
		<div class="st-toolbar__row">
			<${ SearchBox } label="Search subscribers by email" value=${ typed } onInput=${ setTyped } placeholder="Search by email" />
			<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ exportCsv }><${ Icon } name="download" size=${ 16 } /> Download list (CSV)</button>
		</div>
		<p class="st-muted st-small">People who joined the newsletter on the website or at checkout. Use the CSV with your email service.</p>
		${ ! data ? html`<${ Spinner } />` : data.rows.length ? html`<ul class="st-card st-card--flush st-subs">${ data.rows.map( ( s ) => html`<li>
			<span class="st-subs__who"><strong>${ s.email }</strong><span class="st-muted st-small">${ s.source } · ${ s.date }</span></span>
			<button type="button" class="st-btn st-btn--text-danger" onClick=${ () => remove( s ) }>Remove<span class="st-sr"> ${ s.email }</span></button>
		</li>` ) }</ul>` : html`<p class="st-card st-empty">${ search ? 'No subscribers match "' + search + '".' : 'No subscribers yet. People who join the newsletter appear here.' }</p>` }
		${ data && html`<${ Pager } page=${ data.page } pages=${ data.pages } onPage=${ setPage } label="Subscriber pages" />` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * The screen
 * ------------------------------------------------------------------- */
export const Messages = ( { parts, onBadges } ) => {
	const tab = [ 'reviews', 'subscribers' ].includes( parts[ 0 ] ) ? parts[ 0 ] : 'enquiries';
	const id = 'enquiries' === parts[ 0 ] && /^\d+$/.test( parts[ 1 ] || '' ) ? parseInt( parts[ 1 ], 10 ) : 0;
	const [ counts, setCounts ] = useState( {} );
	const merge = ( c ) => setCounts( ( o ) => ( { ...o, ...c } ) );
	const tabs = [
		{ key: 'enquiries', label: 'Enquiries', count: counts.open },
		{ key: 'reviews', label: 'Reviews', count: counts.pending },
		{ key: 'subscribers', label: 'Subscribers' },
	];
	useEffect( () => {
		get( 'reviews?status=pending' ).then( ( d ) => merge( d.counts ) ).catch( () => {} );
	}, [] );
	return html`<div class="st-messages">
		<header class="st-pagehead st-messages__head">
			<div><h1 class="st-serif st-h1">Messages</h1><p class="st-muted">Enquiries from the contact form, reviews waiting for approval and newsletter subscribers.</p></div>
		</header>
		<div class="st-messages__tabs"><${ Tabs } label="Messages" idBase="st-msg" value=${ tab } tabs=${ tabs } onPick=${ ( k ) => go( 'enquiries' === k ? 'messages' : 'messages/' + k ) } /></div>
		<div id="st-msg-panel" role="tabpanel" aria-labelledby=${ 'st-msg-tab-' + tab }>
			${ 'enquiries' === tab && html`<${ Enquiries } id=${ id } onBadges=${ onBadges } onCounts=${ merge } />` }
			${ 'reviews' === tab && html`<${ Reviews } onBadges=${ onBadges } onCounts=${ merge } />` }
			${ 'subscribers' === tab && html`<${ Subscribers } onCounts=${ merge } />` }
		</div>
	</div>`;
};
