=== Sprintplan Address Autocomplete for WooCommerce ===
Tags: woocommerce, checkout, address
Contributors: wpsprintplan
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 10.0
WC tested up to: 11.2.1
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Google Places address suggestions for WooCommerce checkout, gated by customer
opt-in.

== Description ==

Sprintplan Address Autocomplete for WooCommerce provides Google Places address suggestions
on classic WooCommerce checkout and WooCommerce Checkout Blocks. Merchants can
independently enable suggestions for billing and shipping addresses and
optionally restrict suggestions to up to 15 countries.

When an address selected from Google Places still matches the address submitted
at checkout, the plugin stores its latitude and longitude as private order
metadata:

* `_aafw_billing_latitude` and `_aafw_billing_longitude`
* `_aafw_shipping_latitude` and `_aafw_shipping_longitude`

On classic checkout, coordinates are saved using WooCommerce order CRUD.
Checkout Blocks provide address suggestions, but coordinates are not currently
saved to orders from the Blocks checkout. Manually entered or changed addresses
do not receive coordinates.

== Screenshots ==
1. Connect your Google API key and test the connection.
2. Choose billing and shipping fields, allowed countries and options.
3. Address suggestions on the WooCommerce checkout.

== Requirements ==

* WordPress 6.6 or newer
* WooCommerce 10.0 or newer
* PHP 7.4 or newer, subject to the WooCommerce version in use

The WooCommerce address-provider API used by this plugin was introduced in
WooCommerce 9.9. The documented minimum is WooCommerce 10.0. The plugin declares compatibility with HPOS and Checkout Blocks.

== Setup ==

1. Create a Google Maps Platform API key with both the Maps JavaScript API
   and Places API (New) enabled.
2. Restrict the browser key by HTTP referrer and API in Google Cloud.
3. In WooCommerce > Sprintplan Address Autocomplete, save the key and enable the plugin.
4. Choose whether to enable billing autocomplete, shipping autocomplete, or
   both. Optionally choose up to 15 allowed countries.
5. Use the API test on the settings page and verify your checkout experience
   on staging.
6. Publish store Terms of Use and a Privacy Policy that explain the Google
   Maps Platform integration and incorporate Google's applicable terms and
   privacy policy:
   https://cloud.google.com/maps-platform/terms
   https://policies.google.com/privacy

Google Cloud billing and API charges are the merchant's responsibility. The
browser key is sent to the customer's browser and should be appropriately
restricted in Google Cloud.

== Support ==

For product support, visit the publisher profile:
https://profiles.wordpress.org/wpsprintplan/

Marketplace customer support should be provided through the WooCommerce
Marketplace vendor support process.

== Data and privacy ==

Google Maps JavaScript and Places services are requested from Google only after
a customer opts in using the consent checkbox beside an enabled billing or
shipping address field and enters an address search. The address text being
searched, the restricted country codes (if configured), the API key, and
standard browser request information are sent to Google to provide address
suggestions. If the customer selects a suggestion, Google returns its address
components and coordinates to the browser. Unchecking the box prevents further
requests for that address field; it cannot retract data already sent. Manual
address entry remains available without opting in.

On the settings page, clicking **Test API** loads Google Maps JavaScript and
sends the sample address "1600 Amphitheatre Parkway" to Google Places to verify
the configured key. The test is not run until a merchant clicks the button.
Google Maps Platform terms and privacy requirements apply:
https://cloud.google.com/maps-platform/terms
https://policies.google.com/privacy

Google Places content is not persistently cached because Google's policies
restrict caching; checkout requests are debounced and use Google Autocomplete
session tokens. Merchants may separately opt in to displaying Google
attribution to customers from the plugin settings.

The plugin stores its settings, including the Google API key, in the site's
WordPress options. Settings are retained on uninstall by default; merchants
can explicitly enable settings deletion in the plugin settings. Existing order
coordinate metadata is retained on uninstall. Purchase and billing terms are
managed by the selected sales channel and are not validated or enforced by the
plugin.

Selected address coordinates are stored as private WooCommerce order metadata
when the submitted street address still matches the selected suggestion.
Coordinates are submitted by the customer's browser and range/address checked
by the plugin, but are not independently verified server-side. Do not treat
them as proof of a customer's physical location. Coordinates are included in
WooCommerce personal data exports and removed when WooCommerce erases personal
data from an order.

The plugin adds a suggested disclosure to the WordPress privacy policy editor.
Review and adapt it for your store's use of Google Maps Platform and applicable
privacy requirements.

== Changelog ==

= 1.0.5 =
* Use uniquely prefixed settings identifiers and migrate existing settings.
* Make customer-facing Google attribution an explicit merchant opt-in.
* Expand Google Maps Platform data-use disclosures and policy links.

= 1.0.4 =
* Rename the plugin to Sprintplan Address Autocomplete for WooCommerce.
* Improve plugin submission metadata and licensing documentation.
* Remove duplicate changelog documentation.
* Correct WordPress compatibility headers and contributor attribution.
* Show only the Google consent checkbox on checkout and remove checkout disclosure links.

= 1.0.3 =
* Require customer consent before sending checkout address text to Google.
* Add an explicit disclosure for the sample address sent by the admin API test.
* Internationalize JavaScript messages and include the translation catalog.

= 1.0.2 =
* Remove inline JavaScript configuration in favor of escaped script data
  attributes.
* Keep plugin settings on uninstall by default, with an explicit deletion
  option.
* Add stylesheet tables of contents and clarify checkout compatibility
  metadata.

= 1.0.1 =
* Enable Google Places address autocomplete on WooCommerce Checkout Blocks.
* Retain the classic checkout fallback and limit coordinate-order metadata
  handling to classic checkout.

= 1.0.0 =
* Add WooCommerce personal data export and erasure support for order coordinates.
* Add a privacy-policy disclosure for Google Places data processing.
* Validate the WooCommerce checkout nonce before accepting coordinate data.
* Add Marketplace plugin and WooCommerce compatibility headers.

= 0.1.0 =
* Added WooCommerce settings for Google Places (New), billing/shipping toggles,
  country restrictions, and an API connection test.
* Added Google Places suggestions and address-field mapping on classic checkout.
* Added validated billing and shipping coordinate order metadata using
  WooCommerce CRUD.
* Left Checkout Blocks unchanged in the initial release.
* Added uninstall cleanup for the plugin settings option.
