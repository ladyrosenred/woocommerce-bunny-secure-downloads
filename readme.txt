=== In-Spiration Bunny.net Secure Downloads for WooCommerce ===
Contributors: in-spiration
Tags: woocommerce, bunnycdn, digital-downloads, secure-downloads
Requires at least: 6.5
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Expiring Bunny CDN downloads and a Bunny Storage file picker for WooCommerce downloadable products.

== Description ==

In-Spiration Bunny.net Secure Downloads for WooCommerce adds a narrow download adapter for WooCommerce:

* select files from one Bunny Storage Zone in the product editor;
* store `bunny://folder/file.ext` references in downloadable products;
* preserve WooCommerce download permissions, expiry and download limits;
* redirect authorized downloads to short-lived Bunny Advanced Token Authentication URLs;
* keep Bunny keys encrypted and server-side.

The WordPress server does not proxy or stream the file.

== Installation ==

1. Upload and activate the plugin with WooCommerce active.
2. Configure Bunny Storage and CDN values under WooCommerce > Bunny Downloads.
3. Enable Advanced Token Authentication on the Bunny Pull Zone.
4. Define `WC_BUNNY_SECRET_KEY` in wp-config.php for production.
5. Add a downloadable file to a WooCommerce product and choose it from Bunny Storage.

See README.md for complete setup and security documentation.

== Frequently Asked Questions ==

= Does this replace WooCommerce download permissions? =

No. WooCommerce performs its standard order, login, expiry and download-limit checks before this plugin creates a signed URL.

= Does it support Bunny Basic Token Authentication? =

No. Version 1.0.0 generates Advanced Token Authentication HMAC-SHA256 tokens with the `HS256-` prefix.

= Are file extensions restricted? =

No. Paths are security-validated, but no extension whitelist is applied.

== Changelog ==

= 1.0.4 =

* Accepted `bunny://...` downloadable files in WooCommerce product and variation save flows.
* Auto-approved submitted Bunny parent directories before WooCommerce validates downloadable files.

= 1.0.3 =

* Fixed double encryption of Bunny secrets when WordPress invokes the settings sanitizer more than once.
* Existing double-encrypted values are read compatibly without requiring the key to be entered again.

= 1.0.2 =

* A pasted Bunny Storage Zone URL now fills both the storage endpoint and, when empty, the Storage Zone Name.

= 1.0.1 =

* Storage endpoint and CDN hostname fields now accept pasted HTTP(S) URLs and normalize them to hostnames.

= 1.0.0 =

* Initial release.
* Encrypted Bunny Storage and CDN key storage.
* Bunny Storage admin file picker.
* WooCommerce-native permission flow with Advanced Token Authentication redirect.
