<?php
/**
 * Persists selected address coordinates to WooCommerce orders.
 *
 * @package SprintplanAddressAutocompleteForWooCommerce
 */

namespace SprintplanAddressAutocompleteForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Saves classic checkout coordinates using WooCommerce order CRUD.
 */
class Order_Coordinates {

	/**
	 * Register the classic checkout integration.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'save_classic_order_coordinates' ), 10, 2 );
	}

	/**
	 * Save coordinates submitted by the classic checkout form.
	 *
	 * @param mixed $order Order being created.
	 * @param mixed $data Checkout form data.
	 * @return void
	 */
	public static function save_classic_order_coordinates( $order, $data ): void {
		unset( $data );
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return;
		}

		if (
			! isset( $_POST['woocommerce-process-checkout-nonce'] )
			|| ! is_string( $_POST['woocommerce-process-checkout-nonce'] )
			|| ! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ),
				'woocommerce-process_checkout'
			)
		) {
			return;
		}

		$submitted = isset( $_POST['aafw_coordinates'] ) && is_array( $_POST['aafw_coordinates'] )
			? map_deep( wp_unslash( $_POST['aafw_coordinates'] ), 'sanitize_text_field' )
			: array();

		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( isset( $submitted[ $type ] ) && is_array( $submitted[ $type ] ) ) {
				self::save_order_coordinates( $order, $type, $submitted[ $type ] );
			}
		}
	}

	/**
	 * Validate numeric coordinates and enforce geographic bounds.
	 *
	 * @param mixed $latitude Latitude value.
	 * @param mixed $longitude Longitude value.
	 * @return array{latitude: float, longitude: float}|null
	 */
	public static function validate_coordinates( $latitude, $longitude ): ?array {
		if ( ! is_numeric( $latitude ) || ! is_numeric( $longitude ) ) {
			return null;
		}

		$latitude  = (float) $latitude;
		$longitude = (float) $longitude;
		if (
			! is_finite( $latitude )
			|| ! is_finite( $longitude )
			|| $latitude < -90
			|| $latitude > 90
			|| $longitude < -180
			|| $longitude > 180
		) {
			return null;
		}

		return array(
			'latitude'  => $latitude,
			'longitude' => $longitude,
		);
	}

	/**
	 * Persist valid coordinates only when the selected street still matches the order.
	 *
	 * @param object $order WooCommerce order.
	 * @param string $type Billing or shipping.
	 * @param array  $data Coordinate payload.
	 * @return void
	 */
	private static function save_order_coordinates( $order, string $type, array $data ): void {
		$validated          = self::validate_coordinates(
			$data['latitude'] ?? null,
			$data['longitude'] ?? null
		);
		$address_1          = isset( $data['address_1'] ) && is_string( $data['address_1'] )
			? sanitize_text_field( $data['address_1'] )
			: '';
		$get_address_method = 'get_' . $type . '_address_1';

		if (
			null === $validated
			|| '' === $address_1
		) {
			self::log_error( 'Rejected invalid or incomplete checkout address coordinates.' );
			return;
		}

		if (
			! method_exists( $order, $get_address_method )
			|| self::normalize_address( $address_1 ) !== self::normalize_address( $order->{$get_address_method}() )
		) {
			return;
		}

		$order->update_meta_data( '_aafw_' . $type . '_latitude', $validated['latitude'] );
		$order->update_meta_data( '_aafw_' . $type . '_longitude', $validated['longitude'] );
	}

	/**
	 * Normalize an address line for comparison without changing stored order data.
	 *
	 * @param mixed $address Address value.
	 * @return string
	 */
	private static function normalize_address( $address ): string {
		if ( ! is_string( $address ) ) {
			return '';
		}

		return trim( preg_replace( '/\s+/', ' ', sanitize_text_field( $address ) ) );
	}

	/**
	 * Log integration errors without including customer data.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	private static function log_error( string $message ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error(
				$message,
				array( 'source' => 'address-autocomplete-for-woocommerce' )
			);
		}
	}
}
