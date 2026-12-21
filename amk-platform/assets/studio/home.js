/**
 * AMK Studio: Home.
 */
import { html, useState, useEffect } from '../vendor/preact/standalone.module.js';
import { get, boot } from './api.js';
import { Icon, Spinner, toastError } from './ui.js';

const greeting = () => {
	const h = boot.hour;
	return h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening';
};

const has = ( key ) => boot.nav.some( ( n ) => n.key === key );

export const Home = ( { badges, onBadges } ) => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	useEffect( () => {
		get( 'home' ).then( ( d ) => {
			setData( d );
			onBadges( d.badges );
		} ).catch( ( e ) => {
			setFailed( e.message );
			toastError( e );
		} );
	}, [] );

	const tiles = [
		has( 'courses' ) && { route: 'courses', icon: 'courses', title: 'Add a lesson video', sub: 'Paste a link, done', dark: true },
		has( 'courses' ) && { route: 'courses/new', icon: 'book', title: 'Create a course', sub: 'Guided in 3 steps' },
		has( 'resources' ) && { route: 'resources/new', icon: 'upload', title: 'Upload a resource', sub: 'PDF, price, category' },
		has( 'students' ) && { route: 'students', icon: 'review', title: 'Review student work', sub: badges.students ? badges.students + ' waiting' : 'Nothing waiting', warn: !! badges.students },
		has( 'messages' ) && { route: 'messages', icon: 'messages', title: 'Reply to messages', sub: badges.messages ? badges.messages + ' new' : 'Nothing new', warn: !! badges.messages },
		has( 'announcements' ) && { route: 'announcements', icon: 'announcements', title: 'Send an announcement', sub: 'Dashboard and email' },
	].filter( Boolean );

	const list = data && data.checklist;
	const done = list ? list.filter( ( i ) => i.done ).length : 0;
	const next = list ? list.find( ( i ) => ! i.done ) : null;

	return html`<div class="st-page st-home">
		<header class="st-pagehead">
			<div>
				<p class="st-muted">${ boot.today }</p>
				<h1 class="st-serif st-h1">${ greeting() }, ${ boot.user.name }</h1>
			</div>
		</header>

		<section aria-labelledby="st-qa">
			<h2 id="st-qa" class="st-h2">What would you like to do?</h2>
			<div class="st-tiles">
				${ tiles.map( ( t ) => html`<a href=${ '#/' + t.route } class=${ 'st-tile' + ( t.dark ? ' st-tile--dark' : '' ) }>
					<span class=${ 'st-tile__icon' + ( t.warn ? ' is-warn' : '' ) }><${ Icon } name=${ t.icon } size=${ 22 } /></span>
					<strong>${ t.title }</strong><span class=${ 'st-tile__sub' + ( t.warn ? ' is-warn' : '' ) }>${ t.sub }</span>
				</a>` ) }
			</div>
		</section>

		${ ! data && ! failed && html`<${ Spinner } />` }
		${ failed && html`<p class="st-card st-error">${ failed }</p>` }
		${ data && html`<div class="st-home__cols">
			<section class="st-card st-home__attention" aria-labelledby="st-att">
				<div class="st-card__head"><h2 id="st-att" class="st-h2">Needs your attention</h2><span class="st-muted">${ data.attention.length ? data.attention.length + ( 1 === data.attention.length ? ' thing' : ' things' ) : '' }</span></div>
				${ data.attention.length ? html`<ul class="st-attn">${ data.attention.map( ( a ) => html`<li class="st-attn__row">
					<span class=${ 'st-dot st-dot--' + a.tone } aria-hidden="true"></span>
					<div class="st-attn__text"><strong>${ a.title }</strong><span class="st-muted">${ a.detail }</span></div>
					${ a.route ? html`<a class="st-btn st-btn--navy st-btn--sm" href=${ '#/' + a.route }>${ a.action }</a>` : html`<a class="st-btn st-btn--navy st-btn--sm" href=${ a.classic }>${ a.action }</a>` }
				</li>` ) }</ul>` : html`<p class="st-empty">All done. Nothing is waiting for you right now.</p>` }
			</section>

			<div class="st-home__side">
				${ data.numbers.length > 0 && html`<section class="st-card st-glance" aria-labelledby="st-gl">
					<h2 id="st-gl" class="st-h2">At a glance</h2>
					${ data.numbers.map( ( n ) => html`<div class="st-glance__n"><strong class="st-serif">${ n[ 0 ] }</strong><span class="st-muted">${ n[ 1 ] }</span></div>` ) }
				</section>` }
				${ list && html`<section class="st-card st-launch" aria-labelledby="st-lc">
					<div class="st-card__head"><h2 id="st-lc" class="st-h2">Getting ready to launch</h2><span class="st-launch__count">${ done } of ${ list.length }</span></div>
					<div class="st-bar" role="progressbar" aria-valuemin="0" aria-valuemax=${ list.length } aria-valuenow=${ done } aria-label="Launch checklist"><span style=${ 'width:' + Math.round( ( done / Math.max( 1, list.length ) ) * 100 ) + '%' }></span></div>
					<ul class="st-launch__list">${ list.map( ( i ) => html`<li class=${ i.done ? 'is-done' : '' }><span aria-hidden="true">${ i.done ? '✓' : '○' }</span> <a href=${ i.url }>${ i.label }</a>${ i.done ? html`<span class="st-sr"> (done)</span>` : '' }</li>` ) }</ul>
					${ next && html`<a class="st-btn st-btn--gold" href=${ next.url }>Continue setup</a>` }
				</section>` }
				${ ! data.setupDone && data.setupUrl && html`<section class="st-card st-launch"><h2 class="st-h2">Start here</h2><p>The one-click setup builds every page, course and the shop, ready for your own words and photos.</p><a class="st-btn st-btn--gold" href=${ data.setupUrl }>Open the website setup</a></section>` }
			</div>
		</div>

		<section class="st-card" aria-labelledby="st-act">
			<h2 id="st-act" class="st-h2">Recent activity</h2>
			${ data.activity.length ? html`<ul class="st-activity">${ data.activity.map( ( a ) => html`<li><span><strong>${ a.who }</strong> ${ a.text }</span><span class="st-muted">${ a.when }</span></li>` ) }</ul>` : html`<p class="st-empty">Nothing yet. Completed lessons, new accounts and orders will appear here.</p>` }
		</section>` }
	</div>`;
};
