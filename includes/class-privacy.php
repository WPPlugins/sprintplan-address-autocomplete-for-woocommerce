<?php
/**
 * WooCommerce privacy policy, export, and erasure integration.
 *
 * @package SprintplanAddressAutocompleteForWooCommerce
 */

namespace SprintplanAddressAutocompleteForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Declares and manages the personal data stored by this plugin.
 */
class Privacy {

	/**
	 * Register privacy policy and order data hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'add_privacy_policy_content' ) );
		add_filter( 'woocommerce_privacy_export_order_personal_data_meta', array( self::class, 'export_order_meta' ) );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( self::class, 'erase_order_meta' ) );
	}

	/**
	 * Add coordinate metadata to WooCommerce's customer data export.
	 *
	 * @param array<string, string> $meta Order metadata available for export.
	 * @return array<string, string>
	 */
	public static function export_order_meta( array $meta ): array {
		$meta['_aafw_billing_latitude']   = __( 'Billing address latitude', 'address-autocomplete-for-woocommerce' );
		$meta['_aafw_billing_longitude']  = __( 'Billing address longitude', 'address-autocomplete-for-woocommerce' );
		$meta['_aafw_shipping_latitude']  = __( 'Shipping address latitude', 'address-autocomplete-for-woocommerce' );
		$meta['_aafw_shipping_longitude'] = __( 'Shipping address longitude', 'address-autocomplete-for-woocommerce' );

		return $meta;
	}

	/**
	 * Delete stored coordinates when WooCommerce erases order personal data.
	 *
	 * @param mixed $order WooCommerce order.
	 * @return void
	 */
	public static function erase_order_meta( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$removed = false;
		foreach ( self::get_coordinate_meta_keys() as $meta_key ) {
			if ( '' === $order->get_meta( $meta_key, true, 'edit' ) ) {
				continue;
			}

			$order->delete_meta_data( $meta_key );
			$removed = true;
		}

		if ( $removed ) {
			$order->save();
		}
	}

	/**
	 * Add third-party data processing details to the WordPress privacy policy.
	 *
	 * @return void
	 */
	public static function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = sprintf(
			'<p>%1$s %2$s %3$s %4$s</p>'
			. '<p>%5$s <a href="%6$s">%7$s</a> and <a href="%8$s">%9$s</a>.</p>'
			. '<p>%10$s %11$s %12$s %13$s</p>',
			esc_html__(
				'With checkout autocomplete consent, address text is sent to Google Places for suggestions.',
				'address-autocomplete-for-woocommerce'
			),
			esc_html__(
				'Google Maps JavaScript and Places load from Google.',
				'address-autocomplete-for-woocommerce'
			),
			esc_html__(
				'Google returns selected address details and coordinates to the browser.',
				'address-autocomplete-for-woocommerce'
			),
			esc_html__(
				'Unchecking consent stops new requests; it cannot retract data already sent.',
				'address-autocomplete-for-woocommerce'
			),
			esc_html__(
				'Google processes this information under its own terms and privacy policy:',
				'address-autocomplete-for-woocommerce'
			),
			esc_url( 'https://cloud.google.com/maps-platform/terms' ),
			esc_html__( 'Google Maps Platform Terms', 'address-autocomplete-for-woocommerce' ),
			esc_url( 'https://policies.google.com/privacy' ),
			esc_html__( 'Google Privacy Policy', 'address-autocomplete-for-woocommerce' ),
			esc_html__(
				'Selected coordinates are stored as private order metadata when checkout matches the selected address.',
				'address-autocomplete-for-woocommerce'
			),
			esc_html__(
				'Coordinates are included in personal data exports and removed from orders when WooCommerce erases personal data.',
				'address-autocomplete-for-woocommerce'
			),
			esc_html__(
				'The Google browser API key is stored in site settings and sent to customer browsers.',
				'address-autocomplete-for-woocommerce'
			),
			esc_html__(
				'Restrict the key by HTTP referrer and API in Google Cloud.',
				'address-autocomplete-for-woocommerce'
			)
		);

		wp_add_privacy_policy_content(
			esc_html__( 'Sprintplan Address Autocomplete for WooCommerce', 'address-autocomplete-for-woocommerce' ),
			wp_kses_post( $content )
		);
	}

	/**
	 * Get all order metadata keys containing selected address coordinates.
	 *
	 * @return string[]
	 */
	private static function get_coordinate_meta_keys(): array {
		return array(
			'_aafw_billing_latitude',
			'_aafw_billing_longitude',
			'_aafw_shipping_latitude',
			'_aafw_shipping_longitude',
		);
	}
}
