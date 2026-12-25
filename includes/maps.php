<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

function map_box(): void {
	add_meta_box( 'apolvema_map', __( 'Location map', 'apollo-venue-manager' ), __NAMESPACE__ . '\\map_editor', 'apolvema_venue' );
}
add_action( 'add_meta_boxes_apolvema_venue', __NAMESPACE__ . '\\map_box' );

function map_editor( \WP_Post $post ): void {
	wp_nonce_field( 'apolvema_map_save', 'apolvema_map_nonce' );
	$m = get_post_meta( $post->ID, '_apolvema_map', true );
	$m = is_array( $m ) ? $m : array();
	echo '<p>' . esc_html__( 'Maps load according to the global loading setting and consent integration. The external provider then receives connection information. Configure additional consent controls where required.', 'apollo-venue-manager' ) . '</p>';
	echo '<label>' . esc_html__( 'Provider', 'apollo-venue-manager' ) . ' <select name="apolvema_map[provider]">';
	foreach ( array( 'inherit' => __( 'Use global setting', 'apollo-venue-manager' ), 'none' => __( 'Disabled', 'apollo-venue-manager' ), 'osm' => 'OpenStreetMap', 'leaflet' => 'Leaflet (Geoapify)', 'google' => 'Google Maps' ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $m['provider'] ?? 'inherit', $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label>';
	foreach ( array( 'lat' => __( 'Latitude', 'apollo-venue-manager' ), 'lng' => __( 'Longitude', 'apollo-venue-manager' ) ) as $key => $label ) {
		echo '<p><label for="apolvema_map_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br><input class="widefat" type="text" id="apolvema_map_' . esc_attr( $key ) . '" name="apolvema_map[' . esc_attr( $key ) . ']" value="' . esc_attr( $m[ $key ] ?? '' ) . '"></p>';
	}
	echo '<p><label for="apolvema_map_zoom">' . esc_html__( 'Map zoom (1–19; blank inherits)', 'apollo-venue-manager' ) . '</label><br><input type="number" min="1" max="19" step="1" id="apolvema_map_zoom" name="apolvema_map[zoom]" value="' . esc_attr( $m['zoom'] ?? '' ) . '"></p>';
	$marker = get_post_meta($post->ID,'_apolvema_marker',true);
	$marker = is_array($marker) ? $marker : array();
	echo '<h4>' . esc_html__('Marker override','apollo-venue-manager') . '</h4><p><label>' . esc_html__('Style','apollo-venue-manager') . ' <select name="apolvema_marker[style]">';
	foreach (array(''=>__('Use global setting','apollo-venue-manager'),'pin'=>__('Standard','apollo-venue-manager'),'food'=>__('Restaurant','apollo-venue-manager'),'pub'=>__('Pub','apollo-venue-manager'),'shop'=>__('Shop','apollo-venue-manager'),'hotel'=>__('Hotel','apollo-venue-manager'),'office'=>__('Office','apollo-venue-manager'),'event'=>__('Event','apollo-venue-manager')) as $value=>$label) {
		echo '<option value="' . esc_attr($value) . '"' . selected($marker['style'] ?? '',$value,false) . '>' . esc_html($label) . '</option>';
	}
	echo '</select></label></p><p><label>' . esc_html__('Colour (hex; blank inherits)','apollo-venue-manager') . ' <input type="text" name="apolvema_marker[color]" maxlength="7" value="' . esc_attr($marker['color'] ?? '') . '"></label></p><p><label>' . esc_html__('Size (px; blank inherits)','apollo-venue-manager') . ' <input type="number" min="20" max="64" name="apolvema_marker[size]" value="' . esc_attr($marker['size'] ?? '') . '"></label></p>';
	apolvema_marker_image_field('apolvema_marker[image]', (int)($marker['image'] ?? -1), true);
	echo '<p>' . esc_html__( 'Configure API keys under Venues → Settings. Enter coordinates manually, or copy them from a map. Existing venue-specific keys are retained until migration.', 'apollo-venue-manager' ) . '</p>';
}

function save_map( int $id ): void {
	if ( wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) || ! isset( $_POST['apolvema_map_nonce'] ) || ! is_string( $_POST['apolvema_map_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['apolvema_map_nonce'] ) ), 'apolvema_map_save' ) ) {
		return;
	}
	if ( ! isset( $_POST['apolvema_map'] ) || ! is_array( $_POST['apolvema_map'] ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Provider, coordinates and zoom are strictly validated before storage.
	$m = wp_unslash( $_POST['apolvema_map'] );
	$provider = $m['provider'] ?? 'inherit';
	$invalid = static function () use ( $id ): void { set_venue_validation_notice( $id, 'map' ); };
	if ( ! in_array( $provider, array( 'inherit', 'none', 'osm', 'google', 'leaflet' ), true ) ) {
		$invalid();
		return;
	}
	$previous = get_post_meta( $id, '_apolvema_map', true );
	$previous = is_array( $previous ) ? $previous : array();
	$lat = $m['lat'] ?? '';
	$lng = $m['lng'] ?? '';
	if ( '' === $lat && '' === $lng ) {
		$lat = $lng = null;
	} elseif ( ! is_string( $lat ) || ! is_string( $lng ) || ! is_numeric( $lat ) || ! is_numeric( $lng ) || abs( (float) $lat ) > 85 || abs( (float) $lng ) > 180 ) {
		$invalid();
		return;
	}
	$zoom = ( ! isset( $m['zoom'] ) || '' === $m['zoom'] ) ? null : filter_var( $m['zoom'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => 19 ) ) );
	if ( false === $zoom ) {
		$invalid();
		return;
	}
	$key = $previous['key'] ?? '';
	if (isset($_POST['apolvema_marker']) && is_array($_POST['apolvema_marker'])) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Marker style, colour, size and attachment are validated before storage.
		$marker = wp_unslash($_POST['apolvema_marker']);
		$style = $marker['style'] ?? '';
		$color = $marker['color'] ?? '';
		$size = $marker['size'] ?? '';
		if (in_array($style,array('','pin','food','pub','shop','hotel','office','event'),true) && is_string($color) && ('' === $color || sanitize_hex_color($color)) && ('' === $size || false !== filter_var($size,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>20,'max_range'=>64))))) {
			update_post_meta($id,'_apolvema_marker',array('style'=>$style,'color'=>$color,'size'=>$size,'image'=>isset($marker['image']) && is_scalar($marker['image']) && '-1' === (string)$marker['image'] ? -1 : apolvema_marker_image_id($marker['image'] ?? 0)));
		}
	}
	update_post_meta( $id, '_apolvema_map', array( 'provider' => $provider, 'lat' => null === $lat ? '' : (float) $lat, 'lng' => null === $lng ? '' : (float) $lng, 'key' => $key, 'zoom' => $zoom ) );
}
add_action( 'save_post_apolvema_venue', __NAMESPACE__ . '\\save_map' );

function render_map( int $id ): string {
	$m = get_post_meta( $id, '_apolvema_map', true );
	if ( ! is_array( $m ) || ! isset( $m['lat'], $m['lng'], $m['provider'] ) ) {
		return '';
	}
	if ( ! is_numeric( $m['lat'] ) || ! is_numeric( $m['lng'] ) || abs( (float) $m['lat'] ) > 85 || abs( (float) $m['lng'] ) > 180 ) {
		return '';
	}
	$settings = venue_settings();
	$m['provider'] = 'inherit' === $m['provider'] ? $settings['provider'] : $m['provider'];
	$m['key'] = ! empty( $m['key'] ) ? $m['key'] : $settings['google_key'];
	$lat = (float) $m['lat'];
	$lng = (float) $m['lng'];
	$zoom = max( 1, min( 19, (int) ( $m['zoom'] ?? $settings['zoom'] ) ) );
	$point = $lat . ',' . $lng;
	$src = '';
	if ( 'leaflet' === $m['provider'] ) {
		$link = 'https://www.openstreetmap.org/directions?' . http_build_query( array( 'route' => ';' . $point ) );
	} elseif ( 'osm' === $m['provider'] ) {
		$span = 360 * 600 / ( 256 * pow( 2, $zoom ) ) / 2;
		$vertical = $span * 350 / 600 * cos( deg2rad( $lat ) );
		$bbox = implode( ',', array( max( -180, $lng - $span ), max( -85.0511, $lat - $vertical ), min( 180, $lng + $span ), min( 85.0511, $lat + $vertical ) ) );
		$src = 'https://www.openstreetmap.org/export/embed.html?' . http_build_query( array( 'bbox' => $bbox, 'layer' => 'mapnik', 'marker' => $point ) );
		$link = 'https://www.openstreetmap.org/directions?' . http_build_query( array( 'route' => ';' . $point ) );
	} elseif ( 'google' === $m['provider'] ) {
		$link = 'https://www.google.com/maps/dir/?' . http_build_query( array( 'api' => 1, 'destination' => $point ) );
		if ( ! empty( $m['key'] ) ) {
			$src = 'https://www.google.com/maps/embed/v1/place?' . http_build_query( array( 'key' => $m['key'], 'q' => $point, 'zoom' => $zoom ) );
		}
	} else {
		return '';
	}
	$style = '--avm-map-height:' . max(180,min(900,(int)$settings['map_height'])) . 'px;--avm-map-radius:' . max(0,min(48,(int)$settings['map_radius'])) . 'px;--avm-map-border-width:' . max(0,min(8,(int)$settings['map_border'])) . 'px;--avm-map-border-color:' . (sanitize_hex_color($settings['map_border_color']) ?: '#dcdcde');
	$html = '<div class="avm-map" style="' . esc_attr($style) . '">';
	if ( apply_filters( 'apollo_venue_manager_preview_map_image', false, $id ) ) {
		$html .= '<div class="avm-preview-map-surface"><img class="avm-preview-map-image" src="' . esc_url(plugins_url('assets/preview-map.svg',dirname(__DIR__) . '/apollo-venue-manager.php')) . '" alt="' . esc_attr__('Illustrative map — preview only','apollo-venue-manager') . '">';
		$html .= preview_marker(venue_marker_settings($id,$settings)) . '</div>';
		return $html . '<p class="avm-map-links">' . esc_html__('Get directions (preview)','apollo-venue-manager') . '</p></div>';
	}
	if ( 'leaflet' === $m['provider'] && ! empty( $settings['geoapify_key'] ) && apply_filters( 'apollo_venue_manager_allow_map_embed', true, $id, 'leaflet' ) ) {
		$base = plugins_url( 'assets/', dirname( __DIR__ ) . '/apollo-venue-manager.php' );
		wp_enqueue_style( 'apolvema-leaflet', $base . 'vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_enqueue_script( 'apolvema-leaflet', $base . 'vendor/leaflet/leaflet.js', array(), '1.9.4', true );
		wp_enqueue_script( 'apolvema-map', $base . 'map.js', array( 'apolvema-leaflet' ), '0.8.8', true );
		$marker = venue_marker_settings( $id, $settings );
		$config = array( 'lat' => $lat, 'lng' => $lng, 'zoom' => $zoom, 'key' => $settings['geoapify_key'], 'marker' => preview_marker( $marker ), 'size' => max(20,min(64,(int)$marker['marker_size'])), 'title' => wp_strip_all_tags(get_the_title($id)), 'address' => sanitize_textarea_field(get_post_meta($id,'_apolvema_address',true)), 'url' => !empty($settings['show_popup_venue_link']) && (int)get_queried_object_id() !== $id ? esc_url_raw(get_permalink($id)) : '', 'linkLabel' => __('View venue','apollo-venue-manager'), 'directions' => esc_url_raw($link), 'directionsLabel' => __('Get directions','apollo-venue-manager'), 'scrollZoom' => !empty($settings['map_scroll_zoom']), 'fullscreen' => !empty($settings['map_fullscreen']), 'fullscreenLabel' => __('Toggle fullscreen map','apollo-venue-manager'), 'failureLabel' => __('Map unavailable. Use the directions link below.','apollo-venue-manager') );
		$html .= '<p class="avm-map-notice">' . esc_html__( 'Loading this map shares connection information with the map provider.', 'apollo-venue-manager' ) . '</p><button type="button" class="avm-load-map" data-provider="leaflet" data-mode="' . esc_attr($settings['loading']) . '" data-config="' . esc_attr(wp_json_encode($config)) . '">' . esc_html__('Load map','apollo-venue-manager') . '</button>';
	} elseif ( '' !== $src && apply_filters( 'apollo_venue_manager_allow_map_embed', true, $id, $m['provider'] ) ) {
		wp_enqueue_script( 'apolvema-map', plugins_url( 'assets/map.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '0.8.8', true );
		$html .= '<p class="avm-map-notice">' . esc_html__( 'Loading this map shares connection information with the map provider.', 'apollo-venue-manager' ) . '</p><button type="button" class="avm-load-map" data-provider="' . esc_attr( $m['provider'] ) . '" data-mode="' . esc_attr( $settings['loading'] ) . '" data-src="' . esc_url( $src ) . '" data-title="' . esc_attr__( 'Venue location map', 'apollo-venue-manager' ) . '">' . esc_html__( 'Load map', 'apollo-venue-manager' ) . '</button>';
	}
	$html .= '<p class="avm-map-links"><a href="' . esc_url( $link ) . '">' . esc_html__( 'Get directions', 'apollo-venue-manager' ) . '</a>';
	if ( 'osm' === $m['provider'] ) {
		$html .= ' · <a href="https://www.openstreetmap.org/copyright">' . esc_html__( '© OpenStreetMap contributors', 'apollo-venue-manager' ) . '</a>';
	}
	return $html . '</p></div>';
}

function map_shortcode( $atts = array() ): string {
	$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, 'apollo_venue_map' );
	$id = absint( $atts['id'] );
	$post = $id ? get_post( $id ) : null;
	return $post && 'apolvema_venue' === $post->post_type && 'publish' === $post->post_status && empty( $post->post_password ) ? render_map( $id ) : '';
}
add_shortcode( 'apollo_venue_map', __NAMESPACE__ . '\\map_shortcode' );

function map_notice(): void {
	if ( take_venue_validation_notice( 'map' ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Map settings were not saved. Check the provider, latitude (−85 to 85), longitude (−180 to 180) and zoom (1–19). Previous settings have been retained.', 'apollo-venue-manager' ) . '</p></div>';
	}
}
add_action( 'admin_notices', __NAMESPACE__ . '\\map_notice' );

function preview_marker(array $settings): string {
	$paths = array(
		'pin'=>'<circle cx="12" cy="12" r="4" fill="currentColor"/>',
		'food'=>'<path d="M5 3v7m3-7v7m3-7v7M5 7h6m-3 3v11M18 3v18m0-18c-4 3-4 8 0 9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
		'pub'=>'<path d="M5 5h12v15H5zM17 8h3v8h-3M8 9v7m4-7v7" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>',
		'shop'=>'<path d="M4 8h16l-1 13H5zM8 8V6a4 4 0 0 1 8 0v2" fill="none" stroke="currentColor" stroke-width="2"/>',
		'hotel'=>'<path d="M3 5v16m18-9v9M3 17h18v-5H3m4-5h5v5H7z" fill="none" stroke="currentColor" stroke-width="2"/>',
		'office'=>'<path d="M5 3h14v18H5zM9 7h1m4 0h1M9 11h1m4 0h1M9 15h1m4 0h1" fill="none" stroke="currentColor" stroke-width="2"/>',
		'event'=>'<path d="M4 6h16v15H4zM8 3v6m8-6v6M4 11h16" fill="none" stroke="currentColor" stroke-width="2"/>',
	);
	$path = $paths[$settings['marker_style']] ?? $paths['pin'];
	$size = max(20,min(64,(int)$settings['marker_size']));
	$color = sanitize_hex_color($settings['marker_color']) ?: '#437b42';
	$image = wp_get_attachment_image_url(apolvema_marker_image_id($settings['marker_image'] ?? 0), 'thumbnail');
	if ($image) { return '<img alt="" aria-hidden="true" src="' . esc_url($image) . '" style="position:absolute;left:50%;top:50%;transform:translate(-50%,-100%);width:' . esc_attr($size) . 'px;height:' . esc_attr($size) . 'px;object-fit:contain">'; }
	return '<span class="avm-preview-marker" aria-hidden="true" style="position:absolute;left:50%;top:50%;transform:translate(-50%,-100%);width:' . esc_attr($size) . 'px;height:' . esc_attr($size) . 'px;background:' . esc_attr($color) . ';color:white;border:2px solid white;border-radius:50% 50% 50% 0;box-sizing:border-box;display:grid;place-items:center;rotate:-45deg;transform-origin:50% 100%"><svg viewBox="0 0 24 24" style="width:65%;height:65%;rotate:45deg" focusable="false">' . $path . '</svg></span>';
}

function venue_marker_settings(int $id,array $settings): array {
 $marker = get_post_meta($id,'_apolvema_marker',true);
 if (is_array($marker)) { foreach(array('style','color','size') as $field) { if (isset($marker[$field]) && is_scalar($marker[$field]) && '' !== (string)$marker[$field]) { $settings['marker_'.$field] = $marker[$field]; } } }
 if (is_array($marker) && isset($marker['image']) && (int)$marker['image'] >= 0) { $settings['marker_image'] = apolvema_marker_image_id($marker['image']); }
 return $settings;
}

function apolvema_marker_image_id($value): int {
	if (!is_scalar($value) || !ctype_digit((string)$value)) { return 0; }
	$id = absint($value);
	return $id && wp_attachment_is_image($id) && in_array(get_post_mime_type($id),array('image/png','image/jpeg','image/webp','image/gif'),true) ? $id : 0;
}
function apolvema_marker_image_field(string $name,int $id,bool $inherit): void {
	$url = $id > 0 ? wp_get_attachment_image_url(apolvema_marker_image_id($id),'thumbnail') : false;
	echo '<div class="avm-marker-media"><p>' . esc_html__('Custom marker image','apollo-venue-manager') . '</p><input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($id) . '"><img alt="" style="max-width:64px;max-height:64px" ' . ($url ? 'src="' . esc_url($url) . '"' : 'hidden') . '><p><button type="button" class="button avm-marker-select">' . esc_html__('Select image','apollo-venue-manager') . '</button> <button type="button" class="button avm-marker-clear">' . esc_html__('Use standard marker','apollo-venue-manager') . '</button>';
	if ($inherit) { echo ' <button type="button" class="button avm-marker-inherit">' . esc_html__('Use global image','apollo-venue-manager') . '</button>'; }
	echo '</p><span class="avm-marker-state" aria-live="polite">' . esc_html($id < 0 ? __('Inherited','apollo-venue-manager') : ($url ? __('Custom image','apollo-venue-manager') : __('Standard marker','apollo-venue-manager'))) . '</span></div>';
}
add_action('admin_enqueue_scripts',static function(): void {
	$screen = get_current_screen();
	if (!$screen || ('apolvema_venue' !== $screen->post_type && 'apolvema_venue_page_apolvema-settings' !== $screen->id)) { return; }
	wp_enqueue_media();
	wp_enqueue_script('apolvema-marker-media',plugins_url('assets/marker-media.js',dirname(__DIR__) . '/apollo-venue-manager.php'),array('jquery','wp-i18n'),'1.0.1',true);
});
