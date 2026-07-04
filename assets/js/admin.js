/**
 * Cerneo AI Publisher — admin scripts.
 * Dependency-free. Talks to admin-ajax.php with a nonce.
 */
( function () {
	'use strict';

	var cfg = window.CerneoAdmin || {};
	var i18n = cfg.i18n || {};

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

	function esc( value ) {
		var d = document.createElement( 'div' );
		d.textContent = value == null ? '' : String( value );
		return d.innerHTML;
	}

	/* --------------------------------------------------------------------
	 * Publish Now — live, step-by-step generation over AJAX (no reload)
	 * ----------------------------------------------------------------- */

	( function initPublishNow() {
		var form = document.getElementById( 'cerneo-publish-now-form' );
		if ( ! form ) {
			return;
		}

		var btn = document.getElementById( 'cerneo-publish-now-btn' );
		var topicInput = document.getElementById( 'cerneo-topic-now' );
		var progress = document.getElementById( 'cerneo-progress' );
		var stepsEl = document.getElementById( 'cerneo-steps' );
		var fill = document.getElementById( 'cerneo-progress-fill' );
		var resultEl = document.getElementById( 'cerneo-result' );
		var btnLabel = btn ? btn.textContent : '';
		var running = false;

		form.addEventListener( 'submit', function ( e ) {
			// Progressive enhancement: with JS we run it live instead of reloading.
			e.preventDefault();
			if ( running ) {
				return;
			}
			var topic = ( topicInput.value || '' ).trim();
			if ( ! topic ) {
				topicInput.focus();
				return;
			}
			var mode = 'publish';
			var checked = form.querySelector( 'input[name="cerneo_now_mode"]:checked' );
			if ( checked ) {
				mode = checked.value;
			}
			start( topic, mode );
		} );

		function start( topic, mode ) {
			running = true;
			if ( btn ) {
				btn.disabled = true;
				btn.textContent = i18n.generating || 'Generating…';
			}
			resultEl.hidden = true;
			resultEl.innerHTML = '';
			resultEl.className = 'cerneo-result';
			progress.hidden = false;
			stepsEl.innerHTML = '';
			fill.style.width = '0%';

			post( 'cerneo_publish_now_start', { topic: topic, mode: mode } ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					return fail( ( res && res.data && res.data.message ) || ( i18n.error || 'Error' ), '' );
				}
				renderSteps( res.data.steps );
				if ( res.data.steps[ 0 ] ) {
					setState( res.data.steps[ 0 ].key, 'active' );
				}
				loop( res.data.job_id, res.data.steps );
			} ).catch( function () {
				fail( i18n.error || 'Something went wrong. Please try again.', '' );
			} );
		}

		function loop( jobId, steps ) {
			post( 'cerneo_publish_now_step', { job_id: jobId } ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					var data = ( res && res.data ) || {};
					if ( data.statuses ) {
						applyStatuses( data.statuses );
					}
					return fail( data.message || ( i18n.error || 'Error' ), stepLabel( steps, data.stage ) );
				}
				var d = res.data;
				applyStatuses( d.statuses );
				updateBar( d.statuses, steps.length );
				if ( d.done ) {
					return succeed( d.result );
				}
				var next = nextPending( d.statuses, steps );
				if ( next ) {
					setState( next, 'active' );
				}
				loop( jobId, steps );
			} ).catch( function () {
				fail( i18n.error || 'Something went wrong. Please try again.', '' );
			} );
		}

		function renderSteps( steps ) {
			stepsEl.innerHTML = '';
			( steps || [] ).forEach( function ( s ) {
				var li = document.createElement( 'li' );
				li.className = 'cerneo-step is-pending';
				li.setAttribute( 'data-key', s.key );
				li.innerHTML = '<span class="cerneo-step__icon" aria-hidden="true"></span><span class="cerneo-step__label"></span>';
				li.querySelector( '.cerneo-step__label' ).textContent = s.label;
				stepsEl.appendChild( li );
			} );
		}

		function setState( key, state ) {
			var el = stepsEl.querySelector( '[data-key="' + key + '"]' );
			if ( ! el ) {
				return;
			}
			el.classList.remove( 'is-pending', 'is-active', 'is-done', 'is-failed' );
			el.classList.add( 'is-' + state );
		}

		function applyStatuses( statuses ) {
			Object.keys( statuses || {} ).forEach( function ( key ) {
				var st = statuses[ key ];
				if ( 'completed' === st ) {
					setState( key, 'done' );
				} else if ( 'failed' === st ) {
					setState( key, 'failed' );
				} else if ( 'running' === st ) {
					setState( key, 'active' );
				}
			} );
		}

		function nextPending( statuses, steps ) {
			for ( var i = 0; i < steps.length; i++ ) {
				if ( 'completed' !== statuses[ steps[ i ].key ] ) {
					return steps[ i ].key;
				}
			}
			return null;
		}

		function updateBar( statuses, total ) {
			var done = 0;
			Object.keys( statuses || {} ).forEach( function ( k ) {
				if ( 'completed' === statuses[ k ] ) {
					done++;
				}
			} );
			fill.style.width = ( total ? Math.round( ( done / total ) * 100 ) : 0 ) + '%';
		}

		function stepLabel( steps, key ) {
			if ( ! key ) {
				return '';
			}
			for ( var i = 0; i < steps.length; i++ ) {
				if ( steps[ i ].key === key ) {
					return steps[ i ].label;
				}
			}
			return '';
		}

		function succeed( result ) {
			running = false;
			resetBtn();
			fill.style.width = '100%';
			result = result || {};

			// "complete" = every required completeness check passed. When it did
			// not, the post was deliberately held as a draft instead of published.
			var held = ( false === result.complete ) || ! result.published;
			var ok = result.published && false !== result.complete;

			var heading;
			if ( ok ) {
				heading = i18n.published || 'Post published successfully!';
			} else if ( false === result.complete ) {
				heading = i18n.heldReview || 'Held as draft — some checks did not pass';
			} else {
				heading = i18n.draftSaved || 'Draft saved successfully!';
			}

			var rows = '';
			rows += '<div class="cerneo-result__row"><span>' + esc( i18n.titleLabel || 'Title' ) + '</span><strong>' + esc( result.title ) + '</strong></div>';
			if ( result.when ) {
				rows += '<div class="cerneo-result__row"><span>' + esc( i18n.timeLabel || 'Time' ) + '</span><strong>' + esc( result.when ) + '</strong></div>';
			}
			if ( result.seo_score ) {
				rows += '<div class="cerneo-result__row"><span>' + esc( i18n.seoLabel || 'SEO score' ) + '</span><strong>' + esc( result.seo_score ) + '/100</strong></div>';
			}

			var actions = '';
			if ( result.published && result.view_url ) {
				actions += '<a class="cerneo-btn cerneo-btn--primary" target="_blank" rel="noopener" href="' + esc( result.view_url ) + '">' + esc( i18n.viewPost || 'View Post' ) + '</a>';
			}
			if ( result.edit_url ) {
				actions += '<a class="cerneo-btn cerneo-btn--ghost" href="' + esc( result.edit_url ) + '">' + esc( i18n.editPost || 'Edit Post' ) + '</a>';
			}

			resultEl.className = 'cerneo-result ' + ( ok ? 'cerneo-result--ok' : 'cerneo-result--warn' );
			resultEl.innerHTML =
				'<div class="cerneo-result__icon" aria-hidden="true">' + ( ok ? '✓' : '!' ) + '</div>' +
				'<div class="cerneo-result__body">' +
					'<div class="cerneo-result__head">' + esc( heading ) + '</div>' +
					'<div class="cerneo-result__rows">' + rows + '</div>' +
					checklistHtml( result.checklist ) +
					'<div class="cerneo-result__actions">' + actions + '</div>' +
				'</div>';
			resultEl.hidden = false;
		}

		function checklistHtml( items ) {
			if ( ! items || ! items.length ) {
				return '';
			}
			var lis = '';
			items.forEach( function ( it ) {
				var mark = '✓';
				var cls = 'pass';
				if ( 'fail' === it.status ) { mark = '✕'; cls = 'fail'; }
				else if ( 'warn' === it.status ) { mark = '–'; cls = 'warn'; }
				var note = it.note ? ' <em>' + esc( it.note ) + '</em>' : '';
				lis += '<li class="cerneo-check cerneo-check--' + cls + '"><span class="cerneo-check__mark" aria-hidden="true">' + mark + '</span>' + esc( it.label ) + note + '</li>';
			} );
			return '<ul class="cerneo-checklist">' + lis + '</ul>';
		}

		function fail( message, stageLabel ) {
			running = false;
			resetBtn();
			var where = stageLabel ? ( '<div class="cerneo-result__row"><span>' + esc( i18n.failedAt || 'Failed at' ) + '</span><strong>' + esc( stageLabel ) + '</strong></div>' ) : '';
			resultEl.className = 'cerneo-result cerneo-result--error';
			resultEl.innerHTML =
				'<div class="cerneo-result__icon" aria-hidden="true">!</div>' +
				'<div class="cerneo-result__body">' +
					'<div class="cerneo-result__head">' + esc( i18n.failedHead || 'Generation failed' ) + '</div>' +
					where +
					'<div class="cerneo-result__msg">' + esc( message ) + '</div>' +
				'</div>';
			resultEl.hidden = false;
		}

		function resetBtn() {
			if ( btn ) {
				btn.disabled = false;
				btn.textContent = btnLabel;
			}
		}
	}() );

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
