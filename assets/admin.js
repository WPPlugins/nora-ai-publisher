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

		var saveQueue = $.Deferred().resolve().promise();
		var hideSavedTimer = null;

		function showSaveStatus( text, isError ) {
			clearTimeout( hideSavedTimer );
			setStatus( $saveStatus, text, isError );
		}

		// One save request. Resolves when saved, rejects with the reason otherwise.
		function postSettings() {
			var deferred = $.Deferred();
			var data = $settingsForm.serializeArray();
			data.push( { name: 'action', value: 'norap_save_settings' } );
			data.push( { name: 'nonce', value: norapAdmin.nonce } );

			showSaveStatus( 'Saving…', false );

			$.post( norapAdmin.ajaxUrl, $.param( data ) )
				.done( function ( response ) {
					if ( response && response.success ) {
						var message = 'Saved';
						if ( response.data.notes && response.data.notes.length ) {
							message += ' (' + response.data.notes.join( ' ' ) + ')';
						} else {
							hideSavedTimer = setTimeout( function () {
								$saveStatus.text( '' );
							}, 2500 );
						}
						setStatus( $saveStatus, message, false );
						deferred.resolve();
					} else {
						var error = ( response && response.data && response.data.message ) || 'Could not save your changes.';
						showSaveStatus( error, true );
						deferred.reject( error );
					}
				} )
				.fail( function () {
					var error = 'Could not save your changes, the server did not answer.';
					showSaveStatus( error, true );
					deferred.reject( error );
				} );

			return deferred.promise();
		}

		// Saves run one after another, so a slow save never overwrites a newer one.
		function saveSettings() {
			var deferred = $.Deferred();
			saveQueue.always( function () {
				postSettings().then( deferred.resolve, deferred.reject );
			} );
			saveQueue = deferred.promise();
			return saveQueue;
		}

		function scheduleIsIncomplete() {
			return 'days' === $( 'input[name="scheduleMode"]:checked' ).val() &&
				! $( 'input[name="scheduledDays[]"]:checked' ).length;
		}

		if ( $settingsForm.length ) {
			// Text boxes fire "change" when you leave them, the rest as soon as you pick.
			var autosaveTimer = null;
			$settingsForm.on( 'change', 'input, select, textarea', function () {
				clearTimeout( autosaveTimer );
				autosaveTimer = setTimeout( function () {
					if ( ! $.trim( $settingsForm.find( 'input[name="subjects"]' ).val() ) ) {
						showSaveStatus( 'Type what your site is about first, then your changes are saved.', false );
						return;
					}
					if ( scheduleIsIncomplete() ) {
						showSaveStatus( 'Tick at least one day to save your schedule.', false );
						return;
					}
					saveSettings();
				}, 400 );
			} );

			// Pressing Enter in a text box saves instead of reloading the page.
			$settingsForm.on( 'submit', function ( e ) {
				e.preventDefault();
				clearTimeout( autosaveTimer );
				saveSettings();
			} );
		}

		if ( $generateBtn.length ) {
			$generateBtn.on( 'click', function () {
				$generateBtn.prop( 'disabled', true );
				setStatus( $generateStatus, 'Saving your settings…', false );

				// Save first, so the article follows what is on screen now,
				// including a text box that is still being typed in.
				clearTimeout( autosaveTimer );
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

		// The Polylang tip only matters once a second language is ticked.
		var $multilingualTip = $( '#norap-multilingual-tip' );
		function toggleMultilingualTip() {
			$multilingualTip.toggle( $( 'input[name="extraLanguages[]"]:checked' ).length > 0 );
		}
		$( 'input[name="extraLanguages[]"]' ).on( 'change', toggleMultilingualTip );
		toggleMultilingualTip();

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
