=== BD Bangla Invoice – PDF Invoices for WooCommerce ===
Contributors: smrabby
Tags: woocommerce, invoice, pdf invoice, bangla, bangladesh
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Beautiful Bangla PDF invoices for WooCommerce: correct Bangla font built in, Bangla numerals, amount in words, A4 and 80mm thermal sizes.

== Description ==

BD Bangla Invoice generates professional PDF invoices in Bangla — no font uploads, no broken conjuncts. The Hind Siliguri font is built in, so Bangla text renders correctly out of the box.

**Features**
* Bangla PDF invoice with correct font shaping
* Bangla numerals (৳১,২৩৪) and amount in words ("এক হাজার দুইশত চৌত্রিশ টাকা মাত্র")
* Shop logo, name, address, phone, bKash/Nagad numbers from settings
* A4 and 80mm thermal printer sizes
* Packing slips for courier parcels
* Automatic PDF attachment to order emails
* Bulk print from the orders list
* Customer invoice download from My Account
* Shows payment TrxID and COD due amount when present

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install via the Plugins screen.
2. Activate BD Bangla Invoice (WooCommerce must be active).
3. Go to Settings → BD Bangla Invoice and add your shop details and logo.

== Frequently Asked Questions ==

= Why does Bangla break in other invoice plugins? =
Most PDF libraries need a Bangla font uploaded and configured manually. This plugin bundles the Hind Siliguri font, so it works immediately.

= Can I print on a thermal printer? =
Yes, choose the 80mm invoice from the order page.

== Screenshots ==

1. Bangla A4 invoice
2. Settings page
3. Thermal invoice

== Changelog ==

= 1.3.4 =
* Admin menu order polish (COD, Gateway, Invoice).

= 1.3.3 =
* Fixed shared BD Plugins admin menu so all submenus appear when multiple BD plugins are active.

= 1.3.2 =
* WordPress.org submission polish: text domain and output escaping fixes.

= 1.3.1 =
* English translations completed for the settings export/import box.

= 1.3.0 =
* Settings export/import (JSON); EN/BN language toggle; Overview analytics and language switcher.

= 1.2.1 =
* Overview plugin cards now show each plugin's own logo.

= 1.2.0 =
* Invoice design settings: 3 templates (Classic/Modern/Minimal), primary colour picker, show/hide logo and payment methods — with a live invoice preview on the right side of the settings page that updates as you type.

= 1.1.3 =
* Overview: inactive suite plugins can be activated, and missing ones installed/downloaded, directly from the Overview cards. Overview works with any single suite plugin active.

= 1.1.2 =
* Overview cards redesigned (gradient support card, service checklist, developer stats).

= 1.1.1 =
* Overview page now includes support, services and developer cards.

= 1.1.0 =
* Unlimited payment methods with instructions and QR codes (add/edit/delete), owner/cashier signature on invoices, and a professional payment-methods card on checkout. Settings moved under the new shared "BD Plugins" admin menu.

= 1.0.0 =
* Initial release
