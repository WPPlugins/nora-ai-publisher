/* global jQuery, norapAdmin */
( function ( $ ) {
	'use strict';

	$( function () {
		var $settingsForm = $( '#norap-settings-form' );
		var $saveStatus = $( '#norap-save-status' );
		var $generateBtn = $( '#norap-generate-now' );
		var $generateStatus = $( '#norap-generate-status' );
		var $retryBtn = $( '#norap-retry-registration' );
		var $retryResult = $( '#norap-retry-result' );

		function setStatus( $el, text, isError ) {
			$el.text( text );
			$el.toggleClass( 'norap-error', !! isError );
			$el.toggleClass( 'norap-success', ! isError );
		}

		// Resolves when the settings are saved, rejects with the reason otherwise.
		function saveSettings() {
			var deferred = $.Deferred();
			var data = $settingsForm.serializeArray();
			data.push( { name: 'action', value: 'norap_save_settings' } );
			data.push( { name: 'nonce', value: norapAdmin.nonce } );

			setStatus( $saveStatus, 'Saving…', false );

			$.post( norapAdmin.ajaxUrl, $.param( data ) )
				.done( function ( response ) {
					if ( response && response.success ) {
						var message = response.data.message || 'Saved.';
						if ( response.data.notes && response.data.notes.length ) {
							message += ' (' + response.data.notes.join( ' ' ) + ')';
						}
						setStatus( $saveStatus, message, false );
						deferred.resolve();
					} else {
						var error = ( response && response.data && response.data.message ) || 'Save failed.';
						setStatus( $saveStatus, error, true );
						deferred.reject( error );
					}
				} )
				.fail( function () {
					var error = 'Save failed, could not reach the server.';
					setStatus( $saveStatus, error, true );
					deferred.reject( error );
				} );

			return deferred.promise();
		}

		if ( $settingsForm.length ) {
			$settingsForm.on( 'submit', function ( e ) {
				e.preventDefault();
				saveSettings();
			} );
		}

		if ( $generateBtn.length ) {
			$generateBtn.on( 'click', function () {
				$generateBtn.prop( 'disabled', true );
				setStatus( $generateStatus, 'Saving your settings…', false );

				// Save first, so the article follows what is on screen now.
				saveSettings()
					.fail( function ( error ) {
						setStatus( $generateStatus, error, true );
						$generateBtn.prop( 'disabled', false );
					} )
					.done( function () {
						setStatus( $generateStatus, 'Generating… this can take up to 2 minutes.', false );

						$.post( norapAdmin.ajaxUrl, {
							action: 'norap_generate_now',
							nonce: norapAdmin.nonce,
						} )
							.done( function ( response ) {
								if ( response && response.success ) {
									setStatus( $generateStatus, response.data.message || 'Done.', false );
								} else {
									setStatus( $generateStatus, ( response && response.data && response.data.message ) || 'Generation failed.', true );
								}
							} )
							.fail( function () {
								setStatus( $generateStatus, 'Request timed out or failed, the post may still be publishing in the background.', true );
							} )
							.always( function () {
								$generateBtn.prop( 'disabled', false );
							} );
					} );
			} );
		}

		// The weekday boxes only matter for "On the days I choose".
		var $scheduleDays = $( '#norap-schedule-days' );
		function toggleScheduleDays() {
			$scheduleDays.toggle( 'days' === $( 'input[name="scheduleMode"]:checked' ).val() );
		}
		$( 'input[name="scheduleMode"]' ).on( 'change', toggleScheduleDays );
		toggleScheduleDays();

		var $upgradeStatus = $( '#norap-upgrade-status' );
		$( '.norap-upgrade-btn' ).on( 'click', function () {
			var $btn = $( this );
			var plan = $btn.data( 'plan' );
			$btn.prop( 'disabled', true );
			setStatus( $upgradeStatus, 'Redirecting to secure checkout…', false );

			$.post( norapAdmin.ajaxUrl, {
				action: 'norap_create_checkout',
				plan: plan,
				nonce: $btn.data( 'nonce' ),
			} )
				.done( function ( response ) {
					if ( response && response.success && response.data.url ) {
						window.location.href = response.data.url;
					} else {
						setStatus( $upgradeStatus, ( response && response.data && response.data.message ) || 'Could not start checkout.', true );
						$btn.prop( 'disabled', false );
					}
				} )
				.fail( function () {
					setStatus( $upgradeStatus, 'Request failed, could not reach the server.', true );
					$btn.prop( 'disabled', false );
				} );
		} );

		if ( $retryBtn.length ) {
			$retryBtn.on( 'click', function () {
				$retryBtn.prop( 'disabled', true );
				setStatus( $retryResult, 'Retrying…', false );

				$.post( norapAdmin.ajaxUrl, {
					action: 'norap_retry_registration',
					nonce: norapAdmin.nonce,
				} )
					.done( function ( response ) {
						if ( response && response.success ) {
							setStatus( $retryResult, 'Connected! Reloading…', false );
							window.location.reload();
						} else {
							setStatus( $retryResult, ( response && response.data && response.data.message ) || 'Still failing.', true );
						}
					} )
					.fail( function () {
						setStatus( $retryResult, 'Request failed.', true );
					} )
					.always( function () {
						$retryBtn.prop( 'disabled', false );
					} );
			} );
		}
	} );
} )( jQuery );
