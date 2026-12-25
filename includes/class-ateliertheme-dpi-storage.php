<?php
/**
 * Stable persistence identifiers retained across the plugin rename.
 *
 * @package AtelierThemeDemoPackageImport
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Keep existing imports, snapshots and pending jobs discoverable after upgrades.
 */
final class ATELIERTHEME_DPI_Storage {
    public const JOB_PREFIX = 'ateliertheme_dpi_job_';

    public const LOCK_PREFIX = 'ateliertheme_dpi_lock_';

    public const BACKUP_PREFIX = 'ateliertheme_dpi_settings_backup_';

    public const CONTENT_BACKUP_PREFIX = 'ateliertheme_dpi_content_backup_';

    public const UPLOAD_META = '_ateliertheme_dpi_uploaded_zip';

    public const IDENTITY_META = '_ateliertheme_dpi_identity';

    public const COMPLETE_META = '_ateliertheme_dpi_complete';

    public const MENU_ITEM_META = '_ateliertheme_dpi_menu_key';

    /**
     * Read a current option with a fallback for data created by older releases.
     *
     * @param string $key Current option key.
     * @param mixed  $default Default if neither record exists.
     * @return mixed
     */
    public static function option( $key, $default = false ) {
        $value = get_option( $key, null );
        return null !== $value ? $value : get_option( self::legacy_key( $key ), $default );
    }

    /**
     * Read the current marker, falling back to its legacy key.
     *
     * @param string $type Metadata object type.
     * @param int    $id Object ID.
     * @param string $key Current metadata key.
     * @return mixed
     */
    public static function meta( $type, $id, $key ) {
        $value = get_metadata_raw( $type, $id, $key, true );
        return null !== $value ? $value : get_metadata( $type, $id, self::legacy_key( $key ), true );
    }

    /**
     * Match the same package identity across releases without rewriting existing objects.
     *
     * @param string $identity Stable import identity.
     * @return array WordPress meta query.
     */
    public static function identity_query( $identity ) {
        return array(
            array(
                'key'         => array( self::IDENTITY_META, self::legacy_key( self::IDENTITY_META ) ),
                'compare_key' => 'IN',
                'value'       => $identity,
            ),
        );
    }

    /**
     * Map a current storage key to the corresponding read-only legacy key.
     *
     * @param string $key Current key.
     * @return string
     */
    private static function legacy_key( $key ) {
        return preg_replace( '/^(_?)ateliertheme_dpi_/', '$1tds_', $key );
    }
}
