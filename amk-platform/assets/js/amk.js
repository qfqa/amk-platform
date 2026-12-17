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

	function fitDrive( box, frame ) {
		var r = box.getBoundingClientRect();
		var w = r.width;
		var h = r.height || ( w * 9 ) / 16;
		var st = frame.style;
		if ( w > 0 && h > 0 && h < DRIVE_MIN_H ) {
			var k = DRIVE_MIN_H / h;
			st.setProperty( 'width', ( w * k ) + 'px', 'important' );
			st.setProperty( 'height', DRIVE_MIN_H + 'px', 'important' );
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
		qsa( root, '[data-amk-custom]' ).forEach( function ( box ) {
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
					if ( ! res || ! res.success ) {
						return;
					}
					var done = !! res.data.done;
					form.querySelector( '[name="done"]' ).value = done ? '0' : '1';
					btn.textContent = done ? btn.getAttribute( 'data-label-done' ) : btn.getAttribute( 'data-label-todo' );
					btn.setAttribute( 'aria-pressed', done ? 'true' : 'false' );
					btn.classList.toggle( 'amk-btn--done', done );
					btn.classList.toggle( 'amk-btn--outline', ! done );
					var page = form.closest( '[data-amk-lesson]' ) || doc;
					var lesson = page.getAttribute && page.getAttribute( 'data-amk-lesson' );
					qsa( doc, '[data-amk-pct]' ).forEach( function ( bar ) {
						bar.style.width = res.data.percent + '%';
					} );
					qsa( doc, '[data-amk-pct-label]' ).forEach( function ( l ) {
						l.textContent = fmt( t( 'pct', '%d% complete' ).replace( '%%', '%' ), res.data.percent );
					} );
					if ( lesson ) {
						var item = doc.querySelector( '.amk-lessons__item.is-current' );
						if ( item ) {
							item.classList.toggle( 'is-done', done );
						}
					}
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
	function init( root ) {
		root = root || doc;
		if ( root === doc ) {
			initFeatures();
		}
		[ initHeader, initAccordion, initTabs, initCourseFilter, initResources, initForms, initAuth, initMobile, initCustomPlayer, initPlayer, initLesson, initUpload, initReveal, initJoinTimer ].forEach( function ( fn ) {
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
