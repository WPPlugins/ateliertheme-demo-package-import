=== AtelierTheme Demo Package Import ===
Contributors: ateliertheme
Tags: demo import, themes, demo content, woocommerce
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Reusable schema-based demo importer with local ZIP packages, Media Library images, native WordPress content and optional WooCommerce catalog support.

== Description ==

AtelierTheme Demo Package Import separates the import engine from theme-specific packages and trusted PHP adapters. It works with registered local ZIP packages or administrator uploads. It does not download or install themes/plugins automatically.

* Appearance > Import Demo: inspect dependencies and item counts before importing.
* One durable task per authenticated AJAX request; reload and Resume after interruptions.
* Stable identities scoped by theme + package + item prevent duplicates on repeat imports.
* Completed imported content and merchant edits are retained. Existing terms are reused without replacement. Product SKU conflicts are reported before import.
* Import images into Media Library, posts, pages, categories/tags, classic menus and block navigation. Optional WooCommerce simple/variable/grouped/external products, variations, gallery, local/global attributes and stock use WooCommerce CRUD.
* Opt in to homepage, page assignments, menu locations and allowlisted theme integrations. Previous settings are snapshotted before writes.
* Schema 1 ZIP archives contain demo.json and declared media files. No PHP, external media download, order/customer/user/coupon import or automatic deletion of existing content.
* Includes theme-provided homepage preview cards, accessible selection and a larger image preview. Preview images are loaded from the same origin as the importer screen.
* Export is a separate author plugin: Atelier Demo Export. Customers need only Import.

The core has no WooCommerce dependency. The separate Riff & Keys package requires its theme adapter, WooCommerce, RiffKeys Card Tools, Contact Form 7 and MC4WP. Other themes provide their own package/adapter.

== Installation ==

1. Enable the PHP ZIP extension (ZipArchive) on your WordPress server.
2. Upload the plugin ZIP via Plugins > Add New > Upload Plugin and activate it.
3. Activate your target theme and the integrations listed by its demo package.
4. Open Appearance > Import Demo. Select a registered package or upload its ZIP.
5. Inspect requirements. Optionally apply demo setup and choose a homepage.
6. Click Import demo; leave the tab open. Reload this screen and Resume if interrupted.

Use a development/staging or fresh installation for the closest visual match. Existing slugs are preserved and new demo slugs may get suffixes. Existing product SKUs outside the package stop the import before it starts.

Pristine setup pages may be adopted only by a trusted theme adapter when Apply setup is selected. The engine checks edit capability and existing ownership, saves ateliertheme_dpi_content_backup_<job UUID> before hydration, and refuses conflicting ownership. The adapter must verify untouched native content. Edited pages are retained.

== Frequently Asked Questions ==

= Does it work with another theme? =
Yes. The core accepts a schema 1 package matching the active theme. See docs/DEVELOPER.md. Package authoring tools are in Atelier Demo Export. Custom post types, metadata, Customizer settings or page builders need a trusted PHP adapter; generic Elementor/WPBakery/WXR import is not claimed.

= What if I import twice? =
Completed imported objects are reused and their content is not overwritten. New or missing items can be added. An import is a content seed, not a synchronization tool for overwriting merchant content.

= What does Cancel do? =
It stops future tasks after the current batch and retains content already imported. It does not delete products or media. A new import can reuse completed items.

= Does it import store credentials or transactions? =
No. Users, customers, orders, reviews, coupons, API keys and payment/shipping/tax configuration are not in the supplied packages. Media is read from the ZIP, not downloaded from a source localhost URL. Configure integrations through their own settings.

= Is there a one-click undo? =
No. Apply setup is optional and backed up as ateliertheme_dpi_settings_backup_<job UUID> in WordPress options. A developer can inspect that snapshot to restore previous assignments. Content is retained rather than automatically deleted. See docs/DEVELOPER.md.

= What are the package limits? =
256 MB ZIP/expanded total, 25 MB per media file, 10 MB manifest, 2,501 archive entries and 4,000 total item keys, subject to lower host upload/memory/time limits. Use ASCII media filenames. Supported archive media: JPEG, PNG, WebP, GIF, AVIF, MP3, OGG, WAV, MP4 and PDF, also subject to WordPress/server MIME support. SVG/PHP/JS files are not accepted in content packages.

== Changelog ==

= 1.4.3 =
* Rename the plugin to AtelierTheme Demo Package Import and use its own prefix for public identifiers and new records.
* Preserve existing demo packages, saved jobs and trusted theme adapters through compatibility handling.
* Validate ZIP upload fields before passing them to WordPress.

= 1.4.2 =
* Acquire import locks atomically to prevent concurrent batches from processing the same item.
* Limit homepage preview images to the importer screen’s origin.
* Prepare the release package for WordPress.org distribution.

= 1.4.1 =
* Preserve original stored page-template metadata in setup-page adoption snapshots.
* Add native-page snapshot and legacy adapter API regression tests.
* Verify existing demo adapters with fresh, repeated and interrupted-upgrade imports.

= 1.4.0 =
* Add native grouped/external products and shared WooCommerce attributes to schema 1, with reference/URL/term validation before import.
* Keep catalog registration in the importer rather than theme adapters. Existing schema 1 packages remain supported.

= 1.3.1 =
* Add trusted setup-page adoption with explicit setup consent, capability/ownership checks and a durable content snapshot before hydration.

= 1.3.0 =
* Add homepage preview cards, selected-state controls, a keyboard-accessible image preview dialog, responsive layout and theme preview metadata hooks.
* Move all export routes/classes and authoring tools to the standalone Atelier Demo Export plugin. Existing importer jobs, identities and schema compatibility are preserved.

= 1.2.0 =
* Add authenticated Export Demo screen, private temporary ZIP downloads, WP-CLI export, typed dependency collection, related Media, product variations, menus, reusable blocks and theme profile APIs. Preserve existing importer data and legacy APIs.

= 1.1.0 =
* Rename to Atelier Demo Import, use ADI APIs with legacy compatibility, restructure PHP/view code and enforce four-space project formatting. Correct MC4WP editing-capability handling.

= 1.0.0 =
* Initial reusable package engine, authenticated resumable admin UI, WooCommerce support, extension hooks and authoring kit.
