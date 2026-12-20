/**
 * AMK Studio: the "?" guide for each screen and the Help centre.
 */
import { html, useEffect, useRef } from '../vendor/preact/standalone.module.js';
import { Icon } from './ui.js';
import { boot } from './api.js';

export const GUIDES = {
	home: {
		title: 'Home',
		steps: [
			'The tiles at the top are shortcuts to the jobs you do most.',
			'"Needs your attention" lists what is waiting for you, such as lessons without a video or new enquiries. Each line has a button that takes you straight there.',
			'"At a glance" shows real numbers from your website. Nothing here is an estimate.',
			'"Getting ready to launch" is the checklist from the website setup. Tick items off as you finish them.',
		],
	},
	courses: {
		title: 'Courses & videos',
		steps: [
			'Choose a course on the left to see its lessons. Use "+ New course" to create one in three short steps.',
			'Click a lesson to edit it. The editor has four steps: Details, Video, Who can watch and Files. Changes save by themselves a moment after you stop typing.',
			'To add a video, copy the link from YouTube, Vimeo, Google Drive or Bunny Stream and paste it into the Video step. Studio tells you straight away if the link works.',
			'Video length: YouTube, Vimeo and Bunny lengths are filled in automatically where possible. For Google Drive, type the length (hours, minutes, seconds) so watch time can be worked out.',
			'Change the order by dragging ⋮⋮, or with the arrow buttons. Use ⋯ on a lesson to duplicate it, move it to another course, publish it or delete it. Most changes can be undone for 10 seconds.',
			'"Course settings" holds the course name, who it is for and the completion rules (how much of each video a student must watch).',
			'"Save & next lesson" saves and opens the next lesson, so you can work through a course quickly.',
		],
	},
	wizard: {
		title: 'Create a course',
		steps: [
			'Step 1: give the course a name and choose the subject.',
			'Step 2: choose who it is for: a free course, or a paid course for students only.',
			'Step 3: type the lesson titles, one per line (you can add more later), then choose whether to publish now or keep it as a draft.',
		],
	},
	students: {
		title: 'Students',
		steps: [
			'The list shows every student with their membership, course progress and anything that needs you. Use the buttons above it to show members, free accounts, work to review or students who need attention, or pick a class group.',
			'Click a student to open their details. "Progress" shows real watch time for each lesson; ⚠ Skipped means a lesson was marked done without watching enough of the video. You can mark a lesson complete, or reset it so they start again.',
			'"Private folder" holds files the student uploaded. Open a file, write your feedback and press "Send feedback": the student (and their parent, if linked) gets an email. You can also upload a file for them.',
			'"Account" is for their name and email, class group, free access until a date, a password reset email, linking a parent, and private notes only staff can see.',
			'"Download report" saves the students you are looking at as a spreadsheet (CSV).',
			'Most changes show a message with "Undo" for 10 seconds. Studio asks first before anything permanent, such as removing access or deleting a file.',
		],
	},
	addstudent: {
		title: 'Add a student',
		steps: [
			'Type their name and email address. They will log in with this email.',
			'Choose "Student with free access" for someone you teach who should see members-only courses without paying (you can set an end date), or "Free account" for free content only.',
			'Optionally choose a class group and type a parent\'s email. If the parent already has an account it is linked straight away; if not, it is linked when they sign up with that email.',
			'Press "Add student". We email them a link to set their own password. You never need to know it.',
		],
	},
	import: {
		title: 'Import students',
		steps: [
			'Download the template, or use your own spreadsheet with the same column names.',
			'Save it as CSV (in Excel or Google Sheets: File → Save as / Download → CSV).',
			'Choose the file and press "Check the file". Nothing is added yet: Studio lists every line and explains any problem, such as a missing email or an unknown class group.',
			'When the list looks right, press "Add students". Lines with a problem are skipped, and everyone added gets an email to set a password.',
		],
	},
	parents: {
		title: 'Parents',
		steps: [
			'This list shows every parent account and the children linked to it. Click a child\'s name to open the student.',
			'To link or unlink a parent, open the student and use Account → Parent.',
		],
	},
	messages: {
		title: 'Messages',
		steps: [
			'"Enquiries" are messages from the contact form. Unread ones are in bold with a gold dot. Click one to read it; it is marked as read.',
			'Press "Reply" to answer by email from the website. If they answer back, it goes to your business email address. Replied enquiries move to "Replied".',
			'"Mark done" when nothing more is needed. "Delete" can be undone for 10 seconds.',
			'"Reviews" are sent from the website\'s review form. Approve one to show it on the website, hide it, or edit it to fix typos. Don\'t change what the person said.',
			'"Subscribers" are people who joined the newsletter. Search, remove someone, or download the list as CSV for your email service.',
		],
	},
	classes: {
		title: 'Classes & attendance',
		steps: [
			'"Class groups" lists your weekly classes. Each one shows its students, places and attendance. Press "New class group" to add one: give it a name, a day and a time.',
			'Open a group with "Edit group & students" to change its details, add students (search by name or email, then press Add) or take a student out. Taking someone out can be undone for 10 seconds.',
			'"What the website shows" sets the label on the website timetable: Open, Filling fast or Full. Leave it on Automatic and it follows the places left.',
			'The Google Meet link is only shown to students in that group, on their dashboard, shortly before the class starts.',
			'"Timetable preview" shows how the timetable looks to visitors on the website.',
		],
	},
	register: {
		title: 'Take the register',
		steps: [
			'Choose the class group and the date. The last few class days are shown as buttons, with ✓ where the register is already taken.',
			'Mark each student Present, Late or Absent. Add a short note if you need to, for example "left early". "Mark everyone else present" saves time.',
			'Press "Save register". Attendance % (present and late, out of every class marked) appears on the student\'s Progress tab and on their parent\'s dashboard.',
			'Holidays and days outside the term need no register. Home shows "classes today without attendance taken" until you take it.',
			'"Download attendance" saves the marks as a spreadsheet (CSV) for one group or all, between two dates if you like.',
		],
	},
	masterclasses: {
		title: 'Masterclasses',
		steps: [
			'A masterclass is a one-off session people book and pay for. Press "New masterclass", then type the title, date, time, price and places.',
			'Booking happens through the website shop. When places run out it shows "Sold out", and finished masterclasses leave the website by themselves.',
			'Open a masterclass to see who has booked, with their order number.',
			'Switch off "Show on the website" to keep a masterclass hidden while you get it ready.',
		],
	},
	term: {
		title: 'Term dates and holidays',
		steps: [
			'Type the term name and its first and last day. Students\' "Next live class" only counts classes inside these dates.',
			'Add each holiday, such as half term, with its first and last day. No class happens and no register is needed on those days.',
			'Press "Save term dates". The change can be undone for 10 seconds.',
		],
	},
	announcements: {
		title: 'Announcements',
		steps: [
			'Write a subject and a message. The subject is also the email\'s subject line.',
			'Choose who gets it: everyone with an account, members only, one class group, or the parents of a class group. Studio shows how many people that is as you choose.',
			'Switch on "Important class information" for things everyone must know, such as a cancelled class. It goes to everyone, even people who unsubscribed. Other announcements carry an unsubscribe link.',
			'Send it now, or choose "Schedule" and pick a date and time. Studio asks before sending, because emails cannot be unsent.',
			'It shows on each person\'s dashboard for 60 days and goes out by email in batches. "History" shows how many emails were sent and any that failed. A scheduled announcement can be cancelled before it goes.',
		],
	},
	help: {
		title: 'Help centre',
		steps: [ 'Pick a guide below. Every screen also has a "?" button in its top corner that opens its own guide.' ],
	},
	soon: {
		title: 'Coming to Studio',
		steps: [
			'This part of Studio is being built. Until then, the button opens the same job in the classic WordPress screens, with everything working as before.',
		],
	},
};

export const HelpPanel = ( { screen, onClose } ) => {
	const g = GUIDES[ screen ] || GUIDES.help;
	const ref = useRef();
	useEffect( () => {
		const prev = document.activeElement;
		ref.current.focus();
		const key = ( e ) => 'Escape' === e.key && onClose();
		document.addEventListener( 'keydown', key );
		return () => {
			document.removeEventListener( 'keydown', key );
			if ( prev && prev.focus ) {
				prev.focus();
			}
		};
	}, [ screen ] );
	return html`<div class="st-drawer-bg" onClick=${ onClose }></div><aside class="st-help" role="dialog" aria-modal="true" aria-labelledby="st-help-t" tabIndex="-1" ref=${ ref }>
		<div class="st-help__head"><h2 id="st-help-t" class="st-serif">How to: ${ g.title }</h2><button type="button" class="st-iconbtn" onClick=${ onClose } aria-label="Close the guide"><${ Icon } name="close" /></button></div>
		<ol class="st-help__steps">${ g.steps.map( ( s ) => html`<li>${ s }</li>` ) }</ol>
		<a class="st-link" href="#/help" onClick=${ onClose }>Open the Help centre →</a>
	</aside>`;
};

export const HelpCentre = ( { onHelp } ) => html`<div class="st-page">
	<header class="st-pagehead"><div><h1 class="st-serif">Help centre</h1><p class="st-muted">Step-by-step guides for every part of Studio.</p></div></header>
	<div class="st-grid-cards">
		${ Object.entries( GUIDES ).filter( ( [ k ] ) => ! [ 'help', 'soon' ].includes( k ) ).map( ( [ k, g ] ) => html`<section class="st-card">
			<h2 class="st-h2">${ g.title }</h2>
			<ol class="st-help__steps">${ g.steps.map( ( s ) => html`<li>${ s }</li>` ) }</ol>
		</section>` ) }
		<section class="st-card">
			<h2 class="st-h2">Undo, saving and messages</h2>
			<ol class="st-help__steps">
				<li>When you delete, move or publish something, a message appears at the bottom with an "Undo" button for 10 seconds.</li>
				<li>Studio asks before anything that cannot be undone, such as removing a file.</li>
				<li>If something is wrong with what you typed, the field turns red and says why, as you type.</li>
			</ol>
		</section>
	</div>
	${ boot.nav.some( ( n ) => 'help' === n.key && n.classic ) && html`<p><a class="st-btn st-btn--ghost" href=${ boot.nav.find( ( n ) => 'help' === n.key ).classic }>Open "How to use this website" (full guide) <${ Icon } name="external" size=${ 16 } /></a></p>` }
	<p class="st-muted">Need a guide for the screen you are on? Use the <button type="button" class="st-inline-btn" onClick=${ () => onHelp( 'home' ) }>?</button> button at the top of each screen.</p>
</div>`;
