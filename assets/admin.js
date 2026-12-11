/**
 * Conflict Finder admin app: setup, the round-by-round runner, and the report.
 *
 * Checks run in this browser (fetch or a hidden frame), never through server loopback
 * requests, so hosts that block loopback still work.
 */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var api = wp.apiFetch;
	var data = window.wpcfData || {};
	var root = document.getElementById( 'wpcf-app' );
	var stopped = false;

	// ---------------------------------------------------------------- helpers

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( key === 'text' ) {
				node.textContent = value;
			} else if ( key === 'onClick' ) {
				node.addEventListener( 'click', value );
			} else if ( key === 'onChange' ) {
				node.addEventListener( 'change', value );
			} else if ( value === true ) {
				node.setAttribute( key, '' );
			} else {
				node.setAttribute( key, value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	function show( nodes ) {
		root.innerHTML = '';
		nodes.forEach( function ( node ) {
			if ( node ) {
				root.appendChild( node );
			}
		} );
		var heading = root.querySelector( 'h2' );
		if ( heading ) {
			heading.setAttribute( 'tabindex', '-1' );
			heading.focus();
		}
	}

	function errorBox( message ) {
		return el( 'div', { class: 'notice notice-error inline' }, [ el( 'p', { text: message } ) ] );
	}

	function apiError( error ) {
		return ( error && error.message ) || __( 'Something went wrong. Reload the page and try again.', 'wpankit-advanced-conflict-finder' );
	}

	function withParam( url, key, value ) {
		var u = new URL( url, window.location.href );
		u.searchParams.set( key, value );
		return u.toString();
	}

	function sleep( ms ) {
		return new Promise( function ( resolve ) {
			setTimeout( resolve, ms );
		} );
	}

	function checkLabel( type ) {
		return {
			page: __( 'Page shows an error or a blank screen', 'wpankit-advanced-conflict-finder' ),
			js: __( 'JavaScript error on the page', 'wpankit-advanced-conflict-finder' ),
			text_missing: __( 'Something is missing from the page', 'wpankit-advanced-conflict-finder' ),
			text_present: __( 'Unwanted text appears on the page', 'wpankit-advanced-conflict-finder' ),
			manual: __( 'I look at the page myself', 'wpankit-advanced-conflict-finder' ),
		}[ type ] || type;
	}

	// ---------------------------------------------------------------- start

	function load() {
		api( { path: '/wpcf/v1/state' } ).then( route, function ( error ) {
			show( [ errorBox( apiError( error ) ) ] );
		} );
	}

	function route( state ) {
		if ( state.status === 'running' ) {
			resumeView( state );
		} else if ( state.status === 'rescue' ) {
			rescueView( state );
		} else if ( state.status === 'done' && state.report ) {
			reportView( state.report );
		} else {
			setupView();
		}
	}

	// ---------------------------------------------------------------- setup

	function setupView( message ) {
		var plugins = data.plugins || [];
		var rounds = 3 + Math.ceil( Math.log( Math.max( 2, plugins.length ) ) / Math.LN2 );

		var types = [ 'page', 'js', 'text_missing', 'text_present', 'manual' ];
		var help = {
			page: __( 'A white screen, "There has been a critical error", or a server error.', 'wpankit-advanced-conflict-finder' ),
			js: __( 'For example a button that does nothing, or a block editor that will not load.', 'wpankit-advanced-conflict-finder' ),
			text_missing: __( 'For example "Add to cart" or a menu that should be there.', 'wpankit-advanced-conflict-finder' ),
			text_present: __( 'For example "Warning:" or "Deprecated:".', 'wpankit-advanced-conflict-finder' ),
			manual: __( 'For layout problems no check can see. You answer one question each round.', 'wpankit-advanced-conflict-finder' ),
		};

		var radios = types.map( function ( type, i ) {
			var id = 'wpcf-type-' + type;
			return el( 'div', { class: 'wpcf-choice' }, [
				el( 'input', { type: 'radio', name: 'wpcf-type', id: id, value: type, checked: i === 0, onChange: syncText } ),
				el( 'label', { for: id }, [ el( 'strong', { text: checkLabel( type ) } ), el( 'span', { class: 'description', text: help[ type ] } ) ] ),
			] );
		} );

		var url = el( 'input', { type: 'url', id: 'wpcf-url', class: 'regular-text', value: data.home, required: true } );
		var text = el( 'input', { type: 'text', id: 'wpcf-text', class: 'regular-text' } );
		var textRow = el( 'p', { class: 'wpcf-text-row', hidden: true }, [
			el( 'label', { for: 'wpcf-text', text: __( 'Text to look for', 'wpankit-advanced-conflict-finder' ) } ),
			el( 'br' ),
			text,
		] );

		function syncText() {
			var type = root.querySelector( 'input[name="wpcf-type"]:checked' ).value;
			textRow.hidden = type !== 'text_missing' && type !== 'text_present';
		}

		var theme = data.defaultTheme
			? el( 'p', {}, [
				el( 'input', { type: 'checkbox', id: 'wpcf-theme', checked: true } ),
				' ',
				el( 'label', {
					for: 'wpcf-theme',
					/* translators: 1: active theme, 2: default theme. */
					text: sprintf( __( 'Check %1$s first by trying %2$s (one extra round)', 'wpankit-advanced-conflict-finder' ), data.theme, data.defaultTheme ),
				} ),
			] )
			: null;

		var pins = el( 'details', { class: 'wpcf-pins' }, [
			el( 'summary', { text: __( 'Keep some plugins on (optional)', 'wpankit-advanced-conflict-finder' ) } ),
			el( 'p', { class: 'description', text: __( 'Ticked plugins stay on in every round, for example a security plugin. They are never named as the cause.', 'wpankit-advanced-conflict-finder' ) } ),
			el(
				'ul',
				{},
				plugins.map( function ( plugin, i ) {
					var id = 'wpcf-pin-' + i;
					return el( 'li', {}, [
						el( 'input', { type: 'checkbox', id: id, value: plugin.basename, class: 'wpcf-pin' } ),
						' ',
						el( 'label', { for: id, text: plugin.name } ),
					] );
				} )
			),
		] );

		var start = el( 'button', { type: 'submit', class: 'button button-primary button-hero', text: __( 'Start finding the conflict', 'wpankit-advanced-conflict-finder' ) } );

		var form = el( 'form', { class: 'wpcf-card' }, [
			el( 'h2', { text: __( 'What is broken?', 'wpankit-advanced-conflict-finder' ) } ),
			el( 'fieldset', {}, [ el( 'legend', { class: 'screen-reader-text', text: __( 'What is broken?', 'wpankit-advanced-conflict-finder' ) } ) ].concat( radios ) ),
			el( 'p', {}, [
				el( 'label', { for: 'wpcf-url', text: __( 'Page to check', 'wpankit-advanced-conflict-finder' ) } ),
				el( 'br' ),
				url,
				el( 'br' ),
				el( 'span', { class: 'description', text: __( 'Any page on this site, including dashboard pages such as the block editor.', 'wpankit-advanced-conflict-finder' ) } ),
			] ),
			textRow,
			theme,
			pins,
			el( 'p', {
				class: 'wpcf-estimate',
				text: sprintf(
					/* translators: 1: number of plugins, 2: number of rounds. */
					_n( '%1$d active plugin. Expect about %2$d rounds, usually under a minute.', '%1$d active plugins. Expect about %2$d rounds, usually under a minute.', plugins.length, 'wpankit-advanced-conflict-finder' ),
					plugins.length,
					rounds
				),
			} ),
			el( 'p', {}, [ start ] ),
		] );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			start.disabled = true;
			var type = root.querySelector( 'input[name="wpcf-type"]:checked' ).value;
			var pinned = Array.prototype.map.call( root.querySelectorAll( '.wpcf-pin:checked' ), function ( box ) {
				return box.value;
			} );
			api( {
				path: '/wpcf/v1/start',
				method: 'POST',
				data: {
					check: { type: type, url: url.value, text: text.value },
					pinned: pinned,
					test_theme: theme ? root.querySelector( '#wpcf-theme' ).checked : false,
				},
			} ).then(
				function ( state ) {
					stopped = false;
					if ( state.status === 'done' ) {
						reportView( state.report );
					} else {
						runLoop( state );
					}
				},
				function ( error ) {
					start.disabled = false;
					form.insertBefore( errorBox( apiError( error ) ), form.firstChild );
				}
			);
		} );

		show( [
			message ? errorBox( message ) : null,
			el( 'p', { class: 'wpcf-intro', text: __( 'Conflict Finder switches plugins off for you only, round by round, and runs your check each time until it finds the plugin that causes the problem. Visitors and other admins keep seeing the normal site, and nothing is saved to your plugin settings.', 'wpankit-advanced-conflict-finder' ) } ),
			data.loaderOk ? null : errorBox( __( 'The loader is missing, so a search cannot start yet. See the message above.', 'wpankit-advanced-conflict-finder' ) ),
			form,
			rescueBox(),
		] );
	}

	function rescueBox() {
		var input = el( 'input', { type: 'text', class: 'large-text code', readonly: true, value: data.rescueUrl, 'aria-label': __( 'Rescue link', 'wpankit-advanced-conflict-finder' ) } );
		return el( 'div', { class: 'wpcf-card wpcf-rescue' }, [
			el( 'h3', { text: __( 'If your dashboard stops working', 'wpankit-advanced-conflict-finder' ) } ),
			el( 'p', { text: __( 'Bookmark this rescue link. Open it while logged in and every plugin is switched off for you only, so you can reach the dashboard and run a search. It works once, then a new link appears here.', 'wpankit-advanced-conflict-finder' ) } ),
			input,
			el( 'p', {}, [
				el( 'button', {
					type: 'button',
					class: 'button',
					text: __( 'Copy rescue link', 'wpankit-advanced-conflict-finder' ),
					onClick: function ( event ) {
						copy( data.rescueUrl, event.target );
					},
				} ),
			] ),
		] );
	}

	function copy( text, button ) {
		var done = function () {
			var label = button.textContent;
			button.textContent = __( 'Copied', 'wpankit-advanced-conflict-finder' );
			setTimeout( function () {
				button.textContent = label;
			}, 1500 );
		};
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( text ).then( done );
		} else {
			var area = el( 'textarea', {} );
			area.value = text;
			document.body.appendChild( area );
			area.select();
			document.execCommand( 'copy' );
			area.remove();
			done();
		}
	}

	// ---------------------------------------------------------------- running

	function resumeView( state ) {
		show( [
			el( 'div', { class: 'wpcf-card' }, [
				el( 'h2', { text: __( 'A search is in progress', 'wpankit-advanced-conflict-finder' ) } ),
				el( 'p', {
					/* translators: %d: round number. */
					text: sprintf( __( 'It stopped at round %d when this page was reloaded. Some plugins are still off for you.', 'wpankit-advanced-conflict-finder' ), state.round ),
				} ),
				el( 'p', {}, [
					el( 'button', {
						type: 'button',
						class: 'button button-primary',
						text: __( 'Continue', 'wpankit-advanced-conflict-finder' ),
						onClick: function () {
							stopped = false;
							runLoop( state );
						},
					} ),
					' ',
					stopButton(),
				] ),
			] ),
		] );
	}

	function rescueView() {
		show( [
			el( 'div', { class: 'wpcf-card wpcf-alert' }, [
				el( 'h2', { text: __( 'Rescue mode is on', 'wpankit-advanced-conflict-finder' ) } ),
				el( 'p', { text: __( 'Every plugin is switched off for you only, so the dashboard works. Visitors still see the normal site. Start a search to find the plugin that broke things.', 'wpankit-advanced-conflict-finder' ) } ),
				el( 'p', {}, [
					el( 'button', {
						type: 'button',
						class: 'button button-primary',
						text: __( 'Start a search', 'wpankit-advanced-conflict-finder' ),
						onClick: function () {
							setupView();
						},
					} ),
					' ',
					el( 'a', { class: 'button', href: withParam( window.location.href, 'wpcf-exit', '1' ), text: __( 'Exit rescue mode', 'wpankit-advanced-conflict-finder' ) } ),
				] ),
			] ),
		] );
	}

	function stopButton() {
		return el( 'button', {
			type: 'button',
			class: 'button',
			text: __( 'Stop and turn everything back on', 'wpankit-advanced-conflict-finder' ),
			onClick: function () {
				stopped = true;
				api( { path: '/wpcf/v1/stop', method: 'POST' } ).then( function () {
					setupView();
				} );
			},
		} );
	}

	function runningView( state, extra ) {
		var pct = Math.min( 100, Math.round( ( ( state.round - 1 ) / Math.max( 1, state.estimate ) ) * 100 ) );
		var themeNote = state.theme_default
			/* translators: %s: default theme name. */
			? ' ' + sprintf( __( 'Theme: %s.', 'wpankit-advanced-conflict-finder' ), state.default_theme )
			: '';
		show( [
			el( 'div', { class: 'wpcf-card' }, [
				el( 'h2', {
					/* translators: 1: round, 2: estimated rounds. */
					text: sprintf( __( 'Round %1$d of about %2$d', 'wpankit-advanced-conflict-finder' ), state.round, state.estimate ),
				} ),
				el( 'div', { class: 'wpcf-progress', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': String( pct ) }, [
					el( 'span', { style: 'width:' + pct + '%' } ),
				] ),
				el( 'p', {
					text:
						sprintf(
							/* translators: 1: plugins on, 2: total plugins. */
							__( 'Testing with %1$d of %2$d plugins on.', 'wpankit-advanced-conflict-finder' ),
							state.on.length,
							state.suspects
						) + themeNote,
				} ),
				extra || null,
				logTable( state.log ),
				el( 'p', {}, [ stopButton() ] ),
			] ),
		] );
	}

	function logTable( log ) {
		if ( ! log || ! log.length ) {
			return null;
		}
		return el( 'table', { class: 'widefat striped wpcf-log' }, [
			el( 'thead', {}, [
				el( 'tr', {}, [
					el( 'th', { text: __( 'Round', 'wpankit-advanced-conflict-finder' ) } ),
					el( 'th', { text: __( 'Plugins on', 'wpankit-advanced-conflict-finder' ) } ),
					el( 'th', { text: __( 'Problem', 'wpankit-advanced-conflict-finder' ) } ),
				] ),
			] ),
			el(
				'tbody',
				{},
				log
					.slice()
					.reverse()
					.map( function ( row ) {
						return el( 'tr', {}, [
							el( 'td', { text: String( row.round ) } ),
							el( 'td', { text: String( row.on ) + ( row.theme_default ? ' · ' + __( 'default theme', 'wpankit-advanced-conflict-finder' ) : '' ) } ),
							el( 'td', { class: row.fail ? 'wpcf-bad' : 'wpcf-good', text: row.fail ? __( 'Still there', 'wpankit-advanced-conflict-finder' ) : __( 'Gone', 'wpankit-advanced-conflict-finder' ) } ),
						] );
					} )
			),
		] );
	}

	async function runLoop( state ) {
		while ( state && state.status === 'running' && ! stopped ) {
			runningView( state );
			var result;
			try {
				result = await runCheck( state );
			} catch ( error ) {
				await api( { path: '/wpcf/v1/stop', method: 'POST' } ).catch( function () {} );
				setupView( error.message );
				return;
			}
			if ( stopped ) {
				return;
			}
			if ( result.flaky ) {
				await api( { path: '/wpcf/v1/stop', method: 'POST' } ).catch( function () {} );
				setupView( __( 'The problem comes and goes: the same round gave two different answers. Conflict Finder stopped so it would not name the wrong plugin. Try a check that fails every time, or "I look at the page myself".', 'wpankit-advanced-conflict-finder' ) );
				return;
			}
			try {
				state = await api( { path: '/wpcf/v1/step', method: 'POST', data: result } );
			} catch ( error ) {
				setupView( apiError( error ) );
				return;
			}
		}
		if ( state && state.status === 'done' ) {
			reportView( state.report );
		}
	}

	// ---------------------------------------------------------------- checks

	async function runCheck( state ) {
		var check = state.check;
		if ( check.type === 'manual' ) {
			return manualCheck( state );
		}
		var first = await checkOnce( check, state.round, 'a' );
		var second = await checkOnce( check, state.round, 'b' );
		if ( first.fail !== second.fail ) {
			return { flaky: true };
		}
		return first;
	}

	async function checkOnce( check, round, pass ) {
		var url = withParam( check.url, 'wpcf_r', round + pass + Date.now() );
		if ( check.type === 'js' ) {
			return frameCheck( url, round );
		}
		var response = await fetch( url, { credentials: 'same-origin', cache: 'no-store', redirect: 'follow' } );
		var body = await response.text();
		if ( response.headers.get( 'X-Conflict-Finder-Round' ) === null ) {
			throw new Error( cacheMessage() );
		}
		var status = response.status;
		var broken = status >= 500 || /critical error on (this|your) website|Fatal error/i.test( body ) || body.trim() === '';
		var needle = ( check.text || '' ).toLowerCase();
		var hay = body.toLowerCase();
		var fail = broken;
		var note = broken ? __( 'The page returned an error.', 'wpankit-advanced-conflict-finder' ) : '';
		if ( check.type === 'text_missing' && ! broken ) {
			fail = hay.indexOf( needle ) === -1;
			/* translators: %s: text. */
			note = fail ? sprintf( __( '"%s" was missing.', 'wpankit-advanced-conflict-finder' ), check.text ) : '';
		} else if ( check.type === 'text_present' ) {
			fail = hay.indexOf( needle ) !== -1;
			/* translators: %s: text. */
			note = fail ? sprintf( __( '"%s" appeared on the page.', 'wpankit-advanced-conflict-finder' ), check.text ) : '';
		}
		return { fail: fail, status: status, js_errors: [], note: note };
	}

	function cacheMessage() {
		return __( 'The page came from a cache, so Conflict Finder could not test it. Clear your page cache or CDN, or exclude logged-in users from caching, then try again.', 'wpankit-advanced-conflict-finder' );
	}

	function frameCheck( url, round ) {
		return new Promise( function ( resolve, reject ) {
			var frame = el( 'iframe', { class: 'wpcf-frame', src: url, 'aria-hidden': 'true', tabindex: '-1', title: '' } );
			var timer = setTimeout( function () {
				frame.remove();
				resolve( { fail: true, status: 0, js_errors: [], note: __( 'The page did not finish loading in 30 seconds.', 'wpankit-advanced-conflict-finder' ) } );
			}, 30000 );
			frame.addEventListener( 'load', function () {
				clearTimeout( timer );
				// Give scripts that run after load a moment to fail.
				sleep( 2500 ).then( function () {
					var win;
					try {
						win = frame.contentWindow;
					} catch ( e ) {
						win = null;
					}
					var errors = win && win.__wpcfErrors;
					var seenRound = win && win.__wpcfRound;
					frame.remove();
					if ( ! errors ) {
						// No collector: the page broke before <head>, or was not ours.
						fetch( url, { credentials: 'same-origin', cache: 'no-store' } ).then( function ( response ) {
							if ( response.status >= 500 ) {
								resolve( { fail: true, status: response.status, js_errors: [], note: __( 'The page returned an error.', 'wpankit-advanced-conflict-finder' ) } );
							} else if ( response.headers.get( 'X-Conflict-Finder-Round' ) === null ) {
								reject( new Error( cacheMessage() ) );
							} else {
								resolve( { fail: false, status: response.status, js_errors: [], note: '' } );
							}
						}, reject );
						return;
					}
					if ( seenRound !== round ) {
						reject( new Error( cacheMessage() ) );
						return;
					}
					resolve( {
						fail: errors.length > 0,
						status: 200,
						js_errors: errors.slice( 0, 5 ),
						note: errors.length ? __( 'JavaScript errors on the page.', 'wpankit-advanced-conflict-finder' ) : '',
					} );
				} );
			} );
			document.body.appendChild( frame );
		} );
	}

	function manualCheck( state ) {
		return new Promise( function ( resolve ) {
			var url = withParam( state.check.url, 'wpcf_r', state.round + 'm' + Date.now() );
			var answer = function ( fail ) {
				return function () {
					resolve( { fail: fail, status: 0, js_errors: [], note: fail ? __( 'You saw the problem.', 'wpankit-advanced-conflict-finder' ) : '' } );
				};
			};
			runningView(
				state,
				el( 'div', { class: 'wpcf-manual' }, [
					el( 'p', { class: 'wpcf-question', text: __( 'Look at the page below. Is the problem still there?', 'wpankit-advanced-conflict-finder' ) } ),
					el( 'p', {}, [
						el( 'button', { type: 'button', class: 'button button-primary', text: __( 'Yes, still there', 'wpankit-advanced-conflict-finder' ), onClick: answer( true ) } ),
						' ',
						el( 'button', { type: 'button', class: 'button', text: __( 'No, it is gone', 'wpankit-advanced-conflict-finder' ), onClick: answer( false ) } ),
						' ',
						el( 'a', { href: url, target: '_blank', rel: 'noopener', text: __( 'Open in a new tab', 'wpankit-advanced-conflict-finder' ) } ),
					] ),
					el( 'iframe', { class: 'wpcf-preview', src: url, title: __( 'Page preview for this round', 'wpankit-advanced-conflict-finder' ) } ),
				] )
			);
		} );
	}

	// ---------------------------------------------------------------- report

	function reportView( report ) {
		var culprits = report.culprits || [];
		var names = culprits.map( function ( c ) {
			return c.name;
		} );
		var title;
		var lead;
		switch ( report.kind ) {
			case 'plugin':
				/* translators: %s: plugin name. */
				title = sprintf( __( 'Found it: %s', 'wpankit-advanced-conflict-finder' ), names[ 0 ] );
				lead = __( 'The problem shows when this plugin is on and goes away when it is off.', 'wpankit-advanced-conflict-finder' );
				break;
			case 'combination':
				title = __( 'Found it: these plugins clash', 'wpankit-advanced-conflict-finder' );
				lead = __( 'The problem only shows when all of these are on together. Each one works on its own.', 'wpankit-advanced-conflict-finder' );
				break;
			case 'theme':
				/* translators: %s: theme name. */
				title = sprintf( __( 'It is your theme: %s', 'wpankit-advanced-conflict-finder' ), report.theme );
				/* translators: %s: default theme name. */
				lead = sprintf( __( 'The problem goes away with %s. Your theme causes it, or clashes with one of your plugins. Ask the theme author for help.', 'wpankit-advanced-conflict-finder' ), report.default_theme );
				break;
			case 'not_plugins':
				title = __( 'It is not one of your plugins', 'wpankit-advanced-conflict-finder' );
				lead = __( 'The problem stays with every plugin off. Look at your theme, a must-use plugin or drop-in, the WordPress files, or your server.', 'wpankit-advanced-conflict-finder' );
				break;
			case 'not_reproduced':
				title = __( 'Conflict Finder could not see the problem', 'wpankit-advanced-conflict-finder' );
				lead = __( 'The check passed with all your plugins on. Check the page address and the text, or choose "I look at the page myself".', 'wpankit-advanced-conflict-finder' );
				break;
			default:
				title = __( 'The search stopped', 'wpankit-advanced-conflict-finder' );
				lead = __( 'The results kept changing, so no plugin is named. Try a check that fails every time.', 'wpankit-advanced-conflict-finder' );
		}

		var cards = culprits.map( function ( c ) {
			var links = [];
			if ( c.support ) {
				links.push( el( 'a', { class: 'button', href: c.support, target: '_blank', rel: 'noopener', text: __( 'Support forum', 'wpankit-advanced-conflict-finder' ) } ) );
				links.push( ' ' );
				links.push( el( 'a', { class: 'button', href: c.changelog, target: '_blank', rel: 'noopener', text: __( 'Changelog', 'wpankit-advanced-conflict-finder' ) } ) );
				links.push( ' ' );
			}
			links.push(
				el( 'button', {
					type: 'button',
					class: 'button button-secondary wpcf-danger',
					text: c.network ? __( 'Deactivate on every site', 'wpankit-advanced-conflict-finder' ) : __( 'Deactivate for everyone', 'wpankit-advanced-conflict-finder' ),
					onClick: function ( event ) {
						var question = c.network
							/* translators: %s: plugin name. */
							? sprintf( __( '%s is network active. Deactivate it on every site in the network? You can network-activate it again from Network Admin → Plugins.', 'wpankit-advanced-conflict-finder' ), c.name )
							/* translators: %s: plugin name. */
							: sprintf( __( 'Deactivate %s for the whole site? Visitors will see the site without it. You can activate it again from the Plugins screen.', 'wpankit-advanced-conflict-finder' ), c.name );
						if ( ! window.confirm( question ) ) {
							return;
						}
						event.target.disabled = true;
						api( { path: '/wpcf/v1/deactivate', method: 'POST', data: { plugins: [ c.basename ] } } ).then(
							function () {
								event.target.replaceWith( el( 'span', { class: 'wpcf-good', text: __( 'Deactivated', 'wpankit-advanced-conflict-finder' ) } ) );
							},
							function ( error ) {
								event.target.disabled = false;
								window.alert( apiError( error ) );
							}
						);
					},
				} )
			);
			return el( 'div', { class: 'wpcf-culprit' }, [
				el( 'h3', { text: c.name + ( c.version ? ' ' + c.version : '' ) } ),
				c.author ? el( 'p', { class: 'description', text: c.author } ) : null,
				el( 'p', {}, links ),
			] );
		} );

		show( [
			el( 'div', { class: 'wpcf-card wpcf-report wpcf-report--' + report.kind }, [
				el( 'h2', { text: title } ),
				el( 'p', { class: 'wpcf-lead', text: lead } ),
			].concat( cards, [
				evidenceBox( report.evidence ),
				el( 'p', {
					class: 'description',
					text: sprintf(
						/* translators: 1: rounds, 2: plugins tested, 3: check. */
						__( '%1$d rounds · %2$d plugins tested · Check: %3$s', 'wpankit-advanced-conflict-finder' ),
						report.rounds,
						report.tested,
						checkLabel( report.check.type )
					),
				} ),
				el( 'p', {}, [
					el( 'button', {
						type: 'button',
						class: 'button',
						text: __( 'Copy report for a support forum', 'wpankit-advanced-conflict-finder' ),
						onClick: function ( event ) {
							copy( reportText( report, title ), event.target );
						},
					} ),
					' ',
					el( 'button', {
						type: 'button',
						class: 'button button-primary',
						text: __( 'Start a new search', 'wpankit-advanced-conflict-finder' ),
						onClick: function () {
							api( { path: '/wpcf/v1/report', method: 'DELETE' } ).then( function () {
								setupView();
							} );
						},
					} ),
				] ),
			] ) ),
		] );
	}

	function evidenceBox( evidence ) {
		if ( ! evidence ) {
			return null;
		}
		var items = [];
		if ( evidence.fatal ) {
			items.push( el( 'li', {}, [ el( 'code', { text: evidence.fatal.message } ), ' ', el( 'span', { class: 'description', text: evidence.fatal.file + ':' + evidence.fatal.line } ) ] ) );
		}
		( evidence.js_errors || [] ).forEach( function ( message ) {
			items.push( el( 'li', {}, [ el( 'code', { text: message } ) ] ) );
		} );
		if ( ! items.length && evidence.note ) {
			items.push( el( 'li', { text: evidence.note } ) );
		}
		if ( ! items.length && evidence.status >= 500 ) {
			/* translators: %d: HTTP status. */
			items.push( el( 'li', { text: sprintf( __( 'The page returned HTTP %d.', 'wpankit-advanced-conflict-finder' ), evidence.status ) } ) );
		}
		if ( ! items.length ) {
			return null;
		}
		return el( 'div', { class: 'wpcf-evidence' }, [ el( 'h3', { text: __( 'What Conflict Finder saw', 'wpankit-advanced-conflict-finder' ) } ), el( 'ul', {}, items ) ] );
	}

	function reportText( report, title ) {
		var lines = [ 'Conflict Finder report', title ];
		( report.culprits || [] ).forEach( function ( c ) {
			lines.push( '- ' + c.name + ( c.version ? ' ' + c.version : '' ) );
		} );
		var path = '';
		try {
			path = new URL( report.check.url ).pathname;
		} catch ( e ) {}
		lines.push( 'Check: ' + checkLabel( report.check.type ) + ( path ? ' on ' + path : '' ) );
		var ev = report.evidence;
		if ( ev && ev.fatal ) {
			lines.push( 'Error: ' + ev.fatal.message + ' (' + ev.fatal.file + ':' + ev.fatal.line + ')' );
		}
		if ( ev && ev.js_errors && ev.js_errors.length ) {
			lines.push( 'JavaScript: ' + ev.js_errors.join( ' | ' ) );
		}
		lines.push( 'WordPress ' + report.wp + ', PHP ' + report.php + ', theme ' + report.theme );
		lines.push( report.tested + ' plugins tested in ' + report.rounds + ' rounds' + ( report.pinned && report.pinned.length ? ', kept on: ' + report.pinned.join( ', ' ) : '' ) );
		return lines.join( '\n' );
	}

	load();
} )();
