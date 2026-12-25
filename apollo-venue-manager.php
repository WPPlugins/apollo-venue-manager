<?php
/**
 * Plugin Name: Apollo Venue Manager
 * Description: Manage venue information and display it on any WordPress theme.
 * Version: 1.0.1
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Author: Apollo Web
 * Author URI: https://apollo-web.co.uk/
 * License: GPL-2.0-only
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: apollo-venue-manager
 */
namespace ApolloWeb\VenueManager;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/upgrade.php';
require_once __DIR__ . '/includes/hours.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/support.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/lookup.php';
require_once __DIR__ . '/includes/maps.php';
require_once __DIR__ . '/includes/exceptions.php';
require_once __DIR__ . '/includes/status.php';
require_once __DIR__ . '/includes/blocks.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/rest.php';
require_once __DIR__ . '/includes/csv.php';
require_once __DIR__ . '/includes/abilities.php';

function register_venues(): void {
	register_post_type( 'apolvema_venue', array(
		'labels' => array(
			'name' => __( 'Venues', 'apollo-venue-manager' ),
			'singular_name' => __( 'Venue', 'apollo-venue-manager' ),
			'add_new_item' => __( 'Add venue', 'apollo-venue-manager' ),
			'edit_item' => __( 'Edit venue', 'apollo-venue-manager' ),
		),
		'public' => false,
		'show_ui' => true,
		'show_in_rest' => true,
		'menu_icon' => 'dashicons-location-alt',
		'supports' => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
		'map_meta_cap' => true,
	) );
}
add_action( 'init', __NAMESPACE__ . '\\register_venues' );

function fields(): array {
	return array(
		'address' => __( 'Address', 'apollo-venue-manager' ),
		'phone' => __( 'Telephone', 'apollo-venue-manager' ),
		'email' => __( 'Public email', 'apollo-venue-manager' ),
		'website' => __( 'Website', 'apollo-venue-manager' ),
		'facilities' => __( 'Facilities and accessibility', 'apollo-venue-manager' ),
		'facebook' => __( 'Facebook URL', 'apollo-venue-manager' ),
		'instagram' => __( 'Instagram URL', 'apollo-venue-manager' ),
		'linkedin' => __( 'LinkedIn URL', 'apollo-venue-manager' ),
		'tiktok' => __( 'TikTok URL', 'apollo-venue-manager' ),
	);
}

function add_details_box(): void {
	add_meta_box( 'apolvema_details', __( 'Venue details', 'apollo-venue-manager' ), __NAMESPACE__ . '\\render_details_box', 'apolvema_venue' );
}
add_action( 'add_meta_boxes_apolvema_venue', __NAMESPACE__ . '\\add_details_box' );

function render_details_box( \WP_Post $post ): void {
	echo '<div class="apollo-admin">';
	admin_brand( true );
	echo '</div>';
	wp_nonce_field( 'apolvema_save_details', 'apolvema_nonce' );
	lookup_controls( $post );
	foreach ( fields() as $key => $label ) {
		$value = get_post_meta( $post->ID, '_apolvema_' . $key, true );
		printf( '<p><label for="avm_%1$s"><strong>%2$s</strong></label><br><textarea class="widefat" rows="2" id="avm_%1$s" name="apolvema_details[%1$s]">%3$s</textarea></p>', esc_attr( $key ), esc_html( $label ), esc_textarea( $value ) );
	}
}

function save_details( int $post_id ): void {
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	if ( ! isset( $_POST['apolvema_nonce'] ) || ! is_string( $_POST['apolvema_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['apolvema_nonce'] ) ), 'apolvema_save_details' ) ) {
		return;
	}
	if ( ! isset( $_POST['apolvema_details'] ) || ! is_array( $_POST['apolvema_details'] ) ) {
		return;
	}
	foreach ( fields() as $key => $label ) {
		if ( ! isset( $_POST['apolvema_details'][ $key ] ) || ! is_string( $_POST['apolvema_details'][ $key ] ) ) {
			continue;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Immediately sanitized by field-specific email, URL or text sanitizer.
		$raw = wp_unslash( $_POST['apolvema_details'][ $key ] );
		$value = match ( $key ) {
			'email' => sanitize_email( $raw ),
			'website', 'facebook', 'instagram', 'linkedin', 'tiktok' => esc_url_raw( $raw, array( 'http', 'https' ) ),
			'address', 'facilities' => sanitize_textarea_field( $raw ),
			default => sanitize_text_field( $raw ),
		};
		update_post_meta( $post_id, '_apolvema_' . $key, $value );
	}
}
add_action( 'save_post_apolvema_venue', __NAMESPACE__ . '\\save_details' );


/** Decorate explicit facility labels without inferring accessibility claims. */
function render_facilities( string $value ): string {
	if ( 'fa6' !== ( venue_settings()['facility_icons'] ?? 'none' ) ) {
		return nl2br( esc_html( $value ) );
	}
	$icons = array(
		'wheelchair accessible'=>'wheelchair', 'wheelchair access'=>'wheelchair',
		'accessible entrance'=>'wheelchair', 'accessible toilets'=>'restroom',
		'disabled facilities'=>'universal-access', 'disabled access'=>'universal-access',
		'accessible parking'=>'square-parking', 'disabled parking'=>'square-parking',
		'hearing loop'=>'ear-listen', 'step-free access'=>'wheelchair',
		'dog-friendly'=>'dog', 'dog friendly'=>'dog', 'dog-friendly and family-friendly areas'=>'dog',
		'family-friendly'=>'people-group', 'family friendly'=>'people-group',
		'beer garden'=>'tree', 'outdoor seating'=>'tree', 'wi-fi'=>'wifi', 'wifi'=>'wifi',
		'car park'=>'square-parking', 'parking'=>'square-parking', 'live sports'=>'tv', 'live sport'=>'tv',
		'private functions'=>'calendar-days', 'takeaway'=>'bag-shopping',
		'baby changing'=>'baby', 'high chairs'=>'chair', 'restaurant'=>'utensils',
	);
	$html = '<ul class="avm-facilities">';
	foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $line ) {
		$line = trim($line);
		if ( '' === $line ) { continue; }
		$icon = $icons[strtolower($line)] ?? '';
		$html .= '<li>' . ( $icon ? '<i class="fa-solid fa-' . esc_attr($icon) . '" aria-hidden="true"></i> ' : '' ) . esc_html($line) . '</li>';
	}
	return $html . '</ul>';
}

function render_venue( $atts = array() ): string {
	$atts = shortcode_atts( array( 'id' => 0, 'layout' => 'default', 'map' => 'right' ), (array) $atts, 'apollo_venue' );
	$post = get_post( absint( $atts['id'] ) );
	if ( ! $post || ! absint( $atts['id'] ) || 'apolvema_venue' !== $post->post_type || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
		return '';
	}
	if ( ! is_admin() ) {
		venue_layout_styles();
	}
	$heading = '<h2>' . esc_html( get_the_title( $post ) ) . '</h2>';
	$html = '';
	$facilities = '';
	$four = 'four' === $atts['layout'];
	$display_settings = venue_settings();
	foreach ( fields() as $key => $label ) {
		if ('website' === $key && empty($display_settings['show_website_link'])) { continue; }
		if (in_array($key,array('facebook','instagram','linkedin','tiktok'),true) && empty($display_settings['show_social_links'])) { continue; }
		$value = get_post_meta( $post->ID, '_apolvema_' . $key, true );
		if ( ! is_string( $value ) || '' === $value ) {
			continue;
		}
		$display = in_array( $key, array( 'website', 'facebook', 'instagram', 'linkedin', 'tiktok' ), true ) ? '<a href="' . esc_url( $value, array( 'http', 'https' ) ) . '">' . ( 'website' === $key ? esc_html__( 'Visit website', 'apollo-venue-manager' ) : esc_html( $value ) ) . '</a>' : nl2br( esc_html( $value ) );
		if ('phone' === $key) { $tel = preg_replace('/[^0-9+]/','',$value); if ($tel) { $display = '<a href="tel:' . esc_attr($tel) . '">' . esc_html($value) . '</a>'; } }
		if ('email' === $key && is_email($value)) { $display = '<a href="mailto:' . esc_attr($value) . '">' . esc_html($value) . '</a>'; }
		if ( 'facilities' === $key ) { $display = render_facilities( $value ); }
		if ( $four && 'facilities' === $key ) { $facilities = '<div class="avm-layout-facilities"><h3>' . esc_html__('Facilities & Accessibility','apollo-venue-manager') . '</h3>' . $display . '</div>'; continue; }
		$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . $display . '</dd>';
	}
	$details = '' === $html ? '' : '<dl>' . $html . '</dl>';
	$hours = !empty(venue_settings()['show_hours']) ? render_hours( $post->ID ) . render_exceptions( $post->ID ) : '';
	if ( '' !== $hours ) { $hours .= status_shortcode(array('id'=>$post->ID)); }
	$map = render_map( $post->ID );
	$schema = venue_schema( $post->ID );
	$layout = in_array( $atts['layout'], array('two','three','four'), true ) ? $atts['layout'] : 'default';
	if ( 'default' === $layout ) {
		return '<section class="avm-venue">' . $heading . $details . $hours . $map . '</section>' . $schema;
	}
	$side = 'left' === $atts['map'] ? 'left' : 'right';
	$details = ('' !== $details || ('two' === $layout && '' !== $hours)) ? '<div class="avm-layout-details">' . ( $four ? '<h3>' . esc_html__('Venue details','apollo-venue-manager') . '</h3>' : '' ) . $details . ( 'two' === $layout ? $hours : '' ) . '</div>' : '';
	$hours = in_array( $layout, array('three','four'), true ) && '' !== $hours ? '<div class="avm-layout-hours">' . $hours . '</div>' : '';
	$map = '' !== $map ? '<div class="avm-layout-map">' . ( $four ? '<h3>' . esc_html__('Location','apollo-venue-manager') . '</h3>' : '' ) . $map . '</div>' : '';
	$columns = ('' !== $details ? 1 : 0) + ( '' !== $facilities ? 1 : 0 ) + ( '' !== $hours ? 1 : 0 ) + ( '' !== $map ? 1 : 0 );
	return '<section class="avm-venue avm-layout">' . $heading . '<div class="avm-layout-grid avm-columns-' . max(1,$columns) . '">' . ( 'left' === $side ? $map . $details . $hours . $facilities : $details . $hours . $facilities . $map ) . '</div></section>' . $schema;
}
add_shortcode( 'apollo_venue', __NAMESPACE__ . '\\render_venue' );

/** Enqueue local assets only when a venue is rendered. */
function venue_layout_styles(): void {
	$s = venue_settings();
	if ( 'fa6' === $s['facility_icons'] && !empty($s['fontawesome_auto']) ) {
		wp_enqueue_style('apolvema-facility-icons',plugins_url('assets/facility-icons.css',__FILE__),array(),'6.7.2');
		wp_enqueue_script('apolvema-facility-icons',plugins_url('assets/facility-icons.js',__FILE__),array(),'0.8.0',true);
	}
	wp_enqueue_style( 'apolvema-layouts', plugins_url( 'assets/layouts.css', __FILE__ ), array(), '0.8.2' );
}




/**
 * Supply suggested privacy policy wording for site administrators.
 */
function register_privacy_policy_content(): void {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$content = '<p>' . esc_html__( 'Apollo Venue Manager stores venue details, contact information, opening hours and map settings in the WordPress database. Optional external maps may send visitor IP addresses, browser request information and displayed map coordinates to OpenStreetMap, Google Maps or Geoapify when loaded. External directions links connect to the selected provider when followed. Optional administrator address lookup sends search terms to Geoapify. Map loading and consent settings should be reviewed by the site administrator.', 'apollo-venue-manager' ) . '</p>';
	$content .= '<p>' . esc_html__( 'Provider privacy policies:', 'apollo-venue-manager' ) . ' <a href="https://osmfoundation.org/wiki/Privacy_Policy">OpenStreetMap</a>, <a href="https://policies.google.com/privacy">Google</a>, <a href="https://www.geoapify.com/privacy-policy/">Geoapify</a>.</p>';
	wp_add_privacy_policy_content( 'Apollo Venue Manager', wp_kses_post( $content ) );
}
add_action( 'admin_init', __NAMESPACE__ . '\\register_privacy_policy_content' );
