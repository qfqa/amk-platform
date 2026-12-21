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
	resources: {
		title: 'Resources',
		steps: [
			'Every card is a PDF on the website\'s Resources page, with its category, Free or Premium, price and how many times it has sold.',
			'Use the switch on a card to put a resource on the website or hide it. A resource needs its PDF before it can go on the website.',
			'Press "Upload a resource" to add a new one in six short steps.',
			'Press "Edit" to change the title, description, category or price, to replace the PDF or the cover picture, or to set download limits (how many downloads each buyer gets, and for how many days the link works).',
			'Replacing the PDF keeps everyone\'s download link: people who already bought it get the new file.',
			'"Delete resource" takes it off the website; you can undo for 10 seconds. People who already bought it can still download it.',
		],
	},
	resourcewizard: {
		title: 'Upload a resource',
		steps: [
			'Step 1: type the title and, if you like, a short description of what is inside.',
			'Step 2: choose the category: Language Paper 1 or 2, or Literature Paper 1 or 2.',
			'Step 3: choose Free or Premium. For Premium, type the price in pounds, e.g. 4.99.',
			'Step 4: choose the PDF (up to 50 MB). It is stored safely: only people who got it through the shop can download it.',
			'Step 5: choose a cover picture (JPG or PNG), or skip this step.',
			'Step 6: check the summary, choose "Publish now" or "Save as a draft", and press the button. Nothing is saved until this last step.',
		],
	},
	orders: {
		title: 'Orders',
		steps: [
			'Every sale is listed here: resources, masterclass places and membership payments. Use the buttons to show paid, refunded, failed or cancelled orders, or search by name, email or order number.',
			'Click an order to see what was bought and who bought it, to refund it, to email the receipt again or to add a private note.',
			'If a membership payment failed, a gold box at the top takes you to the members who need a payment reminder.',
		],
	},
	refund: {
		title: 'An order: refunds, receipts and notes',
		steps: [
			'"What was bought" lists the items, the total and anything already refunded.',
			'To refund, choose "Full refund" or "Part refund" (type the amount), add a reason if you like, and press "Refund". Studio asks you to confirm, because a refund can\'t be undone.',
			'Orders paid by Stripe or PayPal get their money back automatically. For other orders Studio says so: it records the refund and you send the money back yourself.',
			'For a masterclass place, a full refund can give the place back so someone else can book it.',
			'"Resend receipt" emails the order details to the customer again. Notes you add are private: only people who run the website see them.',
		],
	},
	subscriptions: {
		title: 'Subscriptions',
		steps: [
			'Each line is one membership: who pays, which plan, the price, when it started and when the next payment is due.',
			'"Failed renewal" shows memberships whose payment didn\'t go through. They are on hold (no members\' content) until they pay.',
			'"Send payment reminder" emails the member a secure link to pay. Their access comes back as soon as it is paid. Wait at least 10 minutes between reminders.',
			'Failed payments are not retried by themselves in the free subscriptions plugin, so the reminder is how members get back on track.',
		],
	},
	plans: {
		title: 'Membership plans',
		steps: [
			'A plan is what people pay for the membership: its name, the price, how often they pay (every month, term or year) and what it includes.',
			'The plan marked "Sold by the Join buttons" is the one the website sells. It stays on sale.',
			'A new price is only for people who join after you save. People who already pay keep their current price; Studio tells you how many before you save.',
			'"Add a plan" creates, for example, a termly or yearly plan. Switch it on when you are ready to sell it.',
		],
	},
	coupons: {
		title: 'Discount codes',
		steps: [
			'Press "New discount code", type the code people will enter at checkout (e.g. SPRING20) and choose a percentage or a fixed amount off.',
			'Choose the last day it works and how many times it can be used, if you want limits.',
			'Tick the products it works on, or leave them all unticked so it works on everything.',
			'Delete a code to stop it working at once; you can undo for 10 seconds.',
		],
	},
	payments: {
		title: 'Payment connections',
		steps: [
			'Stripe takes card, Apple Pay, Google Pay and Klarna payments; PayPal takes PayPal payments. Each card shows whether it is connected.',
			'Only the website administrator can connect or change the payment accounts. They use the "Connect" buttons, which open the official setup screens.',
			'"Payments and fees" and "Payouts to your bank" open your Stripe or PayPal dashboard, where the money, fees and payouts are.',
		],
	},
	website: {
		title: 'Website content',
		steps: [
			'Change the words and photos on your website here, without opening Elementor. Pick a tab: Top bar, Home, About, Contact & social, FAQs, Legal pages or Photos.',
			'"Still to fill in" lists parts of the website that still show example text in [square brackets]. Visitors never see that text, so the part stays hidden until you replace it.',
			'Each form has its own Save button. After saving, press "Preview" to open the page in a new tab.',
		],
	},
	topbar: {
		title: 'The top bar',
		steps: [
			'Switch "Show the announcement bar" on or off. It sits at the very top of every page.',
			'Type a short announcement and, if you like, a small gold label such as "New:".',
			'Choose what opens when people click it: one of your pages, your booking link, or another web address.',
		],
	},
	webhome: {
		title: 'The Home page',
		steps: [
			'Change the big heading, the text under it and the two buttons. Put *stars* around words to show them in gold.',
			'"Key numbers" are the small facts under the buttons, e.g. "8–10 · students per group". Use real facts only. Leave a number out rather than guess it.',
			'The main photo is in the Photos tab; the AQA badge is in Contact & social.',
		],
	},
	about: {
		title: 'The About page',
		steps: [
			'Write your introduction and your story, one paragraph per box. Add or remove paragraphs with the buttons under them.',
			'"Years teaching" shows as "12+ years" on the About and Home pages. Leave it empty to hide it.',
			'Add up to three qualifications, e.g. "PGCE · Qualified teacher". A card only shows when it is filled in, so nothing made-up appears on the website.',
			'{tutor} in a heading shows your first name.',
		],
	},
	contact: {
		title: 'Contact details, social links and the AQA badge',
		steps: [
			'Your phone, email and reply time show on the Contact page and in the footer. The email is also where enquiries are sent unless you choose otherwise in Settings.',
			'Paste your Calendly or Microsoft Bookings link to make the "Book a discovery call" buttons open it. Leave it empty and they open the contact form.',
			'Paste the full address of your Instagram, Facebook or LinkedIn page. An icon without a link is hidden.',
			'Switch the AQA badge off to hide it from the Home page.',
		],
	},
	faqs: {
		title: 'FAQs',
		steps: [
			'"Add a question" opens a short form: the question, the answer and where it belongs (general, classes, payments or courses).',
			'Use the arrows to change the order. The order here is the order on the website.',
			'Switch "Show on the website" off to hide a question without deleting it. Delete removes it; you can undo for 10 seconds.',
		],
	},
	legal: {
		title: 'Legal pages',
		steps: [
			'Pick Terms & Conditions, Privacy Policy or Cookie Policy. Each page is a list of sections with a title and text.',
			'Text in [square brackets] is a note for you. Visitors never see it. {business}, {tutor}, {email} and {phone} are filled in from your details.',
			'Set "Last updated" to the day you last checked the page. It can\'t be in the future.',
			'"Go back to the starter text" removes your changes after asking you to confirm. Please have the pages checked before the website opens.',
		],
	},
	photos: {
		title: 'Photos',
		steps: [
			'Press "Replace photo" and choose a JPG or PNG (up to 10 MB). WordPress makes the smaller sizes for phones by itself.',
			'Type a short description of the photo for people who use screen readers, then press "Save description".',
			'"Use the original photo" puts back the photo chosen when the page was built. Your upload stays in the media library.',
		],
	},
	settings: {
		title: 'Settings',
		steps: [
			'Each card shows "Done" or "Needs action". Open a card to see what it needs.',
			'Payments shows whether Stripe and PayPal are connected and the membership price. Only the administrator can connect them.',
			'"Learning rules" sets how much of a video counts as watched, the quiz pass mark and what stays locked until a lesson is complete.',
			'"Your profile" changes your name and photo in AMK Studio.',
		],
	},
	features: {
		title: 'Feature switches',
		steps: [
			'Switch a part of the website off while you get it ready, e.g. "Paid courses" before the first course is finished. Visitors see a short "coming soon" message instead.',
			'You and other Site Managers can still use everything, so you can check it before it opens.',
			'When you are ready, press "Launch everything" to switch every part on at once. You can undo for 10 seconds.',
		],
	},
	video: {
		title: 'Video services',
		steps: [
			'Each service shows how many lessons use it. Press "Test" to check that the website can play its videos: the test uses one of your lessons.',
			'YouTube needs no key. Google Drive works without a key too, but with one the videos play in the AMK player, which tracks how much each student watched.',
			'Only the administrator can paste or replace keys. Saved keys are never shown again.',
		],
	},
	learning: {
		title: 'Learning rules',
		steps: [
			'"Watched to complete a lesson" is the share of the video a student must really play before the lesson counts as complete. Skipping ahead doesn\'t count.',
			'"Quiz pass mark" is used by every lesson quiz unless the lesson sets its own.',
			'The two locks stop students marking a lesson complete too early, or opening the next lesson before finishing this one.',
		],
	},
	email: {
		title: 'Email',
		steps: [
			'"Who gets the website\'s emails" is where enquiries and notifications go. Leave it empty to use your public email address.',
			'Choose which emails you want: new enquiries, uploads, new members and failed payments. Enquiries are kept in Messages even if you don\'t want the email.',
			'Press "Send a test email" after any change. If it doesn\'t arrive, look in the spam folder.',
		],
	},
	users: {
		title: 'Site Manager users',
		steps: [
			'Only the administrator sees this card. Type a name and an email and press "Add Site Manager": WordPress emails them a link to choose a password.',
			'"Remove" takes away their access after asking you to confirm. Their account stays, without access.',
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

export const HelpCentre = ( { onHelp, onTour } ) => html`<div class="st-page">
	<header class="st-pagehead"><div><h1 class="st-serif">Help centre</h1><p class="st-muted">Step-by-step guides for every part of Studio.</p></div><button type="button" class="st-btn st-btn--ghost" onClick=${ onTour }>Start the tour again</button></header>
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
