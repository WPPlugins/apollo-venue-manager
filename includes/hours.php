<?php
namespace ApolloWeb\VenueManager;

defined( 'ABSPATH' ) || exit;

function weekdays(): array {
	return array(
		'mon' => __( 'Monday', 'apollo-venue-manager' ),
		'tue' => __( 'Tuesday', 'apollo-venue-manager' ),
		'wed' => __( 'Wednesday', 'apollo-venue-manager' ),
		'thu' => __( 'Thursday', 'apollo-venue-manager' ),
		'fri' => __( 'Friday', 'apollo-venue-manager' ),
		'sat' => __( 'Saturday', 'apollo-venue-manager' ),
		'sun' => __( 'Sunday', 'apollo-venue-manager' ),
	);
}

function valid_time( $value ): bool {
	return is_string( $value ) && 1 === preg_match( '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $value );
}

/** Return null for invalid input, or a canonical weekly schedule. */
function normalize_hours( array $input ): ?array {
	$result = array();
	foreach ( weekdays() as $day => $label ) {
		$row = $input[ $day ] ?? null;
		if ( ! is_array( $row ) || ! in_array( $row['status'] ?? '', array( 'closed', 'open', 'unknown' ), true ) ) {
			return null;
		}
		$status = $row['status'];
		$result[ $day ] = array( 'status' => $status );
		if ( 'open' === $status ) {
			$start = $row['start'] ?? '';
			$end = $row['end'] ?? '';
			if ( ! valid_time( $start ) || ! valid_time( $end ) || $start === $end ) {
				return null;
			}
			$result[ $day ] += array( 'start' => $start, 'end' => $end );
			$second_start = $row['second_start'] ?? '';
			$second_end = $row['second_end'] ?? '';
			if ( '' !== $second_start || '' !== $second_end ) {
				if ( ! valid_time( $second_start ) || ! valid_time( $second_end ) || $second_start === $second_end || $end <= $start || $second_start < $end ) {
					return null;
				}
				$result[ $day ] += array( 'second_start' => $second_start, 'second_end' => $second_end );
			}
		}
	}
	return $result;
}

function hours_box(): void {
	add_meta_box( 'apolvema_hours', __( 'Weekly opening hours', 'apollo-venue-manager' ), __NAMESPACE__ . '\\render_hours_box', 'apolvema_venue' );
}
add_action( 'add_meta_boxes_apolvema_venue', __NAMESPACE__ . '\\hours_box' );

function render_hours_box( \WP_Post $post ): void {
	wp_nonce_field( 'apolvema_save_hours', 'apolvema_hours_nonce' );
	csv_schedule_controls( $post, 'weekly' );
	$saved = get_post_meta( $post->ID, '_apolvema_hours', true );
	$saved = is_array( $saved ) ? $saved : array();
	echo '<p>' . esc_html__( 'Use local venue time. An earlier closing time means the following day. Equal opening and closing times are not supported.', 'apollo-venue-manager' ) . '</p>';
	foreach ( weekdays() as $day => $label ) {
		$row = $saved[ $day ] ?? array();
		$prefix = 'apolvema_hours[' . $day . ']';
		echo '<fieldset><legend><strong>' . esc_html( $label ) . '</strong></legend>';
		echo '<label>' . esc_html__( 'Status', 'apollo-venue-manager' ) . ' <select name="' . esc_attr( $prefix . '[status]' ) . '">';
		foreach ( array( 'unknown' => __( 'Not specified', 'apollo-venue-manager' ), 'closed' => __( 'Closed', 'apollo-venue-manager' ), 'open' => __( 'Open', 'apollo-venue-manager' ) ) as $status => $text ) {
			echo '<option value="' . esc_attr( $status ) . '"' . selected( $row['status'] ?? 'unknown', $status, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></label> ';
		foreach ( array( 'start' => __( 'Opens', 'apollo-venue-manager' ), 'end' => __( 'Closes', 'apollo-venue-manager' ), 'second_start' => __( 'Reopens (optional)', 'apollo-venue-manager' ), 'second_end' => __( 'Closes again (optional)', 'apollo-venue-manager' ) ) as $key => $text ) {
			echo '<label>' . esc_html( $text ) . ' <input type="time" name="' . esc_attr( $prefix . '[' . $key . ']' ) . '" value="' . esc_attr( $row[ $key ] ?? '' ) . '"></label> ';
		}
		echo '</fieldset>';
	}
}

function save_hours( int $post_id ): void {
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	if ( ! isset( $_POST['apolvema_hours_nonce'] ) || ! is_string( $_POST['apolvema_hours_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['apolvema_hours_nonce'] ) ), 'apolvema_save_hours' ) ) {
		return;
	}
	if ( ! isset( $_POST['apolvema_hours'] ) || ! is_array( $_POST['apolvema_hours'] ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalizer validates every status and time and reconstructs the schedule.
	$hours = normalize_hours( wp_unslash( $_POST['apolvema_hours'] ) );
	if ( null === $hours ) {
		set_venue_validation_notice( $post_id, 'hours' );
		return;
	}
	update_post_meta( $post_id, '_apolvema_hours', $hours );
}
add_action( 'save_post_apolvema_venue', __NAMESPACE__ . '\\save_hours' );

function hours_notice(): void {
	if ( take_venue_validation_notice( 'hours' ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Opening hours were not saved. Check that each open period has two different valid times and that split periods do not overlap.', 'apollo-venue-manager' ) . '</p></div>';
	}
}
add_action( 'admin_notices', __NAMESPACE__ . '\\hours_notice' );

function render_hours( int $post_id ): string {
	$saved = get_post_meta( $post_id, '_apolvema_hours', true );
	$hours = is_array( $saved ) ? normalize_hours( $saved ) : null;
	if ( null === $hours ) {
		return '';
	}
	$html = '';
	foreach ( weekdays() as $day => $label ) {
		$row = $hours[ $day ];
		if ( 'unknown' === $row['status'] ) {
			continue;
		}
		$value = 'closed' === $row['status'] ? __( 'Closed', 'apollo-venue-manager' ) : $row['start'] . ' – ' . $row['end'];
		if ( 'open' === $row['status'] && $row['end'] < $row['start'] ) {
			$value .= ' ' . __( '(next day)', 'apollo-venue-manager' );
		}
		if ( isset( $row['second_start'], $row['second_end'] ) ) {
			$value .= ', ' . $row['second_start'] . ' – ' . $row['second_end'];
			if ( $row['second_end'] < $row['second_start'] ) {
				$value .= ' ' . __( '(next day)', 'apollo-venue-manager' );
			}
		}
		$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
	}
	return '' === $html ? '' : '<h3>' . esc_html__( 'Opening hours', 'apollo-venue-manager' ) . '</h3><dl class="avm-hours">' . $html . '</dl>';
}
