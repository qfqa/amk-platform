/**
 * AMK Studio: the first-login guided tour. Skippable (Skip or Escape), and it can be
 * started again from the Help centre. Finished or skipped is remembered per user.
 */
import { html, useState, useEffect, useRef } from '../vendor/preact/standalone.module.js';
import { post, boot } from './api.js';

const PARTS = {
	home: 'Home shows what needs your attention today, a few real numbers and shortcuts to the jobs you do most.',
	courses: 'Courses & videos: make courses, add lessons, paste video links and add worksheets. Changes save as you type.',
	students: 'Students: everyone who has an account, their progress, private folders and parents. Add or import students here.',
	classes: 'Classes & attendance: class groups, the register, masterclasses and term dates.',
	resources: 'Resources: the PDFs in your shop. Upload one in a few steps.',
	orders: 'Orders & payments: every sale, refunds, memberships and discount codes.',
	messages: 'Messages: enquiries from the website, reviews to approve and newsletter subscribers.',
	announcements: 'Announcements: send news to students and parents, on their dashboard and by email.',
	website: 'Website content: change the words, FAQs, legal pages and photos on your website without Elementor.',
	settings: 'Settings: payments, feature switches, video services, learning rules and email. Each card says if it needs action.',
};

const steps = () => {
	const out = [ { key: '', title: 'Welcome to AMK Studio, ' + boot.user.name, text: 'This is where you run your website. This short tour shows where everything is. It takes about a minute.' } ];
	boot.nav.filter( ( n ) => PARTS[ n.key ] ).forEach( ( n ) => out.push( { key: n.key, title: n.label, text: PARTS[ n.key ] } ) );
	out.push( { key: 'help', title: 'Help is always one click away', text: 'Every screen has a "?" button at the top with its own step-by-step guide. You can start this tour again from the Help centre.' } );
	return out;
};

export const Tour = ( { onDone } ) => {
	const list = steps();
	const [ i, setI ] = useState( 0 );
	const ref = useRef();
	const s = list[ i ];
	const finish = () => {
		post( 'settings/tour', { done: true } ).catch( () => {} );
		boot.user.tourDone = true;
		onDone();
	};
	useEffect( () => {
		const prev = document.activeElement;
		const key = ( e ) => 'Escape' === e.key && finish();
		document.addEventListener( 'keydown', key );
		return () => {
			document.removeEventListener( 'keydown', key );
			if ( prev && prev.focus ) {
				prev.focus();
			}
		};
	}, [] );
	useEffect( () => {
		if ( ref.current ) {
			ref.current.focus();
		}
		document.querySelectorAll( '.is-tour' ).forEach( ( el ) => el.classList.remove( 'is-tour' ) );
		const target = 'help' === s.key ? document.querySelector( '.st-help-btn' ) : s.key ? document.querySelector( '.st-side .st-nav__a[href="#/' + s.key + '"]' ) : null;
		if ( target ) {
			target.classList.add( 'is-tour' );
		}
		return () => target && target.classList.remove( 'is-tour' );
	}, [ i ] );
	return html`<div class="st-tour-bg"></div><div class="st-tour" role="dialog" aria-modal="true" aria-labelledby="st-tour-t" aria-describedby="st-tour-d" tabIndex="-1" ref=${ ref }>
		<p class="st-muted st-small">Step ${ i + 1 } of ${ list.length }</p>
		<h2 id="st-tour-t" class="st-serif st-h2">${ s.title }</h2>
		<p id="st-tour-d">${ s.text }</p>
		<div class="st-tour__dots" aria-hidden="true">${ list.map( ( x, j ) => html`<span class=${ j === i ? 'is-on' : '' }></span>` ) }</div>
		<div class="st-formfoot">
			<button type="button" class="st-btn st-btn--ghost st-btn--sm" onClick=${ finish }>Skip tour</button>
			<span class="st-grow"></span>
			${ i > 0 && html`<button type="button" class="st-btn st-btn--ghost" onClick=${ () => setI( i - 1 ) }>Back</button>` }
			${ i < list.length - 1 ? html`<button type="button" class="st-btn st-btn--navy" onClick=${ () => setI( i + 1 ) }>Next</button>` : html`<button type="button" class="st-btn st-btn--navy" onClick=${ finish }>Finish</button>` }
		</div>
	</div>`;
};

/**
 * Start the tour again (Help centre): forget "done" on the server, then show it.
 *
 * @return {Promise}
 */
export const restartTour = () => post( 'settings/tour', { done: false } ).then( () => {
	boot.user.tourDone = false;
	window.dispatchEvent( new Event( 'amk-studio-tour' ) );
} );
