<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

/** Protected metadata is writable only by users who can edit this venue. */
function rest_meta_permission( $allowed, $key, $id, $user_id ): bool {
	return 'apolvema_venue' === get_post_type( $id ) && user_can( $user_id, 'edit_post', $id );
}

function register_venue_rest(): void {
	foreach ( array_merge( array_keys( fields() ), array( 'timezone' ) ) as $key ) {
		$schema = array( 'type' => 'string', 'maxLength' => 4096, 'context' => array( 'edit' ) );
		if ( 'timezone' === $key ) {
			$schema['enum'] = array_merge( array( '' ), \DateTimeZone::listIdentifiers() );
		}
		register_post_meta( 'apolvema_venue', '_apolvema_' . $key, array(
			'type' => 'string', 'single' => true,
			'show_in_rest' => array( 'schema' => $schema ),
			'auth_callback' => __NAMESPACE__ . '\\rest_meta_permission',
			'sanitize_callback' => static function ( $value ) use ( $key ) {
				return match ( $key ) {
					'email' => sanitize_email( $value ),
					'website', 'facebook', 'instagram', 'linkedin', 'tiktok' => esc_url_raw( $value, array( 'http', 'https' ) ),
					'address', 'facilities' => sanitize_textarea_field( $value ),
					'timezone' => in_array( $value, \DateTimeZone::listIdentifiers(), true ) ? $value : '',
					default => sanitize_text_field( $value ),
				};
			},
		) );
	}
	// Structured fields use an explicit projection, never expose the stored map key.
	$row = array( 'type' => 'object', 'required' => array( 'status' ), 'additionalProperties' => false,
		'properties' => array( 'status' => array( 'type' => 'string', 'enum' => array( 'open', 'closed', 'unknown' ) ) ) );
	foreach ( array( 'start', 'end', 'second_start', 'second_end' ) as $part ) {
		$row['properties'][ $part ] = array( 'type' => 'string', 'pattern' => '^(?:[01][0-9]|2[0-3]):[0-5][0-9]$' );
	}
	$days = array_keys( weekdays() );
	$schemas = array(
		'hours' => array( 'type' => 'object', 'required' => $days, 'additionalProperties' => false, 'properties' => array_fill_keys( $days, $row ) ),
		'exceptions' => array( 'type' => 'string', 'maxLength' => 20000 ),
		'map' => array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'provider', 'lat', 'lng', 'zoom' ), 'properties' => array(
			'provider' => array( 'type' => 'string', 'enum' => array( 'inherit', 'none', 'osm', 'google', 'leaflet' ) ),
			'lat' => array( 'type' => array( 'number', 'null' ), 'minimum' => -85, 'maximum' => 85 ),
			'lng' => array( 'type' => array( 'number', 'null' ), 'minimum' => -180, 'maximum' => 180 ),
			'zoom' => array( 'type' => array( 'integer', 'null' ), 'minimum' => 1, 'maximum' => 19 ),
		) ),
	);
	foreach ( $schemas as $name => $schema ) {
		$schema['context'] = array( 'edit' );
		register_rest_field( 'apolvema_venue', 'apolvema_' . $name, array(
			'schema' => $schema,
			'get_callback' => static function ( $object ) use ( $name ) {
				$id = (int) $object['id'];
				if ( ! current_user_can( 'edit_post', $id ) ) {
					return null;
				}
				$value = get_post_meta( $id, '_apolvema_' . $name, true );
				$value = is_array( $value ) ? $value : array();
				if ( 'map' === $name ) {
					return array( 'provider' => $value['provider'] ?? 'inherit', 'lat' => is_numeric( $value['lat'] ?? null ) ? (float) $value['lat'] : null, 'lng' => is_numeric( $value['lng'] ?? null ) ? (float) $value['lng'] : null, 'zoom' => isset( $value['zoom'] ) ? (int) $value['zoom'] : null );
				}
				if ( 'exceptions' === $name ) {
					$lines = array();
					foreach ( $value as $date => $hours ) { $lines[] = $date . ' ' . $hours; }
					return implode( "\n", $lines );
				}
				return normalize_hours( $value ) ?? array_fill_keys( array_keys( weekdays() ), array( 'status' => 'unknown' ) );
			},
			'update_callback' => static function ( $value, $post ) use ( $name ) {
				if ( 'apolvema_venue' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
					return new \WP_Error( 'apolvema_forbidden', __( 'Cannot edit venue.', 'apollo-venue-manager' ), array( 'status' => 403 ) );
				}
				$normalized = rest_normalize_venue_field( $name, $value );
				if ( is_wp_error( $normalized ) ) { return $normalized; }
				if ( 'map' === $name ) {
					$old = get_post_meta( $post->ID, '_apolvema_map', true );
					$normalized['key'] = is_array( $old ) ? ( $old['key'] ?? '' ) : '';
				}
				$key = '_apolvema_' . $name;
				if ( get_post_meta( $post->ID, $key, true ) === $normalized ) { return true; }
				return false !== update_post_meta( $post->ID, $key, wp_slash( $normalized ) ) ? true : new \WP_Error( 'apolvema_save_failed', __( 'Venue field could not be saved.', 'apollo-venue-manager' ), array( 'status' => 500 ) );
			},
		) );
	}
}
add_action( 'init', __NAMESPACE__ . '\\register_venue_rest', 20 );

function rest_normalize_venue_field( string $name, $value ) {
	$result = null;
	if ( 'hours' === $name && is_array( $value ) ) {
		$result = normalize_hours( $value );
	} elseif ( 'exceptions' === $name && is_string( $value ) ) {
		$result = parse_exceptions( $value );
	} elseif ( 'map' === $name && is_array( $value ) && array_key_exists( 'lat', $value ) && array_key_exists( 'lng', $value ) && array_key_exists( 'zoom', $value ) && in_array( $value['provider'] ?? '', array( 'inherit', 'none', 'osm', 'google', 'leaflet' ), true ) ) {
		$lat = $value['lat']; $lng = $value['lng']; $zoom = $value['zoom'];
		if ( ( ( null === $lat && null === $lng ) || ( is_numeric( $lat ) && is_numeric( $lng ) && abs( (float) $lat ) <= 85 && abs( (float) $lng ) <= 180 ) ) && ( null === $zoom || ( is_int( $zoom ) && $zoom >= 1 && $zoom <= 19 ) ) ) {
			$result = array( 'provider' => $value['provider'], 'lat' => null === $lat ? '' : (float) $lat, 'lng' => null === $lng ? '' : (float) $lng, 'zoom' => $zoom );
		}
	}
	return null === $result ? new \WP_Error( 'apolvema_invalid_field', __( 'Invalid venue field value.', 'apollo-venue-manager' ), array( 'status' => 400 ) ) : $result;
}

// Validate cross-field constraints before the core controller writes the post.
add_filter( 'rest_pre_insert_apolvema_venue', static function ( $prepared, $request ) {
	foreach ( array( 'hours', 'exceptions', 'map' ) as $name ) {
		if ( $request->has_param( 'apolvema_' . $name ) ) {
			$result = rest_normalize_venue_field( $name, $request['apolvema_' . $name] );
			if ( is_wp_error( $result ) ) { return $result; }
		}
	}
	return $prepared;
}, 10, 2 );
