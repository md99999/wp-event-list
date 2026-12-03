/**
 * WP Event List admin: "Browse Media Library" buttons for the image and
 * Event Details URL fields. Opens the WordPress media window (wp.media) and
 * copies the chosen file's address into the field. Typing an address by hand
 * still works, and the server validates every address whichever way it was
 * entered (https only, no credentials, no unsafe characters).
 *
 * Loaded only for users who can upload files. It reads the target field id
 * and the kind of file from the button's data attributes, accepts only the
 * known field ids and kinds, never builds HTML, and writes messages with
 * textContent.
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.wp.media ) {
		return;
	}
	/** Fields a button may fill (fixed list) and the kinds of file it may offer. */
	var TARGETS = [ 'wpel-cimg', 'wpel-cinfo', 'wpel-iimg' ];
	var KINDS = [ 'image', 'any' ];
	var MAX_LEN = 2048;

	function note( button, text ) {
		var el = document.getElementById( button.getAttribute( 'aria-describedby' ) || '' );
		if ( el ) {
			el.textContent = text || '';
		}
	}

	/**
	 * The address to put in the field, or '' when it cannot be used. A
	 * same-site http:// address is upgraded to https:// only when this admin
	 * page itself is on https, so the site is known to serve https.
	 */
	function usable( raw ) {
		var u;
		if ( typeof raw !== 'string' || raw.length === 0 || raw.length > MAX_LEN ) {
			return '';
		}
		try {
			u = new URL( raw );
		} catch ( e ) {
			return '';
		}
		if ( u.username || u.password ) {
			return '';
		}
		if ( u.protocol === 'http:' && window.location.protocol === 'https:' && u.host === window.location.host ) {
			u.protocol = 'https:';
		}
		return u.protocol === 'https:' ? u.href : '';
	}

	function open( button ) {
		var target = button.getAttribute( 'data-target' ) || '';
		var kind = button.getAttribute( 'data-kind' ) || '';
		var field = TARGETS.indexOf( target ) >= 0 ? document.getElementById( target ) : null;
		if ( ! field || KINDS.indexOf( kind ) < 0 ) {
			return;
		}
		var options = {
			title: button.getAttribute( 'data-title' ) || '',
			button: { text: button.getAttribute( 'data-choose' ) || '' },
			multiple: false
		};
		if ( kind === 'image' ) {
			options.library = { type: 'image' };
		}
		var frame = window.wp.media( options );
		frame.on( 'select', function () {
			var picked = frame.state().get( 'selection' ).first();
			var raw = picked ? String( picked.get( 'url' ) || '' ) : '';
			if ( kind === 'image' && picked && picked.get( 'type' ) !== 'image' ) {
				note( button, button.getAttribute( 'data-not-image' ) );
				return;
			}
			var url = usable( raw );
			if ( ! url ) {
				note( button, button.getAttribute( 'data-not-https' ) );
				return;
			}
			field.value = url;
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			note( button, '' );
			field.focus();
		} );
		frame.open();
	}

	document.addEventListener( 'click', function ( e ) {
		var button = e.target && e.target.closest ? e.target.closest( 'button.wpel-media' ) : null;
		if ( button ) {
			e.preventDefault();
			open( button );
		}
	} );
}() );
