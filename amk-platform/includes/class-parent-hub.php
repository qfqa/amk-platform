<?php
/**
 * The parent dashboard inside AMK Hub: a child switcher, an overview of the chosen child,
 * their lesson-by-lesson progress, read-only folder and attendance, the parent's
 * announcements, and the parent's own membership, payments, resources and settings.
 *
 * Parents only ever see children linked to their account: every section checks it.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parent Hub.
 */
class AMK_Parent_Hub {

	/**
	 * Sections a parent can open.
	 */
	const VIEWS = array( 'overview', 'progress', 'folder', 'attendance', 'announcements', 'membership', 'orders', 'resources', 'account', 'help' );

	/**
	 * Sections about the chosen child.
	 */
	const CHILD_VIEWS = array( 'overview', 'progress', 'folder', 'attendance' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'guard' ), 6 );
	}

	/**
	 * A child id in the address that is not linked to this parent: answer 403.
	 */
	public static function guard() {
		if ( ! is_user_logged_in() || ! amk_page_id( 'dashboard' ) || ! is_page( amk_page_id( 'dashboard' ) ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! AMK_Access::is_parent( $uid ) ) {
			return;
		}
		$asked = self::asked_child();
		if ( $asked && ! in_array( $asked, AMK_Access::children_of( $uid ), true ) ) {
			status_header( 403 );
			nocache_headers();
		}
	}

	/**
	 * Child id asked for in the address (0 = none).
	 *
	 * @return int
	 */
	private static function asked_child() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( isset( $_GET['child'] ) ) {
			return absint( $_GET['child'] );
		}
		return isset( $_GET['student'] ) ? absint( $_GET['student'] ) : 0;
		// phpcs:enable
	}

	/**
	 * The child the parent is looking at.
	 *
	 * @param int  $uid     Parent.
	 * @param bool $blocked Set when the address names a child who is not linked.
	 * @return int 0 = no linked child.
	 */
	public static function selected_child( $uid, &$blocked = false ) {
		$kids    = AMK_Access::children_of( $uid );
		$asked   = self::asked_child();
		$blocked = false;
		if ( $asked ) {
			if ( in_array( $asked, $kids, true ) ) {
				update_user_meta( $uid, 'amk_hub_child', $asked );
				return $asked;
			}
			$blocked = true;
			return 0;
		}
		$saved = (int) get_user_meta( $uid, 'amk_hub_child', true );
		if ( $saved && in_array( $saved, $kids, true ) ) {
			return $saved;
		}
		return $kids ? (int) $kids[0] : 0;
	}

	/**
	 * First name (or display name).
	 *
	 * @param int $uid User.
	 * @return string
	 */
	public static function name( $uid ) {
		$u = get_userdata( $uid );
		if ( ! $u ) {
			return '';
		}
		return $u->first_name ? $u->first_name : $u->display_name;
	}

	/**
	 * Link to a parent section for a child.
	 *
	 * @param string $base  Hub URL.
	 * @param string $view  Section.
	 * @param int    $child Child.
	 * @return string
	 */
	private static function link( $base, $view, $child ) {
		$args = array();
		if ( 'overview' !== $view ) {
			$args['view'] = $view;
		}
		if ( $child ) {
			$args['child'] = $child;
		}
		return add_query_arg( $args, remove_query_arg( array( 'view', 'child', 'student', 'order', 'cancel' ), $base ) );
	}

	/**
	 * Whole parent dashboard.
	 *
	 * @param int    $uid  Parent.
	 * @param string $base Hub URL.
	 * @param array  $o    Labels.
	 * @return string
	 */
	public static function render( $uid, $base, $o ) {
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification
		$view = in_array( $view, self::VIEWS, true ) ? $view : 'overview';
		$kids = AMK_Access::children_of( $uid );
		$blk  = false;
		$cid  = self::selected_child( $uid, $blk );
		$name = $cid ? self::name( $cid ) : '';
		$me   = wp_get_current_user();
		$mine = $me->first_name ? $me->first_name : $me->display_name;

		// Sidebar.
		$items = array(
			'overview'      => array( __( 'Overview', 'amk-platform' ), 'home' ),
			/* translators: %s child name */
			'progress'      => array( $name ? sprintf( __( '%s\'s progress', 'amk-platform' ), $name ) : __( 'Progress', 'amk-platform' ), 'chart' ),
			/* translators: %s child name */
			'folder'        => array( $name ? sprintf( __( '%s\'s folder', 'amk-platform' ), $name ) : __( 'Folder', 'amk-platform' ), 'folder' ),
			'attendance'    => array( __( 'Attendance', 'amk-platform' ), 'calendar' ),
			'announcements' => array( __( 'Announcements', 'amk-platform' ), 'mail' ),
			'membership'    => array( __( 'Membership & payments', 'amk-platform' ), 'card' ),
			'resources'     => array( __( 'Resources', 'amk-platform' ), 'download' ),
			'account'       => array( __( 'Account settings', 'amk-platform' ), 'user' ),
			'help'          => array( __( 'Help', 'amk-platform' ), 'help' ),
		);
		$active = 'orders' === $view ? 'membership' : $view;
		$nav    = '<aside class="amk-dash__side"><a class="amk-dash__brand" href="' . esc_url( home_url( '/' ) ) . '"><span class="amk-brand__mark amk-brand__mark--gold" aria-hidden="true">A</span><span>' . esc_html( $o['hub_name'] ) . '</span></a><nav class="amk-dash__nav" aria-label="' . esc_attr__( 'Dashboard', 'amk-platform' ) . '">';
		foreach ( $items as $key => $it ) {
			$nav .= '<a href="' . esc_url( self::link( $base, $key, $cid ) ) . '" data-amk-nav="' . esc_attr( $key ) . '"' . ( $active === $key ? ' class="is-active" aria-current="page"' : '' ) . '>' . AMK_Icons::get( $it[1], 18 ) . '<span>' . esc_html( $it[0] ) . '</span></a>';
		}
		$nav .= '<a class="amk-dash__logout" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . AMK_Icons::get( 'logout', 18 ) . '<span>' . esc_html__( 'Log out', 'amk-platform' ) . '</span></a></nav></aside>';

		// Heading.
		$titles = array(
			/* translators: %s child name */
			'overview'      => $name ? sprintf( __( 'How %s is doing', 'amk-platform' ), $name ) : sprintf( /* translators: %s name */ __( 'Hi, %s', 'amk-platform' ), $mine ),
			'progress'      => $items['progress'][0],
			'folder'        => $items['folder'][0],
			/* translators: %s child name */
			'attendance'    => $name ? sprintf( __( '%s\'s attendance', 'amk-platform' ), $name ) : __( 'Attendance', 'amk-platform' ),
			'announcements' => __( 'Announcements', 'amk-platform' ),
			'membership'    => __( 'Membership & payments', 'amk-platform' ),
			'orders'        => __( 'Orders & receipts', 'amk-platform' ),
			'resources'     => __( 'Resources', 'amk-platform' ),
			'account'       => __( 'Account settings', 'amk-platform' ),
			'help'          => __( 'Help', 'amk-platform' ),
		);
		$main  = '<div class="amk-dash__main amk-dash__main--parent" data-amk-view="' . esc_attr( $view ) . '"' . ( $cid ? ' data-amk-child="' . (int) $cid . '"' : '' ) . '><div class="amk-dash__top"><div><span class="amk-muted">' . esc_html__( 'Parent account', 'amk-platform' ) . '</span><h1 class="amk-dash__title">' . esc_html( $titles[ $view ] ) . '</h1></div>';
		if ( count( $kids ) > 1 && in_array( $view, self::CHILD_VIEWS, true ) ) {
			$main .= '<nav class="amk-kids" aria-label="' . esc_attr__( 'Choose child', 'amk-platform' ) . '">';
			foreach ( $kids as $k ) {
				$main .= '<a href="' . esc_url( self::link( $base, $view, $k ) ) . '"' . ( $k === $cid ? ' class="is-active" aria-current="true"' : '' ) . ' data-amk-kid="' . (int) $k . '">' . esc_html( self::name( $k ) ) . '</a>';
			}
			$main .= '</nav>';
		} else {
			$pill  = AMK_Account::member_pill( $uid );
			$main .= '<div class="amk-dash__who"><span class="amk-pill ' . esc_attr( $pill ? $pill[1] : 'amk-pill--blue' ) . '">' . esc_html( $pill ? $pill[0] : __( 'Parent account', 'amk-platform' ) ) . '</span><span class="amk-avatar" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $mine, 0, 1 ) ) ) . '</span></div>';
		}
		$main .= '</div>' . AMK_Account::top_notices( $uid, $view );

		if ( in_array( $view, self::CHILD_VIEWS, true ) ) {
			if ( $blk ) {
				$main .= '<div class="amk-acc-alert amk-acc-alert--error" role="alert" data-amk-blocked><div><strong>' . esc_html__( 'This account is not linked to yours', 'amk-platform' ) . '</strong><p>' . esc_html__( 'You can only see children linked to your parent account.', 'amk-platform' ) . '</p></div>' . ( $kids ? '<a class="amk-btn amk-btn--outline-light" href="' . esc_url( self::link( $base, $view, (int) $kids[0] ) ) . '">' . esc_html__( 'Back to my child', 'amk-platform' ) . '</a>' : '' ) . '</div>';
			} elseif ( ! $cid ) {
				$main .= self::no_child_box();
			} else {
				switch ( $view ) {
					case 'progress':
						$main .= AMK_Account::progress_tables( $cid );
						break;
					case 'folder':
						$main .= AMK_Hub::folder_view( $cid, true );
						break;
					case 'attendance':
						$main .= self::attendance( $cid );
						break;
					default:
						$main .= self::overview( $uid, $cid, $base );
				}
			}
		} elseif ( 'announcements' === $view ) {
			$main .= self::announcements( $uid, 30 );
		} elseif ( 'membership' === $view ) {
			$main .= AMK_Account::section( 'membership', $uid ) . '<h2 class="amk-dash__h amk-acc-subh">' . esc_html__( 'Orders & receipts', 'amk-platform' ) . '</h2>' . AMK_Account::section( 'orders', $uid );
		} else {
			$main .= AMK_Account::section( $view, $uid );
		}
		$main .= '</div>';
		return '<div class="amk amk-dash amk-dash--parent">' . $nav . $main . '</div>';
	}

	/**
	 * No linked child yet.
	 *
	 * @return string
	 */
	private static function no_child_box() {
		/* translators: %s tutor */
		return '<div class="amk-box amk-acc-empty" data-amk-no-child><strong>' . esc_html__( 'Link your child\'s account', 'amk-platform' ) . '</strong><p>' . esc_html( sprintf( __( 'When your child signs up with your email as their parent email, their account is linked to yours automatically. Otherwise, ask %s to link it for you.', 'amk-platform' ), amk_setting( 'tutor_name' ) ) ) . '</p>' . AMK_UI::btn( __( 'Send a message', 'amk-platform' ), amk_contact_url( 'other' ), 'navy' ) . '</div>';
	}

	/**
	 * Numbers for the overview cards and course bars (the same rows as Studio's Progress).
	 *
	 * @param int $cid Child.
	 * @return array
	 */
	public static function stats( $cid ) {
		$courses = array();
		$done    = 0;
		$total   = 0;
		foreach ( AMK_Progress::courses_of( $cid, AMK_Progress::filters( array() ) ) as $course ) {
			if ( 'publish' !== get_post_status( $course ) ) {
				continue;
			}
			$s         = AMK_Progress::summary( AMK_Progress::lessons( $cid, $course ) );
			$done     += $s['done'];
			$total    += $s['lessons'];
			$courses[] = array(
				'id'      => (int) $course,
				'title'   => get_the_title( $course ),
				'done'    => $s['done'],
				'lessons' => $s['lessons'],
				'watched' => $s['watched'],
				'percent' => $s['lessons'] ? (int) round( 100 * $s['done'] / $s['lessons'] ) : 0,
				'skipped' => $s['skipped'],
			);
		}
		$week = AMK_Watch::week( $cid );
		$att  = AMK_Attendance::summary( $cid, 1 );
		return array(
			'courses'    => $courses,
			'done'       => $done,
			'lessons'    => $total,
			'week'       => $week['seconds'],
			'week_est'   => $week['estimated'],
			'attendance' => $att ? (int) $att['percent'] : null,
			'next'       => AMK_LMS::next_class( $cid ),
		);
	}

	/**
	 * Overview of one child.
	 *
	 * @param int    $uid  Parent.
	 * @param int    $cid  Child.
	 * @param string $base Hub URL.
	 * @return string
	 */
	private static function overview( $uid, $cid, $base ) {
		$s     = self::stats( $cid );
		$name  = self::name( $cid );
		$tutor = amk_setting( 'tutor_name' );

		$week = $s['week'] ? AMK_Watch::words( $s['week'] ) : __( '0 min', 'amk-platform' );
		$html = '<div class="amk-pstats">';
		$html .= '<div class="amk-pstat amk-pstat--navy" data-amk-stat="week"><span>' . esc_html__( 'Watched this week', 'amk-platform' ) . '</span><strong>' . esc_html( $week ) . '</strong>' . ( $s['week_est'] ? '<small>' . esc_html__( 'Includes estimated Drive time', 'amk-platform' ) . '</small>' : '' ) . '</div>';
		/* translators: 1 done 2 total */
		$html .= '<div class="amk-pstat" data-amk-stat="done"><span>' . esc_html__( 'Lessons completed', 'amk-platform' ) . '</span><strong>' . esc_html( $s['lessons'] ? sprintf( __( '%1$d of %2$d', 'amk-platform' ), $s['done'], $s['lessons'] ) : '0' ) . '</strong></div>';
		$html .= '<div class="amk-pstat" data-amk-stat="attendance"><span>' . esc_html__( 'Class attendance', 'amk-platform' ) . '</span><strong>' . esc_html( null === $s['attendance'] ? '—' : $s['attendance'] . '%' ) . '</strong>' . ( null === $s['attendance'] ? '<small>' . esc_html__( 'No classes marked yet', 'amk-platform' ) . '</small>' : '' ) . '</div>';
		$next = $s['next'] ? wp_date( 'D j M, g:i a', $s['next']['start']->getTimestamp() ) . ' · ' . get_the_title( $s['next']['group_id'] ) : __( 'No class booked', 'amk-platform' );
		$html .= '<div class="amk-pstat" data-amk-stat="next"><span>' . esc_html__( 'Next live class', 'amk-platform' ) . '</span><strong class="amk-pstat__text">' . esc_html( $next ) . '</strong></div></div>';

		$html .= '<div class="amk-pgrid"><section class="amk-acc-card amk-pcourses"><div class="amk-pcourses__head"><h2>' . esc_html__( 'Course progress', 'amk-platform' ) . '</h2>';
		if ( $s['courses'] ) {
			$html .= '<a class="amk-acc-link" href="' . esc_url( self::link( $base, 'progress', $cid ) ) . '">' . esc_html__( 'See every lesson', 'amk-platform' ) . ' &rarr;</a></div>';
			foreach ( $s['courses'] as $c ) {
				if ( ! $c['done'] && ! $c['watched'] ) {
					$line = __( 'Not started', 'amk-platform' );
				} else {
					/* translators: 1 done 2 lessons 3 minutes */
					$line = sprintf( __( '%1$d of %2$d lessons · %3$s watched', 'amk-platform' ), $c['done'], $c['lessons'], $c['watched'] ? AMK_Watch::words( $c['watched'] ) : __( '0 min', 'amk-platform' ) );
				}
				$html .= '<div class="amk-pcourse" data-amk-course="' . (int) $c['id'] . '"><div class="amk-pcourse__top"><strong>' . esc_html( $c['title'] ) . '</strong><span class="amk-muted">' . esc_html( $line ) . '</span></div>';
				/* translators: %d percent */
				$html .= '<span class="amk-progress amk-progress--teal" role="img" aria-label="' . esc_attr( sprintf( __( '%d%% of lessons completed', 'amk-platform' ), $c['percent'] ) ) . '"><span style="width:' . (int) $c['percent'] . '%"></span></span></div>';
			}
		} else {
			$html .= '</div><div class="amk-pempty" data-amk-progress-empty><strong>' . esc_html( sprintf( /* translators: %s child */ __( '%s hasn\'t started a course yet – here\'s how to begin', 'amk-platform' ), $name ) ) . '</strong><ol>';
			/* translators: %s child */
			$html .= '<li>' . esc_html( sprintf( __( '%s logs in to their own account.', 'amk-platform' ), $name ) ) . '</li>';
			$html .= '<li>' . esc_html__( 'They open "My courses" in AMK Hub and choose a course.', 'amk-platform' ) . '</li>';
			$html .= '<li>' . esc_html__( 'They press "Start lesson 1". Watched time and progress show here straight away.', 'amk-platform' ) . '</li></ol>' . AMK_UI::btn( __( 'See the course library', 'amk-platform' ), 'amk:page:courses', 'outline' ) . '</div>';
		}
		$html .= '</section><div class="amk-pside">';

		// Latest feedback.
		$fb    = AMK_Folders::latest_feedback( $cid );
		/* translators: %s tutor */
		$html .= '<section class="amk-acc-card amk-pfb"><h2>' . esc_html( sprintf( __( 'Latest feedback from %s', 'amk-platform' ), $tutor ) ) . '</h2>';
		if ( $fb ) {
			$html .= '<div class="amk-pfb__quote"><span class="amk-muted">' . esc_html( $fb->original_name . ' · ' . wp_date( 'j M Y', strtotime( $fb->feedback_at . ' UTC' ) ) ) . '</span><p>' . esc_html( wp_trim_words( $fb->feedback, 45 ) ) . '</p></div>';
		} else {
			/* translators: 1 child 2 tutor */
			$html .= '<p class="amk-muted">' . esc_html( sprintf( __( 'No feedback yet. When %1$s uploads work to their folder, %2$s\'s feedback appears here.', 'amk-platform' ), $name, $tutor ) ) . '</p>';
		}
		$html .= '<a class="amk-acc-link" href="' . esc_url( self::link( $base, 'folder', $cid ) ) . '">' . esc_html__( 'Open folder', 'amk-platform' ) . ' &rarr;</a></section>';

		// Latest announcement.
		$ann   = AMK_Announcements::for_user( $uid, 1 );
		$html .= '<section class="amk-pann" data-amk-latest-announcement><h2>' . esc_html__( 'Announcement', 'amk-platform' ) . '</h2>';
		if ( $ann ) {
			$html .= '<strong>' . esc_html( $ann[0]->post_title ) . '</strong><div class="amk-pann__text">' . wpautop( esc_html( wp_trim_words( $ann[0]->post_content, 50 ) ) ) . '</div><a class="amk-acc-link" href="' . esc_url( self::link( $base, 'announcements', $cid ) ) . '">' . esc_html__( 'All announcements', 'amk-platform' ) . ' &rarr;</a>';
		} else {
			$html .= '<p>' . esc_html__( 'No announcements in the last 60 days.', 'amk-platform' ) . '</p>';
		}
		return $html . '</section></div></div>';
	}

	/**
	 * Every marked class with Present / Late / Absent and notes.
	 *
	 * @param int $cid Child.
	 * @return string
	 */
	private static function attendance( $cid ) {
		$s = AMK_Attendance::summary( $cid, 200 );
		if ( ! $s ) {
			return '<div class="amk-box amk-acc-empty" data-amk-attendance-empty><strong>' . esc_html__( 'No classes marked yet', 'amk-platform' ) . '</strong><p>' . esc_html__( 'After each live class the register is taken. Present, Late and Absent then show here with any notes.', 'amk-platform' ) . '</p></div>';
		}
		$html  = '<div class="amk-pstats amk-pstats--3"><div class="amk-pstat amk-pstat--navy" data-amk-stat="attendance"><span>' . esc_html__( 'Overall attendance', 'amk-platform' ) . '</span><strong>' . (int) $s['percent'] . '%</strong><small>' . esc_html( $s['text'] ) . '</small></div>';
		$html .= '<div class="amk-pstat"><span>' . esc_html__( 'Late', 'amk-platform' ) . '</span><strong>' . (int) $s['late'] . '</strong></div><div class="amk-pstat"><span>' . esc_html__( 'Absent', 'amk-platform' ) . '</span><strong>' . (int) $s['absent'] . '</strong></div></div>';
		$html .= '<section class="amk-acc-card"><ul class="amk-patt2">';
		foreach ( $s['recent'] as $r ) {
			$html .= '<li class="amk-patt2__row amk-patt2__row--' . esc_attr( $r['status'] ) . '" data-amk-att="' . esc_attr( $r['status'] ) . '"><span><span class="amk-patt2__date">' . esc_html( $r['dateText'] ) . '</span> · ' . esc_html( $r['group'] ) . ( '' !== $r['note'] ? '<span class="amk-patt2__note">' . esc_html( $r['note'] ) . '</span>' : '' ) . '</span><strong>' . esc_html( $r['label'] ) . '</strong></li>';
		}
		return $html . '</ul></section>';
	}

	/**
	 * The parent's announcements.
	 *
	 * @param int $uid   Parent.
	 * @param int $limit How many.
	 * @return string
	 */
	private static function announcements( $uid, $limit ) {
		$list = AMK_Announcements::for_user( $uid, $limit );
		if ( ! $list ) {
			return '<div class="amk-box amk-acc-empty"><strong>' . esc_html__( 'No announcements', 'amk-platform' ) . '</strong><p>' . esc_html__( 'Messages about classes from the last 60 days appear here, as well as by email.', 'amk-platform' ) . '</p></div>';
		}
		$html = '<ul class="amk-ann__list amk-ann__list--page">';
		foreach ( $list as $p ) {
			$important = 'important' === get_post_meta( $p->ID, '_amk_kind', true );
			$html     .= '<li class="amk-ann__item' . ( $important ? ' is-important' : '' ) . '"><div class="amk-ann__top"><strong class="amk-ann__title">' . esc_html( $p->post_title ) . '</strong><span class="amk-ann__date">' . esc_html( wp_date( 'j M Y', (int) get_post_meta( $p->ID, '_amk_sent_at', true ) ) ) . '</span></div>';
			if ( $important ) {
				$html .= '<span class="amk-ann__tag">' . esc_html__( 'Important class information', 'amk-platform' ) . '</span>';
			}
			$html .= '<div class="amk-ann__text">' . wpautop( esc_html( $p->post_content ) ) . '</div></li>';
		}
		return $html . '</ul>';
	}
}
