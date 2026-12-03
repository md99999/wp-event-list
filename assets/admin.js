/**
 * WP Event List admin: reorder a campaign's items by drag and drop, or with
 * the up and down buttons, then save the whole order in one request.
 *
 * It only moves table rows and rewrites the hidden wpel_order[] inputs from
 * each row's data-item-id (digits only). The server checks the nonce, the
 * capability, the campaign owner and that the ids are exactly that
 * campaign's items. No HTML is built from data here.
 */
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
