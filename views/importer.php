<?php
/**
 * Import screen presentation. Values are escaped at their output boundary.
 *
 * @package AtelierThemeDemoPackageImport
 * @var array $registered Registered demo package definitions.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="wrap adi" id="ateliertheme-dpi-app">
    <h1 class="screen-reader-text"><?php esc_html_e( 'AtelierTheme Demo Package Import', 'ateliertheme-demo-package-import' ); ?></h1>
    <hr class="wp-header-end">

    <header class="ateliertheme-dpi-header">
        <span class="ateliertheme-dpi-kicker">ATELIER DEMO IMPORT / <?php echo esc_html( ATELIERTHEME_DPI_VERSION ); ?></span>
        <h2 class="ateliertheme-dpi-title"><?php esc_html_e( 'Your next website starts here.', 'ateliertheme-demo-package-import' ); ?></h2>
        <p><?php esc_html_e( 'Explore the layouts. Pick your favorite. Make it your own.', 'ateliertheme-demo-package-import' ); ?></p>
    </header>

    <section class="ateliertheme-dpi-panel ateliertheme-dpi-picker" aria-labelledby="ateliertheme-dpi-package-heading">
        <div class="ateliertheme-dpi-picker-heading">
            <div><span class="ateliertheme-dpi-step"><?php esc_html_e( '01 / DISCOVER', 'ateliertheme-demo-package-import' ); ?></span>
            <h2 id="ateliertheme-dpi-package-heading"><?php esc_html_e( 'Choose your demo collection', 'ateliertheme-demo-package-import' ); ?></h2></div>
            <span class="ateliertheme-dpi-pill"><?php esc_html_e( 'Designed to make it yours', 'ateliertheme-demo-package-import' ); ?></span>
        </div>
        <div class="ateliertheme-dpi-package-controls">
            <div><label for="ateliertheme-dpi-source"><?php esc_html_e( 'Demo package', 'ateliertheme-demo-package-import' ); ?></label>
                <select id="ateliertheme-dpi-source">
                    <option value=""><?php esc_html_e( 'Choose a package…', 'ateliertheme-demo-package-import' ); ?></option>
                    <?php foreach ( $registered as $ateliertheme_dpi_package_key => $ateliertheme_dpi_package ) : ?>
                        <option value="<?php echo esc_attr( $ateliertheme_dpi_package_key ); ?>"><?php echo esc_html( $ateliertheme_dpi_package['name'] ?? $ateliertheme_dpi_package_key ); ?></option>
                    <?php endforeach; ?>
                    <?php if ( ATELIERTHEME_DPI_Storage::meta( 'user', get_current_user_id(), ATELIERTHEME_DPI_Storage::UPLOAD_META ) ) : ?>
                        <option value="uploaded"><?php esc_html_e( 'Uploaded package', 'ateliertheme-demo-package-import' ); ?></option>
                    <?php endif; ?>
                </select>
            </div>
            <details class="ateliertheme-dpi-upload-toggle"><summary><?php esc_html_e( 'Have a demo ZIP?', 'ateliertheme-demo-package-import' ); ?></summary>
                <div class="ateliertheme-dpi-upload">
                    <label for="ateliertheme-dpi-file"><?php esc_html_e( 'Upload a demo package', 'ateliertheme-demo-package-import' ); ?></label>
                    <input type="file" id="ateliertheme-dpi-file" accept=".zip,application/zip">
                    <button type="button" class="button" id="ateliertheme-dpi-upload"><?php esc_html_e( 'Inspect ZIP', 'ateliertheme-demo-package-import' ); ?></button>
                    <small><?php echo esc_html( size_format( min( wp_max_upload_size(), ATELIERTHEME_DPI_Package::MAX_BYTES ) ) ); ?> · <?php esc_html_e( 'Schema 1 ZIP packages', 'ateliertheme-demo-package-import' ); ?></small>
                </div>
            </details>
        </div>
        <p id="ateliertheme-dpi-package-message" role="status" aria-live="polite"></p>
    </section>

    <section class="ateliertheme-dpi-showcase" id="ateliertheme-dpi-showcase" aria-labelledby="ateliertheme-dpi-demos-heading" hidden>
        <div class="ateliertheme-dpi-showcase-heading"><div>
            <span class="ateliertheme-dpi-step"><?php esc_html_e( '02 / YOUR STYLE', 'ateliertheme-demo-package-import' ); ?></span>
            <h2 id="ateliertheme-dpi-demos-heading"><?php esc_html_e( 'One theme. Your kind of website.', 'ateliertheme-demo-package-import' ); ?></h2>
            <p><?php esc_html_e( 'Preview each layout, then choose the homepage that feels right for your store.', 'ateliertheme-demo-package-import' ); ?></p>
        </div><span class="ateliertheme-dpi-pill" id="ateliertheme-dpi-layout-count"></span></div>
        <fieldset class="ateliertheme-dpi-demo-fieldset"><legend class="screen-reader-text"><?php esc_html_e( 'Choose your homepage', 'ateliertheme-demo-package-import' ); ?></legend><div class="ateliertheme-dpi-demo-grid" id="ateliertheme-dpi-demos"></div></fieldset>
        <p class="ateliertheme-dpi-help"><?php esc_html_e( 'The complete collection is imported together. Your selection becomes the front page when Apply demo setup is enabled.', 'ateliertheme-demo-package-import' ); ?></p>
    </section>

    <div class="ateliertheme-dpi-layout">
        <section class="ateliertheme-dpi-panel" aria-labelledby="ateliertheme-dpi-content-heading">
            <span class="ateliertheme-dpi-step"><?php esc_html_e( '03 / WHAT’S INSIDE', 'ateliertheme-demo-package-import' ); ?></span>
            <h2 id="ateliertheme-dpi-content-heading"><?php esc_html_e( 'More than a homepage.', 'ateliertheme-demo-package-import' ); ?></h2>
            <p><?php esc_html_e( 'A complete starting point, with the pages, products and details that bring your store to life.', 'ateliertheme-demo-package-import' ); ?></p>
            <div id="ateliertheme-dpi-package" hidden>
                <h3 id="ateliertheme-dpi-name"></h3><p id="ateliertheme-dpi-description"></p>
                <dl id="ateliertheme-dpi-counts"></dl><details id="ateliertheme-dpi-requirements-wrap" class="ateliertheme-dpi-requirements" hidden><summary id="ateliertheme-dpi-requirements-summary"></summary><ul id="ateliertheme-dpi-requirements" class="ateliertheme-dpi-errors"></ul></details>
            </div>
        </section>

        <section class="ateliertheme-dpi-panel ateliertheme-dpi-setup" aria-labelledby="ateliertheme-dpi-setup-heading">
            <span class="ateliertheme-dpi-step"><?php esc_html_e( '04 / MAKE IT YOURS', 'ateliertheme-demo-package-import' ); ?></span>
            <h2 id="ateliertheme-dpi-setup-heading"><?php esc_html_e( 'Ready when you are.', 'ateliertheme-demo-package-import' ); ?></h2>
            <p><?php esc_html_e( 'Existing content and completed imports are kept. Start with a fresh WordPress installation for the closest match.', 'ateliertheme-demo-package-import' ); ?></p>
            <label for="ateliertheme-dpi-home"><?php esc_html_e( 'Selected homepage', 'ateliertheme-demo-package-import' ); ?></label>
            <select id="ateliertheme-dpi-home" disabled></select>
            <label class="ateliertheme-dpi-check"><input type="checkbox" id="ateliertheme-dpi-settings"><span><?php esc_html_e( 'Apply demo homepage, page assignments and menu locations', 'ateliertheme-demo-package-import' ); ?></span></label>
            <p class="ateliertheme-dpi-help"><?php esc_html_e( 'Replaces selected page assignments and keeps a snapshot of previous values. Store payment, shipping, tax, users and orders are never imported.', 'ateliertheme-demo-package-import' ); ?></p>
            <button type="button" class="button button-primary ateliertheme-dpi-start" id="ateliertheme-dpi-start" disabled><?php esc_html_e( 'Import demo', 'ateliertheme-demo-package-import' ); ?><span aria-hidden="true">↗</span></button>
        </section>
    </div>

    <dialog class="ateliertheme-dpi-preview-dialog" id="ateliertheme-dpi-preview" aria-labelledby="ateliertheme-dpi-preview-title">
        <div class="ateliertheme-dpi-preview-toolbar"><h2 id="ateliertheme-dpi-preview-title"></h2><button type="button" class="button" id="ateliertheme-dpi-preview-close"><?php esc_html_e( 'Close preview', 'ateliertheme-demo-package-import' ); ?> <span aria-hidden="true">×</span></button></div>
        <img id="ateliertheme-dpi-preview-image" alt="">
    </dialog>

    <section class="ateliertheme-dpi-panel ateliertheme-dpi-progress" aria-labelledby="ateliertheme-dpi-progress-heading">
        <span class="ateliertheme-dpi-step"><?php esc_html_e( '05 / PROGRESS', 'ateliertheme-demo-package-import' ); ?></span>
        <h2 id="ateliertheme-dpi-progress-heading"><?php esc_html_e( 'Your import', 'ateliertheme-demo-package-import' ); ?></h2>
        <p id="ateliertheme-dpi-message" role="status" aria-live="polite"></p>
        <progress id="ateliertheme-dpi-progress" max="100" value="0" aria-label="<?php esc_attr_e( 'Import progress', 'ateliertheme-demo-package-import' ); ?>"></progress>
        <p id="ateliertheme-dpi-detail"></p>

        <div class="ateliertheme-dpi-actions">
            <button type="button" class="button" id="ateliertheme-dpi-resume" hidden><?php esc_html_e( 'Resume import', 'ateliertheme-demo-package-import' ); ?></button>
            <button type="button" class="button" id="ateliertheme-dpi-cancel" hidden><?php esc_html_e( 'Cancel import', 'ateliertheme-demo-package-import' ); ?></button>
            <button type="button" class="button" id="ateliertheme-dpi-report" hidden><?php esc_html_e( 'Download report', 'ateliertheme-demo-package-import' ); ?></button>
            <a class="button" id="ateliertheme-dpi-visit" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener" hidden><?php esc_html_e( 'View site', 'ateliertheme-demo-package-import' ); ?></a>
        </div>
        <ol id="ateliertheme-dpi-log" aria-label="<?php esc_attr_e( 'Recent import steps', 'ateliertheme-demo-package-import' ); ?>"></ol>
    </section>

    <p class="ateliertheme-dpi-note"><?php esc_html_e( 'Back up your site before importing. Demo packages contain content and media, not a theme or plugin installer. Keep this plugin active only when you need its import tools.', 'ateliertheme-demo-package-import' ); ?></p>
</div>
