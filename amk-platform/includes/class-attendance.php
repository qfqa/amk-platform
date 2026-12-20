<?php
/**
 * Class registers: term dates, holidays, attendance marks and attendance %.
 *
 * Marks live in {prefix}amk_attendance (one row per group, student and date).
 * Holidays live in the option amk_term_breaks; term dates are plugin settings.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Attendance.
 */
class AMK_Attendance {

	const TABLE      = 'amk_attendance';
	const BREAKS     = 'amk_term_breaks';
	const MAX_BREAKS = 12;
	const STATUSES   = array( 'present', 'late', 'absent' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'before_delete_post', array( __CLASS__, 'cleanup_post' ) );
		add_action( 'delete_user', array( __CLASS__, 'cleanup_user' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'present' => __( 'Present', 'amk-platform' ),
			'late'    => __( 'Late', 'amk-platform' ),
			'absent'  => __( 'Absent', 'amk-platform' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Dates
	 * ------------------------------------------------------------------- */

	/**
	 * A valid Y-m-d date, or ''.
	 *
	 * @param string $d Date.
	 * @return string
	 */
	public static function date( $d ) {
		$d = (string) $d;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
			return '';
		}
		$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $d, wp_timezone() );
		return ( $dt && $dt->format( 'Y-m-d' ) === $d ) ? $d : '';
	}

	/**
	 * Today in the site's time zone.
	 *
	 * @return string Y-m-d
	 */
	public static function today() {
		return amk_now()->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	}

	/**
	 * Holidays: list of name, from, to (sorted by date).
	 *
	 * @return array
	 */
	public static function breaks() {
		$raw = get_option( self::BREAKS, array() );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $b ) {
			if ( ! is_array( $b ) || empty( $b['from'] ) ) {
				continue;
			}
			$from = self::date( $b['from'] );
			$to   = self::date( isset( $b['to'] ) && $b['to'] ? $b['to'] : $b['from'] );
			if ( ! $from || ! $to ) {
				continue;
			}
			$out[] = array(
				'name' => isset( $b['name'] ) ? (string) $b['name'] : '',
				'from' => $from,
				'to'   => $to,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $a['from'], $b['from'] );
			}
		);
		return $out;
	}

	/**
	 * Check and tidy holidays typed in Studio.
	 *
	 * @param mixed $raw List of name, from, to.
	 * @return array|WP_Error
	 */
	public static function sanitize_breaks( $raw ) {
		$raw = is_array( $raw ) ? array_values( $raw ) : array();
		if ( count( $raw ) > self::MAX_BREAKS ) {
			/* translators: %d: maximum number of holidays */
			return self::error( 'breaks', sprintf( __( 'Up to %d holidays can be added.', 'amk-platform' ), self::MAX_BREAKS ) );
		}
		$out = array();
		foreach ( $raw as $i => $b ) {
			$n    = $i + 1;
			$b    = is_array( $b ) ? $b : array();
			$name = mb_substr( sanitize_text_field( isset( $b['name'] ) ? (string) $b['name'] : '' ), 0, 60 );
			$from = self::date( isset( $b['from'] ) ? $b['from'] : '' );
			$to   = self::date( isset( $b['to'] ) && '' !== $b['to'] ? $b['to'] : ( isset( $b['from'] ) ? $b['from'] : '' ) );
			if ( '' === $name && '' === $from ) {
				continue;
			}
			if ( '' === $name ) {
				/* translators: %d: holiday number */
				return self::error( 'breaks', sprintf( __( 'Holiday %d: give it a name, e.g. "Half term".', 'amk-platform' ), $n ) );
			}
			if ( ! $from || ! $to ) {
				/* translators: %d: holiday number */
				return self::error( 'breaks', sprintf( __( 'Holiday %d: choose the first and last day.', 'amk-platform' ), $n ) );
			}
			if ( $to < $from ) {
				/* translators: %d: holiday number */
				return self::error( 'breaks', sprintf( __( 'Holiday %d: the last day is before the first day.', 'amk-platform' ), $n ) );
			}
			$out[] = compact( 'name', 'from', 'to' );
		}
		return $out;
	}

	/**
	 * Save holidays (already sanitised).
	 *
	 * @param array $breaks Holidays.
	 */
	public static function save_breaks( $breaks ) {
		update_option( self::BREAKS, array_values( $breaks ), false );
	}

	/**
	 * The holiday a date falls in, or null.
	 *
	 * @param string $date Y-m-d.
	 * @return array|null
	 */
	public static function break_on( $date ) {
		foreach ( self::breaks() as $b ) {
			if ( $date >= $b['from'] && $date <= $b['to'] ) {
				return $b;
			}
		}
		return null;
	}

	/**
	 * Is a date inside the term dates (when they are set)?
	 *
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public static function in_term( $date ) {
		$start = self::date( amk_setting( 'term_start' ) );
		$end   = self::date( amk_setting( 'term_end' ) );
		if ( $start && $date < $start ) {
			return false;
		}
		if ( $end && $date > $end ) {
			return false;
		}
		return true;
	}

	/**
	 * Why no class happens on a date ('' = a normal class day).
	 *
	 * @param string $date Y-m-d.
	 * @return string
	 */
	public static function no_class_reason( $date ) {
		$b = self::break_on( $date );
		if ( $b ) {
			/* translators: %s: holiday name */
			return sprintf( __( 'This day is in a holiday (%s). No register is needed.', 'amk-platform' ), $b['name'] );
		}
		if ( ! self::in_term( $date ) ) {
			return __( 'This day is outside the term dates. No register is needed.', 'amk-platform' );
		}
		return '';
	}

	/**
	 * Does a group usually meet on that date (its day, in term, not a holiday)?
	 *
	 * @param int    $group_id Group.
	 * @param string $date     Y-m-d.
	 * @return bool
	 */
	public static function meets_on( $group_id, $date ) {
		$day = (string) get_post_meta( $group_id, '_amk_day', true );
		if ( ! $day || ! $date ) {
			return false;
		}
		$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		if ( ! $dt || strtolower( $dt->format( 'l' ) ) !== $day ) {
			return false;
		}
		return '' === self::no_class_reason( $date );
	}

	/**
	 * Recent class dates of a group, newest first (for the register's date list).
	 *
	 * @param int $group_id Group.
	 * @param int $count    How many.
	 * @return string[] Y-m-d
	 */
	public static function recent_dates( $group_id, $count = 6 ) {
		$out = array();
		$day = (string) get_post_meta( $group_id, '_amk_day', true );
		if ( ! $day ) {
			return $out;
		}
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', self::today(), wp_timezone() );
		for ( $i = 0; $i < 120 && count( $out ) < $count; $i++ ) {
			$date = $d->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
			if ( self::meets_on( $group_id, $date ) ) {
				$out[] = $date;
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Group members
	 * ------------------------------------------------------------------- */

	/**
	 * Student accounts in a group (staff and parents never count).
	 *
	 * @param int $group_id Group.
	 * @return int[]
	 */
	public static function members( $group_id ) {
		$ids = get_users(
			array(
				'meta_key'     => 'amk_class_groups', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_compare' => 'EXISTS',
				'fields'       => 'ID',
				'number'       => 2000,
				'orderby'      => 'display_name',
				'order'        => 'ASC',
			)
		);
		$out = array();
		foreach ( $ids as $uid ) {
			$uid = (int) $uid;
			if ( in_array( (int) $group_id, AMK_Access::groups_of( $uid ), true ) && AMK_Students::manageable( $uid ) && ! AMK_Access::is_parent( $uid ) ) {
				$out[] = $uid;
			}
		}
		return $out;
	}

	/**
	 * Add a student to a group, or take them out.
	 *
	 * @param int  $group_id Group.
	 * @param int  $user_id  Student.
	 * @param bool $in       Add (true) or remove.
	 * @return bool
	 */
	public static function set_member( $group_id, $user_id, $in ) {
		$groups = AMK_Access::groups_of( $user_id );
		$groups = $in ? array_unique( array_merge( $groups, array( (int) $group_id ) ) ) : array_diff( $groups, array( (int) $group_id ) );
		return AMK_Students::set_groups( $user_id, $groups );
	}

	/* ---------------------------------------------------------------------
	 * Registers
	 * ------------------------------------------------------------------- */

	/**
	 * Marks for a group on a date: user_id => status, note.
	 *
	 * @param int    $group_id Group.
	 * @param string $date     Y-m-d.
	 * @return array
	 */
	public static function marks( $group_id, $date ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, status, note FROM ' . self::table() . ' WHERE group_id = %d AND class_date = %s', $group_id, $date ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->user_id ] = array(
				'status' => (string) $r->status,
				'note'   => (string) $r->note,
			);
		}
		return $out;
	}

	/**
	 * Has the register been taken (any mark) for a group on a date?
	 *
	 * @param int    $group_id Group.
	 * @param string $date     Y-m-d.
	 * @return bool
	 */
	public static function taken( $group_id, $date ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::table() . ' WHERE group_id = %d AND class_date = %s LIMIT 1', $group_id, $date ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The register: the group's students (and anyone marked that day who has left since).
	 *
	 * @param int    $group_id Group.
	 * @param string $date     Y-m-d.
	 * @return array rows: id, name, status, note, left (no longer in the group)
	 */
	public static function register( $group_id, $date ) {
		$marks   = self::marks( $group_id, $date );
		$members = self::members( $group_id );
		$ids     = array_unique( array_merge( $members, array_keys( $marks ) ) );
		$rows    = array();
		foreach ( $ids as $uid ) {
			$u = get_userdata( $uid );
			if ( ! $u ) {
				continue;
			}
			$rows[] = array(
				'id'     => (int) $uid,
				'name'   => $u->display_name,
				'status' => isset( $marks[ $uid ] ) ? $marks[ $uid ]['status'] : '',
				'note'   => isset( $marks[ $uid ] ) ? $marks[ $uid ]['note'] : '',
				'left'   => ! in_array( (int) $uid, $members, true ),
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		return $rows;
	}

	/**
	 * Save marks. Each mark: user, status (present|late|absent|'' to clear), note.
	 * Only students in the group (or already marked that day) can be marked.
	 *
	 * @param int    $group_id Group.
	 * @param string $date     Y-m-d.
	 * @param array  $marks    Marks.
	 * @return array|WP_Error counts: present, late, absent, cleared
	 */
	public static function save( $group_id, $date, $marks ) {
		global $wpdb;
		$date = self::date( $date );
		if ( ! $date ) {
			return self::error( 'date', __( 'Choose the date of the class.', 'amk-platform' ) );
		}
		if ( $date > self::today() ) {
			return self::error( 'date', __( 'The register can be taken on the day of the class or after it, not before.', 'amk-platform' ) );
		}
		if ( ! is_array( $marks ) || count( $marks ) > 500 ) {
			return self::error( 'marks', __( 'Mark at least one student.', 'amk-platform' ) );
		}
		$allowed = array_unique( array_merge( self::members( $group_id ), array_keys( self::marks( $group_id, $date ) ) ) );
		$counts  = array(
			'present' => 0,
			'late'    => 0,
			'absent'  => 0,
			'cleared' => 0,
		);
		$now     = current_time( 'mysql', true );
		$by      = get_current_user_id();
		foreach ( $marks as $m ) {
			$m      = is_array( $m ) ? $m : array();
			$uid    = isset( $m['user'] ) ? absint( $m['user'] ) : 0;
			$status = isset( $m['status'] ) ? sanitize_key( (string) $m['status'] ) : '';
			$note   = mb_substr( sanitize_text_field( isset( $m['note'] ) ? (string) $m['note'] : '' ), 0, 200 );
			if ( ! in_array( $uid, $allowed, true ) ) {
				continue;
			}
			if ( '' === $status ) {
				$wpdb->delete( self::table(), array( 'group_id' => $group_id, 'user_id' => $uid, 'class_date' => $date ), array( '%d', '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				++$counts['cleared'];
				continue;
			}
			if ( ! in_array( $status, self::STATUSES, true ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::table() . ' (group_id, user_id, class_date, status, note, marked_by, updated_at) VALUES (%d, %d, %s, %s, %s, %d, %s) ON DUPLICATE KEY UPDATE status = VALUES(status), note = VALUES(note), marked_by = VALUES(marked_by), updated_at = VALUES(updated_at)', $group_id, $uid, $date, $status, $note, $by, $now ) );
			++$counts[ $status ];
		}
		return $counts;
	}

	/* ---------------------------------------------------------------------
	 * Attendance %
	 * ------------------------------------------------------------------- */

	/**
	 * A student's attendance: present + late out of every class marked.
	 *
	 * @param int $user_id  Student.
	 * @param int $recent   How many recent classes to list.
	 * @return array|null percent, present, late, absent, total, text, recent[] (date, dateText, group, status, label, note)
	 */
	public static function summary( $user_id, $recent = 8 ) {
		global $wpdb;
		$t      = self::table();
		$counts = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM ' . $t . ' WHERE user_id = %d GROUP BY status', $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$c      = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $counts as $r ) {
			if ( isset( $c[ $r->status ] ) ) {
				$c[ $r->status ] = (int) $r->n;
			}
		}
		$total = array_sum( $c );
		if ( ! $total ) {
			return null;
		}
		$came    = $c['present'] + $c['late'];
		$percent = (int) round( 100 * $came / $total );
		$labels  = self::labels();
		$list    = array();
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT group_id, class_date, status, note FROM ' . $t . ' WHERE user_id = %d ORDER BY class_date DESC, id DESC LIMIT %d', $user_id, max( 1, (int) $recent ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $r ) {
			$title  = get_the_title( (int) $r->group_id );
			$list[] = array(
				'date'     => (string) $r->class_date,
				'dateText' => wp_date( 'D j M Y', strtotime( $r->class_date . ' 12:00' ) ),
				'group'    => '' !== $title ? $title : __( 'A class group that was deleted', 'amk-platform' ),
				'status'   => (string) $r->status,
				'label'    => isset( $labels[ $r->status ] ) ? $labels[ $r->status ] : '',
				'note'     => (string) $r->note,
			);
		}
		return array(
			'percent' => $percent,
			'present' => $c['present'],
			'late'    => $c['late'],
			'absent'  => $c['absent'],
			'total'   => $total,
			/* translators: 1: classes attended, 2: classes marked, 3: percent */
			'text'    => sprintf( _n( 'Came to %1$d of %2$d class (%3$d%%)', 'Came to %1$d of %2$d classes (%3$d%%)', $total, 'amk-platform' ), $came, $total, $percent ),
			'recent'  => $list,
		);
	}

	/**
	 * A group's attendance % over every class marked (null when none).
	 *
	 * @param int $group_id Group.
	 * @return int|null
	 */
	public static function group_percent( $group_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM(status IN ('present','late')) AS came FROM " . self::table() . ' WHERE group_id = %d', $group_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		return ( $row && (int) $row->total ) ? (int) round( 100 * (int) $row->came / (int) $row->total ) : null;
	}

	/**
	 * Classes today whose start time has come, with students and no register yet.
	 *
	 * @return WP_Post[]
	 */
	public static function due_today() {
		$today = self::today();
		$now   = amk_now()->setTimezone( wp_timezone() )->format( 'H:i' );
		$out   = array();
		foreach ( AMK_LMS::class_groups() as $g ) {
			$start = (string) get_post_meta( $g->ID, '_amk_start', true );
			if ( ! self::meets_on( $g->ID, $today ) || ( $start && $start > $now ) ) {
				continue;
			}
			if ( self::taken( $g->ID, $today ) || ! self::members( $g->ID ) ) {
				continue;
			}
			$out[] = $g;
		}
		return $out;
	}

	/**
	 * Rows for the attendance CSV.
	 *
	 * @param int    $group_id Group (0 = all).
	 * @param string $from     Y-m-d ('' = any).
	 * @param string $to       Y-m-d ('' = any).
	 * @return array
	 */
	public static function export_rows( $group_id, $from, $to ) {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array();
		if ( $group_id ) {
			$where[] = 'group_id = %d';
			$args[]  = $group_id;
		}
		if ( $from ) {
			$where[] = 'class_date >= %s';
			$args[]  = $from;
		}
		if ( $to ) {
			$where[] = 'class_date <= %s';
			$args[]  = $to;
		}
		$sql    = 'SELECT group_id, user_id, class_date, status, note FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY class_date DESC, group_id ASC LIMIT 20000';
		$rows   = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$labels = self::labels();
		$out    = array();
		foreach ( (array) $rows as $r ) {
			$u     = get_userdata( (int) $r->user_id );
			$out[] = array(
				(string) $r->class_date,
				get_the_title( (int) $r->group_id ),
				$u ? $u->display_name : __( 'Deleted account', 'amk-platform' ),
				isset( $labels[ $r->status ] ) ? $labels[ $r->status ] : $r->status,
				(string) $r->note,
			);
		}
		return $out;
	}

	/**
	 * Attendance block for the parent dashboard.
	 *
	 * @param int $uid Student.
	 * @return string HTML
	 */
	public static function parent_html( $uid ) {
		$s = self::summary( $uid, 5 );
		if ( ! $s ) {
			return '';
		}
		$html  = '<div class="amk-patt"><p class="amk-patt__sum"><strong>' . esc_html__( 'Class attendance', 'amk-platform' ) . ':</strong> ' . esc_html( $s['text'] ) . '</p>';
		$html .= '<ul class="amk-patt__list">';
		foreach ( $s['recent'] as $r ) {
			$html .= '<li class="amk-patt__row amk-patt__row--' . esc_attr( $r['status'] ) . '"><span>' . esc_html( $r['dateText'] . ' · ' . $r['group'] ) . '</span><span class="amk-patt__status">' . esc_html( $r['label'] ) . ( '' !== $r['note'] ? ' · ' . esc_html( $r['note'] ) : '' ) . '</span></li>';
		}
		return $html . '</ul></div>';
	}

	/* ---------------------------------------------------------------------
	 * Housekeeping
	 * ------------------------------------------------------------------- */

	/**
	 * A deleted class group takes its registers with it.
	 *
	 * @param int $post_id Post.
	 */
	public static function cleanup_post( $post_id ) {
		global $wpdb;
		if ( 'amk_class_group' === get_post_type( $post_id ) ) {
			$wpdb->delete( self::table(), array( 'group_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * A deleted account takes its marks with it.
	 *
	 * @param int $user_id User.
	 */
	public static function cleanup_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A validation error.
	 *
	 * @param string $field   Field.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function error( $field, $message ) {
		return new WP_Error(
			'amk_invalid',
			$message,
			array(
				'status' => 422,
				'field'  => $field,
			)
		);
	}
}
