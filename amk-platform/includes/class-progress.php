<?php
/**
 * AMK Students → Progress (1.2.0): what each student watched and completed, per lesson and per course,
 * with a CSV export and a reset. Linked parents see the same summary (read only) on their dashboard.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Progress reports.
 */
class AMK_Progress {

	const MAX_ROWS = 500;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_amk_progress_csv', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_amk_progress_action', array( __CLASS__, 'handle' ) );
	}

	/**
	 * AMK Students → Progress.
	 */
	public static function menu() {
		add_submenu_page( 'amk-students', __( 'Progress', 'amk-platform' ), __( 'Progress', 'amk-platform' ), 'manage_amk_students', 'amk-progress', array( __CLASS__, 'render' ) );
	}

	/* ---------------------------------------------------------------------
	 * Data
	 * ------------------------------------------------------------------- */

	/**
	 * Filters from the request.
	 *
	 * @param array|null $src Source (default $_GET).
	 * @return array student, course, group, from, to
	 */
	public static function filters( $src = null ) {
		$src  = null === $src ? $_GET : $src; // phpcs:ignore WordPress.Security.NonceVerification -- read-only filters.
		$date = function ( $k ) use ( $src ) {
			$v = isset( $src[ $k ] ) ? sanitize_text_field( wp_unslash( $src[ $k ] ) ) : '';
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
		};
		return array(
			'student' => isset( $src['student'] ) ? absint( $src['student'] ) : 0,
			'course'  => isset( $src['course'] ) ? absint( $src['course'] ) : 0,
			'group'   => isset( $src['group'] ) ? absint( $src['group'] ) : 0,
			'from'    => $date( 'from' ),
			'to'      => $date( 'to' ),
		);
	}

	/**
	 * Students with any progress (watched or completed), filtered.
	 *
	 * @param array $f Filters.
	 * @return int[]
	 */
	public static function students( $f ) {
		global $wpdb;
		if ( $f['student'] ) {
			$ids = array( (int) $f['student'] );
		} else {
			$w   = $wpdb->prefix . 'amk_watch';
			$p   = $wpdb->prefix . 'amk_progress';
			$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT user_id FROM {$w} UNION SELECT user_id FROM {$p}" ) ); // phpcs:ignore WordPress.DB
		}
		$out = array();
		foreach ( array_unique( $ids ) as $id ) {
			$u = get_userdata( $id );
			if ( ! $u ) {
				continue;
			}
			if ( $f['group'] && ! in_array( (int) $f['group'], AMK_Access::groups_of( $id ), true ) ) {
				continue;
			}
			$out[] = $id;
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcasecmp( get_userdata( $a )->display_name, get_userdata( $b )->display_name );
			}
		);
		return $out;
	}

	/**
	 * Courses a student has progress in (or the one filtered).
	 *
	 * @param int   $uid Student.
	 * @param array $f   Filters.
	 * @return int[]
	 */
	public static function courses_of( $uid, $f ) {
		global $wpdb;
		$w   = $wpdb->prefix . 'amk_watch';
		$p   = $wpdb->prefix . 'amk_progress';
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT course_id FROM {$w} WHERE user_id = %d UNION SELECT course_id FROM {$p} WHERE user_id = %d", $uid, $uid ) ); // phpcs:ignore WordPress.DB
		$ids = array_merge( (array) $ids, AMK_LMS::started_courses( $uid ) );
		$ids = array_values(
			array_filter(
				array_unique( array_map( 'intval', (array) $ids ) ),
				function ( $id ) use ( $f ) {
					return $id && 'amk_course' === get_post_type( $id ) && ( ! $f['course'] || (int) $f['course'] === $id );
				}
			)
		);
		usort(
			$ids,
			function ( $a, $b ) {
				return strcasecmp( get_the_title( $a ), get_the_title( $b ) );
			}
		);
		return $ids;
	}

	/**
	 * One student's lessons in one course.
	 *
	 * @param int $uid    Student.
	 * @param int $course Course.
	 * @return array Rows (lesson, title, length, watched, percent, estimated, first, last, completed, how, flag, quiz).
	 */
	public static function lessons( $uid, $course ) {
		$ids   = AMK_LMS::lesson_ids( $course );
		$quiz  = AMK_Quiz::results_for( $uid );
		$rows  = AMK_Watch::rows_for( $uid, $course );
		$done  = AMK_LMS::completed( $uid, $course );
		$rules = AMK_Watch::rules( $course );
		$out   = array();
		$last  = -1; // Position of the last completed lesson.
		foreach ( $ids as $i => $lid ) {
			if ( in_array( $lid, $done, true ) ) {
				$last = $i;
			}
		}
		foreach ( $ids as $i => $lid ) {
			$w      = isset( $rows[ $lid ] ) ? $rows[ $lid ] : AMK_Watch::row( null, $uid, $lid );
			$len    = AMK_Watch::duration( $lid );
			$w      = AMK_Watch::recount( $w, $len );
			$kind   = AMK_Watch::kind( $lid );
			$is     = in_array( $lid, $done, true );
			$how    = $is ? ( $w['completion_method'] ? $w['completion_method'] : 'legacy' ) : '';
			$flag   = '';
			if ( $kind && $len ) {
				if ( $is && $w['percent'] < $rules['min'] ) {
					if ( 'legacy' === $how ) {
						/* translators: 1 percent watched 2 minimum */
						$flag = sprintf( __( 'Completed before watch tracking (%1$d%% watched, minimum %2$d%%)', 'amk-platform' ), $w['percent'], $rules['min'] );
					} elseif ( 'admin' === $how ) {
						/* translators: 1 percent watched 2 minimum */
						$flag = sprintf( __( 'Marked complete by an admin at %1$d%% (minimum %2$d%%)', 'amk-platform' ), $w['percent'], $rules['min'] );
					} else {
						/* translators: 1 percent watched 2 minimum */
						$flag = sprintf( __( 'Completed at %1$d%% (minimum %2$d%%)', 'amk-platform' ), $w['percent'], $rules['min'] );
					}
				} elseif ( ! $is && $i < $last ) {
					/* translators: %d percent watched */
					$flag = sprintf( __( 'Passed: a later lesson is complete (%d%% watched)', 'amk-platform' ), $w['percent'] );
				}
			}
			$out[] = array(
				'lesson'    => $lid,
				'title'     => get_the_title( $lid ),
				'length'    => $len,
				'watched'   => (int) $w['watched_seconds'],
				'percent'   => $len ? (int) $w['percent'] : null,
				'estimated' => 'estimate' === $kind || $w['estimated'],
				'video'     => '' !== $kind,
				'first'     => $w['first_watched'],
				'last'      => $w['last_watched'],
				'completed' => $is,
				'how'       => $how,
				'flag'      => $flag,
				// 2.2.0: best quiz score (null = the lesson has no quiz).
				'quiz'      => AMK_Quiz::has( $lid ) ? ( isset( $quiz[ $lid ] ) ? $quiz[ $lid ] : array( 'best' => null, 'passed' => false, 'tries' => 0 ) ) : null,
			);
		}
		return $out;
	}

	/**
	 * A course summary from its lesson rows.
	 *
	 * @param array $rows Rows from lessons().
	 * @return array lessons, done, watched, length, percent, skipped, last, estimated
	 */
	public static function summary( $rows ) {
		$s = array(
			'lessons'   => count( $rows ),
			'done'      => 0,
			'watched'   => 0,
			'length'    => 0,
			'skipped'   => 0,
			'last'      => '',
			'estimated' => false,
		);
		foreach ( $rows as $r ) {
			$s['done']      += $r['completed'] ? 1 : 0;
			$s['watched']   += $r['watched'];
			$s['length']    += $r['length'];
			$s['skipped']   += $r['flag'] ? 1 : 0;
			$s['estimated']  = $s['estimated'] || ( $r['estimated'] && $r['watched'] > 0 );
			if ( $r['last'] && $r['last'] > $s['last'] ) {
				$s['last'] = $r['last'];
			}
		}
		$s['percent'] = $s['length'] ? (int) min( 100, floor( $s['watched'] * 100 / $s['length'] ) ) : null;
		return $s;
	}

	/**
	 * Does a row's activity fall inside the date filter?
	 *
	 * @param array $r Row.
	 * @param array $f Filters.
	 * @return bool
	 */
	private static function in_dates( $r, $f ) {
		if ( ! $f['from'] && ! $f['to'] ) {
			return true;
		}
		$t = $r['last'] ? substr( (string) $r['last'], 0, 10 ) : '';
		if ( '' === $t ) {
			return false;
		}
		return ( ! $f['from'] || $t >= $f['from'] ) && ( ! $f['to'] || $t <= $f['to'] );
	}

	/**
	 * Date for screens (site time zone).
	 *
	 * @param string|null $gmt MySQL date in UTC.
	 * @return string
	 */
	public static function when( $gmt ) {
		return $gmt ? wp_date( 'j M Y, H:i', strtotime( $gmt . ' UTC' ) ) : '—';
	}

	/**
	 * A lesson's quiz result in words ("Quiz: 80%, passed (2 tries)").
	 *
	 * @param array|null $q Row quiz (best, passed, tries) or null.
	 * @return string '' when the lesson has no quiz.
	 */
	public static function quiz_text( $q ) {
		if ( null === $q ) {
			return '';
		}
		if ( ! $q['tries'] ) {
			return __( 'Quiz: not taken', 'amk-platform' );
		}
		/* translators: 1 best percent 2 tries */
		$line = sprintf( _n( 'Quiz: %1$d%% (%2$d try)', 'Quiz: %1$d%% (%2$d tries)', $q['tries'], 'amk-platform' ), $q['best'], $q['tries'] );
		return $line . ', ' . ( $q['passed'] ? __( 'passed', 'amk-platform' ) : __( 'not passed yet', 'amk-platform' ) );
	}

	/**
	 * How a lesson was completed, in words.
	 *
	 * @param string $how Method.
	 * @return string
	 */
	public static function how( $how ) {
		$all = array(
			'student' => __( 'By the student', 'amk-platform' ),
			'admin'   => __( 'By an admin', 'amk-platform' ),
			'legacy'  => __( 'Before watch tracking', 'amk-platform' ),
			'quiz'    => __( 'By passing the quiz', 'amk-platform' ),
		);
		return isset( $all[ $how ] ) ? $all[ $how ] : (string) $how;
	}

	/* ---------------------------------------------------------------------
	 * Admin screen
	 * ------------------------------------------------------------------- */

	/**
	 * The Progress screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_amk_students' ) ) {
			return;
		}
		$f    = self::filters();
		$base = admin_url( 'admin.php?page=amk-progress' );
		echo '<div class="wrap amk-admin amk-progress-admin"><h1>' . esc_html__( 'Progress', 'amk-platform' ) . '</h1>';
		// phpcs:disable WordPress.Security.NonceVerification -- messages after a redirect.
		if ( isset( $_GET['done'] ) ) {
			$msgs = array(
				'reset'      => __( 'Progress reset.', 'amk-platform' ),
				'complete'   => __( 'Marked complete.', 'amk-platform' ),
				'uncomplete' => __( 'No longer marked complete.', 'amk-platform' ),
			);
			$k    = sanitize_key( wp_unslash( $_GET['done'] ) );
			if ( isset( $msgs[ $k ] ) ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msgs[ $k ] ) . '</p></div>';
			}
		}
		// phpcs:enable
		$rules = AMK_Watch::rules();
		/* translators: %d percent */
		echo '<p class="description">' . esc_html( sprintf( __( 'Watched time counts only the parts of a video really played (skipping ahead does not count, watching again is not counted twice). A lesson is flagged ⚠️ Skipped when it was completed with less than the minimum (now %d%%, AMK Settings → Learning, or the course\'s own rule) or passed over while a later lesson is complete. Google Drive\'s own player cannot report what was played: those times are the time the page was open and are marked "Estimated (Drive)".', 'amk-platform' ), $rules['min'] ) ) . '</p>';

		// Filters.
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="amk-filters"><input type="hidden" name="page" value="amk-progress">';
		echo '<label>' . esc_html__( 'Student', 'amk-platform' ) . ' <select name="student"><option value="0">' . esc_html__( 'All students', 'amk-platform' ) . '</option>';
		foreach ( self::students( array_merge( $f, array( 'student' => 0, 'group' => 0 ) ) ) as $id ) {
			$u = get_userdata( $id );
			echo '<option value="' . (int) $id . '" ' . selected( $f['student'], $id, false ) . '>' . esc_html( $u->display_name . ' (' . $u->user_email . ')' ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Course', 'amk-platform' ) . ' <select name="course"><option value="0">' . esc_html__( 'All courses', 'amk-platform' ) . '</option>';
		foreach ( AMK_LMS::courses() as $c ) {
			echo '<option value="' . (int) $c->ID . '" ' . selected( $f['course'], $c->ID, false ) . '>' . esc_html( $c->post_title ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Class group', 'amk-platform' ) . ' <select name="group"><option value="0">' . esc_html__( 'All groups', 'amk-platform' ) . '</option>';
		foreach ( AMK_LMS::class_groups() as $g ) {
			echo '<option value="' . (int) $g->ID . '" ' . selected( $f['group'], $g->ID, false ) . '>' . esc_html( $g->post_title ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Last watched from', 'amk-platform' ) . ' <input type="date" name="from" value="' . esc_attr( $f['from'] ) . '"></label> <label>' . esc_html__( 'to', 'amk-platform' ) . ' <input type="date" name="to" value="' . esc_attr( $f['to'] ) . '"></label> ';
		submit_button( __( 'Filter', 'amk-platform' ), 'secondary', '', false );
		echo ' <a class="button" href="' . esc_url( $base ) . '">' . esc_html__( 'Clear', 'amk-platform' ) . '</a> ';
		echo '<a class="button button-primary" href="' . esc_url( wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'amk_progress_csv' ), array_filter( $f ) ), admin_url( 'admin-post.php' ) ), 'amk_progress_csv' ) ) . '">' . esc_html__( 'Download CSV', 'amk-platform' ) . '</a>';
		echo '</form>';

		$students = self::students( $f );
		if ( ! $students ) {
			echo '<p>' . esc_html__( 'No progress yet for these filters. Progress appears once a logged-in student watches or completes a lesson.', 'amk-platform' ) . '</p></div>';
			return;
		}
		if ( $f['student'] ) {
			self::render_student( $f['student'], $f );
		} else {
			self::render_table( $students, $f );
		}
		echo '</div>';
	}

	/**
	 * All students: one row per student and course.
	 *
	 * @param int[] $students Students.
	 * @param array $f        Filters.
	 */
	private static function render_table( $students, $f ) {
		echo '<table class="widefat striped amk-progress-table"><thead><tr><th>' . esc_html__( 'Student', 'amk-platform' ) . '</th><th>' . esc_html__( 'Course', 'amk-platform' ) . '</th><th>' . esc_html__( 'Lessons complete', 'amk-platform' ) . '</th><th>' . esc_html__( 'Watched', 'amk-platform' ) . '</th><th>' . esc_html__( 'Last watched', 'amk-platform' ) . '</th><th>' . esc_html__( 'Skipped', 'amk-platform' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Details', 'amk-platform' ) . '</span></th></tr></thead><tbody>';
		$n = 0;
		foreach ( $students as $uid ) {
			$u = get_userdata( $uid );
			foreach ( self::courses_of( $uid, $f ) as $course ) {
				$all = self::lessons( $uid, $course );
				$s   = self::summary( $all );
				if ( ( $f['from'] || $f['to'] ) && ! array_filter(
					$all,
					function ( $r ) use ( $f ) {
						return self::in_dates( $r, $f );
					}
				) ) {
					continue;
				}
				if ( ++$n > self::MAX_ROWS ) {
					break 2;
				}
				$view = add_query_arg( array( 'page' => 'amk-progress', 'student' => $uid, 'course' => $course ), admin_url( 'admin.php' ) );
				echo '<tr><td><a href="' . esc_url( add_query_arg( array( 'page' => 'amk-progress', 'student' => $uid ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( $u->display_name ) . '</a><br><span class="description">' . esc_html( $u->user_email ) . '</span></td>';
				echo '<td>' . esc_html( get_the_title( $course ) ) . '</td>';
				echo '<td>' . esc_html( $s['done'] . ' / ' . $s['lessons'] ) . '</td>';
				echo '<td>' . esc_html( self::watched_text( $s['watched'], $s['length'], $s['percent'] ) ) . ( $s['estimated'] ? ' <span class="amk-badge">' . esc_html__( 'Includes Estimated (Drive)', 'amk-platform' ) . '</span>' : '' ) . '</td>';
				echo '<td>' . esc_html( self::when( $s['last'] ) ) . '</td>';
				echo '<td>' . ( $s['skipped'] ? '<span class="amk-no">⚠️ ' . esc_html( $s['skipped'] ) . '</span>' : '—' ) . '</td>';
				echo '<td><a class="button button-small" href="' . esc_url( $view ) . '">' . esc_html__( 'Lessons', 'amk-platform' ) . '</a></td></tr>';
			}
		}
		if ( ! $n ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No progress yet for these filters.', 'amk-platform' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $n > self::MAX_ROWS ) {
			/* translators: %d rows */
			echo '<p class="description">' . esc_html( sprintf( __( 'Showing the first %d rows: use the filters or the CSV for the rest.', 'amk-platform' ), self::MAX_ROWS ) ) . '</p>';
		}
	}

	/**
	 * "14:20 of 19:30 (73%)".
	 *
	 * @param int      $watched Seconds.
	 * @param int      $length  Seconds.
	 * @param int|null $percent Percent.
	 * @return string
	 */
	public static function watched_text( $watched, $length, $percent ) {
		if ( ! $length ) {
			return $watched ? AMK_Watch::clock( $watched ) : '—';
		}
		/* translators: 1 watched 2 length 3 percent */
		return sprintf( __( '%1$s of %2$s (%3$d%%)', 'amk-platform' ), AMK_Watch::clock( $watched ), AMK_Watch::clock( $length ), (int) $percent );
	}

	/**
	 * One student: a summary per course, then each lesson.
	 *
	 * @param int   $uid Student.
	 * @param array $f   Filters.
	 */
	private static function render_student( $uid, $f ) {
		$u = get_userdata( $uid );
		if ( ! $u ) {
			return;
		}
		$groups = array_map( 'get_the_title', AMK_Access::groups_of( $uid ) );
		echo '<h2>' . esc_html( $u->display_name ) . ' <span class="description">' . esc_html( $u->user_email ) . '</span></h2>';
		if ( $groups ) {
			echo '<p>' . esc_html__( 'Class groups:', 'amk-platform' ) . ' ' . esc_html( implode( ', ', $groups ) ) . '</p>';
		}
		$courses = self::courses_of( $uid, $f );
		if ( ! $courses ) {
			echo '<p>' . esc_html__( 'No progress yet.', 'amk-platform' ) . '</p>';
			return;
		}
		foreach ( $courses as $course ) {
			$rows = self::lessons( $uid, $course );
			$s    = self::summary( $rows );
			echo '<h3 class="amk-course-title">' . esc_html( get_the_title( $course ) ) . '</h3>';
			/* translators: 1 completed 2 lessons */
			echo '<p class="amk-progress-sum"><strong>' . esc_html( sprintf( __( '%1$d of %2$d lessons complete', 'amk-platform' ), $s['done'], $s['lessons'] ) ) . '</strong> · ' . esc_html__( 'Watched', 'amk-platform' ) . ' ' . esc_html( self::watched_text( $s['watched'], $s['length'], $s['percent'] ) ) . ( $s['skipped'] ? ' · <span class="amk-no">⚠️ ' . esc_html( sprintf( /* translators: %d lessons */ _n( '%d lesson skipped', '%d lessons skipped', $s['skipped'], 'amk-platform' ), $s['skipped'] ) ) . '</span>' : '' ) . '</p>';
			echo '<table class="widefat striped amk-progress-table"><thead><tr><th>' . esc_html__( 'Lesson', 'amk-platform' ) . '</th><th>' . esc_html__( 'Length', 'amk-platform' ) . '</th><th>' . esc_html__( 'Watched', 'amk-platform' ) . '</th><th>%</th><th>' . esc_html__( 'First watched', 'amk-platform' ) . '</th><th>' . esc_html__( 'Last watched', 'amk-platform' ) . '</th><th>' . esc_html__( 'Completed', 'amk-platform' ) . '</th><th>' . esc_html__( 'Actions', 'amk-platform' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				if ( ! self::in_dates( $r, $f ) && ( $f['from'] || $f['to'] ) ) {
					continue;
				}
				echo '<tr' . ( $r['flag'] ? ' class="amk-row-flag"' : '' ) . '><td><a href="' . esc_url( get_permalink( $r['lesson'] ) ) . '">' . esc_html( $r['title'] ) . '</a>';
				if ( $r['flag'] ) {
					echo '<br><span class="amk-no">⚠️ ' . esc_html__( 'Skipped', 'amk-platform' ) . ':</span> ' . esc_html( $r['flag'] );
				}
				if ( null !== $r['quiz'] ) {
					echo '<br><span class="description">' . esc_html( self::quiz_text( $r['quiz'] ) ) . '</span>';
				}
				echo '</td><td>' . ( $r['length'] ? esc_html( AMK_Watch::clock( $r['length'] ) ) : ( $r['video'] ? '<span class="amk-no" title="' . esc_attr__( 'Type the Video playback time on the lesson', 'amk-platform' ) . '">' . esc_html__( 'Not known', 'amk-platform' ) . '</span>' : esc_html__( 'No video', 'amk-platform' ) ) ) . '</td>';
				echo '<td>' . esc_html( $r['watched'] ? AMK_Watch::clock( $r['watched'] ) : '—' ) . ( $r['estimated'] && $r['watched'] ? ' <span class="amk-badge">' . esc_html__( 'Estimated (Drive)', 'amk-platform' ) . '</span>' : '' ) . '</td>';
				echo '<td>' . ( null === $r['percent'] ? '—' : esc_html( $r['percent'] . '%' ) ) . '</td>';
				echo '<td>' . esc_html( self::when( $r['first'] ) ) . '</td><td>' . esc_html( self::when( $r['last'] ) ) . '</td>';
				echo '<td>' . ( $r['completed'] ? '✓ ' . esc_html( self::how( $r['how'] ) ) : esc_html__( 'No', 'amk-platform' ) ) . '</td><td>';
				self::action_button( $uid, $r['lesson'], $r['completed'] ? 'uncomplete' : 'complete', $r['completed'] ? __( 'Undo complete', 'amk-platform' ) : __( 'Mark complete', 'amk-platform' ), $f );
				if ( $r['watched'] || $r['completed'] ) {
					self::action_button( $uid, $r['lesson'], 'reset', __( 'Reset', 'amk-platform' ), $f, __( 'Reset this student\'s progress on this lesson? What they watched and the completion are removed.', 'amk-platform' ) );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * A small POST button (nonce, capability checked by handle()).
	 *
	 * @param int    $uid     Student.
	 * @param int    $lesson  Lesson.
	 * @param string $op      reset|complete|uncomplete.
	 * @param string $label   Label.
	 * @param array  $f       Filters (kept after the redirect).
	 * @param string $confirm Confirmation text.
	 */
	private static function action_button( $uid, $lesson, $op, $label, $f, $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-inline"' . ( $confirm ? ' onsubmit="return window.confirm(this.getAttribute(\'data-confirm\'));" data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		wp_nonce_field( 'amk_progress_' . $op . '_' . (int) $uid . '_' . (int) $lesson, 'amk_nonce' );
		echo '<input type="hidden" name="action" value="amk_progress_action"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="student" value="' . (int) $uid . '"><input type="hidden" name="lesson" value="' . (int) $lesson . '">';
		foreach ( array( 'course', 'from', 'to' ) as $k ) {
			if ( ! empty( $f[ $k ] ) ) {
				echo '<input type="hidden" name="back_' . esc_attr( $k ) . '" value="' . esc_attr( $f[ $k ] ) . '">';
			}
		}
		echo '<button type="submit" class="button button-small' . ( 'reset' === $op ? ' button-link-delete' : '' ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	/**
	 * Reset / mark complete / undo (capability + nonce).
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_amk_students' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified next.
		$uid    = isset( $_POST['student'] ) ? absint( $_POST['student'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'amk_progress_' . $op . '_' . $uid . '_' . $lesson, 'amk_nonce' );
		if ( ! in_array( $op, array( 'reset', 'complete', 'uncomplete' ), true ) || ! get_userdata( $uid ) || 'amk_lesson' !== get_post_type( $lesson ) ) {
			wp_die( esc_html__( 'Sorry, that did not work.', 'amk-platform' ), 400 );
		}
		if ( 'reset' === $op ) {
			AMK_Watch::reset( $uid, $lesson );
		} else {
			AMK_Watch::set_complete( $uid, $lesson, 'complete' === $op, 'admin' );
		}
		$back = array(
			'page'    => 'amk-progress',
			'student' => $uid,
			'done'    => $op,
		);
		foreach ( array( 'course', 'from', 'to' ) as $k ) {
			if ( ! empty( $_POST[ 'back_' . $k ] ) ) {
				$back[ $k ] = sanitize_text_field( wp_unslash( $_POST[ 'back_' . $k ] ) );
			}
		}
		wp_safe_redirect( add_query_arg( $back, admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * CSV
	 * ------------------------------------------------------------------- */

	/**
	 * CSV rows for the filters: one row per student and lesson.
	 *
	 * @param array $f Filters.
	 * @return array header, rows
	 */
	public static function csv_rows( $f ) {
		$header = array( 'student', 'email', 'class_groups', 'course', 'lesson', 'length', 'watched', 'percent', 'estimated', 'first_watched', 'last_watched', 'completed', 'completed_how', 'skipped', 'quiz_best', 'quiz_passed', 'quiz_tries' );
		$rows   = array();
		foreach ( self::students( $f ) as $uid ) {
			$u      = get_userdata( $uid );
			$groups = implode( ', ', array_map( 'get_the_title', AMK_Access::groups_of( $uid ) ) );
			foreach ( self::courses_of( $uid, $f ) as $course ) {
				foreach ( self::lessons( $uid, $course ) as $r ) {
					if ( ! self::in_dates( $r, $f ) && ( $f['from'] || $f['to'] ) ) {
						continue;
					}
					$rows[] = array(
						$u->display_name,
						$u->user_email,
						$groups,
						get_the_title( $course ),
						$r['title'],
						$r['length'] ? AMK_Watch::clock( $r['length'] ) : '',
						AMK_Watch::clock( $r['watched'] ),
						null === $r['percent'] ? '' : $r['percent'],
						$r['estimated'] && $r['watched'] ? 'Estimated (Drive)' : '',
						$r['first'] ? self::when( $r['first'] ) : '',
						$r['last'] ? self::when( $r['last'] ) : '',
						$r['completed'] ? 'yes' : 'no',
						$r['completed'] ? self::how( $r['how'] ) : '',
						$r['flag'],
						null === $r['quiz'] || ! $r['quiz']['tries'] ? '' : $r['quiz']['best'],
						null === $r['quiz'] ? '' : ( $r['quiz']['passed'] ? 'yes' : 'no' ),
						null === $r['quiz'] ? '' : $r['quiz']['tries'],
					);
				}
			}
		}
		return array( $header, $rows );
	}

	/**
	 * Download the CSV (capability + nonce; every cell guarded against spreadsheet formulas).
	 */
	public static function export() {
		if ( ! current_user_can( 'manage_amk_students' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_progress_csv' );
		list( $header, $rows ) = self::csv_rows( self::filters() );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="amk-progress-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo amk_build_csv( $header, $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV escaped by amk_csv_cell.
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Parent dashboard (read only)
	 * ------------------------------------------------------------------- */

	/**
	 * A child's summary for a linked parent: per course, then the lessons in a fold.
	 *
	 * @param int $uid Student.
	 * @return string HTML
	 */
	public static function parent_html( $uid ) {
		$f       = self::filters( array() );
		$courses = self::courses_of( $uid, $f );
		if ( ! $courses ) {
			return '<p class="amk-muted">' . esc_html__( 'No courses started yet.', 'amk-platform' ) . '</p>';
		}
		$html = '<div class="amk-pprog">';
		foreach ( $courses as $course ) {
			if ( 'publish' !== get_post_status( $course ) ) {
				continue;
			}
			$rows  = self::lessons( $uid, $course );
			$s     = self::summary( $rows );
			$pct   = AMK_LMS::percent( $uid, $course );
			$html .= '<details class="amk-pprog__course"><summary><span class="amk-pprog__name">' . esc_html( get_the_title( $course ) ) . '</span>';
			/* translators: 1 completed 2 lessons */
			$html .= '<span class="amk-pprog__sum">' . esc_html( sprintf( __( '%1$d of %2$d lessons complete', 'amk-platform' ), $s['done'], $s['lessons'] ) ) . ( $s['length'] ? ' · ' . esc_html( sprintf( /* translators: 1 watched 2 length */ __( 'watched %1$s of %2$s', 'amk-platform' ), AMK_Watch::words( $s['watched'] ), AMK_Watch::words( $s['length'] ) ) ) : '' ) . ( $s['skipped'] ? ' · <span class="amk-pprog__flag">⚠️ ' . esc_html( sprintf( /* translators: %d lessons */ _n( '%d skipped', '%d skipped', $s['skipped'], 'amk-platform' ), $s['skipped'] ) ) . '</span>' : '' ) . '</span>';
			/* translators: %d percent */
			$html .= '<span class="amk-progress" role="img" aria-label="' . esc_attr( sprintf( __( '%d%% complete', 'amk-platform' ), $pct ) ) . '"><span style="width:' . (int) $pct . '%"></span></span></summary>';
			$html .= '<ul class="amk-pprog__list">';
			foreach ( $rows as $r ) {
				$state = $r['completed'] ? __( 'Complete', 'amk-platform' ) : ( $r['watched'] ? __( 'Started', 'amk-platform' ) : __( 'Not started', 'amk-platform' ) );
				$html .= '<li class="amk-pprog__row' . ( $r['completed'] ? ' is-done' : '' ) . '"><span class="amk-pprog__lesson">' . esc_html( $r['title'] ) . '</span>';
				$html .= '<span class="amk-pprog__meta">' . esc_html( $state );
				if ( $r['video'] && ( $r['watched'] || $r['length'] ) ) {
					$html .= ' · ' . esc_html( self::watched_text( $r['watched'], $r['length'], $r['percent'] ) );
				}
				if ( $r['estimated'] && $r['watched'] ) {
					$html .= ' · ' . esc_html__( 'Estimated (Drive)', 'amk-platform' );
				}
				if ( $r['last'] ) {
					/* translators: %s date */
					$html .= ' · ' . esc_html( sprintf( __( 'last watched %s', 'amk-platform' ), wp_date( 'j M', strtotime( $r['last'] . ' UTC' ) ) ) );
				}
				if ( null !== $r['quiz'] ) {
					$html .= ' · ' . esc_html( self::quiz_text( $r['quiz'] ) );
				}
				$html .= '</span>' . ( $r['flag'] ? '<span class="amk-pprog__flag">⚠️ ' . esc_html__( 'Skipped', 'amk-platform' ) . ': ' . esc_html( $r['flag'] ) . '</span>' : '' ) . '</li>';
			}
			$html .= '</ul></details>';
		}
		return $html . '<p class="amk-muted amk-pprog__note">' . esc_html__( 'Watched time counts only the parts of each video really played. "Estimated (Drive)" is the time the lesson was open on screen: Google Drive\'s player cannot report more.', 'amk-platform' ) . '</p></div>';
	}
}
