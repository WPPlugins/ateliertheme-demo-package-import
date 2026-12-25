<?php
/**
 * Plugin Name: AtelierTheme Demo Package Import
 * Description: Reusable, resumable demo package importer for WordPress themes.
 * Version: 1.4.3
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: Atelier Themes
 * License: GPL-2.0-or-later
 * Text Domain: ateliertheme-demo-package-import
 * Domain Path: /languages
 *
 * @package AtelierThemeDemoPackageImport
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
define( 'ATELIERTHEME_DPI_VERSION', '1.4.3' );
define( 'ATELIERTHEME_DPI_FILE', __FILE__ );
define( 'ATELIERTHEME_DPI_PATH', plugin_dir_path( __FILE__ ) );
require_once ATELIERTHEME_DPI_PATH . 'includes/compatibility.php';
require_once ATELIERTHEME_DPI_PATH . 'includes/class-ateliertheme-dpi-storage.php';
require_once ATELIERTHEME_DPI_PATH . 'includes/class-ateliertheme-dpi-catalog.php';
require_once ATELIERTHEME_DPI_PATH . 'includes/class-ateliertheme-dpi-package.php';
require_once __DIR__ . '/includes/class-ateliertheme-dpi-importer.php';
require_once __DIR__ . '/includes/class-ateliertheme-dpi-admin.php';
ateliertheme_dpi_register_compatibility();
add_action( 'plugins_loaded', array( 'ATELIERTHEME_DPI_Admin', 'boot' ) );
