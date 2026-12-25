<?php
/**
 * Admin UI and authenticated AJAX endpoints.
 *
 * @package AtelierThemeDemoPackageImport
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Import exceptions are plain-text data for JSON and the admin renders them with textContent.

/** Static service for the demo importer. */
final class ATELIERTHEME_DPI_Admin {
    /** Register authenticated admin integration.
     *
     * @return void
     */
    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        foreach ( array( 'upload', 'inspect', 'start', 'batch', 'status', 'cancel' ) as $action ) {
            add_action( 'wp_ajax_ateliertheme_dpi_' . $action, array( __CLASS__, 'ajax' ) );
        }
    }

    /** Require administrator, theme and upload permissions.
     *
     * @return bool
     */
    public static function permitted() {
        return current_user_can( 'manage_options' ) && current_user_can( 'edit_theme_options' ) && current_user_can( 'upload_files' ) && ( ! is_multisite() || is_super_admin() );
    }

    /** Register the Appearance import screen.
     *
     * @return void
     */
    public static function menu() {
        add_theme_page( __( 'AtelierTheme Demo Package Import', 'ateliertheme-demo-package-import' ), __( 'Import Demo', 'ateliertheme-demo-package-import' ), 'manage_options', 'ateliertheme-demo-package-import', array( __CLASS__, 'render' ) );
    }

    /**
     * Load assets only on the importer screen.
     *
     * @param string $hook Current admin screen hook.
     * @return void
     */
    public static function assets( $hook ) {
        if ( 'appearance_page_ateliertheme-demo-package-import' !== $hook || ! self::permitted() ) {
            return;
        }
        wp_enqueue_style( 'ateliertheme-dpi-admin', plugins_url( 'assets/admin.css', ATELIERTHEME_DPI_FILE ), array(), ATELIERTHEME_DPI_VERSION );
        wp_enqueue_script( 'ateliertheme-dpi-admin', plugins_url( 'assets/admin.js', ATELIERTHEME_DPI_FILE ), array(), ATELIERTHEME_DPI_VERSION, true );
        wp_localize_script(
            'ateliertheme-dpi-admin',
            'ATELIERTHEME_DPI',
            array(
                'ajax'    => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'ateliertheme_dpi_import' ),
                'strings' => array(
                    'working'           => __( 'Import in progress… Keep this tab open. You can resume after a connection interruption.', 'ateliertheme-demo-package-import' ),
                    'complete'          => __( 'Demo import complete.', 'ateliertheme-demo-package-import' ),
                    'error'             => __( 'Import paused. Fix the issue below, then Resume.', 'ateliertheme-demo-package-import' ),
                    'connection'        => __( 'Connection interrupted. Sign in again if needed, reload this screen and Resume.', 'ateliertheme-demo-package-import' ),
                    'inspect'           => __( 'Inspecting package…', 'ateliertheme-demo-package-import' ),
                    'requirements'      => __( 'This package needs attention. Check the requirements below before importing.', 'ateliertheme-demo-package-import' ),
                    'requirementsLabel' => __( 'requirements to resolve', 'ateliertheme-demo-package-import' ),
                    'preview'           => __( 'View preview', 'ateliertheme-demo-package-import' ),
                    'selected'          => __( 'Selected', 'ateliertheme-demo-package-import' ),
                    'select'            => __( 'Select layout', 'ateliertheme-demo-package-import' ),
                    'noPreview'         => __( 'Preview coming soon', 'ateliertheme-demo-package-import' ),
                    'chooseHome'        => __( 'Choose your homepage', 'ateliertheme-demo-package-import' ),
                    'layouts'           => __( 'homepage layouts', 'ateliertheme-demo-package-import' ),
                    'ready'             => __( 'Ready to import.', 'ateliertheme-demo-package-import' ),
                    'cancelled'         => __( 'Import cancelled. Already imported content has been kept.', 'ateliertheme-demo-package-import' ),
                    'stages'            => array(
                        'media'    => __( 'Importing media', 'ateliertheme-demo-package-import' ),
                        'terms'    => __( 'Creating categories', 'ateliertheme-demo-package-import' ),
                        'posts'    => __( 'Creating content', 'ateliertheme-demo-package-import' ),
                        'parents'  => __( 'Linking categories', 'ateliertheme-demo-package-import' ),
                        'hydrate'  => __( 'Applying content', 'ateliertheme-demo-package-import' ),
                        'menus'    => __( 'Building menus', 'ateliertheme-demo-package-import' ),
                        'settings' => __( 'Applying setup', 'ateliertheme-demo-package-import' ),
                        'complete' => __( 'Complete', 'ateliertheme-demo-package-import' ),
                    ),
                    'created'           => __( 'created', 'ateliertheme-demo-package-import' ),
                    'reused'            => __( 'reused', 'ateliertheme-demo-package-import' ),
                    'uploaded'          => __( 'Uploaded package', 'ateliertheme-demo-package-import' ),
                    'paused'            => __( 'Import paused. Select Resume to continue from the saved step.', 'ateliertheme-demo-package-import' ),
                    'labels'            => array(
                        'media' => __( 'Media', 'ateliertheme-demo-package-import' ),
                        'terms' => __( 'Categories & tags', 'ateliertheme-demo-package-import' ),
                        'posts' => __( 'Content', 'ateliertheme-demo-package-import' ),
                        'menus' => __( 'Menus', 'ateliertheme-demo-package-import' ),
                    ),
                    'empty'             => __( 'Upload a demo ZIP or choose a registered package.', 'ateliertheme-demo-package-import' ),
                ),
            )
        );
    }

    /**
     * Resolve a registered or current-user upload, never a request path.
     *
     * @throws RuntimeException When the package is unavailable.
     * @return string
     */
    private static function selected_path() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax() verifies the nonce before calling this private resolver.
        $source = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
        if ( 'uploaded' === $source ) {
            $path = ATELIERTHEME_DPI_Storage::meta( 'user', get_current_user_id(), ATELIERTHEME_DPI_Storage::UPLOAD_META );
        } else {
            $registered = ATELIERTHEME_DPI_Package::registered();
            $path       = $registered[ $source ]['path'] ?? '';
        }

        if ( ! is_string( $path ) || ! $path || ! is_file( $path ) ) {
            throw new RuntimeException( __( 'Select or upload a package first.', 'ateliertheme-demo-package-import' ) );
        }

        return $path;
    }

    /**
     * Verify capability and nonce before dispatching an import action.
     *
     * @throws RuntimeException When uploaded input is invalid.
     * @return void
     */
    public static function ajax() {
        if ( ! self::permitted() ) {
            wp_send_json_error( array( 'message' => __( 'Administrator permission is required.', 'ateliertheme-demo-package-import' ) ), 403 );
        }

        if ( false === check_ajax_referer( 'ateliertheme_dpi_import', 'nonce', false ) && false === check_ajax_referer( 'adi_import', 'nonce', false ) && false === check_ajax_referer( 'tds_import', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload this screen and try again.', 'ateliertheme-demo-package-import' ) ), 403 );
        }

        if ( 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
            wp_send_json_error( array( 'message' => __( 'POST is required.', 'ateliertheme-demo-package-import' ) ), 405 );
        }

        $action = preg_replace( '/^wp_ajax_(?:ateliertheme_dpi|adi|tds)_/', '', current_action() );
        try {
            if ( 'upload' === $action ) {
                $old = ATELIERTHEME_DPI_Storage::option( ATELIERTHEME_DPI_Importer::job_key( get_current_user_id() ) );
                if ( $old && in_array( $old['status'], array( 'running', 'error' ), true ) ) {
                    throw new RuntimeException( __( 'Complete or cancel the current import before replacing its package.', 'ateliertheme-demo-package-import' ) );
                }
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP provides the upload entry. Validate required fields and pass only a rebuilt array to WordPress.
                $upload = isset( $_FILES['package'] ) && is_array( $_FILES['package'] ) ? $_FILES['package'] : array();
                if ( ! isset( $upload['name'], $upload['tmp_name'], $upload['error'], $upload['size'] ) || ! is_string( $upload['name'] ) || ! is_string( $upload['tmp_name'] ) || ! is_int( $upload['size'] ) || $upload['size'] < 1 || UPLOAD_ERR_OK !== $upload['error'] || ! is_uploaded_file( $upload['tmp_name'] ) ) {
                    throw new RuntimeException( __( 'Choose a valid demo ZIP file within the server upload limit.', 'ateliertheme-demo-package-import' ) );
                }

                $name = sanitize_file_name( $upload['name'] );
                if ( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) !== 'zip' ) {
                    throw new RuntimeException( __( 'Choose a ZIP archive.', 'ateliertheme-demo-package-import' ) );
                }

                $manifest = ATELIERTHEME_DPI_Package::open( $upload['tmp_name'] );
                $validated_upload = array(
                    'name'     => $name,
                    'type'     => 'application/zip',
                    'tmp_name' => $upload['tmp_name'], // Kept verbatim after is_uploaded_file().
                    'error'    => UPLOAD_ERR_OK,
                    'size'     => $upload['size'],
                );
                $file = wp_handle_upload(
                    $validated_upload,
                    array(
                        'test_form' => false,
                        'mimes'     => array( 'zip' => 'application/zip' ),
                    )
                );
                if ( isset( $file['error'] ) ) {
                    throw new RuntimeException( $file['error'] );
                }

                $old_path = ATELIERTHEME_DPI_Storage::meta( 'user', get_current_user_id(), ATELIERTHEME_DPI_Storage::UPLOAD_META );
                update_user_meta( get_current_user_id(), ATELIERTHEME_DPI_Storage::UPLOAD_META, $file['file'] );
                if ( is_string( $old_path ) && $old_path !== $file['file'] && is_file( $old_path ) && path_is_absolute( $old_path ) && strpos( wp_normalize_path( $old_path ), trailingslashit( wp_normalize_path( wp_upload_dir()['basedir'] ) ) ) === 0 ) {
                    wp_delete_file( $old_path );
                }

                $result = ATELIERTHEME_DPI_Package::summary( $manifest );
            } elseif ( 'inspect' === $action ) {
                $result = ATELIERTHEME_DPI_Package::summary( ATELIERTHEME_DPI_Package::open( self::selected_path() ) );
            } elseif ( 'start' === $action ) {
                $result = ATELIERTHEME_DPI_Importer::start( self::selected_path(), ! empty( $_POST['settings'] ), sanitize_text_field( wp_unslash( $_POST['home'] ?? '' ) ) );
            } elseif ( 'status' === $action ) {
                $job    = ATELIERTHEME_DPI_Storage::option( ATELIERTHEME_DPI_Importer::job_key( get_current_user_id() ) );
                $result = is_array( $job ) ? ATELIERTHEME_DPI_Importer::state( $job ) : null;
            } else {
                $id     = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
                $result = 'batch' === $action ? ATELIERTHEME_DPI_Importer::batch( $id ) : ATELIERTHEME_DPI_Importer::cancel( $id );
            }
            wp_send_json_success( $result );
        } catch ( Throwable $exception ) {
            wp_send_json_error( array( 'message' => $exception->getMessage() ), 400 );
        }
    }

    /** Render the importer administration screen.
     *
     * @return void
     */
    public static function render() {
        if ( ! self::permitted() ) {
            wp_die( esc_html__( 'Administrator permission is required.', 'ateliertheme-demo-package-import' ) );
        }

        $registered = ATELIERTHEME_DPI_Package::registered();
        require ATELIERTHEME_DPI_PATH . 'views/importer.php';
    }
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
