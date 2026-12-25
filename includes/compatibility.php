<?php
/**
 * Compatibility with existing trusted theme adapters.
 *
 * @package AtelierThemeDemoPackageImport
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Apply existing adapter filters before the current hook.
 *
 * @param string $hook Suffix of the current hook name.
 * @param mixed  $value Filtered value.
 * @param mixed  ...$args Additional filter arguments.
 * @return mixed
 */
function ateliertheme_dpi_apply_filters( $hook, $value, ...$args ) {
    foreach ( array( 'tds_', 'adi_' ) as $prefix ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Previously shipped theme adapter filter.
        $value = apply_filters( $prefix . $hook, $value, ...$args );
    }
    return apply_filters( 'ateliertheme_dpi_' . $hook, $value, ...$args );
}

/**
 * Notify existing adapters and listeners for the current hook.
 *
 * @param string $hook Current action name.
 * @param mixed  ...$args Action arguments.
 */
function ateliertheme_dpi_do_action( $hook, ...$args ) {
    foreach ( array( 'tds_', 'adi_' ) as $prefix ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Previously shipped theme adapter action.
        do_action( $prefix . $hook, ...$args );
    }
    do_action( 'ateliertheme_dpi_' . $hook, ...$args );
}

/**
 * Keep legacy adapters that read an import job directly working after upgrade.
 *
 * @param mixed  $pre Prior short-circuit value.
 * @param string $option Option name.
 * @return mixed
 */
function ateliertheme_dpi_legacy_job_option( $pre, $option ) {
    if ( false !== $pre || ! preg_match( '/\Atds_job_(\d+)\z/', $option, $matches ) ) {
        return $pre;
    }
    return get_option( ATELIERTHEME_DPI_Storage::JOB_PREFIX . $matches[1], false );
}

/** Preserve previously shipped class, constant and authenticated AJAX aliases. */
function ateliertheme_dpi_register_compatibility() {
    $classes = array(
        'ADI_' => array( 'Admin', 'Importer', 'Package', 'Catalog', 'Storage' ),
        'TDS_' => array( 'Admin', 'Importer', 'Package' ),
    );
    foreach ( $classes as $prefix => $services ) {
        foreach ( $services as $service ) {
            if ( ! class_exists( $prefix . $service, false ) ) {
                class_alias( 'ATELIERTHEME_DPI_' . $service, $prefix . $service );
            }
        }
    }

    $constants = array(
        'ADI_VERSION' => ATELIERTHEME_DPI_VERSION,
        'ADI_FILE'    => ATELIERTHEME_DPI_FILE,
        'ADI_PATH'    => ATELIERTHEME_DPI_PATH,
        'TDS_VERSION' => ATELIERTHEME_DPI_VERSION,
        'TDS_FILE'    => ATELIERTHEME_DPI_FILE,
    );
    foreach ( $constants as $name => $value ) {
        if ( ! defined( $name ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- Only the listed previously shipped compatibility constants.
            define( $name, $value );
        }
    }

    foreach ( array( 'upload', 'inspect', 'start', 'batch', 'status', 'cancel' ) as $action ) {
        add_action( 'wp_ajax_adi_' . $action, array( 'ATELIERTHEME_DPI_Admin', 'ajax' ) );
        add_action( 'wp_ajax_tds_' . $action, array( 'ATELIERTHEME_DPI_Admin', 'ajax' ) );
    }
    add_filter( 'pre_option', 'ateliertheme_dpi_legacy_job_option', 10, 2 );
}
