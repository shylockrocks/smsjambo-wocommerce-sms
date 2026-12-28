/* SmsJambo SMS for WooCommerce: settings buttons, order SMS box, character counter. */
( function ( $ ) {
	'use strict';
	var cfg = window.smsjamboWc || {};
	var t = cfg.i18n || {};

	// Our own strings go in as text; messages from the server are already HTML-escaped.
	function show( $el, ok, text ) {
		$el.text( text ).toggleClass( 'is-ok', !! ok ).toggleClass( 'is-bad', ! ok );
	}
	function showReply( $el, ok, html ) {
		$el.html( html ).toggleClass( 'is-ok', !! ok ).toggleClass( 'is-bad', ! ok );
	}

	function call( action, data, $button, $result ) {
		$button.prop( 'disabled', true );
		$result.removeClass( 'is-ok is-bad' ).text( t.working );
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data ) )
			.done( function ( r ) {
				if ( r && r.data && r.data.message ) {
					showReply( $result, r.success, r.data.message );
				} else {
					show( $result, false, t.failed );
				}
			} )
			.fail( function ( xhr ) {
				var r = xhr.responseJSON;
				if ( r && r.data && r.data.message ) {
					showReply( $result, false, r.data.message );
				} else {
					show( $result, false, t.failed );
				}
			} )
			.always( function () {
				$button.prop( 'disabled', false );
			} );
	}

	// Settings: balance check and test SMS.
	$( document ).on( 'click', '[data-smsjambo-check]', function () {
		call( 'smsjambo_wc_check', {}, $( this ), $( '[data-smsjambo-check-result]' ) );
	} );
	$( document ).on( 'click', '[data-smsjambo-test]', function () {
		var number = $.trim( $( '[data-smsjambo-test-number]' ).val() );
		var $result = $( '[data-smsjambo-test-result]' );
		if ( ! number ) {
			show( $result, false, t.noNumber );
			return;
		}
		if ( window.confirm( ( t.confirmTest || '%s' ).replace( '%s', number ) ) ) {
			call( 'smsjambo_wc_test', { number: number }, $( this ), $result );
		}
	} );

	// Order page: send a message to the customer.
	$( document ).on( 'click', '[data-smsjambo-order-send]', function () {
		var $box = $( this ).closest( '.smsjambo-order-box' );
		var $text = $box.find( 'textarea' );
		var $result = $box.find( '[data-smsjambo-order-result]' );
		if ( ! $.trim( $text.val() ) ) {
			show( $result, false, t.noMessage );
			return;
		}
		call( 'smsjambo_wc_order_sms', { order: $box.data( 'order' ), message: $text.val() }, $( this ), $result ).done( function ( r ) {
			if ( r && r.success ) {
				$text.val( '' ).trigger( 'input' );
			}
		} );
	} );

	// Characters and SMS parts under each message box (160 per SMS, 153 per part when longer).
	function count( el ) {
		var n = el.value.length;
		var parts = n === 0 ? 0 : n <= 160 ? 1 : Math.ceil( n / 153 );
		$( el ).next( '.smsjambo-counter' ).text(
			( t.counter || '%1$d / %2$d' ).replace( '%1$d', n ).replace( '%2$d', parts )
		);
	}
	$( function () {
		$( 'textarea.smsjambo-message' ).each( function () {
			$( this ).after( '<span class="smsjambo-counter"></span>' );
			count( this );
		} );
	} );
	$( document ).on( 'input', 'textarea.smsjambo-message', function () {
		count( this );
	} );
} )( jQuery );
