<?php
namespace ApolloWeb\VenueManager;
defined( 'ABSPATH' ) || exit;

add_action( 'wp_abilities_api_categories_init', static function () {
	wp_register_ability_category( 'apollo-venue', array(
		'label' => __( 'Apollo Venue Manager', 'apollo-venue-manager' ),
		'description' => __( 'Manage venue schedules and maps.', 'apollo-venue-manager' ),
	) );
} );

function ability_venue_permission( $input ): bool {
	$id = is_array( $input ) ? absint( $input['venue_id'] ?? 0 ) : 0;
	return $id > 0 && 'apolvema_venue' === get_post_type( $id ) && current_user_can( 'edit_post', $id );
}

function ability_save_field( $input, string $field ) {
	if ( ! ability_venue_permission( $input ) ) {
		return new \WP_Error( 'apolvema_forbidden', __( 'Cannot edit venue.', 'apollo-venue-manager' ) );
	}
	$id = (int) $input['venue_id'];
	$value = rest_normalize_venue_field( $field, $input['value'] ?? null );
	if ( is_wp_error( $value ) ) { return $value; }
	$key = '_apolvema_' . $field;
	$old = get_post_meta( $id, $key, true );
	if ( 'map' === $field ) {
		$value['key'] = is_array( $old ) ? ( $old['key'] ?? '' ) : '';
	}
	if ( $old !== $value && false === update_post_meta( $id, $key, wp_slash( $value ) ) ) {
		return new \WP_Error( 'apolvema_save_failed', __( 'Venue field could not be saved.', 'apollo-venue-manager' ) );
	}
	return array( 'venue_id' => $id, 'saved' => true );
}

add_action( 'wp_abilities_api_init', static function () {
	$row = array( 'type'=>'object', 'required'=>array('status'), 'additionalProperties'=>false, 'properties'=>array(
		'status'=>array('type'=>'string','enum'=>array('open','closed','unknown')),
	) );
	foreach ( array('start','end','second_start','second_end') as $part ) {
		$row['properties'][$part] = array('type'=>'string','pattern'=>'^(?:[01][0-9]|2[0-3]):[0-5][0-9]$');
	}
	$days = array_keys( weekdays() );
	$definitions = array(
		'hours'=>array( __( 'Replace weekly hours', 'apollo-venue-manager' ), __( 'Replace all seven weekdays. Use mon through sun, status open/closed/unknown and HH:MM start/end with optional second_start/second_end.', 'apollo-venue-manager' ), array('type'=>'object','required'=>$days,'additionalProperties'=>false,'properties'=>array_fill_keys($days,$row)) ),
		'exceptions'=>array( __( 'Replace special hours', 'apollo-venue-manager' ), __( 'Replace all special dates with newline-separated YYYY-MM-DD closed or YYYY-MM-DD HH:MM-HH:MM entries. Optional second same-day interval separated by comma. Empty string clears dates.', 'apollo-venue-manager' ), array('type'=>'string','maxLength'=>20000) ),
		'map'=>array( __( 'Update venue map', 'apollo-venue-manager' ), __( 'Set map provider, coordinates and zoom without reading or changing API credentials.', 'apollo-venue-manager' ), array('type'=>'object','required'=>array('provider','lat','lng','zoom'),'additionalProperties'=>false,'properties'=>array(
			'provider'=>array('type'=>'string','enum'=>array('inherit','none','osm','google')),
			'lat'=>array('type'=>array('number','null'),'minimum'=>-85,'maximum'=>85),
			'lng'=>array('type'=>array('number','null'),'minimum'=>-180,'maximum'=>180),
			'zoom'=>array('type'=>array('integer','null'),'minimum'=>1,'maximum'=>19),
		)) ),
	);
	foreach ( $definitions as $field=>$definition ) {
		wp_register_ability( 'apollo-venue/set-' . $field, array(
			'label'=>$definition[0], 'description'=>$definition[1], 'category'=>'apollo-venue',
			'input_schema'=>array('type'=>'object','required'=>array('venue_id','value'),'additionalProperties'=>false,'properties'=>array('venue_id'=>array('type'=>'integer','minimum'=>1),'value'=>$definition[2])),
			'output_schema'=>array('type'=>'object','required'=>array('venue_id','saved'),'properties'=>array('venue_id'=>array('type'=>'integer'),'saved'=>array('type'=>'boolean'))),
			'permission_callback'=>__NAMESPACE__ . '\\ability_venue_permission',
			'execute_callback'=>static fn( $input ) => ability_save_field( $input, $field ),
			'meta'=>array('show_in_rest'=>true,'annotations'=>array('readonly'=>false,'destructive'=>true,'idempotent'=>true)),
		) );
	}
} );


/** Recompute the preview on import; bind confirmation to the user, input and saved schedule. */
function ability_csv_preview( $input, bool $apply = false ) {
	if ( ! ability_venue_permission( $input ) ) {
		return new \WP_Error( 'apolvema_forbidden', __( 'Cannot edit venue.', 'apollo-venue-manager' ) );
	}
	$id = (int) $input['venue_id'];
	$kind = $input['kind'] ?? '';
	$mode = $input['mode'] ?? '';
	$raw = $input['csv'] ?? null;
	if ( ! in_array( $kind, array('weekly','special'), true ) || ! in_array( $mode, array('merge','replace'), true ) || ( 'weekly' === $kind && 'replace' !== $mode ) || ! is_string( $raw ) || strlen( $raw ) > 1048576 ) {
		return new \WP_Error( 'apolvema_csv', __( 'Invalid CSV parameters. Weekly schedules require replace mode.', 'apollo-venue-manager' ) );
	}
	$parsed = csv_schedule_parse( $raw, $kind );
	if ( is_wp_error( $parsed ) ) { return $parsed; }
	$key = 'weekly' === $kind ? '_apolvema_hours' : '_apolvema_exceptions';
	$stored = get_post_meta( $id, $key, true );
	$old = is_array( $stored ) ? $stored : array();
	$next = 'merge' === $mode ? array_replace( $old, $parsed ) : $parsed;
	if ( 'special' === $kind ) {
		ksort( $next );
		$lines = array();
		foreach ( $next as $date=>$value ) {
			if ( ! is_string( $value ) ) { return new \WP_Error( 'apolvema_csv', __( 'Existing schedule is invalid. Review it before importing.', 'apollo-venue-manager' ) ); }
			$lines[] = $date . ' ' . $value;
		}
		if ( count( $next ) > 3660 || null === parse_exceptions( implode( "\n", $lines ) ) ) {
			return new \WP_Error( 'apolvema_csv', __( 'Resulting special schedule is invalid or exceeds 3660 dates.', 'apollo-venue-manager' ) );
		}
	}
	$hash = hash_hmac( 'sha256', serialize( array( get_current_blog_id(), get_current_user_id(), $id, $kind, $mode, $stored, $next ) ), wp_salt( 'nonce' ) );
	if ( ! $apply ) {
		return array( 'venue_id'=>$id, 'kind'=>$kind, 'mode'=>$mode, 'rows'=>count($next), 'schedule'=>$next, 'confirmation'=>$hash );
	}
	if ( ! is_string( $input['confirmation'] ?? null ) || ! hash_equals( $hash, $input['confirmation'] ) ) {
		return new \WP_Error( 'apolvema_csv_stale', __( 'Confirmation does not match the current schedule. Validate again.', 'apollo-venue-manager' ) );
	}
	if ( $stored !== $next && false === update_post_meta( $id, $key, wp_slash( $next ), $stored ) ) {
		return new \WP_Error( 'apolvema_save_failed', __( 'Schedule changed or could not be saved.', 'apollo-venue-manager' ) );
	}
	return array( 'venue_id'=>$id, 'saved'=>true, 'rows'=>count($next) );
}

add_action( 'wp_abilities_api_init', static function () {
	$properties = array(
		'venue_id'=>array('type'=>'integer','minimum'=>1),
		'kind'=>array('type'=>'string','enum'=>array('weekly','special')),
		'mode'=>array('type'=>'string','enum'=>array('merge','replace')),
		'csv'=>array('type'=>'string','maxLength'=>1048576),
	);
	foreach ( array(false,true) as $apply ) {
		$input = array('type'=>'object','additionalProperties'=>false,'required'=>array_keys($properties),'properties'=>$properties);
		if ( $apply ) {
			$input['required'][] = 'confirmation';
			$input['properties']['confirmation'] = array('type'=>'string','pattern'=>'^[a-f0-9]{64}$');
		}
		wp_register_ability( 'apollo-venue/' . ( $apply ? 'import-csv' : 'validate-csv' ), array(
			'label'=>$apply ? __( 'Import confirmed schedule CSV', 'apollo-venue-manager' ) : __( 'Validate schedule CSV', 'apollo-venue-manager' ),
			'description'=>$apply ? __( 'Apply the same CSV, kind and mode reviewed with validate-csv, using its confirmation after user approval. Revalidate if the schedule changes.', 'apollo-venue-manager' ) : __( 'Preview a comma-delimited CSV without writing. Weekly mode must be replace; special dates can merge or replace. Returns the resulting schedule and confirmation.', 'apollo-venue-manager' ),
			'category'=>'apollo-venue',
			'input_schema'=>$input,
			'output_schema'=>array('type'=>'object','additionalProperties'=>true),
			'permission_callback'=>__NAMESPACE__ . '\\ability_venue_permission',
			'execute_callback'=>static fn( $input ) => ability_csv_preview( $input, $apply ),
			'meta'=>array('show_in_rest'=>true,'annotations'=>array('readonly'=>!$apply,'destructive'=>$apply,'idempotent'=>!$apply)),
		) );
	}
} );


add_action( 'wp_abilities_api_init', static function () {
	$id_schema = array('type'=>'integer','minimum'=>1);
	$details = array();
	foreach ( array_merge( array_keys( fields() ), array('timezone') ) as $key ) {
		$details[$key] = array('type'=>'string','maxLength'=>4096);
	}
	$details['timezone']['enum'] = array_merge( array(''), \DateTimeZone::listIdentifiers() );
	$base = array('type'=>'object','additionalProperties'=>false);
	wp_register_ability( 'apollo-venue/create-venue', array(
		'label'=>__( 'Create draft venue', 'apollo-venue-manager' ),
		'description'=>__( 'Create a new unpublished venue with a title. Set details and hours separately.', 'apollo-venue-manager' ),
		'category'=>'apollo-venue',
		'input_schema'=>$base + array('required'=>array('title'),'properties'=>array('title'=>array('type'=>'string','minLength'=>1,'maxLength'=>200))),
		'output_schema'=>array('type'=>'object','properties'=>array('venue_id'=>$id_schema,'status'=>array('type'=>'string'))),
		'permission_callback'=>static function () {
			$type = get_post_type_object('apolvema_venue');
			return $type && current_user_can($type->cap->create_posts);
		},
		'execute_callback'=>static function ( $input ) {
			$type = get_post_type_object('apolvema_venue');
			if ( ! $type || ! current_user_can($type->cap->create_posts) ) { return new \WP_Error('apolvema_forbidden', 'Cannot create venue.'); }
			$title = sanitize_text_field($input['title']);
			if ( '' === $title ) { return new \WP_Error('apolvema_invalid_title', 'Venue title is required.'); }
			$id = wp_insert_post(wp_slash(array('post_type'=>'apolvema_venue','post_status'=>'draft','post_title'=>$title)), true);
			return is_wp_error($id) ? $id : array('venue_id'=>$id,'status'=>'draft');
		},
		'meta'=>array('show_in_rest'=>true,'annotations'=>array('readonly'=>false,'destructive'=>false,'idempotent'=>false)),
	) );
	wp_register_ability( 'apollo-venue/update-details', array(
		'label'=>__( 'Update venue contact details', 'apollo-venue-manager' ),
		'description'=>__( 'Update only supplied public contact fields and timezone. Empty strings clear fields. Does not publish the venue.', 'apollo-venue-manager' ),
		'category'=>'apollo-venue',
		'input_schema'=>$base + array('required'=>array('venue_id','details'),'properties'=>array('venue_id'=>$id_schema,'details'=>$base + array('properties'=>$details,'minProperties'=>1))),
		'output_schema'=>array('type'=>'object','additionalProperties'=>true),
		'permission_callback'=>__NAMESPACE__ . '\\ability_venue_permission',
		'execute_callback'=>static function ( $input ) use ( $details ) {
			if ( ! ability_venue_permission($input) ) { return new \WP_Error('apolvema_forbidden', 'Cannot edit venue.'); }
			$id = (int) $input['venue_id'];
			$clean = array();
			foreach ( $input['details'] as $key=>$value ) {
				if ( ! isset($details[$key]) || ! is_string($value) || strlen($value)>4096 ) { return new \WP_Error('apolvema_invalid_field', 'Invalid contact field.'); }
				if ( 'email' === $key && '' !== $value && ! is_email($value) ) { return new \WP_Error('apolvema_invalid_email', 'Invalid email.'); }
				if ( in_array($key,array('website','facebook','instagram','linkedin','tiktok'),true) && '' !== $value && ( ! filter_var($value,FILTER_VALIDATE_URL) || ! in_array(wp_parse_url($value,PHP_URL_SCHEME),array('http','https'),true) ) ) { return new \WP_Error('apolvema_invalid_url', 'Use a valid HTTP or HTTPS URL.'); }
				if ( 'timezone' === $key && '' !== $value && ! in_array($value,\DateTimeZone::listIdentifiers(),true) ) { return new \WP_Error('apolvema_invalid_timezone', 'Invalid timezone.'); }
				$clean[$key] = sanitize_meta('_apolvema_'.$key,$value,'post','apolvema_venue');
			}
			$saved = array(); $failed = array();
			foreach ( $clean as $key=>$value ) {
				$meta = '_apolvema_'.$key;
				if ( get_post_meta($id,$meta,true) === $value || false !== update_post_meta($id,$meta,wp_slash($value)) ) { $saved[] = $key; } else { $failed[] = $key; }
			}
			return array('venue_id'=>$id,'saved_fields'=>$saved,'failed_fields'=>$failed);
		},
		'meta'=>array('show_in_rest'=>true,'annotations'=>array('readonly'=>false,'destructive'=>true,'idempotent'=>true)),
	) );
	wp_register_ability( 'apollo-venue/get-status', array(
		'label'=>__( 'Get opening status', 'apollo-venue-manager' ),
		'description'=>__( 'Calculate current opening status and next scheduled change in the venue timezone.', 'apollo-venue-manager' ),
		'category'=>'apollo-venue',
		'input_schema'=>$base + array('required'=>array('venue_id'),'properties'=>array('venue_id'=>$id_schema)),
		'output_schema'=>array('type'=>'object','additionalProperties'=>true),
		'permission_callback'=>__NAMESPACE__ . '\\ability_venue_permission',
		'execute_callback'=>static function ( $input ) {
			if ( ! ability_venue_permission($input) ) { return new \WP_Error('apolvema_forbidden', 'Cannot edit venue.'); }
			$id = (int) $input['venue_id'];
			$weekly = get_post_meta($id,'_apolvema_hours',true);
			$special = get_post_meta($id,'_apolvema_exceptions',true);
			$zone = venue_timezone($id);
			$now = new \DateTimeImmutable('now',$zone);
			$result = calculate_status($now,is_array($weekly) ? (normalize_hours($weekly) ?? array()) : array(),is_array($special) ? $special : array());
			return array('venue_id'=>$id,'status'=>$result['status'],'timezone'=>$zone->getName(),'checked_at'=>$now->format(DATE_ATOM),'next_change'=>$result['change'] ? $result['change']->format(DATE_ATOM) : null);
		},
		'meta'=>array('show_in_rest'=>true,'annotations'=>array('readonly'=>true,'destructive'=>false,'idempotent'=>true)),
	) );
} );
