<?php
/**
 * Admin settings page and option validation.
 *
 * @package SprintplanAddressAutocompleteForWooCommerce
 */

namespace SprintplanAddressAutocompleteForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders plugin settings.
 */
class Settings {


	/**
	 * Settings option name.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'sprintplan_address_autocomplete_for_woocommerce_settings';

	/**
	 * Previous settings option name, retained for one-time migration.
	 *
	 * @var string
	 */
	const LEGACY_OPTION_NAME = 'address_autocomplete_for_woocommerce_settings';

	/**
	 * Settings group used by the WordPress Settings API.
	 *
	 * @var string
	 */
	const OPTION_GROUP = 'sprintplan_address_autocomplete_for_woocommerce_settings_group';

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'address-autocomplete-for-woocommerce';

	/**
	 * Register settings and admin hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		self::migrate_legacy_settings();
		add_action( 'admin_menu', array( self::class, 'add_menu_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_aafw_hash_tested_api_key', array( self::class, 'hash_tested_api_key' ) );
		add_filter(
			'option_page_capability_' . self::OPTION_GROUP,
			array( self::class, 'get_settings_capability' )
		);
	}

	/**
	 * Move settings saved by earlier versions to the uniquely prefixed option.
	 *
	 * @return void
	 */
	private static function migrate_legacy_settings(): void {
		if ( false !== get_option( self::OPTION_NAME, false ) ) {
			return;
		}

		$legacy_settings = get_option( self::LEGACY_OPTION_NAME, false );
		if ( false !== $legacy_settings && add_option( self::OPTION_NAME, $legacy_settings ) ) {
			delete_option( self::LEGACY_OPTION_NAME );
		}
	}

	/**
	 * Add the settings page under WooCommerce.
	 *
	 * @return void
	 */
	public static function add_menu_page(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Sprintplan Address Autocomplete for WooCommerce', 'address-autocomplete-for-woocommerce' ),
			__( 'Sprintplan Address Autocomplete', 'address-autocomplete-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
	}

	/**
	 * Register the settings option and its sanitizer.
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Return defaults for all settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'aa_provider'                   => 'google_new',
			'aa_api_key'                    => '',
			'aa_api_key_status'             => 'not_added',
			'aa_api_key_status_key_hash'    => '',
			'aa_enabled'                    => false,
			'aa_billing_enabled'            => true,
			'aa_shipping_enabled'           => true,
			'aa_google_attribution_enabled' => false,
			'aa_allowed_countries'          => array(),
			'aa_delete_data_on_uninstall'   => false,
		);
	}

	/**
	 * Sanitize submitted settings while preserving saved passwords left blank.
	 *
	 * @param  mixed $input Submitted settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ): array {
		$defaults = self::get_defaults();
		$current  = get_option( self::OPTION_NAME, $defaults );

		if ( ! is_array( $current ) ) {
			$current = $defaults;
		}

		if ( ! is_array( $input ) ) {
			add_settings_error(
				self::OPTION_NAME,
				'invalid_settings',
				__(
					'Settings were not saved because the submitted data was invalid.',
					'address-autocomplete-for-woocommerce'
				)
			);
			return $current;
		}

		$provider = isset( $input['aa_provider'] ) && is_string( $input['aa_provider'] )
		? sanitize_key( $input['aa_provider'] )
		: '';

		if ( 'google_new' !== $provider ) {
			add_settings_error(
				self::OPTION_NAME,
				'invalid_provider',
				__( 'The selected address provider is not supported.', 'address-autocomplete-for-woocommerce' )
			);
			$provider = $defaults['aa_provider'];
		}

		$settings = array(
			'aa_provider'                   => $provider,
			'aa_api_key'                    => self::sanitize_password_setting( $input, $current, 'aa_api_key' ),
			'aa_api_key_status'             => 'not_added',
			'aa_api_key_status_key_hash'    => '',
			'aa_enabled'                    => self::is_checked( $input, 'aa_enabled' ),
			'aa_billing_enabled'            => self::is_checked( $input, 'aa_billing_enabled' ),
			'aa_shipping_enabled'           => self::is_checked( $input, 'aa_shipping_enabled' ),
			'aa_google_attribution_enabled' => self::is_checked( $input, 'aa_google_attribution_enabled' ),
			'aa_allowed_countries'          => self::sanitize_country_codes( $input ),
			'aa_delete_data_on_uninstall'   => self::is_checked( $input, 'aa_delete_data_on_uninstall' ),
		);

		$api_key_status                         = self::sanitize_api_key_status( $input, $current, $settings['aa_api_key'] );
		$settings['aa_api_key_status']          = $api_key_status['status'];
		$settings['aa_api_key_status_key_hash'] = $api_key_status['key_hash'];

		if ( $settings['aa_enabled'] && '' === trim( $settings['aa_api_key'] ) ) {
			add_settings_error(
				self::OPTION_NAME,
				'missing_api_key',
				__(
					'Autocomplete was disabled because a Google API key is required.',
					'address-autocomplete-for-woocommerce'
				)
			);
			$settings['aa_enabled'] = false;
		}

		return $settings;
	}

	/**
	 * Enforce the WooCommerce settings capability for this option group.
	 *
	 * @return string
	 */
	public static function get_settings_capability(): string {
		return 'manage_woocommerce';
	}

	/**
	 * Return a fingerprint for a tested key without storing or returning the key.
	 *
	 * @return void
	 */
	public static function hash_tested_api_key(): void {
		check_ajax_referer( 'aafw_api_key_test', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array(
					'message' => __(
						'You do not have permission to test this API key.',
						'address-autocomplete-for-woocommerce'
					),
				),
				403
			);
		}

		$api_key = isset( $_POST['api_key'] ) && is_string( $_POST['api_key'] )
		? sanitize_text_field( wp_unslash( $_POST['api_key'] ) )
		: '';
		if ( '' === $api_key ) {
			wp_send_json_error(
				array(
					'message' => __(
						'An API key is required to record its test result.',
						'address-autocomplete-for-woocommerce'
					),
				),
				400
			);
		}

		wp_send_json_success(
			array( 'key_hash' => hash( 'sha256', $api_key ) )
		);
	}

	/**
	 * Enqueue styles and brand fonts only on this plugin's settings page.
	 *
	 * @param  string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'woocommerce_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'aafw-admin',
			AAFW_PLUGIN_URL . 'assets/admin/settings.css',
			array(),
			(string) filemtime( AAFW_PLUGIN_DIR . 'assets/admin/settings.css' )
		);
		wp_enqueue_script(
			'aafw-admin-settings',
			AAFW_PLUGIN_URL . 'assets/admin/settings.js',
			array(),
			(string) filemtime( AAFW_PLUGIN_DIR . 'assets/admin/settings.js' ),
			true
		);
	}

	/**
	 * Render the settings screen.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__(
					'You do not have permission to access these settings.',
					'address-autocomplete-for-woocommerce'
				)
			);
		}

		$settings = get_option( self::OPTION_NAME, self::get_defaults() );
		if ( ! is_array( $settings ) ) {
			$settings = self::get_defaults();
		}

		$settings                      = wp_parse_args( $settings, self::get_defaults() );
		$settings['aa_api_key_status'] = self::get_api_key_status( $settings );
		$countries                     = WC()->countries->get_countries();
		?>
		<div class="wrap aafw-settings">
			<header class="aafw-header">
				<p class="aafw-eyebrow">
		<?php esc_html_e( 'WooCommerce checkout', 'address-autocomplete-for-woocommerce' ); ?>
				</p>
				<h1>
		<?php esc_html_e( 'Sprintplan Address Autocomplete', 'address-autocomplete-for-woocommerce' ); ?>
				</h1>
				<p>
		<?php esc_html_e( 'Addresses done in one tap.', 'address-autocomplete-for-woocommerce' ); ?>
				</p>
			</header>

		<?php settings_errors( self::OPTION_NAME ); ?>

			<form action="options.php" method="post">
		<?php settings_fields( self::OPTION_GROUP ); ?>
		<?php self::render_provider_section( $settings ); ?>
		<?php self::render_checkout_section( $settings, $countries ); ?>
		<?php submit_button( __( 'Save settings', 'address-autocomplete-for-woocommerce' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render provider credentials fields without revealing stored secrets.
	 *
	 * @param  array<string, mixed> $settings Current settings.
	 * @return void
	 */
	private static function render_provider_section( array $settings ): void {
		?>
		<section class="aafw-card" aria-labelledby="aafw-provider-heading">
			<h2 id="aafw-provider-heading">
		<?php esc_html_e( 'Address provider', 'address-autocomplete-for-woocommerce' ); ?>
			</h2>
			<p>
		<?php
		esc_html_e(
			'Add your Google key from Google Cloud. Restrict it by HTTP referrer and API.',
			'address-autocomplete-for-woocommerce'
		);
		?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="aafw-provider">
		<?php esc_html_e( 'Provider', 'address-autocomplete-for-woocommerce' ); ?>
						</label>
					</th>
					<td>
						<select id="aafw-provider" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_provider]">
							<option value="google_new" <?php selected( $settings['aa_provider'], 'google_new' ); ?>>
								<?php esc_html_e( 'Google Places (New)', 'address-autocomplete-for-woocommerce' ); ?>
							</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="aafw-api-key">
		<?php esc_html_e( 'Google API key', 'address-autocomplete-for-woocommerce' ); ?>
						</label>
					</th>
					<td>
						<input
							id="aafw-api-key"
							class="regular-text"
							type="password"
							autocomplete="new-password"
							name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_api_key]"
							value=""
						/>
						<p class="description"><?php self::render_secret_status( $settings['aa_api_key'] ); ?></p>
						<p
							id="aafw-api-key-status"
							class="description"
							data-state="<?php echo esc_attr( $settings['aa_api_key_status'] ); ?>"
							role="status"
							aria-live="polite"
						>
		<?php echo esc_html( self::get_api_key_status_label( $settings['aa_api_key_status'] ) ); ?>
						</p>
						<input
							id="aafw-api-key-test-status"
							type="hidden"
							name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_api_key_test_status]"
							value=""
						/>
						<input
							id="aafw-api-key-tested-hash"
							type="hidden"
							name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_api_key_tested_hash]"
							value=""
						/>
						<label for="aafw-clear-api-key">
							<input
								id="aafw-clear-api-key"
								type="checkbox"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[clear_aa_api_key]"
								value="1"
							/>
		<?php esc_html_e( 'Remove the saved API key', 'address-autocomplete-for-woocommerce' ); ?>
						</label>
						<p class="description">
		<?php
		esc_html_e(
			'Stored in WordPress options. Restrict by HTTP referrer and API in Google Cloud.',
			'address-autocomplete-for-woocommerce'
		);
		?>
						</p>
						<p id="aafw-api-test-disclosure" class="description">
							<?php
							printf(
								/* translators: %s: example street address sent to Google Places during an API test. */
								esc_html__(
									'Clicking Test API sends the sample address "%s" to Google Places to check the connection.',
									'address-autocomplete-for-woocommerce'
								),
								esc_html( '1600 Amphitheatre Parkway' )
							);
							?>
						</p>
						<button id="aafw-test-api" class="button" type="button" aria-describedby="aafw-api-test-disclosure">
			<?php esc_html_e( 'Test API', 'address-autocomplete-for-woocommerce' ); ?>
						</button>
						<button id="aafw-reset-api-test" class="button" type="button" hidden>
			<?php esc_html_e( 'Test another key', 'address-autocomplete-for-woocommerce' ); ?>
						</button>
						<p class="description">
			<?php
			esc_html_e(
				'Google Cloud billing and API charges are managed by you.',
				'address-autocomplete-for-woocommerce'
			);
			?>
							<a
								href="https://developers.google.com/maps/documentation/javascript/get-api-key"
								target="_blank"
								rel="noopener noreferrer"
							>
								<?php esc_html_e( 'Google Cloud setup documentation', 'address-autocomplete-for-woocommerce' ); ?>
							</a>
						</p>
						<p id="aafw-api-test-status" class="description" role="status" aria-live="polite"></p>
					</td>
				</tr>
			</table>
		</section>
		<?php
	}

	/**
	 * Render checkout enablement and country restriction controls.
	 *
	 * @param  array<string, mixed>  $settings  Current settings.
	 * @param  array<string, string> $countries WooCommerce country names keyed by country code.
	 * @return void
	 */
	private static function render_checkout_section( array $settings, array $countries ): void {
		$allowed_countries = is_array( $settings['aa_allowed_countries'] )
		? $settings['aa_allowed_countries']
		: array();
		?>
		<section class="aafw-card" aria-labelledby="aafw-checkout-heading">
			<h2 id="aafw-checkout-heading">
		<?php esc_html_e( 'Checkout fields', 'address-autocomplete-for-woocommerce' ); ?>
			</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
		<?php esc_html_e( 'Enable autocomplete', 'address-autocomplete-for-woocommerce' ); ?>
					</th>
					<td>
						<label for="aafw-enabled">
							<input
								id="aafw-enabled"
								type="checkbox"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_enabled]"
								value="1"
								<?php checked( $settings['aa_enabled'] ); ?>
							/>
		<?php
		esc_html_e(
			'Enable address autocomplete on checkout',
			'address-autocomplete-for-woocommerce'
		);
		?>
						</label>
						<p class="description">
			<?php
			esc_html_e(
				'Address text is sent to Google Places only after consent. Available in classic checkout and Checkout Blocks.',
				'address-autocomplete-for-woocommerce'
			);
			?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
		<?php esc_html_e( 'Checkout addresses', 'address-autocomplete-for-woocommerce' ); ?>
					</th>
					<td>
						<label for="aafw-billing-enabled">
							<input
								id="aafw-billing-enabled"
								type="checkbox"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_billing_enabled]"
								value="1"
								<?php checked( $settings['aa_billing_enabled'] ); ?>
							/>
			<?php esc_html_e( 'Billing address', 'address-autocomplete-for-woocommerce' ); ?>
						</label><br />
						<label for="aafw-shipping-enabled">
							<input
								id="aafw-shipping-enabled"
								type="checkbox"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_shipping_enabled]"
								value="1"
								<?php checked( $settings['aa_shipping_enabled'] ); ?>
							/>
			<?php esc_html_e( 'Shipping address', 'address-autocomplete-for-woocommerce' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<?php esc_html_e( 'Google attribution', 'address-autocomplete-for-woocommerce' ); ?>
					</th>
					<td>
						<label for="aafw-google-attribution-enabled">
							<input
								id="aafw-google-attribution-enabled"
								type="checkbox"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_google_attribution_enabled]"
								value="1"
								<?php checked( $settings['aa_google_attribution_enabled'] ); ?>
							/>
							<?php esc_html_e( 'Display Google attribution on checkout', 'address-autocomplete-for-woocommerce' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'Customer-facing Google attribution is hidden unless you enable this option.', 'address-autocomplete-for-woocommerce' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="aafw-allowed-countries">
			<?php esc_html_e( 'Allowed countries', 'address-autocomplete-for-woocommerce' ); ?>
						</label>
					</th>
					<td>
						<select
							id="aafw-allowed-countries"
							class="aafw-country-select"
							multiple="multiple"
							size="8"
							name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_allowed_countries][]"
						>
			<?php foreach ( $countries as $country_code => $country_name ) : ?>
								<option
									value="<?php echo esc_attr( $country_code ); ?>"
				<?php selected( in_array( $country_code, $allowed_countries, true ) ); ?>
								>
				<?php echo esc_html( $country_name ); ?>
								</option>
			<?php endforeach; ?>
						</select>
						<p>
							<button id="aafw-clear-countries" class="button" type="button">
			<?php esc_html_e( 'Clear all countries', 'address-autocomplete-for-woocommerce' ); ?>
							</button>
						</p>
						<p class="description">
			<?php
			esc_html_e(
				'Select up to 15 countries to restrict suggestions. Leave empty to allow all countries.',
				'address-autocomplete-for-woocommerce'
			);
			?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<?php esc_html_e( 'Uninstall', 'address-autocomplete-for-woocommerce' ); ?>
					</th>
					<td>
						<label for="aafw-delete-data-on-uninstall">
							<input
								id="aafw-delete-data-on-uninstall"
								type="checkbox"
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[aa_delete_data_on_uninstall]"
								value="1"
								<?php checked( $settings['aa_delete_data_on_uninstall'] ); ?>
							/>
							<?php esc_html_e( 'Delete plugin settings when uninstalling', 'address-autocomplete-for-woocommerce' ); ?>
						</label>
						<p class="description">
							<?php
							esc_html_e(
								'Settings are kept by default. Existing order coordinates are retained regardless of this setting.',
								'address-autocomplete-for-woocommerce'
							);
							?>
						</p>
					</td>
				</tr>
			</table>
		</section>
		<?php
	}

	/**
	 * Preserve a saved credential when the replacement field is blank.
	 *
	 * @param  array<string, mixed> $input   Submitted settings.
	 * @param  array<string, mixed> $current Current settings.
	 * @param  string               $key     Credential setting key.
	 * @return string
	 */
	private static function sanitize_password_setting(
		array $input,
		array $current,
		string $key
	): string {
		$clear_key = 'clear_' . $key;
		if ( isset( $input[ $clear_key ] )
			&& is_scalar( $input[ $clear_key ] )
			&& '1' === (string) $input[ $clear_key ]
		) {
			return '';
		}

		if ( ! isset( $input[ $key ] )
			|| ! is_string( $input[ $key ] )
			|| '' === trim( $input[ $key ] )
		) {
			return isset( $current[ $key ] ) && is_string( $current[ $key ] )
			? $current[ $key ]
			: '';
		}

		return sanitize_text_field( $input[ $key ] );
	}

	/**
	 * Keep a test result only when it is tied to the API key being saved.
	 *
	 * @param  array<string, mixed> $input   Submitted settings.
	 * @param  array<string, mixed> $current Current settings.
	 * @param  string               $api_key Sanitized API key to save.
	 * @return array{status: string, key_hash: string}
	 */
	private static function sanitize_api_key_status(
		array $input,
		array $current,
		string $api_key
	): array {
		if ( '' === $api_key ) {
			return array(
				'status'   => 'not_added',
				'key_hash' => '',
			);
		}

		$key_hash    = hash( 'sha256', $api_key );
		$test_status = isset( $input['aa_api_key_test_status'] ) && is_string( $input['aa_api_key_test_status'] )
		? sanitize_key( $input['aa_api_key_test_status'] )
		: '';
		$tested_hash = isset( $input['aa_api_key_tested_hash'] ) && is_string( $input['aa_api_key_tested_hash'] )
		? strtolower( $input['aa_api_key_tested_hash'] )
		: '';

		if ( in_array( $test_status, array( 'verified', 'invalid' ), true )
			&& preg_match( '/^[a-f0-9]{64}$/', $tested_hash )
			&& hash_equals( $key_hash, $tested_hash )
		) {
			return array(
				'status'   => $test_status,
				'key_hash' => $key_hash,
			);
		}

		if ( isset( $current['aa_api_key'] )
			&& is_string( $current['aa_api_key'] )
			&& hash_equals( $key_hash, hash( 'sha256', $current['aa_api_key'] ) )
			&& isset( $current['aa_api_key_status'], $current['aa_api_key_status_key_hash'] )
			&& in_array( $current['aa_api_key_status'], array( 'verified', 'invalid', 'not_tested' ), true )
			&& is_string( $current['aa_api_key_status_key_hash'] )
			&& hash_equals( $key_hash, $current['aa_api_key_status_key_hash'] )
		) {
			return array(
				'status'   => $current['aa_api_key_status'],
				'key_hash' => $key_hash,
			);
		}

		return array(
			'status'   => 'not_tested',
			'key_hash' => $key_hash,
		);
	}

	/**
	 * Return the status only when it is bound to the currently saved key.
	 *
	 * @param  array<string, mixed> $settings Plugin settings.
	 * @return string
	 */
	private static function get_api_key_status( array $settings ): string {
		if ( empty( $settings['aa_api_key'] ) || ! is_string( $settings['aa_api_key'] ) ) {
			return 'not_added';
		}

		$status   = isset( $settings['aa_api_key_status'] ) && is_string( $settings['aa_api_key_status'] )
		? $settings['aa_api_key_status']
		: '';
		$key_hash = isset( $settings['aa_api_key_status_key_hash'] ) && is_string( $settings['aa_api_key_status_key_hash'] )
		? $settings['aa_api_key_status_key_hash']
		: '';

		if ( ! in_array( $status, array( 'verified', 'invalid', 'not_tested' ), true )
			|| ! hash_equals( hash( 'sha256', $settings['aa_api_key'] ), $key_hash )
		) {
			return 'not_tested';
		}

		return $status;
	}

	/**
	 * Get the user-facing API key verification label.
	 *
	 * @param  string $status Verification status.
	 * @return string
	 */
	private static function get_api_key_status_label( string $status ): string {
		$labels = array(
			'not_added'  => __( 'API key status: Not added.', 'address-autocomplete-for-woocommerce' ),
			'not_tested' => __(
				'API key status: Not verified yet. Test and save the key to verify it.',
				'address-autocomplete-for-woocommerce'
			),
			'verified'   => __( 'API key status: Verified successfully.', 'address-autocomplete-for-woocommerce' ),
			'invalid'    => __(
				'API key status: Invalid or unable to access the required Google APIs.',
				'address-autocomplete-for-woocommerce'
			),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $labels['not_tested'];
	}

	/**
	 * Sanitize the selected country codes.
	 *
	 * @param  array<string, mixed> $input Submitted settings.
	 * @return string[]
	 */
	private static function sanitize_country_codes( array $input ): array {
		if ( ! isset( $input['aa_allowed_countries'] )
			|| ! is_array( $input['aa_allowed_countries'] )
		) {
			return array();
		}

		$available_countries = array();
		if ( function_exists( 'WC' ) ) {
			$woocommerce = WC();
			if ( is_object( $woocommerce )
				&& isset( $woocommerce->countries )
				&& is_object( $woocommerce->countries )
				&& method_exists( $woocommerce->countries, 'get_countries' )
			) {
				$available_countries = $woocommerce->countries->get_countries();
			}
		}

		$countries       = array();
		$invalid_country = false;
		foreach ( $input['aa_allowed_countries'] as $country_code ) {
			if ( ! is_string( $country_code ) ) {
				$invalid_country = true;
				continue;
			}

			$country_code = strtoupper( sanitize_text_field( $country_code ) );
			if ( 2 !== strlen( $country_code )
				|| ! ctype_alpha( $country_code )
				|| ( ! empty( $available_countries ) && ! array_key_exists( $country_code, $available_countries ) )
			) {
				$invalid_country = true;
				continue;
			}

			$countries[] = $country_code;
		}

		if ( $invalid_country ) {
			add_settings_error(
				self::OPTION_NAME,
				'invalid_countries',
				__(
					'Invalid country codes were removed from the allowed countries.',
					'address-autocomplete-for-woocommerce'
				)
			);
		}

		$countries = array_values( array_unique( $countries ) );
		if ( count( $countries ) > 15 ) {
			add_settings_error(
				self::OPTION_NAME,
				'too_many_countries',
				__(
					'Google Places supports up to 15 allowed countries. Additional countries were omitted.',
					'address-autocomplete-for-woocommerce'
				)
			);
			$countries = array_slice( $countries, 0, 15 );
		}

		return $countries;
	}

	/**
	 * Determine whether a checkbox was selected.
	 *
	 * @param  array<string, mixed> $input Submitted settings.
	 * @param  string               $key   Checkbox setting key.
	 * @return bool
	 */
	private static function is_checked( array $input, string $key ): bool {
		return isset( $input[ $key ] )
		&& is_scalar( $input[ $key ] )
		&& '1' === (string) $input[ $key ];
	}

	/**
	 * Show whether a credential exists without exposing its value.
	 *
	 * @param  mixed $secret Stored credential.
	 * @return void
	 */
	private static function render_secret_status( $secret ): void {
		if ( is_string( $secret ) && '' !== $secret ) {
			esc_html_e(
				'A value is saved. Leave this field blank to keep it.',
				'address-autocomplete-for-woocommerce'
			);
			return;
		}

		esc_html_e( 'No value saved.', 'address-autocomplete-for-woocommerce' );
	}

}
