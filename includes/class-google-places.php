<?php
/**
 * Google Places provider and classic checkout integration.
 *
 * @package SprintplanAddressAutocompleteForWooCommerce
 */

namespace SprintplanAddressAutocompleteForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Google Places with WooCommerce and enqueues checkout assets.
 */
class Google_Places {

	/**
	 * Configuration attached to the corresponding external script tags.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $script_configurations = array();

	/**
	 * Provider ID stored by WooCommerce.
	 *
	 * @var string
	 */
	const PROVIDER_ID = 'aafw_google_places_new';

	/**
	 * Add the provider to WooCommerce's address provider registry when configured.
	 *
	 * @param mixed $providers Existing provider class names or instances.
	 * @return mixed
	 */
	public static function register_provider( $providers ) {
		if ( ! is_array( $providers ) ) {
			return $providers;
		}

		$settings = self::get_settings();
		if ( empty( $settings['aa_enabled'] ) || empty( $settings['aa_api_key'] ) ) {
			return $providers;
		}

		if ( ! class_exists( '\WC_Address_Provider' ) ) {
			return $providers;
		}

		require_once AAFW_PLUGIN_DIR . 'includes/class-google-places-provider.php';

		$providers[] = Google_Places_Provider::class;
		return $providers;
	}

	/**
	 * Enqueue the provider on checkout and the fallback UI on classic checkout.
	 *
	 * @return void
	 */
	public static function enqueue_checkout_assets(): void {
		if (
			! function_exists( 'is_checkout' )
			|| ! is_checkout()
			|| ( function_exists( 'is_order_received_page' ) && is_order_received_page() )
		) {
			return;
		}

		$settings = self::get_settings();
		if ( empty( $settings['aa_enabled'] ) || empty( $settings['aa_api_key'] ) ) {
			return;
		}

		$configuration = array(
			'apiKey'                => $settings['aa_api_key'],
			'billingEnabled'        => ! empty( $settings['aa_billing_enabled'] ),
			'shippingEnabled'       => ! empty( $settings['aa_shipping_enabled'] ),
			'showGoogleAttribution' => ! empty( $settings['aa_google_attribution_enabled'] ),
			'allowedCountries'      => array_values(
				array_filter(
					(array) $settings['aa_allowed_countries'],
					static function ( $country ) {
						return is_string( $country ) && 2 === strlen( $country );
					}
				)
			),
			'translations'          => self::get_script_translations(),
		);
		self::$script_configurations['aafw-checkout-address-autocomplete'] = $configuration;

		wp_enqueue_script(
			'aafw-checkout-address-autocomplete',
			AAFW_PLUGIN_URL . 'assets/frontend/classic-checkout.js',
			self::get_checkout_script_dependencies(),
			AAFW_VERSION,
			true
		);
		wp_enqueue_style(
			'aafw-classic-checkout',
			AAFW_PLUGIN_URL . 'assets/frontend/classic-checkout.css',
			array(),
			AAFW_VERSION
		);
	}

	/**
	 * Enqueue a browser-side provider connection test on the plugin settings page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin_test_script( string $hook_suffix ): void {
		if ( 'woocommerce_page_' . Settings::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		self::$script_configurations['aafw-provider-test'] = array(
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'aafw_api_key_test' ),
			'translations' => self::get_script_translations(),
		);

		wp_enqueue_script(
			'aafw-provider-test',
			AAFW_PLUGIN_URL . 'assets/admin/provider-test.js',
			array(),
			(string) filemtime( AAFW_PLUGIN_DIR . 'assets/admin/provider-test.js' ),
			true
		);
	}

	/**
	 * Add configuration as an escaped data attribute instead of inline JavaScript.
	 *
	 * @param string $tag Script HTML.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public static function add_script_configuration_attribute( string $tag, string $handle ): string {
		if ( ! isset( self::$script_configurations[ $handle ] ) ) {
			return $tag;
		}

		$configuration = wp_json_encode( self::$script_configurations[ $handle ] );
		if ( ! is_string( $configuration ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error(
					'Could not encode script configuration.',
					array( 'source' => 'address-autocomplete-for-woocommerce' )
				);
			}
			return $tag;
		}

		return preg_replace(
			'/<script\b/',
			'<script data-aafw-config="' . esc_attr( $configuration ) . '"',
			$tag,
			1
		);
	}

	/**
	 * Get script dependencies available for this checkout.
	 *
	 * @return string[]
	 */
	private static function get_checkout_script_dependencies(): array {
		$dependencies = array();
		if (
			function_exists( 'wp_script_is' )
			&& wp_script_is( 'wc-address-autocomplete-common', 'registered' )
		) {
			$dependencies[] = 'wc-address-autocomplete-common';
		}

		return $dependencies;
	}

	/**
	 * Provide translated external-script messages through the escaped data attribute.
	 *
	 * @return array<string, string>
	 */
	private static function get_script_translations(): array {
		return array(
			'consentLabel' => __(
				'Allow Google address suggestions',
				'address-autocomplete-for-woocommerce'
			),
			'consentTextAddress' => __(
				'If you opt in, address text you enter is sent to Google Places for suggestions.',
				'address-autocomplete-for-woocommerce'
			),
			'consentTextDetails' => __(
				'Google returns address details for the suggestion you select.',
				'address-autocomplete-for-woocommerce'
			),
			'consentTextOptOut' => __(
				'Uncheck this box at any time to stop further requests.',
				'address-autocomplete-for-woocommerce'
			),
			'consentTextManual' => __(
				'Manual address entry remains available.',
				'address-autocomplete-for-woocommerce'
			),
			'privacyLink' => __(
				'Google Privacy Policy',
				'address-autocomplete-for-woocommerce'
			),
			'termsLink' => __(
				'Google Maps Platform Terms',
				'address-autocomplete-for-woocommerce'
			),
			'placesLibraryMissing' => __(
				'Google Places library is unavailable.',
				'address-autocomplete-for-woocommerce'
			),
			'placesScriptFailed' => __(
				'Google Places could not be loaded.',
				'address-autocomplete-for-woocommerce'
			),
			'coordinatesAttachFailed' => __(
				'Address coordinates could not be attached to checkout.',
				'address-autocomplete-for-woocommerce'
			),
			/* translators: 1: current checkout country code, 2: comma-separated allowed country codes. */
			'countryNotAllowed' => __(
				'Address suggestions are not available in checkout country %1$s. Allowed countries: %2$s.',
				'address-autocomplete-for-woocommerce'
			),
			'noCountry' => __(
				'(none)',
				'address-autocomplete-for-woocommerce'
			),
			/* translators: %s: comma-separated allowed country codes. */
			'noAllowedSuggestions' => __(
				'No Google Places suggestions matched the allowed countries: %s.',
				'address-autocomplete-for-woocommerce'
			),
			'selectionUnavailable' => __(
				'The selected address is no longer available.',
				'address-autocomplete-for-woocommerce'
			),
			'consentRevoked' => __(
				'Google address suggestions are no longer enabled for this address.',
				'address-autocomplete-for-woocommerce'
			),
			'poweredByGoogle' => __(
				'Powered by Google',
				'address-autocomplete-for-woocommerce'
			),
			/* translators: %1$s: address type, either billing or shipping. */
			'classicSelectionFailed' => __(
				'Address selection failed for %1$s. Manual entry remains available.',
				'address-autocomplete-for-woocommerce'
			),
			/* translators: %1$s: address type, either billing or shipping. */
			'classicSuggestionsFailed' => __(
				'Address suggestions failed for %1$s. Manual entry remains available.',
				'address-autocomplete-for-woocommerce'
			),
			'verificationEndpointMissing' => __(
				'The secure verification endpoint is unavailable. Reload settings and try again.',
				'address-autocomplete-for-woocommerce'
			),
			'verificationStatusSaveFailed' => __(
				'WordPress could not record the verification status.',
				'address-autocomplete-for-woocommerce'
			),
			'mapsAlreadyLoaded' => __(
				'Google Maps is already loaded on this page. Reload settings before testing another key.',
				'address-autocomplete-for-woocommerce'
			),
			'mapsLoadTimeout' => __(
				'Timed out loading Google Maps. Check the key, enabled APIs, network, and referrer restrictions.',
				'address-autocomplete-for-woocommerce'
			),
			'mapsNamespaceMissing' => __(
				'Google Maps loaded without the expected maps namespace.',
				'address-autocomplete-for-woocommerce'
			),
			'mapsScriptFailed' => __(
				'Google Maps could not be loaded. Check the key, API access, network, and referrer restrictions.',
				'address-autocomplete-for-woocommerce'
			),
			'googleErrorMissing' => __(
				'Google did not return an error message. Check the browser console and Google Cloud configuration.',
				'address-autocomplete-for-woocommerce'
			),
			'apiKeyUnsaved' => __(
				'API key status: Unsaved key entered. Test and save it to record its status.',
				'address-autocomplete-for-woocommerce'
			),
			'apiKeyNotAdded' => __(
				'API key status: Not added.',
				'address-autocomplete-for-woocommerce'
			),
			'keyAlreadyTested' => __(
				'This page has already tested a key. Reload settings before testing another key.',
				'address-autocomplete-for-woocommerce'
			),
			'enterApiKey' => __(
				'Enter a Google API key before testing.',
				'address-autocomplete-for-woocommerce'
			),
			'enterSavedApiKey' => __(
				'Enter the saved API key to test it. Saved keys are not displayed in this field.',
				'address-autocomplete-for-woocommerce'
			),
			'testPending' => __(
				'Testing Maps JavaScript API and Places Autocomplete (New)...',
				'address-autocomplete-for-woocommerce'
			),
			'placesLoaderMissing' => __(
				'Google Maps loaded, but the Places library loader is unavailable.',
				'address-autocomplete-for-woocommerce'
			),
			'placesApiUnavailable' => __(
				'Places API (New) autocomplete is unavailable for this key.',
				'address-autocomplete-for-woocommerce'
			),
			'invalidPlacesResponse' => __(
				'Google Places returned an invalid autocomplete response.',
				'address-autocomplete-for-woocommerce'
			),
			'noTestSuggestions' => __(
				'Google Places accepted the request but returned no suggestions for the test address.',
				'address-autocomplete-for-woocommerce'
			),
			/* translators: %s: error message returned while preparing the verification status. */
			'testPassedStatusSaveFailed' => __(
				'The API test passed, but WordPress could not prepare the saved status: %s',
				'address-autocomplete-for-woocommerce'
			),
			'apiKeyVerified' => __(
				'API key status: Verified successfully. Save settings to keep this status.',
				'address-autocomplete-for-woocommerce'
			),
			'apiKeyVerifiedNotSaved' => __(
				'API key status: Verified in this test, but the result could not be saved.',
				'address-autocomplete-for-woocommerce'
			),
			/* translators: 1: number of Places suggestions, 2: instruction to save settings. */
			'testSucceeded' => __(
				'Google Places connection succeeded. Autocomplete returned %1$d suggestion(s).%2$s',
				'address-autocomplete-for-woocommerce'
			),
			'saveVerifiedStatus' => __(
				'Save settings to store the verified status.',
				'address-autocomplete-for-woocommerce'
			),
			/* translators: %s: error message returned while saving verification status. */
			'verificationStatusSaveError' => __(
				'Verification status could not be saved: %s',
				'address-autocomplete-for-woocommerce'
			),
			'apiKeyInvalid' => __(
				'API key status: Google APIs are unavailable or the key is invalid. Save settings to keep this status.',
				'address-autocomplete-for-woocommerce'
			),
			/* translators: 1: Google API error message, 2: status save error details. */
			'testFailed' => __(
				'Google Places failed: %1$s Check the key, API access, billing, network, and referrer restrictions.%2$s',
				'address-autocomplete-for-woocommerce'
			),
		);
	}

	/**
	 * Read the plugin settings with defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_settings(): array {
		$settings = get_option( Settings::OPTION_NAME, Settings::get_defaults() );
		if ( ! is_array( $settings ) ) {
			return Settings::get_defaults();
		}

		return wp_parse_args( $settings, Settings::get_defaults() );
	}

	/**
	 * Check whether the merchant opted in to customer-facing Google attribution.
	 *
	 * @return bool
	 */
	public static function should_display_attribution(): bool {
		$settings = self::get_settings();
		return ! empty( $settings['aa_google_attribution_enabled'] );
	}
}
