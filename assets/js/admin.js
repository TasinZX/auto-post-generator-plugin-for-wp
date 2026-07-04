/**
 * Cerneo AI Publisher — admin scripts.
 * Dependency-free. Talks to admin-ajax.php with a nonce.
 */
( function () {
	'use strict';

	var cfg = window.CerneoAdmin || {};
	var i18n = cfg.i18n || {};

	// Publish Now: reveal the "working" hint and lock the button so a long
	// synchronous generation isn't double-submitted.
	( function initPublishNow() {
		var btn = document.getElementById( 'cerneo-publish-now-btn' );
		if ( ! btn ) {
			return;
		}
		var form = btn.closest( 'form' );
		if ( ! form ) {
			return;
		}
		form.addEventListener( 'submit', function () {
			btn.disabled = true;
			btn.textContent = i18n.generating || 'Generating…';
			var wait = form.querySelector( '.cerneo-publish-now__wait' );
			if ( wait ) {
				wait.hidden = false;
			}
		} );
	}() );

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce || '' );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} ).then( function ( res ) {
			return res.json();
		} );
	}

	function setResult( el, message, ok ) {
		if ( ! el ) {
			return;
		}
		el.textContent = message;
		el.classList.remove( 'is-ok', 'is-error' );
		el.classList.add( ok ? 'is-ok' : 'is-error' );
	}

	function onClick( id, handler ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.addEventListener( 'click', handler );
		}
	}

	/* --------------------------------------------------------------------
	 * Live activity polling
	 * ----------------------------------------------------------------- */

	function startPolling() {
		var container = document.getElementById( 'cerneo-activity' );
		if ( ! container ) {
			return;
		}

		var interval = null;

		function tick() {
			post( 'cerneo_jobs_status', {} ).then( function ( r ) {
				if ( ! r || ! r.success ) {
					return;
				}
				container.innerHTML = r.data.html;
				if ( ! r.data.active && interval ) {
					clearInterval( interval );
					interval = null;
				}
			} ).catch( function () {
				// Network hiccup: keep polling; the next tick may succeed.
			} );
		}

		if ( container.dataset.active === '1' ) {
			interval = setInterval( tick, 4000 );
		}
	}

	/* --------------------------------------------------------------------
	 * Handlers
	 * ----------------------------------------------------------------- */

	document.addEventListener( 'DOMContentLoaded', function () {
		startPolling();

		// Home: suggest topics into the textarea.
		onClick( 'cerneo-suggest', function ( e ) {
			e.preventDefault();
			var btn = e.currentTarget;
			var out = document.getElementById( 'cerneo-suggest-result' );
			var ta = document.getElementById( 'cerneo-keywords' );

			btn.disabled = true;
			setResult( out, i18n.suggesting || 'Thinking…', true );

			post( 'cerneo_suggest_topics', {} ).then( function ( r ) {
				btn.disabled = false;
				if ( r && r.success && ta ) {
					var current = ta.value.replace( /\s+$/, '' );
					ta.value = ( current ? current + '\n' : '' ) + r.data.topics.join( '\n' );
					setResult( out, ( i18n.suggested || 'Added' ) + ' ' + r.data.topics.length, true );
					ta.focus();
				} else {
					setResult( out, ( r && r.data && r.data.message ) || i18n.error, false );
				}
			} ).catch( function () {
				btn.disabled = false;
				setResult( out, i18n.error || 'Error', false );
			} );
		} );

		// Settings: test connection (uses the typed key if present).
		onClick( 'cerneo-test-connection', function ( e ) {
			e.preventDefault();
			var out = document.getElementById( 'cerneo-connection-result' );
			var keyField = document.getElementById( 'cerneo-api-key' );

			setResult( out, i18n.testing || 'Testing…', true );
			post( 'cerneo_test_connection', { api_key: keyField ? keyField.value : '' } ).then( function ( r ) {
				if ( r && r.success ) {
					setResult( out, r.data.message, true );
					if ( keyField && keyField.value ) {
						keyField.value = '';
						keyField.placeholder = '••••••••';
					}
				} else {
					setResult( out, ( r && r.data && r.data.message ) || i18n.error, false );
				}
			} ).catch( function () {
				setResult( out, i18n.error || 'Error', false );
			} );
		} );

		// Settings: refresh model lists.
		onClick( 'cerneo-refresh-models', function ( e ) {
			e.preventDefault();
			var out = document.getElementById( 'cerneo-models-result' );
			setResult( out, i18n.refreshing || 'Refreshing…', true );
			post( 'cerneo_refresh_models', {} ).then( function ( r ) {
				if ( r && r.success ) {
					fillSelect( 'cerneo-text-model', r.data.text );
					fillSelect( 'cerneo-image-model', r.data.image );
					setResult( out, ( i18n.modelsUpdated || 'Model list updated' ), true );
				} else {
					setResult( out, ( r && r.data && r.data.message ) || i18n.error, false );
				}
			} ).catch( function () {
				setResult( out, i18n.error || 'Error', false );
			} );
		} );
	} );

	function fillSelect( id, options ) {
		var sel = document.getElementById( id );
		if ( ! sel || ! options ) {
			return;
		}
		var current = sel.value;
		var placeholder = sel.options.length ? sel.options[ 0 ].cloneNode( true ) : null;

		sel.innerHTML = '';
		if ( placeholder ) {
			sel.appendChild( placeholder );
		}
		options.forEach( function ( modelId ) {
			var opt = document.createElement( 'option' );
			opt.value = modelId;
			opt.textContent = modelId;
			if ( modelId === current ) {
				opt.selected = true;
			}
			sel.appendChild( opt );
		} );
	}
}() );
