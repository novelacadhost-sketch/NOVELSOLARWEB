/* NovelSolar Forms - sends each form with fetch() and shows the result in place. */
( function () {
	'use strict';

	var MAX_BYTES = 8 * 1024 * 1024;
	var PHONE = '08122615555';

	function $( sel, root ) { return ( root || document ).querySelector( sel ); }
	function $$( sel, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) ); }

	function clearErrors( form ) {
		$$( '.nsf-error', form ).forEach( function ( p ) { p.hidden = true; p.textContent = ''; } );
		$$( '.nsf-field', form ).forEach( function ( f ) { f.classList.remove( 'nsf-invalid' ); } );
	}

	function showError( form, key, message ) {
		var field = $( '.nsf-field[data-key="' + key + '"]', form );
		var p = $( '#nsf-err-' + key, form );
		if ( field ) { field.classList.add( 'nsf-invalid' ); }
		if ( p ) { p.textContent = message; p.hidden = false; }
	}

	function status( form, message, kind ) {
		var s = $( '.nsf-status', form );
		s.textContent = message || '';
		s.className = 'nsf-status' + ( kind ? ' nsf-status-' + kind : '' );
	}

	function loadToken( form ) {
		var id = form.getAttribute( 'data-form' );
		return fetch( NSF.rest + 'token?form=' + encodeURIComponent( id ) + '&_=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( j ) {
				form.elements.nsf_t.value = j.t || '';
				form.elements.nsf_s.value = j.s || '';
			} )
			.catch( function () { /* the submit handler retries once */ } );
	}

	function filesTooBig( form ) {
		var bad = null;
		$$( 'input[type=file]', form ).forEach( function ( input ) {
			var key = input.closest( '.nsf-field' ).getAttribute( 'data-key' );
			var max = parseInt( input.getAttribute( 'data-max' ), 10 ) || 1;
			if ( input.files.length > max ) {
				showError( form, key, 'Please attach no more than ' + max + ' file' + ( max === 1 ? '' : 's' ) + '.' );
				bad = bad || input;
			}
			Array.prototype.forEach.call( input.files, function ( f ) {
				if ( f.size > MAX_BYTES ) {
					showError( form, key, '"' + f.name + '" is too large. The limit is 8 MB per file.' );
					bad = bad || input;
				}
			} );
		} );
		return bad;
	}

	function submit( form, retried ) {
		var button = $( '.nsf-submit', form );
		clearErrors( form );
		status( form, '' );

		var bigFile = filesTooBig( form );
		if ( bigFile ) { bigFile.focus(); return; }

		if ( ! form.elements.nsf_t.value ) {
			loadToken( form ).then( function () {
				if ( ! form.elements.nsf_t.value && retried ) {
					status( form, 'Sorry, we could not send that. Please check your connection or call us on ' + PHONE + '.', 'error' );
					return;
				}
				submit( form, true );
			} );
			return;
		}

		button.disabled = true;
		form.classList.add( 'nsf-sending' );
		status( form, 'Sending...', 'info' );

		fetch( NSF.rest + 'submit/' + encodeURIComponent( form.getAttribute( 'data-form' ) ), {
			method: 'POST',
			body: new FormData( form ),
			credentials: 'same-origin'
		} )
			.then( function ( r ) { return r.json().then( function ( j ) { return { code: r.status, body: j }; } ); } )
			.then( function ( res ) {
				form.classList.remove( 'nsf-sending' );
				if ( res.body && res.body.ok ) {
					var done = document.createElement( 'div' );
					done.className = 'nsf-done';
					done.setAttribute( 'role', 'status' );
					done.tabIndex = -1;
					done.textContent = res.body.message;
					form.parentNode.replaceChild( done, form );
					done.focus();
					return;
				}
				button.disabled = false;
				var errs = ( res.body && res.body.errors ) || {};
				var first = null;
				Object.keys( errs ).forEach( function ( k ) {
					showError( form, k, errs[ k ] );
					first = first || k;
				} );
				status( form, ( res.body && res.body.message ) || 'Something went wrong. Please try again.', 'error' );
				if ( first ) {
					var el = $( '.nsf-field[data-key="' + first + '"] input, .nsf-field[data-key="' + first + '"] textarea', form );
					if ( el ) { el.focus(); }
				}
				// A stale token is the one error worth refreshing for the next attempt.
				if ( res.code === 400 ) {
					form.elements.nsf_t.value = '';
					loadToken( form );
				}
			} )
			.catch( function () {
				form.classList.remove( 'nsf-sending' );
				button.disabled = false;
				status( form, 'Sorry, we could not send that. Please check your connection or call us on ' + PHONE + '.', 'error' );
			} );
	}

	function init() {
		$$( 'form.nsf-form' ).forEach( function ( form ) {
			loadToken( form );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				submit( form, false );
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
