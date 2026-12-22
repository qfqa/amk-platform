/**
 * AMK English Tutoring Platform — front-end behaviour.
 * No jQuery. Every feature works without JavaScript too (links and normal form posts);
 * this file only makes things faster and smoother.
 */
( function () {
	'use strict';

	var CFG = window.AMK || { ajax: '/wp-admin/admin-ajax.php', i18n: {} };
	var T = CFG.i18n || {};
	var doc = document;
	doc.documentElement.classList.add( 'amk-js' );

	// Lesson pages: let the page reach the iPhone's rounded corners and bottom bar, so the stylesheet's
	// env(safe-area-inset-*) padding keeps "Mark complete" and "Next lesson" clear of Safari's bar.
	( function () {
		var meta = doc.querySelector( 'meta[name="viewport"]' );
		if ( meta && doc.querySelector( '.amk-player-page' ) !== null && ! /viewport-fit/.test( meta.content ) ) {
			meta.content = meta.content + ', viewport-fit=cover';
			doc.documentElement.classList.add( 'amk-cover' );
		}
	}() );

	function t( key, fallback ) {
		return T[ key ] || fallback;
	}
	function qsa( root, sel ) {
		return Array.prototype.slice.call( ( root || doc ).querySelectorAll( sel ) );
	}
	function qs( root, sel ) {
		return ( root || doc ).querySelector( sel );
	}
	function once( el, key ) {
		var k = 'amkInit' + key;
		if ( el.dataset[ k ] ) {
			return false;
		}
		el.dataset[ k ] = '1';
		return true;
	}
	function fmt( str, n ) {
		return String( str ).replace( '%d', n );
	}
	function request( method, params, body ) {
		var url = CFG.ajax + ( params ? ( CFG.ajax.indexOf( '?' ) === -1 ? '?' : '&' ) + new URLSearchParams( params ).toString() : '' );
		return fetch( url, {
			method: method,
			body: body || null,
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest' }
		} ).then( function ( r ) {
			return r.json().catch( function () {
				return { success: false, data: { message: t( 'error', 'Sorry, something went wrong. Please try again.' ) } };
			} );
		} ).then( function ( res ) {
			if ( res && ! res.success && res.data && res.data.code === 'feature_off' ) {
				showFeature( res.data );
			}
			return res;
		} );
	}

	/* ------------------------------------------------------------------
	 * Feature switches: "coming soon" dialog
	 * ---------------------------------------------------------------- */
	var FEAT = window.AMK_FEATURES || null;
	var lastFocus = null;
	function featureModal() {
		return doc.getElementById( 'amk-feature-modal' );
	}
	function closeFeature( e ) {
		var m = featureModal();
		if ( ! m || m.hidden ) {
			return;
		}
		if ( e ) {
			e.preventDefault();
		}
		m.hidden = true;
		doc.removeEventListener( 'keydown', featureKeys, true );
		if ( window.history && window.history.replaceState && window.location.search.indexOf( 'amk_feature=' ) !== -1 ) {
			var u = new URL( window.location.href );
			u.searchParams.delete( 'amk_feature' );
			window.history.replaceState( null, '', u.toString() );
		}
		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}
	}
	function featureKeys( e ) {
		var m = featureModal();
		if ( ! m || m.hidden ) {
			return;
		}
		if ( e.key === 'Escape' ) {
			closeFeature( e );
			return;
		}
		if ( e.key === 'Tab' ) {
			var f = qsa( m, 'a[href]:not([tabindex="-1"]), button' );
			if ( ! f.length ) {
				return;
			}
			var first = f[ 0 ], last = f[ f.length - 1 ];
			if ( e.shiftKey && doc.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && doc.activeElement === last ) {
				e.preventDefault();
				first.focus();
			} else if ( ! m.contains( doc.activeElement ) ) {
				e.preventDefault();
				first.focus();
			}
		}
	}
	function openFeature( m ) {
		lastFocus = doc.activeElement;
		m.hidden = false;
		doc.addEventListener( 'keydown', featureKeys, true );
		var c = m.querySelector( '[data-amk-fmodal-contact]' );
		if ( c ) {
			c.focus();
		}
	}
	function showFeature( data ) {
		var m = featureModal();
		if ( ! m ) {
			return false;
		}
		if ( typeof data === 'string' ) {
			data = FEAT && FEAT.off[ data ] ? FEAT.off[ data ] : null;
		}
		if ( ! data ) {
			return false;
		}
		m.querySelector( '.amk-fmodal__msg' ).textContent = data.message || '';
		var c = m.querySelector( '[data-amk-fmodal-contact]' );
		if ( c && data.contact ) {
			c.setAttribute( 'href', data.contact );
		}
		openFeature( m );
		return true;
	}
	window.AMKShowFeature = showFeature;
	function featureFor( el ) {
		var off = FEAT ? FEAT.off : {};
		var own = el.closest( '[data-amk-feature]' );
		if ( own && off[ own.getAttribute( 'data-amk-feature' ) ] ) {
			return own.getAttribute( 'data-amk-feature' );
		}
		var href = el.tagName === 'A' ? el.getAttribute( 'href' ) || '' : '';
		if ( href ) {
			if ( off.paid_courses && /[?&]amk_join=/.test( href ) ) {
				return 'paid_courses';
			}
			if ( off.free_downloads && /[?&]amk_free_download=/.test( href ) ) {
				return 'free_downloads';
			}
			if ( off.private_folders && /[?&]amk_file=/.test( href ) ) {
				return 'private_folders';
			}
			if ( off.dashboard && FEAT.dashboard && href.replace( /[?#].*$/, '' ).replace( /\/$/, '' ) === FEAT.dashboard.replace( /\/$/, '' ) ) {
				return 'dashboard';
			}
		}
		var pid = el.getAttribute( 'data-product_id' ) || ( /[?&]add-to-cart=(\d+)/.exec( href ) || [] )[ 1 ];
		if ( ! pid && el.name === 'add-to-cart' ) {
			pid = el.value;
		}
		if ( pid && FEAT.products && FEAT.products[ pid ] ) {
			return FEAT.products[ pid ];
		}
		return '';
	}
	function formFeature( form ) {
		var off = FEAT ? FEAT.off : {};
		var own = form.getAttribute( 'data-amk-feature' );
		if ( own && off[ own ] ) {
			return own;
		}
		var kind = form.getAttribute( 'data-amk-form' );
		var map = { enquiry: 'contact', newsletter: 'newsletter', review: 'review' };
		if ( kind && map[ kind ] && off[ map[ kind ] ] ) {
			return map[ kind ];
		}
		var action = form.querySelector( 'input[name="action"]' );
		if ( action && action.value === 'amk_register' && off.signup ) {
			return 'signup';
		}
		if ( form.hasAttribute( 'data-amk-upload' ) && off.private_folders ) {
			return 'private_folders';
		}
		var add = form.querySelector( '[name="add-to-cart"]' );
		if ( add && FEAT.products && FEAT.products[ add.value ] ) {
			return FEAT.products[ add.value ];
		}
		return '';
	}
	function initFeatures() {
		var m = featureModal();
		if ( m && ! once( m, 'Feature' ) ) {
			return;
		}
		if ( m ) {
			qsa( m, '[data-amk-fmodal-close]' ).forEach( function ( a ) {
				a.addEventListener( 'click', closeFeature );
			} );
			if ( ! m.hidden ) {
				openFeature( m );
			}
		}
		if ( ! FEAT ) {
			return;
		}
		doc.addEventListener( 'click', function ( e ) {
			var el = e.target.closest && e.target.closest( 'a, button, input[type="submit"]' );
			if ( ! el || ( m && m.contains( el ) ) ) {
				return;
			}
			var f = featureFor( el );
			if ( f && showFeature( f ) ) {
				e.preventDefault();
				e.stopImmediatePropagation();
			}
		}, true );
		doc.addEventListener( 'submit', function ( e ) {
			var f = formFeature( e.target );
			if ( f && showFeature( f ) ) {
				e.preventDefault();
				e.stopImmediatePropagation();
				var status = e.target.querySelector( '.amk-form__status' );
				if ( status ) {
					setStatus( status, FEAT.off[ f ].message, false );
				}
			}
		}, true );
		doc.addEventListener( 'change', function ( e ) {
			var form = e.target.closest && e.target.closest( 'form[data-amk-upload]' );
			if ( form && FEAT.off.private_folders && e.target.matches( '[data-amk-file]' ) ) {
				e.stopImmediatePropagation();
				e.target.value = '';
				showFeature( 'private_folders' );
			}
		}, true );
	}
	function failMessage( err ) {
		return ( typeof navigator !== 'undefined' && navigator.onLine === false ) ? t( 'offline', 'You seem to be offline.' ) : t( 'error', 'Sorry, something went wrong. Please try again.' );
	}
	function setStatus( el, msg, ok ) {
		if ( ! el ) {
			return;
		}
		el.textContent = msg || '';
		el.classList.toggle( 'is-ok', !! ok && !! msg );
		el.classList.toggle( 'is-error', ! ok && !! msg );
	}
	function busy( btn, on, label ) {
		if ( ! btn ) {
			return;
		}
		if ( on ) {
			btn.dataset.amkLabel = btn.innerHTML;
			btn.disabled = true;
			btn.setAttribute( 'aria-busy', 'true' );
			if ( label ) {
				btn.textContent = label;
			}
		} else {
			btn.disabled = false;
			btn.removeAttribute( 'aria-busy' );
			if ( btn.dataset.amkLabel ) {
				btn.innerHTML = btn.dataset.amkLabel;
			}
		}
	}

	/* ------------------------------------------------------------------
	 * Header (mobile menu)
	 * ---------------------------------------------------------------- */
	function initHeader( root ) {
		qsa( root, '[data-amk-header]' ).forEach( function ( wrap ) {
			if ( ! once( wrap, 'Header' ) ) {
				return;
			}
			var btn = wrap.querySelector( '.amk-header__toggle' );
			if ( ! btn ) {
				return;
			}
			function set( open ) {
				wrap.classList.toggle( 'is-open', open );
				btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				doc.documentElement.classList.toggle( 'amk-menu-open', open );
			}
			btn.addEventListener( 'click', function () {
				set( btn.getAttribute( 'aria-expanded' ) !== 'true' );
			} );
			wrap.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' && wrap.classList.contains( 'is-open' ) ) {
					set( false );
					btn.focus();
				}
			} );
			qsa( wrap, '.amk-header__panel a' ).forEach( function ( a ) {
				a.addEventListener( 'click', function () {
					set( false );
				} );
			} );
			window.addEventListener( 'resize', function () {
				if ( window.innerWidth > 1024 && wrap.classList.contains( 'is-open' ) ) {
					set( false );
				}
			} );
		} );
	}

	/* ------------------------------------------------------------------
	 * Accordion
	 * ---------------------------------------------------------------- */
	function initAccordion( root ) {
		qsa( root, '[data-amk-accordion]' ).forEach( function ( acc ) {
			if ( ! once( acc, 'Acc' ) ) {
				return;
			}
			acc.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest( '.amk-acc__btn' );
				if ( ! btn || ! acc.contains( btn ) ) {
					return;
				}
				var item = btn.closest( '.amk-acc__item' );
				var panel = doc.getElementById( btn.getAttribute( 'aria-controls' ) );
				var open = btn.getAttribute( 'aria-expanded' ) !== 'true';
				btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				if ( item ) {
					item.classList.toggle( 'is-open', open );
				}
				if ( panel ) {
					panel.hidden = ! open;
				}
			} );
		} );
	}

	/* ------------------------------------------------------------------
	 * Tabs (help tabs, lesson tabs)
	 * ---------------------------------------------------------------- */
	function initTabs( root ) {
		qsa( root, '[data-amk-tabs]' ).forEach( function ( box ) {
			if ( ! once( box, 'Tabs' ) ) {
				return;
			}
			var tabs = qsa( box, '[role="tab"]' ).filter( function ( tab ) {
				return tab.closest( '[data-amk-tabs]' ) === box;
			} );
			function activate( tab, focus ) {
				tabs.forEach( function ( other ) {
					var on = other === tab;
					other.classList.toggle( 'is-active', on );
					other.setAttribute( 'aria-selected', on ? 'true' : 'false' );
					other.setAttribute( 'tabindex', on ? '0' : '-1' );
					var panel = doc.getElementById( other.getAttribute( 'aria-controls' ) );
					if ( panel ) {
						panel.hidden = ! on;
					}
				} );
				if ( focus ) {
					tab.focus();
				}
				if ( tab.tagName === 'A' && window.history && history.replaceState ) {
					try {
						var u = new URL( tab.href, window.location.href );
						history.replaceState( null, '', u.pathname + u.search + window.location.hash );
					} catch ( err ) {}
				}
			}
			tabs.forEach( function ( tab, i ) {
				tab.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					activate( tab, false );
				} );
				tab.addEventListener( 'keydown', function ( e ) {
					var n = null;
					if ( e.key === 'ArrowRight' || e.key === 'ArrowDown' ) {
						n = tabs[ ( i + 1 ) % tabs.length ];
					} else if ( e.key === 'ArrowLeft' || e.key === 'ArrowUp' ) {
						n = tabs[ ( i - 1 + tabs.length ) % tabs.length ];
					} else if ( e.key === 'Home' ) {
						n = tabs[ 0 ];
					} else if ( e.key === 'End' ) {
						n = tabs[ tabs.length - 1 ];
					}
					if ( n ) {
						e.preventDefault();
						activate( n, true );
					}
				} );
				tab.setAttribute( 'tabindex', tab.classList.contains( 'is-active' ) ? '0' : '-1' );
			} );
			// Jump to the terms tab from a #terms link.
			if ( window.location.hash === '#terms' ) {
				var termTab = tabs.filter( function ( x ) {
					return /terms/.test( x.id );
				} )[ 0 ];
				if ( termTab ) {
					activate( termTab, false );
				}
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Course library filter
	 * ---------------------------------------------------------------- */
	function initCourseFilter( root ) {
		qsa( root, '[data-amk-filter]' ).forEach( function ( lib ) {
			if ( ! once( lib, 'Filter' ) ) {
				return;
			}
			var count = lib.querySelector( '[data-amk-count]' );
			qsa( lib, '[data-filter]' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					var f = btn.getAttribute( 'data-filter' );
					var shown = 0;
					qsa( lib, '[data-filter]' ).forEach( function ( b ) {
						b.classList.toggle( 'is-active', b === btn );
						b.setAttribute( 'aria-pressed', b === btn ? 'true' : 'false' );
					} );
					qsa( lib, '[data-kind]' ).forEach( function ( card ) {
						var on = f === 'all' || card.getAttribute( 'data-kind' ) === f;
						card.hidden = ! on;
						if ( on ) {
							shown++;
						}
					} );
					if ( count ) {
						count.textContent = fmt( shown === 1 ? count.getAttribute( 'data-one' ) : count.getAttribute( 'data-many' ), shown );
					}
				} );
			} );
		} );
	}

	/* ------------------------------------------------------------------
	 * Resources shop (filters, search, show more)
	 * ---------------------------------------------------------------- */
	function initResources( root ) {
		qsa( root, '[data-amk-resources]' ).forEach( function ( box ) {
			if ( ! once( box, 'Res' ) || box.getAttribute( 'data-ajax' ) === '0' ) {
				return;
			}
			var grid = box.querySelector( '[data-amk-grid]' );
			var count = box.querySelector( '[data-amk-count]' );
			var state = {
				type: box.getAttribute( 'data-type' ) || 'all',
				subject: box.getAttribute( 'data-subject' ) || 'all',
				s: box.getAttribute( 'data-s' ) || '',
				page: parseInt( box.getAttribute( 'data-page' ) || '1', 10 )
			};
			var full = box.classList.contains( 'amk-res--full' );

			function syncUrl() {
				if ( ! full || ! window.history || ! history.replaceState ) {
					return;
				}
				var u = new URL( window.location.href );
				[ [ 'rtype', state.type, 'all' ], [ 'rsubj', state.subject, 'all' ], [ 'rs', state.s, '' ] ].forEach( function ( p ) {
					if ( p[ 1 ] && p[ 1 ] !== p[ 2 ] ) {
						u.searchParams.set( p[ 0 ], p[ 1 ] );
					} else {
						u.searchParams.delete( p[ 0 ] );
					}
				} );
				u.searchParams.delete( 'rpage' );
				history.replaceState( null, '', u.pathname + u.search + u.hash );
			}
			function moreBtn() {
				return box.querySelector( '[data-amk-more]' );
			}
			function load( append ) {
				box.setAttribute( 'aria-busy', 'true' );
				var more = moreBtn();
				if ( more && append ) {
					busy( more, true, t( 'loading', 'Loading…' ) );
				}
				return request( 'GET', {
					action: 'amk_resources',
					type: state.type,
					subject: state.subject,
					s: state.s,
					page: state.page,
					per_page: box.getAttribute( 'data-per' ) || 8,
					cta: box.getAttribute( 'data-cta' ) || ''
				} ).then( function ( res ) {
					box.removeAttribute( 'aria-busy' );
					if ( ! res || ! res.success ) {
						return;
					}
					var d = res.data;
					if ( append ) {
						grid.insertAdjacentHTML( 'beforeend', d.html );
					} else {
						grid.innerHTML = d.html || '<p class="amk-empty">' + ( box.getAttribute( 'data-empty' ) || '' ) + '</p>';
					}
					if ( count ) {
						count.textContent = d.label;
					}
					more = moreBtn();
					if ( more ) {
						busy( more, false );
						more.hidden = d.page >= d.pages;
						var u = new URL( more.href, window.location.href );
						u.searchParams.set( 'rpage', d.page + 1 );
						more.href = u.toString();
					}
					syncUrl();
				} ).catch( function () {
					box.removeAttribute( 'aria-busy' );
					if ( more ) {
						busy( more, false );
					}
				} );
			}
			qsa( box, '.amk-seg [data-type]' ).forEach( function ( a ) {
				a.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					state.type = a.getAttribute( 'data-type' );
					state.page = 1;
					qsa( box, '.amk-seg [data-type]' ).forEach( function ( b ) {
						b.classList.toggle( 'is-active', b === a );
						b.setAttribute( 'aria-pressed', b === a ? 'true' : 'false' );
					} );
					load( false );
				} );
			} );
			qsa( box, '.amk-chipgroup [data-subject]' ).forEach( function ( a ) {
				a.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					state.subject = a.getAttribute( 'data-subject' );
					state.page = 1;
					qsa( box, '.amk-chipgroup [data-subject]' ).forEach( function ( b ) {
						b.classList.toggle( 'is-active', b === a );
						b.setAttribute( 'aria-pressed', b === a ? 'true' : 'false' );
					} );
					load( false );
				} );
			} );
			box.addEventListener( 'click', function ( e ) {
				var more = e.target.closest( '[data-amk-more]' );
				if ( ! more ) {
					return;
				}
				e.preventDefault();
				state.page += 1;
				load( true );
			} );
			// Hero search box on the same page.
			if ( full ) {
				qsa( doc, '[data-amk-search]' ).forEach( function ( form ) {
					if ( ! once( form, 'Search' ) ) {
						return;
					}
					form.addEventListener( 'submit', function ( e ) {
						var input = form.querySelector( 'input[type="search"]' );
						e.preventDefault();
						state.s = input ? input.value.trim() : '';
						state.page = 1;
						load( false ).then( function () {
							box.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'start' } );
						} );
					} );
				} );
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Enquiry / newsletter / review forms
	 * ---------------------------------------------------------------- */
	function clearErrors( form ) {
		qsa( form, '[data-amk-error]' ).forEach( function ( el ) {
			el.textContent = '';
		} );
		qsa( form, '[aria-invalid="true"]' ).forEach( function ( el ) {
			el.removeAttribute( 'aria-invalid' );
		} );
	}
	function showErrors( form, errors ) {
		var first = null;
		Object.keys( errors || {} ).forEach( function ( name ) {
			var box = form.querySelector( '[data-amk-error="' + name + '"]' );
			var input = form.querySelector( '[name="' + name + '"]' );
			if ( box ) {
				box.textContent = errors[ name ];
			}
			if ( input ) {
				input.setAttribute( 'aria-invalid', 'true' );
				first = first || input;
			}
		} );
		if ( first ) {
			first.focus();
		}
	}
	function validate( form ) {
		var errors = {};
		qsa( form, '[required]' ).forEach( function ( el ) {
			if ( el.closest( '[hidden]' ) || el.disabled ) {
				return;
			}
			var empty = el.type === 'checkbox' ? ! el.checked : ! String( el.value ).trim();
			if ( empty ) {
				errors[ el.name ] = t( 'required', 'Please fill in this field.' );
			} else if ( el.type === 'email' && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( el.value.trim() ) ) {
				errors[ el.name ] = t( 'email', 'Please enter a valid email address.' );
			}
		} );
		return errors;
	}
	function refreshToken( form ) {
		var input = form.querySelector( '[data-amk-token]' );
		if ( ! input ) {
			return Promise.resolve( false );
		}
		return request( 'GET', { action: 'amk_token', form: input.getAttribute( 'data-amk-token' ) } ).then( function ( r ) {
			if ( r && r.success && r.data && r.data.token ) {
				input.value = r.data.token;
				return true;
			}
			return false;
		} );
	}
	function initForms( root ) {
		qsa( root, 'form[data-amk-form]' ).forEach( function ( form ) {
			if ( ! once( form, 'Form' ) ) {
				return;
			}
			var status = form.querySelector( '.amk-form__status' );
			var btn = form.querySelector( '[data-amk-submit]' );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				clearErrors( form );
				var errors = validate( form );
				if ( Object.keys( errors ).length ) {
					showErrors( form, errors );
					return;
				}
				busy( btn, true, t( 'sending', 'Sending…' ) );
				setStatus( status, '', true );
				var retried = false;
				function send() {
					var fd = new FormData( form );
					fd.set( 'amk_ajax', '1' );
					return request( 'POST', null, fd ).then( function ( res ) {
						var d = ( res && res.data ) || {};
						if ( ! res.success && d.code === 'token' && ! retried ) {
							retried = true;
							return refreshToken( form ).then( function ( ok ) {
								return ok ? send() : res;
							} );
						}
						return res;
					} );
				}
				send().then( function ( res ) {
					var d = ( res && res.data ) || {};
					busy( btn, false );
					if ( res && res.success ) {
						setStatus( status, d.message, true );
						form.reset();
						form.classList.add( 'is-sent' );
						refreshToken( form );
					} else {
						setStatus( status, d.message || t( 'error', 'Sorry, something went wrong.' ), false );
						showErrors( form, d.errors );
					}
					if ( status ) {
						status.focus && status.setAttribute( 'tabindex', '-1' );
					}
				} ).catch( function ( err ) {
					busy( btn, false );
					setStatus( status, failMessage( err ), false );
				} );
			} );
		} );
		// "Pick a time" / topic links on the same page choose the topic in the form.
		qsa( root, '[data-amk-topic]' ).forEach( function ( link ) {
			if ( ! once( link, 'Topic' ) ) {
				return;
			}
			link.addEventListener( 'click', function ( e ) {
				var select = doc.querySelector( 'form[data-amk-form="enquiry"] select[name="topic"]' );
				if ( ! select ) {
					return;
				}
				var val = link.getAttribute( 'data-amk-topic' );
				if ( ! select.querySelector( 'option[value="' + val + '"]' ) ) {
					return;
				}
				e.preventDefault();
				select.value = val;
				var form = select.closest( 'form' );
				form.scrollIntoView( { behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'start' } );
				var first = form.querySelector( 'input[name="name"]' );
				if ( first ) {
					setTimeout( function () {
						first.focus( { preventScroll: true } );
					}, 300 );
				}
			} );
		} );
	}

	/* ------------------------------------------------------------------
	 * Log in / sign up
	 * ---------------------------------------------------------------- */
	function initAuth( root ) {
		qsa( root, '[data-amk-auth]' ).forEach( function ( card ) {
			if ( ! once( card, 'Auth' ) ) {
				return;
			}
			var tabs = qsa( card, '[data-auth-tab]' );
			function show( which, focus ) {
				tabs.forEach( function ( tab ) {
					var on = tab.getAttribute( 'data-auth-tab' ) === which;
					tab.classList.toggle( 'is-active', on );
					tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				} );
				qsa( card, '[data-amk-auth-form]' ).forEach( function ( f ) {
					f.hidden = f.getAttribute( 'data-amk-auth-form' ) !== which;
				} );
				qsa( card, '[data-auth-head]' ).forEach( function ( h ) {
					h.hidden = h.getAttribute( 'data-auth-head' ) !== which;
				} );
				card.setAttribute( 'data-tab', which );
				if ( focus ) {
					var input = card.querySelector( '[data-amk-auth-form="' + which + '"] input:not([type="hidden"])' );
					if ( input ) {
						input.focus();
					}
				}
			}
			tabs.forEach( function ( tab ) {
				tab.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					show( tab.getAttribute( 'data-auth-tab' ), true );
					if ( window.history && history.replaceState ) {
						var u = new URL( window.location.href );
						u.searchParams.set( 'tab', tab.getAttribute( 'data-auth-tab' ) );
						history.replaceState( null, '', u.pathname + u.search + '#amk-auth' );
					}
				} );
			} );

			// Student-only fields (year group, parent email, consent).
			var type = card.querySelector( '[data-amk-account-type]' );
			var only = card.querySelector( '[data-amk-student-only]' );
			function syncType() {
				if ( ! type || ! only ) {
					return;
				}
				var student = type.value !== 'parent';
				only.hidden = ! student;
				qsa( only, 'input, select' ).forEach( function ( el ) {
					if ( el.hasAttribute( 'data-req' ) || el.required ) {
						el.setAttribute( 'data-req', '1' );
						el.required = student;
					}
				} );
			}
			if ( type ) {
				type.addEventListener( 'change', syncType );
				syncType();
			}

			function refreshNonces() {
				return request( 'GET', { action: 'amk_auth_nonce' } ).then( function ( r ) {
					if ( ! r || ! r.success ) {
						return false;
					}
					qsa( card, '[data-amk-nonce]' ).forEach( function ( input ) {
						input.value = input.getAttribute( 'data-amk-nonce' ) === 'amk_login' ? r.data.login : r.data.register;
					} );
					return true;
				} );
			}

			qsa( card, 'form[data-amk-auth-form]' ).forEach( function ( form ) {
				var status = form.querySelector( '.amk-form__status' );
				var btn = form.querySelector( '[data-amk-submit]' );
				form.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					clearErrors( form );
					var errors = validate( form );
					if ( Object.keys( errors ).length ) {
						showErrors( form, errors );
						return;
					}
					busy( btn, true, t( 'loading', 'Loading…' ) );
					var retried = false;
					function send() {
						return request( 'POST', null, new FormData( form ) ).then( function ( res ) {
							var d = ( res && res.data ) || {};
							if ( ! res.success && d.code === 'nonce' && ! retried ) {
								retried = true;
								return refreshNonces().then( function ( ok ) {
									return ok ? send() : res;
								} );
							}
							return res;
						} );
					}
					send().then( function ( res ) {
						var d = ( res && res.data ) || {};
						if ( res && res.success ) {
							setStatus( status, d.message || '', true );
							window.location.href = d.redirect || window.location.href;
							return;
						}
						busy( btn, false );
						setStatus( status, d.message || t( 'error', 'Sorry, something went wrong.' ), false );
						showErrors( form, d.errors );
					} ).catch( function ( err ) {
						busy( btn, false );
						setStatus( status, failMessage( err ), false );
					} );
				} );
			} );
		} );
	}

	/* ------------------------------------------------------------------
	 * Lesson: mark complete + notes
	 * ---------------------------------------------------------------- */
	/* ------------------------------------------------------------------
	 * Mobile: fold the "Course lessons" list and scroll the dashboard tab
	 * bar to the current tab.
	 * ---------------------------------------------------------------- */
	function initMobile( root ) {
		var wide = window.matchMedia ? window.matchMedia( '(min-width: 1024px)' ) : null;
		qsa( root, 'details[data-amk-fold]' ).forEach( function ( d ) {
			if ( ! once( d, 'Fold' ) ) {
				return;
			}
			// Closed on phones and tablets, always open beside the video on wide screens.
			if ( wide && ! wide.matches ) {
				d.open = false;
			}
			d.querySelector( 'summary' ).addEventListener( 'click', function ( e ) {
				if ( wide && wide.matches ) {
					e.preventDefault();
				}
			} );
			if ( wide && wide.addEventListener ) {
				wide.addEventListener( 'change', function ( m ) {
					if ( m.matches ) {
						d.open = true;
					}
				} );
			}
		} );
		qsa( root, '.amk-dash__nav' ).forEach( function ( nav ) {
			var cur = nav.querySelector( '.is-active' );
			if ( cur && nav.scrollWidth > nav.clientWidth ) {
				nav.scrollLeft += cur.getBoundingClientRect().left - nav.getBoundingClientRect().left - ( nav.clientWidth - cur.offsetWidth ) / 2;
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Lesson player
	 * Google Drive builds its player at the size its frame has when it loads. So the Drive frame gets its
	 * address only once the box has a real width (not while a stylesheet, tab or accordion still hides or
	 * squeezes it), and loads again once, after a pause, if the width later changes a lot. Drive also never
	 * makes its player shorter than 300 px: in a shorter box (phones) the bottom of the video would be cut
	 * off, so the frame is built at a 16:9 size that is 300 px tall and scaled down to fit the box exactly.
	 * ---------------------------------------------------------------- */
	var DRIVE_MIN_H = 300;
	var RELOAD_PX = 80;
	var RELOAD_WAIT = 400;

	// minH: the shortest frame Drive gets (default 300 px; the theatre asks for more, see below).
	function fitDrive( box, frame, minH ) {
		var r = box.getBoundingClientRect();
		var w = r.width;
		var h = r.height || ( w * 9 ) / 16;
		var st = frame.style;
		minH = minH || DRIVE_MIN_H;
		if ( w > 0 && h > 0 && h < minH ) {
			var k = minH / h;
			st.setProperty( 'width', ( w * k ) + 'px', 'important' );
			st.setProperty( 'height', minH + 'px', 'important' );
			st.setProperty( 'max-width', 'none', 'important' );
			st.setProperty( 'max-height', 'none', 'important' );
			st.setProperty( 'right', 'auto', 'important' );
			st.setProperty( 'bottom', 'auto', 'important' );
			st.setProperty( 'transform-origin', '0 0', 'important' );
			st.setProperty( 'transform', 'scale(' + ( 1 / k ) + ')', 'important' );
			box.setAttribute( 'data-amk-fit', String( Math.round( k * 1000 ) / 1000 ) );
		} else if ( box.hasAttribute( 'data-amk-fit' ) ) {
			[ 'max-width', 'max-height', 'right', 'bottom', 'transform-origin', 'transform' ].forEach( function ( prop ) {
				st.removeProperty( prop );
			} );
			st.setProperty( 'width', '100%' );
			st.setProperty( 'height', '100%' );
			st.setProperty( 'right', '0' );
			st.setProperty( 'bottom', '0' );
			box.removeAttribute( 'data-amk-fit' );
		}
	}

	function initPlayer( root ) {
		qsa( root, '[data-amk-player]' ).forEach( function ( box ) {
			var frame = box.querySelector( 'iframe[data-amk-frame]' );
			var url = frame ? frame.getAttribute( 'data-src' ) : '';
			if ( ! url || ! once( box, 'Player' ) ) {
				return;
			}
			var loadedAt = 0;
			var last = -1;
			var engaged = false;
			var timer = 0;
			var queued = false;
			var reloads = 0;

			function width() {
				return Math.round( box.getBoundingClientRect().width );
			}
			function fullscreen() {
				return !! ( doc.fullscreenElement || doc.webkitFullscreenElement );
			}
			function load( w ) {
				fitDrive( box, frame );
				frame.setAttribute( 'src', url );
				loadedAt = w;
				box.setAttribute( 'data-amk-loaded', String( w ) );
			}
			function reload() {
				var w = width();
				if ( w > 0 && Math.abs( w - loadedAt ) > RELOAD_PX && ! engaged && ! fullscreen() ) {
					reloads++;
					box.setAttribute( 'data-amk-reloads', String( reloads ) );
					load( w );
				}
			}
			function check() {
				queued = false;
				var w = width();
				if ( ! loadedAt ) {
					// Load only when the width is above 0 and the same on two frames in a row.
					if ( w > 0 && w === last ) {
						load( w );
						return;
					}
					last = w;
					if ( w > 0 ) {
						queue();
					}
					return;
				}
				if ( w > 0 ) {
					fitDrive( box, frame );
				}
				if ( w > 0 && Math.abs( w - loadedAt ) > RELOAD_PX ) {
					clearTimeout( timer );
					timer = setTimeout( reload, RELOAD_WAIT );
				}
			}
			function queue() {
				if ( ! queued ) {
					queued = true;
					( window.requestAnimationFrame || function ( fn ) {
						return setTimeout( fn, 16 );
					} )( check );
				}
			}

			// Once someone has clicked into the player, never reload it: that would stop their video.
			window.addEventListener( 'blur', function () {
				setTimeout( function () {
					if ( doc.activeElement === frame ) {
						engaged = true;
					}
				}, 0 );
			} );
			if ( 'ResizeObserver' in window ) {
				new window.ResizeObserver( queue ).observe( box );
			} else {
				var poll = setInterval( function () {
					if ( loadedAt ) {
						clearInterval( poll );
					}
					queue();
				}, 250 );
			}
			window.addEventListener( 'resize', queue );
			window.addEventListener( 'orientationchange', queue );
			window.addEventListener( 'load', queue );
			queue();
		} );
	}

	/* ------------------------------------------------------------------
	 * Mobile theatre for Google Drive (1.0.8). On phones and tablets the Drive frame is not put on the page:
	 * a poster with a play button is shown instead. A tap opens a black layer over the whole screen, and the
	 * Drive frame is created only once that layer has its final size, so Drive builds its player at full
	 * size. Closing (✕, Back, Esc) removes the frame, which stops the video. Computers keep the Drive player
	 * on the page.
	 *
	 * Layout (1.0.9). Drive picks its phone controls from the shape of its own frame:
	 *   - a portrait frame gets the phone layout (big play button, ±10 s, time, then volume / CC / speed /
	 *     settings), which fits in any portrait frame from 420 px tall;
	 *   - a landscape frame up to 480 px tall gets the landscape layout (seek bar at the top, play row at the
	 *     bottom), which needs 420 px: in a shorter frame Drive's play row is cut off at the bottom.
	 * So in portrait the frame fills the screen below a 64 px top bar (✕, title, rotate hint), and in
	 * landscape it fills the screen right of a 64 px strip for ✕ (so ✕ never covers Drive's seek bar), built
	 * at least 420 px tall and scaled down to fit when the screen is shorter.
	 * ---------------------------------------------------------------- */
	// Phones and tablets only: BOTH a screen up to 1024 px wide AND a touch screen as the main pointer.
	// Computers, touch-screen laptops (their main pointer is the trackpad or mouse) and narrow desktop
	// windows keep the Drive player on the page.
	var THEATRE_MQ = '(max-width: 1024px) and (pointer: coarse)';
	var THEATRE_WAIT = 300;
	var THEATRE_TURN = 1500; // A full screen exit this soon after the phone was turned is the phone's doing, not Back.
	var THEATRE_BAR = 64; // Portrait: the top bar for ✕, the title and the rotate hint.
	var THEATRE_SIDE = 64; // Landscape: the strip on the left for ✕.
	var THEATRE_MIN_H = 420; // Drive's landscape controls need a frame at least this tall.
	// Landscape (1.0.11): Drive chooses its controls from its frame's height. Up to 480 px on a touch screen it
	// uses its phone-landscape layout (seek bar at the top, play button in the middle of the bottom, the other
	// buttons floating on the right, the whole video dimmed). From 481 px it uses its normal layout: one row
	// of buttons at the bottom with the seek bar just above it, and only the bottom strip shaded. So the
	// landscape frame is built at least 484 px tall and scaled down to the screen.
	var THEATRE_LAND_H = 484;

	function theatreWanted() {
		return !! ( window.matchMedia && window.matchMedia( THEATRE_MQ ).matches );
	}

	function reducedMotion() {
		return !! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
	}

	function initTheatre( root ) {
		qsa( root, '[data-amk-player]' ).forEach( function ( box ) {
			var poster = box.querySelector( '[data-amk-theatre]' );
			if ( ! poster ) {
				return;
			}
			var frame = box.querySelector( 'iframe[data-amk-frame]' );
			var url = frame ? frame.getAttribute( 'data-src' ) : '';
			if ( ! url || ! theatreWanted() ) {
				// Computers: the Drive player on the page, as before.
				poster.parentNode.removeChild( poster );
				return;
			}
			if ( ! once( box, 'Theatre' ) ) {
				return;
			}
			var title = poster.getAttribute( 'data-amk-title' ) || box.getAttribute( 'data-amk-title' ) || '';
			var attrs = {};
			[ 'class', 'title', 'allow', 'allowfullscreen', 'referrerpolicy' ].forEach( function ( a ) {
				if ( frame.hasAttribute( a ) ) {
					attrs[ a ] = frame.getAttribute( a );
				}
			} );
			// No Drive frame (and no pop-out cover) on the page: the poster takes their place.
			qsa( box, 'iframe[data-amk-frame], .amk-player__shield' ).forEach( function ( el ) {
				el.parentNode.removeChild( el );
			} );
			box.classList.add( 'amk-player--theatre' );
			box.setAttribute( 'data-amk-theatre-ready', '1' );
			poster.hidden = false;

			// The poster picture: Drive's thumbnail, else the course picture, else AMK navy.
			var img = poster.querySelector( 'img[data-amk-src]' );
			if ( img ) {
				var alt = img.getAttribute( 'data-amk-alt-src' );
				img.addEventListener( 'error', function () {
					if ( alt && img.getAttribute( 'src' ) !== alt ) {
						img.setAttribute( 'src', alt );
					} else {
						img.style.visibility = 'hidden';
					}
				} );
				img.referrerPolicy = 'no-referrer';
				img.setAttribute( 'src', img.getAttribute( 'data-amk-src' ) || alt || '' );
			}

			var layer = null;
			var stage = null;
			var holder = null;
			var iframe = null;
			var hint = null;
			var label = null;
			var opened = false;
			var savedY = 0;
			var savedStyle = '';
			var savedRestore = null;
			var inerted = [];
			var ignorePop = false;
			var builtFor = '';
			var resizeTimer = 0;
			var hintTimer = 0;
			var fsWas = null;
			var reloads = 0;
			var lastTurn = 0;
			var lastShape = '';
			var fsBtn = null;
			var fsReady = false;

			function isIphone() {
				return /iPhone|iPod/.test( navigator.userAgent );
			}
			function fsElement() {
				return doc.fullscreenElement || doc.webkitFullscreenElement || null;
			}
			function size() {
				var r = stage.getBoundingClientRect();
				return { w: Math.floor( r.width ), h: Math.floor( r.height ) };
			}
			// Portrait: the whole safe area below the top bar. Landscape: the whole safe area right of the ✕ strip.
			function layout() {
				var s = size();
				var portrait = s.h > s.w;
				var top = portrait ? Math.min( THEATRE_BAR, Math.round( s.h / 4 ) ) : 0;
				var left = portrait ? 0 : Math.min( THEATRE_SIDE, Math.round( s.w / 4 ) );
				var w = Math.max( s.w - left, 0 );
				var h = Math.max( s.h - top, 0 );
				holder.style.width = w + 'px';
				holder.style.height = h + 'px';
				holder.style.left = left + 'px';
				holder.style.top = top + 'px';
				layer.classList.toggle( 'is-portrait', portrait );
				layer.classList.toggle( 'is-landscape', ! portrait );
				var shape = portrait ? 'p' : 'l';
				if ( lastShape && shape !== lastShape ) {
					lastTurn = Date.now();
					layer.setAttribute( 'data-amk-turns', String( ( parseInt( layer.getAttribute( 'data-amk-turns' ) || '0', 10 ) || 0 ) + 1 ) );
				}
				lastShape = shape;
				updateFs();
				if ( iframe ) {
					fitDrive( holder, iframe, portrait ? THEATRE_MIN_H : THEATRE_LAND_H );
					layer.setAttribute( 'data-amk-size', w + 'x' + h );
				}
				return w + 'x' + h;
			}
			function build() {
				if ( ! opened ) {
					return;
				}
				var key = layout();
				if ( iframe ) {
					iframe.parentNode.removeChild( iframe );
					reloads++;
					layer.setAttribute( 'data-amk-reloads', String( reloads ) );
				}
				iframe = doc.createElement( 'iframe' );
				// 1.1.1: where the layer itself is in full screen (Android), Drive's frame gets no full-screen
				// permission, so Drive leaves out its own Full screen button. That button put the frame alone in
				// full screen at the screen's height (about 360 px in landscape), where Drive falls back to its
				// cramped phone-landscape layout (seek bar at the top, the video dimmed, buttons scattered), and
				// the 484 px frame (THEATRE_LAND_H) cannot apply to an element in full screen. The layer already
				// fills the screen, and its own Full screen button brings full screen back when needed. iPhone
				// (no full screen for the layer) keeps Drive's button as before.
				var noDriveFs = canFs();
				Object.keys( attrs ).forEach( function ( a ) {
					var v = attrs[ a ];
					if ( noDriveFs && 'allowfullscreen' === a ) {
						return;
					}
					if ( noDriveFs && 'allow' === a ) {
						v = v.split( ';' ).map( function ( s ) {
							return s.trim();
						} ).filter( function ( s ) {
							return s && ! /^fullscreen\b/i.test( s );
						} ).join( '; ' );
					}
					iframe.setAttribute( a, v );
				} );
				iframe.setAttribute( 'data-amk-theatre-frame', '' );
				iframe.style.cssText = 'position:absolute;top:0;left:0;right:0;bottom:0;width:100%;height:100%;border:0;margin:0;padding:0;border-radius:0;background:#000';
				holder.appendChild( iframe );
				// Sized (and scaled when the space is shorter than Drive needs) before Drive loads.
				fitDrive( holder, iframe, layer.classList.contains( 'is-landscape' ) ? THEATRE_LAND_H : THEATRE_MIN_H );
				iframe.setAttribute( 'src', url );
				builtFor = key;
				layer.setAttribute( 'data-amk-built', key );
			}
			// Waits until the layer has the same size on two frames in a row (after full screen, if any).
			function whenSettled( fn ) {
				var last = '';
				var tries = 0;
				var raf = window.requestAnimationFrame || function ( f ) {
					return setTimeout( f, 16 );
				};
				function step() {
					if ( ! opened ) {
						return;
					}
					var s = size();
					var k = s.w + 'x' + s.h;
					if ( s.w > 0 && s.h > 0 && k === last ) {
						fn();
						return;
					}
					last = k;
					if ( ++tries > 120 ) {
						fn();
						return;
					}
					raf( step );
				}
				raf( step );
			}
			// Turning the phone (1.0.10): the frame is only resized, never loaded again, so the video keeps
			// playing from where it was. Drive lays its controls out again by itself when its frame changes
			// shape (its phone layouts are CSS media queries on the frame's own size).
			function onResize( e ) {
				if ( ! opened || ! holder ) {
					return;
				}
				if ( e && 'orientationchange' === e.type ) {
					lastTurn = Date.now();
				}
				layout();
				clearTimeout( resizeTimer );
				resizeTimer = setTimeout( function () {
					if ( opened ) {
						layout();
						updateFs();
					}
				}, THEATRE_WAIT );
			}
			// Full screen button: landscape only (portrait stays exactly as in 1.0.9), only where the browser can
			// put the layer in full screen (not iPhone), and only while the layer is not in full screen (it was
			// refused, or the phone left it while turning).
			function canFs() {
				return !! ( layer && ( layer.requestFullscreen || layer.webkitRequestFullscreen ) && ! isIphone() );
			}
			function updateFs() {
				if ( ! fsBtn || ! layer ) {
					return;
				}
				// Not before the first full-screen request has been answered (no flash while it is pending).
				var show = fsReady && canFs() && ! fsElement() && layer.classList.contains( 'is-landscape' );
				fsBtn.hidden = ! show;
			}
			function goFs() {
				var req = layer && ( layer.requestFullscreen || layer.webkitRequestFullscreen );
				if ( ! req ) {
					return null;
				}
				try {
					var p = req.call( layer, { navigationUI: 'hide' } );
					if ( p && p.catch ) {
						p.catch( updateFs );
					}
					return p || true;
				} catch ( err ) {
					updateFs();
					return null;
				}
			}
			function onKey( e ) {
				if ( ! opened ) {
					return;
				}
				if ( 'Escape' === e.key || 'Esc' === e.key ) {
					e.preventDefault();
					close( false );
					return;
				}
				if ( 'Tab' === e.key ) {
					// Focus stays in the layer: ✕ and the video.
					var items = [ layer.querySelector( '.amk-theatre__close' ), fsBtn && ! fsBtn.hidden ? fsBtn : null, iframe ].filter( Boolean );
					var i = items.indexOf( doc.activeElement );
					e.preventDefault();
					items[ ( i + ( e.shiftKey ? items.length - 1 : 1 ) ) % items.length ].focus();
				}
			}
			function onFocus( e ) {
				if ( opened && layer && ! layer.contains( e.target ) ) {
					layer.querySelector( '.amk-theatre__close' ).focus( { preventScroll: true } );
				}
			}
			function onPop() {
				if ( ignorePop ) {
					ignorePop = false;
					return;
				}
				if ( opened ) {
					close( true );
				}
			}
			function onFs() {
				var el = fsElement();
				// Back or Esc on Android leaves the layer's full screen: that closes the video too. Leaving
				// Drive's own full screen (its button inside the video) keeps the layer open. Some phones also
				// leave full screen when they are turned: then the layer stays open (the video keeps playing)
				// and the Full screen button appears.
				if ( opened && ! el && fsWas === layer ) {
					setTimeout( function () {
						if ( ! opened || fsElement() ) {
							return;
						}
						if ( Date.now() - lastTurn < THEATRE_TURN ) {
							updateFs();
							return;
						}
						close( false );
					}, 500 );
				}
				fsWas = el;
				onResize();
				updateFs();
			}
			function onTurn() {
				lastTurn = Date.now();
			}
			function lockPage() {
				savedY = window.pageYOffset || doc.documentElement.scrollTop || 0;
				savedStyle = doc.body.getAttribute( 'style' );
				doc.documentElement.classList.add( 'amk-theatre-open' );
				var st = doc.body.style;
				st.setProperty( 'position', 'fixed', 'important' );
				st.setProperty( 'top', -savedY + 'px', 'important' );
				st.setProperty( 'left', '0', 'important' );
				st.setProperty( 'right', '0', 'important' );
				st.setProperty( 'width', '100%', 'important' );
				st.setProperty( 'overflow', 'hidden', 'important' );
				Array.prototype.slice.call( doc.body.children ).forEach( function ( el ) {
					if ( el !== layer && ! el.hasAttribute( 'inert' ) && 'SCRIPT' !== el.tagName ) {
						el.setAttribute( 'inert', '' );
						el.setAttribute( 'data-amk-inert', '' );
						inerted.push( el );
					}
				} );
			}
			function unlockPage() {
				inerted.forEach( function ( el ) {
					el.removeAttribute( 'inert' );
					el.removeAttribute( 'data-amk-inert' );
				} );
				inerted = [];
				if ( null === savedStyle ) {
					doc.body.removeAttribute( 'style' );
				} else {
					doc.body.setAttribute( 'style', savedStyle );
				}
				doc.documentElement.classList.remove( 'amk-theatre-open' );
				// Back where the student was, with no smooth scrolling and no jump to the top.
				var html = doc.documentElement;
				var behaviour = html.style.scrollBehavior;
				html.style.scrollBehavior = 'auto';
				window.scrollTo( 0, savedY );
				html.style.scrollBehavior = behaviour;
			}
			function open() {
				if ( opened ) {
					return;
				}
				opened = true;
				reloads = 0;
				lastTurn = 0;
				lastShape = '';
				fsReady = false;
				layer = doc.createElement( 'div' );
				layer.className = 'amk-theatre';
				layer.setAttribute( 'role', 'dialog' );
				layer.setAttribute( 'aria-modal', 'true' );
				layer.setAttribute( 'aria-label', String( t( 'thDialog', 'Video: %s' ) ).replace( '%s', title ) );
				// The essentials are also written here, so a theme or optimiser that drops the stylesheet
				// cannot leave the layer half-drawn.
				layer.style.cssText = 'position:fixed;top:0;right:0;bottom:0;left:0;width:100%;height:100vh;height:100dvh;margin:0;padding:0;background:#000;z-index:2147483000;overflow:hidden;overscroll-behavior:contain;touch-action:manipulation';
				stage = doc.createElement( 'div' );
				stage.className = 'amk-theatre__stage';
				stage.style.cssText = 'position:absolute;top:env(safe-area-inset-top,0px);right:env(safe-area-inset-right,0px);bottom:env(safe-area-inset-bottom,0px);left:env(safe-area-inset-left,0px)';
				holder = doc.createElement( 'div' );
				holder.className = 'amk-theatre__video';
				holder.style.cssText = 'position:absolute;overflow:hidden;background:#000;border-radius:0';
				stage.appendChild( holder );
				var btn = doc.createElement( 'button' );
				btn.type = 'button';
				btn.className = 'amk-theatre__close';
				btn.setAttribute( 'aria-label', t( 'thClose', 'Close video' ) );
				btn.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" fill="none"/></svg>';
				btn.addEventListener( 'click', function () {
					close( false );
				} );
				label = doc.createElement( 'p' );
				label.className = 'amk-theatre__title';
				label.textContent = title;
				hint = doc.createElement( 'p' );
				hint.className = 'amk-theatre__hint';
				hint.setAttribute( 'aria-live', 'polite' );
				// Full screen again (Android), for when the phone left full screen or refused it.
				fsBtn = doc.createElement( 'button' );
				fsBtn.type = 'button';
				fsBtn.className = 'amk-theatre__fs';
				fsBtn.hidden = true;
				fsBtn.setAttribute( 'aria-label', t( 'thFull', 'Full screen' ) );
				fsBtn.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>';
				fsBtn.addEventListener( 'click', function () {
					goFs();
				} );
				stage.appendChild( btn );
				stage.appendChild( fsBtn );
				stage.appendChild( label );
				stage.appendChild( hint );
				layer.appendChild( stage );
				if ( 'scrollRestoration' in history ) {
					savedRestore = history.scrollRestoration;
					history.scrollRestoration = 'manual';
				}
				try {
					history.pushState( { amkTheatre: 1 }, '' );
				} catch ( e ) {}
				doc.body.appendChild( layer );
				lockPage();
				window.addEventListener( 'popstate', onPop );
				window.addEventListener( 'resize', onResize );
				window.addEventListener( 'orientationchange', onResize );
				doc.addEventListener( 'keydown', onKey, true );
				doc.addEventListener( 'focusin', onFocus, true );
				doc.addEventListener( 'fullscreenchange', onFs );
				doc.addEventListener( 'webkitfullscreenchange', onFs );
				if ( window.screen && window.screen.orientation && window.screen.orientation.addEventListener ) {
					window.screen.orientation.addEventListener( 'change', onTurn );
				}
				btn.focus( { preventScroll: true } );
				layout();
				// Rotate hint: portrait only, gone after 3 seconds.
				if ( layer.classList.contains( 'is-portrait' ) ) {
					hint.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><rect x="7" y="2.5" width="10" height="19" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M20.5 14.5a8.5 8.5 0 0 1-6 6.3M3.5 9.5a8.5 8.5 0 0 1 6-6.3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
					hint.appendChild( doc.createTextNode( t( 'thRotate', 'Rotate your phone for full screen' ) ) );
				} else {
					hint.hidden = true;
				}
				hintTimer = setTimeout( function () {
					if ( layer ) {
						layer.classList.add( 'is-quiet' );
					}
				}, 3000 );
				// Full screen where the browser can do it for the layer (Android Chrome). Not on iPhone:
				// Safari there has no full screen for page elements, the layer already covers the screen.
				var waitFs = false;
				if ( canFs() ) {
					var p = goFs();
					waitFs = !! p;
					if ( p && p.then ) {
						p.then( settle, settle );
					} else if ( p ) {
						setTimeout( settle, 250 );
					}
				}
				var settled = false;
				function settle() {
					if ( ! settled ) {
						settled = true;
						whenSettled( function () {
							build();
							fsReady = true;
							updateFs();
						} );
					}
				}
				if ( waitFs ) {
					setTimeout( settle, 600 );
				} else {
					settle();
				}
			}
			function close( fromHistory ) {
				if ( ! opened ) {
					return;
				}
				opened = false;
				clearTimeout( resizeTimer );
				clearTimeout( hintTimer );
				window.removeEventListener( 'resize', onResize );
				window.removeEventListener( 'orientationchange', onResize );
				doc.removeEventListener( 'keydown', onKey, true );
				doc.removeEventListener( 'focusin', onFocus, true );
				doc.removeEventListener( 'fullscreenchange', onFs );
				doc.removeEventListener( 'webkitfullscreenchange', onFs );
				if ( window.screen && window.screen.orientation && window.screen.orientation.removeEventListener ) {
					window.screen.orientation.removeEventListener( 'change', onTurn );
				}
				if ( fsElement() ) {
					try {
						var ex = ( doc.exitFullscreen || doc.webkitExitFullscreen ).call( doc );
						if ( ex && ex.catch ) {
							ex.catch( function () {} );
						}
					} catch ( e ) {}
				}
				fsWas = null;
				// Removing the frame stops the video.
				if ( iframe ) {
					try {
						iframe.setAttribute( 'src', 'about:blank' );
					} catch ( e ) {}
					iframe.parentNode.removeChild( iframe );
					iframe = null;
				}
				layer.parentNode.removeChild( layer );
				layer = stage = holder = hint = label = fsBtn = null;
				unlockPage();
				poster.focus( { preventScroll: true } );

				var finished = false;
				function finish() {
					if ( finished ) {
						return;
					}
					finished = true;
					ignorePop = false;
					window.removeEventListener( 'popstate', onPop );
					if ( Math.abs( ( window.pageYOffset || 0 ) - savedY ) > 2 ) {
						window.scrollTo( 0, savedY );
					}
					if ( null !== savedRestore && 'scrollRestoration' in history ) {
						history.scrollRestoration = savedRestore;
					}
					// Then on to "Mark complete" / "Next lesson", when they are not already in view.
					var next = doc.querySelector( '.amk-panel__actions' );
					if ( next && next.scrollIntoView && ! opened ) {
						var r = next.getBoundingClientRect();
						if ( r.top < 0 || r.bottom > ( window.innerHeight || doc.documentElement.clientHeight ) ) {
							next.scrollIntoView( { block: 'nearest', behavior: reducedMotion() ? 'auto' : 'smooth' } );
						}
					}
				}
				if ( fromHistory || ! ( history.state && history.state.amkTheatre ) ) {
					finish();
					return;
				}
				// ✕, Esc: take back the history entry added on opening, without leaving the page.
				ignorePop = true;
				window.addEventListener( 'popstate', function popped() {
					window.removeEventListener( 'popstate', popped );
					setTimeout( finish, 0 );
				} );
				setTimeout( finish, 1000 );
				try {
					history.back();
				} catch ( e ) {
					finish();
				}
			}

			poster.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				open();
			} );
		} );
	}

	/* ------------------------------------------------------------------
	 * AMK player (1.0.7): Google Drive files as an HTML5 video, and YouTube, both in Plyr (bundled, MIT).
	 * If the video reports an error, or does not load / start within 8 seconds, the provider's own
	 * player (kept in a <template>) takes its place, and the reason is sent to AMK → Troubleshooting.
	 * ---------------------------------------------------------------- */
	function playerConfig( box, kind ) {
		var P = window.AMK_PLAYER || {};
		var title = box.getAttribute( 'data-amk-title' ) || '';
		var opts = {
			controls: [ 'play-large', 'play', 'progress', 'current-time', 'duration', 'mute', 'volume', 'settings', 'fullscreen' ],
			settings: [ 'speed' ],
			speed: { selected: 1, options: [ 0.5, 0.75, 1, 1.25, 1.5, 1.75, 2 ] },
			title: title,
			iconUrl: P.icons,
			blankVideo: P.blank,
			i18n: P.i18n || {},
			ratio: '16:9',
			invertTime: false,
			disableContextMenu: true,
			keyboard: { focused: true, global: false },
			tooltips: { controls: false, seek: true },
			fullscreen: { enabled: true, fallback: true, iosNative: true },
			storage: { enabled: false },
			ads: { enabled: false },
			previewThumbnails: { enabled: false },
			youtube: { noCookie: true, rel: 0, showinfo: 0, iv_load_policy: 3, modestbranding: 1, playsinline: 1 }
		};
		if ( 'vimeo' === kind ) {
			// Vimeo (1.1.0): course controls only. Vimeo's own controls, title, byline, picture, badge and
			// logo are switched off in the embed; Plyr crops what is left out of view (customControls).
			opts.controls = [ 'play-large', 'rewind', 'play', 'fast-forward', 'progress', 'current-time', 'duration', 'mute', 'volume', 'captions', 'settings', 'fullscreen' ];
			opts.speed = { selected: 1, options: [ 0.75, 1, 1.25, 1.5, 2 ] };
			opts.seekTime = 10;
			opts.captions = { active: false, language: 'auto', update: true };
			opts.fullscreen = { enabled: true, fallback: true, iosNative: false };
			opts.vimeo = {
				byline: false,
				portrait: false,
				title: false,
				speed: true,
				transparent: false,
				customControls: true,
				premium: false,
				referrerPolicy: null,
				controls: false,
				badge: false,
				vimeo_logo: false,
				pip: false,
				dnt: true,
				keyboard: false,
				airplay: false,
				chromecast: false,
				quality_selector: false,
				autopause: true,
				playsinline: true
			};
		}
		if ( 'youtube' === kind ) {
			// Plyr would ask noembed.com for the title: give it the title from this page instead.
			opts.urls = {
				youtube: {
					sdk: 'https://www.youtube.com/iframe_api',
					api: 'data:application/json,' + encodeURIComponent( JSON.stringify( { title: title, width: 16, height: 9 } ) )
				}
			};
		}
		return opts;
	}

	function initCustomPlayer( root ) {
		qsa( root, '[data-amk-custom]:not([data-amk-custom="vimeo"])' ).forEach( function ( box ) {
			if ( ! once( box, 'Custom' ) ) {
				return;
			}
			var P = window.AMK_PLAYER || {};
			var WAIT = P.wait || 8000;
			var kind = box.getAttribute( 'data-amk-custom' );
			var video = box.querySelector( 'video.amk-player__video' );
			var plyr = null;
			var done = false;
			var loadTimer = 0;
			var playTimer = 0;
			var readyTimer = 0;
			var started = false;

			function report( reason ) {
				var body = new FormData();
				body.append( 'action', 'amk_player_log' );
				body.append( 'nonce', box.getAttribute( 'data-amk-nonce' ) || '' );
				body.append( 'lesson', box.getAttribute( 'data-amk-lesson' ) || '' );
				body.append( 'kind', kind );
				body.append( 'reason', reason );
				try {
					fetch( CFG.ajax, { method: 'POST', credentials: 'same-origin', body: body, keepalive: true } ).catch( function () {} );
				} catch ( e ) {}
			}

			function fallback( reason ) {
				if ( done ) {
					return;
				}
				done = true;
				clearTimeout( loadTimer );
				clearTimeout( playTimer );
				clearTimeout( readyTimer );
				var tpl = box.querySelector( 'template[data-amk-fallback]' );
				if ( video ) {
					// Stop the download before the element goes.
					try {
						video.pause();
						video.removeAttribute( 'src' );
						video.load();
					} catch ( e ) {}
				}
				if ( plyr ) {
					try {
						plyr.destroy();
					} catch ( e ) {}
				}
				box.innerHTML = tpl ? tpl.innerHTML : '';
				box.classList.remove( 'amk-player--custom' );
				box.removeAttribute( 'data-amk-ready' );
				box.setAttribute( 'data-amk-fallback', reason );
				initTheatre( box.parentNode || doc );
				initPlayer( box.parentNode || doc );
				report( reason );
			}

			box.addEventListener( 'contextmenu', function ( e ) {
				if ( ! done ) {
					e.preventDefault();
				}
			} );

			if ( video ) {
				var errReason = function () {
					var code = video.error && video.error.code;
					return code >= 1 && code <= 4 ? 'error-' + code : 'error';
				};
				if ( video.error ) {
					fallback( errReason() );
					return;
				}
				var armLoad = function () {
					clearTimeout( loadTimer );
					loadTimer = setTimeout( function () {
						// Only when the browser is still trying: some (iPhone) do not load before play is pressed.
						if ( video.readyState < 1 && 2 === video.networkState ) {
							fallback( 'timeout-load' );
						}
					}, WAIT );
				};
				video.addEventListener( 'error', function () {
					fallback( errReason() );
				} );
				video.addEventListener( 'loadstart', armLoad );
				video.addEventListener( 'loadedmetadata', function () {
					clearTimeout( loadTimer );
				} );
				video.addEventListener( 'suspend', function () {
					if ( video.readyState < 1 ) {
						clearTimeout( loadTimer );
					}
				} );
				video.addEventListener( 'play', function () {
					if ( started ) {
						return;
					}
					clearTimeout( playTimer );
					playTimer = setTimeout( function () {
						if ( ! started && ! video.paused ) {
							fallback( 'timeout-play' );
						}
					}, WAIT );
				} );
				video.addEventListener( 'pause', function () {
					clearTimeout( playTimer );
				} );
				video.addEventListener( 'playing', function () {
					started = true;
					clearTimeout( playTimer );
					box.setAttribute( 'data-amk-started', '1' );
				} );
				if ( video.readyState < 1 && 2 === video.networkState ) {
					armLoad();
				}
			}

			function start() {
				if ( done ) {
					return;
				}
				if ( typeof window.Plyr !== 'function' ) {
					if ( video ) {
						// The browser's own controls still play the same file.
						box.setAttribute( 'data-amk-ready', 'native' );
						return;
					}
					fallback( 'no-plyr' );
					return;
				}
				try {
					plyr = new window.Plyr( video || box.querySelector( '.amk-player__yt' ), playerConfig( box, kind ) );
				} catch ( e ) {
					if ( video ) {
						box.setAttribute( 'data-amk-ready', 'native' );
						return;
					}
					fallback( 'no-plyr' );
					return;
				}
				box.amkPlyr = plyr;
				// Touch screens: Chrome sends "mouseleave" just after a tap, which made Plyr hide the control bar
				// at once. There the bar hides on its own timer (3 s) instead.
				var ctn = plyr.elements && plyr.elements.container;
				if ( plyr.touch && ctn ) {
					ctn.addEventListener( 'mouseleave', function ( e ) {
						e.stopImmediatePropagation();
					}, true );
				}
				if ( 'youtube' === kind ) {
					readyTimer = setTimeout( function () {
						fallback( 'yt-timeout' );
					}, WAIT );
					var ytError = function () {
						var code = plyr.media && plyr.media.error && plyr.media.error.code;
						fallback( code ? 'yt-error-' + parseInt( code, 10 ) : 'yt-error-0' );
					};
					plyr.on( 'ready', function () {
						clearTimeout( readyTimer );
						// YouTube can report an error (missing video, embedding not allowed) before Plyr is
						// ready, and Plyr does not pass that one on: look for it here.
						if ( plyr.media && plyr.media.error && plyr.media.error.code ) {
							ytError();
							return;
						}
						box.setAttribute( 'data-amk-ready', 'plyr' );
					} );
					plyr.on( 'error', ytError );
				} else {
					box.setAttribute( 'data-amk-ready', 'plyr' );
				}
			}

			if ( typeof window.Plyr === 'function' || 'complete' === doc.readyState ) {
				start();
			} else {
				// The player script may arrive late (a speed plugin can move it): wait for the page to load.
				window.addEventListener( 'load', start );
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Vimeo (1.1.0): always the AMK player. The page has no Vimeo id: it is asked for here (AJAX, nonce,
	 * access check on the server), then Plyr builds Vimeo's player with Vimeo's own controls switched off
	 * and crops it, and a transparent shield over it sends every click and tap to the AMK player, so
	 * nothing of Vimeo's can be clicked and nothing leads to vimeo.com. Watched time: initWatch (1.2.0).
	 * ---------------------------------------------------------------- */
	var VM_WAIT = 10000;

	function vimeoHost( a ) {
		try {
			return /(^|\.)vimeo\.com$/i.test( new URL( a.getAttribute( 'href' ) || '', location.href ).hostname );
		} catch ( e ) {
			return false;
		}
	}

	function initVimeo( root ) {
		qsa( root, '[data-amk-custom="vimeo"]' ).forEach( function ( box ) {
			if ( ! once( box, 'Vimeo' ) ) {
				return;
			}
			var P = window.AMK_PLAYER || {};
			var VM = P.vm || {};
			var lesson = box.getAttribute( 'data-amk-lesson' ) || '';
			var nonce = box.getAttribute( 'data-amk-nonce' ) || '';
			var host = box.querySelector( '.amk-player__vm' );
			var loading = box.querySelector( '[data-amk-vm-loading]' );
			var msg = box.querySelector( '[data-amk-vm-msg]' );
			var plyr = null;
			var done = false;
			var readyTimer = 0;

			function send( action, data, keep ) {
				var body = new FormData();
				body.append( 'action', action );
				body.append( 'nonce', nonce );
				body.append( 'lesson', lesson );
				Object.keys( data || {} ).forEach( function ( k ) {
					body.append( k, data[ k ] );
				} );
				return fetch( CFG.ajax, { method: 'POST', credentials: 'same-origin', body: body, keepalive: !! keep } ).then( function ( r ) {
					return r.json().catch( function () {
						return null;
					} );
				} );
			}

			function fail( reason, text ) {
				if ( done ) {
					return;
				}
				done = true;
				clearTimeout( readyTimer );
				if ( plyr ) {
					try {
						plyr.destroy();
					} catch ( e ) {}
				}
				host.innerHTML = '';
				if ( loading ) {
					loading.hidden = true;
				}
				box.removeAttribute( 'data-amk-ready' );
				box.setAttribute( 'data-amk-vm-error', reason );
				if ( msg ) {
					msg.textContent = text || VM.error || 'Sorry, this video cannot play right now.';
					msg.hidden = false;
				}
				send( 'amk_player_log', { kind: 'vimeo', reason: reason }, true ).catch( function () {} );
			}

			// Nothing inside the player may lead to vimeo.com: links are stopped (clicks, middle clicks, Enter)
			// and any that appear lose their address.
			function stop( e ) {
				var a = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
				if ( a && vimeoHost( a ) && ( 'keydown' !== e.type || 'Enter' === e.key ) ) {
					e.preventDefault();
					e.stopPropagation();
				}
			}
			[ 'click', 'auxclick', 'keydown' ].forEach( function ( type ) {
				box.addEventListener( type, stop, true );
			} );
			function disarm() {
				qsa( box, 'a[href]' ).forEach( function ( a ) {
					if ( vimeoHost( a ) ) {
						a.removeAttribute( 'href' );
						a.setAttribute( 'aria-disabled', 'true' );
						a.setAttribute( 'tabindex', '-1' );
					}
				} );
			}
			if ( window.MutationObserver ) {
				new window.MutationObserver( disarm ).observe( box, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'href' ] } );
			}
			box.addEventListener( 'contextmenu', function ( e ) {
				e.preventDefault();
			} );

			function build( d ) {
				if ( done ) {
					return;
				}
				if ( typeof window.Plyr !== 'function' ) {
					fail( 'vm-no-plyr' );
					return;
				}
				var el = doc.createElement( 'div' );
				el.setAttribute( 'data-plyr-provider', 'vimeo' );
				el.setAttribute( 'data-plyr-embed-id', String( d.id ) );
				if ( d.hash ) {
					el.setAttribute( 'data-plyr-embed-hash', String( d.hash ) );
				}
				host.appendChild( el );
				try {
					plyr = new window.Plyr( el, playerConfig( box, 'vimeo' ) );
				} catch ( e ) {
					fail( 'vm-no-plyr' );
					return;
				}
				box.amkPlyr = plyr;
				var ctn = plyr.elements && plyr.elements.container;
				if ( plyr.touch && ctn ) {
					ctn.addEventListener( 'mouseleave', function ( e ) {
						e.stopImmediatePropagation();
					}, true );
				}
				readyTimer = setTimeout( function () {
					fail( 'vm-timeout' );
				}, VM_WAIT );
				// A missing, private or password video: Vimeo's player rejects its ready() promise (no error
				// event), so watch for Vimeo's player object and ask it.
				var embedWatch = setInterval( function () {
					var em = plyr && plyr.embed;
					if ( done ) {
						clearInterval( embedWatch );
						return;
					}
					if ( ! em || typeof em.ready !== 'function' ) {
						return;
					}
					clearInterval( embedWatch );
					em.ready().catch( function ( err ) {
						var name = String( ( err && err.name ) || '' );
						if ( /Privacy/i.test( name ) ) {
							fail( 'vm-privacy', VM.privacy );
						} else if ( /Password/i.test( name ) ) {
							fail( 'vm-password', VM.privacy );
						} else if ( /NotFound/i.test( name ) ) {
							fail( 'vm-notfound' );
						} else {
							fail( 'vm-error' );
						}
					} );
				}, 200 );
				plyr.on( 'ready', function () {
					clearTimeout( readyTimer );
					if ( done ) {
						return;
					}
					if ( loading ) {
						loading.hidden = true;
					}
					// The shield: over Vimeo's player, under the AMK controls. Clicks on it reach Plyr's own
					// play/pause (Plyr listens on the video wrapper); none reaches Vimeo.
					var wrap = plyr.elements && plyr.elements.wrapper;
					if ( wrap && ! wrap.querySelector( '.amk-vm-shield' ) ) {
						var shield = doc.createElement( 'div' );
						shield.className = 'amk-vm-shield';
						shield.setAttribute( 'aria-hidden', 'true' );
						// On touch screens Plyr only shows its controls on a tap: a tap on a paused (or ended)
						// video plays it; a tap while playing shows the controls (pause is the play button).
						shield.addEventListener( 'click', function () {
							if ( plyr.touch && ( plyr.paused || plyr.ended ) ) {
								if ( plyr.ended ) {
									plyr.restart();
								}
								var pr = plyr.play();
								if ( pr && pr.catch ) {
									pr.catch( function () {} );
								}
							}
						} );
						wrap.appendChild( shield );
					}
					// Keyboard and screen readers use the AMK buttons only: Vimeo's frame is left out of the tab order.
					qsa( box, 'iframe' ).forEach( function ( f ) {
						f.setAttribute( 'tabindex', '-1' );
						f.setAttribute( 'aria-hidden', 'true' );
					} );
					if ( d.poster ) {
						try {
							plyr.poster = d.poster;
						} catch ( e ) {}
					}
					disarm();
					box.setAttribute( 'data-amk-ready', 'plyr' );
				} );
				// Only errors that stop the video end it: a private / password / missing video, or a playback
				// failure. A failing call to Vimeo's player (it names a "method") or a passing error is left alone.
				plyr.on( 'error', function () {
					var err = ( plyr && plyr.media && plyr.media.error ) || {};
					var name = String( err.name || '' );
					if ( err.method ) {
						return;
					}
					if ( /Privacy/i.test( name ) ) {
						fail( 'vm-privacy', VM.privacy );
					} else if ( /Password/i.test( name ) ) {
						fail( 'vm-password', VM.privacy );
					} else if ( /NotFound/i.test( name ) ) {
						fail( 'vm-notfound' );
					} else if ( /Playback/i.test( name ) ) {
						fail( 'vm-playback' );
					}
				} );
				// Watched time, resume and the completion rules: initWatch (1.2.0).
				plyr.on( 'playing', function () {
					box.classList.remove( 'is-ended' );
				} );
				// At the end the poster covers Vimeo's end screen (no "more videos").
				plyr.on( 'ended', function () {
					box.classList.add( 'is-ended' );
				} );
			}

			function start() {
				send( 'amk_vimeo_source', {} ).then( function ( res ) {
					if ( ! res || ! res.success || ! res.data || ! res.data.id ) {
						var code = res && res.data && res.data.code;
						fail( 'vm-source', 'access' === code || 'nonce' === code ? VM.access : VM.error );
						return;
					}
					if ( typeof window.Plyr === 'function' || 'complete' === doc.readyState ) {
						build( res.data );
					} else {
						// The player script may arrive late (a speed plugin can move it).
						window.addEventListener( 'load', function () {
							build( res.data );
						} );
					}
				} ).catch( function () {
					fail( 'vm-source' );
				} );
			}
			start();
		} );
	}

	/* ------------------------------------------------------------------
	 * Watch-time tracking (1.2.0). Only the seconds really played count: each stretch of playing time is
	 * kept as a range [from, to] in the video, at normal speed up to 2×, while the tab is on screen (and,
	 * with the mute rule on, once the sound has been on). Seeking forward adds nothing; watching again adds
	 * nothing new (the server merges the ranges). Heartbeats go to the server every 15 s and on pause, end,
	 * leaving the page or hiding the tab; the server works the percentage out again from the ranges and
	 * refuses more video than could have played in the time that passed.
	 *
	 * Players: the AMK player (Drive custom, YouTube and Vimeo through Plyr, or the browser's own controls),
	 * Bunny Stream (player.js messages), and otherwise an estimate: the time the page was open and visible
	 * with the video on it (Google Drive's own player and YouTube without the AMK player tell the website
	 * nothing), labelled "Estimated (Drive)".
	 * ---------------------------------------------------------------- */
	var W_BEAT = 15000;
	var W_TICK = 1000;
	var W_MAX_RATE = 2;

	function clockText( s ) {
		s = Math.max( 0, Math.floor( s ) );
		var m = Math.floor( s / 60 );
		var h = Math.floor( m / 60 );
		var ss = ( '0' + ( s % 60 ) ).slice( -2 );
		return h ? h + ':' + ( '0' + ( m % 60 ) ).slice( -2 ) + ':' + ss : m + ':' + ss;
	}

	function visible() {
		return 'hidden' !== doc.visibilityState;
	}

	// The AMK player (Plyr) or the browser's own <video> controls.
	function plyrAdapter( plyr ) {
		return {
			type: 'api',
			key: plyr,
			time: function () {
				return plyr.currentTime;
			},
			dur: function () {
				return plyr.duration;
			},
			playing: function () {
				return !! plyr.playing;
			},
			rate: function () {
				return plyr.speed || 1;
			},
			audible: function () {
				return ! plyr.muted && plyr.volume > 0;
			},
			seek: function ( to ) {
				plyr.currentTime = to;
			},
			on: function ( ev, fn ) {
				plyr.on( ev, fn );
			}
		};
	}

	function videoAdapter( video ) {
		return {
			type: 'api',
			key: video,
			time: function () {
				return video.currentTime;
			},
			dur: function () {
				return video.duration;
			},
			playing: function () {
				return ! video.paused && ! video.ended && video.readyState > 2;
			},
			rate: function () {
				return video.playbackRate || 1;
			},
			audible: function () {
				return ! video.muted && video.volume > 0;
			},
			seek: function ( to ) {
				video.currentTime = to;
			},
			on: function ( ev, fn ) {
				video.addEventListener( ev, fn );
			}
		};
	}

	// Bunny Stream's player speaks player.js (postMessage). Only messages from that frame are read.
	function bunnyAdapter( frame ) {
		var origin = '';
		try {
			origin = new URL( frame.src ).origin;
		} catch ( e ) {
			return null;
		}
		var st = { cur: 0, dur: 0, paused: true, heard: false, at: 0 };
		var fns = {};
		var tries = 0;
		function post( method, value ) {
			try {
				frame.contentWindow.postMessage( JSON.stringify( { context: 'player.js', version: '0.0.11', method: method, value: value, listener: value } ), origin );
			} catch ( e ) {}
		}
		function emit( ev ) {
			( fns[ ev ] || [] ).forEach( function ( fn ) {
				fn();
			} );
		}
		function listen() {
			[ 'ready', 'play', 'pause', 'ended', 'timeupdate', 'seeked' ].forEach( function ( ev ) {
				post( 'addEventListener', ev );
			} );
		}
		window.addEventListener( 'message', function ( e ) {
			if ( e.source !== frame.contentWindow || e.origin !== origin ) {
				return;
			}
			var d = e.data;
			if ( 'string' === typeof d ) {
				try {
					d = JSON.parse( d );
				} catch ( x ) {
					return;
				}
			}
			if ( ! d || 'player.js' !== d.context ) {
				return;
			}
			st.heard = true;
			if ( 'ready' === d.event ) {
				listen();
			} else if ( 'timeupdate' === d.event && d.value ) {
				st.cur = parseFloat( d.value.seconds ) || 0;
				st.dur = parseFloat( d.value.duration ) || st.dur;
				st.at = Date.now();
				emit( 'timeupdate' );
			} else if ( 'play' === d.event ) {
				st.paused = false;
				emit( 'playing' );
			} else if ( 'pause' === d.event ) {
				st.paused = true;
				emit( 'pause' );
			} else if ( 'ended' === d.event ) {
				st.paused = true;
				emit( 'ended' );
			} else if ( 'seeked' === d.event ) {
				emit( 'seeking' );
			}
		} );
		// The frame may not be listening yet: ask again until it answers.
		var again = setInterval( function () {
			if ( st.heard || ++tries > 30 ) {
				clearInterval( again );
				return;
			}
			listen();
		}, 1000 );
		listen();
		return {
			type: 'api',
			key: frame,
			time: function () {
				return st.cur;
			},
			dur: function () {
				return st.dur;
			},
			playing: function () {
				// The rate is checked against the clock, so a lost "pause" cannot add time.
				return ! st.paused && Date.now() - st.at < 3000;
			},
			rate: function () {
				return 1;
			},
			audible: function () {
				return true;
			},
			seek: function ( to ) {
				post( 'setCurrentTime', to );
			},
			on: function ( ev, fn ) {
				( fns[ ev ] = fns[ ev ] || [] ).push( fn );
			}
		};
	}

	function initWatch( root ) {
		qsa( root, '[data-amk-watch]' ).forEach( function ( panel ) {
			if ( ! once( panel, 'Watch' ) ) {
				return;
			}
			var lesson = panel.getAttribute( 'data-amk-lesson' ) || '';
			var nonce = panel.getAttribute( 'data-amk-nonce' ) || '';
			var main = panel.closest( '.amk-player-main' ) || doc;
			var state = {};
			try {
				state = JSON.parse( panel.getAttribute( 'data-amk-state' ) || '{}' ) || {};
			} catch ( e ) {}
			var sid = '';
			var seq = 0;
			var starting = null;
			var sending = false;
			var again = false;
			var stopped = false;
			var pending = []; // Played ranges not yet accepted by the server.
			var held = []; // Played with the sound off (mute rule): kept back until the sound is on once.
			var heard = false;
			var est = 0; // Estimated seconds not yet sent.
			var A = null; // The player adapter.
			var lastT = -1;
			var lastW = 0;
			var pos = -1;
			var resumed = false;
			var dirty = false;
			var moved = false; // The position changed while paused (a seek): saved shortly after.
			var seekTimer = 0;
			var furthest = parseInt( state.furthest, 10 ) || 0;
			var noSkipNote = null;

			function player() {
				return main.querySelector( '[data-amk-player]' );
			}

			function add( list, a, b ) {
				var last = list[ list.length - 1 ];
				if ( last && a <= last[ 1 ] + 0.6 && a >= last[ 0 ] ) {
					last[ 1 ] = Math.max( last[ 1 ], b );
				} else {
					list.push( [ a, b ] );
				}
			}

			function segment( a, b, audible ) {
				if ( b <= a ) {
					return;
				}
				furthest = Math.max( furthest, b );
				if ( state.muted && ! heard ) {
					if ( ! audible ) {
						add( held, a, b );
						return;
					}
					heard = true;
					held.forEach( function ( r ) {
						add( pending, r[ 0 ], r[ 1 ] );
					} );
					held = [];
				}
				add( pending, a, b );
				dirty = true;
			}

			// The friendly line, the bar, "Mark complete" and "Next lesson".
			function show( s ) {
				if ( ! s ) {
					return;
				}
				Object.keys( s ).forEach( function ( k ) {
					state[ k ] = s[ k ];
				} );
				furthest = Math.max( furthest, parseInt( s.furthest, 10 ) || 0 );
				var msg = panel.querySelector( '[data-amk-watch-msg]' );
				if ( msg && s.message ) {
					msg.textContent = s.message;
				}
				var bar = panel.querySelector( '[data-amk-watch-bar]' );
				if ( bar && 'percent' in s ) {
					bar.style.width = Math.min( 100, s.percent ) + '%';
					bar.parentNode.setAttribute( 'aria-valuenow', String( s.percent ) );
				}
				panel.setAttribute( 'data-amk-pct', String( s.percent || 0 ) );
				panel.classList.toggle( 'is-ready', !! s.can );
				var btn = doc.querySelector( 'form[data-amk-progress] button' );
				if ( btn && s.can && btn.classList.contains( 'is-locked' ) ) {
					btn.disabled = false;
					btn.classList.remove( 'is-locked' );
					btn.removeAttribute( 'title' );
					var ic = btn.querySelector( 'svg' );
					if ( ic ) {
						ic.parentNode.removeChild( ic );
					}
				}
				// The minimum is watched: "Mark complete" is highlighted (not when complete already).
				if ( btn && s.can && s.duration && s.percent >= s.min && 'false' === btn.getAttribute( 'aria-pressed' ) ) {
					btn.classList.add( 'amk-btn--nudge' );
				}
				if ( s.completed ) {
					unlockNext();
				}
			}

			function send( op, data, keep ) {
				var body = new FormData();
				body.append( 'action', 'amk_watch' );
				body.append( 'op', op );
				body.append( 'nonce', nonce );
				body.append( 'lesson', lesson );
				Object.keys( data || {} ).forEach( function ( k ) {
					body.append( k, data[ k ] );
				} );
				return fetch( CFG.ajax, { method: 'POST', credentials: 'same-origin', body: body, keepalive: !! keep } ).then( function ( r ) {
					return r.json().catch( function () {
						return null;
					} ).then( function ( j ) {
						return { status: r.status, json: j };
					} );
				} );
			}

			function begin() {
				if ( sid || stopped ) {
					return Promise.resolve( !! sid );
				}
				if ( ! starting ) {
					var d = A && A.dur ? A.dur() : 0;
					starting = send( 'start', d > 0 && isFinite( d ) ? { dur: Math.round( d * 10 ) / 10 } : {} ).then( function ( r ) {
						starting = null;
						if ( r.json && r.json.success && r.json.data && r.json.data.sid ) {
							sid = r.json.data.sid;
							seq = 0;
							panel.setAttribute( 'data-amk-sid', '1' );
							show( r.json.data );
							return true;
						}
						if ( 403 === r.status || 400 === r.status ) {
							stopped = true;
						}
						return false;
					} ).catch( function () {
						starting = null;
						return false;
					} );
				}
				return starting;
			}

			function beat( keep ) {
				if ( stopped ) {
					return;
				}
				if ( ! sid ) {
					if ( pending.length || est >= 1 || moved ) {
						begin().then( function ( ok ) {
							if ( ok ) {
								beat( keep );
							}
						} );
					}
					return;
				}
				if ( sending && ! keep ) {
					again = true;
					return;
				}
				var ranges = pending.map( function ( r ) {
					return [ Math.round( r[ 0 ] * 10 ) / 10, Math.round( r[ 1 ] * 10 ) / 10 ];
				} );
				var sentN = pending.length;
				var e = Math.floor( est );
				var data = { sid: sid, seq: ++seq, ranges: JSON.stringify( ranges ) };
				if ( e > 0 ) {
					data.est = e;
				}
				if ( A && 'api' === A.type && pos >= 0 ) {
					data.pos = Math.round( pos );
				}
				var d = A && A.dur ? A.dur() : 0;
				if ( A && 'api' === A.type && d > 0 && isFinite( d ) ) {
					data.dur = Math.round( d * 10 ) / 10;
				}
				// What is sent is taken off the list now; it goes back if the heartbeat is lost. (The next
				// range starts where this one ended: the server joins ranges that touch.)
				var sentRanges = pending.slice( 0, sentN );
				pending = pending.slice( sentN );
				est -= e;
				dirty = false;
				moved = false;
				sending = true;
				send( 'beat', data, keep ).then( function ( r ) {
					sending = false;
					var j = r.json;
					if ( j && j.success ) {
						panel.setAttribute( 'data-amk-beats', String( seq ) );
						if ( j.data.ignored ) {
							panel.setAttribute( 'data-amk-ignored', j.data.ignored );
						}
						show( j.data );
					} else if ( 409 === r.status ) {
						// The session ended (a long pause, or many tabs): start again and send the same time.
						sid = '';
						pending = sentRanges.concat( pending );
						est += e;
						begin().then( function ( ok ) {
							if ( ok ) {
								beat( false );
							}
						} );
						return;
					} else if ( 403 === r.status || 400 === r.status ) {
						stopped = true;
						return;
					} else {
						pending = sentRanges.concat( pending );
						est += e;
					}
					if ( again ) {
						again = false;
						beat( false );
					}
				} ).catch( function () {
					sending = false;
					pending = sentRanges.concat( pending );
					est += e;
				} );
			}

			function onTime() {
				if ( ! A || 'api' !== A.type ) {
					return;
				}
				var cur = A.time();
				var now = Date.now() / 1000;
				if ( ! ( cur >= 0 ) ) {
					return;
				}
				if ( lastT >= 0 && cur - lastT > 2 && state.no_skip && ! state.completed ) {
					// A jump the player did not report as a seek.
					noSkip();
					return;
				}
				if ( lastT >= 0 && A.playing() && visible() && A.rate() <= W_MAX_RATE ) {
					var dt = cur - lastT;
					var dw = now - lastW;
					// Normal playing only: forward, no faster than 2× the clock, no jumps.
					if ( dt > 0 && dt <= dw * W_MAX_RATE * 1.05 + 0.6 && dt <= 5 ) {
						segment( lastT, cur, A.audible() );
						if ( ! sid ) {
							begin();
						}
					}
				}
				lastT = cur;
				lastW = now;
				pos = cur;
			}

			function noSkip() {
				if ( ! A || 'api' !== A.type || ! state.no_skip || state.completed ) {
					return;
				}
				var cur = A.time();
				var limit = Math.max( furthest, lastT > 0 ? lastT : 0 );
				if ( cur > limit + 2 ) {
					A.seek( limit );
					lastT = -1;
					panel.setAttribute( 'data-amk-blocked-seek', String( Math.round( cur ) ) );
					if ( ! noSkipNote ) {
						noSkipNote = doc.createElement( 'p' );
						noSkipNote.className = 'amk-watch__noskip';
						noSkipNote.setAttribute( 'role', 'status' );
						panel.appendChild( noSkipNote );
					}
					noSkipNote.textContent = t( 'wNoSkip', 'Skipping ahead is switched off for this lesson: watch up to here first.' );
					clearTimeout( noSkip.timer );
					noSkip.timer = setTimeout( function () {
						if ( noSkipNote && noSkipNote.parentNode ) {
							noSkipNote.parentNode.removeChild( noSkipNote );
						}
						noSkipNote = null;
					}, 5000 );
				}
			}

			function resume() {
				if ( resumed || ! A || 'api' !== A.type ) {
					return;
				}
				var d = A.dur();
				var p = parseInt( state.position, 10 ) || 0;
				if ( ! ( d > 0 ) ) {
					return;
				}
				resumed = true;
				if ( p > 5 && p < d - 10 ) {
					furthest = Math.max( furthest, p );
					A.seek( p );
					lastT = -1;
					pos = p;
					var box = player();
					if ( box ) {
						box.setAttribute( 'data-amk-resumed', String( p ) );
						var note = doc.createElement( 'span' );
						note.className = 'amk-player__resumed';
						note.setAttribute( 'role', 'status' );
						note.textContent = String( t( 'wResumed', 'Carrying on from %s' ) ).replace( '%s', clockText( p ) );
						box.appendChild( note );
						setTimeout( function () {
							if ( note.parentNode ) {
								note.parentNode.removeChild( note );
							}
						}, 4000 );
					}
				}
			}

			function attach( a ) {
				A = a;
				lastT = -1;
				panel.setAttribute( 'data-amk-tracking', a.type );
				if ( 'api' !== a.type ) {
					// Drive's own player tells the website nothing: say so (the server's message follows).
					panel.classList.add( 'amk-watch--estimated' );
					var head = panel.querySelector( '.amk-watch__head' );
					if ( head && ! head.querySelector( '.amk-watch__tag' ) ) {
						var tag = doc.createElement( 'span' );
						tag.className = 'amk-watch__tag';
						tag.textContent = t( 'wEstimated', 'Estimated (Drive)' );
						tag.title = t( 'wEstimatedTip', '' );
						head.appendChild( tag );
					}
					return;
				}
				a.on( 'timeupdate', onTime );
				a.on( 'seeking', function () {
					noSkip();
					lastT = -1;
				} );
				a.on( 'seeked', function () {
					noSkip();
					lastT = -1;
					// A jump while paused is saved too (once the student stops moving the bar).
					var now = a.time();
					if ( now >= 0 && ! a.playing() ) {
						pos = now;
						moved = true;
						clearTimeout( seekTimer );
						seekTimer = setTimeout( function () {
							if ( ! a.playing() ) {
								beat( false );
							}
						}, 1200 );
					}
				} );
				a.on( 'playing', function () {
					lastT = a.time();
					lastW = Date.now() / 1000;
					begin();
				} );
				a.on( 'pause', function () {
					onTime();
					beat( false );
				} );
				a.on( 'ended', function () {
					onTime();
					beat( false );
				} );
				[ 'loadedmetadata', 'durationchange', 'ready', 'canplay' ].forEach( function ( ev ) {
					a.on( ev, resume );
				} );
				resume();
			}

			// Which player is on the page now (the AMK player can fall back to Drive's own player).
			function find() {
				var box = player();
				if ( ! box ) {
					return null;
				}
				if ( box.amkPlyr && ! box.hasAttribute( 'data-amk-fallback' ) ) {
					return A && A.key === box.amkPlyr ? A : plyrAdapter( box.amkPlyr );
				}
				var v = box.querySelector( 'video.amk-player__video' );
				if ( v && 'native' === box.getAttribute( 'data-amk-ready' ) ) {
					return A && A.key === v ? A : videoAdapter( v );
				}
				var f = box.querySelector( 'iframe[src*="mediadelivery.net/"]' );
				if ( f ) {
					return A && A.key === f ? A : bunnyAdapter( f );
				}
				if ( box.hasAttribute( 'data-amk-custom' ) && ! box.hasAttribute( 'data-amk-fallback' ) ) {
					return null; // The AMK player is still starting.
				}
				return A && 'estimate' === A.type ? A : { type: 'estimate', key: box };
			}

			// The video is on screen: the page's frame has its address, or the phone's theatre is open.
			function frameShown( box ) {
				return !! ( box.querySelector( 'iframe[src]' ) || doc.querySelector( '.amk-theatre iframe[src]' ) );
			}

			setInterval( function () {
				var a = find();
				if ( a && a !== A ) {
					attach( a );
				}
				if ( A && 'estimate' === A.type && visible() && frameShown( A.key ) ) {
					est += W_TICK / 1000;
					if ( ! sid && est >= 1 ) {
						begin();
					}
				}
				if ( A && 'api' === A.type && A.playing() ) {
					onTime();
				}
			}, W_TICK );
			setInterval( function () {
				if ( dirty || est >= 1 || moved ) {
					beat( false );
				}
			}, W_BEAT );
			function leave() {
				if ( ! visible() || 'pagehide' === this ) {
					if ( A && 'api' === A.type ) {
						onTime();
					}
					if ( pending.length || est >= 1 || moved || ( sid && pos >= 0 ) ) {
						beat( true );
					}
				}
				lastT = -1;
			}
			doc.addEventListener( 'visibilitychange', leave );
			window.addEventListener( 'pagehide', leave.bind( 'pagehide' ) );
			panel.amkWatch = {
				show: show,
				beat: beat
			};
			show( state );
		} );
	}

	// "Next lesson" opens once this lesson is complete (Lock Next lesson).
	function unlockNext() {
		qsa( doc, 'a[data-amk-next].is-locked' ).forEach( function ( a ) {
			a.setAttribute( 'href', a.getAttribute( 'data-amk-next' ) );
			a.classList.remove( 'is-locked' );
			a.removeAttribute( 'aria-disabled' );
			a.removeAttribute( 'role' );
			a.removeAttribute( 'title' );
			a.textContent = t( 'wNext', 'Next lesson →' );
		} );
	}

	// The lesson's "Mark complete" button and the course progress after a change.
	function applyProgress( form, done, percent ) {
		var btn = form.querySelector( 'button' );
		btn.disabled = false;
		btn.classList.remove( 'amk-btn--nudge', 'is-locked' );
		btn.removeAttribute( 'title' );
		var ic = btn.querySelector( 'svg' );
		if ( ic ) {
			ic.parentNode.removeChild( ic );
		}
		if ( done ) {
			unlockNext();
		}
		form.querySelector( '[name="done"]' ).value = done ? '0' : '1';
		btn.textContent = done ? btn.getAttribute( 'data-label-done' ) : btn.getAttribute( 'data-label-todo' );
		btn.setAttribute( 'aria-pressed', done ? 'true' : 'false' );
		btn.classList.toggle( 'amk-btn--done', done );
		btn.classList.toggle( 'amk-btn--outline', ! done );
		qsa( doc, '[data-amk-pct]' ).forEach( function ( bar ) {
			bar.style.width = percent + '%';
		} );
		qsa( doc, '[data-amk-pct-label]' ).forEach( function ( l ) {
			l.textContent = fmt( t( 'pct', '%d% complete' ).replace( '%%', '%' ), percent );
		} );
		var item = doc.querySelector( '.amk-lessons__item.is-current' );
		if ( item ) {
			item.classList.toggle( 'is-done', done );
		}
	}

	/* ------------------------------------------------------------------
	 * Lesson quiz (2.2.0): marked on the server, results shown in place
	 * ---------------------------------------------------------------- */
	function initQuiz( root ) {
		qsa( root, '[data-amk-quiz]' ).forEach( function ( box ) {
			if ( ! once( box, 'Quiz' ) ) {
				return;
			}
			var form = box.querySelector( 'form' );
			var status = box.querySelector( '[data-amk-quiz-status]' );
			if ( ! form ) {
				return;
			}
			var qs = qsa( form, '[data-amk-q]' );
			function clearMark( li ) {
				li.classList.remove( 'is-right', 'is-wrong', 'is-missing' );
				qsa( li, '.amk-quiz__a' ).forEach( function ( a ) {
					a.classList.remove( 'is-correct', 'is-chosen-wrong' );
				} );
				li.querySelector( '[data-amk-q-mark]' ).textContent = '';
				var ex = li.querySelector( '[data-amk-q-explain]' );
				ex.hidden = true;
				ex.textContent = '';
			}
			qs.forEach( function ( li ) {
				li.addEventListener( 'change', function () {
					clearMark( li );
				} );
			} );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				var missing = qs.filter( function ( li ) {
					return ! li.querySelector( 'input:checked' );
				} );
				qs.forEach( function ( li ) {
					li.classList.toggle( 'is-missing', missing.indexOf( li ) !== -1 );
				} );
				if ( missing.length ) {
					var nums = missing.map( function ( li ) {
						return parseInt( li.getAttribute( 'data-amk-q' ), 10 ) + 1;
					} ).join( ', ' );
					setStatus( status, String( missing.length > 1 ? t( 'qMissingN', 'Please answer questions %s.' ) : t( 'qMissing1', 'Please answer question %s.' ) ).replace( '%s', nums ), false );
					var first = missing[ 0 ].querySelector( 'input' );
					if ( first ) {
						first.focus();
					}
					return;
				}
				var btn = form.querySelector( 'button[type="submit"]' );
				btn.disabled = true;
				setStatus( status, t( 'qMarking', 'Checking your answers…' ), true );
				request( 'POST', null, new FormData( form ) ).then( function ( res ) {
					btn.disabled = false;
					if ( ! res || ! res.success ) {
						setStatus( status, ( res && res.data && res.data.message ) || t( 'error', 'Sorry, something went wrong.' ), false );
						return;
					}
					var d = res.data;
					d.marks.forEach( function ( m, i ) {
						var li = qs[ i ];
						if ( ! li ) {
							return;
						}
						clearMark( li );
						li.classList.add( m.right ? 'is-right' : 'is-wrong' );
						li.querySelector( '[data-amk-q-mark]' ).textContent = m.right ? t( 'qRight', 'Correct' ) : t( 'qWrong', 'Not quite' );
						qsa( li, '.amk-quiz__a' ).forEach( function ( a, j ) {
							if ( null !== m.correct && m.correct === j ) {
								a.classList.add( 'is-correct' );
							} else if ( m.given === j && ! m.right ) {
								a.classList.add( 'is-chosen-wrong' );
							}
						} );
						if ( m.explain ) {
							var ex = li.querySelector( '[data-amk-q-explain]' );
							ex.textContent = m.explain;
							ex.hidden = false;
						}
					} );
					setStatus( status, d.message, d.passed );
					var left = form.querySelector( '[data-amk-quiz-left]' );
					if ( null !== d.triesLeft && left ) {
						left.textContent = fmt( 1 === d.triesLeft ? t( 'qLeft1', '%d try left' ) : t( 'qLeftN', '%d tries left' ), d.triesLeft );
					}
					if ( null !== d.triesLeft && d.triesLeft <= 0 ) {
						qsa( form, 'input[type="radio"]' ).forEach( function ( r ) {
							r.disabled = true;
						} );
						btn.parentNode.removeChild( btn );
					} else {
						btn.textContent = btn.getAttribute( 'data-label-again' );
					}
					var panel = doc.querySelector( '[data-amk-watch]' );
					if ( d.watch && panel && panel.amkWatch ) {
						panel.amkWatch.show( d.watch );
					}
					var pf = doc.querySelector( 'form[data-amk-progress]' );
					if ( pf && d.completed ) {
						applyProgress( pf, true, d.coursePct );
					} else if ( pf && d.can ) {
						var pb = pf.querySelector( 'button' );
						if ( pb.classList.contains( 'is-locked' ) ) {
							pb.disabled = false;
							pb.classList.remove( 'is-locked' );
							pb.removeAttribute( 'title' );
							var lk = pb.querySelector( 'svg' );
							if ( lk ) {
								lk.parentNode.removeChild( lk );
							}
						}
					}
				} ).catch( function ( err ) {
					btn.disabled = false;
					setStatus( status, failMessage( err ), false );
				} );
			} );
		} );
	}

	function initLesson( root ) {
		qsa( root, 'form[data-amk-progress]' ).forEach( function ( form ) {
			if ( ! once( form, 'Progress' ) ) {
				return;
			}
			var btn = form.querySelector( 'button' );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				btn.disabled = true;
				request( 'POST', null, new FormData( form ) ).then( function ( res ) {
					btn.disabled = false;
					var panel = doc.querySelector( '[data-amk-watch]' );
					if ( res && res.data && res.data.watch && panel && panel.amkWatch ) {
						panel.amkWatch.show( res.data.watch );
					}
					if ( ! res || ! res.success ) {
						// Not watched enough yet (or an earlier lesson comes first): the server says why.
						var why = res && res.data && res.data.message;
						var line = panel && panel.querySelector( '[data-amk-watch-msg]' );
						if ( why && line ) {
							line.textContent = why;
						}
						if ( res && res.data && res.data.watch && ! res.data.watch.can ) {
							btn.disabled = true;
						}
						return;
					}
					applyProgress( form, !! res.data.done, res.data.percent );
				} ).catch( function () {
					btn.disabled = false;
				} );
			} );
		} );

		qsa( root, 'form[data-amk-note]' ).forEach( function ( form ) {
			if ( ! once( form, 'Note' ) ) {
				return;
			}
			var status = form.querySelector( '[data-amk-note-status]' );
			var area = form.querySelector( 'textarea' );
			var timer = null;
			var last = area ? area.value : '';
			function save() {
				if ( ! area || area.value === last ) {
					return;
				}
				var value = area.value;
				setStatus( status, t( 'saving', 'Saving…' ), true );
				request( 'POST', null, new FormData( form ) ).then( function ( res ) {
					if ( res && res.success ) {
						last = value;
						setStatus( status, t( 'saved', 'Saved' ), true );
					} else {
						setStatus( status, ( res && res.data && res.data.message ) || t( 'error', 'Sorry, something went wrong.' ), false );
					}
				} ).catch( function ( err ) {
					setStatus( status, failMessage( err ), false );
				} );
			}
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				last = null;
				save();
			} );
			if ( area ) {
				area.addEventListener( 'input', function () {
					clearTimeout( timer );
					timer = setTimeout( save, 1500 );
				} );
				area.addEventListener( 'blur', save );
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Private folder upload (drag and drop)
	 * ---------------------------------------------------------------- */
	function initUpload( root ) {
		qsa( root, 'form[data-amk-upload]' ).forEach( function ( form ) {
			if ( ! once( form, 'Upload' ) ) {
				return;
			}
			var input = form.querySelector( '[data-amk-file]' );
			var status = form.querySelector( '.amk-drop__status' );
			var table = doc.querySelector( '[data-amk-folder-table]' );
			function upload( files ) {
				if ( ! files || ! files.length ) {
					return;
				}
				var fd = new FormData();
				qsa( form, 'input[type="hidden"]' ).forEach( function ( h ) {
					fd.append( h.name, h.value );
				} );
				Array.prototype.forEach.call( files, function ( f ) {
					fd.append( 'files[]', f, f.name );
				} );
				var xhr = new XMLHttpRequest();
				xhr.open( 'POST', CFG.ajax );
				xhr.setRequestHeader( 'X-Requested-With', 'XMLHttpRequest' );
				form.classList.add( 'is-uploading' );
				setStatus( status, t( 'uploading', 'Uploading…' ), true );
				xhr.upload.addEventListener( 'progress', function ( e ) {
					if ( e.lengthComputable ) {
						setStatus( status, t( 'uploading', 'Uploading…' ) + ' ' + Math.round( ( e.loaded / e.total ) * 100 ) + '%', true );
					}
				} );
				xhr.onload = function () {
					form.classList.remove( 'is-uploading' );
					var res = null;
					try {
						res = JSON.parse( xhr.responseText );
					} catch ( err ) {}
					var d = ( res && res.data ) || {};
					if ( d.code === 'feature_off' ) {
						showFeature( d );
					}
					if ( d.html && table ) {
						table.innerHTML = d.html;
					}
					if ( res && res.success ) {
						var bad = ( d.results || [] ).filter( function ( r ) {
							return ! r.ok;
						} );
						setStatus( status, bad.length ? bad.map( function ( r ) {
							return r.name + ': ' + r.error;
						} ).join( ' · ' ) : t( 'saved', 'Saved' ), ! bad.length );
					} else {
						setStatus( status, d.message || t( 'error', 'Sorry, something went wrong.' ), false );
					}
					if ( input ) {
						input.value = '';
					}
				};
				xhr.onerror = function () {
					form.classList.remove( 'is-uploading' );
					setStatus( status, failMessage(), false );
				};
				xhr.send( fd );
			}
			if ( input ) {
				input.addEventListener( 'change', function () {
					upload( input.files );
				} );
			}
			[ 'dragenter', 'dragover' ].forEach( function ( ev ) {
				form.addEventListener( ev, function ( e ) {
					e.preventDefault();
					form.classList.add( 'is-drag' );
				} );
			} );
			[ 'dragleave', 'drop' ].forEach( function ( ev ) {
				form.addEventListener( ev, function ( e ) {
					e.preventDefault();
					form.classList.remove( 'is-drag' );
				} );
			} );
			form.addEventListener( 'drop', function ( e ) {
				if ( e.dataTransfer ) {
					upload( e.dataTransfer.files );
				}
			} );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				if ( input ) {
					upload( input.files );
				}
			} );
		} );
	}

	/* ------------------------------------------------------------------
	 * Scroll reveal fallback (browsers without CSS scroll-driven animations)
	 * ---------------------------------------------------------------- */
	var io = null;
	function initReveal( root ) {
		var supports = window.CSS && CSS.supports && CSS.supports( 'animation-timeline: view()' );
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( supports || reduce || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}
		doc.documentElement.classList.add( 'amk-io' );
		if ( ! io ) {
			io = new IntersectionObserver( function ( entries ) {
				entries.forEach( function ( en ) {
					if ( en.isIntersecting ) {
						en.target.classList.add( 'is-visible' );
						io.unobserve( en.target );
					}
				} );
			}, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 } );
		}
		qsa( root, '.amk-reveal' ).forEach( function ( el ) {
			if ( once( el, 'Reveal' ) ) {
				io.observe( el );
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Dashboard: reload when the "Join class" button is due, so a student
	 * waiting on the page sees it without refreshing. The delay comes from
	 * the server clock, not the device clock.
	 * ---------------------------------------------------------------- */
	function initJoinTimer( root ) {
		qsa( root, '[data-amk-reload-in]' ).forEach( function ( el ) {
			var secs = parseInt( el.getAttribute( 'data-amk-reload-in' ), 10 );
			if ( once( el, 'Join' ) && secs > 0 && secs < 12 * 3600 ) {
				window.setTimeout( function () {
					window.location.reload();
				}, ( secs + 5 ) * 1000 );
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Start
	 * ---------------------------------------------------------------- */
	/* Checkout: fold the summary on phones, keep its total current, express divider, discount code. */
	function initCheckout( root ) {
		var box = qs( root, '[data-amk-checkout]' );
		if ( ! box || ! once( box, 'Checkout' ) ) {
			return;
		}
		var sum = qs( box, '[data-amk-summary]' );
		var mq = window.matchMedia ? window.matchMedia( '(min-width: 900px)' ) : null;
		function fold() {
			if ( sum ) {
				sum.open = ! mq || mq.matches;
			}
		}
		fold();
		if ( mq ) {
			if ( mq.addEventListener ) {
				mq.addEventListener( 'change', fold );
			} else if ( mq.addListener ) {
				mq.addListener( fold );
			}
		}
		if ( sum ) {
			qs( sum, 'summary' ).addEventListener( 'click', function ( e ) {
				if ( mq && mq.matches ) {
					e.preventDefault();
				}
			} );
		}
		function refresh() {
			var table = qs( box, '[data-amk-total]' );
			var out = qs( box, '[data-amk-sum-total]' );
			if ( table && out ) {
				out.textContent = table.getAttribute( 'data-amk-total' );
			}
			var ex = qs( box, '[data-amk-express]' );
			var or = qs( box, '[data-amk-express-or]' );
			if ( ex && or ) {
				var shown = false;
				Array.prototype.forEach.call( ex.children, function ( c ) {
					if ( c.offsetHeight > 0 ) {
						shown = true;
					}
				} );
				or.hidden = ! shown;
			}
		}
		refresh();
		setTimeout( refresh, 1500 );
		setTimeout( refresh, 4000 );
		var $ = window.jQuery;
		if ( $ ) {
			$( document.body ).on( 'updated_checkout', refresh );
		}
		var cp = qs( box, '[data-amk-coupon]' );
		if ( ! cp || ! $ || ! window.wc_checkout_params ) {
			return;
		}
		var input = qs( cp, 'input' );
		var btn = qs( cp, '[data-amk-coupon-apply]' );
		var msg = qs( cp, '[data-amk-coupon-msg]' );
		function say( text, ok ) {
			msg.textContent = text;
			msg.className = 'amk-co__couponmsg ' + ( ok ? 'is-ok' : 'is-error' );
			if ( ok ) {
				input.removeAttribute( 'aria-invalid' );
			} else {
				input.setAttribute( 'aria-invalid', 'true' );
				input.setAttribute( 'aria-describedby', msg.id || ( msg.id = 'amk-coupon-msg' ) );
			}
		}
		function apply() {
			var code = input.value.trim();
			if ( ! code ) {
				say( cp.getAttribute( 'data-empty' ) || 'Please enter a discount code.', false );
				input.focus();
				return;
			}
			btn.disabled = true;
			var p = window.wc_checkout_params;
			$.ajax( {
				type: 'POST',
				url: p.wc_ajax_url.toString().replace( '%%endpoint%%', 'apply_coupon' ),
				data: { security: p.apply_coupon_nonce, coupon_code: code, billing_email: $( 'form.checkout' ).find( 'input[name="billing_email"]' ).val() },
				dataType: 'html',
				success: function ( html ) {
					var text = $( $.parseHTML( html ) ).text().trim();
					var ok = html.indexOf( 'woocommerce-error' ) === -1 && html.indexOf( 'is-error' ) === -1;
					say( text, ok );
					if ( ok ) {
						input.value = '';
						$( document.body ).trigger( 'applied_coupon_in_checkout', [ code ] );
						$( document.body ).trigger( 'update_checkout', { update_shipping_method: false } );
					}
				},
				complete: function () {
					btn.disabled = false;
				}
			} );
		}
		btn.addEventListener( 'click', apply );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				apply();
			}
		} );
	}

	/* Hub account: cancel confirm box, confirm before removing a card, focus the message. */
	function initAccount( root ) {
		qsa( root, '[data-amk-cancel-open]' ).forEach( function ( btn ) {
			if ( ! once( btn, 'Cancel' ) ) {
				return;
			}
			var box = doc.getElementById( btn.getAttribute( 'aria-controls' ) );
			if ( ! box ) {
				return;
			}
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				box.hidden = false;
				btn.setAttribute( 'aria-expanded', 'true' );
				var keep = box.querySelector( '[data-amk-cancel-close]' );
				if ( keep ) {
					keep.focus();
				}
			} );
			qsa( box, '[data-amk-cancel-close]' ).forEach( function ( close ) {
				close.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					box.hidden = true;
					btn.setAttribute( 'aria-expanded', 'false' );
					btn.focus();
				} );
			} );
			box.addEventListener( 'keydown', function ( e ) {
				if ( 'Escape' === e.key ) {
					box.hidden = true;
					btn.setAttribute( 'aria-expanded', 'false' );
					btn.focus();
				}
			} );
		} );
		qsa( root, '[data-amk-card-action][data-amk-confirm]' ).forEach( function ( a ) {
			if ( once( a, 'Confirm' ) ) {
				a.addEventListener( 'click', function ( e ) {
					if ( ! window.confirm( a.getAttribute( 'data-amk-confirm' ) ) ) {
						e.preventDefault();
					}
				} );
			}
		} );
		qsa( root, '[data-amk-acc-form]' ).forEach( function ( form ) {
			if ( once( form, 'AccForm' ) ) {
				form.addEventListener( 'submit', function () {
					var b = form.querySelector( 'button[type="submit"]' );
					if ( b ) {
						setTimeout( function () {
							b.disabled = true;
						}, 0 );
					}
				} );
			}
		} );
		var flash = root.querySelector ? root.querySelector( '[data-amk-flash]' ) : null;
		if ( flash && ! location.hash && once( flash, 'Flash' ) ) {
			flash.focus( { preventScroll: false } );
		}
	}

	function init( root ) {
		root = root || doc;
		if ( root === doc ) {
			initFeatures();
		}
		[ initHeader, initAccordion, initTabs, initCourseFilter, initResources, initForms, initAuth, initMobile, initCustomPlayer, initVimeo, initTheatre, initPlayer, initWatch, initLesson, initQuiz, initUpload, initReveal, initJoinTimer, initAccount, initCheckout ].forEach( function ( fn ) {
			try {
				fn( root );
			} catch ( err ) {
				if ( window.console ) {
					console.error( '[AMK]', err ); // eslint-disable-line no-console
				}
			}
		} );
	}
	window.AMKInit = init;

	if ( doc.readyState === 'loading' ) {
		doc.addEventListener( 'DOMContentLoaded', function () {
			init( doc );
		} );
	} else {
		init( doc );
	}

	// Elementor editor preview: widgets are re-rendered one by one.
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && elementorFrontend.hooks ) {
			elementorFrontend.hooks.addAction( 'frontend/element_ready/widget', function ( $scope ) {
				var el = $scope && $scope[ 0 ] ? $scope[ 0 ] : null;
				if ( el ) {
					init( el );
				}
			} );
		}
	} );
}() );
