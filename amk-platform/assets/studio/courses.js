/**
 * AMK Studio: Courses & videos (course list, lessons, lesson editor, course settings, new-course wizard).
 */
import { html, useState, useEffect, useRef, useCallback } from '../vendor/preact/standalone.module.js';
import { get, post, del, upload, boot } from './api.js';
import { Icon, Spinner, toast, toastError, confirmBox, TextInput, TextArea, Select, Choices, Toggle, Field, useDebounced, go } from './ui.js';

const SUBJECTS = boot.subjects || {};
const STEPS = [
	[ 'details', 'Details' ],
	[ 'video', 'Video' ],
	[ 'access', 'Who can watch' ],
	[ 'files', 'Files' ],
	[ 'quiz', 'Quiz' ],
];
const ACCESS_DESC = {
	'': 'Follows the course: free courses are open to everyone allowed in, paid courses to students only.',
	public: 'Anyone can watch, without logging in. Good for a free preview.',
	free_account: 'Anyone with a free account who is logged in.',
	students: 'Only enrolled (paying) students.',
};

const refreshBadges = ( onBadges ) => get( 'badges' ).then( onBadges ).catch( () => {} );

/* ---------------------------------------------------------------------
 * Small pieces
 * ------------------------------------------------------------------- */
const Pill = ( { tone, children } ) => html`<span class=${ 'st-pill st-pill--' + tone }>${ children }</span>`;

const lessonMeta = ( l ) => [ l.hasVideo ? ( l.lengthText ? l.lengthText + ' · ' : '' ) + l.providerLabel : 'No video yet', l.accessLabel ].join( ' · ' );

const RowMenu = ( { lesson, courses, courseId, onAction } ) => {
	const [ open, setOpen ] = useState( false );
	const ref = useRef();
	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const away = ( e ) => ref.current && ! ref.current.contains( e.target ) && setOpen( false );
		const key = ( e ) => 'Escape' === e.key && setOpen( false );
		document.addEventListener( 'pointerdown', away );
		document.addEventListener( 'keydown', key );
		const first = ref.current.querySelector( '[role=menuitem]' );
		if ( first ) {
			first.focus();
		}
		return () => {
			document.removeEventListener( 'pointerdown', away );
			document.removeEventListener( 'keydown', key );
		};
	}, [ open ] );
	const act = ( a ) => {
		setOpen( false );
		onAction( a, lesson );
	};
	const others = courses.filter( ( c ) => c.id !== courseId );
	return html`<div class="st-menu" ref=${ ref }>
		<button type="button" class="st-iconbtn" aria-haspopup="menu" aria-expanded=${ open ? 'true' : 'false' } aria-label=${ 'More actions for ' + lesson.title } onClick=${ () => setOpen( ! open ) }><${ Icon } name="more" /></button>
		${ open && html`<div class="st-menu__list" role="menu">
			<button type="button" role="menuitem" onClick=${ () => act( 'duplicate' ) }>Duplicate</button>
			${ others.length > 0 && html`<button type="button" role="menuitem" onClick=${ () => act( 'move' ) }>Move to another course…</button>` }
			<button type="button" role="menuitem" onClick=${ () => act( 'publish' === lesson.status ? 'unpublish' : 'publish' ) }>${ 'publish' === lesson.status ? 'Unpublish (make a draft)' : 'Publish' }</button>
			<button type="button" role="menuitem" class="is-danger" onClick=${ () => act( 'delete' ) }>Delete</button>
		</div>` }
	</div>`;
};

const MoveDialog = ( { lesson, courses, courseId, onClose } ) => {
	const others = courses.filter( ( c ) => c.id !== courseId );
	const [ to, setTo ] = useState( others.length ? String( others[ 0 ].id ) : '' );
	const ref = useRef();
	useEffect( () => {
		const s = ref.current.querySelector( 'select' );
		if ( s ) {
			s.focus();
		}
		const key = ( e ) => 'Escape' === e.key && onClose( null );
		document.addEventListener( 'keydown', key );
		return () => document.removeEventListener( 'keydown', key );
	}, [] );
	const opts = {};
	others.forEach( ( c ) => ( opts[ String( c.id ) ] = c.title ) );
	return html`<div class="st-modal" onClick=${ ( e ) => e.target === e.currentTarget && onClose( null ) }>
		<div class="st-modal__box" role="dialog" aria-modal="true" aria-labelledby="st-mv-t" ref=${ ref }>
			<h2 id="st-mv-t" class="st-modal__title">Move "${ lesson.title }"</h2>
			<${ Select } label="Move to this course" value=${ to } onChange=${ setTo } options=${ opts } hint="The lesson goes to the end of that course." />
			<div class="st-modal__actions">
				<button type="button" class="st-btn st-btn--ghost" onClick=${ () => onClose( null ) }>Cancel</button>
				<button type="button" class="st-btn st-btn--navy" onClick=${ () => onClose( parseInt( to, 10 ) ) }>Move lesson</button>
			</div>
		</div>
	</div>`;
};

/* ---------------------------------------------------------------------
 * Course list (left)
 * ------------------------------------------------------------------- */
const CourseList = ( { courses, current } ) => html`<nav class="st-clist" aria-label="Courses">
	<div class="st-clist__head"><h1 class="st-serif st-h1s">Courses</h1><a class="st-btn st-btn--navy st-btn--sm" href="#/courses/new"><${ Icon } name="plus" size=${ 16 } /> New course</a></div>
	${ null === courses ? html`<${ Spinner } />` : courses.length ? html`<ul>${ courses.map( ( c ) => html`<li><a href=${ '#/courses/' + c.id } class=${ 'st-citem' + ( c.id === current ? ' is-on' : '' ) } aria-current=${ c.id === current ? 'page' : null }>
		<strong>${ c.title }</strong>
		<span class="st-citem__meta"><${ Pill } tone=${ 'free' === c.type ? 'teal' : 'gold' }>${ 'free' === c.type ? 'Free' : 'Paid' }<//>${ 'draft' === c.status && html`<${ Pill } tone="grey">Draft<//>` }${ c.withVideo } of ${ c.lessons } videos</span>
		<span class="st-minibar" aria-hidden="true"><span style=${ 'width:' + ( c.lessons ? Math.round( ( c.withVideo / c.lessons ) * 100 ) : 0 ) + '%' }></span></span>
	</a></li>` ) }</ul>` : html`<p class="st-empty">No courses yet. Create your first one with "New course".</p>` }
</nav>`;

/* ---------------------------------------------------------------------
 * Lessons of a course (middle)
 * ------------------------------------------------------------------- */
const LessonList = ( { course, courses, lessonId, onCourse, onBadges, reloadList } ) => {
	const [ moving, setMoving ] = useState( null );
	const [ drag, setDrag ] = useState( null );
	const [ over, setOver ] = useState( null );
	const lessons = course.lessonList;

	const saveOrder = async ( ids, msg ) => {
		try {
			const r = await post( 'courses/' + course.id + '/order', { ids } );
			onCourse( r.course );
			toast( msg, {
				undo: async () => {
					const back = await post( 'courses/' + course.id + '/order', { ids: r.before } );
					onCourse( back.course );
				},
			} );
		} catch ( e ) {
			toastError( e );
		}
	};
	const move = ( i, dir ) => {
		const ids = lessons.map( ( l ) => l.id );
		const j = i + dir;
		if ( j < 0 || j >= ids.length ) {
			return;
		}
		[ ids[ i ], ids[ j ] ] = [ ids[ j ], ids[ i ] ];
		saveOrder( ids, 'Lesson moved ' + ( dir < 0 ? 'up' : 'down' ) + '.' );
	};
	const drop = ( to ) => {
		if ( null === drag || drag === to ) {
			setDrag( null );
			setOver( null );
			return;
		}
		const ids = lessons.map( ( l ) => l.id );
		const [ it ] = ids.splice( drag, 1 );
		ids.splice( to, 0, it );
		setDrag( null );
		setOver( null );
		saveOrder( ids, 'New order saved.' );
	};

	const reload = async () => {
		const c = await get( 'courses/' + course.id );
		onCourse( c );
		reloadList();
		refreshBadges( onBadges );
	};

	const action = async ( a, l ) => {
		try {
			if ( 'duplicate' === a ) {
				const copy = await post( 'lessons/' + l.id + '/duplicate' );
				await reload();
				toast( 'Copy made: "' + copy.title + '" (a draft).', {
					undo: async () => {
						await del( 'lessons/' + copy.id );
						await reload();
					},
				} );
			} else if ( 'publish' === a || 'unpublish' === a ) {
				const r = await post( 'lessons/' + l.id, { status: 'publish' === a ? 'publish' : 'draft' } );
				await reload();
				toast( 'publish' === a ? 'Lesson published.' : 'Lesson is now a draft (hidden from students).', {
					undo: async () => {
						await post( 'lessons/' + l.id, { status: r.before.status } );
						await reload();
					},
				} );
			} else if ( 'delete' === a ) {
				await del( 'lessons/' + l.id );
				if ( lessonId === l.id ) {
					go( 'courses/' + course.id );
				}
				await reload();
				toast( 'Lesson deleted.', {
					undo: async () => {
						await post( 'lessons/' + l.id + '/restore' );
						await reload();
					},
				} );
			} else if ( 'move' === a ) {
				setMoving( l );
			}
		} catch ( e ) {
			toastError( e );
		}
	};
	const doMove = async ( to ) => {
		const l = moving;
		setMoving( null );
		if ( ! to ) {
			return;
		}
		try {
			const r = await post( 'lessons/' + l.id + '/move', { course: to } );
			if ( lessonId === l.id ) {
				go( 'courses/' + course.id );
			}
			await reload();
			const name = ( courses.find( ( c ) => c.id === to ) || {} ).title || 'the other course';
			toast( 'Moved to "' + name + '".', {
				undo: async () => {
					await post( 'lessons/' + l.id + '/move', { course: r.before.course } );
					const c = await get( 'courses/' + course.id );
					const ids = c.lessonList.map( ( x ) => x.id ).filter( ( x ) => x !== l.id );
					ids.splice( Math.max( 0, lessons.findIndex( ( x ) => x.id === l.id ) ), 0, l.id );
					await post( 'courses/' + course.id + '/order', { ids } );
					await reload();
				},
			} );
		} catch ( e ) {
			toastError( e );
		}
	};
	const addLesson = async () => {
		try {
			const l = await post( 'courses/' + course.id + '/lessons', { title: '' } );
			await reload();
			go( 'courses/' + course.id + '/lesson/' + l.id + '/details' );
			toast( 'New lesson added (a draft until you publish it).' );
		} catch ( e ) {
			toastError( e );
		}
	};
	const live = 'publish' === course.status;

	return html`<section class="st-lessons" aria-labelledby="st-course-title">
		<a class="st-back" href="#/courses"><${ Icon } name="back" size=${ 18 } /> All courses</a>
		<div class="st-card st-coursehead">
			<div class="st-coursehead__text">
				<span class="st-muted">${ course.subjectLabel || 'No subject' } · ${ course.lessons } ${ 1 === course.lessons ? 'lesson' : 'lessons' } · ${ course.accessLabel }</span>
				<h2 id="st-course-title" class="st-serif st-h1s">${ course.title }</h2>
				<span class="st-muted">${ course.withVideo } of ${ course.lessons } lessons have a video</span>
			</div>
			<div class="st-coursehead__actions">
				${ live ? html`<span class="st-live"><span class="st-dot st-dot--teal" aria-hidden="true"></span>Live on website</span>` : html`<span class="st-live st-live--draft">Draft: not on the website</span>` }
				<a class="st-btn st-btn--ghost st-btn--sm" href=${ '#/courses/' + course.id + '/settings' }>Course settings</a>
				<button type="button" class="st-btn st-btn--gold st-btn--sm" onClick=${ addLesson }><${ Icon } name="plus" size=${ 16 } /> Add lesson</button>
			</div>
		</div>
		${ lessons.length ? html`<p class="st-muted st-small">Drag ⋮⋮ or use the arrows to change the order. Click a lesson to edit it.</p>
		<ol class="st-llist">${ lessons.map( ( l, i ) => html`<li key=${ l.id } class=${ 'st-lrow' + ( l.id === lessonId ? ' is-on' : '' ) + ( over === i ? ' is-over' : '' ) + ( drag === i ? ' is-drag' : '' ) }
			draggable="true" onDragStart=${ ( e ) => {
				setDrag( i );
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData( 'text/plain', String( l.id ) );
			} } onDragOver=${ ( e ) => {
				e.preventDefault();
				setOver( i );
			} } onDragEnd=${ () => {
				setDrag( null );
				setOver( null );
			} } onDrop=${ ( e ) => {
				e.preventDefault();
				drop( i );
			} }>
			<span class="st-grip" aria-hidden="true">⋮⋮</span>
			<span class="st-num" aria-hidden="true">${ i + 1 }</span>
			<a class="st-lrow__main" href=${ '#/courses/' + course.id + '/lesson/' + l.id } aria-current=${ l.id === lessonId ? 'page' : null }>
				<strong>${ l.title }</strong>
				<span class="st-muted st-small">${ lessonMeta( l ) }</span>
				<span class="st-lrow__pills">
					${ l.hasVideo ? html`<${ Pill } tone="teal">✓ Video added<//>` : html`<${ Pill } tone="red">+ Add video<//>` }
					${ l.hasQuiz && html`<${ Pill } tone="navy">Quiz<//>` }
					${ 'draft' === l.status && html`<${ Pill } tone="grey">Draft<//>` }
				</span>
			</a>
			<span class="st-lrow__tools">
				<button type="button" class="st-iconbtn" disabled=${ 0 === i } onClick=${ () => move( i, -1 ) } aria-label=${ 'Move "' + l.title + '" up' }><${ Icon } name="up" /></button>
				<button type="button" class="st-iconbtn" disabled=${ i === lessons.length - 1 } onClick=${ () => move( i, 1 ) } aria-label=${ 'Move "' + l.title + '" down' }><${ Icon } name="down" /></button>
				<${ RowMenu } lesson=${ l } courses=${ courses || [] } courseId=${ course.id } onAction=${ action } />
			</span>
		</li>` ) }</ol>` : html`<div class="st-card st-empty">This course has no lessons yet. Use "Add lesson" to add the first one.</div>` }
		${ moving && html`<${ MoveDialog } lesson=${ moving } courses=${ courses || [] } courseId=${ course.id } onClose=${ doMove } />` }
	</section>`;
};

/* ---------------------------------------------------------------------
 * Lesson editor (right)
 * ------------------------------------------------------------------- */
const FIELDS = [ 'title', 'summary', 'gdoc', 'link', 'hms', 'quiz' ];
// Which step each field is on, so a problem on another step can be pointed out.
const FIELD_STEP = { title: 'details', summary: 'details', gdoc: 'details', link: 'video', hms: 'video', quiz: 'quiz' };
const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

const checkTitle = ( t ) => ( ! t.trim() ? 'Give the lesson a title.' : t.length > 150 ? 'Keep the title under 150 characters.' : '' );
const checkHms = ( h ) => {
	const parts = [ h.h, h.m, h.s ].map( ( v ) => String( v || '' ).trim() );
	if ( ! parts.join( '' ) ) {
		return '';
	}
	if ( parts.some( ( p ) => p && ! /^\d{1,2}$/.test( p ) ) ) {
		return 'Use whole numbers only.';
	}
	const [ hh, mm, ss ] = parts.map( ( p ) => parseInt( p || '0', 10 ) );
	if ( hh > 23 || mm > 59 || ss > 59 ) {
		return 'Minutes and seconds go up to 59, hours up to 23.';
	}
	return '';
};
// Quiz: the same rules as the server, so problems show while typing (and nothing half-finished is saved).
const QUIZ_MAX = 10;
const questionProblem = ( q ) => {
	const answers = q.answers.map( ( a ) => a.trim() );
	if ( ! q.q.trim() ) {
		return 'type the question.';
	}
	if ( q.q.length > 500 ) {
		return 'keep the question under 500 characters.';
	}
	if ( answers.length < 2 ) {
		return 'add at least two answers.';
	}
	if ( answers.some( ( a ) => ! a ) ) {
		return 'fill in every answer, or remove the empty one.';
	}
	if ( answers.some( ( a ) => a.length > 200 ) ) {
		return 'keep each answer under 200 characters.';
	}
	if ( new Set( answers.map( ( a ) => a.toLowerCase() ) ).size !== answers.length ) {
		return 'two answers are the same.';
	}
	if ( q.correct < 0 || q.correct >= answers.length ) {
		return 'choose the correct answer.';
	}
	if ( q.explain.length > 1000 ) {
		return 'keep the explanation under 1,000 characters.';
	}
	return '';
};
const checkQuiz = ( z ) => {
	if ( z.questions.length > QUIZ_MAX ) {
		return 'A quiz can have up to ' + QUIZ_MAX + ' questions.';
	}
	for ( let i = 0; i < z.questions.length; i++ ) {
		const p = questionProblem( z.questions[ i ] );
		if ( p ) {
			return 'Question ' + ( i + 1 ) + ': ' + p;
		}
	}
	const pass = String( z.pass ).trim();
	if ( pass && ( ! /^\d{1,3}$/.test( pass ) || +pass < 1 || +pass > 100 ) ) {
		return 'The pass mark is a whole number from 1 to 100, or leave it empty to use AMK Settings.';
	}
	const tries = String( z.tries ).trim();
	if ( tries && ( ! /^\d{1,2}$/.test( tries ) || +tries > 20 ) ) {
		return 'Tries: use a whole number from 1 to 20, or 0 for no limit.';
	}
	if ( z.must_pass && ! z.questions.length ) {
		return 'Add at least one question before you switch on "Must pass to complete".';
	}
	return '';
};
const blankQuestion = () => ( { q: '', answers: [ '', '' ], correct: -1, explain: '' } );

const QuizStep = ( { quiz, sitePass, error, onChange, url } ) => {
	const qs = quiz.questions;
	const setQ = ( i, patch ) => onChange( { ...quiz, questions: qs.map( ( q, k ) => ( k === i ? { ...q, ...patch } : q ) ) } );
	const setAnswer = ( i, j, v ) => setQ( i, { answers: qs[ i ].answers.map( ( a, k ) => ( k === j ? v : a ) ) } );
	const addAnswer = ( i ) => setQ( i, { answers: [ ...qs[ i ].answers, '' ] } );
	const removeAnswer = ( i, j ) => {
		const q = qs[ i ];
		const correct = q.correct === j ? -1 : q.correct > j ? q.correct - 1 : q.correct;
		setQ( i, { answers: q.answers.filter( ( a, k ) => k !== j ), correct } );
	};
	const move = ( i, by ) => {
		const n = [ ...qs ];
		const [ x ] = n.splice( i, 1 );
		n.splice( i + by, 0, x );
		onChange( { ...quiz, questions: n } );
	};
	const removeQ = ( i ) => {
		const before = quiz;
		onChange( { ...quiz, questions: qs.filter( ( q, k ) => k !== i ), must_pass: qs.length > 1 ? quiz.must_pass : false } );
		toast( 'Question ' + ( i + 1 ) + ' removed.', { undo: () => onChange( before ) } );
	};
	const add = () => {
		onChange( { ...quiz, questions: [ ...qs, blankQuestion() ] } );
		window.setTimeout( () => {
			const all = document.querySelectorAll( '.st-quizq textarea' );
			if ( all.length ) {
				all[ all.length - 1 ].focus();
			}
		}, 30 );
	};
	return html`<div class="st-stack">
		<p class="st-muted st-small">Up to ${ QUIZ_MAX } multiple-choice questions. Students find them in a "Quiz" tab on the lesson page; their answers are marked straight away and the score shows in Students → Progress.</p>
		${ error && html`<p class="st-warn" role="alert">${ error }</p>` }
		${ qs.length ? html`<ol class="st-quizlist">${ qs.map( ( q, i ) => {
			const problem = questionProblem( q );
			return html`<li class=${ 'st-quizq' + ( problem ? ' is-bad' : '' ) } key=${ i }>
				<div class="st-quizq__head"><strong>Question ${ i + 1 }</strong>
					<span class="st-quizq__tools">
						<button type="button" class="st-iconbtn" onClick=${ () => move( i, -1 ) } disabled=${ 0 === i } aria-label=${ 'Move question ' + ( i + 1 ) + ' up' }>↑</button>
						<button type="button" class="st-iconbtn" onClick=${ () => move( i, 1 ) } disabled=${ i === qs.length - 1 } aria-label=${ 'Move question ' + ( i + 1 ) + ' down' }>↓</button>
						<button type="button" class="st-btn st-btn--text-danger st-btn--sm" onClick=${ () => removeQ( i ) }>Remove</button>
					</span>
				</div>
				<${ TextArea } label="Question" value=${ q.q } rows=${ 2 } max=${ 500 } onInput=${ ( v ) => setQ( i, { q: v } ) } placeholder="e.g. Which technique is used in the first line?" />
				<fieldset class="st-quizq__answers">
					<legend class="st-field__label">Answers <span class="st-muted st-small">(choose the correct one)</span></legend>
					${ q.answers.map( ( a, j ) => html`<div class=${ 'st-quiza' + ( q.correct === j ? ' is-correct' : '' ) }>
						<label class="st-quiza__pick"><input type="radio" name=${ 'st-correct-' + i } checked=${ q.correct === j } onChange=${ () => setQ( i, { correct: j } ) } aria-label=${ 'Answer ' + ( j + 1 ) + ' is the correct one' } /><span aria-hidden="true">${ q.correct === j ? 'Correct' : '' }</span></label>
						<input class="st-input" value=${ a } maxlength="200" aria-label=${ 'Question ' + ( i + 1 ) + ', answer ' + ( j + 1 ) } placeholder=${ 'Answer ' + ( j + 1 ) } onInput=${ ( e ) => setAnswer( i, j, e.currentTarget.value ) } />
						${ q.answers.length > 2 ? html`<button type="button" class="st-iconbtn" onClick=${ () => removeAnswer( i, j ) } aria-label=${ 'Remove answer ' + ( j + 1 ) }><${ Icon } name="close" size=${ 16 } /></button>` : html`<span class="st-quiza__gap"></span>` }
					</div>` ) }
					${ q.answers.length < 4 && html`<button type="button" class="st-btn st-btn--ghost st-btn--sm st-self-start" onClick=${ () => addAnswer( i ) }>+ Add an answer</button>` }
				</fieldset>
				<${ TextArea } label="Explanation" optional=${ true } value=${ q.explain } rows=${ 2 } max=${ 1000 } onInput=${ ( v ) => setQ( i, { explain: v } ) } hint="Shown after the quiz is passed (or when no tries are left)." />
				${ problem && html`<p class="st-field__error">Question ${ i + 1 }: ${ problem }</p>` }
			</li>`;
		} ) }</ol>` : html`<div class="st-card st-empty">No quiz on this lesson yet. Add a question to start one.</div>` }
		<button type="button" class="st-btn st-btn--navy st-self-start" onClick=${ add } disabled=${ qs.length >= QUIZ_MAX }>+ Add a question</button>
		${ qs.length >= QUIZ_MAX && html`<p class="st-muted st-small">That's the most a quiz can have (${ QUIZ_MAX }).</p>` }
		<fieldset class="st-rules">
			<legend class="st-h3">Quiz settings</legend>
			<div class="st-two">
				<${ TextInput } label="Pass mark (%)" value=${ String( quiz.pass ) } onInput=${ ( v ) => onChange( { ...quiz, pass: v } ) } placeholder=${ String( sitePass ) } hint=${ 'Empty = same as AMK Settings (' + sitePass + '%).' } />
				<${ TextInput } label="Tries" value=${ String( quiz.tries ) } onInput=${ ( v ) => onChange( { ...quiz, tries: v } ) } placeholder="0" hint="0 = as many as they like." />
			</div>
			<${ Toggle } label="Must pass to complete" checked=${ quiz.must_pass } onChange=${ ( v ) => onChange( { ...quiz, must_pass: v } ) } hint="Students can only mark the lesson complete after passing. It works together with the watch-time rule, and is useful for Google Drive lessons, where watching can only be estimated." />
		</fieldset>
		${ qs.length > 0 && html`<a class="st-link" href=${ url + ( url.indexOf( '?' ) > -1 ? '&' : '?' ) + 'tab=quiz#amk-lesson-tabs' } target="_blank" rel="noopener">See the quiz on the website <${ Icon } name="external" size=${ 14 } /></a>` }
	</div>`;
};

const checkGdoc = ( g ) => ( g.trim() && ! /^https:\/\/docs\.google\.com\//i.test( g.trim() ) ? 'Paste a Google Docs link (it starts with https://docs.google.com/).' : '' );

const LessonEditor = ( { id, courseId, step, onSaved, onBadges } ) => {
	const [ lesson, setLesson ] = useState( null );
	const [ form, setForm ] = useState( null );
	const [ saved, setSaved ] = useState( null );
	const [ state, setState ] = useState( 'idle' );
	const [ errors, setErrors ] = useState( {} );
	const [ detect, setDetect ] = useState( null );
	const [ mode, setMode ] = useState( 'view' );
	const [ busyFile, setBusyFile ] = useState( false );
	const saving = useRef( Promise.resolve() );
	const fileRef = useRef();
	const headRef = useRef();
	const cur = step || 'details';

	const take = ( l ) => {
		setLesson( l );
		const f = { title: l.title, summary: l.summary, gdoc: l.gdoc, link: l.link, hms: l.hms, quiz: l.quiz };
		setForm( f );
		setSaved( f );
	};
	useEffect( () => {
		setLesson( null );
		setDetect( null );
		setErrors( {} );
		setState( 'idle' );
		get( 'lessons/' + id ).then( take ).catch( ( e ) => {
			toastError( e );
			go( 'courses/' + courseId );
		} );
	}, [ id ] );
	useEffect( () => {
		if ( headRef.current && lesson ) {
			headRef.current.focus();
		}
	}, [ lesson && lesson.id ] );

	const set = ( k, v ) => {
		setForm( ( f ) => ( { ...f, [ k ]: v } ) );
		setErrors( ( e ) => ( { ...e, [ k ]: 'title' === k ? checkTitle( v ) : 'hms' === k ? checkHms( v ) : 'gdoc' === k ? checkGdoc( v ) : 'quiz' === k ? checkQuiz( v ) : '' } ) );
	};

	// Live link detection.
	const link = form ? form.link : '';
	const dLink = useDebounced( link, 450 );
	useEffect( () => {
		if ( ! form ) {
			return;
		}
		if ( ! dLink.trim() ) {
			setDetect( null );
			return;
		}
		let gone = false;
		post( 'video/detect', { link: dLink } ).then( ( d ) => ! gone && setDetect( { ...d, link: dLink } ) ).catch( () => {} );
		return () => {
			gone = true;
		};
	}, [ dLink ] );

	const changes = useCallback( () => {
		if ( ! form || ! saved ) {
			return {};
		}
		const out = {};
		FIELDS.forEach( ( k ) => {
			if ( ! same( form[ k ], saved[ k ] ) ) {
				out[ k ] = form[ k ];
			}
		} );
		if ( 'link' in out && out.link.trim() && ( ! detect || detect.link !== out.link || ! detect.ok ) ) {
			delete out.link; // Only a link that was recognised is saved.
		}
		return out;
	}, [ form, saved, detect ] );

	const save = async ( extra = {}, quiet = true ) => {
		const ch = { ...changes(), ...extra };
		const bad = Object.keys( ch ).find( ( k ) => errors[ k ] );
		if ( bad ) {
			setState( 'error' );
			return false;
		}
		if ( ! Object.keys( ch ).length ) {
			return true;
		}
		setState( 'saving' );
		const sentHms = form.hms;
		const run = saving.current.then( async () => {
			try {
				const r = await post( 'lessons/' + id, ch );
				setLesson( r.lesson );
				setSaved( ( s ) => {
					const n = { ...s };
					Object.keys( ch ).forEach( ( k ) => FIELDS.includes( k ) && ( n[ k ] = 'hms' === k ? r.lesson.hms : r.lesson[ k ] ) );
					return n;
				} );
				if ( 'hms' in ch || 'link' in ch ) {
					// Keep a length typed while this was saving; otherwise show the length as saved.
					setForm( ( f ) => ( same( f.hms, sentHms ) ? { ...f, hms: r.lesson.hms } : f ) );
				}
				if ( 'quiz' in ch ) {
					// Keep what is being typed if it changed during the save; otherwise take the tidied quiz.
					setForm( ( f ) => ( same( f.quiz, ch.quiz ) ? { ...f, quiz: r.lesson.quiz } : f ) );
				}
				setState( 'saved' );
				onSaved( r.lesson );
				if ( 'link' in ch ) {
					refreshBadges( onBadges );
				}
				return r;
			} catch ( e ) {
				setState( 'error' );
				if ( e.field ) {
					setErrors( ( er ) => ( { ...er, [ 0 === e.field.indexOf( 'quiz' ) ? 'quiz' : e.field ]: e.message } ) );
				}
				if ( ! quiet || ! e.field ) {
					toastError( e );
				}
				return false;
			}
		} );
		saving.current = run.catch( () => {} );
		return run;
	};

	// Autosave 1.2 s after typing stops.
	const snapshot = useDebounced( form, 1200 );
	useEffect( () => {
		if ( snapshot && saved && Object.keys( changes() ).length ) {
			save();
		}
	}, [ snapshot, detect ] );

	const setNow = async ( k, v, msg ) => {
		const before = lesson[ k ];
		const r = await save( { [ k ]: v }, false );
		if ( r && msg ) {
			toast( msg, {
				undo: async () => {
					const b = await post( 'lessons/' + id, { [ k ]: before } );
					setLesson( b.lesson );
					onSaved( b.lesson );
				},
			} );
		}
	};

	const saveNext = async () => {
		const ok = await save( {}, false );
		if ( false === ok ) {
			return;
		}
		if ( lesson.next ) {
			go( 'courses/' + courseId + '/lesson/' + lesson.next + '/' + cur );
			return;
		}
		const yes = await confirmBox( { title: 'This is the last lesson', text: 'Add a new lesson after it?', yes: 'Add a lesson', no: 'Not now' } );
		if ( yes ) {
			try {
				const l = await post( 'courses/' + courseId + '/lessons', { title: '' } );
				onSaved( l );
				go( 'courses/' + courseId + '/lesson/' + l.id + '/details' );
			} catch ( e ) {
				toastError( e );
			}
		}
	};

	const addFile = async ( file ) => {
		if ( ! file ) {
			return;
		}
		if ( file.size > boot.maxUpload * 1024 * 1024 ) {
			toast( '"' + file.name + '" is larger than ' + boot.maxUpload + ' MB.', { tone: 'error' } );
			return;
		}
		const fd = new FormData();
		fd.append( 'file', file );
		fd.append( 'mode', mode );
		setBusyFile( true );
		try {
			const l = await upload( 'lessons/' + id + '/files', fd );
			setLesson( l );
			onSaved( l );
			toast( '"' + file.name + '" added.' );
		} catch ( e ) {
			toastError( e );
		}
		setBusyFile( false );
		if ( fileRef.current ) {
			fileRef.current.value = '';
		}
	};
	const removeFile = async ( f ) => {
		const yes = await confirmBox( { title: 'Remove this file?', text: '"' + f.name + '" will be deleted from the lesson. This cannot be undone.', yes: 'Remove file', danger: true } );
		if ( ! yes ) {
			return;
		}
		try {
			const l = await del( 'lessons/' + id + '/files/' + f.id );
			setLesson( l );
			toast( 'File removed.' );
		} catch ( e ) {
			toastError( e );
		}
	};

	if ( ! lesson || ! form ) {
		return html`<aside class="st-editor"><${ Spinner } /></aside>`;
	}
	const pending = Object.keys( changes() ).length > 0;
	const badSteps = Object.keys( errors ).filter( ( k ) => errors[ k ] && FIELD_STEP[ k ] ).map( ( k ) => FIELD_STEP[ k ] );
	const otherBad = STEPS.find( ( [ k ] ) => k !== cur && badSteps.includes( k ) );
	const isErr = 'error' === state && ( badSteps.length > 0 || pending );
	const status = 'saving' === state ? 'Saving…' : isErr ? ( ! badSteps.includes( cur ) && otherBad ? 'Not saved: check the ' + otherBad[ 1 ] + ' step' : 'Not saved: check the highlighted field' ) : pending ? 'Unsaved changes' : 'All changes saved';
	const d = detect && detect.link === form.link ? detect : null;
	const isDrive = ( d ? d.provider : lesson.provider ) === 'drive';
	const noLen = lesson.hasVideo && ! lesson.length;

	return html`<aside class="st-editor" aria-labelledby="st-ed-t">
		<a class="st-back" href=${ '#/courses/' + courseId }><${ Icon } name="back" size=${ 18 } /> Lessons</a>
		<div class="st-editor__head">
			<span class="st-muted">Editing lesson ${ lesson.n }${ 'draft' === lesson.status ? ' · Draft' : '' }</span>
			<h2 id="st-ed-t" class="st-serif st-h1s" tabIndex="-1" ref=${ headRef }>${ lesson.title }</h2>
			<span class=${ 'st-savestate st-savestate--' + ( 'error' !== state || isErr ? state : 'saved' ) } role="status">${ status }</span>
		</div>
		<div class="st-steps" role="tablist" aria-label="Lesson steps">
			${ STEPS.map( ( [ k, label ], i ) => html`<a role="tab" aria-selected=${ cur === k ? 'true' : 'false' } class=${ 'st-step' + ( cur === k ? ' is-on' : '' ) + ( badSteps.includes( k ) ? ' is-bad' : '' ) } href=${ '#/courses/' + courseId + '/lesson/' + id + '/' + k }><span class="st-step__dot" aria-hidden="true">${ badSteps.includes( k ) ? '!' : i + 1 }</span><span class="st-step__label">${ label }${ badSteps.includes( k ) ? html`<span class="st-sr"> (needs checking)</span>` : null }</span></a>` ) }
		</div>

		<div class="st-editor__body" role="tabpanel">
		${ 'details' === cur && html`<div class="st-stack">
			<${ TextInput } label="Lesson title" value=${ form.title } onInput=${ ( v ) => set( 'title', v ) } error=${ errors.title } max=${ 150 } />
			<${ TextArea } label="Short summary" optional=${ true } value=${ form.summary } onInput=${ ( v ) => set( 'summary', v ) } placeholder="What will students learn in this lesson?" error=${ errors.summary } />
			<${ TextInput } label="Live Google Doc link" optional=${ true } type="url" value=${ form.gdoc } onInput=${ ( v ) => set( 'gdoc', v ) } error=${ errors.gdoc } placeholder="https://docs.google.com/…" hint="Shown under the video as a link to your live notes." />
			<${ Toggle } label="Published (students can see this lesson)" checked=${ 'publish' === lesson.status } onChange=${ ( v ) => setNow( 'status', v ? 'publish' : 'draft', v ? 'Lesson published.' : 'Lesson is now a draft.' ) } />
			<${ Toggle } label="Needs checking (title or summary not final)" checked=${ lesson.editMe } onChange=${ ( v ) => setNow( 'editMe', v ) } />
			<a class="st-link" href=${ lesson.url } target="_blank" rel="noopener">Preview this lesson on the website <${ Icon } name="external" size=${ 14 } /></a>
		</div>` }

		${ 'video' === cur && html`<div class="st-stack">
			<${ TextInput } label="Paste your video link" type="url" value=${ form.link } onInput=${ ( v ) => set( 'link', v ) } placeholder="YouTube, Vimeo, Google Drive or Bunny link" error=${ errors.link || ( d && ! d.ok ? d.error : '' ) } hint="Copy the link from YouTube, Vimeo or Google Drive and paste it here." />
			${ d && d.ok && html`<div class="st-detect" role="status"><span class="st-detect__ok">✓ ${ d.label } video recognised</span><span class="st-small">${ d.tip }</span></div>` }
			${ form.link && ! d && form.link !== saved.link && html`<p class="st-muted st-small" role="status">Checking the link…</p>` }
			${ ! form.link && lesson.hasVideo === false && html`<p class="st-muted st-small">No video yet: students see "Video coming soon" on this lesson.</p>` }
			<div class="st-length">
				<span class="st-field__label">Video length</span>
				<p class="st-length__now"><span class="st-length__val">${ lesson.lengthText || '—' }</span><span class="st-muted st-small">${ lesson.length ? ( 'manual' === lesson.lengthSource ? 'Typed in by you' : 'Filled in automatically' ) : isDrive ? 'Google Drive does not tell us the length: type it below.' : lesson.hasVideo ? 'Not found automatically yet: you can type it below.' : 'Filled in after you add a video.' }</span></p>
				${ ( isDrive || noLen || 'manual' === lesson.lengthSource ) && html`<fieldset class="st-hms">
					<legend class="st-small">Type the length${ isDrive ? ' (needed for Google Drive)' : '' }</legend>
					<label>Hours<input class="st-input" inputmode="numeric" maxLength="2" value=${ form.hms.h } onInput=${ ( e ) => set( 'hms', { ...form.hms, h: e.currentTarget.value } ) } aria-invalid=${ errors.hms ? 'true' : null } /></label>
					<label>Minutes<input class="st-input" inputmode="numeric" maxLength="2" value=${ form.hms.m } onInput=${ ( e ) => set( 'hms', { ...form.hms, m: e.currentTarget.value } ) } aria-invalid=${ errors.hms ? 'true' : null } /></label>
					<label>Seconds<input class="st-input" inputmode="numeric" maxLength="2" value=${ form.hms.s } onInput=${ ( e ) => set( 'hms', { ...form.hms, s: e.currentTarget.value } ) } aria-invalid=${ errors.hms ? 'true' : null } /></label>
				</fieldset>` }
				${ errors.hms && html`<span class="st-field__error" role="alert">${ errors.hms }</span>` }
				${ isDrive && lesson.hasVideo && ! lesson.length && html`<p class="st-warn">⚠️ Without a length, watch time for this lesson can't be worked out.</p>` }
			</div>
		</div>` }

		${ 'access' === cur && html`<div class="st-stack">
			<${ Choices } label="Who can watch this lesson?" name="access" value=${ lesson.access } onChange=${ ( v ) => setNow( 'access', v, 'Saved: ' + ( boot.access[ v ] || v ) + '.' ) } options=${ Object.entries( boot.access ).map( ( [ k, v ] ) => ( { value: k, label: v, desc: ACCESS_DESC[ k ] } ) ) } />
			<p class="st-muted st-small">Right now: <strong>${ lesson.accessLabel }</strong></p>
		</div>` }

		${ 'files' === cur && html`<div class="st-stack">
			<label class=${ 'st-drop' + ( busyFile ? ' is-busy' : '' ) } onDragOver=${ ( e ) => e.preventDefault() } onDrop=${ ( e ) => {
				e.preventDefault();
				addFile( e.dataTransfer.files[ 0 ] );
			} }>
				<${ Icon } name="upload" size=${ 30 } />
				<strong>${ busyFile ? 'Uploading…' : 'Add a worksheet or model answer' }</strong>
				<span class="st-muted st-small">PDF, Word, PowerPoint or a picture · up to ${ boot.maxUpload } MB · only people who can watch this lesson can open it</span>
				<input type="file" ref=${ fileRef } class="st-sr" accept=".pdf,.docx,.doc,.pptx,.jpg,.jpeg,.png" onChange=${ ( e ) => addFile( e.currentTarget.files[ 0 ] ) } disabled=${ busyFile } />
				<span class="st-btn st-btn--ghost st-btn--sm" aria-hidden="true">Choose a file</span>
			</label>
			<${ Select } label="How students get it" value=${ mode } onChange=${ setMode } options=${ { view: 'View only (opens in the browser)', download: 'Downloadable worksheet' } } />
			${ lesson.files.length ? html`<ul class="st-files">${ lesson.files.map( ( f ) => html`<li><a href=${ f.url } target="_blank" rel="noopener">${ f.name }</a><span class="st-muted st-small">${ 'view' === f.mode ? 'View only' : 'Download' } · ${ f.size }</span><button type="button" class="st-btn st-btn--text-danger" onClick=${ () => removeFile( f ) }>Remove</button></li>` ) }</ul>` : html`<p class="st-muted st-small">No files on this lesson yet.</p>` }
		</div>` }

		${ 'quiz' === cur && html`<${ QuizStep } quiz=${ form.quiz } sitePass=${ lesson.quizSitePass } error=${ errors.quiz } url=${ lesson.url } onChange=${ ( v ) => set( 'quiz', v ) } />` }
		</div>

		<div class="st-editor__foot">
			<button type="button" class="st-btn st-btn--ghost" onClick=${ () => save( {}, false ).then( ( r ) => false !== r && toast( 'Saved.' ) ) } disabled=${ 'saving' === state }>Save</button>
			<button type="button" class="st-btn st-btn--navy st-grow" onClick=${ saveNext } disabled=${ 'saving' === state }>Save & next lesson →</button>
		</div>
	</aside>`;
};

/* ---------------------------------------------------------------------
 * Course settings (right)
 * ------------------------------------------------------------------- */
const RULE_LABELS = {
	lock_complete: [ 'Lock "Mark complete" until the minimum is watched' ],
	lock_next: [ 'Lock the next lesson until this one is complete' ],
	no_skip: [ 'Stop skipping ahead beyond the furthest point watched (YouTube, Vimeo, Bunny and the AMK player only)' ],
};
const CourseSettings = ( { course, onCourse, reloadList } ) => {
	const pick = ( c ) => ( { title: c.title, summary: c.summary, subject: c.subject, type: c.type, login: c.login, previewFirst: c.previewFirst, featured: c.featured, status: c.status, rules: { ...c.rules } } );
	const [ f, setF ] = useState( pick( course ) );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => setF( pick( course ) ), [ course.id ] );
	const set = ( k, v ) => {
		setF( ( o ) => ( { ...o, [ k ]: v } ) );
		if ( 'title' === k ) {
			setErrors( ( e ) => ( { ...e, title: ! v.trim() ? 'Give the course a name.' : v.length > 150 ? 'Keep the course name under 150 characters.' : '' } ) );
		}
	};
	const setRule = ( k, v ) => {
		setF( ( o ) => ( { ...o, rules: { ...o.rules, [ k ]: v } } ) );
		if ( 'min' === k ) {
			setErrors( ( e ) => ( { ...e, min: v.trim() && ( ! /^\d+$/.test( v.trim() ) || +v < 1 || +v > 100 ) ? 'Use a whole number from 1 to 100, or leave it empty.' : '' } ) );
		}
	};
	const site = course.siteRules;
	const onOff = ( b ) => ( b ? 'on' : 'off' );
	const save = async () => {
		if ( Object.values( errors ).some( Boolean ) ) {
			toast( 'Check the highlighted fields first.', { tone: 'error' } );
			return;
		}
		setBusy( true );
		try {
			const r = await post( 'courses/' + course.id, f );
			onCourse( r.course );
			setF( pick( r.course ) );
			reloadList();
			toast( 'Course settings saved.', {
				undo: async () => {
					const b = await post( 'courses/' + course.id, r.before );
					onCourse( b.course );
					setF( pick( b.course ) );
					reloadList();
				},
			} );
		} catch ( e ) {
			if ( e.field ) {
				setErrors( ( er ) => ( { ...er, [ 'rules.min' === e.field ? 'min' : e.field ]: e.message } ) );
			}
			toastError( e );
		}
		setBusy( false );
	};
	const remove = async () => {
		const yes = await confirmBox( { title: 'Delete "' + course.title + '"?', text: 'The course and its ' + course.lessons + ' lessons will be removed from the website. You can undo this for 10 seconds.', yes: 'Delete course', danger: true } );
		if ( ! yes ) {
			return;
		}
		try {
			await del( 'courses/' + course.id );
			reloadList();
			go( 'courses' );
			toast( 'Course deleted.', {
				undo: async () => {
					await post( 'courses/' + course.id + '/restore' );
					reloadList();
					go( 'courses/' + course.id );
				},
			} );
		} catch ( e ) {
			toastError( e );
		}
	};
	return html`<aside class="st-editor" aria-labelledby="st-cs-t">
		<a class="st-back" href=${ '#/courses/' + course.id }><${ Icon } name="back" size=${ 18 } /> Lessons</a>
		<div class="st-editor__head"><span class="st-muted">Course settings</span><h2 id="st-cs-t" class="st-serif st-h1s">${ course.title }</h2></div>
		<div class="st-editor__body st-stack">
			<${ TextInput } label="Course name" value=${ f.title } onInput=${ ( v ) => set( 'title', v ) } error=${ errors.title } max=${ 150 } />
			<${ TextArea } label="Short description" optional=${ true } value=${ f.summary } onInput=${ ( v ) => set( 'summary', v ) } rows=${ 3 } hint="Shown on the course card." />
			<${ Select } label="Subject" value=${ f.subject } onChange=${ ( v ) => set( 'subject', v ) } options=${ { '': 'Choose…', ...SUBJECTS } } />
			<${ Choices } label="Who is this course for?" name="type" value=${ f.type } onChange=${ ( v ) => set( 'type', v ) } options=${ [ { value: 'free', label: 'Free course', desc: 'Open to everyone (you choose below whether they must log in).' }, { value: 'students', label: 'Paid course: students only', desc: 'Only enrolled students can watch.' } ] } />
			${ 'free' === f.type && html`<${ Select } label="Login for this course" value=${ f.login } onChange=${ ( v ) => set( 'login', v ) } options=${ boot.loginOptions || { '': 'Use site setting', required: 'Login required', none: 'No login needed' } } />` }
			<${ Toggle } label="First lesson is a free preview for everyone" checked=${ f.previewFirst } onChange=${ ( v ) => set( 'previewFirst', v ) } />
			<${ Toggle } label="Featured course (shown first)" checked=${ f.featured } onChange=${ ( v ) => set( 'featured', v ) } />
			<${ Toggle } label="Published (on the website)" checked=${ 'publish' === f.status } onChange=${ ( v ) => set( 'status', v ? 'publish' : 'draft' ) } />

			<fieldset class="st-rules">
				<legend class="st-h3">Completion rules</legend>
				<p class="st-muted st-small">Leave these on "Same as AMK Settings" to use the site-wide rules (AMK Settings → Learning).</p>
				<${ TextInput } label="Minimum watched to complete (%)" value=${ f.rules.min } onInput=${ ( v ) => setRule( 'min', v ) } placeholder=${ String( site.min ) } error=${ errors.min } hint=${ 'Empty = same as AMK Settings (' + site.min + '%).' } />
				${ Object.entries( RULE_LABELS ).map( ( [ k, l ] ) => html`<${ Select } label=${ l[ 0 ] } value=${ f.rules[ k ] } onChange=${ ( v ) => setRule( k, v ) } options=${ { '': 'Same as AMK Settings (' + ( site[ k ] ? 'on' : 'off' ) + ')', on: 'On for this course', off: 'Off for this course' } } />` ) }
				<p class="st-small">For this course now: watch at least <strong>${ course.effective.min }%</strong> · Mark complete locked: <strong>${ onOff( course.effective.lock_complete ) }</strong> · Next lesson locked: <strong>${ onOff( course.effective.lock_next ) }</strong> · No skipping ahead: <strong>${ onOff( course.effective.no_skip ) }</strong></p>
			</fieldset>
			<a class="st-link" href=${ course.url } target="_blank" rel="noopener">View the course on the website <${ Icon } name="external" size=${ 14 } /></a>
			<button type="button" class="st-btn st-btn--text-danger st-self-start" onClick=${ remove }>Delete this course</button>
		</div>
		<div class="st-editor__foot"><button type="button" class="st-btn st-btn--navy st-grow" onClick=${ save } disabled=${ busy }>${ busy ? 'Saving…' : 'Save course settings' }</button></div>
	</aside>`;
};

/* ---------------------------------------------------------------------
 * New-course wizard
 * ------------------------------------------------------------------- */
export const Wizard = ( { onDone } ) => {
	const [ step, setStep ] = useState( 1 );
	const [ f, setF ] = useState( { title: '', subject: '', summary: '', type: 'students', login: '', previewFirst: true, lessons: '', status: 'draft' } );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const headRef = useRef();
	useEffect( () => headRef.current && headRef.current.focus(), [ step ] );
	const set = ( k, v ) => {
		setF( ( o ) => ( { ...o, [ k ]: v } ) );
		if ( 'title' === k ) {
			setErr( ( e ) => ( { ...e, title: ! v.trim() ? 'Give the course a name.' : v.length > 150 ? 'Keep the course name under 150 characters.' : '' } ) );
		}
	};
	const titles = f.lessons.split( '\n' ).map( ( s ) => s.trim() ).filter( Boolean );
	const next = () => {
		if ( 1 === step && ( ! f.title.trim() || err.title ) ) {
			setErr( ( e ) => ( { ...e, title: e.title || 'Give the course a name.' } ) );
			return;
		}
		setStep( step + 1 );
	};
	const finish = async () => {
		if ( titles.length > 60 ) {
			setErr( { lessons: 'Add up to 60 lessons here; you can add more later.' } );
			return;
		}
		setBusy( true );
		try {
			const c = await post( 'courses', { ...f, lessons: titles } );
			onDone( c );
			toast( 'publish' === f.status ? 'Course created and published.' : 'Course created as a draft.' );
		} catch ( e ) {
			toastError( e );
			setBusy( false );
		}
	};
	const labels = [ 'Name & subject', 'Who it\'s for', 'Lessons' ];
	return html`<div class="st-page st-wizard">
		<a class="st-back st-back--always" href="#/courses"><${ Icon } name="back" size=${ 18 } /> Courses</a>
		<header class="st-pagehead"><div><p class="st-muted">Step ${ step } of 3</p><h1 class="st-serif st-h1" tabIndex="-1" ref=${ headRef }>Create a course: ${ labels[ step - 1 ] }</h1></div></header>
		<ol class="st-wsteps" aria-label="Steps">${ labels.map( ( l, i ) => html`<li class=${ i + 1 === step ? 'is-on' : i + 1 < step ? 'is-done' : '' } aria-current=${ i + 1 === step ? 'step' : null }><span>${ i + 1 < step ? '✓' : i + 1 }</span>${ l }</li>` ) }</ol>
		<div class="st-card st-stack st-wizard__body">
			${ 1 === step && html`
				<${ TextInput } label="Course name" value=${ f.title } onInput=${ ( v ) => set( 'title', v ) } error=${ err.title } max=${ 150 } placeholder="For example: Language Paper 1: Getting Started" autoFocus=${ true } />
				<${ Select } label="Subject" value=${ f.subject } onChange=${ ( v ) => set( 'subject', v ) } options=${ { '': 'Choose…', ...SUBJECTS } } />
				<${ TextArea } label="Short description" optional=${ true } value=${ f.summary } onInput=${ ( v ) => set( 'summary', v ) } rows=${ 3 } hint="Shown on the course card." />` }
			${ 2 === step && html`
				<${ Choices } label="Who is this course for?" name="type" value=${ f.type } onChange=${ ( v ) => set( 'type', v ) } options=${ [ { value: 'free', label: 'Free course', desc: 'Open to everyone. Good for taster courses.' }, { value: 'students', label: 'Paid course: students only', desc: 'Only enrolled students can watch.' } ] } />
				${ 'free' === f.type && html`<${ Select } label="Do people need to log in?" value=${ f.login } onChange=${ ( v ) => set( 'login', v ) } options=${ { '': 'Use the site setting', required: 'Yes, a free account is needed', none: 'No login needed' } } />` }
				<${ Toggle } label="Make the first lesson a free preview for everyone" checked=${ f.previewFirst } onChange=${ ( v ) => set( 'previewFirst', v ) } />` }
			${ 3 === step && html`
				<${ TextArea } label="Lesson titles, one per line" optional=${ true } value=${ f.lessons } onInput=${ ( v ) => set( 'lessons', v ) } rows=${ 8 } error=${ err.lessons } placeholder=${ 'How Paper 1 works\nQuestion 1: Finding information\nQuestion 2: Language analysis' } hint=${ titles.length ? titles.length + ( 1 === titles.length ? ' lesson' : ' lessons' ) + ' will be added. You can add videos to them next.' : 'You can also add lessons later.' } />
				<${ Choices } label="When should it go on the website?" name="status" value=${ f.status } onChange=${ ( v ) => set( 'status', v ) } options=${ [ { value: 'draft', label: 'Keep it as a draft', desc: 'Only you can see it while you add videos.' }, { value: 'publish', label: 'Publish now', desc: 'It appears on the website straight away.' } ] } />` }
		</div>
		<div class="st-wizard__foot">
			${ step > 1 ? html`<button type="button" class="st-btn st-btn--ghost" onClick=${ () => setStep( step - 1 ) }>← Back</button>` : html`<a class="st-btn st-btn--ghost" href="#/courses">Cancel</a>` }
			${ step < 3 ? html`<button type="button" class="st-btn st-btn--navy" onClick=${ next }>Next →</button>` : html`<button type="button" class="st-btn st-btn--gold" onClick=${ finish } disabled=${ busy }>${ busy ? 'Creating…' : 'Create course' }</button>` }
		</div>
	</div>`;
};

/* ---------------------------------------------------------------------
 * The screen
 * ------------------------------------------------------------------- */
export const Courses = ( { parts, onBadges } ) => {
	const [ courses, setCourses ] = useState( null );
	const [ course, setCourse ] = useState( null );
	const courseId = parts[ 0 ] && /^\d+$/.test( parts[ 0 ] ) ? parseInt( parts[ 0 ], 10 ) : 0;
	const lessonId = 'lesson' === parts[ 1 ] && parts[ 2 ] ? parseInt( parts[ 2 ], 10 ) : 0;
	const step = lessonId ? parts[ 3 ] || 'details' : '';
	const settings = 'settings' === parts[ 1 ];

	const reloadList = () => get( 'courses' ).then( setCourses ).catch( toastError );
	useEffect( () => {
		reloadList();
	}, [] );
	useEffect( () => {
		if ( ! courseId ) {
			setCourse( null );
			return;
		}
		if ( course && course.id === courseId ) {
			return;
		}
		setCourse( null );
		get( 'courses/' + courseId ).then( setCourse ).catch( ( e ) => {
			toastError( e );
			go( 'courses' );
		} );
	}, [ courseId ] );
	// Wide screens open the first course straight away.
	useEffect( () => {
		if ( ! courseId && 'new' !== parts[ 0 ] && courses && courses.length && window.matchMedia( '(min-width: 1100px)' ).matches ) {
			window.location.replace( '#/courses/' + courses[ 0 ].id );
		}
	}, [ courses, courseId ] );

	if ( 'new' === parts[ 0 ] ) {
		return html`<${ Wizard } onDone=${ ( c ) => {
			reloadList();
			setCourse( c );
			go( 'courses/' + c.id );
		} } />`;
	}
	const onLessonSaved = ( l ) => {
		if ( ! course ) {
			return;
		}
		get( 'courses/' + course.id ).then( setCourse ).catch( () => {} );
		reloadList();
		return l;
	};
	const level = lessonId || settings ? 'editor' : courseId ? 'course' : 'list';
	return html`<div class=${ 'st-courses is-' + level }>
		<${ CourseList } courses=${ courses } current=${ courseId } />
		${ courseId ? ( course ? html`<${ LessonList } course=${ course } courses=${ courses } lessonId=${ lessonId } onCourse=${ setCourse } onBadges=${ onBadges } reloadList=${ reloadList } />` : html`<section class="st-lessons"><${ Spinner } /></section>` ) : html`<section class="st-lessons st-lessons--empty"><p class="st-empty">Choose a course to see its lessons.</p></section>` }
		${ lessonId && course ? html`<${ LessonEditor } key=${ lessonId } id=${ lessonId } courseId=${ course.id } step=${ step } onSaved=${ onLessonSaved } onBadges=${ onBadges } />` : null }
		${ settings && course ? html`<${ CourseSettings } course=${ course } onCourse=${ setCourse } reloadList=${ reloadList } />` : null }
		${ ! lessonId && ! settings && course ? html`<aside class="st-editor st-editor--hint"><p class="st-empty">Click a lesson to edit it, or use "Add lesson".</p></aside>` : null }
	</div>`;
};

export { Field };
