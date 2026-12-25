<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

function csv_schedule_parse( string $raw, string $kind ) {
	$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
	$lines = preg_split( '/\r\n|\n|\r/', trim( $raw ) );
	$header = array( 'weekly' === $kind ? 'day' : 'date', 'status', 'opens', 'closes', 'reopens', 'closes_again' );
	if ( str_getcsv( array_shift( $lines ) ?? '', ',', '"', '' ) !== $header ) {
		return new \WP_Error( 'apolvema_csv', __( 'Invalid CSV header. Use the downloadable template.', 'apollo-venue-manager' ) );
	}
	$out = array();
	$days = array_combine( array( 'monday','tuesday','wednesday','thursday','friday','saturday','sunday' ), array_keys( weekdays() ) );
	foreach ( $lines as $i => $line ) {
		if ( '' === trim( $line ) ) { continue; }
		$row = array_map( 'trim', str_getcsv( $line, ',', '"', '' ) );
		/* translators: %d: CSV line number. */
		$error = new \WP_Error( 'apolvema_csv', sprintf( __( 'Invalid or duplicate entry on CSV line %d.', 'apollo-venue-manager' ), $i + 2 ) );
		if ( count( $row ) !== 6 || count( $out ) >= 3660 ) { return $error; }
		list( $key, $status, $start, $end, $second_start, $second_end ) = $row;
		$status = strtolower( $status );
		if ( 'weekly' === $kind ) {
			$key = $days[strtolower( $key )] ?? strtolower( $key );
			if ( ! isset( weekdays()[$key] ) || isset( $out[$key] ) || ! in_array( $status, array( 'open','closed','unknown' ), true ) ) { return $error; }
			if ( 'open' !== $status && implode( '', array( $start,$end,$second_start,$second_end ) ) !== '' ) { return $error; }
			$entry = compact( 'status','start','end','second_start','second_end' );
			$test = normalize_hours( array_fill_keys( array_keys( weekdays() ), $entry ) );
			if ( null === $test ) { return $error; }
			$out[$key] = $test[$key];
		} else {
			if ( isset( $out[$key] ) || ! in_array( $status, array( 'open','closed' ), true ) ) { return $error; }
			if ( 'closed' === $status && implode( '', array( $start,$end,$second_start,$second_end ) ) !== '' ) { return $error; }
			$value = 'closed' === $status ? 'closed' : $start . '-' . $end . ( $second_start !== '' || $second_end !== '' ? ',' . $second_start . '-' . $second_end : '' );
			$parsed = parse_exceptions( $key . ' ' . $value );
			if ( null === $parsed || count( $parsed ) !== 1 ) { return $error; }
			$out += $parsed;
		}
	}
	if ( 'weekly' === $kind ) {
		$out = normalize_hours( $out );
		if ( null === $out ) { return new \WP_Error( 'apolvema_csv', __( 'Include all seven weekdays.', 'apollo-venue-manager' ) ); }
	}
	if ( ! $out ) { return new \WP_Error( 'apolvema_csv', __( 'The CSV contains no schedule entries.', 'apollo-venue-manager' ) ); }
	return $out;
}

function csv_schedule_controls( \WP_Post $post, string $kind ): void {
	if ( ! current_user_can( 'edit_post', $post->ID ) || 'auto-draft' === $post->post_status ) { return; }
	$url = add_query_arg( array( 'post_type'=>'apolvema_venue','page'=>'apolvema-support','tab'=>'csv','venue'=>$post->ID,'kind'=>$kind ), admin_url( 'edit.php' ) );
	echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'CSV import / export', 'apollo-venue-manager' ) . '</a> ' . esc_html__( 'Save any unsaved venue changes first.', 'apollo-venue-manager' ) . '</p>';
}


function csv_schedule_page(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only venue selection; capability checked and download or mutation requires nonce.
	$id = ( isset($_GET['venue']) && is_scalar($_GET['venue']) ? absint($_GET['venue']) : 0 );
	$kind = isset( $_GET['kind'] ) && 'special' === $_GET['kind'] ? 'special' : 'weekly';
	echo '<div class="avm-csv-tools">';
	echo '<h1>' . esc_html__( 'Schedule CSV', 'apollo-venue-manager' ) . '</h1>';
	if ( 'apolvema_venue' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		$search = isset($_GET['venue_search']) && is_string($_GET['venue_search']) ? sanitize_text_field(wp_unslash($_GET['venue_search'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$page = isset($_GET['venue_page']) && is_scalar($_GET['venue_page']) ? max(1,absint($_GET['venue_page'])) : 1;
		$query = new \WP_Query(array('post_type'=>'apolvema_venue','post_status'=>array('publish','draft','pending','private','future'),'posts_per_page'=>50,'paged'=>$page,'s'=>$search,'orderby'=>array('title'=>'ASC','ID'=>'ASC'),'perm'=>'editable'));
		$base = array('post_type'=>'apolvema_venue','page'=>'apolvema-support','tab'=>'csv','venue_search'=>$search);
		echo '<form method="get"><input type="hidden" name="post_type" value="apolvema_venue"><input type="hidden" name="page" value="apolvema-support"><input type="hidden" name="tab" value="csv"><label for="apolvema_venue_search">' . esc_html__('Search venues','apollo-venue-manager') . '</label> <input id="apolvema_venue_search" name="venue_search" value="' . esc_attr($search) . '"> <button class="button">' . esc_html__('Search','apollo-venue-manager') . '</button></form>';
		echo '<p>';
		if ($page > 1) { echo '<a class="button" href="' . esc_url(add_query_arg($base + array('venue_page'=>$page-1),admin_url('edit.php'))) . '">' . esc_html__('Previous','apollo-venue-manager') . '</a> '; }
		if ($page < $query->max_num_pages) { echo '<a class="button" href="' . esc_url(add_query_arg($base + array('venue_page'=>$page+1),admin_url('edit.php'))) . '">' . esc_html__('Next','apollo-venue-manager') . '</a>'; }
		echo '</p>';
		echo '<form method="get"><input type="hidden" name="post_type" value="apolvema_venue"><input type="hidden" name="page" value="apolvema-support"><input type="hidden" name="tab" value="csv"><p><label for="apolvema_csv_venue">' . esc_html__( 'Venue', 'apollo-venue-manager' ) . '</label> <select required id="apolvema_csv_venue" name="venue"><option value="">' . esc_html__( 'Select a venue', 'apollo-venue-manager' ) . '</option>';
		foreach ( $query->posts as $venue ) {
			if ( current_user_can( 'edit_post', $venue->ID ) ) { echo '<option value="' . esc_attr( $venue->ID ) . '">' . esc_html( $venue->post_title . ' (#' . $venue->ID . ')' ) . '</option>'; }
		}
		echo '</select></p><p><label for="apolvema_csv_kind">' . esc_html__( 'Schedule type', 'apollo-venue-manager' ) . '</label> <select id="apolvema_csv_kind" name="kind"><option value="weekly">' . esc_html__( 'Weekly hours', 'apollo-venue-manager' ) . '</option><option value="special">' . esc_html__( 'Special hours', 'apollo-venue-manager' ) . '</option></select></p><button class="button button-primary">' . esc_html__( 'Open CSV tools', 'apollo-venue-manager' ) . '</button></form></div>'; return;
	}
	$key = 'weekly' === $kind ? '_apolvema_hours' : '_apolvema_exceptions';
	$old = get_post_meta( $id, $key, true );
	$old = is_array( $old ) ? $old : array();
	$token = 'apolvema_csv_' . get_current_blog_id() . '_' . get_current_user_id() . '_' . $id . '_' . $kind;
	echo '<h2>' . esc_html( get_the_title( $id ) ) . ' — ' . esc_html( $kind ) . '</h2>';
	if ( isset( $_POST['apolvema_csv_action'] ) ) {
		check_admin_referer( $token );
		$action = is_string( $_POST['apolvema_csv_action'] ) ? sanitize_key( wp_unslash( $_POST['apolvema_csv_action'] ) ) : '';
		if ( 'preview' === $action ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload metadata is type checked, size bounded and verified with is_uploaded_file before reading.
			$f = $_FILES['apolvema_csv_file'] ?? array();
			$raw = isset( $f['tmp_name'], $f['size'], $f['error'] ) && is_string($f['tmp_name']) && is_int($f['size']) && UPLOAD_ERR_OK === $f['error'] && $f['size'] <= 1048576 && is_uploaded_file( $f['tmp_name'] ) ? file_get_contents( $f['tmp_name'], false, null, 0, 1048577 ) : false;
			$result = is_string( $raw ) && strlen( $raw ) <= 1048576 ? csv_schedule_parse( $raw, $kind ) : new \WP_Error( 'apolvema_csv', __( 'Choose a CSV file no larger than 1 MB.', 'apollo-venue-manager' ) );
			if ( is_wp_error( $result ) ) {
				delete_transient( $token );
				echo '<div class="notice notice-error"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
			} else {
				$merge = 'special' === $kind && 'replace' !== ( isset( $_POST['apolvema_csv_mode'] ) && is_string( $_POST['apolvema_csv_mode'] ) ? sanitize_key( wp_unslash( $_POST['apolvema_csv_mode'] ) ) : '' );
				$next = $merge ? array_replace( $old, $result ) : $result;
				if ( 'special' === $kind ) { ksort( $next ); }
				set_transient( $token, array( 'old'=>$old,'next'=>$next ), 600 );
				echo '<h3>' . esc_html__( 'Preview of complete resulting schedule', 'apollo-venue-manager' ) . '</h3><pre>' . esc_html( wp_json_encode( $next, JSON_PRETTY_PRINT ) ) . '</pre><form method="post">';
				wp_nonce_field( $token );
				echo '<button class="button button-primary" name="apolvema_csv_action" value="apply">' . esc_html__( 'Confirm and save schedule', 'apollo-venue-manager' ) . '</button></form>';
			}
		} elseif ( 'apply' === $action ) {
			$preview = get_transient( $token ); delete_transient( $token );
			$ok = is_array( $preview ) && $preview['old'] === $old && ( $preview['next'] === $old || false !== update_post_meta( $id, $key, $preview['next'], $old ) );
			echo '<div class="notice ' . ( $ok ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $ok ? __( 'Schedule saved.', 'apollo-venue-manager' ) : __( 'Preview expired, schedule changed or save failed. Upload again.', 'apollo-venue-manager' ) ) . '</p></div>';
		}
	}
	echo '<form method="post" enctype="multipart/form-data">';
	wp_nonce_field( $token );
	echo '<p><label for="apolvema_csv_file">' . esc_html__( 'CSV file (maximum 1 MB)', 'apollo-venue-manager' ) . '</label> <input required type="file" accept=".csv,text/csv" name="apolvema_csv_file" id="apolvema_csv_file"></p>';
	if ( 'special' === $kind ) {
		echo '<p><label><input type="radio" name="apolvema_csv_mode" value="merge" checked> ' . esc_html__( 'Merge dates', 'apollo-venue-manager' ) . '</label> <label><input type="radio" name="apolvema_csv_mode" value="replace"> ' . esc_html__( 'Replace all dates', 'apollo-venue-manager' ) . '</label></p>';
	}
	echo '<button class="button button-primary" name="apolvema_csv_action" value="preview">' . esc_html__( 'Validate and preview', 'apollo-venue-manager' ) . '</button></form>';
	foreach ( array( 'template'=>__( 'Download template', 'apollo-venue-manager' ), 'export'=>__( 'Export saved schedule', 'apollo-venue-manager' ) ) as $mode=>$label ) {
		$url = wp_nonce_url( add_query_arg( array( 'action'=>'apolvema_csv_download','venue'=>$id,'kind'=>$kind,'mode'=>$mode ), admin_url( 'admin-post.php' ) ), $token );
		echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
	}
	echo '<p><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html__( 'Return to venue', 'apollo-venue-manager' ) . '</a></p></div>';
}

function csv_schedule_download(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only venue selection; capability checked and download or mutation requires nonce.
	$id = ( isset($_GET['venue']) && is_scalar($_GET['venue']) ? absint($_GET['venue']) : 0 );
	$kind = isset( $_GET['kind'] ) && 'special' === $_GET['kind'] ? 'special' : 'weekly';
	if ( 'apolvema_venue' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) { wp_die( 'Forbidden', '', array( 'response'=>403 ) ); }
	check_admin_referer( 'apolvema_csv_' . get_current_blog_id() . '_' . get_current_user_id() . '_' . $id . '_' . $kind );
	$template = 'template' === ( isset( $_GET['mode'] ) && is_string( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : '' );
	$saved = get_post_meta( $id, 'weekly' === $kind ? '_apolvema_hours' : '_apolvema_exceptions', true );
	$saved = is_array( $saved ) ? $saved : array();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="venue-' . $kind . '.csv"' );
	$f = fopen( 'php://output', 'w' );
	fputcsv( $f, array( 'weekly' === $kind ? 'day' : 'date','status','opens','closes','reopens','closes_again' ), ',', '"', '' );
	if ( 'weekly' === $kind ) {
		$rows = ! $template ? normalize_hours( $saved ) : null;
		foreach ( weekdays() as $day=>$label ) {
			$r = $rows[$day] ?? array( 'status'=>'unknown' );
			fputcsv( $f, array( $day,$r['status'],$r['start'] ?? '',$r['end'] ?? '',$r['second_start'] ?? '',$r['second_end'] ?? '' ), ',', '"', '' );
		}
	} elseif ( ! $template ) {
		foreach ( $saved as $date=>$value ) {
			if ( ! is_string( $value ) || null === parse_exceptions( $date . ' ' . $value ) ) { continue; }
			$times = 'closed' === $value ? array() : preg_split( '/[-,]/', $value );
			fputcsv( $f, array_merge( array( $date,'closed' === $value ? 'closed' : 'open' ), array_pad( $times, 4, '' ) ), ',', '"', '' );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the HTTP output stream, not a filesystem file.
	fclose( $f ); exit;
}
add_action( 'admin_post_apolvema_csv_download', __NAMESPACE__ . '\\csv_schedule_download' );
