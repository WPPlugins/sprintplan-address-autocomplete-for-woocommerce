<?php
/**
 * WooCommerce address provider metadata.
 *
 * @package SprintplanAddressAutocompleteForWooCommerce
 */

namespace SprintplanAddressAutocompleteForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Identifies Google Places to WooCommerce's provider registry.
 */
class Google_Places_Provider extends \WC_Address_Provider {

	/**
	 * Set the provider identity and attribution.
	 */
	public function __construct() {
		$this->id            = Google_Places::PROVIDER_ID;
		$this->name          = __( 'Google Places', 'address-autocomplete-for-woocommerce' );
		$this->branding_html = Google_Places::should_display_attribution()
			? esc_html__( 'Powered by Google', 'address-autocomplete-for-woocommerce' )
			: '';
	}
}
