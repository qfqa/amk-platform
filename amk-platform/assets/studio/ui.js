/**
 * AMK Studio: shared pieces (icons, toasts with undo, confirm dialog, fields).
 */
import { html, useState, useEffect, useRef } from '../vendor/preact/standalone.module.js';

/* Icons (paths from the Studio designs). */
const PATHS = {
	home: 'M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
	courses: 'M3 5h18v14H3zM10 9l5 3-5 3z',
	students: 'M16 20v-2a4 4 0 0 0-8 0v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
	resources: 'M14 3H6v18h12V7zM14 3v4h4M9 13h6M9 17h6',
	classes: 'M4 5h16v16H4zM4 10h16M9 3v4M15 3v4',
	orders: 'M3 6h18l-2 12H5zM8 6V4h8v2M9 11h6',
	messages: 'M3 5h18v14H3zM3 6l9 7 9-7',
	announcements: 'M4 10v4h3l6 4V6L7 10zM17 9a4 4 0 0 1 0 6',
	website: 'M4 20h4L20 8l-4-4L4 16zM14 6l4 4',
	settings: 'M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1M15 4v4M9 10v4M17 16v4',
	help: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17h.01',
	external: 'M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5',
	book: 'M2 4h6a4 4 0 0 1 4 4v12a3 3 0 0 0-3-3H2zM22 4h-6a4 4 0 0 0-4 4v12a3 3 0 0 1 3-3h7z',
	upload: 'M12 16V4M6 10l6-6 6 6M4 20h16',
	review: 'M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9',
	menu: 'M4 6h16M4 12h16M4 18h16',
	close: 'M6 6l12 12M18 6L6 18',
	back: 'M15 18l-6-6 6-6',
	up: 'M18 15l-6-6-6 6',
	down: 'M6 9l6 6 6-6',
	more: 'M5 12h.01M12 12h.01M19 12h.01',
	check: 'M5 12l5 5L20 7',
	plus: 'M12 5v14M5 12h14',
	play: 'M7 4v16l13-8z',
	search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-4.3-4.3',
	download: 'M12 4v12M6 10l6 6 6-6M4 20h16',
	file: 'M14 3H6v18h12V7zM14 3v4h4',
	user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
	trash: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
};

export const Icon = ( { name, size = 20, label } ) => html`<svg aria-hidden=${ label ? null : 'true' } role=${ label ? 'img' : null } aria-label=${ label || null } width=${ size } height=${ size } viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" class="st-icon"><path d=${ PATHS[ name ] || '' } /></svg>`;

/* ---------------------------------------------------------------------
 * A tiny store for toasts and the confirm dialog.
 * ------------------------------------------------------------------- */
const listeners = new Set();
let toasts = [];
let dialog = null;
let seq = 0;
const emit = () => listeners.forEach( ( l ) => l() );

export const UNDO_SECONDS = 10;

/**
 * Show a message. opts: { tone: 'ok'|'error'|'info', undo: async fn, seconds }.
 */
export function toast( text, opts = {} ) {
	const id = ++seq;
	const seconds = opts.seconds || ( opts.undo ? UNDO_SECONDS : 'error' === opts.tone ? 8 : 4 );
	toasts = [ ...toasts.filter( ( t ) => ! t.undo || t.done ), { id, text, tone: opts.tone || 'ok', undo: opts.undo || null, seconds, started: Date.now() } ].slice( -4 );
	emit();
	setTimeout( () => dismiss( id ), seconds * 1000 );
	return id;
}
export const toastError = ( e ) => toast( e && e.message ? e.message : String( e ), { tone: 'error' } );

export function dismiss( id ) {
	toasts = toasts.filter( ( t ) => t.id !== id );
	emit();
}

/**
 * Ask before doing something. Resolves true / false.
 */
export function confirmBox( { title, text, yes = 'Yes', no = 'Cancel', danger = false } ) {
	return new Promise( ( resolve ) => {
		dialog = { title, text, yes, no, danger, resolve };
		emit();
	} );
}

const useStore = () => {
	const [ , set ] = useState( 0 );
	useEffect( () => {
		const l = () => set( ( n ) => n + 1 );
		listeners.add( l );
		return () => listeners.delete( l );
	}, [] );
};

const Toast = ( { t } ) => {
	const [ left, setLeft ] = useState( t.seconds );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		if ( ! t.undo ) {
			return undefined;
		}
		const timer = setInterval( () => setLeft( Math.max( 0, t.seconds - Math.floor( ( Date.now() - t.started ) / 1000 ) ) ), 250 );
		return () => clearInterval( timer );
	}, [] );
	const undo = async () => {
		setBusy( true );
		try {
			await t.undo();
			dismiss( t.id );
			toast( 'Undone.', { tone: 'info' } );
		} catch ( e ) {
			dismiss( t.id );
			toastError( e );
		}
	};
	return html`<div class=${ 'st-toast st-toast--' + t.tone } role=${ 'error' === t.tone ? 'alert' : 'status' }>
		<span class="st-toast__text">${ t.text }</span>
		${ t.undo && html`<button type="button" class="st-toast__undo" onClick=${ undo } disabled=${ busy }>Undo <span class="st-toast__count" aria-hidden="true">${ left }</span></button>` }
		<button type="button" class="st-toast__x" onClick=${ () => dismiss( t.id ) } aria-label="Close message"><${ Icon } name="close" size=${ 16 } /></button>
	</div>`;
};

const Dialog = ( { d } ) => {
	const yesRef = useRef();
	const noRef = useRef();
	const close = ( v ) => {
		dialog = null;
		emit();
		d.resolve( v );
	};
	useEffect( () => {
		const prev = document.activeElement;
		( d.danger ? noRef.current : yesRef.current ).focus();
		const key = ( e ) => {
			if ( 'Escape' === e.key ) {
				close( false );
			}
			if ( 'Tab' === e.key ) {
				const f = [ noRef.current, yesRef.current ];
				const i = f.indexOf( document.activeElement );
				e.preventDefault();
				f[ ( i + ( e.shiftKey ? -1 : 1 ) + 2 ) % 2 ].focus();
			}
		};
		document.addEventListener( 'keydown', key );
		return () => {
			document.removeEventListener( 'keydown', key );
			if ( prev && prev.focus ) {
				prev.focus();
			}
		};
	}, [] );
	return html`<div class="st-modal" onClick=${ ( e ) => e.target === e.currentTarget && close( false ) }>
		<div class="st-modal__box" role="alertdialog" aria-modal="true" aria-labelledby="st-dlg-t" aria-describedby="st-dlg-d">
			<h2 id="st-dlg-t" class="st-modal__title">${ d.title }</h2>
			<p id="st-dlg-d">${ d.text }</p>
			<div class="st-modal__actions">
				<button type="button" ref=${ noRef } class="st-btn st-btn--ghost" onClick=${ () => close( false ) }>${ d.no }</button>
				<button type="button" ref=${ yesRef } class=${ 'st-btn ' + ( d.danger ? 'st-btn--danger' : 'st-btn--navy' ) } onClick=${ () => close( true ) }>${ d.yes }</button>
			</div>
		</div>
	</div>`;
};

export const Overlays = () => {
	useStore();
	return html`<div class="st-toasts" aria-live="polite">${ toasts.map( ( t ) => html`<${ Toast } key=${ t.id } t=${ t } />` ) }</div>${ dialog && html`<${ Dialog } d=${ dialog } />` }`;
};

/* ---------------------------------------------------------------------
 * Form fields with messages as you type.
 * ------------------------------------------------------------------- */
let fieldSeq = 0;
const useId = ( prefix ) => {
	const ref = useRef();
	if ( ! ref.current ) {
		ref.current = prefix + '-' + ++fieldSeq;
	}
	return ref.current;
};

export const Field = ( { label, hint, error, optional, children, id: given } ) => {
	const auto = useId( 'st-f' );
	const id = given || auto;
	return html`<div class=${ 'st-field' + ( error ? ' has-error' : '' ) }>
		<label for=${ id } class="st-field__label">${ label }${ optional && html` <span class="st-muted">(optional)</span>` }</label>
		${ children( { id, describedBy: ( error ? id + '-e ' : '' ) + ( hint ? id + '-h' : '' ) || null, invalid: error ? 'true' : null } ) }
		${ hint && html`<span class="st-field__hint" id=${ id + '-h' }>${ hint }</span>` }
		${ error && html`<span class="st-field__error" id=${ id + '-e' } role="alert">${ error }</span>` }
	</div>`;
};

export const TextInput = ( { label, hint, error, optional, value, onInput, type = 'text', placeholder, max, autoFocus, id, inputMode } ) => html`<${ Field } label=${ label } hint=${ hint } error=${ error } optional=${ optional } id=${ id }>${ ( f ) => html`<input id=${ f.id } class="st-input" type=${ type } value=${ value } placeholder=${ placeholder || '' } maxlength=${ max || null } inputmode=${ inputMode || null } aria-invalid=${ f.invalid } aria-describedby=${ f.describedBy } autoFocus=${ autoFocus } onInput=${ ( e ) => onInput( e.currentTarget.value ) } />` }<//>`;

export const TextArea = ( { label, hint, error, optional, value, onInput, rows = 4, placeholder, max } ) => html`<${ Field } label=${ label } hint=${ hint } error=${ error } optional=${ optional }>${ ( f ) => html`<textarea id=${ f.id } class="st-input" rows=${ rows } placeholder=${ placeholder || '' } maxlength=${ max || null } aria-invalid=${ f.invalid } aria-describedby=${ f.describedBy } value=${ value } onInput=${ ( e ) => onInput( e.currentTarget.value ) }></textarea>` }<//>`;

export const Select = ( { label, hint, error, value, onChange, options } ) => html`<${ Field } label=${ label } hint=${ hint } error=${ error }>${ ( f ) => html`<select id=${ f.id } class="st-input" value=${ value } aria-describedby=${ f.describedBy } onChange=${ ( e ) => onChange( e.currentTarget.value ) }>${ Object.entries( options ).map( ( [ k, v ] ) => html`<option value=${ k } selected=${ k === value }>${ v }</option>` ) }</select>` }<//>`;

/**
 * Big radio choices (role=radiogroup) with arrow-key support.
 */
export const Choices = ( { label, value, onChange, options, name } ) => {
	const pick = ( k ) => onChange( k );
	const keys = options.map( ( o ) => o.value );
	const onKey = ( e ) => {
		const i = keys.indexOf( value );
		if ( [ 'ArrowDown', 'ArrowRight' ].includes( e.key ) || [ 'ArrowUp', 'ArrowLeft' ].includes( e.key ) ) {
			e.preventDefault();
			const n = keys[ ( i + ( [ 'ArrowDown', 'ArrowRight' ].includes( e.key ) ? 1 : -1 ) + keys.length ) % keys.length ];
			pick( n );
			const el = e.currentTarget.querySelector( '[data-v="' + n + '"]' );
			if ( el ) {
				el.focus();
			}
		}
	};
	return html`<div class="st-choices" role="radiogroup" aria-label=${ label } onKeyDown=${ onKey } data-name=${ name }>
		${ options.map( ( o ) => html`<button type="button" role="radio" data-v=${ o.value } aria-checked=${ o.value === value ? 'true' : 'false' } tabIndex=${ o.value === value || ( ! keys.includes( value ) && o === options[ 0 ] ) ? 0 : -1 } class=${ 'st-choice' + ( o.value === value ? ' is-on' : '' ) } onClick=${ () => pick( o.value ) }>
			<span class="st-choice__ring" aria-hidden="true"></span>
			<span class="st-choice__text"><strong>${ o.label }</strong>${ o.desc && html`<span>${ o.desc }</span>` }</span>
		</button>` ) }
	</div>`;
};

export const Toggle = ( { label, checked, onChange, hint } ) => {
	const id = useId( 'st-t' );
	return html`<div class="st-toggle-row"><label class="st-toggle" for=${ id }>
		<input id=${ id } type="checkbox" role="switch" checked=${ checked } onChange=${ ( e ) => onChange( e.currentTarget.checked ) } aria-describedby=${ hint ? id + '-h' : null } />
		<span class="st-toggle__track" aria-hidden="true"><span class="st-toggle__dot"></span></span>
		<span class="st-toggle__label">${ label }</span>
	</label>${ hint && html`<span class="st-field__hint" id=${ id + '-h' }>${ hint }</span>` }</div>`;
};

export const Spinner = ( { text = 'Loading…' } ) => html`<p class="st-loading" role="status"><span class="st-spin" aria-hidden="true"></span>${ text }</p>`;

/**
 * Run fn after the value stops changing for `ms`.
 */
export function useDebounced( value, ms ) {
	const [ v, setV ] = useState( value );
	useEffect( () => {
		const t = setTimeout( () => setV( value ), ms );
		return () => clearTimeout( t );
	}, [ value, ms ] );
	return v;
}

export const go = ( route ) => {
	window.location.hash = '#/' + route.replace( /^\/+/, '' );
};

/**
 * Page buttons for long lists: "Previous", "Page 2 of 5", "Next".
 */
export const Pager = ( { page, pages, onPage, label = 'Pages' } ) => ( pages > 1 ? html`<nav class="st-pager" aria-label=${ label }>
	<button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ page <= 1 } onClick=${ () => onPage( page - 1 ) }><${ Icon } name="back" size=${ 16 } /> Previous</button>
	<span class="st-pager__now" aria-live="polite">Page ${ page } of ${ pages }</span>
	<button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ page >= pages } onClick=${ () => onPage( page + 1 ) }>Next <span class="st-flip"><${ Icon } name="back" size=${ 16 } /></span></button>
</nav>` : null );

/**
 * Tabs (role=tablist) with arrow keys. tabs: [{ key, label, count }].
 */
export const Tabs = ( { label, tabs, value, onPick, idBase } ) => {
	const onKey = ( e ) => {
		const keys = tabs.map( ( t ) => t.key );
		const i = keys.indexOf( value );
		let n = -1;
		if ( 'ArrowRight' === e.key ) {
			n = ( i + 1 ) % keys.length;
		} else if ( 'ArrowLeft' === e.key ) {
			n = ( i - 1 + keys.length ) % keys.length;
		} else if ( 'Home' === e.key ) {
			n = 0;
		} else if ( 'End' === e.key ) {
			n = keys.length - 1;
		}
		if ( n > -1 ) {
			e.preventDefault();
			onPick( keys[ n ] );
			const el = e.currentTarget.querySelector( '[data-k="' + keys[ n ] + '"]' );
			if ( el ) {
				el.focus();
			}
		}
	};
	return html`<div class="st-tabs" role="tablist" aria-label=${ label } onKeyDown=${ onKey }>
		${ tabs.map( ( t ) => html`<button type="button" role="tab" id=${ idBase + '-tab-' + t.key } data-k=${ t.key } aria-selected=${ t.key === value ? 'true' : 'false' } aria-controls=${ idBase + '-panel' } tabIndex=${ t.key === value ? 0 : -1 } class=${ 'st-tab' + ( t.key === value ? ' is-on' : '' ) } onClick=${ () => onPick( t.key ) }>${ t.label }${ t.count ? html` <span class="st-tab__count">${ t.count }</span>` : null }</button>` ) }
	</div>`;
};

/**
 * Filter buttons (aria-pressed). chips: [{ key, label, count }].
 */
export const Chips = ( { label, chips, value, onPick } ) => html`<div class="st-chips" role="group" aria-label=${ label }>
	${ chips.map( ( c ) => html`<button type="button" class=${ 'st-chip' + ( c.key === value ? ' is-on' : '' ) } aria-pressed=${ c.key === value ? 'true' : 'false' } onClick=${ () => onPick( c.key ) }>${ c.label }${ undefined !== c.count ? html` <span class="st-chip__count">(${ c.count })</span>` : null }</button>` ) }
</div>`;

/**
 * A search box that reports after typing stops.
 */
export const SearchBox = ( { label, value, onInput, placeholder } ) => {
	const id = useId( 'st-s' );
	return html`<div class="st-search" role="search">
		<label for=${ id } class="st-sr">${ label }</label>
		<${ Icon } name="search" size=${ 18 } />
		<input id=${ id } type="search" class="st-input" value=${ value } placeholder=${ placeholder || label } onInput=${ ( e ) => onInput( e.currentTarget.value ) } />
	</div>`;
};

/**
 * Save text as a file on the user's computer (CSV reports).
 */
export function saveFile( filename, text, type = 'text/csv;charset=utf-8' ) {
	const url = URL.createObjectURL( new Blob( [ text ], { type } ) );
	const a = document.createElement( 'a' );
	a.href = url;
	a.download = filename;
	document.body.appendChild( a );
	a.click();
	a.remove();
	setTimeout( () => URL.revokeObjectURL( url ), 2000 );
}

/** True when the screen is too narrow to show a list and its detail side by side. */
export const narrow = () => window.matchMedia( '(max-width: 1279px)' ).matches;

/** Scroll the Studio page back to the top (used when a narrow screen swaps list for detail). */
export const toTop = () => {
	const m = document.getElementById( 'st-main' );
	if ( m ) {
		m.scrollTop = 0;
	}
	window.scrollTo( 0, 0 );
};

export const today = () => {
	const d = new Date();
	return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
};
