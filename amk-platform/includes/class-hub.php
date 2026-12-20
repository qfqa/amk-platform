<?php
/**
 * Student hub markup: course library, lesson player, log in / sign up and
 * the student dashboard (with the private folder).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hub UI.
 */
class AMK_Hub {

	/**
	 * Fallback images for courses without a featured image.
	 *
	 * @var string[]
	 */
	private static $fallback = array( 'desk-flatlay.jpg', 'book-tabs.jpg', 'student-writing.jpg', 'books-stack.jpg', 'teacher-video-call.jpg', 'kid-video-class.jpg' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'guard_dashboard' ), 5 );
	}

	/**
	 * Guests visiting the dashboard go to the log in page (and come back).
	 */
	public static function guard_dashboard() {
		$id = amk_page_id( 'dashboard' );
		if ( $id && is_page( $id ) && ! is_user_logged_in() && ! amk_is_editor() ) {
			wp_safe_redirect( amk_page_url( 'login', '', array( 'redirect_to' => rawurlencode( get_permalink( $id ) ) ) ) );
			exit;
		}
	}

	/**
	 * Lesson count label.
	 *
	 * @param int $n Count.
	 * @return string
	 */
	public static function lessons_label( $n ) {
		/* translators: %d lessons */
		return sprintf( _n( '%d lesson', '%d lessons', $n, 'amk-platform' ), $n );
	}

	/**
	 * Course image.
	 *
	 * @param int $course Course.
	 * @param int $i      Index.
	 * @param string $class Class.
	 * @return string
	 */
	public static function course_img( $course, $i = 0, $class = 'amk-card__img' ) {
		$thumb = get_post_thumbnail_id( $course );
		return AMK_UI::img( $thumb ? $thumb : self::$fallback[ $i % count( self::$fallback ) ], get_the_title( $course ), $class, 'medium_large' );
	}

	/**
	 * Address of a course's picture (its featured image, or the first bundled photo).
	 *
	 * @param int $course Course (or lesson).
	 * @return string
	 */
	public static function course_img_url( $course ) {
		$thumb = $course ? (int) get_post_thumbnail_id( $course ) : 0;
		$url   = $thumb ? wp_get_attachment_image_url( $thumb, 'medium_large' ) : '';
		if ( $url ) {
			return $url;
		}
		$file = self::$fallback[0];
		$map  = (array) get_option( 'amk_media', array() );
		$url  = ! empty( $map[ $file ] ) ? wp_get_attachment_image_url( (int) $map[ $file ], 'medium_large' ) : '';
		return $url ? $url : AMK_URL . 'assets/images/' . $file;
	}

	/**
	 * One course card.
	 *
	 * @param WP_Post $c Course.
	 * @param int     $i Index.
	 * @param array   $o Labels.
	 * @return string
	 */
	public static function course_card( $c, $i, $o ) {
		$uid     = get_current_user_id();
		$free    = AMK_LMS::is_free_course( $c->ID );
		$access  = $uid && amk_user_has_access( $uid, $c->ID );
		$lessons = AMK_LMS::lesson_ids( $c->ID );
		$pct     = $uid ? AMK_LMS::percent( $uid, $c->ID ) : 0;
		$started = $uid && in_array( $c->ID, AMK_LMS::started_courses( $uid ), true );
		if ( $access || ( $free && ! $uid ) ) {
			$label = $started ? $o['continue_label'] : $o['start_label'];
			$url   = get_permalink( $c );
			$var   = 'navy';
		} else {
			$label = $free ? $o['start_label'] : $o['unlock_label'];
			$url   = $free ? get_permalink( $c ) : amk_resolve_link( $o['unlock_link'] );
			$var   = $free ? 'navy' : 'outline';
		}
		$excerpt = $c->post_excerpt;
		$html    = '<article class="amk-card amk-course-card amk-lift amk-zoom" data-kind="' . ( $free ? 'free' : 'paid' ) . '">';
		$res     = AMK_Access::resolve( $c );
		$html   .= '<div class="amk-card__media amk-card__media--169">' . self::course_img( $c->ID, $i ) . '<span class="amk-tag amk-tag--access amk-tag--' . esc_attr( $res['level'] ) . '">' . esc_html( AMK_Access::label( $res ) ) . '</span>';
		if ( $lessons ) {
			$total = 0;
			foreach ( $lessons as $lid ) {
				$total += AMK_Watch::duration( $lid );
			}
			$html .= '<span class="amk-card__count">' . esc_html( self::lessons_label( count( $lessons ) ) . ( $total ? ' · ' . AMK_Watch::words( $total ) : '' ) ) . '</span>';
		}
		$html .= '</div><div class="amk-card__body">';
		$html .= '<span class="amk-card__meta">' . esc_html( AMK_LMS::subject_label( $c->ID ) ) . '</span>';
		$html .= '<h3 class="amk-card__title">' . esc_html( get_the_title( $c ) ) . '</h3>';
		$html .= AMK_UI::text( $excerpt, 'p', 'amk-card__text' );
		if ( $uid && $access && $started ) {
			/* translators: %d percent */
			$html .= '<div class="amk-progress" role="img" aria-label="' . esc_attr( sprintf( __( '%d%% complete', 'amk-platform' ), $pct ) ) . '"><span style="width:' . (int) $pct . '%"></span></div>';
		}
		if ( ! $access && ! $free ) {
			$html .= '<span class="amk-card__lock">' . AMK_Icons::get( 'lock', 14 ) . esc_html__( 'Included for enrolled students', 'amk-platform' ) . '</span>';
		}
		$html .= '<a class="amk-btn amk-btn--block amk-btn--' . esc_attr( $var ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		return $html . '</div></article>';
	}

	/**
	 * Course library with filters.
	 *
	 * @param array $o Options.
	 * @return string
	 */
	public static function course_library( $o = array() ) {
		$o       = wp_parse_args(
			$o,
			array(
				'filters'        => true,
				'all_label'      => __( 'All courses', 'amk-platform' ),
				'free_label'     => __( 'Free', 'amk-platform' ),
				'paid_label'     => __( 'Paid', 'amk-platform' ),
				'start_label'    => __( 'Start course', 'amk-platform' ),
				'continue_label' => __( 'Continue', 'amk-platform' ),
				'unlock_label'   => __( 'Unlock with enrolment', 'amk-platform' ),
				'unlock_link'    => 'amk:page:classes',
				'limit'          => 0,
				'only'           => 'all',
			)
		);
		$courses = AMK_LMS::courses();
		if ( 'all' !== $o['only'] ) {
			$courses = array_values(
				array_filter(
					$courses,
					function ( $c ) use ( $o ) {
						return ( 'free' === $o['only'] ) === AMK_LMS::is_free_course( $c->ID );
					}
				)
			);
		}
		if ( $o['limit'] ) {
			$courses = array_slice( $courses, 0, (int) $o['limit'] );
		}
		if ( ! $courses ) {
			return '<p class="amk-empty">' . esc_html__( 'New courses are on their way. Check back soon.', 'amk-platform' ) . '</p>';
		}
		$html = '<div class="amk-library" data-amk-filter>';
		if ( $o['filters'] ) {
			/* translators: %d count */
			$count = sprintf( _n( '%d course', '%d courses', count( $courses ), 'amk-platform' ), count( $courses ) );
			$html .= '<div class="amk-toolbar"><div class="amk-seg" role="group" aria-label="' . esc_attr__( 'Filter courses', 'amk-platform' ) . '">';
			foreach ( array( 'all' => $o['all_label'], 'free' => $o['free_label'], 'paid' => $o['paid_label'] ) as $k => $l ) {
				$html .= '<button type="button" class="amk-seg__btn' . ( 'all' === $k ? ' is-active' : '' ) . '" data-filter="' . esc_attr( $k ) . '" aria-pressed="' . ( 'all' === $k ? 'true' : 'false' ) . '">' . esc_html( $l ) . '</button>';
			}
			$html .= '</div><span class="amk-toolbar__count" aria-live="polite" data-amk-count data-one="' . esc_attr__( '%d course', 'amk-platform' ) . '" data-many="' . esc_attr__( '%d courses', 'amk-platform' ) . '">' . esc_html( $count ) . '</span></div>';
		}
		$html .= '<div class="amk-grid amk-grid--courses">';
		foreach ( $courses as $i => $c ) {
			$html .= self::course_card( $c, $i, $o );
		}
		return $html . '</div></div>';
	}

	/* ---------------------------------------------------------------------
	 * Lesson player
	 * ------------------------------------------------------------------- */

	/**
	 * Resolve which lesson to show for the current request.
	 *
	 * @return int Lesson id (0 when none).
	 */
	public static function current_lesson() {
		$obj = get_queried_object();
		if ( $obj instanceof WP_Post ) {
			if ( 'amk_lesson' === $obj->post_type ) {
				return $obj->ID;
			}
			if ( 'amk_course' === $obj->post_type ) {
				$uid = get_current_user_id();
				$id  = $uid ? AMK_LMS::continue_lesson( $uid, $obj->ID ) : 0;
				if ( ! $id ) {
					$ids = AMK_LMS::lesson_ids( $obj->ID );
					$id  = $ids ? $ids[0] : 0;
				}
				return (int) $id;
			}
		}
		if ( isset( $_GET['lesson'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$id = absint( $_GET['lesson'] ); // phpcs:ignore WordPress.Security.NonceVerification
			return 'amk_lesson' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
		}
		return 0;
	}

	/**
	 * Lesson player.
	 *
	 * @param int   $lesson Lesson id.
	 * @param array $o      Labels.
	 * @return string
	 */
	public static function lesson_player( $lesson, $o = array() ) {
		$o = wp_parse_args(
			$o,
			array(
				'courses_label' => __( 'Courses', 'amk-platform' ),
				'list_title'    => __( 'Course lessons', 'amk-platform' ),
				'upsell_title'  => __( 'Want the full library?', 'amk-platform' ),
				'upsell_text'   => __( 'Enrolled students unlock every paid course.', 'amk-platform' ),
				'upsell_link'   => 'amk:page:classes',
				'upsell_label'  => __( 'See classes →', 'amk-platform' ),
				'stream_note'   => __( 'Streaming only · no downloads', 'amk-platform' ),
			)
		);
		if ( ! $lesson ) {
			if ( AMK_UI::can_see_notes() ) {
				return AMK_UI::editor_empty( __( 'Lesson player: it shows the lesson or course from the page address. On this page there is no lesson to show — open a course to see it working.', 'amk-platform' ) );
			}
			return '<p class="amk-empty">' . esc_html__( 'This lesson could not be found.', 'amk-platform' ) . ' <a href="' . esc_url( amk_page_url( 'courses' ) ) . '">' . esc_html__( 'Browse the course library', 'amk-platform' ) . '</a></p>';
		}
		$uid     = get_current_user_id();
		$course  = AMK_LMS::course_of( $lesson );
		$ids     = $course ? AMK_LMS::lesson_ids( $course ) : array( $lesson );
		$pos     = array_search( $lesson, $ids, true );
		$pos     = false === $pos ? 0 : $pos;
		$access  = amk_user_has_access( $uid, $lesson );
		$done    = $uid ? AMK_LMS::completed( $uid, $course ) : array();
		$pct     = $uid ? AMK_LMS::percent( $uid, $course ) : 0;
		$next    = isset( $ids[ $pos + 1 ] ) ? $ids[ $pos + 1 ] : 0;
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification
		$tab     = in_array( $tab, array( 'overview', 'files', 'notes', 'quiz' ), true ) ? $tab : 'overview';
		$quiz    = AMK_Quiz::has( $lesson );
		if ( 'quiz' === $tab && ! $quiz ) {
			$tab = 'overview';
		}
		// 1.2.0: "Lock Next lesson" — an earlier lesson must be completed first.
		$blocked = $uid && $access ? AMK_Watch::blocked_by( $uid, $lesson ) : 0;
		$rules   = AMK_Watch::rules( $course );
		$staff   = $uid && ( AMK_Caps::is_staff( $uid ) || user_can( $uid, 'edit_post', $lesson ) );
		if ( $uid && $access && ! $blocked ) {
			AMK_LMS::remember( $uid, $lesson );
		}

		$html  = '<div class="amk amk-player-page" data-amk-lesson="' . (int) $lesson . '">';
		// Course bar.
		$html .= '<div class="amk-coursebar"><div class="amk-container amk-coursebar__in"><div class="amk-coursebar__title">';
		$html .= '<span class="amk-crumbs"><a href="' . esc_url( amk_page_url( 'courses' ) ) . '">' . esc_html( $o['courses_label'] ) . '</a> / ' . esc_html( AMK_LMS::subject_label( $course ) ) . '</span>';
		$html .= '<strong class="amk-coursebar__name">' . esc_html( $course ? get_the_title( $course ) : get_the_title( $lesson ) ) . '</strong></div>';
		if ( $uid ) {
			/* translators: %d percent */
			$html .= '<div class="amk-coursebar__progress"><span data-amk-pct-label>' . esc_html( sprintf( __( '%d%% complete', 'amk-platform' ), $pct ) ) . '</span><div class="amk-progress amk-progress--wide"><span data-amk-pct style="width:' . (int) $pct . '%"></span></div></div>';
		}
		$html .= '</div></div>';

		$html .= '<div class="amk-container amk-player-layout"><div class="amk-player-main">';
		$html .= self::video_area( $lesson, $course, $access, $o, $blocked );
		$watch = $uid && $access && ! $blocked && AMK_Video::has_video( $lesson );
		if ( $watch ) {
			$html .= AMK_Watch::panel( $uid, $lesson );
		}

		// Lesson panel.
		$html .= '<div class="amk-panel">';
		$html .= '<div class="amk-panel__head"><div>';
		/* translators: 1 n 2 total */
		$html .= '<span class="amk-muted">' . esc_html( sprintf( __( 'Lesson %1$d of %2$d', 'amk-platform' ), $pos + 1, count( $ids ) ) ) . '</span>';
		$cres  = AMK_Access::resolve( $lesson );
		$html .= '<span class="amk-alabel amk-alabel--' . esc_attr( $cres['preview'] ? 'preview' : $cres['level'] ) . '">' . esc_html( AMK_Access::label( $cres ) ) . '</span>';
		$html .= '<h1 class="amk-panel__title">' . esc_html( get_the_title( $lesson ) ) . '</h1></div><div class="amk-panel__actions">';
		$is_done = in_array( $lesson, $done, true );
		if ( $uid && $access && ! $blocked ) {
			$can     = $is_done || AMK_Watch::can_complete( $uid, $lesson );
			$qblock  = ! $is_done && AMK_Quiz::blocks( $uid, $lesson );
			$html   .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-inline-form" data-amk-progress>';
			$html   .= '<input type="hidden" name="action" value="amk_progress"><input type="hidden" name="lesson" value="' . (int) $lesson . '"><input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( 'amk_lms' ) ) . '">';
			$html   .= '<input type="hidden" name="done" value="' . ( $is_done ? '0' : '1' ) . '">';
			// Locked until the minimum is watched (the server checks again when it is pressed).
			$why     = $qblock && AMK_Watch::can_complete_watch( $uid, $lesson ) ? __( 'Pass the quiz first', 'amk-platform' ) : sprintf( /* translators: %d percent */ __( 'Watch at least %d%% of the video first', 'amk-platform' ), $rules['min'] );
			$lock    = ! $can ? ' disabled aria-describedby="' . esc_attr( $watch ? 'amk-watch-msg-' . (int) $lesson : 'amk-quiz-status-' . (int) $lesson ) . '" title="' . esc_attr( $why ) . '"' : '';
			$html   .= '<button type="submit" class="amk-btn ' . ( $is_done ? 'amk-btn--done' : 'amk-btn--outline' ) . ( $can ? '' : ' is-locked' ) . '" aria-pressed="' . ( $is_done ? 'true' : 'false' ) . '" data-label-done="' . esc_attr__( '✓ Completed', 'amk-platform' ) . '" data-label-todo="' . esc_attr__( 'Mark complete', 'amk-platform' ) . '"' . $lock . '>' . ( $can ? '' : AMK_Icons::get( 'lock', 14 ) ) . esc_html( $is_done ? __( '✓ Completed', 'amk-platform' ) : __( 'Mark complete', 'amk-platform' ) ) . '</button></form>';
		}
		if ( $next ) {
			if ( $uid && $access && ! $staff && $rules['lock_next'] && ( $blocked || ! $is_done ) ) {
				// The next lesson opens once this one is complete (amk.js unlocks the button straight away).
				$html .= '<a class="amk-btn amk-btn--navy is-locked" role="link" aria-disabled="true" data-amk-next="' . esc_url( get_permalink( $next ) ) . '" title="' . esc_attr__( 'Complete this lesson to unlock the next one', 'amk-platform' ) . '">' . AMK_Icons::get( 'lock', 14 ) . esc_html__( 'Next lesson', 'amk-platform' ) . '</a>';
			} else {
				$html .= '<a class="amk-btn amk-btn--navy" href="' . esc_url( get_permalink( $next ) ) . '">' . esc_html__( 'Next lesson →', 'amk-platform' ) . '</a>';
			}
		}
		$html .= '</div></div>';

		if ( $access && ! $blocked ) {
			$tabs  = array(
				'overview' => __( 'Overview', 'amk-platform' ),
				'files'    => __( 'Resources', 'amk-platform' ),
			);
			if ( $quiz ) {
				$tabs['quiz'] = __( 'Quiz', 'amk-platform' );
			}
			if ( $uid ) {
				$tabs['notes'] = __( 'My notes', 'amk-platform' );
			}
			$base  = get_permalink( $lesson );
			$html .= '<div class="amk-tabs" id="amk-lesson-tabs" data-amk-tabs><div class="amk-tabs__list" role="tablist" aria-label="' . esc_attr__( 'Lesson sections', 'amk-platform' ) . '">';
			foreach ( $tabs as $k => $l ) {
				$html .= '<a role="tab" class="amk-tabs__tab' . ( $k === $tab ? ' is-active' : '' ) . '" id="amk-tab-' . esc_attr( $k ) . '" href="' . esc_url( add_query_arg( 'tab', $k, $base ) . '#amk-lesson-tabs' ) . '" aria-controls="amk-panel-' . esc_attr( $k ) . '" aria-selected="' . ( $k === $tab ? 'true' : 'false' ) . '" data-tab="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</a>';
			}
			$html .= '</div>';
			// Overview.
			$content = trim( (string) get_post_field( 'post_content', $lesson ) );
			$ov      = $content && ! amk_has_placeholder( wp_strip_all_tags( $content ) ) ? wp_kses_post( wpautop( $content ) ) : AMK_UI::text( wp_strip_all_tags( $content ), 'p' );
			$html   .= '<div class="amk-tabs__panel" role="tabpanel" id="amk-panel-overview" aria-labelledby="amk-tab-overview"' . ( 'overview' === $tab ? '' : ' hidden' ) . '>' . ( $ov ? $ov : '<p class="amk-muted">' . esc_html__( 'Watch the video above, then mark the lesson complete.', 'amk-platform' ) . '</p>' ) . '</div>';
			// Files.
			$files = AMK_LMS::files( $lesson );
			$fh    = '';
			foreach ( $files as $f ) {
				$view = 'view' === $f['mode'];
				$fh  .= '<li class="amk-filerow"><span>' . AMK_Icons::get( 'file', 18 ) . esc_html( $f['name'] ) . ( $view ? ' <span class="amk-muted">' . esc_html__( '(view only)', 'amk-platform' ) . '</span>' : '' ) . '</span><a href="' . esc_url( AMK_LMS::file_url( $lesson, $f['id'] ) ) . '"' . ( $view ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $view ? __( 'Open', 'amk-platform' ) : __( 'Download', 'amk-platform' ) ) . '</a></li>';
			}
			$gdoc  = get_post_meta( $lesson, '_amk_gdoc_url', true );
			if ( $gdoc && amk_normalize_url( $gdoc ) ) {
				$fh .= '<li class="amk-filerow"><span>' . AMK_Icons::get( 'link', 18 ) . esc_html__( 'Lesson document', 'amk-platform' ) . '</span><a href="' . esc_url( $gdoc ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open', 'amk-platform' ) . '</a></li>';
			}
			$html .= '<div class="amk-tabs__panel" role="tabpanel" id="amk-panel-files" aria-labelledby="amk-tab-files"' . ( 'files' === $tab ? '' : ' hidden' ) . '>' . ( $fh ? '<ul class="amk-filelist">' . $fh . '</ul>' : '<p class="amk-muted">' . esc_html__( 'There are no extra resources for this lesson.', 'amk-platform' ) . '</p>' ) . '</div>';
			if ( $quiz ) {
				$html .= '<div class="amk-tabs__panel" role="tabpanel" id="amk-panel-quiz" aria-labelledby="amk-tab-quiz"' . ( 'quiz' === $tab ? '' : ' hidden' ) . '>' . AMK_Quiz::panel( $uid, $lesson ) . '</div>';
			}
			if ( $uid ) {
				$note  = AMK_LMS::get_note( $uid, $lesson );
				$html .= '<div class="amk-tabs__panel" role="tabpanel" id="amk-panel-notes" aria-labelledby="amk-tab-notes"' . ( 'notes' === $tab ? '' : ' hidden' ) . '>';
				$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-form amk-notes" data-amk-note><input type="hidden" name="action" value="amk_note"><input type="hidden" name="lesson" value="' . (int) $lesson . '"><input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( 'amk_lms' ) ) . '">';
				$html .= '<label for="amk-note-' . (int) $lesson . '">' . esc_html__( 'My notes for this lesson', 'amk-platform' ) . '</label><textarea id="amk-note-' . (int) $lesson . '" name="note" rows="5" placeholder="' . esc_attr__( 'Type your notes…', 'amk-platform' ) . '">' . esc_textarea( $note ) . '</textarea>';
				$html .= '<div class="amk-notes__foot"><span class="amk-muted" role="status" aria-live="polite" data-amk-note-status>' . esc_html__( 'Notes are private to you and save automatically.', 'amk-platform' ) . '</span><button type="submit" class="amk-btn amk-btn--navy amk-btn--sm">' . esc_html__( 'Save notes', 'amk-platform' ) . '</button></div></form></div>';
			}
			$html .= '</div>';
		}
		$html .= '</div></div>';

		// Sidebar.
		// On phones the list folds away below the video; on wide screens it is
		// always open (the summary is not clickable there).
		$html .= '<aside class="amk-lessons" aria-label="' . esc_attr( $o['list_title'] ) . '"><details class="amk-lessons__fold" open data-amk-fold>';
		/* translators: 1: lesson number, 2: number of lessons */
		$html .= '<summary class="amk-lessons__title"><span>' . esc_html( $o['list_title'] ) . '</span><span class="amk-lessons__count">' . esc_html( sprintf( __( '%1$d of %2$d', 'amk-platform' ), $pos + 1, count( $ids ) ) ) . '</span><span class="amk-lessons__chev" aria-hidden="true"></span></summary><ol class="amk-lessons__list">';
		$rows = $uid ? AMK_Watch::rows_for( $uid, $course ) : array();
		$gate = false; // An earlier lesson is not complete yet (with "Lock Next lesson").
		foreach ( $ids as $n => $lid ) {
			$is_cur  = $lid === $lesson;
			$is_done = in_array( $lid, $done, true );
			$can     = amk_user_has_access( $uid, $lid );
			$seq     = $can && $gate && $uid && ! $staff && $rules['lock_next'];
			if ( $can && ! $is_done ) {
				$gate = true;
			}
			$can     = $can && ! $seq;
			$icon    = $is_done ? '✓' : ( $can ? (string) ( $n + 1 ) : '' );
			$len     = AMK_Watch::duration( $lid );
			$dur     = $len ? AMK_Watch::clock( $len ) : '';
			$html   .= '<li><a class="amk-lessons__item' . ( $is_cur ? ' is-current' : '' ) . ( $is_done ? ' is-done' : '' ) . ( $can ? '' : ' is-locked' ) . '" href="' . esc_url( get_permalink( $lid ) ) . '"' . ( $is_cur ? ' aria-current="page"' : '' ) . '>';
			$html   .= '<span class="amk-lessons__num" aria-hidden="true">' . ( $can ? esc_html( $icon ) : AMK_Icons::get( 'lock', 14 ) ) . '</span>';
			$html   .= '<span class="amk-lessons__text"><span class="amk-lessons__name">' . esc_html( get_the_title( $lid ) ) . '</span>';
			$lres    = AMK_Access::resolve( $lid );
			$html   .= '<span class="amk-alabel amk-alabel--' . esc_attr( $lres['preview'] ? 'preview' : $lres['level'] ) . '">' . esc_html( AMK_Access::label( $lres ) ) . '</span>';
			$meta    = array();
			if ( $dur && ! amk_has_placeholder( $dur ) ) {
				$meta[] = $dur;
			}
			if ( $is_done ) {
				$meta[] = __( 'Completed', 'amk-platform' );
			} elseif ( $seq ) {
				$meta[] = __( 'Complete the lessons before', 'amk-platform' );
			} elseif ( ! $can ) {
				$meta[] = __( 'Locked', 'amk-platform' );
			} elseif ( ! empty( $rows[ $lid ] ) && $rows[ $lid ]['watched_seconds'] > 0 && $len ) {
				/* translators: %d percent */
				$meta[] = sprintf( __( '%d%% watched', 'amk-platform' ), min( 100, (int) floor( $rows[ $lid ]['watched_seconds'] * 100 / $len ) ) );
			}
			$html .= $meta ? '<span class="amk-lessons__meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>' : '';
			$html .= '</span></a></li>';
		}
		$html .= '</ol>';
		if ( ! AMK_Access::is_student( $uid ) && ! AMK_Caps::is_staff( $uid ) ) {
			$html .= '<div class="amk-upsell"><strong>' . esc_html( $o['upsell_title'] ) . '</strong><span>' . esc_html( $o['upsell_text'] ) . '</span>' . AMK_UI::btn( $o['upsell_label'], $o['upsell_link'], 'link' ) . '</div>';
		}
		$html .= '</details></aside></div></div>';
		return $html;
	}

	/**
	 * Video area (embed only when the viewer has access).
	 *
	 * @param int   $lesson Lesson.
	 * @param int   $course Course.
	 * @param bool  $access Access.
	 * @param array $o       Labels.
	 * @param int   $blocked Earlier lesson to complete first ("Lock Next lesson"), 0 = none.
	 * @return string
	 */
	public static function video_area( $lesson, $course, $access, $o, $blocked = 0 ) {
		$bg = self::course_img( $course ? $course : $lesson, 0, 'amk-player__bg' );
		if ( $access && $blocked ) {
			// "Lock Next lesson": no video until the earlier lesson is complete.
			$html  = '<div class="amk-lockcard amk-player--locked amk-player--sequence">' . $bg . '<div class="amk-lockcard__in">' . AMK_Icons::get( 'lock', 28 );
			$html .= '<strong>' . esc_html__( 'Complete the lesson before first', 'amk-platform' ) . '</strong>';
			/* translators: %s lesson title */
			$html .= '<span>' . esc_html( sprintf( __( 'This lesson opens when you have completed "%s".', 'amk-platform' ), get_the_title( $blocked ) ) ) . '</span>';
			$html .= '<div class="amk-btn-row">' . AMK_UI::btn( __( 'Go to that lesson', 'amk-platform' ), get_permalink( $blocked ), 'gold' ) . '</div>';
			return $html . '</div></div>';
		}
		if ( ! $access ) {
			// What this lesson needs (lesson → course → site), not just the course type.
			$free  = 'free_account' === AMK_Access::level( $lesson );
			$guest = ! is_user_logged_in();
			// Locked and "coming soon" boxes grow with their content (no 16:9 box): only the real player is 16:9.
			$html = '<div class="amk-lockcard amk-player--locked">' . $bg . '<div class="amk-lockcard__in">' . AMK_Icons::get( 'lock', 28 );
			if ( $guest && AMK_Features::blocked( 'login' ) ) {
				// Log in is switched off: say it is opening soon instead of offering a log in that cannot work.
				$html .= '<strong>' . esc_html__( 'Opening soon', 'amk-platform' ) . '</strong><span>' . esc_html( AMK_Features::message( 'login' ) ) . '</span>';
				$html .= '<div class="amk-btn-row">' . AMK_UI::btn( __( 'Contact us', 'amk-platform' ), AMK_Features::contact_url( 'login' ), 'gold' ) . '</div>';
			} elseif ( $guest && $free ) {
				$back  = get_permalink( $lesson );
				$html .= '<strong>' . esc_html__( 'Free with an account', 'amk-platform' ) . '</strong><span>' . esc_html__( 'Create a free account (or log in) to watch this lesson.', 'amk-platform' ) . '</span>';
				$html .= '<div class="amk-btn-row">' . AMK_UI::btn( __( 'Create free account', 'amk-platform' ), amk_page_url( 'login', '', array( 'tab' => 'signup', 'redirect_to' => rawurlencode( $back ) ) ), 'gold' ) . AMK_UI::btn( __( 'Log in', 'amk-platform' ), amk_page_url( 'login', '', array( 'redirect_to' => rawurlencode( $back ) ) ), 'white' ) . '</div>';
			} else {
				$html .= '<strong>' . esc_html__( 'For enrolled students', 'amk-platform' ) . '</strong><span>' . esc_html__( 'This lesson is part of a paid course. It unlocks when you join a class.', 'amk-platform' ) . '</span>';
				$html .= '<div class="amk-btn-row">' . AMK_UI::btn( __( 'See classes', 'amk-platform' ), 'amk:page:classes', 'gold' ) . ( $guest ? AMK_UI::btn( __( 'Log in', 'amk-platform' ), amk_page_url( 'login', '', array( 'redirect_to' => rawurlencode( get_permalink( $lesson ) ) ) ), 'white' ) : '' ) . '</div>';
			}
			return $html . '</div></div>';
		}
		if ( ! AMK_Video::has_video( $lesson ) ) {
			$html = '<div class="amk-lockcard amk-player--soon">' . $bg . '<div class="amk-lockcard__in">' . AMK_Icons::get( 'video', 28 ) . '<strong>' . esc_html__( 'Video coming soon', 'amk-platform' ) . '</strong><span>' . esc_html__( 'This lesson\'s video is being added. Please check back soon.', 'amk-platform' ) . '</span>';
			if ( current_user_can( 'edit_post', $lesson ) ) {
				$html .= '<div class="amk-btn-row"><a class="amk-btn amk-btn--gold" href="' . esc_url( admin_url( 'admin.php?page=amk-video-links#lesson-' . $lesson ) ) . '">' . esc_html__( 'Add the Drive link', 'amk-platform' ) . '</a></div>';
			}
			return $html . '</div></div>';
		}
		$html = AMK_Player::box( $lesson, $course );
		$html .= '<p class="amk-player__note">' . AMK_Icons::get( 'lock', 14 ) . esc_html( $o['stream_note'] ) . '</p>';
		if ( ! is_user_logged_in() ) {
			$login = AMK_Features::blocked( 'login' ) ? '' : amk_page_url( 'login', '', array( 'redirect_to' => rawurlencode( get_permalink( $lesson ) ) ) );
			$html .= '<p class="amk-guest-note">' . AMK_Icons::get( 'user', 16 ) . '<span>' . ( $login ? '<a href="' . esc_url( $login ) . '">' . esc_html__( 'Log in', 'amk-platform' ) . '</a> ' . esc_html__( 'to save your progress and notes.', 'amk-platform' ) : esc_html__( 'Your progress and notes are saved when you are logged in.', 'amk-platform' ) ) . '</span></p>';
		}
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Log in / sign up
	 * ------------------------------------------------------------------- */

	/**
	 * Auth forms.
	 *
	 * @param array $o Options.
	 * @return string
	 */
	public static function auth( $o = array() ) {
		$o = wp_parse_args(
			$o,
			array(
				'default_tab'   => 'login',
				'login_title'   => __( 'Welcome back', 'amk-platform' ),
				'login_sub'     => __( 'Log in to your student hub.', 'amk-platform' ),
				'signup_title'  => __( 'Create your free account', 'amk-platform' ),
				'signup_sub'    => __( 'Get instant access to free courses and resources.', 'amk-platform' ),
				'login_tab'     => __( 'Log in', 'amk-platform' ),
				'signup_tab'    => __( 'Create free account', 'amk-platform' ),
				'back_label'    => __( '← Back to website', 'amk-platform' ),
				'terms_note'    => __( 'By continuing you agree to our {terms} and {privacy}.', 'amk-platform' ),
			)
		);
		if ( is_user_logged_in() && ! amk_is_editor() ) {
			$u = wp_get_current_user();
			return '<div class="amk-auth__card" id="amk-auth"><h1 class="amk-auth__title">' . esc_html__( 'You\'re logged in', 'amk-platform' ) . '</h1>'
				/* translators: %s name */
				. '<p class="amk-muted">' . esc_html( sprintf( __( 'Logged in as %s.', 'amk-platform' ), $u->display_name ) ) . '</p>'
				. '<div class="amk-btn-row">' . AMK_UI::btn( __( 'Go to my dashboard', 'amk-platform' ), 'amk:page:dashboard', 'navy' ) . '<a class="amk-btn amk-btn--outline" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Log out', 'amk-platform' ) . '</a></div></div>';
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$tab      = isset( $_GET['tab'] ) && 'signup' === $_GET['tab'] ? 'signup' : ( isset( $_GET['tab'] ) && 'login' === $_GET['tab'] ? 'login' : $o['default_tab'] );
		$code     = isset( $_GET['amk_auth'] ) ? sanitize_key( wp_unslash( $_GET['amk_auth'] ) ) : '';
		$redirect = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '';
		$join     = isset( $_GET['amk_msg'] ) && 'join' === $_GET['amk_msg'];
		// phpcs:enable
		$msg = '';
		if ( 'reset_sent' === $code ) {
			$msg = '<div class="amk-form__status is-success" role="status">' . esc_html__( 'Check your email: we have sent you a link to choose a new password.', 'amk-platform' ) . '</div>';
		} elseif ( $code && AMK_Auth::message( $code ) ) {
			$msg = '<div class="amk-form__status is-error" role="alert">' . esc_html( AMK_Auth::message( $code ) ) . '</div>';
		} elseif ( $join ) {
			$msg = '<div class="amk-form__status is-info" role="status">' . esc_html( AMK_Auth::message( 'join' ) ) . '</div>';
		}
		$post = esc_url( admin_url( 'admin-post.php' ) );
		$red  = '<input type="hidden" name="redirect_to" value="' . esc_attr( $redirect ) . '">';

		$html  = '<div class="amk-auth__card" id="amk-auth" data-amk-auth data-tab="' . esc_attr( $tab ) . '">';
		$html .= '<a class="amk-auth__back" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $o['back_label'] ) . '</a>';
		$html .= '<div class="amk-auth__head" data-auth-head="login"' . ( 'login' === $tab ? '' : ' hidden' ) . '><h1 class="amk-auth__title">' . esc_html( $o['login_title'] ) . '</h1><p class="amk-muted">' . esc_html( $o['login_sub'] ) . '</p></div>';
		$html .= '<div class="amk-auth__head" data-auth-head="signup"' . ( 'signup' === $tab ? '' : ' hidden' ) . '><h1 class="amk-auth__title">' . esc_html( $o['signup_title'] ) . '</h1><p class="amk-muted">' . esc_html( $o['signup_sub'] ) . '</p></div>';
		$html .= '<div class="amk-seg amk-seg--full" role="tablist" aria-label="' . esc_attr__( 'Log in or create an account', 'amk-platform' ) . '">';
		foreach ( array( 'login' => $o['login_tab'], 'signup' => $o['signup_tab'] ) as $k => $l ) {
			$html .= '<a role="tab" class="amk-seg__btn' . ( $k === $tab ? ' is-active' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', $k ) . '#amk-auth' ) . '" data-auth-tab="' . esc_attr( $k ) . '" aria-selected="' . ( $k === $tab ? 'true' : 'false' ) . '" aria-controls="amk-auth-' . esc_attr( $k ) . '" id="amk-auth-tab-' . esc_attr( $k ) . '">' . esc_html( $l ) . '</a>';
		}
		$html .= '</div>' . $msg;

		// Log in.
		$html .= '<form class="amk-form amk-form--auth" id="amk-auth-login" role="tabpanel" aria-labelledby="amk-auth-tab-login" method="post" action="' . $post . '" data-amk-auth-form="login" novalidate' . ( 'login' === $tab ? '' : ' hidden' ) . '>';
		$html .= '<input type="hidden" name="action" value="amk_login"><input type="hidden" name="amk_nonce" value="' . esc_attr( wp_create_nonce( 'amk_login' ) ) . '" data-amk-nonce="amk_login">' . $red;
		$html .= '<div class="amk-form__status" role="status" aria-live="polite"></div>';
		$html .= AMK_UI::field( 'text', 'log', __( 'Email or username', 'amk-platform' ), array( 'required' => true, 'autocomplete' => 'username', 'id' => 'amk-l-email' ) );
		$html .= '<div class="amk-field amk-field--password"><div class="amk-field__row"><label for="amk-l-pass">' . esc_html__( 'Password', 'amk-platform' ) . '</label><a href="' . esc_url( wp_lostpassword_url( amk_page_url( 'login', '', array( 'amk_auth' => 'reset_sent' ) ) ) ) . '">' . esc_html__( 'Forgot password?', 'amk-platform' ) . '</a></div><input type="password" id="amk-l-pass" name="pwd" required autocomplete="current-password" aria-describedby="amk-l-pass-err"><span class="amk-field__error" id="amk-l-pass-err" data-amk-error="pwd"></span></div>';
		$html .= '<label class="amk-check"><input type="checkbox" name="remember" value="1"><span>' . esc_html__( 'Keep me logged in on this device', 'amk-platform' ) . '</span></label>';
		$html .= '<button type="submit" class="amk-btn amk-btn--navy amk-btn--block amk-btn--lg" data-amk-submit>' . esc_html( $o['login_tab'] ) . '</button></form>';

		// Sign up.
		$html .= '<form class="amk-form amk-form--auth" id="amk-auth-signup" role="tabpanel" aria-labelledby="amk-auth-tab-signup" method="post" action="' . $post . '" data-amk-auth-form="signup" novalidate' . ( 'signup' === $tab ? '' : ' hidden' ) . '>';
		$html .= '<input type="hidden" name="action" value="amk_register"><input type="hidden" name="amk_nonce" value="' . esc_attr( wp_create_nonce( 'amk_register' ) ) . '" data-amk-nonce="amk_register">' . $red;
		$html .= '<div class="amk-form__status" role="status" aria-live="polite"></div>';
		$html .= AMK_UI::field( 'text', 'name', __( 'Full name', 'amk-platform' ), array( 'required' => true, 'autocomplete' => 'name', 'id' => 'amk-s-name' ) );
		$html .= AMK_UI::field( 'email', 'email', __( 'Email', 'amk-platform' ), array( 'required' => true, 'autocomplete' => 'email', 'id' => 'amk-s-email' ) );
		$html .= AMK_UI::field( 'password', 'password', __( 'Password', 'amk-platform' ), array( 'required' => true, 'autocomplete' => 'new-password', 'id' => 'amk-s-pass', 'help' => __( 'At least 8 characters.', 'amk-platform' ), 'attrs' => ' minlength="8"' ) );
		$html .= AMK_UI::field( 'select', 'account_type', __( 'I am a…', 'amk-platform' ), array( 'required' => true, 'id' => 'amk-s-type', 'options' => array( 'student' => __( 'Student', 'amk-platform' ), 'parent' => __( 'Parent or guardian', 'amk-platform' ) ), 'attrs' => ' data-amk-account-type' ) );
		$html .= '<div class="amk-auth__student" data-amk-student-only>';
		$html .= AMK_UI::field( 'select', 'year', __( 'Year group', 'amk-platform' ), array( 'required' => true, 'id' => 'amk-s-year', 'options' => array( '' => __( 'Choose…', 'amk-platform' ), 'Year 10' => __( 'Year 10', 'amk-platform' ), 'Year 11' => __( 'Year 11', 'amk-platform' ), 'Other' => __( 'Other', 'amk-platform' ) ) ) );
		$html .= AMK_UI::field( 'email', 'parent_email', __( 'Parent or guardian\'s email', 'amk-platform' ), array( 'required' => true, 'id' => 'amk-s-pemail', 'help' => __( 'Students are under 18, so we let a parent or guardian know about the account.', 'amk-platform' ) ) );
		$html .= AMK_UI::field( 'checkbox', 'parent_consent', esc_html( AMK_Auth::consent_wording() ), array( 'required' => true, 'id' => 'amk-s-consent' ) );
		$html .= '</div>';
		$html .= AMK_UI::field( 'checkbox', 'terms', AMK_UI::consent_label( __( 'I agree to the {terms} and {privacy}.', 'amk-platform' ) ), array( 'required' => true, 'id' => 'amk-s-terms' ) );
		$html .= '<button type="submit" class="amk-btn amk-btn--navy amk-btn--block amk-btn--lg" data-amk-submit>' . esc_html( $o['signup_tab'] ) . '</button></form>';
		$html .= '<p class="amk-auth__note">' . AMK_UI::consent_label( $o['terms_note'] ) . '</p>';
		return $html . '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Dashboard
	 * ------------------------------------------------------------------- */

	/**
	 * Dashboard.
	 *
	 * @param array $o Labels.
	 * @return string
	 */
	public static function dashboard( $o = array() ) {
		$o   = wp_parse_args(
			$o,
			array(
				'hub_name'       => __( 'AMK Hub', 'amk-platform' ),
				'upgrade_title'  => __( 'Unlock every paid course', 'amk-platform' ),
				'upgrade_text'   => __( 'Join a class to get live weekly lessons, every paid course and your own private folder.', 'amk-platform' ),
				'upgrade_button' => __( 'See classes', 'amk-platform' ),
				'join_button'    => __( 'Join now', 'amk-platform' ),
			)
		);
		$uid = get_current_user_id();
		if ( ! $uid ) {
			if ( amk_is_editor() ) {
				return AMK_UI::editor_empty( __( 'Student dashboard: visitors who are not logged in are sent to the Log in page. Log in as a student to see the dashboard.', 'amk-platform' ) );
			}
			return '<p class="amk-empty">' . esc_html__( 'Please log in to see your dashboard.', 'amk-platform' ) . ' ' . AMK_UI::btn( __( 'Log in', 'amk-platform' ), 'amk:page:login', 'link' ) . '</p>';
		}
		$user    = wp_get_current_user();
		$student = AMK_Access::is_student( $uid ) || AMK_Caps::is_staff( $uid );
		$parent  = AMK_Access::is_parent( $uid );
		// phpcs:disable WordPress.Security.NonceVerification
		$view    = isset( $_GET['view'] ) && 'folder' === $_GET['view'] ? 'folder' : 'overview';
		$child   = isset( $_GET['student'] ) ? absint( $_GET['student'] ) : 0;
		// phpcs:enable
		$children = $parent ? AMK_Access::children_of( $uid ) : array();
		if ( $parent && $child && ! in_array( $child, $children, true ) ) {
			$child = 0;
		}
		$base  = get_permalink();
		$tutor = amk_setting( 'tutor_name' );
		$first = $user->first_name ? $user->first_name : $user->display_name;

		// Sidebar.
		$nav  = '<aside class="amk-dash__side"><a class="amk-dash__brand" href="' . esc_url( home_url( '/' ) ) . '"><span class="amk-brand__mark amk-brand__mark--gold" aria-hidden="true">A</span><span>' . esc_html( $o['hub_name'] ) . '</span></a><nav class="amk-dash__nav" aria-label="' . esc_attr__( 'Dashboard', 'amk-platform' ) . '">';
		$nav .= '<a href="' . esc_url( remove_query_arg( array( 'view', 'student' ), $base ) ) . '"' . ( 'overview' === $view ? ' class="is-active" aria-current="page"' : '' ) . '>' . AMK_Icons::get( 'home', 18 ) . esc_html__( 'Dashboard', 'amk-platform' ) . '</a>';
		if ( $student ) {
			$nav .= '<a href="' . esc_url( add_query_arg( 'view', 'folder', $base ) ) . '#amk-folder"' . ( 'folder' === $view ? ' class="is-active" aria-current="page"' : '' ) . '>' . AMK_Icons::get( 'folder', 18 ) . esc_html__( 'My private folder', 'amk-platform' ) . '</a>';
		}
		foreach ( $children as $cid ) {
			$cu = get_userdata( $cid );
			if ( $cu ) {
				/* translators: %s child name */
				$nav .= '<a href="' . esc_url( add_query_arg( array( 'view' => 'folder', 'student' => $cid ), $base ) ) . '"' . ( 'folder' === $view && $child === $cid ? ' class="is-active" aria-current="page"' : '' ) . '>' . AMK_Icons::get( 'folder', 18 ) . esc_html( sprintf( __( '%s\'s folder', 'amk-platform' ), $cu->first_name ? $cu->first_name : $cu->display_name ) ) . '</a>';
			}
		}
		$nav .= '<a href="' . esc_url( amk_page_url( 'courses' ) ) . '">' . AMK_Icons::get( 'video', 18 ) . esc_html__( 'Course library', 'amk-platform' ) . '</a>';
		$nav .= '<a href="' . esc_url( amk_page_url( 'resources' ) ) . '">' . AMK_Icons::get( 'basket', 18 ) . esc_html__( 'Resources shop', 'amk-platform' ) . '</a>';
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$nav .= '<a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . AMK_Icons::get( 'user', 18 ) . esc_html__( 'Orders & membership', 'amk-platform' ) . '</a>';
		}
		$nav .= '<a class="amk-dash__logout" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . AMK_Icons::get( 'logout', 18 ) . esc_html__( 'Log out', 'amk-platform' ) . '</a></nav></aside>';

		// Badge.
		if ( $student ) {
			$groups = array_filter( array_map( 'get_the_title', AMK_Access::groups_of( $uid ) ) );
			$badge  = __( 'Enrolled', 'amk-platform' ) . ( $groups ? ' · ' . implode( ', ', $groups ) : '' );
			$bcls   = 'amk-pill--gold';
		} elseif ( $parent ) {
			$badge = __( 'Parent account', 'amk-platform' );
			$bcls  = 'amk-pill--blue';
		} else {
			$badge = __( 'Free account', 'amk-platform' );
			$bcls  = 'amk-pill--open';
		}
		$viewing = 'folder' === $view && $child ? get_userdata( $child ) : null;
		$kicker  = 'folder' === $view ? ( $viewing ? __( 'Read only', 'amk-platform' ) : sprintf( /* translators: %s tutor */ __( 'Only you & %s', 'amk-platform' ), $tutor ) ) : __( 'Welcome back', 'amk-platform' );
		/* translators: %s name */
		$title = 'folder' === $view ? ( $viewing ? sprintf( __( '%s\'s folder', 'amk-platform' ), $viewing->display_name ) : __( 'My private folder', 'amk-platform' ) ) : sprintf( __( 'Hi, %s', 'amk-platform' ), $first );

		$main  = '<div class="amk-dash__main"><div class="amk-dash__top"><div><span class="amk-muted">' . esc_html( $kicker ) . '</span><h1 class="amk-dash__title">' . esc_html( $title ) . '</h1></div>';
		$main .= '<div class="amk-dash__who"><span class="amk-pill ' . esc_attr( $bcls ) . '">' . esc_html( $badge ) . '</span><span class="amk-avatar" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $first, 0, 1 ) ) ) . '</span></div></div>';

		if ( 'folder' === $view ) {
			$main .= self::folder_view( $viewing ? $child : ( $student ? $uid : 0 ), (bool) $viewing );
		} else {
			$main .= self::overview( $uid, $student, $parent, $children, $o );
		}
		$main .= '</div>';
		return '<div class="amk amk-dash">' . $nav . $main . '</div>';
	}

	/**
	 * Overview panels.
	 *
	 * @param int   $uid      User.
	 * @param bool  $student  Student.
	 * @param bool  $parent   Parent.
	 * @param int[] $children Children.
	 * @param array $o        Labels.
	 * @return string
	 */
	private static function overview( $uid, $student, $parent, $children, $o ) {
		$tutor = amk_setting( 'tutor_name' );
		$html  = '';
		// Next live class.
		$who = $student ? $uid : ( $children ? $children[0] : 0 );
		$nc  = $who ? AMK_LMS::next_class( $who ) : null;
		if ( $nc ) {
			$html .= '<div class="amk-next amk-rise"><div class="amk-next__left"><span class="amk-next__date" aria-hidden="true">' . '<span>' . esc_html( strtoupper( wp_date( 'D', $nc['start']->getTimestamp() ) ) ) . '</span><strong>' . esc_html( wp_date( 'j', $nc['start']->getTimestamp() ) ) . '</strong></span><div><span class="amk-next__label">' . esc_html__( 'Next live class', 'amk-platform' ) . '</span>';
			$html .= '<strong>' . esc_html( get_the_title( $nc['group_id'] ) . ' · ' . wp_date( 'l j F, g:i a', $nc['start']->getTimestamp() ) ) . '</strong></div></div>';
			if ( $student && $nc['link'] && $nc['join_open'] ) {
				$html .= '<a class="amk-btn amk-btn--gold" href="' . esc_url( $nc['link'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Join class', 'amk-platform' ) . '</a>';
			} elseif ( $student && $nc['link'] ) {
				/* translators: %d minutes */
				$opens = $nc['start']->getTimestamp() - 60 * (int) amk_setting( 'join_minutes_before', 15 );
				$html .= '<span class="amk-next__wait" data-amk-reload-in="' . (int) max( 0, $opens - amk_now()->getTimestamp() ) . '">' . esc_html( sprintf( __( 'The Join button appears %d minutes before class.', 'amk-platform' ), (int) amk_setting( 'join_minutes_before', 15 ) ) ) . '</span>';
			}
			$html .= '</div>';
		}

		// Announcements sent to this person (last 60 days).
		$html .= AMK_Announcements::dashboard_html( $uid );

		// Courses.
		$ids     = $student || ! $parent ? AMK_LMS::started_courses( $uid ) : array();
		$courses = array();
		foreach ( $ids as $cid ) {
			$courses[] = get_post( $cid );
		}
		if ( ! $courses && ! $parent ) {
			foreach ( AMK_LMS::courses() as $c ) {
				if ( amk_user_has_access( $uid, $c->ID ) ) {
					$courses[] = $c;
				}
				if ( count( $courses ) >= 3 ) {
					break;
				}
			}
		}
		if ( $courses ) {
			$html .= '<h2 class="amk-dash__h">' . esc_html( $ids ? __( 'Continue learning', 'amk-platform' ) : __( 'Start a course', 'amk-platform' ) ) . '</h2><div class="amk-grid amk-grid--dash">';
			foreach ( array_slice( $courses, 0, 6 ) as $i => $c ) {
				$pct   = AMK_LMS::percent( $uid, $c->ID );
				$next  = AMK_LMS::continue_lesson( $uid, $c->ID );
				$lids  = AMK_LMS::lesson_ids( $c->ID );
				$n     = $next ? array_search( $next, $lids, true ) + 1 : 1;
				/* translators: 1 percent 2 lesson number */
				$sub   = $pct ? sprintf( __( '%1$d%% · Continue lesson %2$d', 'amk-platform' ), $pct, $n ) : sprintf( __( 'Start lesson %d', 'amk-platform' ), $n );
				$html .= '<a class="amk-dash-course amk-lift" href="' . esc_url( $next ? get_permalink( $next ) : get_permalink( $c ) ) . '">' . self::course_img( $c->ID, $i, 'amk-dash-course__img' ) . '<span class="amk-dash-course__body"><strong>' . esc_html( get_the_title( $c ) ) . '</strong><span class="amk-progress"><span style="width:' . (int) $pct . '%"></span></span><span class="amk-muted">' . esc_html( $sub ) . '</span></span></a>';
			}
			$html .= '</div>';
		}

		// Parent: children progress.
		if ( $parent ) {
			if ( ! $children ) {
				$html .= '<div class="amk-box"><strong>' . esc_html__( 'Link your child\'s account', 'amk-platform' ) . '</strong><p>' . esc_html( sprintf( /* translators: %s tutor */ __( 'When your child signs up with your email as their parent email, their account is linked to yours automatically. Otherwise, ask %s to link it for you.', 'amk-platform' ), $tutor ) ) . '</p>' . AMK_UI::btn( __( 'Send a message', 'amk-platform' ), amk_contact_url( 'other' ), 'link' ) . '</div>';
			}
			foreach ( $children as $cid ) {
				$cu = get_userdata( $cid );
				if ( ! $cu ) {
					continue;
				}
				$fb    = AMK_Folders::latest_feedback( $cid );
				$html .= '<div class="amk-box" data-amk-child="' . (int) $cid . '"><strong>' . esc_html( $cu->display_name ) . '</strong>' . AMK_Attendance::parent_html( $cid ) . AMK_Progress::parent_html( $cid );
				if ( $fb ) {
					$html .= '<div class="amk-feedback-card"><span class="amk-muted">' . esc_html( $fb->original_name . ' · ' . wp_date( 'j M Y', strtotime( $fb->feedback_at . ' UTC' ) ) ) . '</span><p>' . esc_html( wp_trim_words( $fb->feedback, 40 ) ) . '</p></div>';
				}
				$html .= AMK_UI::btn( __( 'Open folder (read only) →', 'amk-platform' ), add_query_arg( array( 'view' => 'folder', 'student' => $cid ), get_permalink() ), 'link' ) . '</div>';
			}
		}

		// Feedback + purchases.
		$cards = '';
		if ( $student ) {
			$fb     = AMK_Folders::latest_feedback( $uid );
			/* translators: %s tutor */
			$cards .= '<div class="amk-box"><strong>' . esc_html( sprintf( __( 'Latest feedback from %s', 'amk-platform' ), $tutor ) ) . '</strong>';
			if ( $fb ) {
				$cards .= '<div class="amk-feedback-card"><span class="amk-muted">' . esc_html( $fb->original_name . ' · ' . wp_date( 'j M Y', strtotime( $fb->feedback_at . ' UTC' ) ) ) . '</span><p>' . esc_html( wp_trim_words( $fb->feedback, 50 ) ) . '</p></div>';
			} else {
				$cards .= '<p class="amk-muted">' . esc_html__( 'Upload your work to your private folder to get feedback.', 'amk-platform' ) . '</p>';
			}
			$cards .= AMK_UI::btn( __( 'Open my folder →', 'amk-platform' ), add_query_arg( 'view', 'folder', get_permalink() ) . '#amk-folder', 'link' ) . '</div>';
		}
		if ( function_exists( 'wc_get_customer_available_downloads' ) ) {
			$dl   = wc_get_customer_available_downloads( $uid );
			$rows = '';
			foreach ( array_slice( $dl, 0, 8 ) as $d ) {
				$rows .= '<li><span>' . esc_html( $d['product_name'] ) . '</span><a href="' . esc_url( $d['download_url'] ) . '">' . esc_html__( 'Download', 'amk-platform' ) . '</a></li>';
			}
			$cards .= '<div class="amk-box"><strong>' . esc_html__( 'My purchased resources', 'amk-platform' ) . '</strong>' . ( $rows ? '<ul class="amk-list">' . $rows . '</ul>' : '<p class="amk-muted">' . esc_html__( 'Resources you buy or download appear here.', 'amk-platform' ) . '</p>' . AMK_UI::btn( __( 'Browse resources →', 'amk-platform' ), 'amk:page:resources', 'link' ) ) . '</div>';
		}
		if ( $cards ) {
			$html .= '<div class="amk-dash__row">' . $cards . '</div>';
		}

		// Upgrade panel for free accounts.
		if ( ! $student && ! $parent ) {
			$html .= '<div class="amk-upgrade"><div><strong>' . esc_html( $o['upgrade_title'] ) . '</strong><p>' . esc_html( $o['upgrade_text'] ) . '</p></div><div class="amk-btn-row">' . AMK_UI::btn( $o['upgrade_button'], 'amk:page:classes', 'outline' ) . ( AMK_Subscriptions::membership_product_id() ? AMK_UI::btn( $o['join_button'], 'amk:join', 'navy' ) : '' ) . '</div></div>';
		}
		return $html;
	}

	/**
	 * Folder view.
	 *
	 * @param int  $student   Student whose folder.
	 * @param bool $read_only Read only (parent).
	 * @return string
	 */
	private static function folder_view( $student, $read_only ) {
		$tutor = amk_setting( 'tutor_name' );
		if ( ! $student ) {
			return '<div class="amk-box"><strong>' . esc_html__( 'Your private folder opens when you join a class', 'amk-platform' ) . '</strong><p>' . esc_html( sprintf( /* translators: %s tutor */ __( 'Enrolled students get a private folder that only they and %s can see.', 'amk-platform' ), $tutor ) ) . '</p>' . AMK_UI::btn( __( 'See classes', 'amk-platform' ), 'amk:page:classes', 'navy' ) . '</div>';
		}
		$html  = '<div class="amk-folder" id="amk-folder">';
		/* translators: %s tutor */
		$html .= '<div class="amk-note">' . AMK_Icons::get( 'lock', 18 ) . '<span>' . esc_html( $read_only ? __( 'You are viewing your child\'s folder. Only you, your child and their tutor can see these files.', 'amk-platform' ) : sprintf( __( 'This folder is private. Only you and %s can see these files.', 'amk-platform' ), $tutor ) ) . '</span></div>';
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['amk_upload'] ) ) {
			$ok    = 'ok' === $_GET['amk_upload'];
			$err   = get_transient( 'amk_upload_err_' . get_current_user_id() );
			$html .= '<div class="amk-form__status ' . ( $ok ? 'is-success' : 'is-error' ) . '" role="status">' . esc_html( $ok ? __( 'Uploaded. Your tutor has been told.', 'amk-platform' ) : ( $err ? $err : __( 'The upload did not work. Please try again.', 'amk-platform' ) ) ) . '</div>';
		}
		// phpcs:enable
		if ( ! $read_only ) {
			$types = strtoupper( implode( ', ', AMK_Folders::allowed_types() ) );
			$max   = (int) round( AMK_Folders::max_bytes() / MB_IN_BYTES );
			$html .= '<form class="amk-drop" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-amk-upload>';
			$html .= '<input type="hidden" name="action" value="amk_folder_upload"><input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( 'amk_folder' ) ) . '">';
			$html .= AMK_Icons::get( 'upload', 36 ) . '<strong>' . esc_html__( 'Drop files here to upload', 'amk-platform' ) . '</strong>';
			/* translators: 1 types 2 MB */
			$html .= '<span class="amk-muted">' . esc_html( sprintf( __( '%1$s · up to %2$d MB each · or', 'amk-platform' ), $types, $max ) ) . '</span>';
			$html .= '<label class="amk-btn amk-btn--navy amk-drop__pick"><input type="file" name="files[]" multiple class="amk-sr" accept="' . esc_attr( '.' . implode( ',.', AMK_Folders::allowed_types() ) ) . '" data-amk-file>' . esc_html__( 'Choose files', 'amk-platform' ) . '</label>';
			$html .= '<noscript><button type="submit" class="amk-btn amk-btn--outline">' . esc_html__( 'Upload', 'amk-platform' ) . '</button></noscript>';
			$html .= '<div class="amk-drop__status" role="status" aria-live="polite"></div></form>';
		}
		$html .= '<div data-amk-folder-table>' . AMK_Folders::table_html( $student, $read_only ) . '</div></div>';
		return $html;
	}
}
