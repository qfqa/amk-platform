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
