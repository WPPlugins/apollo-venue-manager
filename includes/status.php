<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

/** Calculate status from local calendar dates; explicit overrides replace carry-over. */
function effective_intervals( \DateTimeImmutable $day, array $weekly, array $exceptions ): array {
	$date = $day->format( 'Y-m-d' );
	$periods = array();
	if ( array_key_exists( $date, $exceptions ) ) {
		if ( 'closed' !== $exceptions[ $date ] ) {
			foreach ( explode( ',', $exceptions[ $date ] ) as $period ) {
				$periods[] = explode( '-', $period );
			}
		}
	} else {
		$row = $weekly[ strtolower( $day->format( 'D' ) ) ] ?? array();
		if ( 'open' === ( $row['status'] ?? '' ) ) {
			$periods[] = array( $row['start'], $row['end'] );
			if ( isset( $row['second_start'], $row['second_end'] ) ) {
				$periods[] = array( $row['second_start'], $row['second_end'] );
			}
		}
	}
	$out = array();
	foreach ( $periods as $period ) {
		if ( 2 !== count( $period ) || ! valid_time( $period[0] ) || ! valid_time( $period[1] ) || $period[0] === $period[1] ) {
			continue;
		}
		$start = new \DateTimeImmutable( $date . ' ' . $period[0], $day->getTimezone() );
		$end_day = $period[1] < $period[0] ? $day->modify( '+1 day' ) : $day;
		$end = new \DateTimeImmutable( $end_day->format( 'Y-m-d' ) . ' ' . $period[1], $day->getTimezone() );
		if ( $end_day->format( 'Y-m-d' ) !== $date && array_key_exists( $end_day->format( 'Y-m-d' ), $exceptions ) ) {
			$end = $end_day->setTime( 0, 0 );
		}
		if ( $end > $start ) {
			$out[] = array( $start, $end );
		}
	}
	return $out;
}

function calculate_status( \DateTimeImmutable $now, array $weekly, array $exceptions ): array {
	$today = $now->setTime( 0, 0 );
	$intervals = array();
	for ( $offset = -1; $offset <= 14; ++$offset ) {
		$day = $today->modify( sprintf( '%+d days', $offset ) );
		$intervals = array_merge( $intervals, effective_intervals( $day, $weekly, $exceptions ) );
	}
	usort( $intervals, static fn( $a, $b ) => $a[0] <=> $b[0] );
	$merged = array();
	foreach ( $intervals as $interval ) {
		$i = count( $merged ) - 1;
		if ( $i >= 0 && $interval[0] <= $merged[ $i ][1] ) {
			if ( $interval[1] > $merged[ $i ][1] ) {
				$merged[ $i ][1] = $interval[1];
			}
		} else {
			$merged[] = $interval;
		}
	}
	$known = array_key_exists( $today->format( 'Y-m-d' ), $exceptions ) || in_array( $weekly[ strtolower( $today->format( 'D' ) ) ]['status'] ?? '', array( 'open', 'closed' ), true );
	foreach ( $merged as $interval ) {
		if ( $now >= $interval[0] && $now < $interval[1] ) {
			return array( 'status' => $interval[1]->getTimestamp() - $now->getTimestamp() <= 1800 ? 'closing' : 'open', 'change' => $interval[1] );
		}
		if ( $interval[0] > $now ) {
			return array( 'status' => $known ? 'closed' : 'unknown', 'change' => $interval[0] );
		}
	}
	return array( 'status' => $known ? 'closed' : 'unknown', 'change' => null );
}

function status_markup( int $id ): string {
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'apolvema_venue' !== $post->post_type || 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
		return '';
	}
	$weekly = get_post_meta( $id, '_apolvema_hours', true );
	$weekly = is_array( $weekly ) ? normalize_hours( $weekly ) : null;
	$exceptions = get_post_meta( $id, '_apolvema_exceptions', true );
	$zone = venue_timezone( $id );
	$result = calculate_status( new \DateTimeImmutable( 'now', $zone ), $weekly ?? array(), is_array( $exceptions ) ? $exceptions : array() );
	$labels = array( 'open' => __( 'Open now', 'apollo-venue-manager' ), 'closing' => __( 'Closing soon', 'apollo-venue-manager' ), 'closed' => __( 'Closed now', 'apollo-venue-manager' ), 'unknown' => __( 'Opening status unavailable', 'apollo-venue-manager' ) );
	$html = '<p class="avm-status avm-status-' . esc_attr( $result['status'] ) . '"><strong>' . esc_html( $labels[ $result['status'] ] ) . '</strong>';
	if ( $result['change'] && 'unknown' !== $result['status'] ) {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		if ( 'closed' === $result['status'] ) {
			/* translators: %s: Next scheduled opening date and time. */
			$label = __( 'Next scheduled opening: %s', 'apollo-venue-manager' );
		} else {
			/* translators: %s: Scheduled closing date and time. */
			$label = __( 'Closes: %s', 'apollo-venue-manager' );
		}
		$html .= ' — ' . esc_html( sprintf( $label, wp_date( $format, $result['change']->getTimestamp(), $zone ) ) );
	}
	return $html . '</p>';
}
function status_shortcode( $atts = array() ): string {
	$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, 'apollo_venue_status' );
	$id = absint( $atts['id'] );
	$html = status_markup( $id );
	if ( '' === $html ) {
		return '';
	}
	wp_enqueue_script( 'apolvema-status', plugins_url( 'assets/status.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '1.0.1', true );
	return '<div class="avm-live-status" role="status" aria-live="polite" data-avm-url="' . esc_url( rest_url( 'apolvema/v1/status/' . $id ) ) . '" data-avm-unavailable="' . esc_attr__( 'Opening status unavailable', 'apollo-venue-manager' ) . '">' . $html . '</div>';
}
add_shortcode( 'apollo_venue_status', __NAMESPACE__ . '\\status_shortcode' );

function register_status_route(): void {
	$route = array(
		'methods' => \WP_REST_Server::READABLE,
		'permission_callback' => '__return_true',
		'callback' => static function ( \WP_REST_Request $request ) {
			$html = status_markup( absint( $request['id'] ) );
			$response = new \WP_REST_Response( array( 'html' => $html ), '' === $html ? 404 : 200 );
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			return $response;
		},
	);
	register_rest_route( 'apolvema/v1', '/status/(?P<id>\d+)', $route );
	// Legacy, read-only route for previously cached frontend markup.
	register_rest_route( 'avm/v1', '/status/(?P<id>\d+)', $route );
}
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_status_route' );
