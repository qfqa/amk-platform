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

	/* Course access: paid courses cannot be "No login needed" (edit screen and Quick Edit). */
	function lockNone( select, paid ) {
		var none = select.querySelector( 'option[value="none"]' );
		if ( ! none ) {
			return;
		}
		none.disabled = !! paid;
		if ( paid && select.value === 'none' ) {
			select.value = '';
		}
	}
	function initAccess() {
		var type = document.getElementById( 'amk-f_amk_access' );
		var login = document.getElementById( 'amk-f_amk_login' );
		if ( type && login ) {
			var sync = function () {
				lockNone( login, type.value === 'students' );
			};
			type.addEventListener( 'change', sync );
			sync();
		}
		// Quick Edit on the Courses list (WordPress's inline editor uses jQuery).
		if ( window.inlineEditPost && window.inlineEditPost.edit ) {
			var orig = window.inlineEditPost.edit;
			window.inlineEditPost.edit = function ( id ) {
				orig.apply( this, arguments );
				var postId = typeof id === 'object' ? parseInt( this.getId( id ), 10 ) : parseInt( id, 10 );
				var row = document.getElementById( 'post-' + postId );
				var data = row && row.querySelector( '.amk-qe-data' );
				var edit = document.getElementById( 'edit-' + postId );
				var sel = edit && edit.querySelector( '[data-amk-qe-login]' );
				if ( ! data || ! sel ) {
					return;
				}
				var paid = data.getAttribute( 'data-paid' ) === '1';
				sel.value = data.getAttribute( 'data-login' ) || '';
				lockNone( sel, paid );
				var note = edit.querySelector( '[data-amk-qe-paid]' );
				if ( note ) {
					note.hidden = ! paid;
				}
			};
		}
	}

	// Video links: work out the provider from the pasted link (same rules as AMK_Video::detect()).
	// A pasted embed code (<iframe src="…">) counts as its address, as on the server (AMK_Video::clean_input).
	function cleanInput( value ) {
		var v = String( value || '' ).trim();
		var m;
		if ( /<iframe/i.test( v ) && ( m = v.match( /<iframe\b[^>]*?\ssrc\s*=\s*(["'])(.*?)\1/i ) ) ) {
			v = m[ 2 ].replace( /&amp;/g, '&' ).trim();
		} else if ( v.indexOf( '<' ) !== -1 && ( m = v.match( /https?:\/\/[^\s"'<>]+/i ) ) ) {
			v = m[ 0 ].replace( /&amp;/g, '&' );
		}
		return 0 === v.indexOf( '//' ) ? 'https:' + v : v;
	}
	function detectProvider( value ) {
		var v = cleanInput( value );
		var host;
		if ( ! v ) {
			return '';
		}
		try {
			host = new URL( /^[a-z][a-z0-9+.-]*:\/\//i.test( v ) ? v : 'https://' + v ).hostname.toLowerCase();
		} catch ( e ) {
			return '';
		}
		if ( host.indexOf( '.' ) === -1 ) {
			return '';
		}
		host = host.replace( /^(www\.|m\.)/, '' );
		if ( /(^|\.)(drive|docs)\.google\.com$/.test( host ) ) {
			return 'drive';
		}
		if ( /^(youtu\.be|(music\.)?youtube\.com|youtube-nocookie\.com)$/.test( host ) ) {
			return 'youtube';
		}
		if ( /(^|\.)vimeo\.com$/.test( host ) ) {
			return 'vimeo';
		}
		if ( /(^|\.)mediadelivery\.net$/.test( host ) ) {
			return 'bunny';
		}
		return '';
	}
	function initVideoDetect() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-amk-video-input]' ), function ( input ) {
			var scope = input.closest( 'tr' ) || input.closest( '.inside' ) || input.parentNode;
			var select = scope.querySelector( '[data-amk-video-provider]' );
			var out = input.parentNode.querySelector( '[data-amk-detected]' );
			var names = cfg.providers || {};
			var run = function () {
				// A pasted embed code is replaced by its address, so the field shows what will be saved.
				if ( input.value.indexOf( '<' ) !== -1 ) {
					var clean = cleanInput( input.value );
					if ( clean && clean.indexOf( '<' ) === -1 ) {
						input.value = clean;
					}
				}
				var p = detectProvider( input.value );
				if ( p && select ) {
					select.value = p;
				}
				if ( out ) {
					out.textContent = p ? ( cfg.detected || 'Detected: %s' ).replace( '%s', names[ p ] || p ) : '';
				}
			};
			input.addEventListener( 'input', run );
			input.addEventListener( 'change', run );
			run();
		} );
	}

	/* Small POST helper for admin-ajax (JSON answer). */
	function post( data, done ) {
		var body = new FormData();
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				done( j && j.data ? j.data : null, j && j.success );
			} )
			.catch( function () {
				done( null, false );
			} );
	}

	/* AMK Settings → Video → "Test key". */
	function initKeyTest() {
		var box = document.querySelector( '[data-amk-key-test]' );
		if ( ! box ) {
			return;
		}
		var btn = box.querySelector( '[data-amk-key-test-run]' );
		var out = box.querySelector( '[data-amk-key-test-result]' );
		var sel = document.getElementById( 'amk-key-test-lesson' );
		btn.addEventListener( 'click', function () {
			var input = document.getElementById( 'amk-drive_api_key' );
			btn.disabled = true;
			out.textContent = cfg.checking || 'Checking…';
			post(
				{
					action: 'amk_drive_test',
					nonce: box.getAttribute( 'data-nonce' ),
					lesson: sel ? sel.value : '',
					key: input ? input.value : ''
				},
				function ( data ) {
					btn.disabled = false;
					// The HTML is built and escaped on the server.
					out.innerHTML = data && data.html ? data.html : '';
					if ( ! out.innerHTML ) {
						out.textContent = cfg.checkFail || 'The check did not finish.';
					}
				}
			);
		} );
	}

	/* AMK Settings → Video → Vimeo → "Check video" (1.1.0). */
	function initVimeoTest() {
		var box = document.querySelector( '[data-amk-vimeo-test]' );
		if ( ! box ) {
			return;
		}
		var btn = box.querySelector( '[data-amk-vimeo-test-run]' );
		var out = box.querySelector( '[data-amk-vimeo-test-result]' );
		var sel = document.getElementById( 'amk-vimeo-test-lesson' );
		btn.addEventListener( 'click', function () {
			var input = document.getElementById( 'amk-vimeo_token' );
			btn.disabled = true;
			out.textContent = cfg.checking || 'Checking…';
			post(
				{
					action: 'amk_vimeo_test',
					nonce: box.getAttribute( 'data-nonce' ),
					lesson: sel ? sel.value : '',
					token: input ? input.value : ''
				},
				function ( data ) {
					btn.disabled = false;
					// The HTML is built and escaped on the server.
					out.innerHTML = data && data.html ? data.html : '';
					if ( ! out.innerHTML ) {
						out.textContent = cfg.checkFail || 'The check did not finish.';
					}
				}
			);
		} );
	}

	/* Video links: quick AMK player check per lesson, two at a time. */
	function initPlayerChecks() {
		var queue = [];
		var busy = 0;
		function run( el, force ) {
			var cell = el.closest( '[data-amk-player-check]' );
			if ( ! cell ) {
				return;
			}
			busy++;
			el.textContent = cfg.checking || 'Checking…';
			post(
				{
					action: 'amk_drive_check',
					nonce: cfg.driveCheck,
					lesson: cell.getAttribute( 'data-amk-player-check' ),
					force: force ? '1' : ''
				},
				function ( data ) {
					busy--;
					if ( data && data.html ) {
						cell.innerHTML = data.html;
						bind( cell );
					} else {
						el.textContent = cfg.checkFail || 'The check did not finish.';
					}
					next();
				}
			);
		}
		function next() {
			while ( busy < 2 && queue.length ) {
				run( queue.shift(), false );
			}
		}
		function bind( scope ) {
			scope.querySelectorAll( '[data-amk-drivecheck-again]' ).forEach( function ( b ) {
				b.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					b.disabled = true;
					run( b, true );
				} );
			} );
		}
		document.querySelectorAll( '[data-amk-drivecheck]' ).forEach( function ( el ) {
			queue.push( el );
		} );
		bind( document );
		next();
	}

	function init() {
		initMedia();
		initVideoDetect();
		initKeyTest();
		initVimeoTest();
		initPlayerChecks();
		initSortable();
		initConfirm();
		initAccess();
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
