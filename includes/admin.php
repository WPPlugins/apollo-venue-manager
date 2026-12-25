<?php
namespace ApolloWeb\VenueManager;

defined( 'ABSPATH' ) || exit;

function admin_brand( bool $compact = false ): void {
	echo '<div class="apollo-admin-brand' . ( $compact ? ' apollo-admin-brand--compact' : '' ) . '"><img class="apollo-admin-logo" src="' . esc_url( plugins_url( 'assets/apollo-web-logo.svg', dirname( __DIR__ ) . '/apollo-venue-manager.php' ) ) . '" width="174" height="41" alt="Apollo Web"><span>' . esc_html__( 'Venue Manager', 'apollo-venue-manager' ) . '</span></div>';
}

/**
 * Keep a short-lived save warning with its venue and editor.
 */
function set_venue_validation_notice( int $id, string $field ): void {
	set_transient( 'apolvema_invalid_' . $field . '_' . get_current_user_id() . '_' . $id, 1, MINUTE_IN_SECONDS );
}

/**
 * Read one save warning only in the authorised venue editor.
 */
function take_venue_validation_notice( string $field ): bool {
	$screen = get_current_screen();
	$post   = get_post();
	if ( ! $screen || 'post' !== $screen->base || 'apolvema_venue' !== $screen->post_type || ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
		return false;
	}
	$key = 'apolvema_invalid_' . $field . '_' . get_current_user_id() . '_' . $post->ID;
	if ( false === get_transient( $key ) ) {
		return false;
	}
	delete_transient( $key );
	return true;
}

function admin_shortcode( string $shortcode ): void {
	echo '<span class="apollo-admin-copy" data-copied="' . esc_attr__( 'Copied', 'apollo-venue-manager' ) . '" data-failed="' . esc_attr__( 'Copy failed. Select the shortcode and copy manually.', 'apollo-venue-manager' ) . '"><code>' . esc_html( $shortcode ) . '</code><button type="button" class="button apollo-admin-copy-button" hidden>' . esc_html__( 'Copy', 'apollo-venue-manager' ) . '</button><span class="screen-reader-text" role="status"></span></span>';
}

function venue_list_brand(): void {
	$screen = get_current_screen();
	if ( ! $screen || 'edit' !== $screen->base || 'apolvema_venue' !== $screen->post_type ) {
		return;
	}
	echo '<template id="apolvema-list-brand"><div class="apollo-admin apollo-admin-list-brand">';
	admin_brand();
	echo '</div></template>';
}
add_action( 'admin_footer-edit.php', __NAMESPACE__ . '\\venue_list_brand' );

function venue_columns( array $columns ): array {
	$columns['apolvema_status'] = __( 'Status', 'apollo-venue-manager' );
	$columns['apolvema_address'] = __( 'Address', 'apollo-venue-manager' );
	$columns['apolvema_shortcode'] = __( 'Display shortcode', 'apollo-venue-manager' );
	return $columns;
}
add_filter( 'manage_apolvema_venue_posts_columns', __NAMESPACE__ . '\\venue_columns' );

function venue_column( string $column, int $post_id ): void {
	if ( 'apolvema_status' === $column ) {
		$status = get_post_status( $post_id );
		$object = get_post_status_object( $status );
		if ( $object ) {
			echo '<span class="apollo-admin-status apollo-admin-status-' . esc_attr( sanitize_html_class( $status ) ) . '">' . esc_html( $object->label ) . '</span>';
		}
	}
	if ( 'apolvema_address' === $column ) {
		echo nl2br( esc_html( get_post_meta( $post_id, '_apolvema_address', true ) ) );
	}
	if ( 'apolvema_shortcode' === $column ) {
		admin_shortcode( '[apollo_venue id="' . $post_id . '"]' );
	}
}
add_action( 'manage_apolvema_venue_posts_custom_column', __NAMESPACE__ . '\\venue_column', 10, 2 );

function venue_help(): void {
	$screen = get_current_screen();
	if ( ! $screen || 'apolvema_venue' !== $screen->post_type ) {
		return;
	}
	$screen->add_help_tab( array(
		'id' => 'apolvema_getting_started',
		'title' => __( 'Getting started', 'apollo-venue-manager' ),
		'content' => '<p>' . esc_html__( 'Create and publish a venue, enter its public contact details and opening hours, then copy its display shortcode from the Venues list into a page or Shortcode block. Draft and password-protected venues are not displayed.', 'apollo-venue-manager' ) . '</p>',
	) );
}
add_action( 'current_screen', __NAMESPACE__ . '\\venue_help' );

function venue_admin_assets(): void {
	$screen = get_current_screen();
	if ( ! $screen || ( 'apolvema_venue' !== $screen->post_type && ! in_array( $screen->id, array( 'apolvema_venue_page_apolvema-dashboard', 'apolvema_venue_page_apolvema-settings', 'apolvema_venue_page_apolvema-support', 'apolvema_venue_page_apolvema-generator' ), true ) ) ) {
		return;
	}
	wp_enqueue_style( 'apolvema-apollo-admin', plugins_url( 'assets/apollo-admin.css', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '1.0.1' );
	wp_enqueue_style( 'apolvema-admin', plugins_url( 'assets/admin.css', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '1.0.1' );
	if ( 'edit' === $screen->base && 'apolvema_venue' === $screen->post_type ) {
		wp_enqueue_script( 'apolvema-admin-brand', plugins_url( 'assets/admin-brand.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '1.0.1', true );
	}
	wp_enqueue_script( 'apolvema-admin-copy', plugins_url( 'assets/apollo-admin-copy.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '0.8.7', true );
	if ( 'apolvema_venue' === $screen->post_type && 'post' === $screen->base ) {
		wp_enqueue_script( 'apolvema-admin-editor', plugins_url( 'assets/admin-editor.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '1.0.1', true );
		wp_localize_script( 'apolvema-admin-editor', 'apolvemaEditor', array( 'sections' => __( 'Venue editor sections', 'apollo-venue-manager' ) ) );
	}
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\venue_admin_assets' );

function venue_dashboard_menu(): void {
	$type = get_post_type_object( 'apolvema_venue' );
	if ( $type ) {
		add_submenu_page( 'edit.php?post_type=apolvema_venue', __( 'Venue dashboard', 'apollo-venue-manager' ), __( 'Overview', 'apollo-venue-manager' ), $type->cap->edit_posts, 'apolvema-dashboard', __NAMESPACE__ . '\\venue_dashboard' );
	}
}
add_action( 'admin_menu', __NAMESPACE__ . '\\venue_dashboard_menu' );

function venue_dashboard_widgets(): void {
	$type = get_post_type_object( 'apolvema_venue' );
	$args = array( 'post_type' => 'apolvema_venue', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'posts_per_page' => 100, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true );
	if ( ! current_user_can( $type->cap->edit_others_posts ) ) {
		$args['author'] = get_current_user_id();
	}
	$venues = array_filter( get_posts( $args ), static fn( $venue ) => current_user_can( 'edit_post', $venue->ID ) );
	echo '<div class="apollo-admin-panels"><div class="card"><h2>' . esc_html__( 'Recently updated venues', 'apollo-venue-manager' ) . '</h2>';
	if ( ! $venues ) {
		echo '<p>' . esc_html__( 'No editable venues yet.', 'apollo-venue-manager' ) . '</p>';
	}
	echo '<ul class="apollo-admin-records">';
	foreach ( array_slice( $venues, 0, 5 ) as $venue ) {
		$status = get_post_status_object( $venue->post_status );
		echo '<li><a href="' . esc_url( get_edit_post_link( $venue->ID ) ) . '">' . esc_html( get_the_title( $venue ) ?: __( '(Untitled)', 'apollo-venue-manager' ) ) . '</a><span>' . esc_html( $status ? $status->label : $venue->post_status ) . '</span></li>';
	}
	echo '</ul></div><div class="card"><h2>' . esc_html__( 'Upcoming special hours', 'apollo-venue-manager' ) . '</h2>';
	$upcoming = array();
	foreach ( $venues as $venue ) {
		$today = ( new \DateTimeImmutable( 'now', venue_timezone( $venue->ID ) ) )->format( 'Y-m-d' );
		$rows = get_post_meta( $venue->ID, '_apolvema_exceptions', true );
		if ( ! is_array( $rows ) ) { continue; }
		foreach ( $rows as $date => $value ) {
			if ( is_string( $date ) && is_string( $value ) && $date >= $today ) {
				$upcoming[] = array( 'date' => $date, 'value' => $value, 'venue' => $venue );
			}
		}
	}
	usort( $upcoming, static fn( $a, $b ) => strcmp( $a['date'], $b['date'] ) );
	if ( ! $upcoming ) {
		echo '<p>' . esc_html__( 'No upcoming overrides in the reviewed venues.', 'apollo-venue-manager' ) . '</p>';
	}
	echo '<ul class="apollo-admin-records">';
	foreach ( array_slice( $upcoming, 0, 5 ) as $row ) {
		echo '<li><div><a href="' . esc_url( get_edit_post_link( $row['venue']->ID ) ) . '">' . esc_html( get_the_title( $row['venue'] ) ) . '</a><br><span>' . esc_html( 'closed' === $row['value'] ? __( 'Closed all day', 'apollo-venue-manager' ) : $row['value'] ) . '</span></div><time datetime="' . esc_attr( $row['date'] ) . '">' . esc_html( $row['date'] ) . '</time></li>';
	}
	echo '</ul><p class="description">' . esc_html__( 'Checks up to 100 recently updated venues you can edit.', 'apollo-venue-manager' ) . '</p></div></div>';
}

function venue_dashboard(): void {
	$type = get_post_type_object( 'apolvema_venue' );
	if ( ! $type || ! current_user_can( $type->cap->edit_posts ) ) {
		return;
	}
	echo '<div class="wrap avm-admin apollo-admin">'; admin_brand(); echo '<h1>' . esc_html__( 'Overview', 'apollo-venue-manager' ) . '</h1>';
	echo '<p>' . esc_html__( 'Manage your venue information in one place and display it anywhere on your website.', 'apollo-venue-manager' ) . '</p>';
	if ( current_user_can( $type->cap->edit_others_posts ) ) {
		$counts = wp_count_posts( 'apolvema_venue', 'readable' );
		echo '<div class="apollo-admin-metrics">';
		foreach ( array( 'publish' => __( 'Published venues', 'apollo-venue-manager' ), 'draft' => __( 'Draft venues', 'apollo-venue-manager' ), 'pending' => __( 'Pending review', 'apollo-venue-manager' ) ) as $status => $label ) {
			echo '<div class="apollo-admin-metric"><span>' . esc_html( $label ) . '</span><strong>' . esc_html( number_format_i18n( (int) ( $counts->$status ?? 0 ) ) ) . '</strong></div>';
		}
		echo '</div>';
	}
	venue_dashboard_widgets();
	echo '<div class="apollo-admin-panels"><div class="card"><h2>' . esc_html__( 'Getting started', 'apollo-venue-manager' ) . '</h2><ol>';
	foreach ( array( __( 'Create a venue and enter its public contact details.', 'apollo-venue-manager' ), __( 'Set weekly hours, timezone and any special dates.', 'apollo-venue-manager' ), __( 'Optionally configure a map and social links.', 'apollo-venue-manager' ), __( 'Publish the venue and insert a Venue details, Venue map or Venue opening status block into a page.', 'apollo-venue-manager' ) ) as $step ) {
		echo '<li>' . esc_html( $step ) . '</li>';
	}
	echo '</ol><p><a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=apolvema_venue' ) ) . '">' . esc_html__( 'Add venue', 'apollo-venue-manager' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=apolvema_venue' ) ) . '">' . esc_html__( 'Manage venues', 'apollo-venue-manager' ) . '</a></p></div>';
	echo '<div class="card"><h2>' . esc_html__('Shortcode generator','apollo-venue-manager') . '</h2><p>' . esc_html__('Choose a layout and preview your venue before copying its shortcode.','apollo-venue-manager') . '</p><a class="button button-primary" href="' . esc_url(admin_url('edit.php?post_type=apolvema_venue&page=apolvema-generator')) . '">' . esc_html__('Open shortcode generator','apollo-venue-manager') . '</a></div></div></div>';
}

function venue_generator_menu(): void {
	$type = get_post_type_object('apolvema_venue');
	if ($type) { add_submenu_page('edit.php?post_type=apolvema_venue',__('Shortcode Generator','apollo-venue-manager'),__('Shortcode Generator','apollo-venue-manager'),$type->cap->edit_posts,'apolvema-generator',__NAMESPACE__ . '\\venue_generator'); }
}
add_action('admin_menu',__NAMESPACE__ . '\\venue_generator_menu', 11);

function venue_generator(): void {
	$type = get_post_type_object('apolvema_venue');
	if (!$type || !current_user_can($type->cap->edit_posts)) { return; }
	echo '<div class="wrap avm-admin apollo-admin">'; admin_brand();
	echo '<h1>' . esc_html__('Shortcode Generator','apollo-venue-manager') . '</h1><div class="card">';
	$venues = get_posts( array( 'post_type' => 'apolvema_venue', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
	$venues = array_values( array_filter( $venues, static fn( $venue ) => current_user_can( 'edit_post', $venue->ID ) ) );
	$selected = $venues ? $venues[0]->ID : 0;
	if ( $venues ) {
		echo '<p><label for="avm-shortcode-venue">' . esc_html__( 'Select venue', 'apollo-venue-manager' ) . '</label><br><select id="avm-shortcode-venue">';
		foreach ( $venues as $venue ) {
			echo '<option value="' . esc_attr( $venue->ID ) . '">' . esc_html( get_the_title( $venue ) . ' (#' . $venue->ID . ')' ) . '</option>';
		}
		echo '</select></p><noscript><p>' . esc_html__( 'Enable JavaScript to change the selected venue, or copy a shortcode from the Venues list.', 'apollo-venue-manager' ) . '</p></noscript>';
		echo '<p><label for="avm-shortcode-layout">' . esc_html__('Layout','apollo-venue-manager') . '</label><br><select id="avm-shortcode-layout">';
		foreach ( array('default'=>__('Default','apollo-venue-manager'),'four'=>__('Compact','apollo-venue-manager')) as $value=>$label ) {
			echo '<option value="' . esc_attr($value) . '">' . esc_html($label) . '</option>';
		}
		echo '</select></p><p id="avm-shortcode-map-row" hidden><label for="avm-shortcode-map">' . esc_html__('Map position','apollo-venue-manager') . '</label><br><select id="avm-shortcode-map"><option value="right">' . esc_html__('Right','apollo-venue-manager') . '</option><option value="left">' . esc_html__('Left','apollo-venue-manager') . '</option></select></p>';
	} else {
		echo '<p>' . esc_html__( 'Publish a venue you can edit to generate its shortcodes.', 'apollo-venue-manager' ) . '</p>';
	}
	wp_enqueue_script( 'apolvema-shortcode-generator', plugins_url( 'assets/shortcode-generator.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array( 'apolvema-admin-copy' ), '1.0.1', true );
	foreach ( array(
		'apollo_venue' => array( __( 'Venue details', 'apollo-venue-manager' ), __( 'Displays the venue name, saved contact information, facilities, social links, weekly hours, upcoming special hours and configured map. Use on a contact or venue information page.', 'apollo-venue-manager' ) ),
		'apollo_venue_map' => array( __( 'Venue map', 'apollo-venue-manager' ), __( 'Displays only the configured location map and directions link, subject to map settings and consent controls. Use on a Find us page.', 'apollo-venue-manager' ) ),
		'apollo_venue_status' => array( __( 'Opening status', 'apollo-venue-manager' ), __( 'Displays whether the venue is open, closing soon, closed or has unknown hours, using its timezone and special dates. Use in a header or sidebar. The status refreshes while the page is visible.', 'apollo-venue-manager' ) ),
	) as $tag => $info ) {
		echo '<h3>' . esc_html( $info[0] ) . '</h3><p>' . esc_html( $info[1] ) . '</p><p>';
		if ( $selected ) {
			echo '<span data-avm-shortcode="' . esc_attr( $tag ) . '">';
			admin_shortcode( '[' . $tag . ' id="' . $selected . '"]' );
			echo '</span>';
		}
		echo '</p>';
	}
	echo '<p>' . esc_html__( 'Paste a shortcode into a Shortcode block or a compatible page builder. Only published, non-password-protected venues are displayed. Equivalent native blocks are also available.', 'apollo-venue-manager' ) . '</p>';
	if ($selected) { venue_generator_preview($selected); }
	echo '</div></div>';
}

function venue_generator_preview(int $id): void {
	$url = wp_nonce_url(admin_url('admin-post.php?action=apolvema_generator_preview'),'apolvema_generator_preview');
	echo '<h2>' . esc_html__('Live preview','apollo-venue-manager') . '</h2><p>' . esc_html__('Preview uses saved venue data and local layout styles. The map is an illustration only; your website theme may change the final appearance.','apollo-venue-manager') . '</p><p class="avm-preview-devices">';
	foreach (array('desktop'=>__('Desktop','apollo-venue-manager'),'tablet'=>__('Tablet','apollo-venue-manager'),'mobile'=>__('Mobile','apollo-venue-manager')) as $device=>$label) {
		echo '<button type="button" class="button" data-avm-device="' . esc_attr($device) . '" aria-pressed="' . ('desktop' === $device ? 'true':'false') . '">' . esc_html($label) . '</button> ';
	}
	echo '</p><div class="avm-preview-wrap"><iframe id="avm-generator-preview" title="' . esc_attr__('Venue layout preview','apollo-venue-manager') . '" sandbox="" data-base="' . esc_url($url) . '" src="' . esc_url(add_query_arg(array('venue'=>$id,'layout'=>'default','map'=>'right'),$url)) . '"></iframe></div>';
}
function venue_generator_preview_request(): void {
	check_admin_referer('apolvema_generator_preview');
	$id = isset($_GET['venue']) && is_string($_GET['venue']) ? absint($_GET['venue']) : 0;
	$post = get_post($id);
	if (!$id || !$post || 'apolvema_venue' !== $post->post_type || !current_user_can('edit_post',$id) || 'publish' !== $post->post_status || !empty($post->post_password)) { wp_die(esc_html__('Venue unavailable.','apollo-venue-manager'),'',array('response'=>403)); }
	$layout = isset($_GET['layout']) && 'four' === $_GET['layout'] ? 'four' : 'default';
	$side = isset($_GET['map']) && 'left' === $_GET['map'] ? 'left' : 'right';
	add_filter('apollo_venue_manager_allow_map_embed','__return_false',PHP_INT_MAX);
	add_filter('apollo_venue_manager_preview_map_image','__return_true',PHP_INT_MAX);
	nocache_headers();
	header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
	header('Content-Type: text/html; charset=UTF-8');
	wp_enqueue_style( 'apolvema-layouts', plugins_url( 'assets/layouts.css', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '0.8.2' );
	wp_add_inline_style( 'apolvema-layouts', 'body{font:15px/1.5 system-ui,sans-serif;margin:20px;color:#181818}dt{font-weight:600}dd{margin:0 0 12px}table{border-collapse:collapse}td,th{padding:4px;text-align:left}a{color:inherit}.avm-preview-map-surface{position:relative}.avm-map .avm-preview-map-image{display:block;width:100%;height:var(--avm-map-height,400px);object-fit:cover;border:var(--avm-map-border-width,0px) solid var(--avm-map-border-color,currentColor);border-radius:var(--avm-map-radius,8px);box-sizing:border-box}' );
	echo '<!doctype html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
	wp_print_styles( array( 'apolvema-layouts' ) );
	echo '</head><body>';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes dynamic fields and returns intentional HTML.
	echo render_venue(array('id'=>$id,'layout'=>$layout,'map'=>$side));
	echo '</body></html>';
	exit;
}
add_action('admin_post_apolvema_generator_preview',__NAMESPACE__ . '\\venue_generator_preview_request');
