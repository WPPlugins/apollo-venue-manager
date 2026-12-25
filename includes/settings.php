<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

function venue_settings(): array {
	$stored = get_option( 'apolvema_settings', array() );
	return wp_parse_args( is_array( $stored ) ? $stored : array(), array(
		'show_hours' => true, 'show_social_links' => true, 'map_scroll_zoom' => false, 'map_fullscreen' => false, 'show_website_link' => false, 'show_popup_venue_link' => true, 'provider' => 'osm', 'zoom' => 15, 'google_key' => '', 'geoapify_key' => '', 'country' => 'gb', 'loading' => 'click', 'facility_icons' => 'none', 'fontawesome_auto' => false, 'marker_image' => 0, 'marker_color' => '#437b42', 'marker_size' => 36, 'marker_style' => 'pin', 'map_height' => 400, 'map_radius' => 8, 'map_border' => 0, 'map_border_color' => '#dcdcde',
	) );
}

function sanitize_venue_settings( $input ): array {
	$old = venue_settings();
	if ( ! is_array( $input ) ) {
		return $old;
	}
	if ( in_array( $input['provider'] ?? '', array( 'osm', 'google', 'leaflet', 'none' ), true ) ) {
		$old['provider'] = $input['provider'];
	}
	if ( in_array( $input['loading'] ?? '', array( 'click', 'lazy', 'immediate' ), true ) ) {
		$old['loading'] = $input['loading'];
	}
	if ( in_array( $input['facility_icons'] ?? '', array( 'none', 'fa6' ), true ) ) {
		$old['facility_icons'] = $input['facility_icons'];
	}
	foreach (array('show_hours','show_social_links','map_scroll_zoom','map_fullscreen') as $flag) { $old[$flag] = !empty($input[$flag]); }
	$old['show_website_link'] = !empty($input['show_website_link']);
	$old['show_popup_venue_link'] = !empty($input['show_popup_venue_link']);
	$old['fontawesome_auto'] = ! empty( $input['fontawesome_auto'] );
	if (isset($input['marker_image']) && is_scalar($input['marker_image'])) { $old['marker_image'] = apolvema_marker_image_id($input['marker_image']); }
	if (in_array($input['marker_style'] ?? '',array('pin','food','pub','shop','hotel','office','event'),true)) { $old['marker_style'] = $input['marker_style']; }
	if (isset($input['marker_color']) && is_string($input['marker_color']) && sanitize_hex_color($input['marker_color'])) { $old['marker_color'] = sanitize_hex_color($input['marker_color']); }
	$size = filter_var($input['marker_size'] ?? '',FILTER_VALIDATE_INT,array('options'=>array('min_range'=>20,'max_range'=>64)));
	if (false !== $size) { $old['marker_size'] = $size; }
	foreach (array('map_height'=>array(180,900),'map_radius'=>array(0,48),'map_border'=>array(0,8)) as $field=>$range) {
		$value = filter_var($input[$field] ?? '',FILTER_VALIDATE_INT,array('options'=>array('min_range'=>$range[0],'max_range'=>$range[1])));
		if (false !== $value) { $old[$field] = $value; }
	}
	if (isset($input['map_border_color']) && is_string($input['map_border_color']) && sanitize_hex_color($input['map_border_color'])) { $old['map_border_color'] = sanitize_hex_color($input['map_border_color']); }
	$zoom = filter_var( $input['zoom'] ?? '', FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 19 ) ) );
	if ( false !== $zoom ) {
		$old['zoom'] = $zoom;
	}
	if ( isset( $input['country'] ) && is_string( $input['country'] ) && preg_match( '/^[a-zA-Z]{2}$/D', $input['country'] ) ) {
		$old['country'] = strtolower( $input['country'] );
	}
	foreach ( array( 'google_key', 'geoapify_key' ) as $key ) {
		if ( ! empty( $input['clear_' . $key] ) ) {
			$old[ $key ] = '';
		} elseif ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) && '' !== trim( $input[ $key ] ) ) {
			$old[ $key ] = sanitize_text_field( $input[ $key ] );
		}
	}
	return $old;
}

function register_venue_settings(): void {
	register_setting( 'apolvema_settings_group', 'apolvema_settings', array( 'type' => 'array', 'sanitize_callback' => __NAMESPACE__ . '\\sanitize_venue_settings', 'show_in_rest' => false ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\\register_venue_settings' );

function venue_settings_menu(): void {
	add_submenu_page( 'edit.php?post_type=apolvema_venue', __( 'Venue settings', 'apollo-venue-manager' ), __( 'Settings', 'apollo-venue-manager' ), 'manage_options', 'apolvema-settings', __NAMESPACE__ . '\\venue_settings_page' );
}
add_action( 'admin_menu', __NAMESPACE__ . '\\venue_settings_menu' );

function venue_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = venue_settings();
	echo '<div class="wrap avm-admin apollo-admin">'; admin_brand(); echo '<h1>' . esc_html__( 'Venue settings', 'apollo-venue-manager' ) . '</h1><form method="post" action="options.php">';
	settings_fields( 'apolvema_settings_group' );
	echo '<p>' . esc_html__( 'Configure shared map and lookup credentials. Existing venue-specific Google keys take precedence until explicitly migrated.', 'apollo-venue-manager' ) . '</p>';
	echo '<p><label for="apolvema_provider">' . esc_html__( 'Default map provider', 'apollo-venue-manager' ) . '</label> <select id="apolvema_provider" name="apolvema_settings[provider]">';
	foreach ( array( 'osm' => 'OpenStreetMap', 'leaflet' => 'Leaflet (Geoapify)', 'google' => 'Google Maps', 'none' => __( 'Disabled', 'apollo-venue-manager' ) ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $s['provider'], $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></p><p><label for="apolvema_zoom">' . esc_html__( 'Default zoom', 'apollo-venue-manager' ) . '</label> <input id="apolvema_zoom" name="apolvema_settings[zoom]" type="number" min="1" max="19" value="' . esc_attr( $s['zoom'] ) . '"></p>';
	echo '<h2>' . esc_html__('Map appearance','apollo-venue-manager') . '</h2>';
	foreach (array('map_height'=>array(__('Map height (px)','apollo-venue-manager'),180,900),'map_radius'=>array(__('Corner radius (px)','apollo-venue-manager'),0,48),'map_border'=>array(__('Border width (px)','apollo-venue-manager'),0,8)) as $field=>$config) {
		echo '<p><label for="apolvema_' . esc_attr($field) . '">' . esc_html($config[0]) . '</label> <input type="number" id="apolvema_' . esc_attr($field) . '" name="apolvema_settings[' . esc_attr($field) . ']" min="' . esc_attr($config[1]) . '" max="' . esc_attr($config[2]) . '" value="' . esc_attr($s[$field]) . '"></p>';
	}
	echo '<p><label for="apolvema_map_border_color">' . esc_html__('Border colour','apollo-venue-manager') . '</label> <input type="color" id="apolvema_map_border_color" name="apolvema_settings[map_border_color]" value="' . esc_attr($s['map_border_color']) . '"></p>';
	echo '<h2>' . esc_html__('Map marker','apollo-venue-manager') . '</h2><p>' . esc_html__('Marker settings apply to Leaflet and the illustrative preview. Embedded Google and OpenStreetMap maps retain their provider markers.','apollo-venue-manager') . '</p><p><label for="apolvema_marker_style">' . esc_html__('Marker style','apollo-venue-manager') . '</label> <select id="apolvema_marker_style" name="apolvema_settings[marker_style]">';
	foreach (array('pin'=>__('Standard','apollo-venue-manager'),'food'=>__('Restaurant','apollo-venue-manager'),'pub'=>__('Pub','apollo-venue-manager'),'shop'=>__('Shop','apollo-venue-manager'),'hotel'=>__('Hotel','apollo-venue-manager'),'office'=>__('Office','apollo-venue-manager'),'event'=>__('Event','apollo-venue-manager')) as $value=>$label) {
		echo '<option value="' . esc_attr($value) . '"' . selected($s['marker_style'],$value,false) . '>' . esc_html($label) . '</option>';
	}
	echo '</select></p><p><label for="apolvema_marker_color">' . esc_html__('Marker colour','apollo-venue-manager') . '</label> <input type="color" id="apolvema_marker_color" name="apolvema_settings[marker_color]" value="' . esc_attr($s['marker_color']) . '"></p><p><label for="apolvema_marker_size">' . esc_html__('Marker size (px)','apollo-venue-manager') . '</label> <input type="number" min="20" max="64" id="apolvema_marker_size" name="apolvema_settings[marker_size]" value="' . esc_attr($s['marker_size']) . '"></p>';
	echo '<p><label for="apolvema_country">' . esc_html__( 'Default country (two-letter code)', 'apollo-venue-manager' ) . '</label> <input id="apolvema_country" name="apolvema_settings[country]" maxlength="2" value="' . esc_attr( $s['country'] ) . '"></p>';
	foreach (array('show_hours'=>__('Show opening hours','apollo-venue-manager'),'show_social_links'=>__('Show social media links','apollo-venue-manager'),'map_scroll_zoom'=>__('Enable map scroll-wheel zoom','apollo-venue-manager'),'map_fullscreen'=>__('Enable fullscreen map control','apollo-venue-manager')) as $flag=>$label) {
		echo '<p><label><input type="checkbox" name="apolvema_settings[' . esc_attr($flag) . ']" value="1"' . checked(!empty($s[$flag]),true,false) . '> ' . esc_html($label) . '</label></p>';
	}
	if ('leaflet' === $s['provider'] && empty($s['geoapify_key'])) { echo '<p class="notice notice-warning">' . esc_html__('Leaflet requires a Geoapify API key. Until configured, only directions are available.','apollo-venue-manager') . '</p>'; }
	echo '<p><label><input type="checkbox" name="apolvema_settings[show_website_link]" value="1"' . checked(!empty($s['show_website_link']),true,false) . '> ' . esc_html__('Show venue website link','apollo-venue-manager') . '</label></p>';
	echo '<p><label><input type="checkbox" name="apolvema_settings[show_popup_venue_link]" value="1"' . checked(!empty($s['show_popup_venue_link']),true,false) . '> ' . esc_html__('Show venue page link in map popup (hidden on the venue page)','apollo-venue-manager') . '</label></p>';
	echo '<p><label for="apolvema_loading">' . esc_html__( 'Map loading', 'apollo-venue-manager' ) . '</label> <select id="apolvema_loading" name="apolvema_settings[loading]">';
	foreach ( array( 'click' => __( 'Click to load', 'apollo-venue-manager' ), 'lazy' => __( 'Lazy after consent', 'apollo-venue-manager' ), 'immediate' => __( 'Immediate after consent', 'apollo-venue-manager' ) ) as $mode => $label ) {
		echo '<option value="' . esc_attr( $mode ) . '"' . selected( $s['loading'], $mode, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></p><p>' . esc_html__( 'Automatic loading requires a compatible consent integration; otherwise visitors activate the map manually.', 'apollo-venue-manager' ) . '</p>';
	echo '<p><label for="apolvema_facility_icons">' . esc_html__( 'Facilities and accessibility icons', 'apollo-venue-manager' ) . '</label> <select id="apolvema_facility_icons" name="apolvema_settings[facility_icons]">';
	foreach ( array( 'none'=>__( 'Text only', 'apollo-venue-manager' ), 'fa6'=>__( 'Font Awesome 6 Free (already loaded by site)', 'apollo-venue-manager' ) ) as $mode=>$label ) {
		echo '<option value="' . esc_attr($mode) . '"' . selected($s['facility_icons'],$mode,false) . '>' . esc_html($label) . '</option>';
	}
	echo '</select></p><p>' . esc_html__( 'Optional decorative icons use the Font Awesome 6 stylesheet already supplied by your theme or another plugin. Facility text remains visible.', 'apollo-venue-manager' ) . '</p>';
	echo '<p><label><input type="checkbox" name="apolvema_settings[fontawesome_auto]" value="1"' . checked(!empty($s['fontawesome_auto']),true,false) . '> ' . esc_html__('Automatically supply missing Font Awesome facility icons','apollo-venue-manager') . '</label></p><p>' . esc_html__('When icons are enabled, reuse compatible Font Awesome glyphs where available; otherwise use bundled local SVG icons. No CDN requests.','apollo-venue-manager') . '</p>';
	apolvema_marker_image_field('apolvema_settings[marker_image]', (int)$s['marker_image'], false);
	foreach ( array( 'google_key' => 'Google Maps API key', 'geoapify_key' => 'Geoapify API key' ) as $key => $label ) {
		echo '<p><label for="apolvema_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br><input type="password" autocomplete="new-password" class="regular-text" id="apolvema_' . esc_attr( $key ) . '" name="apolvema_settings[' . esc_attr( $key ) . ']" value=""> ';
		echo esc_html( empty( $s[ $key ] ) ? __( 'Not configured', 'apollo-venue-manager' ) : __( 'Configured; leave blank to retain', 'apollo-venue-manager' ) );
		echo ' <label><input type="checkbox" name="apolvema_settings[clear_' . esc_attr( $key ) . ']" value="1"> ' . esc_html__( 'Remove saved key', 'apollo-venue-manager' ) . '</label></p>';
	}
	submit_button();
	echo '</form>';
	geoapify_test_panel();
	google_embed_test_panel();
	legacy_key_panel();
	echo '</div>';
}

function legacy_key_panel(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
	$page = isset( $_GET['apolvema_page'] ) && is_string( $_GET['apolvema_page'] ) ? max( 1, absint( $_GET['apolvema_page'] ) ) : 1;
	$ids = get_posts( array( 'post_type' => 'apolvema_venue', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'fields' => 'ids', 'posts_per_page' => 100, 'orderby' => 'ID', 'order' => 'ASC', 'paged' => $page ) );
	echo '<h2>' . esc_html__( 'Legacy Google keys', 'apollo-venue-manager' ) . '</h2><p>' . esc_html__( 'Review venues individually. Migration removes the old key and uses the saved global Google key. Different keys are never replaced automatically.', 'apollo-venue-manager' ) . '</p>';
	foreach ( $ids as $id ) {
		$m = get_post_meta( $id, '_apolvema_map', true );
		if ( ! is_array( $m ) || empty( $m['key'] ) || ! current_user_can( 'edit_post', $id ) ) {
			continue;
		}
		$global = venue_settings()['google_key'];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>' . esc_html( get_the_title( $id ) ) . ' — ';
		echo esc_html( empty( $global ) ? __( 'Configure a global key first', 'apollo-venue-manager' ) : ( $global === $m['key'] ? __( 'Matches global key', 'apollo-venue-manager' ) : __( 'Different key: replacement requires confirmation', 'apollo-venue-manager' ) ) );
		if ( ! empty( $global ) ) {
			wp_nonce_field( 'apolvema_migrate_key_' . $id );
			echo '<input type="hidden" name="action" value="apolvema_migrate_key"><input type="hidden" name="venue_id" value="' . esc_attr( $id ) . '"><label> <input type="checkbox" name="confirm" value="1" required> ' . esc_html__( 'Use global key instead', 'apollo-venue-manager' ) . '</label> ';
			submit_button( __( 'Migrate key', 'apollo-venue-manager' ), 'secondary', 'submit', false );
		}
		echo '</p></form>';
	}
	$url = admin_url( 'edit.php?post_type=apolvema_venue&page=apolvema-settings' );
	if ( $page > 1 ) {
		echo '<a href="' . esc_url( add_query_arg( 'apolvema_page', $page - 1, $url ) ) . '">' . esc_html__( 'Previous venues', 'apollo-venue-manager' ) . '</a> ';
	}
	if ( count( $ids ) === 100 ) {
		echo '<a href="' . esc_url( add_query_arg( 'apolvema_page', $page + 1, $url ) ) . '">' . esc_html__( 'Next venues', 'apollo-venue-manager' ) . '</a>';
	}
}

function migrate_legacy_key(): void {
	$id = isset( $_POST['venue_id'] ) && is_string( $_POST['venue_id'] ) ? absint( wp_unslash( $_POST['venue_id'] ) ) : 0;
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $id ) || 'apolvema_venue' !== get_post_type( $id ) ) {
		wp_die( esc_html__( 'Not authorised.', 'apollo-venue-manager' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'apolvema_migrate_key_' . $id );
	$m = get_post_meta( $id, '_apolvema_map', true );
	if ( isset( $_POST['confirm'] ) && '1' === $_POST['confirm'] && ! empty( venue_settings()['google_key'] ) && is_array( $m ) && ! empty( $m['key'] ) ) {
		$old = $m;
		unset( $m['key'] );
		update_post_meta( $id, '_apolvema_map', $m, $old );
	}
	wp_safe_redirect( admin_url( 'edit.php?post_type=apolvema_venue&page=apolvema-settings' ) );
	exit;
}
add_action( 'admin_post_apolvema_migrate_key', __NAMESPACE__ . '\\migrate_legacy_key' );

function geoapify_test_panel(): void {
	echo '<h2>' . esc_html__( 'Geoapify connection', 'apollo-venue-manager' ) . '</h2>';
	$messages = array(
		'ok' => __( 'Geoapify responded successfully.', 'apollo-venue-manager' ),
		'auth' => __( 'Geoapify rejected the saved credentials.', 'apollo-venue-manager' ),
		'quota' => __( 'Geoapify request limit reached.', 'apollo-venue-manager' ),
		'error' => __( 'Geoapify connection failed or returned an unexpected response.', 'apollo-venue-manager' ),
		'cooldown' => __( 'Wait ten seconds before testing again.', 'apollo-venue-manager' ),
		'missing' => __( 'Save a Geoapify key first.', 'apollo-venue-manager' ),
	);
	$s = venue_settings();
	$last = get_option('apolvema_geoapify_test',array());
	if ( !empty($s['geoapify_key']) && is_array($last) && isset($last['fingerprint'],$last['result'],$last['time']) && hash_equals($last['fingerprint'],hash_hmac('sha256',$s['geoapify_key'],wp_salt('auth'))) && isset($messages[$last['result']]) ) {
		echo '<p role="status"><strong>' . esc_html($messages[$last['result']]) . '</strong> — ' . esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'),(int)$last['time'])) . '</p>';
	} else { echo '<p>' . esc_html(empty($s['geoapify_key']) ? __('Not configured','apollo-venue-manager') : __('Saved key — not yet tested','apollo-venue-manager')) . '</p>'; }
	$result = get_transient( 'apolvema_test_result_' . get_current_user_id() );
	if ( is_string( $result ) && isset( $messages[ $result ] ) ) {
		delete_transient( 'apolvema_test_result_' . get_current_user_id() );
		echo '<p role="status">' . esc_html( $messages[ $result ] ) . '</p>';
	}
	echo '<p>' . esc_html__( 'Save your settings first. Testing sends a sample address query to Geoapify and may consume one API credit.', 'apollo-venue-manager' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="apolvema_test_geoapify">';
	wp_nonce_field( 'apolvema_test_geoapify' );
	submit_button( __( 'Test saved Geoapify key', 'apollo-venue-manager' ), 'secondary', 'submit', false );
	echo '</form>';
}

function test_geoapify_connection(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not authorised.', 'apollo-venue-manager' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'apolvema_test_geoapify' );
	$s = venue_settings();
	$result = 'missing';
	if ( ! empty( $s['geoapify_key'] ) ) {
		$rate = 'apolvema_test_rate_' . get_current_user_id();
		if ( get_transient( $rate ) ) {
			$result = 'cooldown';
		} else {
			set_transient( $rate, 1, 10 );
			$url = add_query_arg( array( 'text' => 'London', 'format' => 'json', 'limit' => 1, 'filter' => 'countrycode:gb', 'bias' => 'countrycode:none', 'apiKey' => $s['geoapify_key'] ), 'https://api.geoapify.com/v1/geocode/autocomplete' );
			$response = wp_safe_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 65536 ) );
			$result = 'error';
			if ( ! is_wp_error( $response ) ) {
				$code = wp_remote_retrieve_response_code( $response );
				$data = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( 200 === $code && isset( $data['results'] ) && is_array( $data['results'] ) ) {
					$result = 'ok';
				} elseif ( in_array( $code, array( 401, 403 ), true ) ) {
					$result = 'auth';
				} elseif ( 429 === $code ) {
					$result = 'quota';
				}
			}
		}
	}
	if ( !in_array($result,array('missing','cooldown'),true) ) {
		update_option('apolvema_geoapify_test',array('fingerprint'=>hash_hmac('sha256',$s['geoapify_key'],wp_salt('auth')),'result'=>$result,'time'=>time()),false);
	}
	set_transient( 'apolvema_test_result_' . get_current_user_id(), $result, 60 );
	wp_safe_redirect( admin_url( 'edit.php?post_type=apolvema_venue&page=apolvema-settings' ) );
	exit;
}
add_action( 'admin_post_apolvema_test_geoapify', __NAMESPACE__ . '\\test_geoapify_connection' );

function google_embed_test_panel(): void {
	$key = venue_settings()['google_key'];
	echo '<h2>' . esc_html__('Google Maps Embed connection','apollo-venue-manager') . '</h2>';
	if (empty($key)) { echo '<p>' . esc_html__('Not configured','apollo-venue-manager') . '</p>'; return; }
	echo '<p>' . esc_html__('Saved key — browser verification required. Google Maps Embed uses website referrer restrictions; a server-side request cannot reliably verify it. Open the sample map and check that it displays without an error.','apollo-venue-manager') . '</p>';
	$url = add_query_arg(array('key'=>$key,'q'=>'London, UK'),'https://www.google.com/maps/embed/v1/place');
	echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url($url) . '">' . esc_html__('Open sample Google map','apollo-venue-manager') . '</a></p><p>' . esc_html__('A direct test may fail with a restricted key; verify the embedded map on your own frontend as well.','apollo-venue-manager') . '</p>';
}
