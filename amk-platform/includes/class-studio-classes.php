<?php
/**
 * AMK Studio REST API: class groups, masterclasses, term dates and holidays, registers.
 *
 * Every route uses AMK_Studio_API::perm(): logged in, REST nonce, manage_amk_classes, rate limit on changes.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Classes & attendance for AMK Studio.
 */
class AMK_Studio_Classes {

	const CAP       = 'manage_amk_classes';
	const MAX_PLACE = 200;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		$id  = '(?P<id>\d+)';
		$r   = WP_REST_Server::READABLE;
		$w   = WP_REST_Server::CREATABLE;
		$d   = WP_REST_Server::DELETABLE;
		$map = array(
			array( '/classes', $r, 'overview', '' ),
			array( '/classes/students', $r, 'students', '' ),
			array( '/classes/timetable', $r, 'timetable', '' ),
			array( '/groups', $w, 'create_group', 'write' ),
			array( '/groups/' . $id, $r, 'group', '' ),
			array( '/groups/' . $id, $w, 'update_group', 'write' ),
			array( '/groups/' . $id, $d, 'delete_group', 'write' ),
			array( '/groups/' . $id . '/restore', $w, 'restore_group', 'write' ),
			array( '/groups/' . $id . '/members', $w, 'member', 'write' ),
			array( '/masterclasses', $w, 'create_masterclass', 'write' ),
			array( '/masterclasses/' . $id, $r, 'masterclass', '' ),
			array( '/masterclasses/' . $id, $w, 'update_masterclass', 'write' ),
			array( '/masterclasses/' . $id, $d, 'delete_masterclass', 'write' ),
			array( '/masterclasses/' . $id . '/restore', $w, 'restore_masterclass', 'write' ),
			array( '/term', $w, 'save_term', 'write' ),
			array( '/register', $r, 'register', '' ),
			array( '/register', $w, 'save_register', 'write' ),
			array( '/attendance/export', $r, 'export', '' ),
		);
		foreach ( $map as $m ) {
			register_rest_route(
				AMK_Studio_API::NS,
				$m[0],
				array(
					'methods'             => $m[1],
					'callback'            => array( __CLASS__, $m[2] ),
					'permission_callback' => AMK_Studio_API::perm( self::CAP, $m[3] ),
				)
			);
		}
	}

	/* ---------------------------------------------------------------------
	 * Shapes
	 * ------------------------------------------------------------------- */

	/**
	 * Choice lists for the forms.
	 *
	 * @return array
	 */
	private static function options() {
		$status = AMK_CPTs::options( 'class_status' );
		return array(
			'subjects' => AMK_CPTs::options( 'subject' ),
			'years'    => AMK_CPTs::options( 'year' ),
			'days'     => AMK_CPTs::options( 'day' ),
			'statuses' => $status,
		);
	}

	/**
	 * Website label of a status.
	 *
	 * @param string $status open|filling|full.
	 * @return string
	 */
	private static function status_label( $status ) {
		$l = array(
			'open'    => __( 'Open', 'amk-platform' ),
			'filling' => __( 'Filling fast', 'amk-platform' ),
			'full'    => __( 'Full', 'amk-platform' ),
		);
		return isset( $l[ $status ] ) ? $l[ $status ] : '';
	}

	/**
	 * Pick a label from a list.
	 *
	 * @param string $list List key.
	 * @param string $key  Value.
	 * @return string
	 */
	private static function label( $list, $key ) {
		$o = AMK_CPTs::options( $list );
		return isset( $o[ $key ] ) ? $o[ $key ] : '';
	}

	/**
	 * A class group for the list.
	 *
	 * @param WP_Post $g Group.
	 * @return array
	 */
	public static function group_row( $g ) {
		$a     = AMK_LMS::class_availability( $g->ID );
		$set   = (string) get_post_meta( $g->ID, '_amk_status', true );
		$today = AMK_Attendance::today();
		$meets = AMK_Attendance::meets_on( $g->ID, $today );
		return array(
			'id'           => $g->ID,
			'title'        => $g->post_title,
			'subject'      => (string) get_post_meta( $g->ID, '_amk_subject', true ),
			'subjectLabel' => self::label( 'subject', (string) get_post_meta( $g->ID, '_amk_subject', true ) ),
			'year'         => (string) get_post_meta( $g->ID, '_amk_year', true ),
			'yearLabel'    => self::label( 'year', (string) get_post_meta( $g->ID, '_amk_year', true ) ),
			'day'          => (string) get_post_meta( $g->ID, '_amk_day', true ),
			'start'        => (string) get_post_meta( $g->ID, '_amk_start', true ),
			'end'          => (string) get_post_meta( $g->ID, '_amk_end', true ),
			'when'         => AMK_LMS::class_when( $g->ID ),
			'placesTotal'  => (string) get_post_meta( $g->ID, '_amk_places_total', true ),
			'placesTaken'  => (string) get_post_meta( $g->ID, '_amk_places_taken', true ),
			'taken'        => $a['taken'],
			'left'         => $a['left'],
			'total'        => $a['total'],
			'status'       => in_array( $set, array( 'open', 'filling', 'full' ), true ) ? $set : 'auto',
			'shown'        => $a['status'],
			'shownLabel'   => self::status_label( $a['status'] ),
			'meetUrl'      => (string) get_post_meta( $g->ID, '_amk_meeting_url', true ),
			'students'     => count( AMK_Attendance::members( $g->ID ) ),
			'attendance'   => AMK_Attendance::group_percent( $g->ID ),
			'today'        => $meets,
			'takenToday'   => $meets && AMK_Attendance::taken( $g->ID, $today ),
		);
	}

	/**
	 * Booked places of a masterclass (paid or on-hold orders).
	 *
	 * @param int $mc Masterclass.
	 * @return array name, email, order, status, date
	 */
	public static function attendees( $mc ) {
		global $wpdb;
		$pid = (int) get_post_meta( $mc, '_amk_product_id', true );
		if ( ! $pid || ! function_exists( 'wc_get_order' ) ) {
			return array();
		}
		$items = $wpdb->prefix . 'woocommerce_order_items';
		$meta  = $wpdb->prefix . 'woocommerce_order_itemmeta';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT i.order_id FROM {$items} i INNER JOIN {$meta} m ON m.order_item_id = i.order_item_id WHERE m.meta_key = '_product_id' AND m.meta_value = %s ORDER BY i.order_id DESC LIMIT 300", (string) $pid ) );
		$out  = array();
		$paid = array( 'processing', 'completed', 'on-hold' );
		foreach ( (array) $ids as $oid ) {
			$o = wc_get_order( (int) $oid );
			if ( ! $o || ! in_array( $o->get_status(), $paid, true ) ) {
				continue;
			}
			$name    = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
			$created = $o->get_date_created();
			$out[]   = array(
				'name'   => '' !== $name ? $name : __( 'No name given', 'amk-platform' ),
				'email'  => (string) $o->get_billing_email(),
				'order'  => (string) $o->get_order_number(),
				'status' => wc_get_order_status_name( $o->get_status() ),
				'date'   => $created ? wp_date( 'j M Y', $created->getTimestamp() ) : '',
			);
		}
		return $out;
	}

	/**
	 * A masterclass for the list.
	 *
	 * @param WP_Post $m      Masterclass.
	 * @param bool    $people With the attendee list.
	 * @return array
	 */
	public static function masterclass_row( $m, $people = false ) {
		$cap    = (int) get_post_meta( $m->ID, '_amk_capacity', true );
		$left   = AMK_Woo::masterclass_places_left( $m->ID );
		$booked = self::attendees( $m->ID );
		if ( null === $left && $cap > 0 ) {
			$left = max( 0, $cap - count( $booked ) );
		}
		if ( null !== $left && $cap <= 0 ) {
			$left = null; // No limit set.
		}
		$price = (string) get_post_meta( $m->ID, '_amk_price', true );
		$num   = (float) str_replace( array( '£', ',' ), '', $price );
		$row   = array(
			'id'          => $m->ID,
			'title'       => $m->post_title,
			'description' => (string) $m->post_excerpt,
			'date'        => (string) get_post_meta( $m->ID, '_amk_date', true ),
			'start'       => (string) get_post_meta( $m->ID, '_amk_start', true ),
			'end'         => (string) get_post_meta( $m->ID, '_amk_end', true ),
			'when'        => AMK_LMS::masterclass_when( $m->ID ),
			'price'       => '' === $price ? '' : ( floor( $num ) === $num ? (string) (int) $num : number_format( $num, 2, '.', '' ) ),
			'priceText'   => AMK_Woo::masterclass_price( $m->ID ),
			'capacity'    => $cap ? (string) $cap : '',
			'left'        => $left,
			'soldOut'     => null !== $left && 0 === $left,
			'booked'      => count( $booked ),
			'shown'       => 'publish' === $m->post_status,
			'past'        => ! AMK_LMS::masterclass_bookable( $m->ID ),
		);
		if ( $people ) {
			$row['attendees'] = $booked;
		}
		return $row;
	}

	/**
	 * Term dates and holidays.
	 *
	 * @return array
	 */
	private static function term() {
		$fmt = function ( $d ) {
			return $d ? wp_date( 'j F Y', strtotime( $d . ' 12:00' ) ) : '';
		};
		$out = array(
			'name'      => (string) amk_setting( 'term_name' ),
			'start'     => AMK_Attendance::date( amk_setting( 'term_start' ) ),
			'end'       => AMK_Attendance::date( amk_setting( 'term_end' ) ),
			'breaks'    => AMK_Attendance::breaks(),
		);
		$out['startText'] = $fmt( $out['start'] );
		$out['endText']   = $fmt( $out['end'] );
		return $out;
	}

	/**
	 * A class group, or an error.
	 *
	 * @param int  $id      Group.
	 * @param bool $trashed Allow trashed (restore).
	 * @return WP_Post|WP_Error
	 */
	private static function group_of( $id, $trashed = false ) {
		$g = get_post( (int) $id );
		if ( ! $g || 'amk_class_group' !== $g->post_type || ( ! $trashed && 'trash' === $g->post_status ) ) {
			return new WP_Error( 'amk_missing', __( 'That class group could not be found. It may have been deleted.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		return $g;
	}

	/**
	 * A masterclass, or an error.
	 *
	 * @param int  $id      Masterclass.
	 * @param bool $trashed Allow trashed (restore).
	 * @return WP_Post|WP_Error
	 */
	private static function masterclass_of( $id, $trashed = false ) {
		$m = get_post( (int) $id );
		if ( ! $m || 'amk_masterclass' !== $m->post_type || ( ! $trashed && 'trash' === $m->post_status ) ) {
			return new WP_Error( 'amk_missing', __( 'That masterclass could not be found. It may have been deleted.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		return $m;
	}

	/**
	 * Masterclasses: upcoming (soonest first) and past (latest first).
	 *
	 * @return array upcoming, past
	 */
	private static function masterclass_lists() {
		$all      = get_posts(
			array(
				'post_type'      => 'amk_masterclass',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 200,
				'meta_key'       => '_amk_date', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
			)
		);
		$upcoming = array();
		$past     = array();
		foreach ( $all as $m ) {
			$row = self::masterclass_row( $m );
			if ( $row['past'] ) {
				array_unshift( $past, $row );
			} else {
				$upcoming[] = $row;
			}
		}
		// Masterclasses with no date yet.
		$undated = get_posts(
			array(
				'post_type'      => 'amk_masterclass',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 50,
				'meta_query'     => array( array( 'key' => '_amk_date', 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $undated as $m ) {
			$row         = self::masterclass_row( $m );
			$row['past'] = false;
			$upcoming[]  = $row;
		}
		return array( $upcoming, array_slice( $past, 0, 20 ) );
	}

	/* ---------------------------------------------------------------------
	 * Overview
	 * ------------------------------------------------------------------- */

	/**
	 * GET /classes.
	 *
	 * @return WP_REST_Response
	 */
	public static function overview() {
		$groups = array();
		foreach ( AMK_LMS::class_groups() as $g ) {
			$groups[] = self::group_row( $g );
		}
		list( $upcoming, $past ) = self::masterclass_lists();
		$due                     = array();
		foreach ( AMK_Attendance::due_today() as $g ) {
			$due[] = array(
				'id'    => $g->ID,
				'title' => $g->post_title,
				'when'  => AMK_LMS::class_when( $g->ID ),
			);
		}
		$today = AMK_Attendance::today();
		return rest_ensure_response(
			array(
				'groups'        => $groups,
				'masterclasses' => array(
					'upcoming' => $upcoming,
					'past'     => $past,
				),
				'term'          => self::term(),
				'due'           => $due,
				'today'         => $today,
				'todayText'     => wp_date( 'l j F', strtotime( $today . ' 12:00' ) ),
				'todayReason'   => AMK_Attendance::no_class_reason( $today ),
				'options'       => self::options(),
				'woo'           => class_exists( 'WooCommerce' ),
				'pageUrl'       => esc_url_raw( amk_page_url( 'classes', 'timetable' ) ),
			)
		);
	}

	/**
	 * The Home "needs your attention" item, or null.
	 *
	 * @return array|null
	 */
	public static function attention() {
		$due = AMK_Attendance::due_today();
		if ( ! $due ) {
			return null;
		}
		$n = count( $due );
		return array(
			'tone'   => 'gold',
			/* translators: %d: number of classes */
			'title'  => sprintf( _n( '%d class today without attendance taken', '%d classes today without attendance taken', $n, 'amk-platform' ), $n ),
			'detail' => implode( ', ', wp_list_pluck( $due, 'post_title' ) ),
			'action' => __( 'Take the register', 'amk-platform' ),
			'route'  => 'classes/register/' . $due[0]->ID . '/' . AMK_Attendance::today(),
		);
	}

	/**
	 * GET /classes/students?search=&group=: students to add to a group.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function students( $req ) {
		$search = mb_substr( sanitize_text_field( (string) $req->get_param( 'search' ) ), 0, 80 );
		$group  = absint( $req->get_param( 'group' ) );
		$args   = array(
			'role__in' => array( 'amk_student', 'amk_free' ),
			'number'   => 60,
			'orderby'  => 'display_name',
			'order'    => 'ASC',
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'display_name', 'user_email', 'user_login' );
		}
		$out = array();
		foreach ( get_users( $args ) as $u ) {
			if ( ! AMK_Students::manageable( $u->ID ) || AMK_Access::is_parent( $u->ID ) ) {
				continue;
			}
			$groups = AMK_Access::groups_of( $u->ID );
			$titles = array();
			foreach ( $groups as $gid ) {
				if ( 'publish' === get_post_status( $gid ) ) {
					$titles[] = get_the_title( $gid );
				}
			}
			$out[] = array(
				'id'       => $u->ID,
				'name'     => $u->display_name,
				'email'    => $u->user_email,
				'initials' => AMK_Studio_People::initials( $u->display_name ),
				'groups'   => $titles,
				'inGroup'  => $group && in_array( $group, $groups, true ),
				'enrolled' => AMK_Access::is_student( $u->ID ),
			);
			if ( count( $out ) >= 20 ) {
				break;
			}
		}
		return rest_ensure_response( array( 'students' => $out ) );
	}

	/**
	 * GET /classes/timetable: what the website's timetable shows.
	 *
	 * @return WP_REST_Response
	 */
	public static function timetable() {
		$rows = array();
		foreach ( AMK_LMS::class_groups() as $g ) {
			$a      = AMK_LMS::class_availability( $g->ID );
			$rows[] = array(
				'title'  => $g->post_title,
				'year'   => self::label( 'year', (string) get_post_meta( $g->ID, '_amk_year', true ) ),
				'day'    => self::label( 'day', (string) get_post_meta( $g->ID, '_amk_day', true ) ),
				'time'   => AMK_LMS::time_range( get_post_meta( $g->ID, '_amk_start', true ), get_post_meta( $g->ID, '_amk_end', true ) ),
				'status' => $a['status'],
				'label'  => self::status_label( $a['status'] ),
				'action' => 'full' === $a['status'] ? __( 'Join waitlist', 'amk-platform' ) : __( 'Request a place', 'amk-platform' ),
			);
		}
		$mcs = array();
		foreach ( AMK_LMS::upcoming_masterclasses( 6 ) as $m ) {
			$row   = self::masterclass_row( $m );
			$mcs[] = array(
				'title'   => $row['title'],
				'when'    => $row['when'],
				'price'   => $row['priceText'],
				'soldOut' => $row['soldOut'],
				'left'    => $row['left'],
			);
		}
		return rest_ensure_response(
			array(
				'rows'          => $rows,
				'masterclasses' => $mcs,
				'term'          => self::term(),
				'pageUrl'       => esc_url_raw( amk_page_url( 'classes', 'timetable' ) ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Class groups
	 * ------------------------------------------------------------------- */

	/**
	 * A HH:MM time, or ''.
	 *
	 * @param mixed $t Time.
	 * @return string
	 */
	private static function time( $t ) {
		$t = trim( (string) $t );
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $t ) ? $t : '';
	}

	/**
	 * Check a class group form.
	 *
	 * @param array $p Params.
	 * @return array|WP_Error
	 */
	private static function group_fields( $p ) {
		$o     = self::options();
		$title = mb_substr( trim( sanitize_text_field( isset( $p['title'] ) ? (string) $p['title'] : '' ) ), 0, 120 );
		if ( '' === $title ) {
			return AMK_Studio_API::invalid( 'title', __( 'Give the class a name, e.g. "GCSE English Language — Year 11".', 'amk-platform' ) );
		}
		$subject = isset( $p['subject'] ) ? sanitize_key( (string) $p['subject'] ) : '';
		$year    = isset( $p['year'] ) ? sanitize_key( (string) $p['year'] ) : '';
		$day     = isset( $p['day'] ) ? sanitize_key( (string) $p['day'] ) : '';
		if ( ! isset( $o['days'][ $day ] ) ) {
			return AMK_Studio_API::invalid( 'day', __( 'Choose the day of the class.', 'amk-platform' ) );
		}
		$start = self::time( isset( $p['start'] ) ? $p['start'] : '' );
		$end   = self::time( isset( $p['end'] ) ? $p['end'] : '' );
		if ( ! $start ) {
			return AMK_Studio_API::invalid( 'start', __( 'Choose the start time.', 'amk-platform' ) );
		}
		if ( isset( $p['end'] ) && '' !== trim( (string) $p['end'] ) && ! $end ) {
			return AMK_Studio_API::invalid( 'end', __( 'Choose the end time.', 'amk-platform' ) );
		}
		if ( $end && $end <= $start ) {
			return AMK_Studio_API::invalid( 'end', __( 'The end time must be after the start time.', 'amk-platform' ) );
		}
		$total = isset( $p['placesTotal'] ) ? trim( (string) $p['placesTotal'] ) : '';
		if ( '' !== $total && ( ! ctype_digit( $total ) || (int) $total > self::MAX_PLACE ) ) {
			/* translators: %d: most places */
			return AMK_Studio_API::invalid( 'placesTotal', sprintf( __( 'Places must be a whole number from 0 to %d.', 'amk-platform' ), self::MAX_PLACE ) );
		}
		$taken = isset( $p['placesTaken'] ) ? trim( (string) $p['placesTaken'] ) : '';
		if ( '' !== $taken && ( ! ctype_digit( $taken ) || (int) $taken > self::MAX_PLACE ) ) {
			/* translators: %d: most places */
			return AMK_Studio_API::invalid( 'placesTaken', sprintf( __( 'Places taken must be a whole number from 0 to %d, or empty.', 'amk-platform' ), self::MAX_PLACE ) );
		}
		if ( '' !== $taken && '' !== $total && (int) $taken > (int) $total ) {
			return AMK_Studio_API::invalid( 'placesTaken', __( 'Places taken can\'t be more than the places in total.', 'amk-platform' ) );
		}
		$status = isset( $p['status'] ) ? sanitize_key( (string) $p['status'] ) : 'auto';
		if ( ! isset( $o['statuses'][ $status ] ) ) {
			$status = 'auto';
		}
		$url = isset( $p['meetUrl'] ) ? trim( (string) $p['meetUrl'] ) : '';
		if ( '' !== $url ) {
			$clean = esc_url_raw( $url, array( 'https' ) );
			$host  = (string) wp_parse_url( $clean, PHP_URL_HOST );
			if ( '' === $clean || 0 !== strpos( $clean, 'https://' ) || ! filter_var( $clean, FILTER_VALIDATE_URL ) || false === strpos( $host, '.' ) ) {
				return AMK_Studio_API::invalid( 'meetUrl', __( 'The class link must be a full web address starting with https://, e.g. https://meet.google.com/abc-defg-hij.', 'amk-platform' ) );
			}
			$url = $clean;
		}
		return array(
			'title'             => $title,
			'_amk_subject'      => isset( $o['subjects'][ $subject ] ) ? $subject : '',
			'_amk_year'         => isset( $o['years'][ $year ] ) ? $year : '',
			'_amk_day'          => $day,
			'_amk_start'        => $start,
			'_amk_end'          => $end,
			'_amk_places_total' => '' === $total ? '' : (string) (int) $total,
			'_amk_places_taken' => '' === $taken ? '' : (string) (int) $taken,
			'_amk_status'       => $status,
			'_amk_meeting_url'  => $url,
		);
	}

	/**
	 * Save group meta.
	 *
	 * @param int   $id Group.
	 * @param array $f  Fields.
	 */
	private static function apply_group( $id, $f ) {
		foreach ( $f as $k => $v ) {
			if ( 'title' === $k ) {
				continue;
			}
			if ( '' === $v ) {
				delete_post_meta( $id, $k );
			} else {
				update_post_meta( $id, $k, $v );
			}
		}
	}

	/**
	 * GET /groups/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function group( $req ) {
		$g = self::group_of( $req['id'] );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$row     = self::group_row( $g );
		$members = array();
		foreach ( AMK_Attendance::members( $g->ID ) as $uid ) {
			$u = get_userdata( $uid );
			if ( ! $u ) {
				continue;
			}
			$s         = AMK_Attendance::summary( $uid, 1 );
			$members[] = array(
				'id'         => $uid,
				'name'       => $u->display_name,
				'email'      => $u->user_email,
				'initials'   => AMK_Studio_People::initials( $u->display_name ),
				'attendance' => $s ? $s['percent'] : null,
				'enrolled'   => AMK_Access::is_student( $uid ),
			);
		}
		$row['members'] = $members;
		$row['dates']   = self::dates( $g->ID );
		return rest_ensure_response( $row );
	}

	/**
	 * Recent class dates of a group, with whether the register was taken.
	 *
	 * @param int $gid Group.
	 * @return array
	 */
	private static function dates( $gid ) {
		$out = array();
		foreach ( AMK_Attendance::recent_dates( $gid, 6 ) as $d ) {
			$out[] = array(
				'date'  => $d,
				'text'  => wp_date( 'D j M', strtotime( $d . ' 12:00' ) ),
				'taken' => AMK_Attendance::taken( $gid, $d ),
			);
		}
		return $out;
	}

	/**
	 * POST /groups.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_group( $req ) {
		$f = self::group_fields( (array) $req->get_json_params() );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$last = get_posts(
			array(
				'post_type'      => 'amk_class_group',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'menu_order',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		$id   = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => 'amk_class_group',
					'post_title'  => $f['title'],
					'post_status' => 'publish',
					'menu_order'  => $last ? (int) get_post_field( 'menu_order', $last[0] ) + 1 : 1,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'amk_save', __( 'The class group could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		self::apply_group( $id, $f );
		return self::group( array( 'id' => $id ) );
	}

	/**
	 * POST /groups/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_group( $req ) {
		$g = self::group_of( $req['id'] );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$f = self::group_fields( (array) $req->get_json_params() );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		if ( $f['title'] !== $g->post_title ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'         => $g->ID,
						'post_title' => $f['title'],
					)
				)
			);
		}
		self::apply_group( $g->ID, $f );
		return self::group( array( 'id' => $g->ID ) );
	}

	/**
	 * DELETE /groups/{id}: to the bin (undo: restore). Students keep their accounts.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_group( $req ) {
		$g = self::group_of( $req['id'] );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		wp_trash_post( $g->ID );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST /groups/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_group( $req ) {
		$g = self::group_of( $req['id'], true );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		if ( 'trash' === $g->post_status ) {
			AMK_Studio_API::untrash( $g->ID );
		}
		return rest_ensure_response( array( 'restored' => true ) );
	}

	/**
	 * POST /groups/{id}/members {user, add}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function member( $req ) {
		$g = self::group_of( $req['id'] );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		if ( 'publish' !== $g->post_status ) {
			return AMK_Studio_API::invalid( 'user', __( 'Students can only be added to a class group that is live.', 'amk-platform' ) );
		}
		$uid = absint( $req->get_param( 'user' ) );
		$add = rest_sanitize_boolean( $req->get_param( 'add' ) );
		if ( ! $uid || ! AMK_Students::manageable( $uid ) || AMK_Access::is_parent( $uid ) ) {
			return new WP_Error( 'amk_missing', __( 'That student could not be found. The account may have been removed.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		AMK_Attendance::set_member( $g->ID, $uid, $add );
		return self::group( array( 'id' => $g->ID ) );
	}

	/* ---------------------------------------------------------------------
	 * Masterclasses
	 * ------------------------------------------------------------------- */

	/**
	 * Check a masterclass form.
	 *
	 * @param array $p Params.
	 * @return array|WP_Error
	 */
	private static function masterclass_fields( $p ) {
		$title = mb_substr( trim( sanitize_text_field( isset( $p['title'] ) ? (string) $p['title'] : '' ) ), 0, 120 );
		if ( '' === $title ) {
			return AMK_Studio_API::invalid( 'title', __( 'Give the masterclass a title.', 'amk-platform' ) );
		}
		$date = AMK_Attendance::date( isset( $p['date'] ) ? $p['date'] : '' );
		if ( ! $date ) {
			return AMK_Studio_API::invalid( 'date', __( 'Choose the date.', 'amk-platform' ) );
		}
		$start = self::time( isset( $p['start'] ) ? $p['start'] : '' );
		$end   = self::time( isset( $p['end'] ) ? $p['end'] : '' );
		if ( ! $start ) {
			return AMK_Studio_API::invalid( 'start', __( 'Choose the start time.', 'amk-platform' ) );
		}
		if ( isset( $p['end'] ) && '' !== trim( (string) $p['end'] ) && ! $end ) {
			return AMK_Studio_API::invalid( 'end', __( 'Choose the end time.', 'amk-platform' ) );
		}
		if ( $end && $end <= $start ) {
			return AMK_Studio_API::invalid( 'end', __( 'The end time must be after the start time.', 'amk-platform' ) );
		}
		$price = str_replace( array( '£', ',', ' ' ), '', isset( $p['price'] ) ? (string) $p['price'] : '' );
		if ( '' === $price || ! preg_match( '/^\d{1,5}(\.\d{1,2})?$/', $price ) ) {
			return AMK_Studio_API::invalid( 'price', __( 'Type the price in pounds, e.g. 25 or 25.50. Type 0 for a free masterclass.', 'amk-platform' ) );
		}
		$cap = isset( $p['capacity'] ) ? trim( (string) $p['capacity'] ) : '';
		if ( '' !== $cap && ( ! ctype_digit( $cap ) || (int) $cap > 500 ) ) {
			return AMK_Studio_API::invalid( 'capacity', __( 'Places must be a whole number up to 500. Leave it empty for no limit.', 'amk-platform' ) );
		}
		$desc = isset( $p['description'] ) ? sanitize_textarea_field( (string) $p['description'] ) : '';
		if ( mb_strlen( $desc ) > 600 ) {
			return AMK_Studio_API::invalid( 'description', __( 'Keep the description under 600 characters.', 'amk-platform' ) );
		}
		return array(
			'title'         => $title,
			'excerpt'       => $desc,
			'status'        => ( ! isset( $p['shown'] ) || rest_sanitize_boolean( $p['shown'] ) ) ? 'publish' : 'draft',
			'_amk_date'     => $date,
			'_amk_start'    => $start,
			'_amk_end'      => $end,
			'_amk_price'    => (float) $price === floor( (float) $price ) ? (string) (int) $price : number_format( (float) $price, 2, '.', '' ),
			'_amk_capacity' => '' === $cap ? '' : (string) (int) $cap,
		);
	}

	/**
	 * Save a masterclass and keep its booking product in step.
	 *
	 * @param int   $id Masterclass (0 = new).
	 * @param array $f  Fields.
	 * @return int|WP_Error
	 */
	private static function save_masterclass( $id, $f ) {
		$args = array(
			'post_type'    => 'amk_masterclass',
			'post_title'   => $f['title'],
			'post_excerpt' => $f['excerpt'],
			'post_status'  => $f['status'],
		);
		if ( $id ) {
			$args['ID'] = $id;
			$res        = wp_update_post( wp_slash( $args ), true );
		} else {
			$res = wp_insert_post( wp_slash( $args ), true );
		}
		if ( is_wp_error( $res ) || ! $res ) {
			return new WP_Error( 'amk_save', __( 'The masterclass could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		foreach ( $f as $k => $v ) {
			if ( 0 !== strpos( $k, '_amk_' ) ) {
				continue;
			}
			if ( '' === $v ) {
				delete_post_meta( $res, $k );
			} else {
				update_post_meta( $res, $k, $v );
			}
		}
		do_action( 'amk_meta_saved', (int) $res, get_post( $res ) );
		return (int) $res;
	}

	/**
	 * GET /masterclasses/{id}.
	 *
	 * @param WP_REST_Request|array $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function masterclass( $req ) {
		$m = self::masterclass_of( $req['id'] );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		return rest_ensure_response( self::masterclass_row( $m, true ) );
	}

	/**
	 * POST /masterclasses.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_masterclass( $req ) {
		$f = self::masterclass_fields( (array) $req->get_json_params() );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		if ( $f['_amk_date'] < AMK_Attendance::today() ) {
			return AMK_Studio_API::invalid( 'date', __( 'Choose a date that is still to come.', 'amk-platform' ) );
		}
		$id = self::save_masterclass( 0, $f );
		return is_wp_error( $id ) ? $id : self::masterclass( array( 'id' => $id ) );
	}

	/**
	 * POST /masterclasses/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_masterclass( $req ) {
		$m = self::masterclass_of( $req['id'] );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		$f = self::masterclass_fields( (array) $req->get_json_params() );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$id = self::save_masterclass( $m->ID, $f );
		return is_wp_error( $id ) ? $id : self::masterclass( array( 'id' => $id ) );
	}

	/**
	 * DELETE /masterclasses/{id}: to the bin, and its booking product stops selling (undo: restore).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_masterclass( $req ) {
		$m = self::masterclass_of( $req['id'] );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		wp_trash_post( $m->ID );
		$pid = (int) get_post_meta( $m->ID, '_amk_product_id', true );
		if ( $pid && 'publish' === get_post_status( $pid ) ) {
			wp_update_post(
				array(
					'ID'          => $pid,
					'post_status' => 'draft',
				)
			);
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST /masterclasses/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_masterclass( $req ) {
		$m = self::masterclass_of( $req['id'], true );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		if ( 'trash' === $m->post_status ) {
			AMK_Studio_API::untrash( $m->ID );
			do_action( 'amk_meta_saved', $m->ID, get_post( $m->ID ) );
		}
		return rest_ensure_response( array( 'restored' => true ) );
	}

	/* ---------------------------------------------------------------------
	 * Term dates and holidays
	 * ------------------------------------------------------------------- */

	/**
	 * POST /term {name, start, end, breaks}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_term( $req ) {
		$p     = (array) $req->get_json_params();
		$name  = mb_substr( trim( sanitize_text_field( isset( $p['name'] ) ? (string) $p['name'] : '' ) ), 0, 60 );
		$start = AMK_Attendance::date( isset( $p['start'] ) ? $p['start'] : '' );
		$end   = AMK_Attendance::date( isset( $p['end'] ) ? $p['end'] : '' );
		if ( '' === $name ) {
			return AMK_Studio_API::invalid( 'name', __( 'Give the term a name, e.g. "Spring Term 2027".', 'amk-platform' ) );
		}
		if ( ! $start ) {
			return AMK_Studio_API::invalid( 'start', __( 'Choose the first day of term.', 'amk-platform' ) );
		}
		if ( ! $end ) {
			return AMK_Studio_API::invalid( 'end', __( 'Choose the last day of term.', 'amk-platform' ) );
		}
		if ( $end < $start ) {
			return AMK_Studio_API::invalid( 'end', __( 'The last day of term is before the first day.', 'amk-platform' ) );
		}
		$breaks = AMK_Attendance::sanitize_breaks( isset( $p['breaks'] ) ? $p['breaks'] : array() );
		if ( is_wp_error( $breaks ) ) {
			return $breaks;
		}
		AMK_Settings::update(
			array(
				'term_name'  => $name,
				'term_start' => $start,
				'term_end'   => $end,
			)
		);
		AMK_Attendance::save_breaks( $breaks );
		return rest_ensure_response( self::term() );
	}

	/* ---------------------------------------------------------------------
	 * Registers
	 * ------------------------------------------------------------------- */

	/**
	 * GET /register?group=&date=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function register( $req ) {
		$g = self::group_of( $req->get_param( 'group' ) );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$date = AMK_Attendance::date( $req->get_param( 'date' ) );
		if ( ! $date ) {
			$dates = AMK_Attendance::recent_dates( $g->ID, 1 );
			$date  = $dates ? $dates[0] : AMK_Attendance::today();
		}
		$reason = AMK_Attendance::no_class_reason( $date );
		$day    = (string) get_post_meta( $g->ID, '_amk_day', true );
		$usual  = '' === $reason && AMK_Attendance::meets_on( $g->ID, $date );
		if ( '' === $reason && ! $usual && $day ) {
			/* translators: %s: day of the week */
			$reason = sprintf( __( 'This group usually meets on %s. You can still take a register for an extra or moved class.', 'amk-platform' ), self::label( 'day', $day ) );
		}
		return rest_ensure_response(
			array(
				'group'    => array(
					'id'    => $g->ID,
					'title' => $g->post_title,
					'when'  => AMK_LMS::class_when( $g->ID ),
				),
				'date'     => $date,
				'dateText' => wp_date( 'l j F Y', strtotime( $date . ' 12:00' ) ),
				'future'   => $date > AMK_Attendance::today(),
				'usual'    => $usual,
				'reason'   => $reason,
				'taken'    => AMK_Attendance::taken( $g->ID, $date ),
				'rows'     => AMK_Attendance::register( $g->ID, $date ),
				'dates'    => self::dates( $g->ID ),
			)
		);
	}

	/**
	 * POST /register {group, date, marks: [{user, status, note}]}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_register( $req ) {
		$g = self::group_of( $req->get_param( 'group' ) );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$res = AMK_Attendance::save( $g->ID, (string) $req->get_param( 'date' ), $req->get_param( 'marks' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$marked = $res['present'] + $res['late'] + $res['absent'];
		/* translators: 1: number present, 2: number late, 3: number absent */
		$msg = $marked ? sprintf( __( 'Register saved: %1$d present, %2$d late, %3$d absent.', 'amk-platform' ), $res['present'], $res['late'], $res['absent'] ) : __( 'Register saved.', 'amk-platform' );
		return rest_ensure_response(
			array(
				'counts'  => $res,
				'message' => $msg,
				'rows'    => AMK_Attendance::register( $g->ID, AMK_Attendance::date( (string) $req->get_param( 'date' ) ) ),
				'taken'   => AMK_Attendance::taken( $g->ID, AMK_Attendance::date( (string) $req->get_param( 'date' ) ) ),
			)
		);
	}

	/**
	 * GET /attendance/export?group=&from=&to=.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function export( $req ) {
		$gid = absint( $req->get_param( 'group' ) );
		if ( $gid ) {
			$g = self::group_of( $gid );
			if ( is_wp_error( $g ) ) {
				return $g;
			}
		}
		$from = AMK_Attendance::date( $req->get_param( 'from' ) );
		$to   = AMK_Attendance::date( $req->get_param( 'to' ) );
		if ( $from && $to && $to < $from ) {
			return AMK_Studio_API::invalid( 'to', __( 'The "to" date is before the "from" date.', 'amk-platform' ) );
		}
		$rows = AMK_Attendance::export_rows( $gid, $from, $to );
		return rest_ensure_response(
			array(
				'filename' => 'amk-attendance-' . gmdate( 'Y-m-d' ) . '.csv',
				'csv'      => amk_build_csv( array( 'Date', 'Class group', 'Student', 'Status', 'Note' ), $rows ),
				'count'    => count( $rows ),
			)
		);
	}
}
