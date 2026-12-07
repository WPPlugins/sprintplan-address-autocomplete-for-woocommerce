<?php
/**
 * Remove plugin settings when the plugin is uninstalled.
 *
 * @package SprintplanAddressAutocompleteForWooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$aafw_settings = get_option( 'sprintplan_address_autocomplete_for_woocommerce_settings', array() );
$aafw_legacy_settings = get_option( 'address_autocomplete_for_woocommerce_settings', array() );
if (
	( is_array( $aafw_settings ) && ! empty( $aafw_settings['aa_delete_data_on_uninstall'] ) )
	|| ( is_array( $aafw_legacy_settings ) && ! empty( $aafw_legacy_settings['aa_delete_data_on_uninstall'] ) )
) {
	delete_option( 'sprintplan_address_autocomplete_for_woocommerce_settings' );
	delete_option( 'address_autocomplete_for_woocommerce_settings' );
}
