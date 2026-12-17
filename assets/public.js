/**
 * WP Event List public forms (Sign Up and Sign up to Attend): stop a double
 * click or a second Enter from sending the same form twice. After the first
 * submit the Submit button is disabled and marked busy, and any further
 * submit of that form is cancelled until the page changes.
 *
 * Convenience only: the server is what enforces one sign-up per person
 * (WPEL_Duplicates), because a request can reach it more than once whatever
 * the browser does. Reads no data from the page or the URL and builds no HTML.
 */
( function () {
	'use strict';

	function lock( form ) {
		var buttons = form.querySelectorAll( 'button[type="submit"], input[type="submit"]' );
		var i;
		form.setAttribute( 'aria-busy', 'true' );
		for ( i = 0; i < buttons.length; i++ ) {
			buttons[ i ].disabled = true;
			buttons[ i ].setAttribute( 'aria-disabled', 'true' );
		}
	}

	function unlock( form ) {
		var buttons = form.querySelectorAll( 'button[type="submit"], input[type="submit"]' );
		var i;
		form.removeAttribute( 'data-wpel-sent' );
		form.removeAttribute( 'aria-busy' );
		for ( i = 0; i < buttons.length; i++ ) {
			buttons[ i ].disabled = false;
			buttons[ i ].removeAttribute( 'aria-disabled' );
		}
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.classList || ! form.classList.contains( 'wpel-form' ) ) {
			return;
		}
		if ( event.defaultPrevented ) {
			return; // Another script (a CAPTCHA, say) stopped this submit; leave the button usable.
		}
		if ( '1' === form.getAttribute( 'data-wpel-sent' ) ) {
			event.preventDefault();
			return;
		}
		form.setAttribute( 'data-wpel-sent', '1' );
		// Disable after this tick, so the browser still sends the clicked button.
		window.setTimeout( function () {
			lock( form );
		}, 0 );
	} );

	// Back button: a page restored from the browser cache must be usable again.
	window.addEventListener( 'pageshow', function ( event ) {
		var forms, i;
		if ( ! event.persisted ) {
			return;
		}
		forms = document.querySelectorAll( 'form.wpel-form' );
		for ( i = 0; i < forms.length; i++ ) {
			unlock( forms[ i ] );
		}
	} );
}() );
