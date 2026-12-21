/**
 * AMK Studio: Orders & payments (orders, refunds, receipts, notes, subscriptions,
 * payment reminders, membership plans, discount codes, payment connections).
 */
import { html, useState, useEffect } from '../vendor/preact/standalone.module.js';
import { get, post, del } from './api.js';
import { Icon, Spinner, toast, toastError, confirmBox, TextInput, TextArea, Select, Choices, Toggle, Tabs, Chips, SearchBox, Pager, useDebounced, go } from './ui.js';

const TABS = [
	{ key: 'list', label: 'Orders' },
	{ key: 'subscriptions', label: 'Subscriptions' },
	{ key: 'plans', label: 'Membership plans' },
	{ key: 'coupons', label: 'Discount codes' },
	{ key: 'payments', label: 'Payment connections' },
];

const PRICE = /^£?\s*\d{1,4}(\.\d{1,2})?\s*$/;
const num = ( v ) => parseFloat( String( v ).replace( /[£\s]/g, '' ) );
const money = ( v ) => '£' + ( Number.isInteger( v ) ? String( v ) : v.toFixed( 2 ) );

const Pill = ( { tone, children } ) => html`<span class=${ 'st-pill st-pill--' + ( tone || 'grey' ) }>${ children }</span>`;

const Failed = ( { text, onRetry } ) => html`<section class="st-card"><p class="st-error">${ text }</p><button type="button" class="st-btn st-btn--navy" onClick=${ onRetry }>Try again</button></section>`;

/* ---------------------------------------------------------------------
 * Orders list
 * ------------------------------------------------------------------- */
const OrderList = () => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ filter, setFilter ] = useState( 'all' );
	const [ search, setSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const q = useDebounced( search, 300 );
	const load = () => get( 'orders?filter=' + filter + '&page=' + page + '&search=' + encodeURIComponent( q ) ).then( ( d ) => {
		setData( d );
		setFailed( '' );
	} ).catch( ( e ) => setFailed( e.message ) );
	useEffect( () => {
		load();
	}, [ filter, page, q ] );
	useEffect( () => setPage( 1 ), [ filter, q ] );
	if ( failed ) {
		return html`<${ Failed } text=${ failed } onRetry=${ load } />`;
	}
	if ( ! data ) {
		return html`<${ Spinner } />`;
	}
	const chips = Object.entries( data.filters ).map( ( [ k, v ] ) => ( { key: k, label: v, count: data.counts[ k ] } ) );
	return html`<div class="st-stack">
		${ data.failedRenewals > 0 && html`<section class="st-card st-due" aria-label="Failed membership payments">
			<div><strong>${ data.failedRenewals } membership ${ 1 === data.failedRenewals ? 'payment' : 'payments' } failed</strong><p class="st-muted st-small">The membership is on hold until it is paid.</p></div>
			<a class="st-btn st-btn--gold" href="#/orders/subscriptions/failed">Send payment reminders</a>
		</section>` }
		<div class="st-toolbar">
			<${ SearchBox } label="Search orders" value=${ search } onInput=${ setSearch } placeholder="Search by name, email or order number" />
			<${ Chips } label="Show" chips=${ chips } value=${ filter } onPick=${ setFilter } />
		</div>
		${ data.orders.length ? html`<section class="st-card">
			<ul class="st-olist">${ data.orders.map( ( o ) => html`<li><a class="st-orow" href=${ '#/orders/' + o.id }>
				<span class="st-orow__main"><strong>#${ o.number } · ${ o.customer }</strong><span class="st-muted st-small">${ o.items }${ o.renewal ? ' · membership renewal' : '' }</span></span>
				<span class="st-orow__side"><span class="st-orow__total">${ o.total }</span><span class="st-muted st-small">${ o.date }</span><${ Pill } tone=${ o.tone }>${ o.statusLabel }<//></span>
			</a></li>` ) }</ul>
			<${ Pager } page=${ page } pages=${ data.pages } onPage=${ setPage } label="Order pages" />
		</section>` : html`<section class="st-card"><p class="st-empty">${ q ? 'No orders match "' + q + '".' : 'all' === filter ? 'No orders yet. When someone buys a resource, a masterclass place or the membership, the order shows here.' : 'No orders here.' }</p></section>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Order detail
 * ------------------------------------------------------------------- */
const Refund = ( { o, onDone } ) => {
	const [ kind, setKind ] = useState( 'full' );
	const [ amount, setAmount ] = useState( '' );
	const [ reason, setReason ] = useState( '' );
	const [ restock, setRestock ] = useState( true );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const check = ( v ) => {
		if ( 'full' === kind ) {
			return '';
		}
		if ( ! PRICE.test( v ) || num( v ) <= 0 ) {
			return 'Type the amount to refund in pounds, e.g. 4.99.';
		}
		if ( num( v ) > o.remaining + 0.001 ) {
			return 'You can refund up to ' + o.remainingText + ' on this order.';
		}
		return '';
	};
	const go2 = async () => {
		const bad = check( amount );
		setErr( bad );
		if ( bad ) {
			return;
		}
		const value = 'full' === kind ? o.remainingText : money( num( amount ) );
		const yes = await confirmBox( {
			title: 'Refund ' + value + ' to ' + o.customer + '?',
			text: ( o.gatewayRefunds ? 'The money goes back through ' + ( o.method || 'the payment provider' ) + '. ' : 'Studio can\'t send this money back automatically for this order: it records the refund, and you send the money back yourself. ' ) + 'A refund can\'t be undone.',
			yes: 'Refund ' + value,
			danger: true,
		} );
		if ( ! yes ) {
			return;
		}
		setBusy( true );
		try {
			const n = await post( 'orders/' + o.id + '/refund', { full: 'full' === kind, amount, reason, restock } );
			onDone( n );
			setAmount( '' );
			setReason( '' );
			toast( n.viaApi ? 'Refunded ' + value + '. The money is on its way back to the customer.' : 'Refund of ' + value + ' recorded. Remember to send the money back yourself.', { seconds: 8 } );
		} catch ( e ) {
			if ( 'amount' === e.field ) {
				setErr( e.message );
			}
			toastError( e );
		}
		setBusy( false );
	};
	return html`<section class="st-card st-stack" aria-label="Refund">
		<h2 class="st-h2">Refund</h2>
		<p class="st-small">${ o.gatewayRefunds ? html`The money goes back to the customer through <strong>${ o.method }</strong>.` : html`This order can't be refunded automatically${ o.method ? ' (' + o.method + ')' : '' }: Studio records the refund, and you send the money back yourself.` }</p>
		<${ Choices } label="How much?" name="refund" value=${ kind } onChange=${ ( v ) => {
			setKind( v );
			setErr( '' );
		} } options=${ [ { value: 'full', label: 'Full refund', desc: o.remainingText + ( o.refunded ? ' (what is left)' : '' ) }, { value: 'part', label: 'Part refund', desc: 'Choose the amount.' } ] } />
		${ 'part' === kind && html`<${ TextInput } label="Amount (£)" inputMode="decimal" value=${ amount } onInput=${ ( v ) => {
			setAmount( v );
			setErr( check( v ) );
		} } error=${ err } hint=${ 'In pounds, up to ' + o.remainingText + '.' } />` }
		<${ TextInput } label="Reason" optional=${ true } value=${ reason } onInput=${ setReason } max=${ 200 } hint="Kept with the order. The customer sees it on their receipt." />
		${ 'full' === kind && o.hasStock && html`<${ Toggle } label="Give the place back, so someone else can book it" checked=${ restock } onChange=${ setRestock } />` }
		<button type="button" class="st-btn st-btn--danger st-self-start" onClick=${ go2 } disabled=${ busy }>${ busy ? 'Refunding…' : 'Refund' }</button>
	</section>`;
};

const OrderDetail = ( { id } ) => {
	const [ o, setO ] = useState( null );
	const [ missing, setMissing ] = useState( '' );
	const [ note, setNote ] = useState( '' );
	const [ noteErr, setNoteErr ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	useEffect( () => {
		get( 'orders/' + id ).then( setO ).catch( ( e ) => setMissing( e.message ) );
	}, [ id ] );
	if ( missing ) {
		return html`<section class="st-card"><p class="st-error">${ missing }</p><a class="st-btn st-btn--navy" href="#/orders">Back to orders</a></section>`;
	}
	if ( ! o ) {
		return html`<${ Spinner } />`;
	}
	const receipt = async () => {
		setBusy( 'receipt' );
		try {
			setO( await post( 'orders/' + id + '/receipt' ) );
			toast( 'Receipt emailed to ' + o.email + '.' );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( '' );
	};
	const addNote = async ( e ) => {
		e.preventDefault();
		if ( ! note.trim() ) {
			setNoteErr( 'Write the note first.' );
			return;
		}
		setBusy( 'note' );
		try {
			setO( await post( 'orders/' + id + '/note', { note } ) );
			setNote( '' );
			setNoteErr( '' );
			toast( 'Note added. Only people who run the website can see it.' );
		} catch ( er ) {
			setNoteErr( er.field ? er.message : '' );
			toastError( er );
		}
		setBusy( '' );
	};
	return html`<div class="st-stack">
		<a class="st-back st-back--always" href="#/orders"><${ Icon } name="back" size=${ 18 } /> All orders</a>
		<div class="st-spread st-ohead">
			<div><h2 class="st-h2">Order #${ o.number }</h2><p class="st-muted st-small">${ o.date }${ o.paidOn ? ' · paid ' + o.paidOn : '' }${ o.method ? ' · ' + o.method : '' }</p></div>
			<${ Pill } tone=${ o.tone }>${ o.statusLabel }<//>
		</div>
		<div class="st-odetail">
			<div class="st-stack">
				<section class="st-card st-stack" aria-label="What was bought">
					<h3 class="st-h3">What was bought</h3>
					<div class="st-tablewrap"><table class="st-table st-otable">
						<thead><tr><th scope="col">Item</th><th scope="col">Qty</th><th scope="col">Price</th></tr></thead>
						<tbody>${ o.lines.map( ( l ) => html`<tr><th scope="row">${ l.name }</th><td>${ l.qty }</td><td>${ l.total }</td></tr>` ) }</tbody>
						<tfoot>
							<tr><th scope="row" colspan="2">Total</th><td><strong>${ o.total }</strong></td></tr>
							${ o.refunded && html`<tr><th scope="row" colspan="2">Refunded</th><td>−${ o.refunded }</td></tr>` }
						</tfoot>
					</table></div>
					${ o.subscription > 0 && html`<p class="st-muted st-small">Payment for a membership. <a href="#/orders/subscriptions">See subscriptions</a></p>` }
				</section>
				${ o.canRefund ? html`<${ Refund } o=${ o } onDone=${ setO } />` : html`<section class="st-card"><p class="st-muted st-small">${ 'refunded' === o.status ? 'This order has been refunded in full.' : 'Only paid orders can be refunded.' }</p></section>` }
				${ o.refunds.length > 0 && html`<section class="st-card st-stack" aria-label="Refunds">
					<h3 class="st-h3">Refunds</h3>
					<ul class="st-plainlist">${ o.refunds.map( ( r ) => html`<li><strong>${ r.amount }</strong> · ${ r.when }${ r.by ? ' · by ' + r.by : '' }${ r.reason ? ' · "' + r.reason + '"' : '' }${ r.money ? '' : ' · recorded only' }</li>` ) }</ul>
				</section>` }
			</div>
			<div class="st-stack">
				<section class="st-card st-stack" aria-label="Customer">
					<h3 class="st-h3">Customer</h3>
					<p><strong>${ o.customer }</strong><br /><a href=${ 'mailto:' + o.email }>${ o.email }</a>${ o.phone && html`<br />${ o.phone }` }</p>
					${ o.studentRoute && html`<a class="st-link" href=${ '#/' + o.studentRoute }>Open their student page</a>` }
					<button type="button" class="st-btn st-btn--ghost st-self-start" onClick=${ receipt } disabled=${ ! o.canReceipt || !! busy }>${ 'receipt' === busy ? 'Sending…' : 'Resend receipt' }</button>
				</section>
				<form class="st-card st-stack" onSubmit=${ addNote } aria-label="Private notes" novalidate>
					<h3 class="st-h3">Notes</h3>
					<${ TextArea } label="Add a private note" value=${ note } onInput=${ ( v ) => {
						setNote( v );
						setNoteErr( '' );
					} } error=${ noteErr } rows=${ 3 } max=${ 1000 } hint="Only people who run the website see it." />
					<button type="submit" class="st-btn st-btn--navy st-self-start" disabled=${ !! busy }>${ 'note' === busy ? 'Adding…' : 'Add note' }</button>
					${ o.notes.length ? html`<ul class="st-notes">${ o.notes.map( ( n ) => html`<li class=${ n.customer ? 'is-customer' : '' }><p>${ n.text }</p><span class="st-muted st-small">${ n.when }${ n.by ? ' · ' + n.by : '' }${ n.customer ? ' · sent to the customer' : '' }</span></li>` ) }</ul>` : html`<p class="st-muted st-small">No notes yet.</p>` }
				</form>
			</div>
		</div>
	</div>`;
};

/* ---------------------------------------------------------------------
 * Subscriptions
 * ------------------------------------------------------------------- */
const SubRow = ( { s, onChange } ) => {
	const [ busy, setBusy ] = useState( false );
	const remind = async () => {
		setBusy( true );
		try {
			onChange( await post( 'subscriptions/' + s.id + '/remind' ) );
			toast( 'Payment reminder emailed to ' + s.email + '.' );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	return html`<li class="st-srow">
		<div class="st-srow__top">
			<span class="st-srow__who"><strong>${ s.customer }</strong><span class="st-muted st-small">${ s.email }</span></span>
			<${ Pill } tone=${ s.tone }>${ s.statusLabel }<//>
		</div>
		<p class="st-small">${ s.plan }${ s.price ? ' · ' + s.price : '' }${ s.started ? ' · since ' + s.started : '' }${ s.next ? ' · next payment ' + s.next : '' }</p>
		${ s.failedOrder && html`<div class="st-srow__fail">
			<p class="st-small">Payment of <strong>${ s.failedOrder.amount }</strong> failed on ${ s.failedOrder.date }.${ s.reminded ? ' ' + s.reminded + '.' : '' }</p>
			<div class="st-srow__tools">
				<button type="button" class="st-btn st-btn--gold st-btn--sm" onClick=${ remind } disabled=${ busy }>${ busy ? 'Sending…' : 'Send payment reminder' }</button>
				<a class="st-btn st-btn--ghost st-btn--sm" href=${ '#/orders/' + s.failedOrder.id }>Open the order</a>
			</div>
		</div>` }
		${ s.studentRoute && html`<a class="st-link st-small" href=${ '#/' + s.studentRoute }>Student page</a>` }
	</li>`;
};

const Subscriptions = ( { first } ) => {
	const [ filter, setFilter ] = useState( first || 'all' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const load = () => get( 'subscriptions?filter=' + filter + '&page=' + page ).then( ( d ) => {
		setData( d );
		setFailed( '' );
	} ).catch( ( e ) => setFailed( e.message ) );
	useEffect( () => {
		load();
	}, [ filter, page ] );
	useEffect( () => setPage( 1 ), [ filter ] );
	if ( failed ) {
		return html`<${ Failed } text=${ failed } onRetry=${ load } />`;
	}
	if ( ! data ) {
		return html`<${ Spinner } />`;
	}
	if ( ! data.available ) {
		return html`<section class="st-card st-stack">
			<h2 class="st-h2">Subscriptions are in Stripe</h2>
			<p>Your membership is billed by ${ data.label }. See members, failed payments and retries in your Stripe dashboard.</p>
			<a class="st-btn st-btn--navy st-self-start" href=${ data.stripe } target="_blank" rel="noopener">Open Stripe subscriptions <${ Icon } name="external" size=${ 16 } /></a>
		</section>`;
	}
	const chips = Object.entries( data.filters ).map( ( [ k, v ] ) => ( { key: k, label: v, count: data.counts[ k ] } ) );
	return html`<div class="st-stack">
		<${ Chips } label="Show" chips=${ chips } value=${ filter } onPick=${ setFilter } />
		${ ( 'failed' === filter || data.counts.failed > 0 ) && html`<p class="st-note"><span><strong>About retries:</strong> ${ data.retry }</span></p>` }
		${ data.rows.length ? html`<section class="st-card"><ul class="st-slist">${ data.rows.map( ( s ) => html`<${ SubRow } key=${ s.id } s=${ s } onChange=${ ( n ) => setData( { ...data, rows: data.rows.map( ( x ) => ( x.id === n.id ? n : x ) ) } ) } />` ) }</ul>
			<${ Pager } page=${ page } pages=${ data.pages } onPage=${ setPage } label="Subscription pages" /></section>` : html`<section class="st-card"><p class="st-empty">${ 'failed' === filter ? 'No failed payments. Every membership is paid up.' : 'all' === filter ? 'No memberships yet. When someone joins, their subscription shows here.' : 'None here.' }</p></section>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Membership plans
 * ------------------------------------------------------------------- */
const planForm = ( p ) => ( { name: p.name, price: p.price, period: p.period || 'month', includes: p.includes, published: p.published } );
const planErrors = ( f ) => {
	const e = {};
	if ( ! f.name.trim() ) {
		e.name = 'Give the plan a name, e.g. "AMK Student Membership".';
	}
	if ( ! PRICE.test( String( f.price ) ) || num( f.price ) <= 0 ) {
		e.price = 'Type the price in pounds, e.g. 49.';
	} else if ( num( f.price ) > 999.99 ) {
		e.price = 'The price must be £999.99 or less.';
	}
	if ( f.includes.length > 600 ) {
		e.includes = 'Keep "What it includes" under 600 characters.';
	}
	return e;
};

const PlanCard = ( { p, periods, onSaved, isNew, onCancel } ) => {
	const [ f, setF ] = useState( planForm( p ) );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( k, v ) => {
		const n = { ...f, [ k ]: v };
		setF( n );
		setErr( ( e ) => ( { ...e, [ k ]: planErrors( n )[ k ] || '' } ) );
	};
	const save = async ( e ) => {
		e.preventDefault();
		const bad = planErrors( f );
		setErr( bad );
		if ( Object.keys( bad ).length ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		if ( ! isNew && p.members > 0 && p.price && Math.abs( num( f.price ) - num( p.price ) ) > 0.001 ) {
			const yes = await confirmBox( {
				title: 'Change the price to ' + money( num( f.price ) ) + '?',
				text: 'The new price is for people who join from now on. The ' + p.members + ( 1 === p.members ? ' person who already pays keeps' : ' people who already pay keep' ) + ' paying £' + p.price.replace( /\.00$/, '' ) + ' each time. To change their price they would need to cancel and join again.',
				yes: 'Change the price',
			} );
			if ( ! yes ) {
				return;
			}
		}
		setBusy( true );
		try {
			const n = isNew ? await post( 'plans', f ) : await post( 'plans/' + p.id, f );
			onSaved( n );
			if ( ! isNew ) {
				setF( planForm( n ) );
			}
			toast( isNew ? 'Plan added.' : 'Plan saved.' );
		} catch ( er ) {
			if ( er.field ) {
				setErr( { [ er.field ]: er.message } );
			}
			toastError( er );
		}
		setBusy( false );
	};
	return html`<form class="st-card st-stack st-plan" onSubmit=${ save } novalidate aria-label=${ isNew ? 'New plan' : p.name }>
		<div class="st-spread">
			<h3 class="st-h3">${ isNew ? 'New plan' : p.name }</h3>
			${ ! isNew && html`<span class="st-plan__pills">${ p.main && html`<${ Pill } tone="navy">Sold by the "Join" buttons<//>` }<${ Pill } tone=${ p.published ? 'teal' : 'grey' }>${ p.published ? 'On sale' : 'Off' }<//></span>` }
		</div>
		${ ! isNew && html`<p class="st-muted st-small">${ p.members } ${ 1 === p.members ? 'person pays' : 'people pay' } for this plan now${ p.otherPrice ? ' (' + p.otherPrice + ' at an older price)' : '' }.</p>` }
		<${ TextInput } label="Plan name" value=${ f.name } onInput=${ ( v ) => set( 'name', v ) } error=${ err.name } max=${ 120 } />
		<div class="st-two">
			<${ TextInput } label="Price (£)" inputMode="decimal" value=${ f.price } onInput=${ ( v ) => set( 'price', v ) } error=${ err.price } placeholder="49" />
			<${ Select } label="How often they pay" value=${ f.period } onChange=${ ( v ) => set( 'period', v ) } options=${ periods } />
		</div>
		<${ TextArea } label="What it includes" optional=${ true } value=${ f.includes } onInput=${ ( v ) => set( 'includes', v ) } error=${ err.includes } rows=${ 3 } max=${ 600 } hint="Shown with the price on the website. {session} shows the class length from Settings." />
		<${ Toggle } label="On sale (people can join this plan)" checked=${ f.published } onChange=${ ( v ) => set( 'published', v ) } hint=${ p.main ? 'This plan is sold by the website\'s "Join" buttons, so it stays on sale.' : '' } />
		${ err.published && html`<p class="st-field__error" role="alert">${ err.published }</p>` }
		${ ! isNew && p.members > 0 && html`<p class="st-warn st-small">A new price only applies to people who join after you save. People who already pay keep their current price.</p>` }
		<div class="st-formfoot">
			${ isNew && html`<button type="button" class="st-btn st-btn--ghost" onClick=${ onCancel }>Cancel</button>` }
			<span class="st-grow"></span>
			<button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : isNew ? 'Add plan' : 'Save plan' }</button>
		</div>
	</form>`;
};

const Plans = () => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ adding, setAdding ] = useState( false );
	const load = () => get( 'plans' ).then( ( d ) => {
		setData( d );
		setFailed( '' );
	} ).catch( ( e ) => setFailed( e.message ) );
	useEffect( () => {
		load();
	}, [] );
	if ( failed ) {
		return html`<${ Failed } text=${ failed } onRetry=${ load } />`;
	}
	if ( ! data ) {
		return html`<${ Spinner } />`;
	}
	return html`<div class="st-stack">
		<div class="st-toolbar__row st-spread">
			<p class="st-muted">The membership people pay for every month, term or year. Members get the live class, paid courses and their private folder.</p>
			${ ! adding && html`<button type="button" class="st-btn st-btn--gold" onClick=${ () => setAdding( true ) }><${ Icon } name="plus" size=${ 18 } /> Add a plan</button>` }
		</div>
		${ data.note && html`<p class="st-warn">${ data.note }</p>` }
		${ adding && html`<${ PlanCard } isNew=${ true } p=${ { name: '', price: '', period: 'term', includes: '', published: false, members: 0 } } periods=${ data.periods } onSaved=${ () => {
			setAdding( false );
			load();
		} } onCancel=${ () => setAdding( false ) } />` }
		<div class="st-plans">${ data.plans.map( ( p ) => html`<${ PlanCard } key=${ p.id } p=${ p } periods=${ data.periods } onSaved=${ ( n ) => setData( { ...data, plans: data.plans.map( ( x ) => ( x.id === n.id ? n : x ) ) } ) } />` ) }</div>
		${ ! data.plans.length && ! adding && html`<section class="st-card"><p class="st-empty">No membership plan yet. Add one so people can join.</p></section>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Discount codes
 * ------------------------------------------------------------------- */
const blankCoupon = () => ( { code: '', type: 'percent', amount: '', expires: '', usageLimit: '', productIds: [] } );
const couponForm = ( c ) => ( { code: c.code, type: c.type, amount: c.amount, expires: c.expires, usageLimit: c.usageLimit, productIds: c.productIds } );
const couponErrors = ( f, today, original ) => {
	const e = {};
	if ( ! /^[A-Za-z0-9_-]{3,30}$/.test( f.code.trim() ) ) {
		e.code = 'Use 3 to 30 letters or numbers (dashes are fine), e.g. SPRING20.';
	}
	if ( ! PRICE.test( String( f.amount ) ) || num( f.amount ) <= 0 ) {
		e.amount = 'percent' === f.type ? 'Type the percentage off, from 1 to 100.' : 'Type the amount off in pounds, e.g. 5.';
	} else if ( 'percent' === f.type && num( f.amount ) > 100 ) {
		e.amount = 'A percentage can\'t be more than 100.';
	} else if ( 'fixed_cart' === f.type && num( f.amount ) > 999.99 ) {
		e.amount = 'The amount must be £999.99 or less.';
	}
	if ( f.expires && f.expires < today && f.expires !== original ) {
		e.expires = 'The last day can\'t be in the past.';
	}
	if ( '' !== String( f.usageLimit ).trim() && ( ! /^\d{1,5}$/.test( String( f.usageLimit ).trim() ) || parseInt( f.usageLimit, 10 ) < 1 || parseInt( f.usageLimit, 10 ) > 10000 ) ) {
		e.usageLimit = 'Uses must be a whole number from 1 to 10000, or empty for no limit.';
	}
	return e;
};

const CouponForm = ( { c, data, onSaved, onClose } ) => {
	const [ f, setF ] = useState( c ? couponForm( c ) : blankCoupon() );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( k, v ) => {
		const n = { ...f, [ k ]: v };
		setF( n );
		setErr( ( e ) => ( { ...e, [ k ]: couponErrors( n, data.today, c ? c.expires : '' )[ k ] || '' } ) );
	};
	const toggleProduct = ( id ) => set( 'productIds', f.productIds.includes( id ) ? f.productIds.filter( ( x ) => x !== id ) : [ ...f.productIds, id ] );
	const groups = {};
	data.products.forEach( ( p ) => {
		( groups[ p.group ] = groups[ p.group ] || [] ).push( p );
	} );
	const save = async ( e ) => {
		e.preventDefault();
		const bad = couponErrors( f, data.today, c ? c.expires : '' );
		setErr( bad );
		if ( Object.keys( bad ).length ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		try {
			const n = c ? await post( 'coupons/' + c.id, f ) : await post( 'coupons', f );
			onSaved( n );
			toast( c ? 'Discount code saved.' : 'Discount code ' + n.code + ' is ready to use at checkout.' );
		} catch ( er ) {
			if ( er.field ) {
				setErr( { [ er.field ]: er.message } );
			}
			toastError( er );
		}
		setBusy( false );
	};
	return html`<form class="st-card st-stack" onSubmit=${ save } novalidate aria-label=${ c ? 'Edit ' + c.code : 'New discount code' }>
		<h3 class="st-h3">${ c ? 'Edit ' + c.code : 'New discount code' }</h3>
		<${ TextInput } label="Code" value=${ f.code } onInput=${ ( v ) => set( 'code', v.toUpperCase() ) } error=${ err.code } max=${ 30 } placeholder="SPRING20" hint="What people type at checkout. Capitals don't matter." />
		<${ Choices } label="Type of discount" name="ctype" value=${ f.type } onChange=${ ( v ) => set( 'type', v ) } options=${ [ { value: 'percent', label: 'A percentage off', desc: 'e.g. 20% off the basket.' }, { value: 'fixed_cart', label: 'A fixed amount off', desc: 'e.g. £5 off the basket.' } ] } />
		<${ TextInput } label=${ 'percent' === f.type ? 'Percentage off (%)' : 'Amount off (£)' } value=${ f.amount } onInput=${ ( v ) => set( 'amount', v ) } error=${ err.amount } placeholder=${ 'percent' === f.type ? '20' : '5' } />
		<div class="st-two">
			<${ TextInput } label="Last day it works" type="date" optional=${ true } value=${ f.expires } onInput=${ ( v ) => set( 'expires', v ) } error=${ err.expires } hint="Empty = no end date." />
			<${ TextInput } label="How many times it can be used" optional=${ true } value=${ f.usageLimit } onInput=${ ( v ) => set( 'usageLimit', v ) } error=${ err.usageLimit } hint="In total. Empty = no limit." />
		</div>
		<fieldset class="st-rules">
			<legend class="st-h3">Which products?</legend>
			<p class="st-muted st-small">${ f.productIds.length ? f.productIds.length + ' chosen: the code only works on these.' : 'None chosen: the code works on everything.' }</p>
			${ err.productIds && html`<p class="st-field__error" role="alert">${ err.productIds }</p>` }
			${ Object.entries( groups ).map( ( [ g, list ] ) => html`<div class="st-cprods"><strong class="st-small">${ g }</strong>
				${ list.map( ( p ) => html`<label class="st-check"><input type="checkbox" checked=${ f.productIds.includes( p.id ) } onChange=${ () => toggleProduct( p.id ) } /> <span>${ p.name }</span></label>` ) }
			</div>` ) }
		</fieldset>
		<div class="st-formfoot">
			<button type="button" class="st-btn st-btn--ghost" onClick=${ onClose }>Cancel</button>
			<span class="st-grow"></span>
			<button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : c ? 'Save code' : 'Create code' }</button>
		</div>
	</form>`;
};

const Coupons = () => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ open, setOpen ] = useState( null );
	const load = () => get( 'coupons' ).then( ( d ) => {
		setData( d );
		setFailed( '' );
	} ).catch( ( e ) => setFailed( e.message ) );
	useEffect( () => {
		load();
	}, [] );
	if ( failed ) {
		return html`<${ Failed } text=${ failed } onRetry=${ load } />`;
	}
	if ( ! data ) {
		return html`<${ Spinner } />`;
	}
	const remove = async ( c ) => {
		try {
			await del( 'coupons/' + c.id );
			setOpen( null );
			load();
			toast( 'Code ' + c.code + ' deleted. It no longer works at checkout.', { undo: async () => {
				await post( 'coupons/' + c.id + '/restore' );
				load();
			} } );
		} catch ( e ) {
			toastError( e );
		}
	};
	return html`<div class="st-stack">
		<div class="st-toolbar__row st-spread">
			<p class="st-muted">Codes people type at checkout for money off.</p>
			${ 'new' !== open && html`<button type="button" class="st-btn st-btn--gold" onClick=${ () => setOpen( 'new' ) }><${ Icon } name="plus" size=${ 18 } /> New discount code</button>` }
		</div>
		${ 'new' === open && html`<${ CouponForm } data=${ data } onSaved=${ () => {
			setOpen( null );
			load();
		} } onClose=${ () => setOpen( null ) } />` }
		${ data.coupons.length ? html`<section class="st-card"><ul class="st-codes">${ data.coupons.map( ( c ) => open === c.id ? html`<li key=${ c.id }><${ CouponForm } c=${ c } data=${ data } onSaved=${ () => {
			setOpen( null );
			load();
		} } onClose=${ () => setOpen( null ) } /></li>` : html`<li key=${ c.id } class="st-crow">
			<span class="st-crow__main"><strong class="st-code">${ c.code }</strong><span class="st-small">${ c.amountText }${ c.products.length ? ' · ' + c.products.join( ', ' ) : ' · everything' }</span><span class="st-muted st-small">${ c.used } used${ c.usageLimit ? ' of ' + c.usageLimit : '' }${ c.expiresText ? ' · last day ' + c.expiresText : ' · no end date' }</span></span>
			<span class="st-crow__side"><${ Pill } tone=${ c.tone }>${ c.statusLabel }<//>
				<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => setOpen( c.id ) } aria-label=${ 'Edit ' + c.code }>Edit</button>
				<button type="button" class="st-btn st-btn--text-danger st-btn--sm" onClick=${ () => remove( c ) } aria-label=${ 'Delete ' + c.code }>Delete</button></span>
		</li>` ) }</ul></section>` : 'new' !== open && html`<section class="st-card"><p class="st-empty">No discount codes yet. Create one for a sale or a special offer, e.g. 20% off resources for a week.</p></section>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Payment connections
 * ------------------------------------------------------------------- */
const Payments = () => {
	const [ d, setD ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const load = () => get( 'payments' ).then( ( x ) => {
		setD( x );
		setFailed( '' );
	} ).catch( ( e ) => setFailed( e.message ) );
	useEffect( () => {
		load();
	}, [] );
	if ( failed ) {
		return html`<${ Failed } text=${ failed } onRetry=${ load } />`;
	}
	if ( ! d ) {
		return html`<${ Spinner } />`;
	}
	const ask = html`<p class="st-muted st-small">Only the website administrator can connect payment accounts. Ask them to open WooCommerce → Settings → Payments.</p>`;
	const card = ( name, p, what ) => html`<section class="st-card st-stack st-pay">
		<div class="st-spread"><h3 class="st-h3">${ name }</h3><${ Pill } tone=${ p.ready ? 'teal' : 'red' }>${ p.ready ? '✓ Connected' : 'Needs connecting' }<//></div>
		<p class="st-small">${ what }</p>
		${ p.test && html`<p class="st-warn st-small">Test mode is on: no real money is taken. Switch it off in the ${ name } settings when you are ready to sell.</p>` }
		${ ! p.installed && html`<p class="st-warn st-small">The ${ name } plugin is not installed.</p>` }
		${ p.connect ? html`<a class="st-btn st-btn--navy st-self-start" href=${ p.connect }>${ p.ready ? 'Open ' + name + ' settings' : 'Connect ' + name }</a>` : ask }
		<div class="st-pay__links">
			<a class="st-link" href=${ p.dashboard } target="_blank" rel="noopener">Payments and fees <${ Icon } name="external" size=${ 14 } /></a>
			<a class="st-link" href=${ p.payouts } target="_blank" rel="noopener">Payouts to your bank <${ Icon } name="external" size=${ 14 } /></a>
		</div>
	</section>`;
	return html`<div class="st-stack">
		<p class="st-muted">How customers pay. Money goes straight to your Stripe and PayPal accounts; payouts and fees are in their dashboards.</p>
		<div class="st-pays">
			${ card( 'Stripe', d.stripe, 'Card, Apple Pay, Google Pay and Klarna (Klarna for one-off purchases only).' ) }
			${ card( 'PayPal', d.paypal, 'PayPal for resources and masterclass places.' ) }
		</div>
		<section class="st-card st-stack st-pay">
			<div class="st-spread"><h3 class="st-h3">Monthly membership payments</h3><${ Pill } tone=${ d.renewals.available ? 'teal' : 'red' }>${ d.renewals.available ? '✓ Working' : 'Needs setting up' }<//></div>
			<p class="st-small">Renewals are taken by ${ d.renewals.label }.${ d.renewals.missing ? ' ' + d.renewals.missing : '' }</p>
			${ 'wps' === d.renewals.driver && html`<p class="st-small">PayPal for renewals: <strong>${ d.renewals.paypalReady ? 'connected' : 'not connected' }</strong>${ d.renewals.paypalReady ? '' : ' (members can still pay by card through Stripe)' }.</p>` }
			${ 'wps' === d.renewals.driver && ( d.renewals.connect ? html`<a class="st-btn st-btn--ghost st-self-start" href=${ d.renewals.connect }>Open the PayPal renewals settings</a>` : ask ) }
		</section>
	</div>`;
};

/* ---------------------------------------------------------------------
 * The screen
 * ------------------------------------------------------------------- */
export const Orders = ( { parts } ) => {
	const first = parts[ 0 ] || '';
	const tab = TABS.find( ( t ) => t.key === first ) ? first : 'list';
	useEffect( () => {
		// On a phone the tab row scrolls sideways: keep the open tab in view.
		const on = document.querySelector( '.st-scrolltabs .st-tab.is-on' );
		const row = on && on.parentElement;
		if ( row && row.scrollWidth > row.clientWidth ) {
			row.scrollLeft = on.offsetLeft - ( row.clientWidth - on.offsetWidth ) / 2;
		}
	}, [ tab ] );
	let body;
	if ( /^\d+$/.test( first ) ) {
		body = html`<${ OrderDetail } key=${ first } id=${ first } />`;
	} else if ( 'subscriptions' === tab ) {
		body = html`<${ Subscriptions } key=${ parts[ 1 ] || 'all' } first=${ parts[ 1 ] } />`;
	} else if ( 'plans' === tab ) {
		body = html`<${ Plans } />`;
	} else if ( 'coupons' === tab ) {
		body = html`<${ Coupons } />`;
	} else if ( 'payments' === tab ) {
		body = html`<${ Payments } />`;
	} else {
		body = html`<${ OrderList } />`;
	}
	return html`<div class="st-page">
		<header class="st-pagehead"><div>
			<h1 class="st-serif st-h1">Orders & payments</h1>
			<p class="st-muted">Orders, refunds, memberships, discount codes and how customers pay.</p>
		</div></header>
		<div class="st-scrolltabs"><${ Tabs } label="Orders & payments" tabs=${ TABS } value=${ tab } onPick=${ ( k ) => go( 'list' === k ? 'orders' : 'orders/' + k ) } idBase="st-ord" /></div>
		<div id="st-ord-panel" role="tabpanel" aria-labelledby=${ 'st-ord-tab-' + tab }>${ body }</div>
	</div>`;
};
