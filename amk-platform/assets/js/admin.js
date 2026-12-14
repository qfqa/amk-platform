/*!
 * AMK English Tutoring Platform — admin helpers (no jQuery needed).
 * Designed & developed by OROGO ADVERTISING.
 */
( function () {
	'use strict';
	var cfg = window.AMKAdmin || {};

	/* Media picker for settings image fields. */
	function initMedia() {
		document.querySelectorAll( '.amk-media-pick' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( ! window.wp || ! window.wp.media ) {
					return;
				}
				var target = document.getElementById( btn.getAttribute( 'data-target' ) );
				var frame = window.wp.media( {
					title: cfg.choose || 'Choose image',
					button: { text: cfg.use || 'Use this image' },
					library: { type: 'image' },
					multiple: false
				} );
				frame.on( 'select', function () {
					var item = frame.state().get( 'selection' ).first();
					if ( item && target ) {
						target.value = item.get( 'id' );
						target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					}
				} );
				frame.open();
			} );
		} );
	}

	/* Lesson order: drag and drop, or arrow buttons. Saves straight away. */
	function initSortable() {
		document.querySelectorAll( '.amk-sortable' ).forEach( function ( list ) {
			var dragging = null;
			var flag = document.createElement( 'span' );
			flag.className = 'amk-saved-flag';
			flag.setAttribute( 'aria-live', 'polite' );
			list.parentNode.insertBefore( flag, list.nextSibling );

			function save() {
				var body = new FormData();
				body.append( 'action', 'amk_lesson_order' );
				body.append( 'nonce', list.getAttribute( 'data-nonce' ) || '' );
				list.querySelectorAll( 'li[data-id]' ).forEach( function ( li ) {
					body.append( 'ids[]', li.getAttribute( 'data-id' ) );
				} );
				flag.textContent = '…';
				fetch( cfg.ajax || window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( d ) { flag.textContent = d && d.success ? ( cfg.saved || 'Saved' ) : ( cfg.error || 'Could not save' ); } )
					.catch( function () { flag.textContent = cfg.error || 'Could not save'; } );
			}

			list.addEventListener( 'dragstart', function ( e ) {
				dragging = e.target.closest( 'li' );
				if ( dragging ) {
					dragging.classList.add( 'is-dragging' );
					e.dataTransfer.effectAllowed = 'move';
					try { e.dataTransfer.setData( 'text/plain', dragging.getAttribute( 'data-id' ) ); } catch ( err ) {}
				}
			} );
			list.addEventListener( 'dragover', function ( e ) {
				e.preventDefault();
				var over = e.target.closest( 'li' );
				if ( ! dragging || ! over || over === dragging ) {
					return;
				}
				var rect = over.getBoundingClientRect();
				var after = ( e.clientY - rect.top ) > rect.height / 2;
				list.insertBefore( dragging, after ? over.nextSibling : over );
			} );
			list.addEventListener( 'dragend', function () {
				if ( dragging ) {
					dragging.classList.remove( 'is-dragging' );
					dragging = null;
					save();
				}
			} );
			list.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest( '.amk-up, .amk-down' );
				if ( ! btn ) {
					return;
				}
				e.preventDefault();
				var li = btn.closest( 'li' );
				if ( btn.classList.contains( 'amk-up' ) && li.previousElementSibling ) {
					list.insertBefore( li, li.previousElementSibling );
				} else if ( btn.classList.contains( 'amk-down' ) && li.nextElementSibling ) {
					list.insertBefore( li.nextElementSibling, li );
				} else {
					return;
				}
				btn.focus();
				save();
			} );
		} );
	}

	/* Confirmation before destructive forms/links. */
	function initConfirm() {
		document.addEventListener( 'submit', function ( e ) {
			var msg = e.target.getAttribute && e.target.getAttribute( 'data-amk-confirm' );
			if ( msg && ! window.confirm( msg ) ) {
				e.preventDefault();
			}
		}, true );
		document.addEventListener( 'click', function ( e ) {
			var a = e.target.closest && e.target.closest( 'a[data-amk-confirm]' );
			if ( a && ! window.confirm( a.getAttribute( 'data-amk-confirm' ) || cfg.sure || 'Are you sure?' ) ) {
				e.preventDefault();
			}
		} );
	}

	function init() {
		initMedia();
		initSortable();
		initConfirm();
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
