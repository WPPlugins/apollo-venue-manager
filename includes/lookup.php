<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

function venue_lookup(): void {
	$id = isset( $_POST['venue_id'] ) && is_string( $_POST['venue_id'] ) ? absint( wp_unslash( $_POST['venue_id'] ) ) : 0;
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $id ) || 'apolvema_venue' !== get_post_type( $id ) ) {
		wp_send_json_error( array(), 403 );
	}
	check_ajax_referer( 'apolvema_lookup_' . $id, 'nonce' );
	$s = venue_settings();
	$q = isset( $_POST['query'] ) && is_string( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
	if ( empty( $s['geoapify_key'] ) || strlen( $q ) < 3 || strlen( $q ) > 200 ) {
		wp_send_json_error( array(), 400 );
	}
	$rate = 'apolvema_lookup_' . get_current_user_id();
	if ( get_transient( $rate ) ) {
		wp_send_json_error( array( 'code' => 'cooldown' ), 429 );
	}
	set_transient( $rate, 1, 1 );
	$url = add_query_arg( array( 'text' => $q, 'format' => 'json', 'limit' => 5, 'filter' => 'countrycode:' . $s['country'], 'bias' => 'countrycode:none', 'apiKey' => $s['geoapify_key'] ), 'https://api.geoapify.com/v1/geocode/autocomplete' );
	$response = wp_safe_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 131072 ) );
	if ( is_wp_error( $response ) ) {
		wp_send_json_error( array( 'code' => 'connection' ), 502 );
	}
	$http = wp_remote_retrieve_response_code( $response );
	if ( 200 !== $http ) {
		$code = match ( $http ) {
			401, 403 => 'auth',
			429 => 'quota',
			400 => 'request',
			default => 'connection',
		};
		wp_send_json_error( array( 'code' => $code ), 502 );
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	$results = array();
	foreach ( (array) ( $data['results'] ?? array() ) as $item ) {
		if ( ! is_array( $item ) || ! isset( $item['formatted'], $item['lat'], $item['lon'] ) || ! is_string( $item['formatted'] ) || ! is_numeric( $item['lat'] ) || ! is_numeric( $item['lon'] ) || abs( (float) $item['lat'] ) > 85 || abs( (float) $item['lon'] ) > 180 ) {
			continue;
		}
		$results[] = array( 'address' => sanitize_text_field( $item['formatted'] ), 'lat' => (float) $item['lat'], 'lng' => (float) $item['lon'] );
	}
	wp_send_json_success( array_slice( $results, 0, 5 ) );
}
add_action( 'wp_ajax_apolvema_lookup', __NAMESPACE__ . '\\venue_lookup' );

function lookup_controls( \WP_Post $post ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( empty( venue_settings()['geoapify_key'] ) ) {
		echo '<p>' . esc_html__( 'Address lookup requires a Geoapify API key in Venues → Settings. Manual address entry is available.', 'apollo-venue-manager' ) . '</p>';
		return;
	}
	wp_enqueue_script( 'apolvema-lookup', plugins_url( 'assets/lookup.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '1.0.1', true );
	wp_localize_script( 'apolvema-lookup', 'apolvemaLookup', array(
		'url' => admin_url( 'admin-ajax.php' ), 'id' => (string) $post->ID, 'nonce' => wp_create_nonce( 'apolvema_lookup_' . $post->ID ),
		'searching' => __( 'Searching…', 'apollo-venue-manager' ),
		'choose' => __( 'Select a result to replace the address and coordinates.', 'apollo-venue-manager' ),
		'empty' => __( 'No matches. Enter details manually.', 'apollo-venue-manager' ),
		'selected' => __( 'Address and coordinates populated. Review before saving.', 'apollo-venue-manager' ),
		'errors' => array(
			'auth' => __( 'Geoapify rejected the API key. Check Venues → Settings.', 'apollo-venue-manager' ),
			'quota' => __( 'Geoapify rate or usage limit reached.', 'apollo-venue-manager' ),
			'cooldown' => __( 'Please wait a moment and search again.', 'apollo-venue-manager' ),
			'request' => __( 'Geoapify rejected the search request.', 'apollo-venue-manager' ),
			'connection' => __( 'Could not connect to Geoapify.', 'apollo-venue-manager' ),
		),
		'error' => __( 'Lookup unavailable. Try again or enter details manually.', 'apollo-venue-manager' ),
	) );
	echo '<p><label for="apolvema_lookup_query">' . esc_html__( 'Find venue or address', 'apollo-venue-manager' ) . '</label><br><input class="widefat" type="search" id="apolvema_lookup_query" maxlength="200" autocomplete="off"></p>';
	echo '<p>' . esc_html__( 'Typing three or more characters sends your search to Geoapify. You can enter details manually instead.', 'apollo-venue-manager' ) . '</p><p id="apolvema_lookup_status" role="status" aria-live="polite"></p><ul id="apolvema_lookup_results"></ul>';
}
