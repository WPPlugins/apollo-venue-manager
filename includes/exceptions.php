<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

function exception_box(): void {
	add_meta_box( 'apolvema_exceptions', __( 'Special opening hours', 'apollo-venue-manager' ), __NAMESPACE__ . '\\exception_editor', 'apolvema_venue' );
}
add_action( 'add_meta_boxes_apolvema_venue', __NAMESPACE__ . '\\exception_box' );

function exception_editor( \WP_Post $post ): void {
	wp_nonce_field( 'apolvema_exceptions_save', 'apolvema_exceptions_nonce' );
	csv_schedule_controls( $post, 'special' );
	$zone = get_post_meta( $post->ID, '_apolvema_timezone', true );
	echo '<p><label for="apolvema_timezone">' . esc_html__( 'Venue timezone', 'apollo-venue-manager' ) . '</label><br><select id="apolvema_timezone" name="apolvema_timezone">';
	echo '<option value="">' . esc_html__( 'Use site timezone', 'apollo-venue-manager' ) . '</option>';
	foreach ( \DateTimeZone::listIdentifiers() as $name ) {
		echo '<option value="' . esc_attr( $name ) . '"' . selected( $zone, $name, false ) . '>' . esc_html( $name ) . '</option>';
	}
	echo '</select></p>';
	wp_enqueue_script( 'apolvema-exceptions', plugins_url( 'assets/exceptions.js', dirname( __DIR__ ) . '/apollo-venue-manager.php' ), array(), '1.0.1', true );
	echo '<p><label for="apolvema_exception_date">' . esc_html__( 'Special date', 'apollo-venue-manager' ) . '</label> <input type="date" id="apolvema_exception_date"></p>';
	echo '<p><label><input type="checkbox" id="apolvema_exception_closed"> ' . esc_html__( 'Closed all day', 'apollo-venue-manager' ) . '</label></p>';
	echo '<div id="apolvema_exception_periods">';
	foreach ( array( 'start' => __( 'Opening time', 'apollo-venue-manager' ), 'end' => __( 'Closing time', 'apollo-venue-manager' ), 'start2' => __( 'Second opening time (optional)', 'apollo-venue-manager' ), 'end2' => __( 'Second closing time (optional)', 'apollo-venue-manager' ) ) as $key => $label ) {
		echo '<p><label for="apolvema_exception_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label> <input type="time" id="apolvema_exception_' . esc_attr( $key ) . '" step="60"></p>';
	}
	echo '</div><p><button type="button" class="button" id="apolvema_add_exception">' . esc_html__( 'Add or replace date', 'apollo-venue-manager' ) . '</button></p><p id="apolvema_exception_status" role="status" aria-live="polite"></p><ul id="apolvema_exception_list"></ul>';
	wp_localize_script( 'apolvema-exceptions', 'apolvemaExceptions', array(
		'edit' => __( 'Edit', 'apollo-venue-manager' ), 'remove' => __( 'Delete', 'apollo-venue-manager' ), 'closed' => __( 'Closed all day', 'apollo-venue-manager' ),
		'invalid' => __( 'Choose a date and valid, non-overlapping opening periods.', 'apollo-venue-manager' ),
		'updated' => __( 'Override updated. Save the venue to apply changes.', 'apollo-venue-manager' ),
		'removed' => __( 'Override removed. Save the venue to restore regular hours.', 'apollo-venue-manager' ),
	) );
	$rows = get_post_meta( $post->ID, '_apolvema_exceptions', true );
	$rows = is_array( $rows ) ? $rows : array();
	$lines = array();
	foreach ( $rows as $date => $value ) {
		$lines[] = $date . ' ' . $value;
	}
	echo '<div id="apolvema_exception_raw"><p><label for="apolvema_exceptions_input">' . esc_html__( 'Date overrides (advanced text editor)', 'apollo-venue-manager' ) . '</label></p>';
	echo '<p>' . esc_html__( 'Use YYYY-MM-DD closed or YYYY-MM-DD HH:MM-HH:MM,HH:MM-HH:MM. Remove a line to restore regular hours.', 'apollo-venue-manager' ) . '</p>';
	echo '<textarea class="widefat" rows="8" id="apolvema_exceptions_input" name="apolvema_exceptions">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea></div>';
}

function parse_exceptions( string $raw ): ?array {
	$out = array();
	foreach ( preg_split( '/\R/', trim( $raw ) ) as $line ) {
		if ( '' === trim( $line ) ) {
			continue;
		}
		if ( ! preg_match( '/\A(\d{4})-(\d{2})-(\d{2})\s+(closed|[0-9:,-]+)\z/', trim( $line ), $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$date = $m[1] . '-' . $m[2] . '-' . $m[3];
		if ( isset( $out[ $date ] ) ) {
			return null;
		}
		if ( 'closed' !== $m[4] ) {
			$periods = explode( ',', $m[4] );
			if ( count( $periods ) > 2 ) {
				return null;
			}
			$previous = '';
			foreach ( $periods as $period ) {
				$parts = explode( '-', $period );
				if ( 2 !== count( $parts ) || ! valid_time( $parts[0] ) || ! valid_time( $parts[1] ) || $parts[0] >= $parts[1] || ( '' !== $previous && $parts[0] < $previous ) ) {
					return null;
				}
				$previous = $parts[1];
			}
		}
		$out[ $date ] = $m[4];
	}
	ksort( $out );
	return $out;
}

function save_exceptions( int $id ): void {
	if ( wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) || ! isset( $_POST['apolvema_exceptions_nonce'] ) || ! is_string( $_POST['apolvema_exceptions_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['apolvema_exceptions_nonce'] ) ), 'apolvema_exceptions_save' ) ) {
		return;
	}
	if ( ! isset( $_POST['apolvema_exceptions'], $_POST['apolvema_timezone'] ) || ! is_string( $_POST['apolvema_exceptions'] ) || ! is_string( $_POST['apolvema_timezone'] ) ) {
		return;
	}
	$zone = sanitize_text_field( wp_unslash( $_POST['apolvema_timezone'] ) );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict parser rejects malformed dates, periods and unexpected characters.
	$rows = parse_exceptions( wp_unslash( $_POST['apolvema_exceptions'] ) );
	if ( null === $rows || ( '' !== $zone && ! in_array( $zone, \DateTimeZone::listIdentifiers(), true ) ) ) {
		set_venue_validation_notice( $id, 'exceptions' );
		return;
	}
	update_post_meta( $id, '_apolvema_exceptions', $rows );
	update_post_meta( $id, '_apolvema_timezone', $zone );
}
add_action( 'save_post_apolvema_venue', __NAMESPACE__ . '\\save_exceptions' );

function exception_notice(): void {
	if ( take_venue_validation_notice( 'exceptions' ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Special hours were not saved. Check dates, duplicate entries, timezone and opening periods.', 'apollo-venue-manager' ) . '</p></div>';
	}
}
add_action( 'admin_notices', __NAMESPACE__ . '\\exception_notice' );

function venue_timezone( int $id ): \DateTimeZone {
	$zone = get_post_meta( $id, '_apolvema_timezone', true );
	return is_string( $zone ) && in_array( $zone, \DateTimeZone::listIdentifiers(), true ) ? new \DateTimeZone( $zone ) : wp_timezone();
}

function render_exceptions( int $id ): string {
	$rows = get_post_meta( $id, '_apolvema_exceptions', true );
	if ( ! is_array( $rows ) ) {
		return '';
	}
	$today = ( new \DateTimeImmutable( 'now', venue_timezone( $id ) ) )->format( 'Y-m-d' );
	$html = '';
	foreach ( $rows as $date => $value ) {
		if ( $date < $today ) {
			continue;
		}
		$html .= '<dt>' . esc_html( $date ) . '</dt><dd>' . esc_html( 'closed' === $value ? __( 'Closed', 'apollo-venue-manager' ) : $value ) . '</dd>';
	}
	return '' === $html ? '' : '<h3>' . esc_html__( 'Special opening hours (override weekly hours)', 'apollo-venue-manager' ) . '</h3><dl class="avm-exceptions">' . $html . '</dl>';
}
