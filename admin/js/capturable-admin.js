/**
 * Capturable admin behavior: connection test, photo/video generation, and
 * status refresh. All calls go through admin-ajax with a nonce.
 */
( function ( $ ) {
	'use strict';

	if ( typeof window.capturableAdmin === 'undefined' ) {
		return;
	}
	var cfg = window.capturableAdmin;

	function post( action, data ) {
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data || {} ) );
	}

	function setMessage( text, isError ) {
		var $box = $( '#capturable-metabox-message' );
		$box
			.text( text )
			.removeClass( 'capturable-msg-error capturable-msg-ok' )
			.addClass( isError ? 'capturable-msg-error' : 'capturable-msg-ok' );
	}

	// ── Dashboard: connection test ─────────────────────────────────────────
	$( document ).on( 'click', '#capturable-test-connection', function () {
		var $btn = $( this );
		var $out = $( '#capturable-connection-result' );
		$btn.prop( 'disabled', true );
		$out.text( cfg.i18n.working );

		post( 'capturable_test_connection' )
			.done( function ( res ) {
				if ( res && res.success ) {
					$out.text( cfg.i18n.connected + ( res.data.planName ? ' — ' + res.data.planName : '' ) );
				} else {
					$out.text( ( res && res.data && res.data.message ) || cfg.i18n.error );
				}
			} )
			.fail( function () {
				$out.text( cfg.i18n.error );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	} );

	// ── Product editor meta box ────────────────────────────────────────────
	function productId() {
		return $( '.capturable-metabox' ).data( 'product-id' );
	}

	$( document ).on( 'click', '#capturable-generate-photos', function () {
		var $btn = $( this );
		$btn.prop( 'disabled', true );
		setMessage( cfg.i18n.working, false );

		post( 'capturable_generate_photos', {
			product_id: productId(),
			prompt: $( '#capturable-photo-prompt' ).val(),
			count: $( '#capturable-photo-count' ).val(),
			aspect_ratio: $( '#capturable-aspect-ratio' ).val()
		} )
			.done( function ( res ) {
				if ( res && res.success ) {
					setMessage( cfg.i18n.queued, false );
				} else {
					setMessage( ( res && res.data && res.data.message ) || cfg.i18n.error, true );
				}
			} )
			.fail( function () {
				setMessage( cfg.i18n.error, true );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	} );

	$( document ).on( 'click', '#capturable-generate-video', function () {
		var $btn = $( this );
		$btn.prop( 'disabled', true );
		setMessage( cfg.i18n.working, false );

		post( 'capturable_generate_video', {
			product_id: productId(),
			prompt: $( '#capturable-video-prompt' ).val(),
			aspect_ratio: $( '#capturable-aspect-ratio' ).val()
		} )
			.done( function ( res ) {
				if ( res && res.success ) {
					setMessage( cfg.i18n.queued, false );
				} else {
					setMessage( ( res && res.data && res.data.message ) || cfg.i18n.error, true );
				}
			} )
			.fail( function () {
				setMessage( cfg.i18n.error, true );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	} );

	$( document ).on( 'click', '#capturable-refresh-status', function () {
		var $btn = $( this );
		$btn.prop( 'disabled', true );

		post( 'capturable_refresh_status', { product_id: productId() } )
			.done( function ( res ) {
				if ( res && res.success ) {
					window.location.reload();
				} else {
					setMessage( ( res && res.data && res.data.message ) || cfg.i18n.error, true );
					$btn.prop( 'disabled', false );
				}
			} )
			.fail( function () {
				setMessage( cfg.i18n.error, true );
				$btn.prop( 'disabled', false );
			} );
	} );
} )( jQuery );
