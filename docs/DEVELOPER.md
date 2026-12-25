# AtelierTheme Demo Package Import — Package authoring

The GPL plugin is the reusable engine. A theme supplies schema 1 JSON, bundled media and optional trusted PHP filters. The Riff & Keys adapter lives in that theme's `inc/demo-import.php`, outside the engine. Theme activation never starts an import.

## Build and register

Copy `examples/starter/`, edit its manifest, then run:

```sh
php /path/to/ateliertheme-demo-package-import/../atelier-demo-export/tools/build-package.php /absolute/demo-source /absolute/output-demo.zip
```

The CLI builder writes a new ZIP, computes SHA-256 for each declared media file and refuses to overwrite an existing output. The folder contains `demo.json` plus files under `media/`; it is not a theme/plugin installer. Media paths must be ASCII, relative, within that folder and use accepted extensions. The builder also refuses symlinks pointing outside the source folder. Inspect the ZIP in WordPress before distributing it.

The administrator can upload a package directly. To supply a chooser entry instead, register a readable **local filesystem** ZIP path from theme PHP:

```php
add_filter( 'ateliertheme_dpi_demo_packages', static function ( $packages ) {
    $packages['my-theme-default'] = array(
        'name' => 'My Theme — Default demo',
        'path' => get_theme_file_path( 'demo/default.zip' ),
    );
    return $packages;
} );
```

External URL download and executable PHP inside a demo ZIP are deliberately unsupported. Deliver large demo archives separately if preferred. Riff & Keys checks `WP_CONTENT_DIR . '/demo-packs/riffkeys-demo.zip'` for its optional chooser entry; uploading its ZIP works without that directory.

## Schema 1

Top-level fields: `schema: 1`, stable `id`, `name`, target `theme` (exact active stylesheet slug), optional `description`/`requires`, and arrays `media`, `terms`, `posts`, `menus`, plus `settings`. `requires` maps plugin basenames to readable labels. The importer reports missing integrations without installing or activating them.

Item keys are unique across all sections and use ASCII letters, digits, periods, hyphens or underscores (maximum 100 characters, starting with a letter/digit). Identities are scoped by **theme + package ID + item key**. Keep keys stable on repeat imports. Changing the package ID creates another seed rather than updating old merchant content.

| Section | Fields |
|---|---|
| media | `key`, `file`, `sha256`, `title`, optional `alt`, allowlisted `meta` |
| terms | `key`, `taxonomy`, `name`, `slug`; optional `description`, parent term key, thumbnail media key |
| posts | `key`, `type`, `title`, `slug`, `content`; optional `excerpt`, `status` (publish/draft/private), `comments`, `menu_order`, parent post key, thumbnail media key, `terms` mapping taxonomy to term keys, allowlisted `meta` |
| menus | `key`, `name`, `items`; each item has `title`, a `post` item key or custom `url`, and optional zero-based parent item index. Parents precede children. |
| settings | `homepages` (page key to label), `pages` (supported WordPress option to page key), `menu_locations` (registered theme location to menu key), trusted-adapter `options` |

Native post types: post, page, wp_navigation, product, product_variation, wpcf7_contact_form and mc4wp-form. Products/forms still require their plugins and appropriate adapter/capabilities. Users, attachments through the posts section, transactions, coupons, templates and global-style records are blocked. Media is imported only through the dedicated media section. This version does not import arbitrary WXR/SQL, widget exports or page builders automatically.

## Portable references

| Token | Destination value |
|---|---|
| `{{site}}` | Home URL without a trailing slash |
| `{{theme}}` | Current parent theme directory URL |
| `{{id:item-key}}` | Imported object ID |
| `{{url:post-key}}` | Destination post/page permalink (WordPress ID URLs also resolve forward links) |
| `{{media:media-key:full}}` | Attachment image URL; a registered size such as `large` may replace `full` |
| `{{hash:form-key}}` | Site-specific CF7 form hash after that form has been hydrated |

Use reference keys, not source WordPress IDs or localhost URLs. In JSON **inside serialized block content**, numeric ID tokens must be unquoted so they become numbers after replacement. For example the manifest's content string can contain:

```html
<!-- wp:image {"id":{{id:cover}},"sizeSlug":"full"} -->
<figure class="wp-block-image size-full"><img src="{{media:cover:full}}" class="wp-image-{{id:cover}}" alt="Demo cover"/></figure>
<!-- /wp:image -->
```

The outer `demo.json` still encodes that HTML as a valid JSON string. Its block attributes become valid after token resolution. Put providers before consumers when a dependency needs to be hydrated first: a CF7 form precedes a page using its hash; variable product parents precede variations. Post skeleton allocation handles ordinary forward IDs and URLs. Do not export srcset/loading markup from rendered frontend HTML; WordPress supplies destination metadata.

## WooCommerce section

A `product` or `product_variation` post adds `sku` and a `product` object. `kind` is simple, variable, variation, grouped or external (grouped/external require 1.4.0+). Supported fields: regular_price, sale_price, manage_stock, stock_quantity, stock_status, weight/length/width/height, virtual, featured, gallery media keys, attributes and variable defaults. Prices are decimal strings. For simple/variable products, attributes are arrays of `{name,options,visible,variation}` representing local attributes. For variations, attributes map sanitized attribute names to selected values, with a parent variable product key on the post.

Export SKU and stock using WooCommerce's **edit context**, especially variations, so inherited view values do not duplicate the parent SKU. Product data is saved through native CRUD and parent variation prices are synchronized. Subscription and downloadable products need additional adapters and are not claimed by this catalog schema. Existing conflicting SKUs stop preflight instead of replacing products. No checkout gateway, shipping, tax or transaction settings are copied.

## Extension hooks

- `ateliertheme_dpi_demo_packages( array $packages )`: chooser entries with local paths.
- `ateliertheme_dpi_allowed_post_types( array $types )`: additional registered content types; core blocked types remain blocked.
- `ateliertheme_dpi_allowed_taxonomies( array $taxonomies )`: additional registered content taxonomies.
- `ateliertheme_dpi_allowed_meta_keys( array $keys, string $post_type, string $package_id )`: exact metadata keys your adapter understands. Defaults to `_wp_page_template`. Do not enable attachment file paths, ownership markers, capabilities or unreviewed arbitrary metadata.
- `ateliertheme_dpi_allowed_options( array $names, string $package_id, string $theme )`: exact theme integration options. Empty by default. Never enable credentials or security/payment options.
- `ateliertheme_dpi_reuse_post( int $id, array $item, string $package_id )`: reuse a known existing post **read-only**; its content/metadata is not hydrated. Riff & Keys uses this for an existing MC4WP form.
- `ateliertheme_dpi_can_create_post( bool $allowed, array $item, string $package_id )`: trusted integration capability mapping. Respect a plugin's own restrictions. Riff & Keys permits its first MC4WP form using manage_options and reuses an existing form.
- `ateliertheme_dpi_contact_form_imported( int $id, array $item )`: generate a destination CF7 hash through its own API.
- `ateliertheme_dpi_post_imported( int $id, array $item, array $map, string $package_id )`: additional handling for a new/incomplete imported post.
- `ateliertheme_dpi_apply_settings( array $settings, array $map, array $manifest )`: opt-in setup only. Adapter writes outside the built-in option plan must supply their own snapshot and validation.
- `ateliertheme_dpi_import_complete( array $manifest, array $map )`: completion housekeeping; it may run again after an interrupted final checkpoint, so keep it idempotent.

Riff & Keys allows only its presentation metadata, CF7 demo properties, MC4WP form settings and `riffkeys_media_assets` / `riffkeys_demo_pages` options. These hooks remain in the theme; the core ZIP contains no hardcoded Riff & Keys adapter or demo media.

## Lifecycle and data retention

Only administrators with manage_options, edit_theme_options and upload_files can use the screen/AJAX endpoints. Multisite is limited to super admins. Every API mutation checks the same nonce and owner. ZIP extraction is never used. Files are streamed to a WordPress temp file, checksum-checked and passed to the Media API. Archive size/path/type limits apply before import. No remote media requests are needed.

Each user has a durable non-autoloaded `ateliertheme_dpi_job_<user ID>` option. AJAX applies one task under a site-wide atomic lock, saves the cursor and returns safe progress without internal filesystem paths. A lock expires after five minutes if a PHP process dies; a retry must wait for that expiry. Changed package fingerprints are refused. Resume uses the same package and job; Cancel keeps created content. A newly started job reuses completed objects by its recorded import identity, so it does not overwrite merchant edits. Stable ownership/completion metadata remains on imported objects.

Settings are off by default. The engine validates the entire setup plan and stores `ateliertheme_dpi_settings_backup_<job UUID>` **before** writes. Each option stores its prior existence/value; nav_menu_locations stores its previous theme-mod value. Snapshot preservation does not mean automatic undo: a developer should compare current assignments, restore only intended keys via the WordPress options/theme-mod APIs, and leave later merchant changes intact. Do not delete imported content to roll back an assignment.

The WordPress.org build uses the standard WordPress plugin update mechanism for the `ateliertheme-demo-package-import` slug.

This release retains imported content, identity metadata, job reports, snapshots and uploaded archives on deactivation or plugin removal. No uninstall routine removes customer data. Uploaded packages are not automatically published as attachment posts; a subsequent upload replaces that user's previous archived file. Administrators can remove retained package ZIPs from uploads using normal file management when no job needs them.

## Validation

The development source includes a WordPress PHPCS ruleset and regression checks. Run the read-only package validator from a source checkout on a development site:

```sh
wp eval-file wp-content/plugins/ateliertheme-demo-package-import/tests/packages.php
```

These tests write/delete temporary ZIP fixtures, not WordPress content. Full import tests belong on an isolated database/site, not a merchant store. See the development source’s compatibility report for previously tested combinations and limits. The source-data exporter used to prepare Riff & Keys is an explicit development tool; it is not an automatic database export feature of this plugin.

## Upgrade from Atelier Demo Import or Theme Demo Studio

Deactivate the previous plugin before activating AtelierTheme Demo Package Import. The folder and main file have changed. Existing schema 1 packages remain compatible. Legacy jobs and item markers are read alongside new records, so a paused job can resume and completed items can be reused. Older snapshots stay under their original keys.

New integrations use ATELIERTHEME_DPI_* classes, ateliertheme_dpi_* hooks/AJAX actions, the ateliertheme_dpi_import nonce and the ateliertheme-demo-package-import text domain. The compatibility module accepts the legacy ADI and TDS class names, adapter hooks, AJAX actions and matching nonces so existing adapters keep working. It also supports read access to older job option names. New code should use the current names. The ateliertheme_dpi_can_edit_post filter also allows a trusted integration to map its native editing capability; MC4WP defaults to its own mc4wp_admin_required_capability setting.

## Coding conventions

In the development source, .editorconfig and phpcs.xml.dist require four spaces, LF line endings and a final newline. WordPress normally uses tabs; the project overrides only that indentation rule. All PHP files, including CLI tools and tests, are checked. Exception messages remain plain API/CLI data and are escaped at output boundaries; this avoids HTML entities appearing in JSON/textContent error messages. All normal HTML-output escaping checks remain active. The view is isolated in views/importer.php, and JavaScript/CSS/JSON formatting is recorded in .prettierrc.json. No formatter vendor or node_modules directory is needed in production.


## Homepage previews (1.3.0)

Register `ateliertheme_dpi_demo_previews($previews,$manifest)` in trusted theme PHP. Return an array keyed by the existing `settings.homepages` item keys; each value can contain `title`, `description`, `tag`, and `image` (an HTTP/HTTPS screenshot URL on the same origin as the importer screen). Store preview images with the theme's admin/demo assets so they are available before content import. A CDN or other cross-origin URL renders a text-only card. The importer sanitizes these values and renders text using textContent. No executable markup is taken from an uploaded archive. Missing/broken images retain selectable fallback cards.

Previews are presentation metadata only; an uploaded package must still pass the existing schema validation and preflight. Card choice synchronizes with the native `ateliertheme-dpi-home` select. Apply setup stays opt-in. Selection/upload controls lock during a pending import; preview images remain read-only. Existing jobs retain their saved homepage and setup flags.

Example:

```php
add_filter( 'ateliertheme_dpi_demo_previews', function ( $previews, $manifest ) {
    if ( 'my-theme-studio' === $manifest['id'] ) {
        $previews['home-studio'] = array(
            'title'       => 'Studio',
            'description' => 'An editorial homepage for your store.',
            'tag'         => 'Editorial',
            'image'       => get_theme_file_uri( 'assets/demo-previews/studio.jpg' ),
        );
    }
    return $previews;
}, 10, 2 );
```

## Separate author plugin

The source exporter, starter manifest and CLI ZIP builder moved to **Atelier Demo Export 1.0.0**. It works without Import. See that plugin's docs/EXPORT.md. The schema 1 ZIP remains the shared interface. Existing `adi_export_*` adapters and the `wp atelier-demo export` command are retained by Export, with dedicated `ade_export_*` hook equivalents. Import alone registers no export route or command.

## Pristine setup-page adoption (1.3.1)

`ateliertheme_dpi_adopt_post($id,$item,$package_id)` can propose an existing native setup page for hydration. It runs only when Apply setup is explicitly enabled, before the read-only reuse filter. The trusted theme adapter must positively identify untouched boilerplate. The engine requires matching post type, current edit capability and no import ownership/completion marker. It persists the original post and raw page-template metadata to `ateliertheme_dpi_content_backup_<job UUID>` before assigning ownership. Failure to persist the snapshot or ownership stops the job. Completed imported content is still reused without hydration. Package JSON cannot enable this hook. Tekmega uses it only for native WooCommerce Shop/Cart/Checkout/My Account pages whose exact content and saved template remain at their native defaults.

These content snapshots are separate from `ateliertheme_dpi_settings_backup_<job UUID>`. Restoration remains an explicit developer operation: compare current ownership and later edits before restoring selected post fields/template metadata; never delete customer content automatically.

## Native extended catalog (1.4.0)

Grouped `product` data uses `kind: grouped` plus `children: [post-item-key,...]`. All children must reference product posts, cannot point to the same product, and cannot be another grouped product. External data uses `kind: external`, an HTTP/HTTPS `url`, and optional `button_text`. No remote request is made to that URL.

Simple/variable/grouped/external data can include `global_attributes`, an array of `{slug,label,options:[{name,slug}],visible,variation,position}`. Slugs use lowercase ASCII letters/digits/underscores/hyphens, up to 28 characters. Definitions are created with WooCommerce APIs; existing definitions and terms are reused. Variations continue to map attribute taxonomy names (such as `pa_size`) to the destination term slug. The package validator rejects invalid types, child references, URLs and attribute terms before allocating content.

These are shared schema fields; themes no longer need to register taxonomies or create product types in their adapters. Users, transactions, coupons, reviews, payment/shipping/tax settings and credentials remain outside the schema.

## Compatibility maintenance (1.4.1)

Native setup-page snapshots now read the candidate's actual stored metadata before assigning ownership, preserving both a saved `_wp_page_template` value and the distinction between an empty value and an absent key. The public schema, adapter hook names, legacy TDS aliases/AJAX actions, job keys and object identities remain unchanged. See docs/COMPATIBILITY-1.4.1.md in the development source for the package matrix and limits.

From a source checkout, run the read-only QA checks with `wp eval-file .../tests/compatibility.php`. Snapshot integration check (isolated QA administrator only): `wp --user=admin eval-file .../tests/adoption.php isolated`. The latter creates and deletes its own temporary page fixtures and snapshot options.
