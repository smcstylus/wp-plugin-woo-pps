=== SMCstylus Woo Product Page Status ===
Contributors: smcstylus
Tags: woocommerce, product status, bulk actions, wpml, catalog visibility
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Requires Plugins: woocommerce

Finer product statuses for WooCommerce: deactivate, deactivate (hidden) and deactivate (private), with list filters, bulk actions and WPML sync.

== Description ==

SMCstylus Woo Product Page Status adds three statuses next to the native ones:

* **Deactivated:** the product is completely hidden, like a draft.
* **Deactivated (Hidden):** not in the shop, categories or search, but the page opens from its direct URL.
* **Deactivated (Private):** not in listings; the page opens for any logged-in user, and visitors who are not logged in get a 404.

Also included:

* Bulk actions on the product list.
* Filters on the product list, with counters that follow the current WPML language.
* A metabox on the product edit screen to choose the status and see the catalog visibility.
* WPML support: a status change is copied to all translations.
* A repair tool (WooCommerce > PPS Repair Tool) for products saved by old plugin versions; it also runs once after an update.

WooCommerce is required.

== Installation ==

1. Upload the `smcstylus-woo-pps` folder to `/wp-content/plugins/`, or install the zip from Plugins > Add New > Upload Plugin.
2. Activate the plugin through the Plugins screen (WooCommerce must be active).
3. Open Products > All Products to use the new filters and bulk actions.

== Frequently Asked Questions ==

= What happens to my products if I delete the plugin? =

They keep the stored status, but WordPress no longer knows it. Set them back to Published first (Activate (Published) bulk action).

== Changelog ==

= 1.3.3 =
* Changed: author identity and contact details (name Mihai-Călin SIMION, smcstylus@gmail.com, www.smcstylus.com); single author. No change in behaviour.

= 1.3.2 =
* Licence changed from MIT to GPLv2 or later, the licence of WordPress. No change in behaviour.

= 1.3.1 =
* Security: the status a product had before a save is recorded on the server, not read from the edit form, so it cannot be forged to skip the publish-capability check.

= 1.3.0 =
* Security: statuses that make a page reachable need the product publish capability; the WPML sync checks permissions for every product and translation and verifies the box nonce; the automatic repair waits for a shop manager.
* Fixed: scheduled products reappear in the All list; catalog visibility is remembered and restored on activation; one bulk notice instead of two; the plain ?p= address of a deactivated product works for the statuses meant to be reachable; reachable deactivated pages are noindex (Private also no-cache); translatable strings; the repair confirmation with apostrophes.
* Added: complete Romanian translation and an automated test suite.

= 1.2.0 =
* First public release, under the MIT licence.
* Fixes included: Deactivated (Hidden) opens by direct URL, Deactivated (Private) is visible to any logged-in user, WPML-aware counters, activation hook registered correctly, status no longer overwritten on save.
