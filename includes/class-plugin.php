<?php
/**
 * Main plugin class.
 *
 * @package SprintplanAddressAutocompleteForWooCommerce
 */

namespace SprintplanAddressAutocompleteForWooCommerce;

defined( 'ABSPATH' ) || exit;

require_once AAFW_PLUGIN_DIR . 'includes/class-settings.php';
require_once AAFW_PLUGIN_DIR . 'includes/class-google-places.php';
require_once AAFW_PLUGIN_DIR . 'includes/class-privacy.php';
require_once AAFW_PLUGIN_DIR . 'includes/class-order-coordinates.php';

/**
 * Initializes the plugin after its dependencies are available.
 */
class Plugin {

	/**
	 * Declare compatibility for features that the plugin does not interfere with.
	 *
	 * @return void
	 */
	public static function declare_woocommerce_compatibility(): void {
		$features_util = '\Automattic\WooCommerce\Utilities\FeaturesUtil';
		if ( class_exists( $features_util ) && method_exists( $features_util, 'declare_compatibility' ) ) {
			foreach ( array( 'cart_checkout_blocks', 'custom_order_tables' ) as $feature ) {
				$features_util::declare_compatibility(
					$feature,
					AAFW_PLUGIN_FILE,
					true
				);
			}
		}
	}

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! function_exists( 'WC' ) ) {
			add_action( 'admin_notices', array( self::class, 'woocommerce_missing_notice' ) );
			return;
		}

		Settings::init();
		Order_Coordinates::init();
		Privacy::init();
		add_filter( 'script_loader_tag', array( Google_Places::class, 'add_script_configuration_attribute' ), 10, 2 );
		add_filter( 'woocommerce_address_providers', array( Google_Places::class, 'register_provider' ) );
		add_action( 'wp_enqueue_scripts', array( Google_Places::class, 'enqueue_checkout_assets' ), 30 );
		add_action(
			'admin_enqueue_scripts',
			array( Google_Places::class, 'enqueue_admin_test_script' )
		);
	}

	/**
	 * Show a dependency notice to users who can manage plugins.
	 *
	 * @return void
	 */
	public static function woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p>
				<?php
				esc_html_e(
					'Sprintplan Address Autocomplete for WooCommerce requires WooCommerce to be installed and active.',
					'address-autocomplete-for-woocommerce'
				);
				?>
			</p>
		</div>
		<?php
	}
}
