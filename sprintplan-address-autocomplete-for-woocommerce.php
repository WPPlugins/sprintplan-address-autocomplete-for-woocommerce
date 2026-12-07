<?php
/**
 * Plugin Name: Sprintplan Address Autocomplete for WooCommerce
 * Description: Sprintplan Google Places address autocomplete for WooCommerce checkout.
 * Version: 1.0.5
 * Author: WPSprintPlan
 * Author URI: https://profiles.wordpress.org/wpsprintplan/
 * Developer: WPSprintPlan
 * Developer URI: https://profiles.wordpress.org/wpsprintplan/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 10.0
 * WC tested up to: 11.2.1
 * Text Domain: address-autocomplete-for-woocommerce
 * Domain Path: /languages
 *
 * @package SprintplanAddressAutocompleteForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'AAFW_VERSION', '1.0.5' );
define( 'AAFW_PLUGIN_FILE', __FILE__ );
define( 'AAFW_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AAFW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	array( 'SprintplanAddressAutocompleteForWooCommerce\\Plugin', 'declare_woocommerce_compatibility' )
);

require_once AAFW_PLUGIN_DIR . 'includes/class-plugin.php';

add_action(
	'plugins_loaded',
	array( 'SprintplanAddressAutocompleteForWooCommerce\\Plugin', 'init' ),
	20
);
