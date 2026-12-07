( function () {
	'use strict';

	const scriptElement = document.currentScript;
	const configuration = scriptElement && scriptElement.dataset.aafwConfig
		? JSON.parse( scriptElement.dataset.aafwConfig )
		: {};
	const translations = configuration.translations || {};
	const minimumInputLength = 3;
	const googleScriptUrl =
		'https://maps.googleapis.com/maps/api/js?loading=async&libraries=places&v=weekly&callback=aafwGooglePlacesReady';
	let googlePlacesPromise;
	let suggestionSequence = 0;
	const sessionTokens = { billing: null, shipping: null };
	const predictions = new Map();
	const boundClassicInputs = new WeakSet();
	const coordinateFields = [ 'latitude', 'longitude', 'address_1' ];
	let isApplyingSelectedAddress = false;
	let consentRefreshScheduled = false;
	const allowedCountries = Array.isArray( configuration.allowedCountries )
		? configuration.allowedCountries.slice( 0, 15 )
		: [];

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

	function getAddressInput( type ) {
		return document.getElementById( type + '_address_1' )
			|| document.getElementById( type + '-address_1' );
	}

	function hasConsent( type ) {
		const checkbox = document.getElementById( 'aafw-google-consent-' + type );
		return Boolean( checkbox && checkbox.checked );
	}

	function revokeConsent( type ) {
		predictions.forEach( ( prediction, id ) => {
			if ( prediction.type === type ) {
				predictions.delete( id );
			}
		} );
		clearClassicCoordinates( type );

		const list = document.getElementById( 'aafw-address-suggestions-' + type );
		if ( list ) {
			list.replaceChildren();
			list.hidden = true;
		}

		const input = getAddressInput( type );
		if ( input ) {
			input.setAttribute( 'aria-expanded', 'false' );
		}
	}

	function attachConsentControl( type ) {
		if ( ! configuration[ type + 'Enabled' ] ) {
			return;
		}

		const input = getAddressInput( type );
		if ( ! input || document.getElementById( 'aafw-google-consent-' + type ) ) {
			return;
		}

		const field = input.closest( '.wc-block-components-address-autocomplete-container' )
			|| input.closest( '.form-row' )
			|| input.parentElement;
		if ( ! field || ! field.parentNode ) {
			return;
		}

		const consent = document.createElement( 'div' );
		const label = document.createElement( 'label' );
		const checkbox = document.createElement( 'input' );
		const labelText = document.createElement( 'span' );

		consent.className = 'aafw-google-consent';
		consent.id = 'aafw-google-consent-control-' + type;
		label.htmlFor = 'aafw-google-consent-' + type;
		checkbox.type = 'checkbox';
		checkbox.id = 'aafw-google-consent-' + type;
		labelText.textContent = translateMessage( 'consentLabel' );

		label.appendChild( checkbox );
		label.appendChild( labelText );
		consent.appendChild( label );
		field.insertAdjacentElement( 'afterend', consent );

		checkbox.addEventListener( 'change', () => {
			if ( ! checkbox.checked ) {
				revokeConsent( type );
			}
		} );
	}

	function attachConsentControls() {
		[ 'billing', 'shipping' ].forEach( attachConsentControl );
	}

	function refreshCheckoutIntegrations() {
		if ( consentRefreshScheduled ) {
			return;
		}

		consentRefreshScheduled = true;
		window.requestAnimationFrame( () => {
			consentRefreshScheduled = false;
			attachConsentControls();
			if ( provider && ! providerRegistered ) {
				bindClassicFields( provider );
			}
		} );
	}

	function loadGooglePlaces() {
		if ( window.google && window.google.maps && window.google.maps.places ) {
			return Promise.resolve( window.google.maps.places );
		}

		if ( googlePlacesPromise ) {
			return googlePlacesPromise;
		}

		googlePlacesPromise = new Promise( ( resolve, reject ) => {
			const callbackName = 'aafwGooglePlacesReady';
			const script = document.createElement( 'script' );

			window[ callbackName ] = function () {
				delete window[ callbackName ];
				if (
					window.google &&
					window.google.maps &&
					window.google.maps.places
				) {
					resolve( window.google.maps.places );
				} else {
					reject( new Error( translateMessage( 'placesLibraryMissing' ) ) );
				}
			};

			script.src =
				googleScriptUrl + '&key=' + encodeURIComponent( configuration.apiKey || '' );
			script.async = true;
			script.onerror = function () {
				delete window[ callbackName ];
				googlePlacesPromise = null;
				reject( new Error( translateMessage( 'placesScriptFailed' ) ) );
			};
			document.head.appendChild( script );
		} );

		return googlePlacesPromise;
	}

	function getSessionToken( places, type ) {
		const addressType = 'shipping' === type ? 'shipping' : 'billing';
		if ( ! sessionTokens[ addressType ] ) {
			sessionTokens[ addressType ] = new places.AutocompleteSessionToken();
		}
		return sessionTokens[ addressType ];
	}

	function getAddressType( type ) {
		if ( [ 'billing', 'shipping' ].includes( type ) ) {
			return type;
		}

		const activeField = document.activeElement;
		if ( activeField && activeField.id ) {
			const match = activeField.id.match(
				/^(billing|shipping)[_-]address_1$/
			);
			if ( match ) {
				return match[ 1 ];
			}
		}

		return null;
	}

	function componentValue( components, type, property ) {
		const component = components.find(
			( item ) => Array.isArray( item.types ) && item.types.includes( type )
		);
		return component ? component[ property ] || '' : '';
	}

	function normalizeAddress( place ) {
		const components = place.addressComponents || [];
		const route = componentValue( components, 'route', 'longText' );
		const streetNumber = componentValue(
			components,
			'street_number',
			'longText'
		);
		const city =
			componentValue( components, 'locality', 'longText' ) ||
			componentValue( components, 'postal_town', 'longText' ) ||
			componentValue(
				components,
				'administrative_area_level_2',
				'longText'
			);

		return {
			address_1: [ streetNumber, route ].filter( Boolean ).join( ' ' ),
			city,
			state: componentValue(
				components,
				'administrative_area_level_1',
				'shortText'
			),
			postcode: componentValue( components, 'postal_code', 'longText' ),
			country: componentValue( components, 'country', 'shortText' ),
		};
	}

	function getCoordinates( place ) {
		const location = place.location;
		if ( ! location ) {
			return null;
		}

		const latitude =
			'function' === typeof location.lat
				? location.lat()
				: location.latitude;
		const longitude =
			'function' === typeof location.lng
				? location.lng()
				: location.longitude;
		if (
			'number' !== typeof latitude ||
			'number' !== typeof longitude ||
			! Number.isFinite( latitude ) ||
			! Number.isFinite( longitude ) ||
			latitude < -90 ||
			latitude > 90 ||
			longitude < -180 ||
			longitude > 180
		) {
			return null;
		}

		return { latitude, longitude };
	}

	function clearClassicCoordinates( type ) {
		coordinateFields.forEach( ( field ) => {
			const input = document.querySelector(
				'[data-aafw-coordinate="' + type + '_' + field + '"]'
			);
			if ( input ) {
				input.remove();
			}
		} );
	}

	function setClassicCoordinates( type, coordinates, address ) {
		const form = document.querySelector( 'form.checkout' );
		if ( ! form ) {
			console.error( translateMessage( 'coordinatesAttachFailed' ) );
			return;
		}

		const values = {
			latitude: String( coordinates.latitude ),
			longitude: String( coordinates.longitude ),
			address_1: address.address_1,
		};
		coordinateFields.forEach( ( field ) => {
			const selector =
				'[data-aafw-coordinate="' + type + '_' + field + '"]';
			let input = form.querySelector( selector );
			if ( ! input ) {
				input = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = 'aafw_coordinates[' + type + '][' + field + ']';
				input.dataset.aafwCoordinate = type + '_' + field;
				form.appendChild( input );
			}
			input.value = values[ field ];
		} );
	}

	async function persistCoordinates( type, coordinates, address ) {
		if ( ! document.querySelector( 'form.checkout' ) ) {
			return;
		}

		if ( coordinates ) {
			setClassicCoordinates( type, coordinates, address );
		} else {
			clearClassicCoordinates( type );
		}
	}

	function createProvider() {
		return {
			id: 'aafw_google_places_new',
			canSearch: ( country ) => {
				if ( ! configuration.apiKey ) {
					return false;
				}

				const selectedCountry = ( country || '' ).toUpperCase();
				if (
					allowedCountries.length &&
					! allowedCountries.includes( selectedCountry )
				) {
					console.info(
						formatMessage(
							translateMessage( 'countryNotAllowed' ),
							[
								selectedCountry || translateMessage( 'noCountry' ),
								allowedCountries.join( ', ' ),
							]
						)
					);
					return false;
				}

				return true;
			},
			search: async ( input, country, type ) => {
				const addressType = getAddressType( type );
				if (
					! addressType ||
					! configuration[ addressType + 'Enabled' ] ||
					! hasConsent( addressType ) ||
					input.trim().length < minimumInputLength
				) {
					return [];
				}

				const places = await loadGooglePlaces();
				if ( ! hasConsent( addressType ) ) {
					return [];
				}
				const request = {
					input: input.trim(),
					sessionToken: getSessionToken( places, addressType ),
				};
				if ( allowedCountries.length ) {
					request.includedRegionCodes = allowedCountries;
				}
				const response =
					await places.AutocompleteSuggestion.fetchAutocompleteSuggestions(
						request
					);
				if ( ! hasConsent( addressType ) ) {
					return [];
				}
				const placePredictions = ( response.suggestions || [] )
					.map( ( suggestion ) => suggestion.placePrediction )
					.filter(
						( prediction ) =>
							prediction && prediction.placeId && prediction.text
					);

				if ( 0 === placePredictions.length && allowedCountries.length ) {
					console.info(
						formatMessage(
							translateMessage( 'noAllowedSuggestions' ),
							[ allowedCountries.join( ', ' ) ]
						)
					);
				}

				return placePredictions.slice( 0, 5 ).map( ( prediction ) => {
					const id = 'aafw-place-' + ++suggestionSequence;
					while (
						predictions.size >= 50 &&
						! predictions.has( id )
					) {
						const oldestPrediction = predictions.keys().next().value;
						predictions.delete( oldestPrediction );
					}
					predictions.set( id, {
						prediction,
						type: addressType,
					} );
					return {
						id,
						label: prediction.text.toString(),
					};
				} );
			},
			select: async ( placeId ) => {
				const storedPrediction = predictions.get( placeId );
				if ( ! storedPrediction || ! hasConsent( storedPrediction.type ) ) {
					throw new Error( translateMessage( 'selectionUnavailable' ) );
				}

				const place = storedPrediction.prediction.toPlace();
				await place.fetchFields( {
					fields: [ 'addressComponents', 'formattedAddress', 'location' ],
				} );
				if ( ! hasConsent( storedPrediction.type ) ) {
					throw new Error( translateMessage( 'consentRevoked' ) );
				}
				predictions.delete( placeId );
				const addressType = 'shipping' === storedPrediction.type
					? 'shipping'
					: 'billing';
				sessionTokens[ addressType ] = null;
				const address = normalizeAddress( place );
				await persistCoordinates(
					addressType,
					getCoordinates( place ),
					address
				);
				return address;
			},
		};
	}

	function registerWithWooCommerce( provider ) {
		const namespace =
			window.wc &&
			window.wc.addressAutocomplete &&
			window.wc.addressAutocomplete;
		if ( ! namespace ) {
			return null;
		}

		const registered = namespace.registerAddressAutocompleteProvider;
		if ( typeof registered !== 'function' ) {
			return null;
		}

		return registered( provider );
	}

	function setFieldValue( field, value ) {
		if ( ! field || ! value ) {
			return;
		}

		field.value = value;
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		if ( window.jQuery ) {
			window.jQuery( field ).trigger( 'change' );
		}
	}

	function fillAddress( type, address ) {
		isApplyingSelectedAddress = true;
		try {
			Object.keys( address ).forEach( ( field ) => {
				setFieldValue(
					document.getElementById( type + '_' + field ),
					address[ field ]
				);
			} );
		} finally {
			isApplyingSelectedAddress = false;
		}
	}

	function showSuggestions( list, suggestions, onSelect ) {
		list.replaceChildren();
		suggestions.forEach( ( suggestion ) => {
			const item = document.createElement( 'li' );
			const button = document.createElement( 'button' );
			item.setAttribute( 'role', 'presentation' );
			button.type = 'button';
			button.setAttribute( 'role', 'option' );
			button.textContent = suggestion.label;
			button.addEventListener( 'mousedown', ( event ) =>
				event.preventDefault()
			);
			button.addEventListener( 'click', () => onSelect( suggestion.id ) );
			item.appendChild( button );
			list.appendChild( item );
		} );
		if ( suggestions.length && configuration.showGoogleAttribution ) {
			const attribution = document.createElement( 'li' );
			attribution.className = 'aafw-google-attribution';
			attribution.setAttribute( 'role', 'presentation' );
			attribution.textContent = translateMessage( 'poweredByGoogle' );
			list.appendChild( attribution );
		}
		list.hidden = suggestions.length === 0;
	}

	function bindClassicFields( provider ) {
		[ 'billing', 'shipping' ].forEach( ( type ) => {
			if ( ! configuration[ type + 'Enabled' ] ) {
				return;
			}

			const input = getAddressInput( type );
			const country = document.getElementById( type + '_country' );
			if ( ! input || ! country || boundClassicInputs.has( input ) ) {
				return;
			}
			boundClassicInputs.add( input );

			const wrapper = input.closest( '.woocommerce-input-wrapper' ) || input.parentNode;
			const list = document.createElement( 'ul' );
			let requestNumber = 0;
			let timer;

			list.className = 'aafw-address-suggestions';
			list.id = 'aafw-address-suggestions-' + type;
			list.setAttribute( 'role', 'listbox' );
			list.hidden = true;
			wrapper.classList.add( 'aafw-autocomplete-wrapper' );
			wrapper.appendChild( list );
			input.setAttribute( 'autocomplete', 'off' );
			input.setAttribute( 'aria-autocomplete', 'list' );
			input.setAttribute( 'aria-expanded', 'false' );
			input.setAttribute( 'aria-haspopup', 'listbox' );
			input.setAttribute( 'aria-controls', list.id );

			input.addEventListener( 'input', () => {
				window.clearTimeout( timer );
				if ( isApplyingSelectedAddress ) {
					requestNumber++;
					list.hidden = true;
					input.setAttribute( 'aria-expanded', 'false' );
					return;
				}

				const currentRequest = ++requestNumber;
				const query = input.value.trim();
				if ( query.length < minimumInputLength ) {
					list.hidden = true;
					input.setAttribute( 'aria-expanded', 'false' );
					return;
				}

				timer = window.setTimeout( async () => {
					try {
						if ( ! provider.canSearch( country.value ) ) {
							list.hidden = true;
							input.setAttribute( 'aria-expanded', 'false' );
							return;
						}

						const suggestions = await provider.search(
							query,
							country.value,
							type
						);
						if ( currentRequest !== requestNumber ) {
							return;
						}
						showSuggestions( list, suggestions, async ( id ) => {
							try {
								const address = await provider.select( id );
								fillAddress( type, address );
							} catch ( error ) {
								console.error(
									formatMessage(
										translateMessage( 'classicSelectionFailed' ),
										[ type ]
									),
									error
								);
							}
							list.hidden = true;
							input.setAttribute( 'aria-expanded', 'false' );
							input.focus();
						} );
						input.setAttribute(
							'aria-expanded',
							String( ! list.hidden )
						);
					} catch ( error ) {
						if ( currentRequest === requestNumber ) {
							list.hidden = true;
							input.setAttribute( 'aria-expanded', 'false' );
						}
						console.error(
							formatMessage(
								translateMessage( 'classicSuggestionsFailed' ),
								[ type ]
							),
							error
						);
					}
				}, 300 );
			} );

			input.addEventListener( 'blur', () => {
				window.setTimeout( () => {
					if ( list.contains( document.activeElement ) ) {
						return;
					}
					list.hidden = true;
					input.setAttribute( 'aria-expanded', 'false' );
				}, 150 );
			} );

			input.addEventListener( 'keydown', ( event ) => {
				const items = Array.from(
					list.querySelectorAll( 'button[role="option"]' )
				);
				if ( 'ArrowDown' === event.key && items.length ) {
					event.preventDefault();
					items[ 0 ].focus();
				} else if ( 'Escape' === event.key ) {
					list.hidden = true;
					input.setAttribute( 'aria-expanded', 'false' );
				}
			} );

			list.addEventListener( 'keydown', ( event ) => {
				const items = Array.from(
					list.querySelectorAll( 'button[role="option"]' )
				);
				const currentIndex = items.indexOf( document.activeElement );
				if ( 'ArrowDown' === event.key && items.length ) {
					event.preventDefault();
					items[ Math.min( currentIndex + 1, items.length - 1 ) ].focus();
				} else if ( 'ArrowUp' === event.key && items.length ) {
					event.preventDefault();
					if ( currentIndex <= 0 ) {
						input.focus();
					} else {
						items[ currentIndex - 1 ].focus();
					}
				} else if ( 'Escape' === event.key ) {
					list.hidden = true;
					input.setAttribute( 'aria-expanded', 'false' );
					input.focus();
				}
			} );
		} );
	}

	const provider = configuration.apiKey ? createProvider() : null;
	const providerRegistered = provider
		? registerWithWooCommerce( provider )
		: false;

	function initializeCheckout() {
		attachConsentControls();
		if ( provider && ! providerRegistered ) {
			bindClassicFields( provider );
		}

		const checkoutObserver = new MutationObserver( refreshCheckoutIntegrations );
		checkoutObserver.observe( document.body, {
			childList: true,
			subtree: true,
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', initializeCheckout, { once: true } );
	} else {
		initializeCheckout();
	}
} )();
