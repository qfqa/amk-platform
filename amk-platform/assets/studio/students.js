/**
 * AMK Studio: Students (list, detail with Progress / Private folder / Account, add, import, parents).
 */
import { html, useState, useEffect, useRef } from '../vendor/preact/standalone.module.js';
import { get, post, del, upload, boot } from './api.js';
import { Icon, Spinner, toast, toastError, confirmBox, TextInput, TextArea, Choices, Pager, Tabs, Chips, SearchBox, saveFile, narrow, toTop, today, useDebounced, go } from './ui.js';

const refreshBadges = ( onBadges ) => get( 'badges' ).then( onBadges ).catch( () => {} );

const FILTERS = [
	[ 'all', 'All' ],
	[ 'members', 'Members' ],
	[ 'free', 'Free accounts' ],
	[ 'review', 'Work to review' ],
	[ 'attention', 'Needs attention' ],
];

const TABS = [
	{ key: 'progress', label: 'Progress' },
	{ key: 'folder', label: 'Private folder' },
	{ key: 'account', label: 'Account' },
];

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

const Pill = ( { tone, children } ) => html`<span class=${ 'st-pill st-pill--' + ( { navy: 'navy', teal: 'teal', gold: 'gold', red: 'red' }[ tone ] || 'grey' ) }>${ children }</span>`;

const Bar = ( { percent, bad, label } ) => html`<span class="st-minibar" role="img" aria-label=${ label || percent + '%' }><span class=${ bad ? 'is-bad' : '' } style=${ 'width:' + Math.max( 0, Math.min( 100, percent || 0 ) ) + '%' }></span></span>`;

/* ---------------------------------------------------------------------
 * The list
 * ------------------------------------------------------------------- */
const StudentRow = ( { r, on } ) => html`<li><a href=${ '#/students/' + r.id + ( r.review ? '/folder' : '' ) } class=${ 'st-prow' + ( on ? ' is-on' : '' ) } aria-current=${ on ? 'true' : null }>
	<span class="st-prow__who">
		<span class="st-initials" aria-hidden="true">${ r.initials }</span>
		<span class="st-prow__name"><strong>${ r.name }</strong><span class="st-muted">${ r.groups.length ? r.groups.join( ', ' ) : 'No class group' }</span></span>
	</span>
	<span class="st-prow__mem"><span class="st-sr">Membership: </span><${ Pill } tone=${ r.mem.tone }>${ r.mem.label }<//></span>
	<span class="st-prow__prog"><${ Bar } percent=${ r.progress.percent } label=${ r.progress.percent + '% of lessons completed' } /><span class="st-muted">${ r.progress.text }</span></span>
	<span class="st-prow__needs">${ r.needs.length ? r.needs.map( ( n ) => html`<span>${ n }</span>` ) : html`<span class="st-muted"><span aria-hidden="true">—</span><span class="st-sr">Nothing needed</span></span>` }</span>
</a></li>`;

const List = ( { state, set, data, failed, selected, onReport } ) => {
	const counts = data ? data.counts : {};
	const chips = FILTERS.map( ( [ k, l ] ) => ( { key: k, label: l, count: data ? counts[ k ] : undefined } ) );
	const groups = data ? data.groups : [];
	const groupOn = /^group-/.test( state.filter ) ? state.filter : '';
	const empty = {
		all: state.search ? 'No students match "' + state.search + '". Check the spelling, or search by email address.' : 'No students yet. When someone signs up, or you add a student, they appear here.',
		members: 'No members right now.',
		free: 'No free accounts right now.',
		review: 'No work is waiting for feedback. When a student uploads a file to their private folder, it appears here.',
		attention: 'Nothing needs your attention: no failed payments, ending free access or skipped lessons.',
	};
	return html`<section class="st-plist" aria-label="Students">
		<header class="st-pagehead">
			<div>
				<h1 class="st-serif st-h1">Students</h1>
				${ data && html`<p class="st-muted">${ counts.all } ${ 1 === counts.all ? 'student' : 'students' } · ${ counts.members } ${ 1 === counts.members ? 'member' : 'members' }${ counts.review ? html` · <span class="st-pill st-pill--gold">${ counts.review } to review</span>` : '' }</p>` }
			</div>
			<div class="st-pagehead__actions">
				<a class="st-btn st-btn--ghost st-btn--sm" href="#/students/parents"><${ Icon } name="user" size=${ 16 } /> Parents${ data && data.parents ? ' (' + data.parents + ')' : '' }</a>
				<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ onReport }><${ Icon } name="download" size=${ 16 } /> Download report</button>
				<a class="st-btn st-btn--ghost st-btn--sm" href="#/students/import"><${ Icon } name="upload" size=${ 16 } /> Import</a>
				<a class="st-btn st-btn--navy st-btn--sm" href="#/students/new"><${ Icon } name="plus" size=${ 16 } /> Add student</a>
			</div>
		</header>
		<div class="st-toolbar">
			<${ Chips } label="Show" chips=${ chips } value=${ groupOn ? '' : state.filter } onPick=${ ( k ) => set( { filter: k, page: 1 } ) } />
			<div class="st-toolbar__row">
				<${ SearchBox } label="Search students by name or email" value=${ state.typed } onInput=${ ( v ) => set( { typed: v } ) } placeholder="Search by name or email" />
				${ groups.length > 0 && html`<label class="st-inline-select"><span>Class group</span>
					<select class="st-input" value=${ groupOn } onChange=${ ( e ) => set( { filter: e.currentTarget.value || 'all', page: 1 } ) }>
						<option value="">Any class group</option>
						${ groups.map( ( g ) => html`<option value=${ 'group-' + g.id } selected=${ groupOn === 'group-' + g.id }>${ g.name }</option>` ) }
					</select></label>` }
			</div>
		</div>
		${ failed && html`<p class="st-card st-error" role="alert">${ failed }</p>` }
		${ ! data && ! failed && html`<${ Spinner } />` }
		${ data && html`<div class="st-card st-card--flush">
			<div class="st-prow st-prow--head" aria-hidden="true"><span>Student</span><span>Membership</span><span>Course progress</span><span>Needs</span></div>
			${ data.rows.length ? html`<ul class="st-plist__rows">${ data.rows.map( ( r ) => html`<${ StudentRow } key=${ r.id } r=${ r } on=${ r.id === selected } />` ) }</ul>` : html`<p class="st-empty st-pad">${ groupOn ? 'No students in this class group.' : empty[ state.filter ] || empty.all }</p>` }
		</div>
		<${ Pager } page=${ data.page } pages=${ data.pages } onPage=${ ( p ) => set( { page: p } ) } label="Student pages" />` }
	</section>`;
};

/* ---------------------------------------------------------------------
 * Progress tab
 * ------------------------------------------------------------------- */
const Progress = ( { s, onChanged } ) => {
	const [ data, setData ] = useState( null );
	const [ busy, setBusy ] = useState( 0 );
	useEffect( () => {
		setData( null );
		get( 'students/' + s.id + '/progress' ).then( setData ).catch( toastError );
	}, [ s.id ] );
	const act = async ( row, op ) => {
		if ( 'reset' === op && ! await confirmBox( { title: 'Reset this lesson?', text: 'This clears ' + s.first + '\'s watch time and completion for "' + row.title + '". It cannot be undone.', yes: 'Reset lesson', danger: true } ) ) {
			return;
		}
		if ( 'quizreset' === op && ! await confirmBox( { title: 'Reset this quiz?', text: 'This removes ' + s.first + '\'s quiz scores for "' + row.title + '" and gives them all their tries back. It cannot be undone.', yes: 'Reset quiz', danger: true } ) ) {
			return;
		}
		setBusy( row.id );
		try {
			const d = await post( 'students/' + s.id + '/lessons/' + row.id, { op } );
			setData( d );
			onChanged();
			if ( 'reset' === op || 'quizreset' === op ) {
				toast( d.message );
			} else {
				toast( d.message, { undo: async () => {
					setData( await post( 'students/' + s.id + '/lessons/' + row.id, { op: 'complete' === op ? 'uncomplete' : 'complete' } ) );
					onChanged();
				} } );
			}
		} catch ( e ) {
			toastError( e );
		}
		setBusy( 0 );
	};
	if ( ! data ) {
		return html`<${ Spinner } />`;
	}
	return html`<div class="st-stack">
		<p class="st-muted st-small">Real watch time for each lesson. ⚠ Skipped means the lesson was marked done without watching enough of the video.</p>
		${ ( data.quizzes || data.attendance ) && html`<div class="st-psum">
			${ data.attendance && html`<div class="st-psum__item"><span class="st-psum__label">Attendance</span><strong class="st-psum__val">${ null === data.attendance.percent ? '—' : data.attendance.percent + '%' }</strong><span class="st-muted st-small">${ data.attendance.text }</span></div>` }
			${ data.quizzes && html`<div class="st-psum__item"><span class="st-psum__label">Quizzes</span><strong class="st-psum__val">${ data.quizzes.passed } / ${ data.quizzes.quizzes }</strong><span class="st-muted st-small">${ data.quizzes.text }</span></div>` }
		</div>` }
		${ data.attendance && data.attendance.recent.length > 0 && html`<section class="st-pcourse" aria-label="Recent classes">
			<div class="st-pcourse__head"><h3 class="st-h3">Recent classes</h3>${ boot.caps.classes && html`<a class="st-link st-small" href="#/classes/register">Open the register</a>` }</div>
			<ul class="st-att">${ data.attendance.recent.map( ( a ) => html`<li><span>${ a.dateText } · ${ a.group }</span><span class=${ 'st-attpill st-attpill--' + a.status }>${ a.label }</span>${ a.note && html`<span class="st-muted st-small">${ a.note }</span>` }</li>` ) }</ul>
		</section>` }
		${ data.courses.length ? data.courses.map( ( c ) => html`<section class="st-pcourse" aria-label=${ c.title }>
			<div class="st-pcourse__head"><h3 class="st-h3">${ c.title }</h3><span class="st-muted st-small">${ c.done } of ${ c.lessons } completed${ c.skipped ? ' · ' + c.skipped + ' skipped' : '' }</span></div>
			<${ Bar } percent=${ c.percent } label=${ c.percent + '% of this course completed' } />
			<ul class="st-watch">${ c.rows.map( ( w ) => html`<li class="st-watch__row">
				<div class="st-watch__top">
					<strong>${ w.title }</strong>
					${ w.flag ? html`<span class="st-flag st-flag--bad">⚠ ${ w.flag }</span>` : w.completed ? html`<span class="st-flag st-flag--ok">✓ Completed</span>` : w.watched ? html`<span class="st-flag">In progress</span>` : html`<span class="st-flag">Not started</span>` }
				</div>
				${ null !== w.percent && html`<${ Bar } percent=${ w.percent } bad=${ !! w.flag } label=${ w.percent + '% watched' } />` }
				<span class="st-muted st-small">${ w.line }${ w.how ? ' · ' + w.how : '' }${ w.last ? ' · Last watched ' + w.last : '' }</span>
				${ w.quiz && html`<span class=${ 'st-small st-quizline' + ( w.quiz.passed ? ' is-ok' : '' ) }>${ w.quiz.text }</span>` }
				<div class="st-watch__tools">
					${ w.completed ? html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy === w.id } onClick=${ () => act( w, 'uncomplete' ) }>Mark not complete</button>` : html`<button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy === w.id } onClick=${ () => act( w, 'complete' ) }>Mark complete</button>` }
					${ ( w.watched || w.completed ) && html`<button type="button" class="st-btn st-btn--text-danger" disabled=${ busy === w.id } onClick=${ () => act( w, 'reset' ) }>Reset lesson</button>` }
					${ w.quiz && w.quiz.tries > 0 && html`<button type="button" class="st-btn st-btn--text-danger" disabled=${ busy === w.id } onClick=${ () => act( w, 'quizreset' ) }>Reset quiz</button>` }
				</div>
			</li>` ) }</ul>
		</section>` ) : html`<p class="st-empty">${ s.first || s.name } hasn't started any courses yet. Their watch time appears here as soon as they watch a lesson.</p>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Private folder tab
 * ------------------------------------------------------------------- */
const FileCard = ( { f, onSend, onDelete } ) => {
	const [ text, setText ] = useState( f.feedback );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => setText( f.feedback ), [ f.feedback, f.id ] );
	const unchanged = text.trim() === f.feedback.trim() && '' !== f.feedback;
	const send = async () => {
		if ( ! text.trim() ) {
			setErr( 'Write your feedback before sending it.' );
			return;
		}
		setBusy( true );
		const e = await onSend( f, text );
		setBusy( false );
		setErr( e || '' );
	};
	const waiting = 'awaiting' === f.status;
	return html`<li class=${ 'st-fcard' + ( waiting ? ' is-waiting' : '' ) }>
		<div class="st-fcard__top">
			<span class="st-fcard__name"><${ Icon } name="file" size=${ 18 } /> <strong>${ f.name }</strong></span>
			<${ Pill } tone=${ waiting ? 'gold' : 'feedback' === f.status ? 'teal' : 'grey' }>${ f.statusLabel }<//>
		</div>
		<span class="st-muted st-small">${ 'tutor' === f.by ? 'Added by you' : 'Uploaded by the student' } · ${ f.added } · ${ f.size }${ f.feedbackAt ? ' · Feedback sent ' + f.feedbackAt : '' }</span>
		${ 'tutor' !== f.by && html`<${ TextArea } label="Your feedback" value=${ text } rows=${ 3 } max=${ 10000 } error=${ err } placeholder="Write feedback for the student…" onInput=${ ( v ) => {
			setText( v );
			setErr( v.trim() ? '' : err );
		} } />` }
		<div class="st-fcard__tools">
			<a class="st-btn st-btn--ghost st-btn--sm" href=${ f.url } target="_blank" rel="noopener">Open file<span class="st-sr"> ${ f.name } (opens in a new tab)</span></a>
			${ 'tutor' !== f.by && html`<button type="button" class="st-btn st-btn--navy st-btn--sm" disabled=${ busy || unchanged } onClick=${ send }>${ busy ? 'Sending…' : unchanged ? 'Feedback sent' : f.feedback ? 'Send updated feedback' : 'Send feedback' }</button>` }
			<span class="st-grow"></span>
			<button type="button" class="st-btn st-btn--text-danger" onClick=${ () => onDelete( f ) }>Delete<span class="st-sr"> ${ f.name }</span></button>
		</div>
	</li>`;
};

const Folder = ( { s, onChanged } ) => {
	const [ data, setData ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ err, setErr ] = useState( '' );
	const input = useRef();
	useEffect( () => {
		setData( null );
		get( 'students/' + s.id + '/files' ).then( setData ).catch( toastError );
	}, [ s.id ] );
	const send = async ( f, text ) => {
		try {
			const d = await post( 'folder-files/' + f.id, { feedback: text } );
			setData( { ...data, files: d.files } );
			toast( d.message );
			onChanged();
			return '';
		} catch ( e ) {
			if ( e.field ) {
				return e.message;
			}
			toastError( e );
			return '';
		}
	};
	const remove = async ( f ) => {
		if ( ! await confirmBox( { title: 'Delete this file?', text: '"' + f.name + '" will be deleted from ' + ( s.first || s.name ) + '\'s private folder, with any feedback on it. This cannot be undone.', yes: 'Delete file', danger: true } ) ) {
			return;
		}
		try {
			const d = await del( 'folder-files/' + f.id );
			setData( { ...data, files: d.files } );
			toast( 'File deleted.' );
			onChanged();
		} catch ( e ) {
			toastError( e );
		}
	};
	const pick = async ( file ) => {
		if ( ! file ) {
			return;
		}
		if ( file.size > data.maxMb * 1024 * 1024 ) {
			setErr( 'That file is bigger than ' + data.maxMb + ' MB. Try saving it as a PDF.' );
			return;
		}
		setErr( '' );
		setBusy( true );
		const form = new FormData();
		form.append( 'file', file );
		try {
			const d = await upload( 'students/' + s.id + '/files', form );
			setData( { ...data, files: d.files } );
			toast( 'File added to ' + ( s.first || s.name ) + '\'s folder.' );
		} catch ( e ) {
			if ( e.field ) {
				setErr( e.message );
			} else {
				toastError( e );
			}
		}
		setBusy( false );
		if ( input.current ) {
			input.current.value = '';
		}
	};
	if ( ! data ) {
		return html`<${ Spinner } />`;
	}
	const files = [ ...data.files ].sort( ( a, b ) => ( 'awaiting' === b.status ) - ( 'awaiting' === a.status ) );
	return html`<div class="st-stack">
		<p class="st-muted st-small">Files ${ s.first || s.name } uploads, and files you share with them. When you send feedback we email ${ s.first || 'the student' }${ data.parents ? ' and their parent' : '' }.</p>
		${ files.length ? html`<ul class="st-fcards">${ files.map( ( f ) => html`<${ FileCard } key=${ f.id } f=${ f } onSend=${ send } onDelete=${ remove } />` ) }</ul>` : html`<p class="st-empty">The folder is empty. Files ${ s.first || 'the student' } uploads from their account appear here for your feedback.</p>` }
		<label class=${ 'st-drop' + ( busy ? ' is-busy' : '' ) }>
			<input type="file" class="st-sr" ref=${ input } accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.rtf,.odt,.jpg,.jpeg,.png,.gif,.webp" disabled=${ busy } onChange=${ ( e ) => pick( e.currentTarget.files[ 0 ] ) } aria-describedby=${ err ? 'st-up-err' : null } />
			<${ Icon } name="upload" />
			<strong>${ busy ? 'Uploading…' : '+ Upload a file for ' + ( s.first || s.name ) }</strong>
			<span class="st-muted st-small">PDF, Word, PowerPoint, Excel or a picture, up to ${ data.maxMb } MB. Only ${ s.first || 'the student' }${ data.parents ? ', their parent' : '' } and staff can open it.</span>
		</label>
		${ err && html`<p class="st-field__error" id="st-up-err" role="alert">${ err }</p>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Account tab
 * ------------------------------------------------------------------- */
const Details = ( { s, onSaved } ) => {
	const [ f, setF ] = useState( { first: s.first, last: s.last, email: s.email } );
	const [ errs, setErrs ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => setF( { first: s.first, last: s.last, email: s.email } ), [ s.id, s.first, s.last, s.email ] );
	const check = ( v ) => ( {
		first: v.first.trim() ? '' : 'Type the student\'s first name.',
		email: EMAIL.test( v.email.trim() ) ? '' : 'Type a full email address, like name@example.com.',
	} );
	const change = ( k, v ) => {
		const n = { ...f, [ k ]: v };
		setF( n );
		setErrs( check( n ) );
	};
	const dirty = f.first !== s.first || f.last !== s.last || f.email !== s.email;
	const save = async ( e ) => {
		e.preventDefault();
		const c = check( f );
		setErrs( c );
		if ( c.first || c.email ) {
			return;
		}
		setBusy( true );
		try {
			const d = await post( 'students/' + s.id, f );
			onSaved( d.student );
			const b = d.before;
			toast( 'Details saved.', { undo: Object.keys( b ).length ? async () => onSaved( ( await post( 'students/' + s.id, b ) ).student ) : null } );
		} catch ( er ) {
			if ( er.field ) {
				setErrs( { [ er.field ]: er.message } );
			} else {
				toastError( er );
			}
		}
		setBusy( false );
	};
	return html`<form class="st-acard" onSubmit=${ save } novalidate>
		<h3 class="st-h3">Name and email</h3>
		<div class="st-two">
			<${ TextInput } label="First name" value=${ f.first } error=${ errs.first } max=${ 60 } onInput=${ ( v ) => change( 'first', v ) } />
			<${ TextInput } label="Last name" optional value=${ f.last } max=${ 60 } onInput=${ ( v ) => change( 'last', v ) } />
		</div>
		<${ TextInput } label="Email" type="email" value=${ f.email } error=${ errs.email } hint="They log in with this address." onInput=${ ( v ) => change( 'email', v ) } />
		<div><button type="submit" class="st-btn st-btn--navy st-btn--sm" disabled=${ busy || ! dirty }>${ busy ? 'Saving…' : 'Save changes' }</button></div>
	</form>`;
};

const Groups = ( { s, onSaved } ) => {
	const [ busy, setBusy ] = useState( false );
	if ( ! s.allGroups.length ) {
		return html`<section class="st-acard"><h3 class="st-h3">Class group</h3><p class="st-muted st-small">There are no class groups yet. Create them in Classes.</p></section>`;
	}
	const toggle = async ( id, on ) => {
		setBusy( true );
		const groups = on ? [ ...s.groups, id ] : s.groups.filter( ( g ) => g !== id );
		try {
			const d = await post( 'students/' + s.id, { groups } );
			onSaved( d.student );
			toast( 'Class group saved.', { undo: async () => onSaved( ( await post( 'students/' + s.id, { groups: d.before.groups } ) ).student ) } );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	return html`<fieldset class="st-acard st-fieldset" disabled=${ busy }>
		<legend class="st-h3">Class group</legend>
		<div class="st-checks">${ s.allGroups.map( ( g ) => html`<label class="st-check"><input type="checkbox" checked=${ s.groups.includes( g.id ) } onChange=${ ( e ) => toggle( g.id, e.currentTarget.checked ) } /> <span>${ g.name }</span></label>` ) }</div>
	</fieldset>`;
};

const Membership = ( { s, onSaved } ) => {
	const m = s.mem;
	const [ until, setUntil ] = useState( m.end || '' );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => setUntil( m.end || '' ), [ s.id, m.end ] );
	const undoWith = ( before ) => async () => onSaved( ( await post( 'students/' + s.id + '/access', { op: 'restore', manual: before.manual, until: before.until } ) ).student );
	const give = async () => {
		if ( until && until < today() ) {
			setErr( 'Choose today or a later date.' );
			return;
		}
		setBusy( true );
		try {
			const d = await post( 'students/' + s.id + '/access', { op: 'give', until } );
			onSaved( d.student );
			setErr( '' );
			toast( d.message, { undo: undoWith( d.before ) } );
		} catch ( e ) {
			if ( e.field ) {
				setErr( e.message );
			} else {
				toastError( e );
			}
		}
		setBusy( false );
	};
	const remove = async () => {
		if ( ! await confirmBox( { title: 'Remove free access?', text: ( s.first || s.name ) + ' will lose access to members-only courses and resources straight away. A paid membership, if they have one, is not affected.', yes: 'Remove access', danger: true } ) ) {
			return;
		}
		setBusy( true );
		try {
			const d = await post( 'students/' + s.id + '/access', { op: 'remove' } );
			onSaved( d.student );
			toast( d.message, { undo: undoWith( d.before ) } );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	return html`<section class="st-acard">
		<h3 class="st-h3">Membership</h3>
		<div class="st-mem"><${ Pill } tone=${ m.tone }>${ m.label }<//><span class="st-muted st-small">${ m.detail }</span></div>
		${ m.subUrl && html`<a class="st-link" href=${ m.subUrl } target="_blank" rel="noopener">Open the subscription <${ Icon } name="external" size=${ 16 } /><span class="st-sr"> (opens in a new tab)</span></a>` }
		<div class="st-giveaccess">
			<${ TextInput } label=${ m.manual ? 'Free access until' : 'Give free access until' } type="date" value=${ until } error=${ err } optional hint="Leave empty for no end date." onInput=${ ( v ) => {
				setUntil( v );
				setErr( v && v < today() ? 'Choose today or a later date.' : '' );
			} } />
			<button type="button" class="st-btn st-btn--navy st-btn--sm st-self-start" disabled=${ busy || ( m.manual && until === ( m.end || '' ) ) } onClick=${ give }>${ m.manual ? 'Change end date' : 'Give free access' }</button>
		</div>
		${ m.manual && html`<button type="button" class="st-btn st-btn--text-danger st-self-start" disabled=${ busy } onClick=${ remove }>Remove free access</button>` }
	</section>`;
};

const Parents = ( { s, onSaved } ) => {
	const [ email, setEmail ] = useState( '' );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const add = async ( e, given ) => {
		if ( e ) {
			e.preventDefault();
		}
		const v = ( given || email ).trim();
		if ( ! EMAIL.test( v ) ) {
			setErr( 'Type the parent\'s email address.' );
			return;
		}
		setBusy( true );
		try {
			const d = await post( 'students/' + s.id + '/parents', { email: v } );
			onSaved( d );
			setEmail( '' );
			setErr( '' );
			toast( 'Parent linked. They can now see ' + ( s.first || s.name ) + '\'s progress.' );
		} catch ( er ) {
			if ( er.field ) {
				setErr( er.message );
			} else {
				toastError( er );
			}
		}
		setBusy( false );
	};
	const remove = async ( p ) => {
		try {
			onSaved( await del( 'students/' + s.id + '/parents/' + p.id ) );
			toast( p.name + ' is no longer linked.', { undo: async () => onSaved( await post( 'students/' + s.id + '/parents', { parent: p.id } ) ) } );
		} catch ( er ) {
			toastError( er );
		}
	};
	const suggested = s.parentEmail && ! s.parents.some( ( p ) => p.email.toLowerCase() === s.parentEmail.toLowerCase() ) ? s.parentEmail : '';
	return html`<section class="st-acard">
		<h3 class="st-h3">Parent</h3>
		${ s.parents.length ? html`<ul class="st-plinks">${ s.parents.map( ( p ) => html`<li><span><strong>${ p.name }</strong><span class="st-muted st-small">${ p.email }</span></span><button type="button" class="st-btn st-btn--text-danger" onClick=${ () => remove( p ) }>Remove<span class="st-sr"> ${ p.name }</span></button></li>` ) }</ul>` : html`<p class="st-muted st-small">No parent linked.</p>` }
		${ suggested && html`<p class="st-note">The email given for a parent at sign-up is ${ suggested }. <button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy } onClick=${ () => add( null, suggested ) }>Link this parent</button></p>` }
		<form class="st-inlineform" onSubmit=${ add } novalidate>
			<${ TextInput } label="Add a parent by email" type="email" value=${ email } error=${ err } hint="The parent needs their own parent account first (they sign up on the Log in page as a parent or guardian)." onInput=${ ( v ) => {
				setEmail( v );
				setErr( v && ! EMAIL.test( v.trim() ) ? 'Type a full email address, like name@example.com.' : '' );
			} } />
			<button type="submit" class="st-btn st-btn--ghost st-btn--sm st-self-start" disabled=${ busy }>Link parent</button>
		</form>
	</section>`;
};

const Notes = ( { s, onSaved } ) => {
	const [ text, setText ] = useState( s.notes );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => setText( s.notes ), [ s.id, s.notes ] );
	const save = async () => {
		setBusy( true );
		try {
			const d = await post( 'students/' + s.id, { notes: text } );
			onSaved( d.student );
			toast( 'Notes saved.', { undo: async () => onSaved( ( await post( 'students/' + s.id, { notes: d.before.notes } ) ).student ) } );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	return html`<section class="st-acard">
		<${ TextArea } label="Private notes" value=${ text } rows=${ 4 } max=${ 5000 } hint="Only staff can see these notes. Students and parents never see them." onInput=${ setText } />
		<div><button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy || text === s.notes } onClick=${ save }>Save notes</button></div>
	</section>`;
};

const Account = ( { s, onSaved } ) => {
	const [ busy, setBusy ] = useState( false );
	const reset = async () => {
		if ( ! await confirmBox( { title: 'Send a password email?', text: 'We will email ' + s.email + ' a link to choose a new password. Their current password keeps working until they change it.', yes: 'Send email' } ) ) {
			return;
		}
		setBusy( true );
		try {
			toast( ( await post( 'students/' + s.id + '/password' ) ).message );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	return html`<div class="st-stack">
		<${ Details } s=${ s } onSaved=${ onSaved } />
		<${ Groups } s=${ s } onSaved=${ onSaved } />
		<${ Membership } s=${ s } onSaved=${ onSaved } />
		<section class="st-acard">
			<h3 class="st-h3">Password</h3>
			<p class="st-muted st-small">If ${ s.first || 'they' } can't log in, send an email with a link to choose a new password.</p>
			<div><button type="button" class="st-btn st-btn--ghost st-btn--sm" disabled=${ busy } onClick=${ reset }>Send a password reset email</button></div>
		</section>
		<${ Parents } s=${ s } onSaved=${ onSaved } />
		<${ Notes } s=${ s } onSaved=${ onSaved } />
		<p class="st-muted st-small">Joined ${ s.joined }.</p>
	</div>`;
};

/* ---------------------------------------------------------------------
 * The detail panel
 * ------------------------------------------------------------------- */
const Detail = ( { id, tab, onChanged } ) => {
	const [ s, setS ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const head = useRef();
	useEffect( () => {
		setS( null );
		setFailed( '' );
		get( 'students/' + id ).then( ( d ) => {
			setS( d );
			if ( head.current && narrow() ) {
				head.current.focus();
			}
		} ).catch( ( e ) => setFailed( e.message ) );
	}, [ id ] );
	const saved = ( d ) => {
		setS( d );
		onChanged();
	};
	const current = TABS.some( ( t ) => t.key === tab ) ? tab : ( s && s.review ? 'folder' : 'progress' );
	return html`<aside class="st-pdetail" aria-label="Student">
		<a class="st-back" href="#/students"><${ Icon } name="back" size=${ 18 } /> All students</a>
		${ failed && html`<p class="st-error" role="alert">${ failed }</p>` }
		${ ! s && ! failed && html`<${ Spinner } />` }
		${ s && html`<div class="st-pdetail__head">
			<span class="st-initials st-initials--lg" aria-hidden="true">${ s.initials }</span>
			<div class="st-pdetail__who">
				<h2 class="st-serif st-h1s" tabIndex="-1" ref=${ head }>${ s.name }</h2>
				<span class="st-muted st-small">${ s.groupNames.length ? s.groupNames.join( ', ' ) : 'No class group' }</span>
				<span><${ Pill } tone=${ s.mem.tone }>${ s.mem.label }<//></span>
			</div>
		</div>
		<${ Tabs } label="Student details" idBase="st-stu" value=${ current } tabs=${ TABS.map( ( t ) => ( { ...t, count: 'folder' === t.key ? s.review : 0 } ) ) } onPick=${ ( k ) => go( 'students/' + s.id + '/' + k ) } />
		<div id="st-stu-panel" role="tabpanel" aria-labelledby=${ 'st-stu-tab-' + current } class="st-pdetail__panel">
			${ 'progress' === current && html`<${ Progress } s=${ s } onChanged=${ onChanged } />` }
			${ 'folder' === current && html`<${ Folder } s=${ s } onChanged=${ () => {
				onChanged();
				get( 'students/' + s.id ).then( setS ).catch( () => {} );
			} } />` }
			${ 'account' === current && html`<${ Account } s=${ s } onSaved=${ saved } />` }
		</div>` }
	</aside>`;
};

/* ---------------------------------------------------------------------
 * Add a student
 * ------------------------------------------------------------------- */
const AddStudent = ( { onDone } ) => {
	const [ f, setF ] = useState( { first: '', last: '', email: '', type: 'student', until: '', groups: [], parent: '' } );
	const [ errs, setErrs ] = useState( {} );
	const [ touched, setTouched ] = useState( {} );
	const [ groups, setGroups ] = useState( [] );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		get( 'students?page=1' ).then( ( d ) => setGroups( d.groups ) ).catch( () => {} );
	}, [] );
	const check = ( v ) => ( {
		first: v.first.trim() ? '' : 'Type the student\'s first name.',
		email: EMAIL.test( v.email.trim() ) ? '' : 'Type a full email address, like name@example.com.',
		until: v.until && v.until < today() ? 'Choose today or a later date.' : '',
		parent: v.parent && ! EMAIL.test( v.parent.trim() ) ? 'Type a full email address, or leave this empty.' : '',
	} );
	const change = ( k, v ) => {
		const n = { ...f, [ k ]: v };
		setF( n );
		setTouched( { ...touched, [ k ]: true } );
		setErrs( check( n ) );
	};
	const shown = ( k ) => ( touched[ k ] ? errs[ k ] : '' );
	const save = async ( e ) => {
		e.preventDefault();
		const c = check( f );
		setErrs( c );
		setTouched( { first: true, email: true, until: true, parent: true } );
		if ( Object.values( c ).some( Boolean ) ) {
			return;
		}
		setBusy( true );
		try {
			const d = await post( 'students', f );
			toast( d.message );
			onDone();
			go( 'students/' + d.student.id + '/account' );
		} catch ( er ) {
			if ( er.field ) {
				setErrs( { [ er.field ]: er.message } );
				setTouched( { [ er.field ]: true } );
			} else {
				toastError( er );
			}
		}
		setBusy( false );
	};
	return html`<div class="st-page st-narrowpage">
		<a class="st-back st-back--always" href="#/students"><${ Icon } name="back" size=${ 18 } /> Students</a>
		<header><h1 class="st-serif st-h1">Add a student</h1><p class="st-muted">We create the account and email them a link to set their own password.</p></header>
		<form class="st-card st-stack" onSubmit=${ save } novalidate>
			<div class="st-two">
				<${ TextInput } label="First name" value=${ f.first } error=${ shown( 'first' ) } max=${ 60 } autoFocus onInput=${ ( v ) => change( 'first', v ) } />
				<${ TextInput } label="Last name" optional value=${ f.last } max=${ 60 } onInput=${ ( v ) => change( 'last', v ) } />
			</div>
			<${ TextInput } label="Email" type="email" value=${ f.email } error=${ shown( 'email' ) } hint="They will log in with this address." onInput=${ ( v ) => change( 'email', v ) } />
			<div class="st-field"><span class="st-field__label" id="st-add-type">Account</span>
				<${ Choices } label="Account" name="type" value=${ f.type } onChange=${ ( v ) => change( 'type', v ) } options=${ [
					{ value: 'student', label: 'Student with free access', desc: 'Can watch members-only courses without paying, for example a student you teach in person.' },
					{ value: 'free', label: 'Free account', desc: 'Free courses and resources only. They can buy a membership later.' },
				] } />
			</div>
			${ 'student' === f.type && html`<${ TextInput } label="Free access until" type="date" optional value=${ f.until } error=${ shown( 'until' ) } hint="Leave empty for no end date." onInput=${ ( v ) => change( 'until', v ) } />` }
			${ groups.length > 0 && html`<fieldset class="st-fieldset"><legend class="st-field__label">Class group <span class="st-muted">(optional)</span></legend>
				<div class="st-checks">${ groups.map( ( g ) => html`<label class="st-check"><input type="checkbox" checked=${ f.groups.includes( g.id ) } onChange=${ ( e ) => change( 'groups', e.currentTarget.checked ? [ ...f.groups, g.id ] : f.groups.filter( ( x ) => x !== g.id ) ) } /> <span>${ g.name }</span></label>` ) }</div>
			</fieldset>` }
			<${ TextInput } label="Parent's email" type="email" optional value=${ f.parent } error=${ shown( 'parent' ) } hint="Lets a parent follow progress. If they already have a parent account it is linked now; if not, it is linked when they sign up with this email." onInput=${ ( v ) => change( 'parent', v ) } />
			<div class="st-formfoot"><a class="st-btn st-btn--ghost" href="#/students">Cancel</a><button type="submit" class="st-btn st-btn--navy" disabled=${ busy }>${ busy ? 'Adding…' : 'Add student' }</button></div>
		</form>
	</div>`;
};

/* ---------------------------------------------------------------------
 * Import from a spreadsheet
 * ------------------------------------------------------------------- */
const TEMPLATE = 'First name,Last name,Email,Class group,Access until,Account,Parent email\r\nElla,Morgan,ella@example.com,,31/07/2027,student,parent@example.com\r\n';

const Import = ( { onDone } ) => {
	const [ file, setFile ] = useState( null );
	const [ res, setRes ] = useState( null );
	const [ err, setErr ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const run = async ( mode ) => {
		if ( ! file ) {
			setErr( 'Choose the spreadsheet saved as CSV.' );
			return;
		}
		if ( 'add' === mode && ! await confirmBox( { title: 'Add ' + res.ready + ( 1 === res.ready ? ' student?' : ' students?' ), text: 'We create the accounts and email each person a link to set a password. Lines with a problem are skipped.', yes: 'Add students' } ) ) {
			return;
		}
		setBusy( mode );
		const form = new FormData();
		form.append( 'file', file );
		form.append( 'mode', mode );
		try {
			const d = await upload( 'students/import', form );
			setRes( d );
			setErr( '' );
			if ( 'add' === mode ) {
				toast( d.added + ( 1 === d.added ? ' student added.' : ' students added.' ) + ' Each was emailed a link to set a password.' );
				onDone();
			}
		} catch ( e ) {
			if ( e.field || 422 === e.status ) {
				setErr( e.message );
			} else {
				toastError( e );
			}
		}
		setBusy( '' );
	};
	return html`<div class="st-page st-narrowpage">
		<a class="st-back st-back--always" href="#/students"><${ Icon } name="back" size=${ 18 } /> Students</a>
		<header><h1 class="st-serif st-h1">Import students</h1><p class="st-muted">Add many students at once from a spreadsheet. Nothing is added until you have checked the list.</p></header>
		<section class="st-card st-stack">
			<h2 class="st-h2">1. Prepare the spreadsheet</h2>
			<p>One student per row. The columns are: <strong>First name</strong>, <strong>Last name</strong>, <strong>Email</strong>, and optionally <strong>Class group</strong>, <strong>Access until</strong> (a date like 31/07/2027), <strong>Account</strong> ("student" or "free") and <strong>Parent email</strong>. Save it as CSV (in Excel or Google Sheets: File → Save as / Download → CSV).</p>
			<div><button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ () => saveFile( 'amk-students-template.csv', '\ufeff' + TEMPLATE ) }><${ Icon } name="download" size=${ 16 } /> Download a template</button></div>
		</section>
		<section class="st-card st-stack">
			<h2 class="st-h2">2. Check the file</h2>
			<div class="st-field">
				<label class="st-field__label" for="st-imp-file">Spreadsheet (CSV, up to 1 MB, 500 rows)</label>
				<input id="st-imp-file" type="file" class="st-input" accept=".csv,text/csv" aria-invalid=${ err ? 'true' : null } aria-describedby=${ err ? 'st-imp-err' : null } onChange=${ ( e ) => {
					setFile( e.currentTarget.files[ 0 ] || null );
					setRes( null );
					setErr( '' );
				} } />
				${ err && html`<span class="st-field__error" id="st-imp-err" role="alert">${ err }</span>` }
			</div>
			<div><button type="button" class="st-btn st-btn--navy st-btn--sm" disabled=${ !! busy || ! file } onClick=${ () => run( 'check' ) }>${ 'check' === busy ? 'Checking…' : 'Check the file' }</button></div>
		</section>
		${ res && html`<section class="st-card st-stack" aria-live="polite">
			<h2 class="st-h2">${ 'add' === res.mode ? 'Done' : '3. Add the students' }</h2>
			<p>${ 'add' === res.mode ? res.added + ( 1 === res.added ? ' student was added.' : ' students were added.' ) : res.ready + ( 1 === res.ready ? ' student is ready to add.' : ' students are ready to add.' ) }${ res.bad ? ' ' + res.bad + ( 1 === res.bad ? ' line has a problem and will be skipped.' : ' lines have a problem and will be skipped.' ) : '' }</p>
			<div class="st-tablewrap"><table class="st-table">
				<thead><tr><th scope="col">Line</th><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Account</th><th scope="col">Result</th></tr></thead>
				<tbody>${ res.rows.map( ( r ) => html`<tr class=${ r.problem ? 'is-bad' : '' }><td>${ r.line }</td><td>${ r.name }</td><td>${ r.email }</td><td>${ r.what }</td><td>${ r.problem ? html`<span class="st-error">${ r.problem }</span>` : r.added ? html`<span class="st-flag st-flag--ok">✓ Added</span>` : 'Ready' }</td></tr>` ) }</tbody>
			</table></div>
			${ 'check' === res.mode && res.ready > 0 && html`<div><button type="button" class="st-btn st-btn--gold" disabled=${ !! busy } onClick=${ () => run( 'add' ) }>${ 'add' === busy ? 'Adding…' : 'Add ' + res.ready + ( 1 === res.ready ? ' student' : ' students' ) }</button></div>` }
			${ 'add' === res.mode && html`<div><a class="st-btn st-btn--navy" href="#/students">Back to students</a></div>` }
		</section>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * Parents
 * ------------------------------------------------------------------- */
const ParentsList = () => {
	const [ typed, setTyped ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const search = useDebounced( typed, 350 );
	useEffect( () => setPage( 1 ), [ search ] );
	useEffect( () => {
		get( 'parents?page=' + page + '&search=' + encodeURIComponent( search ) ).then( setData ).catch( toastError );
	}, [ page, search ] );
	return html`<div class="st-page">
		<a class="st-back st-back--always" href="#/students"><${ Icon } name="back" size=${ 18 } /> Students</a>
		<header class="st-pagehead"><div><h1 class="st-serif st-h1">Parents</h1><p class="st-muted">Parent accounts and the children linked to them. To link a parent, open the student and use Account → Parent.</p></div></header>
		<${ SearchBox } label="Search parents by name or email" value=${ typed } onInput=${ setTyped } placeholder="Search by name or email" />
		${ ! data ? html`<${ Spinner } />` : data.rows.length ? html`<ul class="st-card st-card--flush st-parents">${ data.rows.map( ( p ) => html`<li>
			<span class="st-initials" aria-hidden="true">${ p.initials }</span>
			<span class="st-parents__who"><strong>${ p.name }</strong><span class="st-muted st-small">${ p.email }</span></span>
			<span class="st-parents__kids">${ p.children.length ? p.children.map( ( k ) => html`<a class="st-btn st-btn--ghost st-btn--sm" href=${ '#/students/' + k.id }>${ k.name }</a>` ) : html`<span class="st-muted st-small">No child linked</span>` }</span>
		</li>` ) }</ul>` : html`<p class="st-card st-empty">${ search ? 'No parents match "' + search + '".' : 'No parent accounts yet. They are created when a parent signs up, or when you link a parent to a student.' }</p>` }
		${ data && html`<${ Pager } page=${ data.page } pages=${ data.pages } onPage=${ setPage } label="Parent pages" />` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * The screen
 * ------------------------------------------------------------------- */
export const Students = ( { parts, onBadges } ) => {
	const first = parts[ 0 ] || '';
	const fromRoute = 'filter' === first && parts[ 1 ] ? parts[ 1 ] : '';
	const [ state, setState ] = useState( { filter: fromRoute || 'all', typed: '', page: 1 } );
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ tick, setTick ] = useState( 0 );
	const search = useDebounced( state.typed, 350 );
	const set = ( p ) => setState( ( s ) => ( { ...s, ...p } ) );
	useEffect( () => {
		if ( fromRoute ) {
			set( { filter: fromRoute, page: 1 } );
		}
	}, [ fromRoute ] );
	useEffect( () => set( { page: 1 } ), [ search ] );
	useEffect( () => {
		let live = true;
		get( 'students?filter=' + encodeURIComponent( state.filter ) + '&search=' + encodeURIComponent( search ) + '&page=' + state.page ).then( ( d ) => {
			if ( live ) {
				setData( d );
				setFailed( '' );
			}
		} ).catch( ( e ) => live && setFailed( e.message ) );
		return () => {
			live = false;
		};
	}, [ state.filter, search, state.page, tick ] );
	const id = /^\d+$/.test( first ) ? parseInt( first, 10 ) : 0;
	useEffect( () => {
		if ( id && narrow() ) {
			toTop();
		}
	}, [ id ] );
	const changed = () => {
		setTick( ( t ) => t + 1 );
		refreshBadges( onBadges );
	};
	const report = async () => {
		try {
			const d = await get( 'students/export?filter=' + encodeURIComponent( state.filter ) + '&search=' + encodeURIComponent( search ) );
			saveFile( d.filename, d.csv );
			toast( 'Report downloaded: ' + d.count + ( 1 === d.count ? ' student.' : ' students.' ) );
		} catch ( e ) {
			toastError( e );
		}
	};
	if ( 'new' === first ) {
		return html`<${ AddStudent } onDone=${ changed } />`;
	}
	if ( 'import' === first ) {
		return html`<${ Import } onDone=${ changed } />`;
	}
	if ( 'parents' === first ) {
		return html`<${ ParentsList } />`;
	}
	return html`<div class=${ 'st-people' + ( id ? ' is-detail' : '' ) }>
		<${ List } state=${ state } set=${ set } data=${ data } failed=${ failed } selected=${ id } onReport=${ report } />
		${ id ? html`<${ Detail } key=${ id } id=${ id } tab=${ parts[ 1 ] || '' } onChanged=${ changed } />` : html`<aside class="st-pdetail st-pdetail--hint" aria-label="Student"><${ Icon } name="students" size=${ 32 } /><p class="st-muted">Choose a student to see their progress, private folder and account.</p></aside>` }
	</div>`;
};
