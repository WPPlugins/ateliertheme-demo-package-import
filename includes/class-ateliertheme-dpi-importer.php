<?php
/**
 * Resumable import engine. One durable item per request.
 *
 * @package AtelierThemeDemoPackageImport
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Import exceptions are plain-text data for JSON and the admin renders them with textContent.

/** Static service for the demo importer. */
final class ATELIERTHEME_DPI_Importer {
    /**
     * Return the current-user job option name.
     *
     * @param int $user Current administrator ID.
     * @return string
     */
    public static function job_key( $user ) {
        return ATELIERTHEME_DPI_Storage::JOB_PREFIX . absint( $user );
    }

    /**
     * Remove private paths and internal maps from a job response.
     *
     * @param array $job Durable import job.
     * @return array
     */
    public static function state( $job ) {
        return array_intersect_key( $job, array_flip( array( 'id', 'name', 'status', 'cursor', 'total', 'stage', 'log', 'created', 'reused', 'error', 'settings', 'home' ) ) );
    }

    /**
     * Create an explicit, durable import job.
     *
     * @param string $path Local ZIP archive path.
     * @param bool   $settings Setup selection or package settings.
     * @param string $home Selected homepage item key.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return array
     */
    public static function start( $path, $settings, $home ) {
        $manifest = ATELIERTHEME_DPI_Package::open( $path );
        $errors   = ATELIERTHEME_DPI_Package::preflight( $manifest );
        if ( $errors ) {
            throw new RuntimeException( implode( ' ', $errors ) );
        }

        $homepages = $manifest['settings']['homepages'] ?? array();
        if ( $home && ! isset( $homepages[ $home ] ) ) {
            throw new RuntimeException( __( 'Unknown homepage selection.', 'ateliertheme-demo-package-import' ) );
        }

        $user = get_current_user_id();
        $key  = self::job_key( $user );
        $job = array(
            'id'          => wp_generate_uuid4(),
            'name'        => $manifest['name'],
            'package'     => $manifest['id'],
            'theme'       => $manifest['theme'],
            'fingerprint' => hash_file( 'sha256', $path ),
            'path'        => $path,
            'user'        => $user,
            'status'      => 'running',
            'cursor'      => 0,
            'stage'       => 'media',
            'map'         => array(),
            'existing'    => array(),
            'created'     => 0,
            'reused'      => 0,
            'log'         => array(),
            'settings'    => (bool) $settings,
            'home'        => $home,
            'total'       => count( $manifest['media'] ) + count( $manifest['terms'] ) * 2 + count( $manifest['posts'] ) * 2 + count( $manifest['menus'] ) + 1,
        );
        $lock = self::lock( 'site' );
        try {
            wp_cache_delete( $key, 'options' );
            wp_cache_delete( 'notoptions', 'options' );
            $old = ATELIERTHEME_DPI_Storage::option( $key );
            if ( $old && in_array( $old['status'], array( 'running', 'error' ), true ) ) {
                throw new RuntimeException( __( 'Resume or cancel the current import first.', 'ateliertheme-demo-package-import' ) );
            }
            update_option( $key, $job, false );
        } finally {
            self::unlock( 'site', $lock );
        }
        return self::state( $job );
    }

    /**
     * Acquire an atomic, expiring site-wide worker lock.
     *
     * @param string $id Object or session identifier.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return array
     */
    public static function lock( $id ) {
        global $wpdb;
        $key   = ATELIERTHEME_DPI_Storage::LOCK_PREFIX . $id;
        $value = array(
            'token'   => wp_generate_uuid4(),
            'expires' => time() + 300,
        );
        // A duplicate insert leaves the current worker's token intact.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock acquisition is an atomic database write.
        $claimed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, maybe_serialize( $value ) ) );
        if ( 1 === $claimed ) {
            wp_cache_delete( $key, 'options' );
            wp_cache_delete( 'notoptions', 'options' );
            return $value;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Use the current database token for compare-and-swap.
        $stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
        $old    = maybe_unserialize( $stored );
        if ( is_array( $old ) && isset( $old['expires'] ) && (int) $old['expires'] < time() ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only replace the expired token observed above.
            $claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize( $value ), $key, $stored ) );
            if ( 1 === $claimed ) {
                wp_cache_delete( $key, 'options' );
                wp_cache_delete( 'notoptions', 'options' );
                return $value;
            }
        }
        throw new RuntimeException( __( 'A batch is already running. Wait a moment, then resume.', 'ateliertheme-demo-package-import' ) );
    }

    /**
     * Release only the lock owned by this worker.
     *
     * @param string $id Object or session identifier.
     * @param array  $lock Worker lock token.
     * @return void
     */
    public static function unlock( $id, $lock ) {
        global $wpdb;
        $key = ATELIERTHEME_DPI_Storage::LOCK_PREFIX . $id;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Atomic compare-and-delete has no equivalent in the options API.
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, maybe_serialize( $lock ) ) );
        wp_cache_delete( $key, 'options' );
    }

    /**
     * Apply one durable task, retaining its checkpoint on failure.
     *
     * @param string $id Object or session identifier.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return array
     */
    public static function batch( $id ) {
        $key = self::job_key( get_current_user_id() );
        $job = ATELIERTHEME_DPI_Storage::option( $key );
        if ( ! is_array( $job ) || ! hash_equals( $job['id'], $id ) ) {
            throw new RuntimeException( __( 'Import session not found.', 'ateliertheme-demo-package-import' ) );
        }

        if ( 'complete' === $job['status'] || 'cancelled' === $job['status'] ) {
            return self::state( $job );
        }

        $lock = self::lock( 'site' );
        $save = false;
        try {
            // Refresh after taking the lock to see writes from a previous request.
            wp_cache_delete( $key, 'options' );
            $current = ATELIERTHEME_DPI_Storage::option( $key );
            if ( ! is_array( $current ) || ! hash_equals( $current['id'], $id ) ) {
                throw new RuntimeException( __( 'Import session not found.', 'ateliertheme-demo-package-import' ) );
            }
            $job = $current;
            if ( in_array( $job['status'], array( 'complete', 'cancelled' ), true ) ) {
                return self::state( $job );
            }

            $save = true;
            if ( ! is_readable( $job['path'] ) || ! hash_equals( $job['fingerprint'], hash_file( 'sha256', $job['path'] ) ) ) {
                throw new RuntimeException( __( 'Package changed or is no longer available.', 'ateliertheme-demo-package-import' ) );
            }

            $manifest = ATELIERTHEME_DPI_Package::open( $job['path'] );
            $errors   = ATELIERTHEME_DPI_Package::preflight( $manifest );
            if ( $errors ) {
                throw new RuntimeException( implode( ' ', $errors ) );
            }

            $tasks = array();
            foreach ( array( 'media', 'terms', 'posts', 'parents', 'hydrate', 'menus', 'settings' ) as $stage ) {
                $source = array(
                    'parents' => 'terms',
                    'hydrate' => 'posts',
                )[ $stage ] ?? $stage;
                $items  = 'settings' === $stage ? array( $manifest['settings'] ?? array() ) : $manifest[ $source ];
                foreach ( $items as $item ) {
                    $tasks[] = array( $stage, $item );
                }
            }

            if ( isset( $tasks[ $job['cursor'] ] ) ) {
                list($stage, $item) = $tasks[ $job['cursor'] ];
                $job['stage']       = $stage;
                self::$stage( $item, $job, $manifest );
                ++$job['cursor'];
                $job['status'] = 'running';
                unset( $job['error'] );
                /* translators: %s: package, integration or server-limit label. */
                $job['log'][] = sprintf( '%s · %s', $stage, sanitize_text_field( $item['title'] ?? $item['name'] ?? $item['key'] ?? __( 'Site setup', 'ateliertheme-demo-package-import' ) ) );
                $job['log']   = array_slice( $job['log'], -30 );
            }

            if ( $job['cursor'] >= count( $tasks ) ) {
                $job['status'] = 'complete';
                $job['stage']  = 'complete';
                ateliertheme_dpi_do_action( 'import_complete', $manifest, $job['map'] );
            }
        } catch ( Throwable $exception ) {
            if ( ! $save ) {
                throw $exception;
            }
            $job['status'] = 'error';
            $job['error']  = $exception->getMessage();
        } finally {
            if ( $save ) {
                update_option( $key, $job, false );
            }
            self::unlock( 'site', $lock );
        }

        return self::state( $job );
    }

    /**
     * Stop future tasks while preserving already imported content.
     *
     * @param string $id Object or session identifier.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return array
     */
    public static function cancel( $id ) {
        $key = self::job_key( get_current_user_id() );
        $job = ATELIERTHEME_DPI_Storage::option( $key );
        if ( ! is_array( $job ) || ! hash_equals( $job['id'], $id ) ) {
            throw new RuntimeException( __( 'Import session not found.', 'ateliertheme-demo-package-import' ) );
        }

        $lock = self::lock( 'site' );
        try {
            wp_cache_delete( $key, 'options' );
            $current = ATELIERTHEME_DPI_Storage::option( $key );
            if ( ! is_array( $current ) || ! hash_equals( $current['id'], $id ) ) {
                throw new RuntimeException( __( 'Import session not found.', 'ateliertheme-demo-package-import' ) );
            }
            $job = $current;
            if ( in_array( $job['status'], array( 'complete', 'cancelled' ), true ) ) {
                return self::state( $job );
            }

            $job['status'] = 'cancelled';
            update_option( $key, $job, false );
        } finally {
            self::unlock( 'site', $lock );
        }

        return self::state( $job );
    }

    /**
     * Build a stable identity independent of source database IDs.
     *
     * @param array $job Durable import job.
     * @param array $item Current package item.
     * @return string
     */
    public static function identity( $job, $item ) {
        return $job['theme'] . ':' . $job['package'] . ':' . $item['key'];
    }

    /**
     * Find a post owned by this package and item.
     *
     * @param array  $job Durable import job.
     * @param array  $item Current package item.
     * @param string $type Destination post type.
     * @return int
     */
    public static function existing_post( $job, $item, $type ) {
        $ids = get_posts(
            array(
                'post_type'   => $type,
                'post_status' => array( 'publish', 'draft', 'private', 'inherit', 'pending', 'future' ),
                'numberposts' => 1,
                'fields'      => 'ids',
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded admin lookup across current and legacy import markers.
                'meta_query'  => ATELIERTHEME_DPI_Storage::identity_query( self::identity( $job, $item ) ),
            )
        );
        return $ids ? (int) $ids[0] : 0;
    }

    /**
     * Resolve portable tokens recursively using destination IDs.
     *
     * @param mixed $value Input value.
     * @param array $job Durable import job.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return mixed
     */
    public static function resolve( $value, $job ) {
        if ( is_array( $value ) ) {
            foreach ( $value as $k => $v ) {
                $value[ $k ] = self::resolve( $v, $job );
            }
            return $value;
        }

        if ( ! is_string( $value ) ) {
            return $value;
        }

        $value = str_replace( array( '{{site}}', '{{theme}}' ), array( untrailingslashit( home_url() ), get_template_directory_uri() ), $value );
        return preg_replace_callback(
            '/\{\{(id|url|hash|media):([a-zA-Z0-9._-]+)(?::([a-zA-Z0-9_-]+))?\}\}/',
            static function ( $m ) use ( $job ) {
                $id = $job['map'][ $m[2] ] ?? 0;
                if ( ! $id ) {
                    throw new RuntimeException( __( 'An imported reference has not been resolved.', 'ateliertheme-demo-package-import' ) . ' ' . $m[2] );
                }

                if ( 'id' === $m[1] ) {
                    return (string) $id;
                }

                if ( 'hash' === $m[1] ) {
                    if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
                        throw new RuntimeException( __( 'Contact Form 7 is required.', 'ateliertheme-demo-package-import' ) );
                    }

                    $form = WPCF7_ContactForm::get_instance( $id );
                    return $form ? $form->hash() : '';
                }

                if ( 'media' === $m[1] ) {
                    $image_url = wp_get_attachment_image_url( $id, $m[3] ?? 'full' );
                    return $image_url ? $image_url : wp_get_attachment_url( $id );
                }

                if ( is_object( get_post( $id ) ) && 'attachment' === get_post_type( $id ) ) {
                    return wp_get_attachment_url( $id );
                }

                return get_permalink( $id );
            },
            $value
        );
    }

    /**
     * Convert WordPress write failures into resumable errors.
     *
     * @param mixed $value Input value.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return mixed
     */
    private static function checked( $value ) {
        if ( is_wp_error( $value ) ) {
            throw new RuntimeException( $value->get_error_message() );
        }

        if ( ! $value ) {
            throw new RuntimeException( __( 'WordPress could not create this item.', 'ateliertheme-demo-package-import' ) );
        }

        return $value;
    }

    /**
     * Stream and verify one Media Library attachment.
     *
     * @param array $item Current package item.
     * @param array $job Durable import job.
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    private static function media( $item, &$job, $manifest ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Uniform stage dispatch contract.
        $id = self::existing_post( $job, $item, 'attachment' );
        if ( $id ) {
            if ( ! is_readable( get_attached_file( $id ) ) ) {
                throw new RuntimeException( __( 'An imported attachment file is missing. Restore it or remove that demo attachment before retrying.', 'ateliertheme-demo-package-import' ) );
            }

            if ( ATELIERTHEME_DPI_Storage::meta( 'post', $id, ATELIERTHEME_DPI_Storage::COMPLETE_META ) !== self::identity( $job, $item ) ) {
                self::meta( $id, $item['meta'] ?? array(), $job, 'attachment' );
                update_post_meta( $id, ATELIERTHEME_DPI_Storage::COMPLETE_META, self::identity( $job, $item ) );
            }

            $job['map'][ $item['key'] ] = $id;
            ++$job['reused'];
            return;
        }
        // admin-ajax.php has already loaded these APIs. Direct CLI integrations may need them.
        if ( ! function_exists( 'wp_tempnam' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( ! function_exists( 'media_handle_sideload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }
        if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
        $zip = new ZipArchive();
        $zip->open( $job['path'], ZipArchive::RDONLY );
        $temp = wp_tempnam( basename( $item['file'] ) );
        try {
            $in = $zip->getStream( $item['file'] );
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream bounded ZIP bytes into a WordPress temporary file.
            $out = fopen( $temp, 'wb' );
            if ( ! $in || ! $out ) {
                throw new RuntimeException( __( 'Cannot stage the media file.', 'ateliertheme-demo-package-import' ) );
            }

            $copied = stream_copy_to_stream( $in, $out, ATELIERTHEME_DPI_Package::MAX_FILE + 1 );
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the validated local archive stream.
            fclose( $in );
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the validated local archive stream.
            fclose( $out );
            if ( $copied > ATELIERTHEME_DPI_Package::MAX_FILE || ! hash_equals( $item['sha256'], hash_file( 'sha256', $temp ) ) ) {
                throw new RuntimeException( __( 'Media checksum verification failed.', 'ateliertheme-demo-package-import' ) );
            }

            $id = self::checked(
                media_handle_sideload(
                    array(
                        'name'     => basename( $item['file'] ),
                        'tmp_name' => $temp,
                    ),
                    0,
                    sanitize_text_field( $item['title'] ?? '' ),
                    array( 'meta_input' => array( ATELIERTHEME_DPI_Storage::IDENTITY_META => self::identity( $job, $item ) ) )
                )
            );
            update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $item['alt'] ?? '' ) );
            self::meta( $id, $item['meta'] ?? array(), $job, 'attachment' );
            update_post_meta( $id, ATELIERTHEME_DPI_Storage::COMPLETE_META, self::identity( $job, $item ) );
            $job['map'][ $item['key'] ] = $id;
            ++$job['created'];
        } finally {
            $zip->close();
            if ( is_file( $temp ) ) {
                wp_delete_file( $temp );
            }
        }
    }

    /**
     * Create or reuse a taxonomy term without replacing existing terms.
     *
     * @param array $item Current package item.
     * @param array $job Durable import job.
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    private static function terms( $item, &$job, $manifest ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Uniform stage dispatch contract.
        $taxonomy = $item['taxonomy'];
        $allowed  = ateliertheme_dpi_apply_filters( 'allowed_taxonomies', array( 'category', 'post_tag', 'product_cat', 'product_tag', 'product_shipping_class', 'product_brand' ) );
        if ( ! in_array( $taxonomy, $allowed, true ) || ! taxonomy_exists( $taxonomy ) ) {
            throw new RuntimeException( __( 'Taxonomy is not allowed.', 'ateliertheme-demo-package-import' ) );
        }

        $existing = get_terms(
            array(
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
                'number'     => 1,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded admin lookup across current and legacy import markers.
                'meta_query'  => ATELIERTHEME_DPI_Storage::identity_query( self::identity( $job, $item ) ),
                'fields'     => 'ids',
            )
        );
        if ( ! is_wp_error( $existing ) && $existing ) {
            $id                              = (int) $existing[0];
            $job['existing'][ $item['key'] ] = (bool) ATELIERTHEME_DPI_Storage::meta( 'term', $id, ATELIERTHEME_DPI_Storage::COMPLETE_META );
            ++$job['reused'];
        } else {
            $found = term_exists( $item['slug'], $taxonomy );
            if ( $found ) {
                $id                              = (int) ( is_array( $found ) ? $found['term_id'] : $found );
                $job['existing'][ $item['key'] ] = true;
                ++$job['reused'];
            } else {
                $term = self::checked(
                    wp_insert_term(
                        sanitize_text_field( $item['name'] ),
                        $taxonomy,
                        array(
                            'slug'        => sanitize_title( $item['slug'] ),
                            'description' => wp_kses_post( $item['description'] ?? '' ),
                        )
                    )
                );
                $id   = (int) $term['term_id'];
                update_term_meta( $id, ATELIERTHEME_DPI_Storage::IDENTITY_META, self::identity( $job, $item ) );
                ++$job['created'];
            }
        }

        $job['map'][ $item['key'] ] = $id;
    }

    /**
     * Set hierarchy only on new imported terms.
     *
     * @param array $item Current package item.
     * @param array $job Durable import job.
     * @param array $manifest Validated package manifest.
     * @return void
     */
    private static function parents( $item, &$job, $manifest ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Uniform stage dispatch contract.
        if ( ! empty( $job['existing'][ $item['key'] ] ) ) {
            return;
        }

        $id = $job['map'][ $item['key'] ];
        if ( ! empty( $item['parent'] ) ) {
            self::checked( wp_update_term( $id, $item['taxonomy'], array( 'parent' => absint( $job['map'][ $item['parent'] ] ?? 0 ) ) ) );
        }

        if ( ! empty( $item['thumbnail'] ) ) {
            update_term_meta( $id, 'thumbnail_id', absint( $job['map'][ $item['thumbnail'] ] ?? 0 ) );
        }
        update_term_meta( $id, ATELIERTHEME_DPI_Storage::COMPLETE_META, 1 );
    }

    /**
     * Allocate a draft before resolving forward references.
     *
     * @param array $item Current package item.
     * @param array $job Durable import job.
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    private static function posts( $item, &$job, $manifest ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Uniform stage dispatch contract.
        $id = self::existing_post( $job, $item, $item['type'] );
        if ( $id ) {
            $job['map'][ $item['key'] ] = $id;
            ++$job['reused'];
            return;
        }

        // Trusted adapters may adopt pristine native setup pages, only after explicit setup consent.
        $adopt = $job['settings'] ? absint( ateliertheme_dpi_apply_filters( 'adopt_post', 0, $item, $job['package'] ) ) : 0;
        if ( $adopt ) {
            $candidate = get_post( $adopt );
            if ( ! $candidate || $candidate->post_type !== $item['type'] || ! current_user_can( 'edit_post', $adopt ) || ATELIERTHEME_DPI_Storage::meta( 'post', $adopt, ATELIERTHEME_DPI_Storage::IDENTITY_META ) || ATELIERTHEME_DPI_Storage::meta( 'post', $adopt, ATELIERTHEME_DPI_Storage::COMPLETE_META ) ) {
                throw new RuntimeException( __( 'The proposed setup page cannot be adopted.', 'ateliertheme-demo-package-import' ) );
            }
            $stored_meta = get_post_meta( $adopt );
            $backup_key  = ATELIERTHEME_DPI_Storage::CONTENT_BACKUP_PREFIX . $job['id'];
            $backup      = ATELIERTHEME_DPI_Storage::option( $backup_key, array() );
            if ( ! isset( $backup[ $adopt ] ) ) {
                $backup[ $adopt ] = array(
                    'post'            => $candidate->to_array(),
                    'template_exists' => isset( $stored_meta['_wp_page_template'] ),
                    'template'        => $stored_meta['_wp_page_template'][0] ?? '',
                );
                update_option( $backup_key, $backup, false );
                if ( get_option( $backup_key ) !== $backup ) {
                    throw new RuntimeException( __( 'The setup page backup could not be saved.', 'ateliertheme-demo-package-import' ) );
                }
            }
            update_post_meta( $adopt, ATELIERTHEME_DPI_Storage::IDENTITY_META, self::identity( $job, $item ) );
            if ( ATELIERTHEME_DPI_Storage::meta( 'post', $adopt, ATELIERTHEME_DPI_Storage::IDENTITY_META ) !== self::identity( $job, $item ) ) {
                throw new RuntimeException( __( 'The setup page ownership could not be saved.', 'ateliertheme-demo-package-import' ) );
            }
            $job['map'][ $item['key'] ] = $adopt;
            ++$job['reused'];
            return;
        }

        $reuse = absint( ateliertheme_dpi_apply_filters( 'reuse_post', 0, $item, $job['package'] ) );
        if ( $reuse && get_post_type( $reuse ) === $item['type'] ) {
            $job['map'][ $item['key'] ]      = $reuse;
            $job['existing'][ $item['key'] ] = true;
            ++$job['reused'];
            return;
        }

        $type = get_post_type_object( $item['type'] );
        if ( ! $type || ! ateliertheme_dpi_apply_filters( 'can_create_post', current_user_can( $type->cap->create_posts ), $item, $job['package'] ) ) {
            throw new RuntimeException( __( 'You cannot create this content type.', 'ateliertheme-demo-package-import' ) );
        }

        if ( ! empty( $item['sku'] ) && function_exists( 'wc_get_product_id_by_sku' ) && wc_get_product_id_by_sku( $item['sku'] ) ) {
            throw new RuntimeException( __( 'A product SKU already exists outside this import. The existing product was kept.', 'ateliertheme-demo-package-import' ) . ' ' . sanitize_text_field( $item['sku'] ) );
        }

        $id                         = self::checked(
            wp_insert_post(
                wp_slash(
                    array(
                        'post_type'   => $item['type'],
                        'post_title'  => sanitize_text_field( $item['title'] ),
                        'post_name'   => sanitize_title( $item['slug'] ),
                        'post_status' => 'draft',
                        'post_author' => get_current_user_id(),
                        'meta_input'  => array( ATELIERTHEME_DPI_Storage::IDENTITY_META => self::identity( $job, $item ) ),
                    )
                ),
                true
            )
        );
        $job['map'][ $item['key'] ] = $id;
        ++$job['created'];
    }

    /**
     * Apply only metadata enabled by trusted PHP adapters.
     *
     * @param int    $id Object or session identifier.
     * @param array  $values Metadata values.
     * @param array  $job Durable import job.
     * @param string $type Destination post type.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    private static function meta( $id, $values, $job, $type ) {
        $allowed = ateliertheme_dpi_apply_filters( 'allowed_meta_keys', array( '_wp_page_template' ), $type, $job['package'] );
        foreach ( $values as $key => $value ) {
            if ( ! in_array( $key, $allowed, true ) ) {
                throw new RuntimeException( __( 'A metadata key needs a trusted adapter:', 'ateliertheme-demo-package-import' ) . ' ' . sanitize_key( $key ) );
            }
            update_post_meta( $id, $key, wp_slash( self::resolve( $value, $job ) ) );
        }
    }

    /**
     * Fill one owned draft, preserving completed and reused content.
     *
     * @param array $item Current package item.
     * @param array $job Durable import job.
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    private static function hydrate( $item, &$job, $manifest ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Uniform stage dispatch contract.
        $id = $job['map'][ $item['key'] ];
        if ( ! empty( $job['existing'][ $item['key'] ] ) || ATELIERTHEME_DPI_Storage::meta( 'post', $id, ATELIERTHEME_DPI_Storage::COMPLETE_META ) === self::identity( $job, $item ) ) {
            return;
        }

        $can_edit = current_user_can( 'edit_post', $id );
        if ( 'mc4wp-form' === $item['type'] && function_exists( 'mc4wp_get_forms' ) ) {
            // MC4WP's own editor checks its settings capability, not internal CPT capabilities.
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public Mailchimp for WordPress capability filter.
            $capability = (string) apply_filters( 'mc4wp_admin_required_capability', 'manage_options' );
            $can_edit   = current_user_can( $capability );
        }
        if ( ! ateliertheme_dpi_apply_filters( 'can_edit_post', $can_edit, $id, $item, $job['package'] ) ) {
            throw new RuntimeException( __( 'You cannot edit this imported item.', 'ateliertheme-demo-package-import' ) );
        }

        $content = self::resolve( $item['content'] ?? '', $job );
        if ( ! current_user_can( 'unfiltered_html' ) ) {
            $content = wp_kses_post( $content );
        }

        $parent = empty( $item['parent'] ) ? 0 : ( $job['map'][ $item['parent'] ] ?? 0 );
        $status = in_array( $item['status'] ?? '', array( 'publish', 'draft', 'private' ), true ) ? $item['status'] : 'publish';
        // Products stay draft until their complete native WooCommerce data is saved.
        self::checked(
            wp_update_post(
                wp_slash(
                    array(
                        'ID'             => $id,
                        'post_content'   => $content,
                        'post_excerpt'   => wp_kses_post( self::resolve( $item['excerpt'] ?? '', $job ) ),
                        'post_parent'    => absint( $parent ),
                        'menu_order'     => intval( $item['menu_order'] ?? 0 ),
                        'post_status'    => in_array( $item['type'], array( 'product', 'product_variation' ), true ) ? 'draft' : $status,
                        'comment_status' => ! empty( $item['comments'] ) ? 'open' : 'closed',
                    )
                ),
                true
            )
        );
        self::meta( $id, $item['meta'] ?? array(), $job, $item['type'] );
        if ( ! empty( $item['thumbnail'] ) ) {
            set_post_thumbnail( $id, $job['map'][ $item['thumbnail'] ] ?? 0 );
        }

        foreach ( $item['terms'] ?? array() as $tax => $keys ) {
            $allowed = ateliertheme_dpi_apply_filters( 'allowed_taxonomies', array( 'category', 'post_tag', 'product_cat', 'product_tag', 'product_shipping_class', 'product_brand' ) );
            if ( ! in_array( $tax, $allowed, true ) || ! is_object_in_taxonomy( $item['type'], $tax ) ) {
                throw new RuntimeException( __( 'Invalid content taxonomy.', 'ateliertheme-demo-package-import' ) );
            }

            $ids = array();
            foreach ( $keys as $key ) {
                $ids[] = absint( $job['map'][ $key ] ?? 0 );
            }

            $result = wp_set_object_terms( $id, $ids, $tax );
            if ( is_wp_error( $result ) ) {
                throw new RuntimeException( $result->get_error_message() );
            }
        }

        if ( in_array( $item['type'], array( 'product', 'product_variation' ), true ) ) {
            self::product( $id, $item, $job, $status );
        }

        if ( 'wpcf7_contact_form' === $item['type'] ) {
            ateliertheme_dpi_do_action( 'contact_form_imported', $id, $item );
        }
        ateliertheme_dpi_do_action( 'post_imported', $id, $item, $job['map'], $job['package'] );
        update_post_meta( $id, ATELIERTHEME_DPI_Storage::COMPLETE_META, self::identity( $job, $item ) );
    }

    /**
     * Save catalog data through native WooCommerce CRUD.
     *
     * @param int    $id Object or session identifier.
     * @param array  $item Current package item.
     * @param array  $job Durable import job.
     * @param string $status Importer context.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    private static function product( $id, $item, $job, $status ) {
        if ( ! class_exists( 'WooCommerce' ) ) {
            throw new RuntimeException( __( 'WooCommerce is required for products.', 'ateliertheme-demo-package-import' ) );
        }

        $p    = $item['product'] ?? array();
        $kind = $p['kind'] ?? 'simple';
        if ( ! in_array( $kind, array( 'simple', 'variable', 'variation', 'grouped', 'external' ), true ) || ( 'variation' === $kind ) !== ( 'product_variation' === $item['type'] ) ) {
            throw new RuntimeException( __( 'Unsupported demo product type.', 'ateliertheme-demo-package-import' ) );
        }

        $class   = array(
            'simple'    => 'WC_Product_Simple',
            'variable'  => 'WC_Product_Variable',
            'variation' => 'WC_Product_Variation',
            'grouped'   => 'WC_Product_Grouped',
            'external'  => 'WC_Product_External',
        )[ $kind ];
        $product = new $class( $id );
        if ( 'variation' === $kind ) {
            $parent = absint( $job['map'][ $item['parent'] ?? '' ] ?? 0 );
            if ( ! $parent || ! wc_get_product( $parent ) || ! wc_get_product( $parent )->is_type( 'variable' ) ) {
                throw new RuntimeException( __( 'Variation parent must be an imported variable product.', 'ateliertheme-demo-package-import' ) );
            }

            $product->set_parent_id( $parent );
            $product->set_attributes( $p['attributes'] ?? array() );
        } else {
            $attributes = array();
            foreach ( $p['attributes'] ?? array() as $position => $attr ) {
                $attribute = new WC_Product_Attribute();
                $attribute->set_id( 0 );
                $attribute->set_name( sanitize_text_field( $attr['name'] ) );
                $attribute->set_options( array_map( 'sanitize_text_field', $attr['options'] ) );
                $attribute->set_position( $position );
                $attribute->set_visible( ! empty( $attr['visible'] ) );
                $attribute->set_variation( ! empty( $attr['variation'] ) );
                $attributes[] = $attribute;
            }

            $product->set_attributes( $attributes );
            if ( 'variable' === $kind ) {
                $product->set_default_attributes( $p['defaults'] ?? array() );
            }

            $product->set_catalog_visibility( 'visible' );
            $product->set_featured( ! empty( $p['featured'] ) );
            $gallery = array();
            foreach ( $p['gallery'] ?? array() as $ref ) {
                $gallery[] = absint( $job['map'][ $ref ] ?? 0 );
            }
            $product->set_gallery_image_ids( $gallery );
        }

        if ( 'variation' !== $kind && ! empty( $p['global_attributes'] ) ) {
            ATELIERTHEME_DPI_Catalog::attributes( $product, $p['global_attributes'] );
        }
        if ( 'grouped' === $kind ) {
            $children = array();
            foreach ( $p['children'] ?? array() as $key ) {
                $child = absint( $job['map'][ $key ] ?? 0 );
                if ( ! $child || $child === $id || 'product' !== get_post_type( $child ) ) {
                    throw new RuntimeException( __( 'Invalid grouped product child.', 'ateliertheme-demo-package-import' ) );
                }
                $children[] = $child;
            }
            $product->set_children( $children );
        }
        if ( 'external' === $kind ) {
            $product->set_product_url( esc_url_raw( $p['url'], array( 'http', 'https' ) ) );
            $product->set_button_text( sanitize_text_field( $p['button_text'] ?? '' ) );
        }

        $sku = sanitize_text_field( $item['sku'] ?? '' );
        if ( $sku && ( ! wc_get_product_id_by_sku( $sku ) || (int) wc_get_product_id_by_sku( $sku ) === $id ) ) {
            $product->set_sku( $sku );
        } elseif ( $sku ) {
            throw new RuntimeException( __( 'SKU collision. Existing product retained.', 'ateliertheme-demo-package-import' ) );
        }

        foreach ( array( 'regular_price', 'sale_price', 'weight', 'length', 'width', 'height' ) as $field ) {
            if ( isset( $p[ $field ] ) ) {
                $setter = 'set_' . $field;
                $product->$setter( wc_format_decimal( $p[ $field ] ) );
            }
        }

        $product->set_manage_stock( ! empty( $p['manage_stock'] ) );
        if ( ! empty( $p['manage_stock'] ) ) {
            $product->set_stock_quantity( max( 0, intval( $p['stock_quantity'] ?? 0 ) ) );
        }

        $product->set_stock_status( in_array( $p['stock_status'] ?? '', array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $p['stock_status'] : 'instock' );
        $product->set_virtual( ! empty( $p['virtual'] ) );
        $product->set_status( $status );
        $product->save();
        if ( 'variation' === $kind ) {
            WC_Product_Variable::sync( $product->get_parent_id() );
        }
    }

    /**
     * Create a classic menu and resume its items by stable keys.
     *
     * @param array $item Current package item.
     * @param array $job Durable import job.
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    private static function menus( $item, &$job, $manifest ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Uniform stage dispatch contract.
        $existing = get_terms(
            array(
                'taxonomy'   => 'nav_menu',
                'hide_empty' => false,
                'number'     => 1,
                'fields'     => 'ids',
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded admin lookup across current and legacy import markers.
                'meta_query'  => ATELIERTHEME_DPI_Storage::identity_query( self::identity( $job, $item ) ),
            )
        );
        if ( ! is_wp_error( $existing ) && $existing ) {
            $menu_id = (int) $existing[0];
            ++$job['reused'];
        } else {
            $menu_id = wp_create_nav_menu( sanitize_text_field( $item['name'] ) );
            if ( is_wp_error( $menu_id ) && 'menu_exists' === $menu_id->get_error_code() ) {
                $menu_id = wp_create_nav_menu( sanitize_text_field( $item['name'] ) . ' — ' . wp_generate_password( 5, false ) );
            }

            $menu_id = self::checked( $menu_id );
            update_term_meta( $menu_id, ATELIERTHEME_DPI_Storage::IDENTITY_META, self::identity( $job, $item ) );
            ++$job['created'];
        }

        $job['map'][ $item['key'] ] = $menu_id;
        $old_items                  = wp_get_nav_menu_items( $menu_id );
        $old_items                  = is_array( $old_items ) ? $old_items : array();
        $map                        = array();
        foreach ( $old_items as $old ) {
            $map[ ATELIERTHEME_DPI_Storage::meta( 'post', $old->ID, ATELIERTHEME_DPI_Storage::MENU_ITEM_META ) ] = $old->ID;
        }

        foreach ( $item['items'] ?? array() as $index => $entry ) {
            $key = (string) $index;
            if ( isset( $map[ $key ] ) ) {
                continue;
            }

            $post_id     = empty( $entry['post'] ) ? 0 : absint( $job['map'][ $entry['post'] ] ?? 0 );
            $args        = array(
                'menu-item-title'     => sanitize_text_field( $entry['title'] ),
                'menu-item-type'      => $post_id ? 'post_type' : 'custom',
                'menu-item-object'    => $post_id ? get_post_type( $post_id ) : 'custom',
                'menu-item-object-id' => $post_id,
                'menu-item-url'       => esc_url_raw( self::resolve( $entry['url'] ?? '', $job ) ),
                'menu-item-status'    => 'publish',
                'menu-item-parent-id' => isset( $entry['parent'] ) ? ( $map[ (string) $entry['parent'] ] ?? 0 ) : 0,
            );
            $map[ $key ] = self::checked( wp_update_nav_menu_item( $menu_id, 0, $args ) );
            update_post_meta( $map[ $key ], ATELIERTHEME_DPI_Storage::MENU_ITEM_META, $key );
        }
    }

    /**
     * Validate the setup plan and snapshot previous values before writing.
     *
     * @param array $settings Setup selection or package settings.
     * @param array $job Durable import job.
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    private static function settings( $settings, &$job, $manifest ) {
        if ( ! $job['settings'] ) {
            return;
        }

        $plan    = array();
        $allowed = array( 'page_for_posts', 'wp_page_for_privacy_policy', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'woocommerce_terms_page_id' );
        foreach ( $settings['pages'] ?? array() as $option => $ref ) {
            if ( ! in_array( $option, $allowed, true ) || empty( $job['map'][ $ref ] ) || 'page' !== get_post_type( $job['map'][ $ref ] ) ) {
                throw new RuntimeException( __( 'Unknown page setting.', 'ateliertheme-demo-package-import' ) );
            }

            $plan[ $option ] = absint( $job['map'][ $ref ] );
        }

        if ( $job['home'] && ! empty( $job['map'][ $job['home'] ] ) ) {
            if ( 'page' !== get_post_type( $job['map'][ $job['home'] ] ) ) {
                throw new RuntimeException( __( 'The homepage must be a page.', 'ateliertheme-demo-package-import' ) );
            }

            $plan['show_on_front'] = 'page';
            $plan['page_on_front'] = absint( $job['map'][ $job['home'] ] );
        }

        $allowed_options = ateliertheme_dpi_apply_filters( 'allowed_options', array(), $manifest['id'], $manifest['theme'] );
        foreach ( $settings['options'] ?? array() as $option => $value ) {
            if ( ! in_array( $option, $allowed_options, true ) ) {
                throw new RuntimeException( __( 'An option needs a trusted theme adapter:', 'ateliertheme-demo-package-import' ) . ' ' . sanitize_key( $option ) );
            }

            $plan[ $option ] = self::resolve( $value, $job );
        }

        $locations  = get_theme_mod( 'nav_menu_locations', array() );
        $registered = get_registered_nav_menus();
        foreach ( $settings['menu_locations'] ?? array() as $location => $ref ) {
            if ( isset( $registered[ $location ], $job['map'][ $ref ] ) ) {
                $locations[ $location ] = (int) $job['map'][ $ref ];
            }
        }

        $backup_key = ATELIERTHEME_DPI_Storage::BACKUP_PREFIX . $job['id'];
        $before     = array();
        foreach ( $plan as $option => $value ) {
            $before[ $option ] = array(
                'exists' => null !== get_option( $option, null ),
                'value'  => get_option( $option, null ),
            );
        }

        $before['nav_menu_locations'] = array( 'value' => get_theme_mod( 'nav_menu_locations' ) );
        if ( null === ATELIERTHEME_DPI_Storage::option( $backup_key, null ) ) {
            add_option( $backup_key, $before, '', false );
        }
        if ( ! is_array( ATELIERTHEME_DPI_Storage::option( $backup_key ) ) ) {
            throw new RuntimeException( __( 'The setup backup could not be saved.', 'ateliertheme-demo-package-import' ) );
        }
        foreach ( $plan as $option => $value ) {
            update_option( $option, $value );
        }

        if ( ! empty( $settings['menu_locations'] ) ) {
            set_theme_mod( 'nav_menu_locations', $locations );
        }
        ateliertheme_dpi_do_action( 'apply_settings', $settings, $job['map'], $manifest );
    }
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
