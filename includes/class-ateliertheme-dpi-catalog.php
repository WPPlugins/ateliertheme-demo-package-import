<?php
/**
 * Native WooCommerce catalog extensions for schema 1 demo packages.
 *
 * @package AtelierThemeDemoPackageImport
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Import exceptions are plain-text data for JSON and the admin renders them with textContent.

/** Global attributes and product-type validation belong to the importer. */
final class ATELIERTHEME_DPI_Catalog {
    /**
     * Validate optional native catalog fields before any content writes.
     *
     * @param array  $product Product data.
     * @param string $type WordPress post type.
     * @throws RuntimeException When catalog data is invalid.
     * @return void
     */
    public static function validate( $product, $type ) {
        $kind = $product['kind'] ?? 'simple';
        if ( ! in_array( $kind, array( 'simple', 'variable', 'variation', 'grouped', 'external' ), true ) || ( 'variation' === $kind ) !== ( 'product_variation' === $type ) ) {
            throw new RuntimeException( __( 'Unsupported demo product type.', 'ateliertheme-demo-package-import' ) );
        }
        if ( 'external' === $kind && ( ! is_string( $product['url'] ?? null ) || ! filter_var( $product['url'], FILTER_VALIDATE_URL ) || ! in_array( wp_parse_url( $product['url'], PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || ! is_string( $product['button_text'] ?? '' ) ) ) {
            throw new RuntimeException( __( 'Invalid external product URL or button.', 'ateliertheme-demo-package-import' ) );
        }
        if ( ! is_array( $product['children'] ?? array() ) || count( $product['children'] ?? array() ) > 500 || ( ! empty( $product['children'] ) && 'grouped' !== $kind ) ) {
            throw new RuntimeException( __( 'Invalid grouped product children.', 'ateliertheme-demo-package-import' ) );
        }
        if ( ! is_array( $product['global_attributes'] ?? array() ) || count( $product['global_attributes'] ?? array() ) > 50 || ( ! empty( $product['global_attributes'] ) && 'variation' === $kind ) ) {
            throw new RuntimeException( __( 'Invalid global product attributes.', 'ateliertheme-demo-package-import' ) );
        }
        foreach ( $product['global_attributes'] ?? array() as $attribute ) {
            if ( ! is_array( $attribute ) || ! is_string( $attribute['slug'] ?? null ) || ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,27}$/', $attribute['slug'] ) || ! is_string( $attribute['label'] ?? null ) || ! is_array( $attribute['options'] ?? null ) || count( $attribute['options'] ) > 1000 ) {
                throw new RuntimeException( __( 'Invalid global product attribute.', 'ateliertheme-demo-package-import' ) );
            }
            foreach ( $attribute['options'] as $option ) {
                if ( ! is_array( $option ) || ! is_string( $option['name'] ?? null ) || ! is_string( $option['slug'] ?? null ) || '' === sanitize_title( $option['slug'] ) ) {
                    throw new RuntimeException( __( 'Invalid global attribute term.', 'ateliertheme-demo-package-import' ) );
                }
            }
        }
    }

    /**
     * Save shared attribute definitions using WooCommerce and native terms.
     *
     * @param WC_Product $product Product being imported.
     * @param array      $definitions Validated attribute definitions.
     * @throws RuntimeException When an attribute or term write fails.
     * @return void
     */
    public static function attributes( $product, $definitions ) {
        $attributes = $product->get_attributes();
        foreach ( $definitions as $definition ) {
            $slug = sanitize_title( $definition['slug'] ?? '' );
            if ( ! $slug || strlen( $slug ) > 28 || ! is_array( $definition['options'] ?? null ) ) {
                throw new RuntimeException( __( 'Invalid global product attribute.', 'ateliertheme-demo-package-import' ) );
            }
            $taxonomy = wc_attribute_taxonomy_name( $slug );
            $id       = wc_attribute_taxonomy_id_by_name( $slug );
            if ( ! $id ) {
                $id = wc_create_attribute(
                    array(
                        'name'         => sanitize_text_field( $definition['label'] ),
                        'slug'         => $slug,
                        'type'         => 'select',
                        'order_by'     => 'menu_order',
                        'has_archives' => true,
                    )
                );
                if ( is_wp_error( $id ) ) {
                    throw new RuntimeException( $id->get_error_message() );
                }
                delete_transient( 'wc_attribute_taxonomies' );
                WC_Cache_Helper::invalidate_cache_group( 'woocommerce-attributes' );
            }
            if ( ! taxonomy_exists( $taxonomy ) ) {
                register_taxonomy(
                    $taxonomy,
                    array( 'product' ),
                    array(
                        'hierarchical' => false,
                        'show_ui'      => false,
                        'query_var'    => true,
                        'public'       => true,
                        'rewrite'      => false,
                    )
                );
            }
            $terms = array();
            foreach ( $definition['options'] as $option ) {
                $term = term_exists( sanitize_title( $option['slug'] ), $taxonomy );
                if ( ! $term ) {
                    $term = wp_insert_term( sanitize_text_field( $option['name'] ), $taxonomy, array( 'slug' => sanitize_title( $option['slug'] ) ) );
                }
                if ( is_wp_error( $term ) ) {
                    throw new RuntimeException( $term->get_error_message() );
                }
                $terms[] = (int) ( is_array( $term ) ? $term['term_id'] : $term );
            }
            $attribute = new WC_Product_Attribute();
            $attribute->set_id( $id );
            $attribute->set_name( $taxonomy );
            $attribute->set_options( $terms );
            $attribute->set_visible( ! empty( $definition['visible'] ) );
            $attribute->set_variation( ! empty( $definition['variation'] ) );
            $attribute->set_position( absint( $definition['position'] ?? 0 ) );
            unset( $attributes[ sanitize_title( $definition['label'] ) ] );
            $attributes[ $taxonomy ] = $attribute;
            $assigned                = wp_set_object_terms( $product->get_id(), $terms, $taxonomy );
            if ( is_wp_error( $assigned ) ) {
                throw new RuntimeException( $assigned->get_error_message() );
            }
        }
        $product->set_attributes( $attributes );
    }
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
