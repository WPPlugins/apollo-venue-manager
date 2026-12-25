<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

function venue_support_menu(): void {
	$type = get_post_type_object( 'apolvema_venue' );
	if ( $type ) {
		add_submenu_page( 'edit.php?post_type=apolvema_venue', __( 'Help & Support', 'apollo-venue-manager' ), __( 'Help & Support', 'apollo-venue-manager' ), $type->cap->edit_posts, 'apolvema-support', __NAMESPACE__ . '\\venue_support_page' );
	}
}
add_action( 'admin_menu', __NAMESPACE__ . '\\venue_support_menu' );

function venue_support_links( array $links ): array {
	$type = get_post_type_object( 'apolvema_venue' );
	if ( $type && current_user_can( $type->cap->edit_posts ) ) {
		$links[] = '<a href="' . esc_url( admin_url( 'edit.php?post_type=apolvema_venue&page=apolvema-support' ) ) . '">' . esc_html__( 'Help & Support', 'apollo-venue-manager' ) . '</a>';
	}
	if ( current_user_can( 'manage_options' ) ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=apolvema_venue&page=apolvema-settings' ) ) . '">' . esc_html__( 'Settings', 'apollo-venue-manager' ) . '</a>' );
	}
	return $links;
}
add_filter( 'plugin_action_links_apollo-venue-manager/apollo-venue-manager.php', __NAMESPACE__ . '\\venue_support_links' );

function venue_support_page(): void {
	$type = get_post_type_object( 'apolvema_venue' );
	if ( ! $type || ! current_user_can( $type->cap->edit_posts ) ) { return; }
	echo '<div class="wrap avm-admin apollo-admin">'; admin_brand();
	echo '<h1>' . esc_html__( 'Help & Support', 'apollo-venue-manager' ) . '</h1>';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only help navigation.
	$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'guide';
	$tab = in_array( $tab, array( 'csv', 'mcp', 'status' ), true ) ? $tab : 'guide';
	echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Support sections', 'apollo-venue-manager' ) . '">';
	foreach ( array('guide'=>__( 'Help guide', 'apollo-venue-manager' ),'csv'=>__( 'CSV import / export', 'apollo-venue-manager' ),'mcp'=>__( 'MCP integration', 'apollo-venue-manager' ),'status'=>__('System Status','apollo-venue-manager')) as $key=>$label ) {
		$url = add_query_arg( array('post_type'=>'apolvema_venue','page'=>'apolvema-support','tab'=>$key), admin_url('edit.php') );
		echo '<a class="nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' ) . '" href="' . esc_url($url) . '"' . ( $tab === $key ? ' aria-current="page"' : '' ) . '>' . esc_html($label) . '</a>';
	}
	echo '</nav>';
	if ( 'csv' === $tab ) {
		echo '<p>' . esc_html__( 'Use comma-delimited UTF-8 CSV. Weekly imports replace all seven weekdays; special dates merge by default or replace all dates. Review the preview before confirming.', 'apollo-venue-manager' ) . '</p>';
		csv_schedule_page(); echo '</div>'; return;
	}
	if ( 'mcp' === $tab ) {
		venue_mcp_guide(); echo '</div>'; return;
	}
	if ('status' !== $tab) {
	echo '<div class="apollo-admin-panels">';
	$sections = array(
		__( 'Getting started', 'apollo-venue-manager' ) => array(
			__( 'Create a venue, enter its public details and opening hours, then publish it.', 'apollo-venue-manager' ),
			__( 'Use the shortcode generator on Overview or insert a native Venue block into a page.', 'apollo-venue-manager' ),
		),
		__( 'Opening hours', 'apollo-venue-manager' ) => array(
			__( 'Choose open, closed or not specified for each weekday. A closing time earlier than the opening time means the next day. Equal times are not supported.', 'apollo-venue-manager' ),
			__( 'A second opening period must not overlap the first. Special dates override regular hours and must use same-day periods. Set the venue timezone for accurate status.', 'apollo-venue-manager' ),
		),
		__( 'Maps and address lookup', 'apollo-venue-manager' ) => array(
			__( 'OpenStreetMap does not require an API key. Google Maps embeds require a restricted Maps Embed API key. Leaflet uses locally bundled map software and Geoapify tiles. Geoapify requires a key configured in Settings; the tile key is visible to visitors when the map loads.', 'apollo-venue-manager' ),
			__( 'Use the connection test in Settings to check Geoapify. Coordinates can also be entered manually. Choose a global provider or override it for each venue. Map requests follow the configured loading and consent controls.', 'apollo-venue-manager' ),
		),
		__( 'Display and layouts', 'apollo-venue-manager' ) => array(
			__( 'Use the Overview shortcode generator to choose a layout and map position, or insert a Venue block in the block editor. Copy a venue shortcode from the Venues list to use in a classic editor or compatible page builder.', 'apollo-venue-manager' ),
			__( 'Under Venues → Settings, choose whether to display opening hours, social links and the venue website link. The website link is hidden by default; stored URLs remain editable.', 'apollo-venue-manager' ),
		),
		__( 'Map markers and privacy', 'apollo-venue-manager' ) => array(
			__( 'Leaflet supports built-in marker styles, colours, sizes and custom images from the Media Library. Individual venues can override the global marker. Embedded maps use their provider’s own markers.', 'apollo-venue-manager' ),
			__( 'Restrict API keys using the provider’s supported controls and review usage limits. External map and lookup providers receive connection information or lookup queries when used. Review your privacy notice and consent configuration before enabling these services.', 'apollo-venue-manager' ),
			__( 'Scroll-wheel zoom is disabled by default for Leaflet. The venue popup can link to the venue page when displayed elsewhere.', 'apollo-venue-manager' ),
		),
		__( 'Troubleshooting', 'apollo-venue-manager' ) => array(
			__( 'If a shortcode is blank, check the venue ID, publication status and password protection. If the map is missing, check coordinates, provider and consent settings.', 'apollo-venue-manager' ),
			__( 'If opening status is unavailable, check the schedule, timezone and whether your security or caching plugin blocks the REST API. Clear relevant caches after changes. If a map fails to load, check provider credentials, browser restrictions and consent. Use System Status to collect diagnostics before requesting support.', 'apollo-venue-manager' ),
		),
	);
	foreach ( $sections as $heading => $paragraphs ) {
		echo '<div class="card"><h2>' . esc_html( $heading ) . '</h2>';
		foreach ( $paragraphs as $paragraph ) { echo '<p>' . esc_html( $paragraph ) . '</p>'; }
		echo '</div>';
	}
	echo '<div class="card"><h2>' . esc_html__( 'Support resources', 'apollo-venue-manager' ) . '</h2><p>' . esc_html__( 'Community support is planned through WordPress.org after publication. Free support has no guaranteed response time. Contact Apollo Web for implementation or customisation enquiries.', 'apollo-venue-manager' ) . '</p><p><a href="https://apollo-web.co.uk/">' . esc_html__( 'Apollo Web website', 'apollo-venue-manager' ) . '</a></p><p><a href="' . esc_url( admin_url( 'edit.php?post_type=apolvema_venue&page=apolvema-dashboard' ) ) . '">' . esc_html__( 'Shortcode generator and setup guide', 'apollo-venue-manager' ) . '</a></p></div>';
	echo '</div></div>'; return;
	}
	$headers = get_file_data( dirname( __DIR__ ) . '/apollo-venue-manager.php', array( 'version' => 'Version' ) );
	echo '<div class="card"><h2>' . esc_html__( 'About and diagnostics', 'apollo-venue-manager' ) . '</h2><p>' . esc_html__( 'Developed by Apollo Web. Licensed under GPLv2.', 'apollo-venue-manager' ) . '</p>';
	if ( current_user_can( 'manage_options' ) ) {
		$s = venue_settings();
		$report = implode( "\n", array(
			'Apollo Venue Manager: ' . $headers['version'],
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'Timezone: ' . wp_timezone_string(),
			'Multisite: ' . ( is_multisite() ? 'yes' : 'no' ),
			'REST routes registered: ' . ( rest_get_server()->get_routes()['/wp/v2/apolvema_venue'] ?? null ? 'yes' : 'no' ),
			'Map provider: ' . $s['provider'],
			'Map loading: ' . $s['loading'],
			'WP Consent API function available: ' . (function_exists('wp_has_consent') ? 'yes' : 'no (custom browser integrations not checked)'),
			'Geoapify configured: ' . ( empty( $s['geoapify_key'] ) ? 'no' : 'yes' ),
			'Google Maps configured: ' . ( empty( $s['google_key'] ) ? 'no' : 'yes' ),
		) );
		echo '<p>' . esc_html__( 'Review this report before sharing it. It excludes API keys, site URLs, user information and venue records. Route registration does not prove external REST connectivity. Consent function detection does not verify browser consent behaviour or legal compliance.', 'apollo-venue-manager' ) . '</p>';
		admin_shortcode( $report );
	} else {
		echo '<p>' . esc_html( $headers['version'] ) . '</p>';
	}
	echo '</div></div>';
}

function venue_mcp_guide(): void {
	echo '<div class="card"><h2>' . esc_html__( 'Connect an AI assistant', 'apollo-venue-manager' ) . '</h2><ol>';
	foreach ( array(
		__( 'Install and configure a compatible WordPress MCP adapter that exposes native WordPress Abilities API tools. Venue Manager does not itself provide an MCP server.', 'apollo-venue-manager' ),
		__( 'Use HTTPS and the adapter’s supported authentication. Connect to the specific site, not the network administration dashboard. Grant only the permissions required to edit venues.', 'apollo-venue-manager' ),
		__( 'Discover the apollo-venue abilities. Start with get-status or validate-csv. Confirm any schedule replacement or import before execution.', 'apollo-venue-manager' ),
		__( 'For CSV imports, call validate-csv first, review the resulting schedule, then pass the same CSV, mode and confirmation to import-csv.', 'apollo-venue-manager' ),
	) as $step ) { echo '<li>' . esc_html($step) . '</li>'; }
	echo '</ol><p>' . esc_html__( 'Adapter setup varies. Native ability registration does not guarantee that every MCP adapter exposes these tools.', 'apollo-venue-manager' ) . '</p><h2>' . esc_html__( 'Available abilities', 'apollo-venue-manager' ) . '</h2><ul>';
	foreach ( array('create-venue','update-details','set-hours','set-exceptions','set-map','validate-csv','import-csv','get-status') as $name ) { echo '<li><code>' . esc_html('apollo-venue/' . $name) . '</code></li>'; }
	echo '</ul><h2>' . esc_html__( 'Multisite', 'apollo-venue-manager' ) . '</h2><p>' . esc_html__( 'Activate per site or network-wide. Venues, IDs, settings and credentials belong to each site. Connect your assistant to the intended site and verify the venue before writing. Network-wide management is not provided.', 'apollo-venue-manager' ) . '</p></div>';
}
