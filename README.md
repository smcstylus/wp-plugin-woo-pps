<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# SMCstylus Woo Product Page Status

**A WooCommerce plugin for WordPress that adds finer product statuses: deactivate a product completely, keep its page reachable by URL only, or show it to logged-in customers only, with list filters, bulk actions and WPML sync.**

[![WordPress](https://img.shields.io/badge/WordPress-6.0%20–%207.1%20tested-21759B?logo=wordpress&logoColor=white)](#requirements)
[![WooCommerce](https://img.shields.io/badge/WooCommerce-11.1%20tested-96588A?logo=woocommerce&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](#requirements)
[![License: GPL v2 or later](https://img.shields.io/badge/License-GPLv2%20or%20later-2ea44f)](LICENSE)

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Features](#features) · [Uninstall](#uninstall)

</div>

---

## What it does

- **Three extra statuses:** Deactivated, Deactivated (Hidden) and Deactivated (Private), next to the native ones.
- **Bulk actions** on the product list to move many products to a status at once.
- **Filters** on the product list, with counters that follow the current WPML language.
- **A metabox** on the product edit screen to pick the status and see the catalog visibility.
- **WPML aware:** a status change is copied to every translation of the product.

## Requirements

- WordPress 6.0 or later (tested up to 7.1)
- WooCommerce (tested up to 11.1); the plugin shows a notice and does nothing without it
- PHP 7.4 or later
- WPML 4.0 or later is optional

## Install

Prerequisites: a WordPress site with WooCommerce active, and shell access (or the Plugins screen in the admin).

With WP-CLI, from the WordPress root:

```bash
git clone https://github.com/smcstylus/wp-plugin-woo-pps.git wp-content/plugins/smcstylus-woo-pps \
  && wp plugin activate smcstylus-woo-pps
```

<details>
<summary>Manual install from a zip</summary>

1. Download the repository as a zip from the GitHub page.
2. In the admin, open **Plugins > Add New > Upload Plugin**, choose the zip and install it.
3. Activate **SMCstylus Woo Product Page Status**.

If you unzip by hand, put the folder in `wp-content/plugins/` and name it `smcstylus-woo-pps`.

</details>

**First run:** open **Products > All Products**. The new filters appear above the list, the new bulk actions in the **Bulk actions** menu, and the **SMCstylus Product Status** box in the sidebar of the product edit screen.

**Update:** replace the plugin folder with the new version (`git pull` if you cloned it). A one-time repair runs by itself after an update (see [Repair tool](#repair-tool)).

## Features

### Statuses

| Status | Post status | Catalog visibility | What visitors get |
|---|---|---|---|
| Activate (Published) | `publish` | visible | The product is in the shop and in search. |
| Deactivate | `deactivate` | hidden | Completely hidden, like a draft. |
| Deactivate (Hidden) | `deactivate-hidden` | hidden | Not in the shop, categories or search; the page opens from its direct URL. |
| Deactivate (Private) | `deactivate-private` | hidden | Not in listings; the page opens for any logged-in user (customers included), and visitors who are not logged in get a 404. |

A product that is reachable by URL (Hidden, and Private for a logged-in user) is sent with `noindex, follow` so search engines do not list it; a Private page is also sent with no-cache headers so a shared cache does not keep it. Such a page also opens from the plain `?p=<id>` address that WordPress builds for products in these statuses.

**Catalog visibility is remembered.** Leaving Published remembers the product's catalog visibility (shop only, search only, hidden, ...) and Activate restores it; without a remembered value Activate sets "visible".

The private status is registered with `private => false` on purpose: WordPress' own private statuses need the `read_private_products` capability, which ordinary customers do not have, so the plugin grants single-page access itself.

### Product edit screen

The **SMCstylus Product Status** box (same permission rules as the bulk actions) lets you choose one of the statuses above (or Draft / Pending Review), shows the current catalog visibility and a short guide. A product that has another native status (for example Private or Scheduled) keeps it unless you pick a new one: the first option reads "Keep current".

### Bulk actions

Select products on **Products > All Products** and pick **Activate (Published)**, **Deactivate**, **Deactivate (Hidden)** or **Deactivate (Private)**. The user needs the `edit_product` capability for each product; the statuses that make a page reachable (Published, Hidden, Private) also need the product publish capability (`publish_products`), as publishing does in WordPress. Products the user may not change are skipped, and the notice counts the ones that were changed.

### Filters

Three filters sit next to the native ones (All, Published, Draft, Pending Review): **Deactivated**, **Deactivated (Hidden)** and **Deactivated (Private)**. The counters show the products of the current WPML language, so they match the rows in the table.

### WPML

With WPML active, saving a product or running a bulk action copies the status and catalog visibility to every translation that is not already in that status, and only to translations the user may change. The edit screen shows a note with the number of language versions. The sync runs when a product is saved from the metabox and on bulk actions. To give one translation a different status, change it afterwards on its own edit screen; the next metabox save of any language syncs them again.

### Repair tool

Older versions stored the catalog visibility in a deprecated way. The plugin repairs affected products once, the first time a shop manager opens the admin after an update, and adds **WooCommerce > PPS Repair Tool** to run the repair again by hand; it needs the `manage_woocommerce` capability and shows a report of what changed.

### Translations

Source strings are English with the text domain `smcstylus-woo-pps`; the template is `languages/smcstylus-woo-pps.pot` and a complete Romanian translation (`ro_RO`) is included.

## Configuration

There are no settings. Statuses are applied per product from the metabox, the bulk actions or the filters.

## Uninstall

Deactivating the plugin keeps the statuses stored on your products, but WordPress then no longer knows them. Before you delete the plugin, set the affected products back to Published (use the **Activate (Published)** bulk action). Deleting the plugin removes its files only; the option `smcstylus_woo_pps_repair_version` and the per-product remembered visibility (`_smcstylus_pps_previous_visibility`) stay in the database and are harmless.

## Links

- Repository: <https://github.com/smcstylus/wp-plugin-woo-pps>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/wp-plugin-woo-pps/issues>

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

© Mihai Calin Simion · [simion.mihai.calin@gmail.com](mailto:simion.mihai.calin@gmail.com) · [smcstylus.com](https://smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
