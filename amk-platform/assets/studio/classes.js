/**
 * AMK Studio: Classes & attendance (class groups, register, masterclasses, term dates, timetable preview).
 */
import { html, useState, useEffect, useRef } from '../vendor/preact/standalone.module.js';
import { get, post, del } from './api.js';
import { Icon, Spinner, toast, toastError, confirmBox, TextInput, TextArea, Select, Toggle, Tabs, SearchBox, saveFile, useDebounced, go } from './ui.js';

const refreshBadges = ( onBadges ) => get( 'badges' ).then( onBadges ).catch( () => {} );

const TABS = [
	{ key: 'groups', label: 'Class groups' },
	{ key: 'register', label: 'Register' },
	{ key: 'masterclasses', label: 'Masterclasses' },
	{ key: 'term', label: 'Term dates' },
	{ key: 'timetable', label: 'Timetable preview' },
];

const TIME = /^([01]\d|2[0-3]):[0-5]\d$/;
const DATE = /^\d{4}-\d{2}-\d{2}$/;
const STATUS_TONE = { open: 'teal', filling: 'gold', full: 'red' };

const Pill = ( { tone, children } ) => html`<span class=${ 'st-pill st-pill--' + ( tone || 'grey' ) }>${ children }</span>`;

const localToday = () => {
	const d = new Date();
	return d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
};

/* Show an error only once the field was touched, or after a save was tried. */
const useForm = ( initial, check ) => {
	const [ f, setF ] = useState( initial );
	const [ touched, setTouched ] = useState( {} );
	const [ tried, setTried ] = useState( false );
	const [ server, setServer ] = useState( {} );
	const all = check( f );
	const errors = {};
	Object.keys( all ).forEach( ( k ) => {
		if ( tried || touched[ k ] || ( /^b\d+$/.test( k ) && touched.breaks ) ) {
			errors[ k ] = all[ k ];
		}
	} );
	Object.keys( server ).forEach( ( k ) => {
		if ( ! errors[ k ] ) {
			errors[ k ] = server[ k ];
		}
	} );
	const set = ( k ) => ( v ) => {
		setF( ( old ) => ( { ...old, [ k ]: v } ) );
		setTouched( ( t ) => ( { ...t, [ k ]: true } ) );
		setServer( ( s ) => ( { ...s, [ k ]: '' } ) );
	};
	return { f, setF, set, errors, ok: 0 === Object.keys( all ).length, try: () => setTried( true ), setServer, reset: ( v ) => {
		setF( v );
		setTouched( {} );
		setTried( false );
		setServer( {} );
	} };
};

const fail = ( form, e ) => {
	if ( e.field ) {
		form.setServer( { [ e.field ]: e.message } );
		toast( 'Not saved: check the highlighted field.', { tone: 'error' } );
	} else {
		toastError( e );
	}
};

/* ---------------------------------------------------------------------
 * Class groups
 * ------------------------------------------------------------------- */
const checkGroup = ( f ) => {
	const e = {};
	if ( ! f.title.trim() ) {
		e.title = 'Give the class a name, e.g. "GCSE English Language — Year 11".';
	}
	if ( ! f.day ) {
		e.day = 'Choose the day of the class.';
	}
	if ( ! TIME.test( f.start ) ) {
		e.start = 'Choose the start time.';
	}
	if ( f.end && ! TIME.test( f.end ) ) {
		e.end = 'Choose the end time.';
	} else if ( f.end && TIME.test( f.start ) && f.end <= f.start ) {
		e.end = 'The end time must be after the start time.';
	}
	if ( '' !== f.placesTotal && ! /^\d{1,3}$/.test( f.placesTotal ) ) {
		e.placesTotal = 'Places must be a whole number from 0 to 200.';
	} else if ( Number( f.placesTotal ) > 200 ) {
		e.placesTotal = 'Places must be a whole number from 0 to 200.';
	}
	if ( '' !== f.placesTaken && ! /^\d{1,3}$/.test( f.placesTaken ) ) {
		e.placesTaken = 'Places taken must be a whole number, or empty.';
	} else if ( '' !== f.placesTaken && '' !== f.placesTotal && Number( f.placesTaken ) > Number( f.placesTotal ) ) {
		e.placesTaken = 'Places taken can\'t be more than the places in total.';
	}
	if ( f.meetUrl && ! /^https:\/\/[^\s.]+\.[^\s]+$/i.test( f.meetUrl.trim() ) ) {
		e.meetUrl = 'The class link must be a full web address that starts with https, e.g. https://meet.google.com/abc-defg-hij.';
	}
	return e;
};

const blankGroup = () => ( { title: '', subject: 'language', year: 'year-11', day: '', start: '', end: '', placesTotal: '8', placesTaken: '', status: 'auto', meetUrl: '' } );
const groupForm = ( g ) => ( { title: g.title, subject: g.subject, year: g.year, day: g.day, start: g.start, end: g.end, placesTotal: g.placesTotal, placesTaken: g.placesTaken, status: g.status, meetUrl: g.meetUrl } );

const GroupCard = ( { g } ) => html`<li class="st-card st-gcard">
	<div class="st-gcard__top">
		<div>
			<h3 class="st-h3 st-gcard__title">${ g.title }</h3>
			<p class="st-muted st-small">${ g.when || 'No day or time yet' }${ g.yearLabel ? ' · ' + g.yearLabel : '' }${ g.subjectLabel ? ' · ' + g.subjectLabel : '' }</p>
		</div>
		<${ Pill } tone=${ STATUS_TONE[ g.shown ] }>${ g.shownLabel }<//>
	</div>
	<dl class="st-gcard__facts">
		<div><dt>Students</dt><dd>${ g.students }</dd></div>
		<div><dt>Places</dt><dd>${ g.total ? g.taken + ' of ' + g.total + ' taken' : 'Not set' }</dd></div>
		<div><dt>Attendance</dt><dd>${ null === g.attendance ? 'No registers yet' : g.attendance + '%' }</dd></div>
	</dl>
	${ g.today && html`<p class=${ g.takenToday ? 'st-note' : 'st-warn' }>${ g.takenToday ? '✓ Today\'s register is taken.' : 'This class is on today. The register hasn\'t been taken yet.' }</p>` }
	<div class="st-gcard__actions">
		<a class="st-btn st-btn--navy st-btn--sm" href=${ '#/classes/register/' + g.id }>Take the register</a>
		<a class="st-btn st-btn--ghost st-btn--sm" href=${ '#/classes/groups/' + g.id }>Edit group & students</a>
	</div>
</li>`;

const GroupList = ( { data } ) => html`<div class="st-stack">
	<div class="st-toolbar__row st-spread">
		<p class="st-muted">${ data.groups.length } class ${ 1 === data.groups.length ? 'group' : 'groups' }. These appear on the website's timetable.</p>
		<a class="st-btn st-btn--gold" href="#/classes/groups/new"><${ Icon } name="plus" size=${ 18 } /> New class group</a>
	</div>
	${ data.groups.length ? html`<ul class="st-gcards">${ data.groups.map( ( g ) => html`<${ GroupCard } key=${ g.id } g=${ g } />` ) }</ul>` : html`<section class="st-card"><h2 class="st-h2">No class groups yet</h2><p class="st-empty">A class group is a weekly class, for example "GCSE English Language — Year 11, Mondays 5 pm". Add one, then add its students.</p><a class="st-btn st-btn--navy" href="#/classes/groups/new">Add the first class group</a></section>` }
</div>`;

const GroupFields = ( { form, options } ) => html`<div class="st-stack">
	<${ TextInput } label="Class name" value=${ form.f.title } onInput=${ form.set( 'title' ) } error=${ form.errors.title } max=${ 120 } placeholder="GCSE English Language — Year 11" />
	<div class="st-two">
		<${ Select } label="Subject" value=${ form.f.subject } onChange=${ form.set( 'subject' ) } options=${ options.subjects } />
		<${ Select } label="Year group" value=${ form.f.year } onChange=${ form.set( 'year' ) } options=${ options.years } />
	</div>
	<${ Select } label="Day" value=${ form.f.day } onChange=${ form.set( 'day' ) } error=${ form.errors.day } options=${ { '': 'Choose a day', ...options.days } } />
	<div class="st-two">
		<${ TextInput } label="Start time" type="time" value=${ form.f.start } onInput=${ form.set( 'start' ) } error=${ form.errors.start } />
		<${ TextInput } label="End time" type="time" value=${ form.f.end } onInput=${ form.set( 'end' ) } error=${ form.errors.end } optional=${ true } />
	</div>
	<div class="st-two">
		<${ TextInput } label="Places in total" type="number" value=${ form.f.placesTotal } onInput=${ form.set( 'placesTotal' ) } error=${ form.errors.placesTotal } hint="How many students the class can take." />
		<${ TextInput } label="Places already taken" type="number" value=${ form.f.placesTaken } onInput=${ form.set( 'placesTaken' ) } error=${ form.errors.placesTaken } optional=${ true } hint="Leave empty to count the students in this group." />
	</div>
	<${ Select } label="What the website shows" value=${ form.f.status } onChange=${ form.set( 'status' ) } options=${ options.statuses } hint="Automatic shows Open, Filling fast (2 places or fewer) or Full from the places left." />
	<${ TextInput } label="Google Meet link" type="url" value=${ form.f.meetUrl } onInput=${ form.set( 'meetUrl' ) } error=${ form.errors.meetUrl } optional=${ true } placeholder="https://meet.google.com/abc-defg-hij" hint="Only students in this group see it, on their dashboard, shortly before class." />
</div>`;

const NewGroup = ( { data, onDone } ) => {
	const form = useForm( blankGroup(), checkGroup );
	const [ busy, setBusy ] = useState( false );
	const save = async ( e ) => {
		e.preventDefault();
		form.try();
		if ( ! form.ok ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		try {
			const g = await post( 'groups', form.f );
			toast( 'Class group added. Now add its students.' );
			onDone();
			go( 'classes/groups/' + g.id );
		} catch ( er ) {
			fail( form, er );
		}
		setBusy( false );
	};
	return html`<form class="st-card st-stack st-narrowform" onSubmit=${ save } novalidate>
		<a class="st-back st-back--always" href="#/classes"><${ Icon } name="back" size=${ 18 } /> All class groups</a>
		<h2 class="st-h2">New class group</h2>
		<${ GroupFields } form=${ form } options=${ data.options } />
		<div class="st-formfoot"><a class="st-btn st-btn--ghost" href="#/classes">Cancel</a><button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : 'Add class group' }</button></div>
	</form>`;
};

const AddStudents = ( { group, onChange } ) => {
	const [ search, setSearch ] = useState( '' );
	const q = useDebounced( search, 300 );
	const [ list, setList ] = useState( null );
	const [ busy, setBusy ] = useState( 0 );
	useEffect( () => {
		let live = true;
		get( 'classes/students?group=' + group.id + '&search=' + encodeURIComponent( q ) ).then( ( d ) => live && setList( d.students ) ).catch( toastError );
		return () => {
			live = false;
		};
	}, [ q, group.members.length ] );
	const add = async ( s ) => {
		setBusy( s.id );
		try {
			onChange( await post( 'groups/' + group.id + '/members', { user: s.id, add: true } ) );
			toast( s.name + ' added to ' + group.title + '.', { undo: async () => onChange( await post( 'groups/' + group.id + '/members', { user: s.id, add: false } ) ) } );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( 0 );
	};
	const shown = list ? list.filter( ( s ) => ! s.inGroup ) : [];
	return html`<div class="st-stack">
		<h3 class="st-h3">Add students</h3>
		<${ SearchBox } label="Find a student" value=${ search } onInput=${ setSearch } placeholder="Search by name or email" />
		${ null === list ? html`<${ Spinner } />` : shown.length ? html`<ul class="st-mlist">${ shown.map( ( s ) => html`<li class="st-mrow">
			<span class="st-initials" aria-hidden="true">${ s.initials }</span>
			<span class="st-mrow__who"><strong>${ s.name }</strong><span class="st-muted st-small">${ s.email }${ s.groups.length ? ' · in ' + s.groups.join( ', ' ) : '' }${ s.enrolled ? '' : ' · free account' }</span></span>
			<button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy === s.id } onClick=${ () => add( s ) } aria-label=${ 'Add ' + s.name }><${ Icon } name="plus" size=${ 16 } /> Add</button>
		</li>` ) }</ul>` : html`<p class="st-empty">${ q ? 'No students match "' + q + '".' : 'Every student is already in this group, or there are no students yet.' }</p>` }
	</div>`;
};

const GroupEditor = ( { id, data, onDone, onBadges } ) => {
	const [ g, setG ] = useState( null );
	const [ missing, setMissing ] = useState( '' );
	const form = useForm( blankGroup(), checkGroup );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		get( 'groups/' + id ).then( ( d ) => {
			setG( d );
			form.reset( groupForm( d ) );
		} ).catch( ( e ) => setMissing( e.message ) );
	}, [ id ] );
	if ( missing ) {
		return html`<section class="st-card"><p class="st-error">${ missing }</p><a class="st-btn st-btn--navy" href="#/classes">Back to class groups</a></section>`;
	}
	if ( ! g ) {
		return html`<${ Spinner } />`;
	}
	const save = async ( e ) => {
		e.preventDefault();
		form.try();
		if ( ! form.ok ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		const before = groupForm( g );
		try {
			const d = await post( 'groups/' + id, form.f );
			setG( d );
			form.reset( groupForm( d ) );
			onDone();
			toast( 'Class group saved.', { undo: async () => {
				const back = await post( 'groups/' + id, before );
				setG( back );
				form.reset( groupForm( back ) );
				onDone();
			} } );
		} catch ( er ) {
			fail( form, er );
		}
		setBusy( false );
	};
	const remove = async () => {
		try {
			await del( 'groups/' + id );
			onDone();
			refreshBadges( onBadges );
			go( 'classes' );
			toast( '"' + g.title + '" deleted. Its students keep their accounts.', { undo: async () => {
				await post( 'groups/' + id + '/restore' );
				onDone();
				refreshBadges( onBadges );
				go( 'classes/groups/' + id );
			} } );
		} catch ( e ) {
			toastError( e );
		}
	};
	const takeOut = async ( m ) => {
		try {
			setG( await post( 'groups/' + id + '/members', { user: m.id, add: false } ) );
			onDone();
			toast( m.name + ' taken out of this group.', { undo: async () => {
				setG( await post( 'groups/' + id + '/members', { user: m.id, add: true } ) );
				onDone();
			} } );
		} catch ( e ) {
			toastError( e );
		}
	};
	return html`<div class="st-geditor">
		<form class="st-card st-stack" onSubmit=${ save } novalidate>
			<a class="st-back st-back--always" href="#/classes"><${ Icon } name="back" size=${ 18 } /> All class groups</a>
			<h2 class="st-h2">${ g.title }</h2>
			<${ GroupFields } form=${ form } options=${ data.options } />
			<div class="st-formfoot">
				<button type="button" class="st-btn st-btn--text-danger" onClick=${ remove }><${ Icon } name="trash" size=${ 16 } /> Delete group</button>
				<span class="st-grow"></span>
				<button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : 'Save changes' }</button>
			</div>
		</form>
		<section class="st-card st-stack" aria-label="Students in this group">
			<div class="st-spread">
				<h3 class="st-h3">Students in this group (${ g.members.length })</h3>
				<a class="st-btn st-btn--navy st-btn--sm" href=${ '#/classes/register/' + g.id }>Take the register</a>
			</div>
			${ g.members.length ? html`<ul class="st-mlist">${ g.members.map( ( m ) => html`<li class="st-mrow">
				<span class="st-initials" aria-hidden="true">${ m.initials }</span>
				<span class="st-mrow__who"><strong>${ m.name }</strong><span class="st-muted st-small">${ m.email }${ null === m.attendance ? '' : ' · attendance ' + m.attendance + '%' }${ m.enrolled ? '' : ' · free account' }</span></span>
				<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => takeOut( m ) } aria-label=${ 'Take ' + m.name + ' out of this group' }>Remove</button>
			</li>` ) }</ul>` : html`<p class="st-empty">No students in this group yet. Find them below and press Add.</p>` }
			<${ AddStudents } group=${ g } onChange=${ ( d ) => {
				setG( d );
				onDone();
			} } />
		</section>
	</div>`;
};

/* ---------------------------------------------------------------------
 * Register
 * ------------------------------------------------------------------- */
const LABELS = { present: 'Present', late: 'Late', absent: 'Absent' };

const MarkRow = ( { r, onMark, onNote } ) => html`<li class=${ 'st-regrow' + ( r.status ? ' is-' + r.status : '' ) }>
	<div class="st-regrow__who"><strong>${ r.name }</strong>${ r.left && html`<span class="st-muted st-small">No longer in this group</span>` }</div>
	<fieldset class="st-marks">
		<legend class="st-sr">${ 'Attendance for ' + r.name }</legend>
		${ [ 'present', 'late', 'absent' ].map( ( k ) => html`<label class=${ 'st-mark st-mark--' + k + ( r.status === k ? ' is-on' : '' ) }>
			<input type="radio" name=${ 'mark-' + r.id } value=${ k } checked=${ r.status === k } onChange=${ () => onMark( k ) } />
			<span>${ LABELS[ k ] }</span>
		</label>` ) }
	</fieldset>
	<label class="st-regrow__note"><span class="st-sr">${ 'Note for ' + r.name }</span><input class="st-input" type="text" maxlength="200" placeholder="Note (optional)" value=${ r.note } onInput=${ ( e ) => onNote( e.currentTarget.value ) } /></label>
</li>`;

const Export = ( { groups, group } ) => {
	const [ f, setF ] = useState( { group: String( group || '' ), from: '', to: '' } );
	const [ busy, setBusy ] = useState( false );
	const err = f.from && f.to && f.to < f.from ? 'The "to" date is before the "from" date.' : '';
	const run = async () => {
		if ( err ) {
			return;
		}
		setBusy( true );
		try {
			const d = await get( 'attendance/export?group=' + encodeURIComponent( f.group ) + '&from=' + f.from + '&to=' + f.to );
			if ( ! d.count ) {
				toast( 'No registers match. Choose other dates or another group.', { tone: 'info' } );
			} else {
				saveFile( d.filename, d.csv );
				toast( 'Downloaded ' + d.count + ' ' + ( 1 === d.count ? 'mark' : 'marks' ) + '. Open the file in Excel or Google Sheets.' );
			}
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	const opts = { '': 'All class groups' };
	groups.forEach( ( g ) => {
		opts[ String( g.id ) ] = g.title;
	} );
	return html`<section class="st-card st-stack" aria-label="Download attendance">
		<h3 class="st-h3">Download attendance</h3>
		<p class="st-muted st-small">A spreadsheet (CSV) with the date, class group, student, mark and note.</p>
		<${ Select } label="Class group" value=${ f.group } onChange=${ ( v ) => setF( { ...f, group: v } ) } options=${ opts } />
		<div class="st-two">
			<${ TextInput } label="From" type="date" value=${ f.from } onInput=${ ( v ) => setF( { ...f, from: v } ) } optional=${ true } />
			<${ TextInput } label="To" type="date" value=${ f.to } onInput=${ ( v ) => setF( { ...f, to: v } ) } optional=${ true } error=${ err } />
		</div>
		<div><button type="button" class="st-btn st-btn--ghost" disabled=${ busy || !! err } onClick=${ run }><${ Icon } name="download" size=${ 18 } /> ${ busy ? 'Preparing…' : 'Download CSV' }</button></div>
	</section>`;
};

const Register = ( { data, parts, onDone, onBadges } ) => {
	const groupId = parts[ 0 ] ? Number( parts[ 0 ] ) : ( data.due[ 0 ] ? data.due[ 0 ].id : ( data.groups[ 0 ] ? data.groups[ 0 ].id : 0 ) );
	const date = parts[ 1 ] && DATE.test( parts[ 1 ] ) ? parts[ 1 ] : '';
	const [ reg, setReg ] = useState( null );
	const [ rows, setRows ] = useState( [] );
	const [ dirty, setDirty ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		if ( ! groupId ) {
			return;
		}
		setReg( null );
		get( 'register?group=' + groupId + '&date=' + date ).then( ( d ) => {
			setReg( d );
			setRows( d.rows );
			setDirty( false );
		} ).catch( toastError );
	}, [ groupId, date ] );
	if ( ! data.groups.length ) {
		return html`<section class="st-card"><h2 class="st-h2">No class groups yet</h2><p class="st-empty">Add a class group and its students first. Then you can take the register here.</p><a class="st-btn st-btn--navy" href="#/classes/groups/new">Add a class group</a></section>`;
	}
	const opts = {};
	data.groups.forEach( ( g ) => {
		opts[ String( g.id ) ] = g.title;
	} );
	const mark = ( i, k ) => {
		setRows( rows.map( ( r, j ) => ( j === i ? { ...r, ...k } : r ) ) );
		setDirty( true );
	};
	const allPresent = () => {
		setRows( rows.map( ( r ) => ( r.status ? r : { ...r, status: 'present' } ) ) );
		setDirty( true );
	};
	const save = async () => {
		setBusy( true );
		const before = reg.rows.map( ( r ) => ( { user: r.id, status: r.status, note: r.note } ) );
		try {
			const d = await post( 'register', { group: groupId, date: reg.date, marks: rows.map( ( r ) => ( { user: r.id, status: r.status, note: r.note } ) ) } );
			setReg( { ...reg, rows: d.rows, taken: d.taken, dates: reg.dates.map( ( x ) => ( x.date === reg.date ? { ...x, taken: d.taken } : x ) ) } );
			setRows( d.rows );
			setDirty( false );
			onDone();
			refreshBadges( onBadges );
			toast( d.message, { undo: async () => {
				const b = await post( 'register', { group: groupId, date: reg.date, marks: before } );
				setReg( ( old ) => ( { ...old, rows: b.rows, taken: b.taken } ) );
				setRows( b.rows );
				onDone();
				refreshBadges( onBadges );
			} } );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	const unmarked = rows.filter( ( r ) => ! r.status ).length;
	return html`<div class="st-regwrap">
		<section class="st-card st-stack" aria-label="Register">
			<div class="st-two">
				<${ Select } label="Class group" value=${ String( groupId ) } onChange=${ ( v ) => go( 'classes/register/' + v ) } options=${ opts } />
				<${ TextInput } label="Date of the class" type="date" value=${ reg ? reg.date : date } onInput=${ ( v ) => DATE.test( v ) && go( 'classes/register/' + groupId + '/' + v ) } />
			</div>
			${ reg && reg.dates.length > 0 && html`<div class="st-chips" role="group" aria-label="Recent classes">${ reg.dates.map( ( d ) => html`<a href=${ '#/classes/register/' + groupId + '/' + d.date } class=${ 'st-chip' + ( d.date === reg.date ? ' is-on' : '' ) } aria-current=${ d.date === reg.date ? 'true' : null }>${ d.text }${ d.taken ? html` <span aria-hidden="true">✓</span><span class="st-sr"> (register taken)</span>` : '' }</a>` ) }</div>` }
			${ ! reg ? html`<${ Spinner } />` : html`<div class="st-stack">
				<div class="st-spread"><h2 class="st-h2">${ reg.group.title } · ${ reg.dateText }</h2>${ reg.taken ? html`<${ Pill } tone="teal">Register taken<//>` : html`<${ Pill } tone="gold">Not taken yet<//>` }</div>
				${ reg.reason && html`<p class=${ reg.usual ? 'st-note' : 'st-warn' }>${ reg.reason }</p>` }
				${ reg.future ? html`<p class="st-warn">This class is still to come. You can take the register on the day of the class or after it.</p>` : rows.length ? html`
					<div class="st-toolbar__row"><button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ allPresent } disabled=${ ! unmarked }><${ Icon } name="check" size=${ 16 } /> Mark everyone else present</button><span class="st-muted st-small" aria-live="polite">${ unmarked ? unmarked + ' not marked yet' : 'Everyone is marked' }</span></div>
					<ul class="st-reglist">${ rows.map( ( r, i ) => html`<${ MarkRow } key=${ r.id } r=${ r } onMark=${ ( k ) => mark( i, { status: k } ) } onNote=${ ( v ) => mark( i, { note: v } ) } />` ) }</ul>
					<div class="st-formfoot">${ dirty && html`<span class="st-muted st-small st-self-center">Changes not saved yet</span>` }<button type="button" class="st-btn st-btn--navy" onClick=${ save } disabled=${ busy || ! dirty }>${ busy ? 'Saving…' : 'Save register' }</button></div>
				` : html`<p class="st-empty">No students in this group yet. <a href=${ '#/classes/groups/' + groupId }>Add students to the group</a> first.</p>` }
			</div>` }
		</section>
		<${ Export } groups=${ data.groups } group=${ groupId } />
	</div>`;
};

/* ---------------------------------------------------------------------
 * Masterclasses
 * ------------------------------------------------------------------- */
const checkMasterclass = ( f, isNew ) => {
	const e = {};
	if ( ! f.title.trim() ) {
		e.title = 'Give the masterclass a title.';
	}
	if ( ! DATE.test( f.date ) ) {
		e.date = 'Choose the date.';
	} else if ( isNew && f.date < localToday() ) {
		e.date = 'Choose a date that is still to come.';
	}
	if ( ! TIME.test( f.start ) ) {
		e.start = 'Choose the start time.';
	}
	if ( f.end && ! TIME.test( f.end ) ) {
		e.end = 'Choose the end time.';
	} else if ( f.end && TIME.test( f.start ) && f.end <= f.start ) {
		e.end = 'The end time must be after the start time.';
	}
	if ( ! /^£?\s*\d{1,5}(\.\d{1,2})?$/.test( String( f.price ).trim() ) ) {
		e.price = 'Type the price in pounds, e.g. 25 or 25.50. Type 0 for a free masterclass.';
	}
	if ( '' !== f.capacity && ( ! /^\d{1,3}$/.test( f.capacity ) || Number( f.capacity ) > 500 ) ) {
		e.capacity = 'Places must be a whole number up to 500. Leave it empty for no limit.';
	}
	if ( f.description.length > 600 ) {
		e.description = 'Keep the description under 600 characters.';
	}
	return e;
};
const blankMc = () => ( { title: '', date: '', start: '', end: '', price: '', capacity: '', description: '', shown: true } );
const mcForm = ( m ) => ( { title: m.title, date: m.date, start: m.start, end: m.end, price: m.price, capacity: m.capacity, description: m.description, shown: m.shown } );

const McRow = ( { m } ) => html`<li><a class="st-mcrow" href=${ '#/classes/masterclasses/' + m.id }>
	<span class="st-mcrow__main"><strong>${ m.title }</strong><span class="st-muted st-small">${ m.when || 'No date yet' } · ${ m.priceText }</span></span>
	<span class="st-mcrow__pills">
		${ ! m.shown && html`<${ Pill } tone="grey">Hidden<//>` }
		${ m.past ? html`<${ Pill } tone="grey">Finished<//>` : m.soldOut ? html`<${ Pill } tone="red">Sold out<//>` : null === m.left ? html`<${ Pill } tone="teal">No place limit<//>` : html`<${ Pill } tone=${ m.left <= 3 ? 'gold' : 'teal' }>${ m.left } ${ 1 === m.left ? 'place' : 'places' } left<//>` }
		<span class="st-muted st-small">${ m.booked } booked</span>
	</span>
</a></li>`;

const McList = ( { data } ) => {
	const { upcoming, past } = data.masterclasses;
	return html`<div class="st-stack">
		<div class="st-toolbar__row st-spread">
			<p class="st-muted">One-off sessions people book and pay for. Finished ones leave the website by themselves.</p>
			<a class="st-btn st-btn--gold" href="#/classes/masterclasses/new"><${ Icon } name="plus" size=${ 18 } /> New masterclass</a>
		</div>
		${ ! data.woo && html`<p class="st-warn">WooCommerce is not active, so masterclasses can't be booked and paid for online. Visitors are sent to the contact form instead.</p>` }
		<section class="st-card st-stack" aria-label="Coming up">
			<h2 class="st-h2">Coming up</h2>
			${ upcoming.length ? html`<ul class="st-mclist">${ upcoming.map( ( m ) => html`<${ McRow } key=${ m.id } m=${ m } />` ) }</ul>` : html`<p class="st-empty">No masterclasses coming up. Add one and it appears on the website with a Reserve button.</p>` }
		</section>
		${ past.length > 0 && html`<details class="st-card st-past"><summary class="st-h3">Finished (${ past.length })</summary><ul class="st-mclist">${ past.map( ( m ) => html`<${ McRow } key=${ m.id } m=${ m } />` ) }</ul></details>` }
	</div>`;
};

const McFields = ( { form } ) => html`<div class="st-stack">
	<${ TextInput } label="Title" value=${ form.f.title } onInput=${ form.set( 'title' ) } error=${ form.errors.title } max=${ 120 } placeholder="Unseen poetry: how to get top marks" />
	<${ TextInput } label="Date" type="date" value=${ form.f.date } onInput=${ form.set( 'date' ) } error=${ form.errors.date } />
	<div class="st-two">
		<${ TextInput } label="Start time" type="time" value=${ form.f.start } onInput=${ form.set( 'start' ) } error=${ form.errors.start } />
		<${ TextInput } label="End time" type="time" value=${ form.f.end } onInput=${ form.set( 'end' ) } error=${ form.errors.end } optional=${ true } />
	</div>
	<div class="st-two">
		<${ TextInput } label="Price (£)" value=${ form.f.price } onInput=${ form.set( 'price' ) } error=${ form.errors.price } placeholder="25" />
		<${ TextInput } label="Places" type="number" value=${ form.f.capacity } onInput=${ form.set( 'capacity' ) } error=${ form.errors.capacity } optional=${ true } hint="Leave empty for no limit. Booking stops when places run out." />
	</div>
	<${ TextArea } label="Description" value=${ form.f.description } onInput=${ form.set( 'description' ) } error=${ form.errors.description } optional=${ true } rows=${ 4 } max=${ 600 } hint=${ form.f.description.length + ' of 600 characters' } />
	<${ Toggle } label="Show on the website" checked=${ form.f.shown } onChange=${ form.set( 'shown' ) } hint="Switch off to keep it hidden while you get it ready." />
</div>`;

const McEditor = ( { id, onDone } ) => {
	const isNew = 'new' === id;
	const [ m, setM ] = useState( isNew ? {} : null );
	const [ missing, setMissing ] = useState( '' );
	const form = useForm( blankMc(), ( f ) => checkMasterclass( f, isNew ) );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		if ( isNew ) {
			setM( {} );
			form.reset( blankMc() );
			return;
		}
		get( 'masterclasses/' + id ).then( ( d ) => {
			setM( d );
			form.reset( mcForm( d ) );
		} ).catch( ( e ) => setMissing( e.message ) );
	}, [ id ] );
	if ( missing ) {
		return html`<section class="st-card"><p class="st-error">${ missing }</p><a class="st-btn st-btn--navy" href="#/classes/masterclasses">Back to masterclasses</a></section>`;
	}
	if ( ! m ) {
		return html`<${ Spinner } />`;
	}
	const save = async ( e ) => {
		e.preventDefault();
		form.try();
		if ( ! form.ok ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		try {
			if ( isNew ) {
				const d = await post( 'masterclasses', form.f );
				onDone();
				toast( d.shown ? 'Masterclass added. It\'s now on the website.' : 'Masterclass added. It stays hidden until you switch on "Show on the website".' );
				go( 'classes/masterclasses/' + d.id );
			} else {
				const before = mcForm( m );
				const d = await post( 'masterclasses/' + id, form.f );
				setM( d );
				form.reset( mcForm( d ) );
				onDone();
				toast( 'Masterclass saved.', { undo: async () => {
					const b = await post( 'masterclasses/' + id, before );
					setM( b );
					form.reset( mcForm( b ) );
					onDone();
				} } );
			}
		} catch ( er ) {
			fail( form, er );
		}
		setBusy( false );
	};
	const remove = async () => {
		if ( m.booked > 0 && ! ( await confirmBox( { title: 'Delete this masterclass?', text: m.booked + ' ' + ( 1 === m.booked ? 'person has' : 'people have' ) + ' booked. Deleting it takes it off the website and stops new bookings. Existing orders are not refunded or cancelled: do that in Orders.', yes: 'Delete masterclass', danger: true } ) ) ) {
			return;
		}
		try {
			await del( 'masterclasses/' + id );
			onDone();
			go( 'classes/masterclasses' );
			toast( '"' + m.title + '" deleted.', { undo: async () => {
				await post( 'masterclasses/' + id + '/restore' );
				onDone();
				go( 'classes/masterclasses/' + id );
			} } );
		} catch ( e ) {
			toastError( e );
		}
	};
	return html`<div class="st-geditor">
		<form class="st-card st-stack" onSubmit=${ save } novalidate>
			<a class="st-back st-back--always" href="#/classes/masterclasses"><${ Icon } name="back" size=${ 18 } /> All masterclasses</a>
			<h2 class="st-h2">${ isNew ? 'New masterclass' : m.title }</h2>
			${ ! isNew && m.past && html`<p class="st-note">This masterclass has finished, so it no longer shows on the website.</p>` }
			<${ McFields } form=${ form } />
			<div class="st-formfoot">
				${ ! isNew && html`<button type="button" class="st-btn st-btn--text-danger" onClick=${ remove }><${ Icon } name="trash" size=${ 16 } /> Delete</button>` }
				<span class="st-grow"></span>
				${ isNew && html`<a class="st-btn st-btn--ghost" href="#/classes/masterclasses">Cancel</a>` }
				<button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : isNew ? 'Add masterclass' : 'Save changes' }</button>
			</div>
		</form>
		${ ! isNew && html`<section class="st-card st-stack" aria-label="Who has booked">
			<div class="st-spread"><h3 class="st-h3">Who has booked (${ m.booked })</h3>${ m.soldOut ? html`<${ Pill } tone="red">Sold out<//>` : null !== m.left ? html`<${ Pill } tone="teal">${ m.left } left<//>` : null }</div>
			${ m.attendees.length ? html`<div class="st-tablewrap"><table class="st-table"><thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Order</th><th scope="col">Booked</th></tr></thead><tbody>${ m.attendees.map( ( a ) => html`<tr><td>${ a.name }</td><td>${ a.email }</td><td>${ a.order } · ${ a.status }</td><td>${ a.date }</td></tr>` ) }</tbody></table></div>` : html`<p class="st-empty">No bookings yet. When someone books and pays, they appear here.</p>` }
		</section>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Term dates and holidays
 * ------------------------------------------------------------------- */
const checkTerm = ( f ) => {
	const e = {};
	if ( ! f.name.trim() ) {
		e.name = 'Give the term a name, e.g. "Spring Term 2027".';
	}
	if ( ! DATE.test( f.start ) ) {
		e.start = 'Choose the first day of term.';
	}
	if ( ! DATE.test( f.end ) ) {
		e.end = 'Choose the last day of term.';
	} else if ( DATE.test( f.start ) && f.end < f.start ) {
		e.end = 'The last day of term is before the first day.';
	}
	f.breaks.forEach( ( b, i ) => {
		if ( ! b.name.trim() && ! b.from ) {
			return;
		}
		let m = '';
		if ( ! b.name.trim() ) {
			m = 'Give this holiday a name, e.g. "Half term".';
		} else if ( ! DATE.test( b.from ) || ( b.to && ! DATE.test( b.to ) ) ) {
			m = 'Choose the first day of this holiday.';
		} else if ( b.to && b.to < b.from ) {
			m = 'The last day is before the first day.';
		}
		if ( m ) {
			e[ 'b' + i ] = m;
		}
	} );
	return e;
};

const Term = ( { data, onDone } ) => {
	const toForm = ( t ) => ( { name: t.name, start: t.start, end: t.end, breaks: t.breaks.map( ( b ) => ( { ...b } ) ) } );
	const form = useForm( toForm( data.term ), checkTerm );
	const [ busy, setBusy ] = useState( false );
	const setBreak = ( i, k ) => ( v ) => form.set( 'breaks' )( form.f.breaks.map( ( b, j ) => ( j === i ? { ...b, [ k ]: v } : b ) ) );
	const addBreak = () => form.set( 'breaks' )( [ ...form.f.breaks, { name: '', from: '', to: '' } ] );
	const dropBreak = ( i ) => form.set( 'breaks' )( form.f.breaks.filter( ( b, j ) => j !== i ) );
	const save = async ( e ) => {
		e.preventDefault();
		form.try();
		if ( ! form.ok ) {
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		const before = toForm( data.term );
		try {
			const t = await post( 'term', form.f );
			form.reset( toForm( t ) );
			onDone();
			toast( 'Term dates saved.', { undo: async () => {
				const b = await post( 'term', before );
				form.reset( toForm( b ) );
				onDone();
			} } );
		} catch ( er ) {
			fail( form, er );
		}
		setBusy( false );
	};
	return html`<form class="st-card st-stack st-narrowform" onSubmit=${ save } novalidate>
		<h2 class="st-h2">Term dates</h2>
		<p class="st-muted st-small">Students' "Next live class" only counts classes inside the term. Holidays are skipped, and no register is needed on those days.</p>
		<${ TextInput } label="Term name" value=${ form.f.name } onInput=${ form.set( 'name' ) } error=${ form.errors.name } max=${ 60 } placeholder="Spring Term 2027" />
		<div class="st-two">
			<${ TextInput } label="First day of term" type="date" value=${ form.f.start } onInput=${ form.set( 'start' ) } error=${ form.errors.start } />
			<${ TextInput } label="Last day of term" type="date" value=${ form.f.end } onInput=${ form.set( 'end' ) } error=${ form.errors.end } />
		</div>
		<fieldset class="st-fieldset st-stack">
			<legend class="st-h3">Holidays and days off</legend>
			${ form.f.breaks.length ? form.f.breaks.map( ( b, i ) => html`<div class="st-break" key=${ i }>
				<${ TextInput } label=${ 'Holiday ' + ( i + 1 ) } value=${ b.name } onInput=${ setBreak( i, 'name' ) } max=${ 60 } placeholder="Half term" error=${ form.errors[ 'b' + i ] } />
				<${ TextInput } label="First day" type="date" value=${ b.from } onInput=${ setBreak( i, 'from' ) } />
				<${ TextInput } label="Last day" type="date" value=${ b.to } onInput=${ setBreak( i, 'to' ) } optional=${ true } />
				<button type="button" class="st-btn st-btn--ghost st-btn--sm st-break__x" onClick=${ () => dropBreak( i ) } aria-label=${ 'Remove holiday ' + ( i + 1 ) + ( b.name ? ' (' + b.name + ')' : '' ) }><${ Icon } name="trash" size=${ 16 } /> Remove</button>
			</div>` ) : html`<p class="st-empty">No holidays added. Add half term and any days with no classes.</p>` }
			${ form.errors.breaks && html`<p class="st-field__error" role="alert">${ form.errors.breaks }</p>` }
			${ form.f.breaks.length < 12 && html`<div><button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ addBreak }><${ Icon } name="plus" size=${ 16 } /> Add a holiday</button></div>` }
		</fieldset>
		<div class="st-formfoot"><button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Saving…' : 'Save term dates' }</button></div>
	</form>`;
};

/* ---------------------------------------------------------------------
 * Timetable preview
 * ------------------------------------------------------------------- */
const Timetable = () => {
	const [ t, setT ] = useState( null );
	useEffect( () => {
		get( 'classes/timetable' ).then( setT ).catch( toastError );
	}, [] );
	if ( ! t ) {
		return html`<${ Spinner } />`;
	}
	return html`<section class="st-card st-stack" aria-label="Timetable preview">
		<div class="st-spread">
			<div><h2 class="st-h2">How the timetable looks on the website</h2><p class="st-muted st-small">${ t.term.name }${ t.term.startText ? ': ' + t.term.startText + ' to ' + t.term.endText : '' }</p></div>
			<a class="st-btn st-btn--ghost st-btn--sm" href=${ t.pageUrl } target="_blank" rel="noopener">See it on the website <${ Icon } name="external" size=${ 16 } /></a>
		</div>
		${ t.rows.length || t.masterclasses.length ? html`<div class="st-tablewrap"><table class="st-table st-ttable">
			<thead><tr><th scope="col">Class</th><th scope="col">Year group</th><th scope="col">Day</th><th scope="col">Time</th><th scope="col">Availability</th><th scope="col">Button</th></tr></thead>
			<tbody>
				${ t.rows.map( ( r ) => html`<tr><th scope="row">${ r.title }</th><td>${ r.year }</td><td>${ r.day }</td><td>${ r.time }</td><td><${ Pill } tone=${ STATUS_TONE[ r.status ] }>${ r.label }<//></td><td><span class="st-fakebtn">${ r.action }</span></td></tr>` ) }
				${ t.masterclasses.map( ( m ) => html`<tr><th scope="row">Masterclass: ${ m.title }</th><td>Any GCSE student</td><td colspan="2">${ m.when }</td><td>${ m.soldOut ? html`<${ Pill } tone="red">Sold out<//>` : null !== m.left && m.left <= 3 ? html`<${ Pill } tone="gold">Filling fast<//>` : html`<${ Pill } tone="teal">Places available<//>` }</td><td>${ m.soldOut ? '' : html`<span class="st-fakebtn st-fakebtn--gold">Reserve · ${ m.price }</span>` }</td></tr>` ) }
			</tbody>
		</table></div>` : html`<p class="st-empty">The website says "The timetable for next term will appear here soon". Add a class group to fill it.</p>` }
		${ t.term.breaks.length > 0 && html`<div><h3 class="st-h3">Holidays</h3><ul class="st-plainlist">${ t.term.breaks.map( ( b ) => html`<li>${ b.name }: ${ b.from }${ b.to !== b.from ? ' to ' + b.to : '' }</li>` ) }</ul></div>` }
	</section>`;
};

/* ---------------------------------------------------------------------
 * The screen
 * ------------------------------------------------------------------- */
export const Classes = ( { parts, onBadges } ) => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const headRef = useRef();
	const load = () => get( 'classes' ).then( ( d ) => {
		setData( d );
		setFailed( '' );
	} ).catch( ( e ) => setFailed( e.message ) );
	useEffect( () => {
		load();
	}, [] );
	const tab = TABS.find( ( t ) => t.key === parts[ 0 ] ) ? parts[ 0 ] : 'groups';
	let body;
	if ( failed ) {
		body = html`<section class="st-card"><p class="st-error">${ failed }</p><button type="button" class="st-btn st-btn--navy" onClick=${ load }>Try again</button></section>`;
	} else if ( ! data ) {
		body = html`<${ Spinner } />`;
	} else if ( 'groups' === tab && 'new' === parts[ 1 ] ) {
		body = html`<${ NewGroup } data=${ data } onDone=${ load } />`;
	} else if ( 'groups' === tab && parts[ 1 ] ) {
		body = html`<${ GroupEditor } key=${ parts[ 1 ] } id=${ parts[ 1 ] } data=${ data } onDone=${ load } onBadges=${ onBadges } />`;
	} else if ( 'register' === tab ) {
		body = html`<${ Register } data=${ data } parts=${ parts.slice( 1 ) } onDone=${ load } onBadges=${ onBadges } />`;
	} else if ( 'masterclasses' === tab && parts[ 1 ] ) {
		body = html`<${ McEditor } key=${ parts[ 1 ] } id=${ parts[ 1 ] } onDone=${ load } />`;
	} else if ( 'masterclasses' === tab ) {
		body = html`<${ McList } data=${ data } />`;
	} else if ( 'term' === tab ) {
		body = html`<${ Term } data=${ data } onDone=${ load } />`;
	} else if ( 'timetable' === tab ) {
		body = html`<${ Timetable } />`;
	} else {
		body = html`<${ GroupList } data=${ data } />`;
	}
	return html`<div class="st-page">
		<header class="st-pagehead">
			<div>
				<h1 class="st-serif st-h1" ref=${ headRef }>Classes & attendance</h1>
				${ data && html`<p class="st-muted">${ data.todayText }${ data.term.name ? ' · ' + data.term.name : '' }</p>` }
			</div>
		</header>
		${ data && data.due.length > 0 && 'register' !== tab && html`<section class="st-card st-due" aria-label="Registers to take today">
			<div><strong>${ data.due.length } ${ 1 === data.due.length ? 'class' : 'classes' } today without attendance taken</strong><p class="st-muted st-small">${ data.due.map( ( d ) => d.title ).join( ', ' ) }</p></div>
			<a class="st-btn st-btn--gold" href=${ '#/classes/register/' + data.due[ 0 ].id + '/' + data.today }>Take the register</a>
		</section>` }
		<${ Tabs } label="Classes & attendance" tabs=${ TABS } value=${ tab } onPick=${ ( k ) => go( 'classes/' + k ) } idBase="st-cls" />
		<div id="st-cls-panel" role="tabpanel" aria-labelledby=${ 'st-cls-tab-' + tab }>${ body }</div>
	</div>`;
};
