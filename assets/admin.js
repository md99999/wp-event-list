/**
 * WP Event List admin: reorder a campaign's items by drag and drop, or with
 * the up and down buttons, then save the whole order in one request.
 *
 * It only moves table rows and rewrites the hidden wpel_order[] inputs from
 * each row's data-item-id (digits only). The server checks the nonce, the
 * capability, the campaign owner and that the ids are exactly that
 * campaign's items. No HTML is built from data here.
 */
// Opening an item to edit (Edit link, or after a save): make sure the page ends
// up at the item form. The browser's own #wpel-item-form jump can be undone by
// content that loads after it (the Media Library scripts, admin notices), so
// scroll again once the page has finished loading. Reads only a fixed hash and
// fixed element ids; nothing from the URL is used beyond that comparison.
( function () {
	'use strict';

	if ( '#wpel-item-form' !== window.location.hash ) {
		return;
	}
	function go() {
		var heading = document.getElementById( 'wpel-item-form' );
		var field = document.getElementById( 'wpel-iname' );
		if ( heading ) {
			heading.scrollIntoView( { block: 'start' } );
		}
		if ( field && document.activeElement !== field ) {
			field.focus( { preventScroll: true } );
		}
	}
	if ( 'complete' === document.readyState ) {
		go();
	} else {
		window.addEventListener( 'load', go );
	}
}() );

( function () {
	'use strict';

	var table = document.getElementById( 'wpel-items-table' );
	var form = document.getElementById( 'wpel-order-form' );
	if ( ! table || ! form ) {
		return;
	}
	var body = table.tBodies[ 0 ];
	var inputs = document.getElementById( 'wpel-order-inputs' );
	var save = document.getElementById( 'wpel-order-save' );
	var status = document.getElementById( 'wpel-order-status' );
	var dragged = null;

	function rows() {
		return Array.prototype.filter.call( body.rows, function ( r ) {
			return r.classList.contains( 'wpel-item-row' ) && /^[0-9]{1,18}$/.test( r.getAttribute( 'data-item-id' ) || '' );
		} );
	}

	function changed() {
		while ( inputs.firstChild ) {
			inputs.removeChild( inputs.firstChild );
		}
		rows().forEach( function ( r, i ) {
			var input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = 'wpel_order[]';
			input.value = r.getAttribute( 'data-item-id' );
			inputs.appendChild( input );
			var pos = r.querySelector( '.wpel-pos' );
			if ( pos ) {
				pos.textContent = String( i + 1 );
			}
		} );
		save.disabled = false;
		status.textContent = status.getAttribute( 'data-changed' ) || '';
	}

	// Up and down buttons (keyboard and screen reader friendly).
	body.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( 'button.wpel-move' );
		if ( ! btn ) {
			return;
		}
		var row = btn.closest( 'tr' );
		if ( 'up' === btn.getAttribute( 'data-dir' ) && row.previousElementSibling ) {
			body.insertBefore( row, row.previousElementSibling );
		} else if ( 'down' === btn.getAttribute( 'data-dir' ) && row.nextElementSibling ) {
			body.insertBefore( row.nextElementSibling, row );
		} else {
			return;
		}
		btn.focus();
		changed();
	} );

	// Drag and drop: rows are draggable only by the handle.
	rows().forEach( function ( r ) {
		var handle = r.querySelector( '.wpel-handle' );
		if ( handle ) {
			handle.addEventListener( 'mousedown', function () {
				r.setAttribute( 'draggable', 'true' );
			} );
		}
		r.addEventListener( 'dragstart', function ( e ) {
			dragged = r;
			r.classList.add( 'wpel-dragging' );
			if ( e.dataTransfer ) {
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData( 'text/plain', '' );
			}
		} );
		r.addEventListener( 'dragend', function () {
			r.classList.remove( 'wpel-dragging' );
			r.removeAttribute( 'draggable' );
			if ( dragged ) {
				dragged = null;
				changed();
			}
		} );
		r.addEventListener( 'dragover', function ( e ) {
			if ( ! dragged || dragged === r ) {
				return;
			}
			e.preventDefault();
			var box = r.getBoundingClientRect();
			body.insertBefore( dragged, ( e.clientY - box.top ) > box.height / 2 ? r.nextElementSibling : r );
		} );
	} );

	document.addEventListener( 'mouseup', function () {
		rows().forEach( function ( r ) {
			if ( r !== dragged ) {
				r.removeAttribute( 'draggable' );
			}
		} );
	} );
}() );
