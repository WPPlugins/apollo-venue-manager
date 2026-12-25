<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

function register_venue_blocks(): void {
	wp_register_script( 'apolvema-blocks', plugins_url( 'assets/blocks.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-data', 'wp-core-data' ), '1.0.1', true );
	wp_set_script_translations( 'apolvema-blocks', 'apollo-venue-manager' );
	foreach ( array( 'venue' => 'render_venue', 'map' => 'map_shortcode', 'status' => 'status_shortcode' ) as $name => $renderer ) {
		register_block_type( 'apollo-venue-manager/' . $name, array(
			'api_version' => 3,
			'editor_script' => 'apolvema-blocks',
			'attributes' => array( 'venueId' => array( 'type' => 'integer', 'default' => 0 ) ) + ( 'venue' === $name ? array( 'layout'=>array('type'=>'string','default'=>'default'), 'mapSide'=>array('type'=>'string','default'=>'right') ) : array() ),
			'render_callback' => static function ( $attributes ) use ( $renderer ) {
				$callback = __NAMESPACE__ . '\\' . $renderer;
				$html = $callback( array( 'id' => absint( $attributes['venueId'] ?? 0 ), 'layout'=>$attributes['layout'] ?? 'default', 'map'=>$attributes['mapSide'] ?? 'right' ) );
				return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
			},
		) );
	}
}
add_action( 'init', __NAMESPACE__ . '\\register_venue_blocks', 20 );
