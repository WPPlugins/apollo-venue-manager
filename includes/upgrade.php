<?php
/**
 * Upgrade legacy per-site Venue Manager database identifiers.
 *
 * @package ApolloVenueManager
 */

namespace ApolloWeb\VenueManager;

defined( 'ABSPATH' ) || exit;

/**
 * Copy configuration and metadata before switching each post type in place.
 *
 * The version is site-local, so each multisite subsite migrates its own rows.
 * Existing canonical values win. A failed write leaves the upgrade retryable.
 */
function upgrade_legacy_prefix(): void {
	if ( get_option( 'apolvema_schema_version' ) ) {
		return;
	}
	foreach ( array( 'settings', 'geoapify_test' ) as $suffix ) {
		$new = 'apolvema_' . $suffix;
		$old = get_option( 'avm_' . $suffix, null );
		if ( is_array( $old ) && null === get_option( $new, null ) && ! add_option( $new, $old, '', false ) && null === get_option( $new, null ) ) {
			return;
		}
	}

	global $wpdb;
	$keys = array_merge( array_keys( fields() ), array( 'hours', 'timezone', 'exceptions', 'map', 'marker' ) );
	do {
		// Exact indexed post type, intentionally includes trash, drafts and private venues.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded, one-time, site-local migration.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s ORDER BY ID LIMIT 100', $wpdb->posts, 'avm_venue' ) );
		if ( '' !== $wpdb->last_error ) {
			return;
		}
		foreach ( $ids as $id ) {
			$id = (int) $id;
			foreach ( $keys as $suffix ) {
				$old = '_avm_' . $suffix;
				$new = '_apolvema_' . $suffix;
				if ( ! metadata_exists( 'post', $id, $old ) || metadata_exists( 'post', $id, $new ) ) {
					continue;
				}
				$value = get_post_meta( $id, $old, true );
				if ( ! add_metadata( 'post', $id, $new, wp_slash( $value ), true ) && ! metadata_exists( 'post', $id, $new ) ) {
					return;
				}
			}
			// An in-place switch preserves the ID, slug, author, statuses, timestamps and relationships.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration; clear WP post caches immediately below.
			$result = $wpdb->update( $wpdb->posts, array( 'post_type' => 'apolvema_venue' ), array( 'ID' => $id, 'post_type' => 'avm_venue' ), array( '%s' ), array( '%d', '%s' ) );
			if ( false === $result ) {
				return;
			}
			clean_post_cache( $id );
		}
	} while ( count( $ids ) === 100 );
	update_option( 'apolvema_schema_version', 1, false );
}
add_action( 'init', __NAMESPACE__ . '\\upgrade_legacy_prefix', 5 );
