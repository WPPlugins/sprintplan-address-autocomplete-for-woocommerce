( function () {
	'use strict';

	const scriptElement = document.currentScript;
	const configuration = scriptElement && scriptElement.dataset.aafwConfig
		? JSON.parse( scriptElement.dataset.aafwConfig )
		: {};
	const translations = configuration.translations || {};

	function translateMessage( messageId ) {
		if ( typeof translations[ messageId ] !== 'string' ) {
			console.error( 'Missing address autocomplete translation:', messageId );
			return messageId;
		}

		return translations[ messageId ];
	}

	function formatMessage( message, values ) {
		let nextValue = 0;
		return message.replace( /%(\d+\$)?[sd]/g, ( placeholder, position ) => {
			const index = position ? parseInt( position, 10 ) - 1 : nextValue++;
			return String( values[ index ] );
		} );
	}

	function setStatus( element, message, state ) {
		if ( ! element ) {
			return;
		}

		element.textContent = message;
		element.dataset.state = state;
	}

	async function requestApiKeyHash( apiKey ) {
		if ( ! configuration.ajaxUrl || ! configuration.nonce ) {
			throw new Error( translateMessage( 'verificationEndpointMissing' ) );
		}

		const body = new URLSearchParams();
		body.set( 'action', 'aafw_hash_tested_api_key' );
		body.set( 'nonce', configuration.nonce );
		body.set( 'api_key', apiKey );

		const response = await window.fetch( configuration.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
			},
			body: body.toString(),
		} );
		const result = await response.json();
		if ( ! response.ok || ! result.success || ! result.data || ! result.data.key_hash ) {
			const message =
				result && result.data && result.data.message
					? result.data.message
					: translateMessage( 'verificationStatusSaveFailed' );
			throw new Error( message );
		}

		return result.data.key_hash;
	}

	function loadGooglePlaces( apiKey ) {
		if ( window.google && window.google.maps ) {
			return Promise.reject(
				new Error( translateMessage( 'mapsAlreadyLoaded' ) )
			);
		}

		return new Promise( ( resolve, reject ) => {
			const callbackName = 'aafwAdminGooglePlacesReady';
			const script = document.createElement( 'script' );
			let settled = false;
			const timeout = window.setTimeout( () => {
				finish(
					new Error(
						translateMessage( 'mapsLoadTimeout' )
					)
				);
			}, 20000 );

			function finish( error ) {
				if ( settled ) {
					return;
				}

				settled = true;
				window.clearTimeout( timeout );
				delete window[ callbackName ];
				if ( error ) {
					script.remove();
					reject( error );
					return;
				}
				resolve();
			}

			window[ callbackName ] = function () {
				if ( ! window.google || ! window.google.maps ) {
					finish( new Error( translateMessage( 'mapsNamespaceMissing' ) ) );
					return;
				}
				finish();
			};

			script.async = true;
			script.onerror = function () {
				finish(
					new Error(
						translateMessage( 'mapsScriptFailed' )
					)
				);
			};
			script.src =
				'https://maps.googleapis.com/maps/api/js?loading=async&libraries=places&v=weekly&callback='
				+ callbackName
				+ '&key='
				+ encodeURIComponent( apiKey );
			document.head.appendChild( script );
		} );
	}

	function getApiError( error ) {
		if ( error && typeof error.message === 'string' && error.message.trim() ) {
			return error.message.trim();
		}
		if ( typeof error === 'string' && error.trim() ) {
			return error.trim();
		}
		return translateMessage( 'googleErrorMissing' );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		const button = document.getElementById( 'aafw-test-api' );
		const keyInput = document.getElementById( 'aafw-api-key' );
		const verificationStatus = document.getElementById( 'aafw-api-key-status' );
		const testStatus = document.getElementById( 'aafw-api-test-status' );
		const hiddenStatus = document.getElementById( 'aafw-api-key-test-status' );
		const hiddenHash = document.getElementById( 'aafw-api-key-tested-hash' );
		const clearKey = document.getElementById( 'aafw-clear-api-key' );
		const resetButton = document.getElementById( 'aafw-reset-api-test' );

		if ( ! button || ! keyInput || ! verificationStatus || ! testStatus || ! hiddenStatus || ! hiddenHash ) {
			return;
		}

		const initialVerificationStatus = verificationStatus.textContent.trim();
		const initialVerificationState = verificationStatus.dataset.state || 'not_added';
		let testStarted = false;

		if ( resetButton ) {
			resetButton.addEventListener( 'click', function () {
				window.location.reload();
			} );
		}

		keyInput.addEventListener( 'input', function () {
			hiddenStatus.value = '';
			hiddenHash.value = '';
			if ( keyInput.value.trim() ) {
				setStatus(
					verificationStatus,
					translateMessage( 'apiKeyUnsaved' ),
					'not_tested'
				);
			} else {
				setStatus(
					verificationStatus,
					initialVerificationStatus,
					initialVerificationState
				);
			}
		} );

		if ( clearKey ) {
			clearKey.addEventListener( 'change', function () {
				hiddenStatus.value = '';
				hiddenHash.value = '';
				if ( clearKey.checked ) {
					setStatus( verificationStatus, translateMessage( 'apiKeyNotAdded' ), 'not_added' );
				} else if ( keyInput.value.trim() ) {
					setStatus(
						verificationStatus,
						translateMessage( 'apiKeyUnsaved' ),
						'not_tested'
					);
				} else {
					setStatus(
						verificationStatus,
						initialVerificationStatus,
						initialVerificationState
					);
				}
			} );
		}

		button.addEventListener( 'click', async function () {
			if ( testStarted ) {
				setStatus(
					testStatus,
					translateMessage( 'keyAlreadyTested' ),
					'error'
				);
				return;
			}

			const apiKey = keyInput.value.trim();
			if ( ! apiKey ) {
				if ( 'not_added' === initialVerificationState ) {
					setStatus( verificationStatus, translateMessage( 'apiKeyNotAdded' ), 'not_added' );
					setStatus( testStatus, translateMessage( 'enterApiKey' ), 'error' );
				} else {
					setStatus(
						testStatus,
						translateMessage( 'enterSavedApiKey' ),
						'error'
					);
				}
				return;
			}

			testStarted = true;
			button.disabled = true;
			if ( resetButton ) {
				resetButton.hidden = false;
			}
			setStatus( testStatus, translateMessage( 'testPending' ), 'pending' );

			try {
				await loadGooglePlaces( apiKey );
				if (
					! window.google.maps
					|| 'function' !== typeof window.google.maps.importLibrary
				) {
					throw new Error( translateMessage( 'placesLoaderMissing' ) );
				}

				const places = await window.google.maps.importLibrary( 'places' );
				if (
					! places
					|| ! places.AutocompleteSuggestion
					|| 'function' !== typeof places.AutocompleteSuggestion.fetchAutocompleteSuggestions
				) {
					throw new Error( translateMessage( 'placesApiUnavailable' ) );
				}

				const response =
					await places.AutocompleteSuggestion.fetchAutocompleteSuggestions( {
						input: '1600 Amphitheatre Parkway',
						sessionToken: new places.AutocompleteSessionToken(),
					} );

				if ( ! response || ! Array.isArray( response.suggestions ) ) {
					throw new Error( translateMessage( 'invalidPlacesResponse' ) );
				}
				if ( 0 === response.suggestions.length ) {
					throw new Error(
						translateMessage( 'noTestSuggestions' )
					);
				}

				let statusSaveMessage = '';
				try {
					hiddenHash.value = await requestApiKeyHash( apiKey );
					hiddenStatus.value = 'verified';
				} catch ( error ) {
					hiddenHash.value = '';
					hiddenStatus.value = '';
					statusSaveMessage = ' ' + formatMessage(
						translateMessage( 'testPassedStatusSaveFailed' ),
						[ getApiError( error ) ]
					);
				}
				setStatus(
					verificationStatus,
					hiddenStatus.value
						? translateMessage( 'apiKeyVerified' )
						: translateMessage( 'apiKeyVerifiedNotSaved' ),
					'verified'
				);
				setStatus(
					testStatus,
					formatMessage(
						translateMessage( 'testSucceeded' ),
						[
							response.suggestions.length,
							hiddenStatus.value
								? ' ' + translateMessage( 'saveVerifiedStatus' )
								: statusSaveMessage,
						]
					),
					'success'
				);
			} catch ( error ) {
				const message = getApiError( error );
				let statusSaveMessage = '';
				try {
					hiddenHash.value = await requestApiKeyHash( apiKey );
					hiddenStatus.value = 'invalid';
				} catch ( hashError ) {
					hiddenStatus.value = '';
					hiddenHash.value = '';
					statusSaveMessage = ' ' + formatMessage(
						translateMessage( 'verificationStatusSaveError' ),
						[ getApiError( hashError ) ]
					);
				}

				setStatus(
					verificationStatus,
					translateMessage( 'apiKeyInvalid' ),
					'invalid'
				);
				setStatus(
					testStatus,
					formatMessage(
						translateMessage( 'testFailed' ),
						[ message, statusSaveMessage ]
					),
					'error'
				);
			}
		} );
	} );
} )();
