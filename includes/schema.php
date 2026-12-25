<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

function venue_schema( int $id ): string {
	if ( ! apply_filters( 'apollo_venue_manager_enable_schema', true, $id ) ) {
		return '';
	}
	$data = array( '@context' => 'https://schema.org', '@type' => 'Place', 'name' => get_the_title( $id ) );
	foreach ( array( 'address' => 'address', 'phone' => 'telephone', 'email' => 'email', 'website' => 'url' ) as $field => $property ) {
		$value = get_post_meta( $id, '_apolvema_' . $field, true );
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$data[ $property ] = $value;
		}
	}
	foreach ( array( 'facebook', 'instagram', 'linkedin', 'tiktok' ) as $field ) {
		$url = esc_url_raw( get_post_meta( $id, '_apolvema_' . $field, true ), array( 'http', 'https' ) );
		if ( '' !== $url ) {
			$data['sameAs'][] = $url;
		}
	}
	$days = array( 'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday' );
	$saved = get_post_meta( $id, '_apolvema_hours', true );
	$hours = is_array( $saved ) ? normalize_hours( $saved ) : null;
	foreach ( $hours ?? array() as $day => $row ) {
		if ( 'open' !== $row['status'] ) {
			continue;
		}
		$data['openingHoursSpecification'][] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . $days[ $day ], 'opens' => $row['start'], 'closes' => $row['end'] );
		if ( isset( $row['second_start'], $row['second_end'] ) ) {
			$data['openingHoursSpecification'][] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . $days[ $day ], 'opens' => $row['second_start'], 'closes' => $row['second_end'] );
		}
	}
	$exceptions = get_post_meta( $id, '_apolvema_exceptions', true );
	$today = ( new \DateTimeImmutable( 'now', venue_timezone( $id ) ) )->format( 'Y-m-d' );
	foreach ( is_array( $exceptions ) ? $exceptions : array() as $date => $value ) {
		if ( $date < $today || null === parse_exceptions( $date . ' ' . $value ) ) {
			continue;
		}
		foreach ( 'closed' === $value ? array( '00:00-00:00' ) : explode( ',', $value ) as $period ) {
			list( $opens, $closes ) = explode( '-', $period );
			$data['specialOpeningHoursSpecification'][] = array( '@type' => 'OpeningHoursSpecification', 'validFrom' => $date, 'validThrough' => $date, 'opens' => $opens, 'closes' => $closes );
		}
	}
	$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	return false === $json ? '' : '<script type="application/ld+json">' . $json . '</script>';
}
