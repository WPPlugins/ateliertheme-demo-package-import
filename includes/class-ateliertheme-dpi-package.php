<?php
/**
 * Package validation. Archives are streamed, never extracted or executed.
 *
 * @package AtelierThemeDemoPackageImport
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Import exceptions are plain-text data for JSON and the admin renders them with textContent.

/** Static service for the demo importer. */
final class ATELIERTHEME_DPI_Package {
    public const MAX_BYTES = 268435456;

    public const MAX_FILE = 26214400;

    public const MAX_JSON = 10485760;

    /** Return package definitions supplied by trusted theme PHP.
     *
     * @return array
     */
    public static function registered() {
        $packages = ateliertheme_dpi_apply_filters( 'demo_packages', array() );
        return is_array( $packages ) ? $packages : array();
    }

    /**
     * Check a package or item identifier.
     *
     * @param mixed $key Item or option key.
     * @return bool
     */
    public static function key( $key ) {
        return is_string( $key ) && (bool) preg_match( '/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,99}\z/', $key );
    }

    /**
     * Check an archive media path without extracting it.
     *
     * @param string $path Local ZIP archive path.
     * @return bool
     */
    public static function safe_path( $path ) {
        return is_string( $path ) && ! preg_match( '~(?:^/|\\\\|:|\x00|(?:^|/)\.\.?(/|$))~', $path ) && (bool) preg_match( '~\Amedia/[a-zA-Z0-9._/-]+\z~', $path );
    }

    /**
     * Validate an archive and read its bounded JSON manifest.
     *
     * @param string $path Local ZIP archive path.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return array
     */
    public static function open( $path ) {
        if ( ! class_exists( 'ZipArchive' ) ) {
            throw new RuntimeException( __( 'The PHP ZIP extension is required.', 'ateliertheme-demo-package-import' ) );
        }

        if ( ! is_readable( $path ) || filesize( $path ) > self::MAX_BYTES ) {
            throw new RuntimeException( __( 'Package missing or larger than 256 MB.', 'ateliertheme-demo-package-import' ) );
        }

        $zip = new ZipArchive();
        if ( true !== $zip->open( $path, ZipArchive::RDONLY ) ) {
            throw new RuntimeException( __( 'Cannot read this ZIP package.', 'ateliertheme-demo-package-import' ) );
        }

        try {
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native ZipArchive API.
            if ( $zip->numFiles > 2501 ) {
                throw new RuntimeException( __( 'Too many archive entries.', 'ateliertheme-demo-package-import' ) );
            }

            $total = 0;
            $seen  = array();
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native ZipArchive API.
            for ( $i = 0; $i < $zip->numFiles; $i++ ) {
                $stat = $zip->statIndex( $i );
                $name = $stat['name'];
                if ( isset( $seen[ $name ] ) || ( 'demo.json' !== $name && ! self::safe_path( $name ) ) || substr( $name, -1 ) === '/' ) {
                    throw new RuntimeException( __( 'Unsafe or duplicate archive entry.', 'ateliertheme-demo-package-import' ) );
                }

                $seen[ $name ] = true;
                $total        += $stat['size'];
                $limit         = 'demo.json' === $name ? self::MAX_JSON : self::MAX_FILE;
                if ( $stat['size'] > $limit || $total > self::MAX_BYTES || $stat['size'] > max( 1, $stat['comp_size'] ) * 300 ) {
                    throw new RuntimeException( __( 'Archive expansion limit exceeded.', 'ateliertheme-demo-package-import' ) );
                }

                if ( 'demo.json' !== $name && ! preg_match( '/\.(jpe?g|png|webp|gif|avif|mp3|ogg|wav|mp4|pdf)\z/i', $name ) ) {
                    throw new RuntimeException( __( 'Unsupported media format in package.', 'ateliertheme-demo-package-import' ) );
                }
            }

            $stream = $zip->getStream( 'demo.json' );
            $raw    = $stream ? stream_get_contents( $stream, self::MAX_JSON + 1 ) : false;
            if ( $stream ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the validated local archive stream.
                fclose( $stream );
            }

            if ( false === $raw || strlen( $raw ) > self::MAX_JSON ) {
                throw new RuntimeException( __( 'The package needs a demo.json manifest.', 'ateliertheme-demo-package-import' ) );
            }

            $data = json_decode( $raw, true, 64 );
            self::validate( $data );
            foreach ( $data['media'] as $item ) {
                if ( ! isset( $seen[ $item['file'] ] ) ) {
                    throw new RuntimeException( __( 'A declared media file is missing.', 'ateliertheme-demo-package-import' ) );
                }
            }
        } finally {
            $zip->close();
        }

        return $data;
    }

    /**
     * Validate package identity and item references.
     *
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return void
     */
    public static function validate( $manifest ) {
        if ( ! is_array( $manifest ) || 1 !== ( $manifest['schema'] ?? null ) || ! self::key( $manifest['id'] ?? null ) || empty( $manifest['name'] ) || ! is_string( $manifest['name'] ) || ! self::key( $manifest['theme'] ?? null ) ) {
            throw new RuntimeException( __( 'Invalid package identity or schema.', 'ateliertheme-demo-package-import' ) );
        }

        $keys = array();
        foreach ( array( 'media', 'terms', 'posts', 'menus' ) as $section ) {
            if ( ! isset( $manifest[ $section ] ) || ! is_array( $manifest[ $section ] ) || count( $manifest[ $section ] ) > 2500 ) {
                throw new RuntimeException( __( 'Invalid package section.', 'ateliertheme-demo-package-import' ) );
            }

            foreach ( $manifest[ $section ] as $item ) {
                if ( ! is_array( $item ) || ! self::key( $item['key'] ?? null ) || isset( $keys[ $item['key'] ] ) ) {
                    throw new RuntimeException( __( 'Item keys must be unique.', 'ateliertheme-demo-package-import' ) );
                }

                $keys[ $item['key'] ] = true;
                if ( 'media' === $section && ( ! self::safe_path( $item['file'] ?? '' ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $item['sha256'] ?? '' ) ) ) {
                    throw new RuntimeException( __( 'Invalid media path or checksum.', 'ateliertheme-demo-package-import' ) );
                }

                if ( 'posts' === $section ) {
                    $allowed = ateliertheme_dpi_apply_filters( 'allowed_post_types', array( 'post', 'page', 'wp_navigation', 'wp_block', 'product', 'product_variation', 'wpcf7_contact_form', 'mc4wp-form' ) );
                    $blocked = array( 'attachment', 'shop_order', 'shop_order_refund', 'shop_coupon', 'wp_user_request', 'nav_menu_item', 'wp_global_styles', 'wp_template', 'wp_template_part' );
                    if ( ! in_array( $item['type'] ?? '', $allowed, true ) || in_array( $item['type'] ?? '', $blocked, true ) ) {
                        throw new RuntimeException( __( 'This post type is not enabled for demo import.', 'ateliertheme-demo-package-import' ) );
                    }

                    if ( ! is_string( $item['content'] ?? '' ) || strlen( $item['content'] ?? '' ) > 2097152 ) {
                        throw new RuntimeException( __( 'Invalid content size.', 'ateliertheme-demo-package-import' ) );
                    }
                }
            }
        }

        if ( count( $keys ) > 4000 ) {
            throw new RuntimeException( __( 'Package has too many items.', 'ateliertheme-demo-package-import' ) );
        }
        self::structure( $manifest );
        // Prevent missing references from publishing invalid blocks or foreign IDs.
        $encoded = wp_json_encode( $manifest );
        preg_match_all( '/\{\{(?:id|url|hash|media):([a-zA-Z0-9._-]+)(?::[a-zA-Z0-9_-]+)?\}\}/', $encoded, $matches );
        foreach ( $matches[1] as $key ) {
            if ( ! isset( $keys[ $key ] ) ) {
                throw new RuntimeException( __( 'Package contains an unknown item reference.', 'ateliertheme-demo-package-import' ) );
            }
        }
    }

    /**
     * Validate typed package collections and parent relationships.
     *
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When a reference is invalid.
     * @return void
     */
    private static function structure( $manifest ) {
        $all   = array();
        $kinds = array();
        foreach ( array( 'media', 'terms', 'posts', 'menus' ) as $section ) {
            foreach ( $manifest[ $section ] as $item ) {
                $all[ $item['key'] ]   = $item;
                $kinds[ $item['key'] ] = $section;
            }
        }

        $ref = static function ( $key, $kind, $optional = false ) use ( $kinds ) {
            if ( $optional && '' === $key ) {
                return;
            }

            if ( ! is_string( $key ) || ( $kinds[ $key ] ?? '' ) !== $kind ) {
                throw new RuntimeException( __( 'Invalid typed item reference.', 'ateliertheme-demo-package-import' ) );
            }
        };
        foreach ( $all as $key => $item ) {
            $kind     = $kinds[ $key ];
            $required = 'terms' === $kind ? array( 'name', 'slug', 'taxonomy' ) : ( 'menus' === $kind ? array( 'name' ) : array( 'title' ) );
            if ( 'posts' === $kind ) {
                $required[] = 'slug';
            }

            foreach ( $required as $field ) {
                if ( ! isset( $item[ $field ] ) || ! is_string( $item[ $field ] ) || strlen( $item[ $field ] ) > 1000 ) {
                    throw new RuntimeException( __( 'Invalid item title, slug or taxonomy.', 'ateliertheme-demo-package-import' ) );
                }
            }

            if ( isset( $item['meta'] ) && ! is_array( $item['meta'] ) ) {
                throw new RuntimeException( __( 'Metadata must be a JSON object.', 'ateliertheme-demo-package-import' ) );
            }

            if ( in_array( $kind, array( 'posts', 'terms' ), true ) ) {
                $ref( $item['thumbnail'] ?? '', 'media', true );
                $ref( $item['parent'] ?? '', $kind, true );
                $visited = array( $key => true );
                $parent  = $item['parent'] ?? '';
                while ( $parent ) {
                    if ( isset( $visited[ $parent ] ) ) {
                        throw new RuntimeException( __( 'Parent references contain a cycle.', 'ateliertheme-demo-package-import' ) );
                    }

                    $visited[ $parent ] = true;
                    $ref( $parent, $kind );
                    if ( 'terms' === $kind && $all[ $parent ]['taxonomy'] !== $item['taxonomy'] ) {
                        throw new RuntimeException( __( 'Term parents must use the same taxonomy.', 'ateliertheme-demo-package-import' ) );
                    }

                    $parent = $all[ $parent ]['parent'] ?? '';
                }
            }

            if ( 'posts' === $kind ) {
                if ( ! is_array( $item['terms'] ?? array() ) || ! is_array( $item['product'] ?? array() ) ) {
                    throw new RuntimeException( __( 'Invalid product or term data.', 'ateliertheme-demo-package-import' ) );
                }

                foreach ( $item['terms'] ?? array() as $taxonomy => $terms ) {
                    if ( ! is_array( $terms ) ) {
                        throw new RuntimeException( __( 'Invalid content terms.', 'ateliertheme-demo-package-import' ) );
                    }

                    foreach ( $terms as $term ) {
                        $ref( $term, 'terms' );
                        if ( $all[ $term ]['taxonomy'] !== $taxonomy ) {
                            throw new RuntimeException( __( 'Term taxonomy does not match.', 'ateliertheme-demo-package-import' ) );
                        }
                    }
                }

                if ( in_array( $item['type'], array( 'product', 'product_variation' ), true ) ) {
                    $product = $item['product'] ?? array();
                    ATELIERTHEME_DPI_Catalog::validate( $product, $item['type'] );
                    foreach ( $product['children'] ?? array() as $child ) {
                        $ref( $child, 'posts' );
                        if ( $child === $key || 'product' !== $all[ $child ]['type'] || 'grouped' === ( $all[ $child ]['product']['kind'] ?? '' ) ) {
                            throw new RuntimeException( __( 'Invalid grouped product child.', 'ateliertheme-demo-package-import' ) );
                        }
                    }

                    foreach ( array( 'attributes', 'gallery', 'defaults' ) as $field ) {
                        if ( isset( $product[ $field ] ) && ! is_array( $product[ $field ] ) ) {
                            throw new RuntimeException( __( 'Invalid product collections.', 'ateliertheme-demo-package-import' ) );
                        }
                    }

                    foreach ( $product['gallery'] ?? array() as $image ) {
                        $ref( $image, 'media' );
                    }

                    if ( 'product_variation' === $item['type'] ) {
                        $parent_item = $all[ $item['parent'] ?? '' ] ?? array();
                        if ( 'variable' !== ( $parent_item['product']['kind'] ?? '' ) ) {
                            throw new RuntimeException( __( 'Variation parent is not variable.', 'ateliertheme-demo-package-import' ) );
                        }
                    } else {
                        foreach ( $product['attributes'] ?? array() as $attr ) {
                            if ( ! is_array( $attr ) || ! is_string( $attr['name'] ?? null ) || ! is_array( $attr['options'] ?? null ) ) {
                                throw new RuntimeException( __( 'Invalid product attribute.', 'ateliertheme-demo-package-import' ) );
                            }

                            foreach ( $attr['options'] as $option ) {
                                if ( ! is_string( $option ) ) {
                                    throw new RuntimeException( __( 'Attribute options must be text.', 'ateliertheme-demo-package-import' ) );
                                }
                            }
                        }
                    }
                }
            }

            if ( 'menus' === $kind ) {
                if ( ! is_array( $item['items'] ?? null ) || count( $item['items'] ) > 500 ) {
                    throw new RuntimeException( __( 'Invalid menu items.', 'ateliertheme-demo-package-import' ) );
                }

                foreach ( $item['items'] as $index => $entry ) {
                    if ( ! is_array( $entry ) || ! is_string( $entry['title'] ?? null ) || ( isset( $entry['parent'] ) && ( ! is_int( $entry['parent'] ) || $entry['parent'] < 0 || $entry['parent'] >= $index ) ) ) {
                        throw new RuntimeException( __( 'Menu parents must precede their children.', 'ateliertheme-demo-package-import' ) );
                    }

                    $ref( $entry['post'] ?? '', 'posts', true );
                }
            }
        }

        $settings = $manifest['settings'] ?? array();
        if ( ! is_array( $settings ) ) {
            throw new RuntimeException( __( 'Invalid settings section.', 'ateliertheme-demo-package-import' ) );
        }

        foreach ( array( 'homepages', 'pages', 'options', 'menu_locations' ) as $field ) {
            if ( isset( $settings[ $field ] ) && ! is_array( $settings[ $field ] ) ) {
                throw new RuntimeException( __( 'Invalid setup collection.', 'ateliertheme-demo-package-import' ) );
            }
        }

        foreach ( $settings['homepages'] ?? array() as $key => $label ) {
            $ref( $key, 'posts' );
            if ( 'page' !== $all[ $key ]['type'] || ! is_string( $label ) ) {
                throw new RuntimeException( __( 'Homepage choices must reference pages.', 'ateliertheme-demo-package-import' ) );
            }
        }

        foreach ( $settings['pages'] ?? array() as $option => $key ) {
            $ref( $key, 'posts' );
            if ( 'page' !== $all[ $key ]['type'] || ! in_array( $option, array( 'page_for_posts', 'wp_page_for_privacy_policy', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'woocommerce_terms_page_id' ), true ) ) {
                throw new RuntimeException( __( 'Unknown page assignment.', 'ateliertheme-demo-package-import' ) );
            }
        }

        foreach ( $settings['menu_locations'] ?? array() as $key ) {
            $ref( $key, 'menus' );
        }
    }

    /**
     * Report theme and integration requirements before import.
     *
     * @param array $manifest Validated package manifest.
     * @throws RuntimeException When an import prerequisite or write fails.
     * @return array
     */
    public static function preflight( $manifest ) {
        $errors = array();
        if ( get_stylesheet() !== $manifest['theme'] ) {
            /* translators: %s: package, integration or server-limit label. */
            $errors[] = sprintf( __( 'Activate the %s theme first.', 'ateliertheme-demo-package-import' ), $manifest['theme'] );
        }

        foreach ( $manifest['posts'] as $p ) {
            if ( ! empty( $p['sku'] ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
                $sku_id   = wc_get_product_id_by_sku( $p['sku'] );
                $identity = $manifest['theme'] . ':' . $manifest['id'] . ':' . $p['key'];
                if ( $sku_id && ATELIERTHEME_DPI_Storage::meta( 'post', $sku_id, ATELIERTHEME_DPI_Storage::IDENTITY_META ) !== $identity && (int) ateliertheme_dpi_apply_filters( 'reuse_post', 0, $p, $manifest['id'] ) !== (int) $sku_id ) {
                    /* translators: %s: existing product SKU. */
                    $errors[] = sprintf( __( 'SKU %s already belongs to another product. Existing products are kept; use a fresh demo site or change the package SKU.', 'ateliertheme-demo-package-import' ), sanitize_text_field( $p['sku'] ) );
                }
            }

            if ( ! post_type_exists( $p['type'] ) ) {
                /* translators: %s: package, integration or server-limit label. */
                $errors[ $p['type'] ] = sprintf( __( 'A required content type is unavailable: %s. Activate its plugin first.', 'ateliertheme-demo-package-import' ), $p['type'] );
            }
        }

        foreach ( $manifest['terms'] as $term ) {
            if ( ! taxonomy_exists( $term['taxonomy'] ?? '' ) ) {
                $errors[] = __( 'A required taxonomy is unavailable.', 'ateliertheme-demo-package-import' );
            }
        }

        foreach ( array_merge( $manifest['posts'], $manifest['media'] ) as $item ) {
            $type         = $item['type'] ?? 'attachment';
            $allowed_meta = ateliertheme_dpi_apply_filters( 'allowed_meta_keys', array( '_wp_page_template' ), $type, $manifest['id'] );
            foreach ( array_keys( $item['meta'] ?? array() ) as $meta ) {
                if ( ! in_array( $meta, $allowed_meta, true ) ) {
                    /* translators: %s: package, integration or server-limit label. */
                    $errors[] = sprintf( __( 'A trusted theme adapter is required for metadata: %s.', 'ateliertheme-demo-package-import' ), $meta );
                }
            }
        }

        $allowed_options = ateliertheme_dpi_apply_filters( 'allowed_options', array(), $manifest['id'], $manifest['theme'] );
        foreach ( array_keys( $manifest['settings']['options'] ?? array() ) as $option ) {
            if ( ! in_array( $option, $allowed_options, true ) ) {
                /* translators: %s: package, integration or server-limit label. */
                $errors[] = sprintf( __( 'A trusted theme adapter is required for option: %s.', 'ateliertheme-demo-package-import' ), $option );
            }
        }

        foreach ( $manifest['requires'] ?? array() as $slug => $label ) {
            if ( ! is_plugin_active( $slug ) ) {
                /* translators: %s: package, integration or server-limit label. */
                $errors[] = sprintf( __( 'Required plugin: %s.', 'ateliertheme-demo-package-import' ), $label );
            }
        }

        return array_values( array_unique( $errors ) );
    }

    /**
     * Presentation comes from trusted theme PHP, never arbitrary uploaded HTML.
     *
     * @param array $manifest Validated package manifest.
     * @return array
     */
    private static function previews( $manifest ) {
        $provided = ateliertheme_dpi_apply_filters( 'demo_previews', array(), $manifest );
        $result   = array();
        foreach ( $manifest['settings']['homepages'] ?? array() as $key => $label ) {
            $preview        = isset( $provided[ $key ] ) && is_array( $provided[ $key ] ) ? $provided[ $key ] : array();
            $result[ $key ] = array(
                'title'       => sanitize_text_field( $preview['title'] ?? $label ),
                'description' => sanitize_text_field( $preview['description'] ?? '' ),
                'image'       => esc_url_raw( $preview['image'] ?? '', array( 'https', 'http' ) ),
                'tag'         => sanitize_text_field( $preview['tag'] ?? '' ),
            );
        }
        return $result;
    }

    /**
     * Return safe package information for the admin UI.
     *
     * @param array $manifest Validated package manifest.
     * @return array
     */
    public static function summary( $manifest ) {
        return array(
            'id'          => $manifest['id'],
            'name'        => $manifest['name'],
            'description' => sanitize_text_field( $manifest['description'] ?? '' ),
            'theme'       => $manifest['theme'],
            'counts'      => array(
                'media' => count( $manifest['media'] ),
                'terms' => count( $manifest['terms'] ),
                'posts' => count( $manifest['posts'] ),
                'menus' => count( $manifest['menus'] ) + count(
                    array_filter(
                        $manifest['posts'],
                        static function ( $post ) {
                            return 'wp_navigation' === $post['type'];
                        }
                    )
                ),
            ),
            'homepages'   => $manifest['settings']['homepages'] ?? array(),
            'previews'    => self::previews( $manifest ),
            'errors'      => self::preflight( $manifest ),
        );
    }
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
