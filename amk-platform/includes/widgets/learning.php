<?php
/**
 * Learning widgets: Course library, Lesson player, Student dashboard, Log in / Sign up.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Course library.
 */
class AMK_Widget_Course_Library extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-course-library';
	}

	public function get_title() {
		return __( 'Course library', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-video-playlist';
	}

	public function group() {
		return 'learning';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'note'           => array( 'type' => 'note', 'label' => __( 'Courses come from AMK Learning → Courses. Free/paid, lesson counts, progress and locks are worked out for each visitor.', 'amk-platform' ) ),
					'filters'        => array( 'type' => 'switcher', 'label' => __( 'Show filters', 'amk-platform' ), 'default' => 'yes' ),
					'only'           => array( 'type' => 'select', 'label' => __( 'Courses to show', 'amk-platform' ), 'options' => array( 'all' => __( 'All', 'amk-platform' ), 'free' => __( 'Free only', 'amk-platform' ), 'paid' => __( 'Paid only', 'amk-platform' ) ), 'default' => 'all' ),
					'limit'          => array( 'type' => 'number', 'label' => __( 'Maximum (0 = all)', 'amk-platform' ), 'default' => 0, 'max' => 60 ),
					'all_label'      => array( 'type' => 'text', 'label' => __( 'Filter: all', 'amk-platform' ), 'default' => __( 'All courses', 'amk-platform' ) ),
					'free_label'     => array( 'type' => 'text', 'label' => __( 'Filter: free', 'amk-platform' ), 'default' => __( 'Free', 'amk-platform' ) ),
					'paid_label'     => array( 'type' => 'text', 'label' => __( 'Filter: paid', 'amk-platform' ), 'default' => __( 'Paid', 'amk-platform' ) ),
					'start_label'    => array( 'type' => 'text', 'label' => __( 'Start button', 'amk-platform' ), 'default' => __( 'Start course', 'amk-platform' ) ),
					'continue_label' => array( 'type' => 'text', 'label' => __( 'Continue button', 'amk-platform' ), 'default' => __( 'Continue', 'amk-platform' ) ),
					'unlock_label'   => array( 'type' => 'text', 'label' => __( 'Locked course button', 'amk-platform' ), 'default' => __( 'Unlock with enrolment', 'amk-platform' ) ),
					'unlock_link'    => array( 'type' => 'link', 'label' => __( 'Locked course link', 'amk-platform' ), 'default' => 'amk:page:classes' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$o = array( 'filters' => $this->on( $s, 'filters' ), 'only' => $this->v( $s, 'only', 'all' ), 'limit' => (int) $this->v( $s, 'limit', 0 ) );
		foreach ( array( 'all_label', 'free_label', 'paid_label', 'start_label', 'continue_label', 'unlock_label', 'unlock_link' ) as $k ) {
			if ( '' !== $this->v( $s, $k ) ) {
				$o[ $k ] = $s[ $k ];
			}
		}
		return $this->section( AMK_Hub::course_library( $o ), 'amk-sec--library' );
	}
}

/**
 * Lesson player.
 */
class AMK_Widget_Lesson_Player extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-lesson-player';
	}

	public function get_title() {
		return __( 'Lesson player', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-play';
	}

	public function group() {
		return 'learning';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Labels', 'amk-platform' ),
				array(
					'note'         => array( 'type' => 'note', 'label' => __( 'Courses and lessons already open in this player automatically. Use this widget on your own page with ?lesson=ID in the address. The video only loads for visitors who have access.', 'amk-platform' ) ),
					'list_title'   => array( 'type' => 'text', 'label' => __( 'Lesson list title', 'amk-platform' ), 'default' => __( 'Course lessons', 'amk-platform' ) ),
					'upsell_title' => array( 'type' => 'text', 'label' => __( 'Upgrade box title', 'amk-platform' ), 'default' => __( 'Want the full library?', 'amk-platform' ) ),
					'upsell_text'  => array( 'type' => 'text', 'label' => __( 'Upgrade box text', 'amk-platform' ), 'default' => __( 'Enrolled students unlock every paid course.', 'amk-platform' ) ),
					'upsell_label' => array( 'type' => 'text', 'label' => __( 'Upgrade box link', 'amk-platform' ), 'default' => __( 'See classes →', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		$o = array();
		foreach ( array( 'list_title', 'upsell_title', 'upsell_text', 'upsell_label' ) as $k ) {
			if ( '' !== $this->v( $s, $k ) ) {
				$o[ $k ] = $s[ $k ];
			}
		}
		return AMK_Hub::lesson_player( AMK_Hub::current_lesson(), $o );
	}
}

/**
 * Student dashboard.
 */
class AMK_Widget_Dashboard extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-dashboard';
	}

	public function get_title() {
		return __( 'Student dashboard', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-dashboard';
	}

	public function group() {
		return 'learning';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Labels', 'amk-platform' ),
				array(
					'note'           => array( 'type' => 'note', 'label' => __( 'Shows each student their next class, courses, private folder, feedback and downloads. Parents see their linked child. Visitors who are not logged in are sent to the Log in page.', 'amk-platform' ) ),
					'hub_name'       => array( 'type' => 'text', 'label' => __( 'Hub name', 'amk-platform' ), 'default' => __( 'AMK Hub', 'amk-platform' ) ),
					'upgrade_title'  => array( 'type' => 'text', 'label' => __( 'Upgrade panel title (free accounts)', 'amk-platform' ), 'default' => __( 'Unlock every paid course', 'amk-platform' ) ),
					'upgrade_text'   => array( 'type' => 'textarea', 'label' => __( 'Upgrade panel text', 'amk-platform' ), 'default' => __( 'Join a class to get live weekly lessons, every paid course and your own private folder.', 'amk-platform' ) ),
					'upgrade_button' => array( 'type' => 'text', 'label' => __( 'Upgrade button', 'amk-platform' ), 'default' => __( 'See classes', 'amk-platform' ) ),
					'join_button'    => array( 'type' => 'text', 'label' => __( 'Join button', 'amk-platform' ), 'default' => __( 'Join now', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		$o = array();
		foreach ( array( 'hub_name', 'upgrade_title', 'upgrade_text', 'upgrade_button', 'join_button' ) as $k ) {
			if ( '' !== $this->v( $s, $k ) ) {
				$o[ $k ] = $s[ $k ];
			}
		}
		return AMK_Hub::dashboard( $o );
	}
}

/**
 * Log in / Sign up.
 */
class AMK_Widget_Auth extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-auth';
	}

	public function get_title() {
		return __( 'Log in / Sign up', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-lock-user';
	}

	public function group() {
		return 'learning';
	}

	protected function schema() {
		return array(
			'panel' => array(
				__( 'Photo panel', 'amk-platform' ),
				array(
					'image' => array( 'type' => 'media', 'label' => __( 'Photo', 'amk-platform' ), 'file' => 'student-writing.jpg' ),
					'title' => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'Your lessons, resources and private folder, all in one place.', 'amk-platform' ) ),
					'ticks' => array(
						'type'    => 'repeater',
						'label'   => __( 'Ticks', 'amk-platform' ),
						'fields'  => array( 'text' => array( 'type' => 'text', 'label' => __( 'Text', 'amk-platform' ), 'default' => '' ) ),
						'default' => array(
							array( 'text' => __( 'Free courses and resources with a free account', 'amk-platform' ) ),
							array( 'text' => __( 'Paid courses unlocked for enrolled students', 'amk-platform' ) ),
							array( 'text' => __( 'A private folder only you and {tutor} can see', 'amk-platform' ) ),
						),
					),
				),
			),
			'form'  => array(
				__( 'Forms', 'amk-platform' ),
				array(
					'default_tab'  => array( 'type' => 'select', 'label' => __( 'Open on', 'amk-platform' ), 'options' => array( 'login' => __( 'Log in', 'amk-platform' ), 'signup' => __( 'Create free account', 'amk-platform' ) ), 'default' => 'login' ),
					'login_title'  => array( 'type' => 'text', 'label' => __( 'Log in heading', 'amk-platform' ), 'default' => __( 'Welcome back', 'amk-platform' ) ),
					'login_sub'    => array( 'type' => 'text', 'label' => __( 'Log in text', 'amk-platform' ), 'default' => __( 'Log in to your student hub.', 'amk-platform' ) ),
					'signup_title' => array( 'type' => 'text', 'label' => __( 'Sign-up heading', 'amk-platform' ), 'default' => __( 'Create your free account', 'amk-platform' ) ),
					'signup_sub'   => array( 'type' => 'text', 'label' => __( 'Sign-up text', 'amk-platform' ), 'default' => __( 'Get instant access to free courses and resources.', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		$o = array();
		foreach ( array( 'default_tab', 'login_title', 'login_sub', 'signup_title', 'signup_sub' ) as $k ) {
			if ( '' !== $this->v( $s, $k ) ) {
				$o[ $k ] = $s[ $k ];
			}
		}
		$panel  = '<div class="amk-auth__panel">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'image' ), 'student-writing.jpg' ), '', 'amk-auth__img', 'large', array( 'aria-hidden' => 'true' ) );
		$panel .= '<a class="amk-auth__brand" href="' . esc_url( home_url( '/' ) ) . '"><span class="amk-brand__mark amk-brand__mark--gold" aria-hidden="true">A</span><span>' . esc_html( amk_setting( 'business_name' ) ) . '</span></a>';
		$panel .= '<div class="amk-auth__pitch amk-rise amk-d2">' . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2 amk-h--md', true ) . AMK_UI::ticks( $this->v( $s, 'ticks', array() ), 'amk-ticks--light' ) . '</div></div>';
		return '<div class="amk-auth">' . $panel . '<div class="amk-auth__side"><div class="amk-rise">' . AMK_Hub::auth( $o ) . '</div></div></div>';
	}
}
