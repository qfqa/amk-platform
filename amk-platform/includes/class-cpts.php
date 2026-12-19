<?php
/**
 * Content types managed in the dashboard: courses, lessons, class groups, masterclasses,
 * testimonials and FAQs, with simple meta boxes.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Custom post types.
 */
class AMK_CPTs {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		foreach ( array( 'amk_course', 'amk_lesson', 'amk_class_group', 'amk_masterclass', 'amk_testimonial', 'amk_faq' ) as $pt ) {
			// The post type comes from the hook: during Quick Edit's AJAX save the screen has none.
			add_filter(
				"manage_{$pt}_posts_columns",
				static function ( $cols ) use ( $pt ) {
					return self::columns( $cols, $pt );
				}
			);
			add_action( "manage_{$pt}_posts_custom_column", array( __CLASS__, 'column' ), 10, 2 );
		}
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'lesson_filter' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'admin_query' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_states' ), 10, 2 );
		add_action( 'quick_edit_custom_box', array( __CLASS__, 'quick_edit_box' ), 10, 2 );
		add_action( 'save_post_amk_course', array( __CLASS__, 'quick_edit_save' ), 10, 2 );
	}

	/**
	 * Courses list → Quick Edit: "Login for this course".
	 *
	 * @param string $col Column.
	 * @param string $pt  Post type.
	 */
	public static function quick_edit_box( $col, $pt ) {
		if ( 'amk_course' !== $pt || 'amk_access' !== $col ) {
			return;
		}
		wp_nonce_field( 'amk_quick_edit', 'amk_qe_nonce' );
		echo '<fieldset class="inline-edit-col-right amk-qe"><div class="inline-edit-col"><label class="inline-edit-group"><span class="title">' . esc_html__( 'Login for this course', 'amk-platform' ) . '</span>';
		echo '<select name="_amk_login" data-amk-qe-login>';
		foreach ( AMK_Access::course_login_options() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select></label><p class="description" data-amk-qe-paid hidden>' . esc_html__( 'Paid course: students only. A lesson set to "No login needed" is a free preview.', 'amk-platform' ) . '</p></div></fieldset>';
	}

	/**
	 * Save Quick Edit.
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post.
	 */
	public static function quick_edit_save( $post_id, $post ) {
		if ( ! isset( $_POST['amk_qe_nonce'], $_POST['_amk_login'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['amk_qe_nonce'] ) ), 'amk_quick_edit' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$v = sanitize_key( wp_unslash( $_POST['_amk_login'] ) );
		if ( ! array_key_exists( $v, AMK_Access::course_login_options() ) || ( 'none' === $v && ! AMK_Access::course_is_free( $post_id ) ) ) {
			$v = '';
		}
		update_post_meta( $post_id, '_amk_login', $v );
	}

	/**
	 * Labels helper.
	 *
	 * @param string $one  Singular.
	 * @param string $many Plural.
	 * @return array
	 */
	private static function labels( $one, $many ) {
		return array(
			'name'               => $many,
			'singular_name'      => $one,
			'menu_name'          => $many,
			'all_items'          => $many,
			/* translators: %s singular name */
			'add_new_item'       => sprintf( __( 'Add new %s', 'amk-platform' ), strtolower( $one ) ),
			'add_new'            => __( 'Add new', 'amk-platform' ),
			/* translators: %s singular name */
			'edit_item'          => sprintf( __( 'Edit %s', 'amk-platform' ), strtolower( $one ) ),
			/* translators: %s plural name */
			'search_items'       => sprintf( __( 'Search %s', 'amk-platform' ), strtolower( $many ) ),
			/* translators: %s plural name */
			'not_found'          => sprintf( __( 'No %s found', 'amk-platform' ), strtolower( $many ) ),
			/* translators: %s plural name */
			'not_found_in_trash' => sprintf( __( 'No %s in the bin', 'amk-platform' ), strtolower( $many ) ),
		);
	}

	/**
	 * Register post types.
	 */
	public static function register() {
		$admin_only = array(
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_rest'        => false,
			'has_archive'         => false,
			'rewrite'             => false,
			'map_meta_cap'        => true,
		);
		// Each post type sits in its AMK menu and uses that menu's capability.
		$in = function ( $type, $cap, $publish = '' ) {
			return array(
				'show_in_menu'    => AMK_Admin::parent_of( $type ),
				'capability_type' => array( $type . '_item', $type . '_items' ),
				'capabilities'    => AMK_Caps::post_type_caps( $cap, $publish ),
				'map_meta_cap'    => true,
			);
		};
		register_post_type(
			'amk_course',
			array(
				'labels'       => self::labels( __( 'Course', 'amk-platform' ), __( 'Courses', 'amk-platform' ) ),
				'public'       => true,
				'show_in_rest' => false,
				'has_archive'  => false,
				'rewrite'      => array( 'slug' => 'course', 'with_front' => false ),
				'supports'     => array( 'title', 'excerpt', 'thumbnail', 'page-attributes' ),
				'menu_icon'    => 'dashicons-welcome-learn-more',
			) + $in( 'amk_course', 'manage_amk_learning' )
		);
		register_post_type(
			'amk_lesson',
			array(
				'labels'              => self::labels( __( 'Lesson', 'amk-platform' ), __( 'Lessons', 'amk-platform' ) ),
				'public'              => true,
				'exclude_from_search' => true,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => array( 'slug' => 'lesson', 'with_front' => false ),
				'supports'            => array( 'title', 'editor', 'page-attributes' ),
			) + $in( 'amk_lesson', 'manage_amk_learning' )
		);
		register_post_type( 'amk_class_group', array_merge( $admin_only, $in( 'amk_class_group', 'manage_amk_classes' ), array( 'labels' => self::labels( __( 'Class group', 'amk-platform' ), __( 'Class groups', 'amk-platform' ) ), 'supports' => array( 'title', 'page-attributes' ) ) ) );
		register_post_type( 'amk_masterclass', array_merge( $admin_only, $in( 'amk_masterclass', 'manage_amk_classes' ), array( 'labels' => self::labels( __( 'Masterclass', 'amk-platform' ), __( 'Masterclasses', 'amk-platform' ) ), 'supports' => array( 'title', 'excerpt' ) ) ) );
		register_post_type( 'amk_testimonial', array_merge( $admin_only, $in( 'amk_testimonial', 'manage_amk_content', 'amk_approve_testimonials' ), array( 'labels' => self::labels( __( 'Testimonial', 'amk-platform' ), __( 'Testimonials', 'amk-platform' ) ), 'supports' => array( 'title', 'editor', 'thumbnail' ) ) ) );
		register_post_type( 'amk_faq', array_merge( $admin_only, $in( 'amk_faq', 'manage_amk_content' ), array( 'labels' => self::labels( __( 'FAQ', 'amk-platform' ), __( 'FAQs', 'amk-platform' ) ), 'supports' => array( 'title', 'editor', 'page-attributes' ) ) ) );

		if ( get_option( 'amk_flush_rewrite' ) || get_option( 'amk_rewrite_version' ) !== AMK_VERSION ) {
			add_action( 'init', array( __CLASS__, 'flush_rewrite' ), 999 );
		}
	}

	/**
	 * Flush rewrite rules once per version.
	 */
	public static function flush_rewrite() {
		flush_rewrite_rules( false );
		delete_option( 'amk_flush_rewrite' );
		update_option( 'amk_rewrite_version', AMK_VERSION );
	}

	/**
	 * Option lists.
	 *
	 * @param string $list List key.
	 * @return array
	 */
	public static function options( $list ) {
		switch ( $list ) {
			case 'subject':
				return array(
					'language'   => __( 'English Language', 'amk-platform' ),
					'literature' => __( 'English Literature', 'amk-platform' ),
					'both'       => __( 'Language & Literature', 'amk-platform' ),
				);
			case 'access':
				return array(
					'public'       => __( 'Public — anyone, no account needed', 'amk-platform' ),
					'free_account' => __( 'Free account — anyone who is logged in', 'amk-platform' ),
					'students'     => __( 'Students — enrolled students only (paid)', 'amk-platform' ),
				);
			case 'lesson_access':
				return AMK_Access::lesson_access_options();
			case 'course_type':
				return AMK_Access::course_types();
			case 'course_login':
				return AMK_Access::course_login_options();
			case 'day':
				return array(
					'monday'    => __( 'Monday', 'amk-platform' ),
					'tuesday'   => __( 'Tuesday', 'amk-platform' ),
					'wednesday' => __( 'Wednesday', 'amk-platform' ),
					'thursday'  => __( 'Thursday', 'amk-platform' ),
					'friday'    => __( 'Friday', 'amk-platform' ),
					'saturday'  => __( 'Saturday', 'amk-platform' ),
					'sunday'    => __( 'Sunday', 'amk-platform' ),
				);
			case 'year':
				return array(
					'year-10' => __( 'Year 10', 'amk-platform' ),
					'year-11' => __( 'Year 11', 'amk-platform' ),
					'mixed'   => __( 'Year 10 & 11', 'amk-platform' ),
					'other'   => __( 'Other', 'amk-platform' ),
				);
			case 'class_status':
				return array(
					'auto'    => __( 'Automatic (from places left)', 'amk-platform' ),
					'open'    => __( 'Open', 'amk-platform' ),
					'filling' => __( 'Filling fast', 'amk-platform' ),
					'full'    => __( 'Full – waitlist', 'amk-platform' ),
				);
			case 'faq_group':
				return array(
					'general'  => __( 'General', 'amk-platform' ),
					'classes'  => __( 'Classes', 'amk-platform' ),
					'payments' => __( 'Payments', 'amk-platform' ),
					'courses'  => __( 'Courses', 'amk-platform' ),
				);
			case 'watch_override':
				return AMK_Watch::override_options();
			case 'rating':
				return array(
					'0' => __( 'No rating given', 'amk-platform' ),
					'5' => '5',
					'4' => '4',
					'3' => '3',
					'2' => '2',
					'1' => '1',
				);
		}
		return array();
	}

	/**
	 * Meta field definitions per post type.
	 *
	 * @param string $pt Post type.
	 * @return array
	 */
	public static function fields( $pt ) {
		switch ( $pt ) {
			case 'amk_course':
				return array(
					'_amk_subject'       => array( 'select', __( 'Subject', 'amk-platform' ), 'subject' ),
					'_amk_access'        => array( 'select', __( 'Course type', 'amk-platform' ), 'course_type' ),
					'_amk_login'         => array( 'select', __( 'Login for this course', 'amk-platform' ), 'course_login' ),
					'_amk_preview_first' => array( 'checkbox', __( 'First lesson is a free preview for everyone', 'amk-platform' ) ),
					'_amk_featured'      => array( 'checkbox', __( 'Featured course (shown first)', 'amk-platform' ) ),
					'_amk_watch_min'           => array( 'number', __( 'Watch tracking: minimum watched to complete (%)', 'amk-platform' ) ),
					'_amk_watch_lock_complete' => array( 'select', __( 'Watch tracking: lock "Mark complete" until the minimum is reached', 'amk-platform' ), 'watch_override' ),
					'_amk_watch_lock_next'     => array( 'select', __( 'Watch tracking: lock the next lesson until this one is complete', 'amk-platform' ), 'watch_override' ),
					'_amk_watch_no_skip'       => array( 'select', __( 'Watch tracking: stop skipping ahead beyond the furthest point watched', 'amk-platform' ), 'watch_override' ),
				);
			case 'amk_lesson':
				return array(
					'_amk_course_id' => array( 'course', __( 'Course', 'amk-platform' ) ),
					'_amk_access'    => array( 'select', __( 'Access', 'amk-platform' ), 'lesson_access' ),
					'_amk_duration'  => array( 'duration', __( 'Video playback time', 'amk-platform' ) ),
					'_amk_gdoc_url'  => array( 'url', __( 'Live Google Doc link (optional)', 'amk-platform' ) ),
					'_amk_edit_me'   => array( 'checkbox', __( '"Edit me" — title or summary still needs checking', 'amk-platform' ) ),
				);
			case 'amk_class_group':
				return array(
					'_amk_subject'      => array( 'select', __( 'Subject', 'amk-platform' ), 'subject' ),
					'_amk_year'         => array( 'select', __( 'Year group', 'amk-platform' ), 'year' ),
					'_amk_day'          => array( 'select', __( 'Day', 'amk-platform' ), 'day' ),
					'_amk_start'        => array( 'time', __( 'Start time', 'amk-platform' ) ),
					'_amk_end'          => array( 'time', __( 'End time', 'amk-platform' ) ),
					'_amk_places_total' => array( 'number', __( 'Places in total', 'amk-platform' ) ),
					'_amk_places_taken' => array( 'text', __( 'Places taken (leave empty to count the students assigned to this group)', 'amk-platform' ) ),
					'_amk_status'       => array( 'select', __( 'Availability', 'amk-platform' ), 'class_status' ),
					'_amk_meeting_url'  => array( 'url', __( 'Class link (Google Meet / Zoom) — only shown to students of this group', 'amk-platform' ) ),
				);
			case 'amk_masterclass':
				return array(
					'_amk_date'     => array( 'date', __( 'Date', 'amk-platform' ) ),
					'_amk_start'    => array( 'time', __( 'Start time', 'amk-platform' ) ),
					'_amk_end'      => array( 'time', __( 'End time', 'amk-platform' ) ),
					'_amk_price'    => array( 'text', __( 'Price (£)', 'amk-platform' ) ),
					'_amk_capacity' => array( 'number', __( 'Places', 'amk-platform' ) ),
				);
			case 'amk_testimonial':
				return array(
					'_amk_role'     => array( 'text', __( 'Who they are (e.g. "Parent of a Year 11 student")', 'amk-platform' ) ),
					'_amk_rating'   => array( 'select', __( 'Star rating — only if the reviewer gave one', 'amk-platform' ), 'rating' ),
					'_amk_featured' => array( 'checkbox', __( 'Featured testimonial', 'amk-platform' ) ),
				);
			case 'amk_faq':
				return array(
					'_amk_group' => array( 'select', __( 'Group', 'amk-platform' ), 'faq_group' ),
				);
		}
		return array();
	}

	/**
	 * Add meta boxes.
	 */
	public static function meta_boxes() {
		foreach ( array( 'amk_course', 'amk_lesson', 'amk_class_group', 'amk_masterclass', 'amk_testimonial', 'amk_faq' ) as $pt ) {
			add_meta_box( 'amk_details', __( 'Details', 'amk-platform' ), array( __CLASS__, 'render_box' ), $pt, 'normal', 'high' );
		}
	}

	/**
	 * Render the details meta box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_box( $post ) {
		wp_nonce_field( 'amk_save_meta', 'amk_meta_nonce' );
		$fields = self::fields( $post->post_type );
		echo '<table class="form-table amk-meta" role="presentation">';
		foreach ( $fields as $key => $def ) {
			$val = self::display_value( $post, $key, get_post_meta( $post->ID, $key, true ) );
			$id  = 'amk-f' . $key;
			echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $def[1] ) . '</label></th><td>';
			switch ( $def[0] ) {
				case 'select':
					echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '">';
					foreach ( self::options( $def[2] ) as $k => $l ) {
						echo '<option value="' . esc_attr( $k ) . '" ' . selected( (string) $k, (string) $val, false ) . '>' . esc_html( $l ) . '</option>';
					}
					echo '</select>';
					$help = self::help( $post->post_type, $key );
					if ( $help ) {
						echo '<p class="description">' . esc_html( $help ) . '</p>';
					}
					if ( '_amk_access' === $key || '_amk_login' === $key ) {
						echo '<p class="amk-access-now" data-amk-access-now>' . esc_html__( 'Now:', 'amk-platform' ) . ' ' . wp_kses_post( AMK_Access::badge( $post ) ) . '</p>';
					}
					break;
				case 'checkbox':
					echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" value="1" ' . checked( '1', (string) $val, false ) . '>';
					break;
				case 'duration':
					echo AMK_Watch::duration_fields( $post->ID, $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
					break;
				case 'course':
					$courses = get_posts(
						array(
							'post_type'      => 'amk_course',
							'post_status'    => array( 'publish', 'draft', 'private' ),
							'posts_per_page' => 200,
							'orderby'        => 'menu_order title',
							'order'          => 'ASC',
						)
					);
					if ( ! $val && isset( $_GET['amk_course'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
						$val = absint( $_GET['amk_course'] ); // phpcs:ignore WordPress.Security.NonceVerification
					}
					echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '"><option value="0">' . esc_html__( '— Choose a course —', 'amk-platform' ) . '</option>';
					foreach ( $courses as $c ) {
						echo '<option value="' . esc_attr( $c->ID ) . '" ' . selected( (int) $val, $c->ID, false ) . '>' . esc_html( $c->post_title ) . '</option>';
					}
					echo '</select>';
					break;
				default:
					$type = in_array( $def[0], array( 'url', 'number', 'date', 'time' ), true ) ? $def[0] : 'text';
					echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '" class="regular-text">';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		if ( 'amk_masterclass' === $post->post_type ) {
			$pid = (int) get_post_meta( $post->ID, '_amk_product_id', true );
			echo '<p class="description">';
			if ( $pid && get_post( $pid ) ) {
				/* translators: %s edit link */
				printf( wp_kses_post( __( 'Bookings are taken through the WooCommerce product <a href="%s">linked to this masterclass</a>. Its price and places are kept in step when you save.', 'amk-platform' ) ), esc_url( get_edit_post_link( $pid ) ) );
			} else {
				esc_html_e( 'A WooCommerce product for bookings is created automatically when you publish (WooCommerce must be active).', 'amk-platform' );
			}
			echo '</p>';
		}
		if ( 'amk_testimonial' === $post->post_type ) {
			echo '<p class="description">' . esc_html__( 'The title is the reviewer\'s name; the main text box is their review. Only publish reviews you have permission to show. Reviews sent from the website arrive here as "Pending" and are never published automatically.', 'amk-platform' ) . '</p>';
		}
		if ( 'amk_class_group' === $post->post_type ) {
			$count = AMK_Access::count_group_students( $post->ID );
			/* translators: %d number of students */
			echo '<p class="description">' . esc_html( sprintf( _n( '%d student is assigned to this group (Users → edit a user → AMK student settings).', '%d students are assigned to this group (Users → edit a user → AMK student settings).', $count, 'amk-platform' ), $count ) ) . '</p>';
		}
	}

	/**
	 * Value shown in the Details box (older values mapped to the 1.0.4 settings).
	 *
	 * @param WP_Post $post Post.
	 * @param string  $key  Meta key.
	 * @param mixed   $val  Stored value.
	 * @return mixed
	 */
	public static function display_value( $post, $key, $val ) {
		if ( 'amk_course' === $post->post_type && '_amk_access' === $key ) {
			if ( in_array( $val, array( 'public', 'free_account' ), true ) ) {
				return 'free';
			}
			// A saved course with no type was "students only": never show it as free by accident.
			if ( '' === (string) $val && 'auto-draft' !== $post->post_status ) {
				return 'students';
			}
		}
		if ( 'amk_course' === $post->post_type && '_amk_login' === $key ) {
			return AMK_Access::course_login( $post->ID );
		}
		return $val;
	}

	/**
	 * Help text under a field.
	 *
	 * @param string $pt  Post type.
	 * @param string $key Meta key.
	 * @return string
	 */
	public static function help( $pt, $key ) {
		if ( 'amk_course' === $pt && '_amk_access' === $key ) {
			return __( 'Paid courses are for enrolled students only. To let everyone try a paid course, set one lesson to "No login needed (free preview)".', 'amk-platform' );
		}
		if ( 'amk_course' === $pt && '_amk_login' === $key ) {
			$site = AMK_Access::site_requires_login() ? __( 'login required', 'amk-platform' ) : __( 'no login needed', 'amk-platform' );
			/* translators: %s: login required / no login needed */
			return sprintf( __( 'For free courses. "Use site setting" follows AMK Settings → Feature switches → "Free courses require login" (now: %s). Paid courses cannot be set to "No login needed".', 'amk-platform' ), $site );
		}
		if ( 'amk_course' === $pt && '_amk_watch_lock_complete' === $key ) {
			$r = AMK_Watch::rules();
			/* translators: 1 percent 2 on/off 3 on/off 4 on/off */
			return sprintf( __( 'Leave the minimum empty and the three choices on "Use AMK Settings → Learning" to follow the site rules (now: %1$d%%, "Mark complete" lock %2$s, next-lesson lock %3$s, no skipping %4$s).', 'amk-platform' ), $r['min'], $r['lock_complete'] ? __( 'on', 'amk-platform' ) : __( 'off', 'amk-platform' ), $r['lock_next'] ? __( 'on', 'amk-platform' ) : __( 'off', 'amk-platform' ), $r['no_skip'] ? __( 'on', 'amk-platform' ) : __( 'off', 'amk-platform' ) );
		}
		if ( 'amk_lesson' === $pt && '_amk_access' === $key ) {
			return __( 'The lesson setting wins over the course and site settings. In a paid course only "No login needed (free preview)" opens a lesson to more than enrolled students.', 'amk-platform' );
		}
		return '';
	}

	/**
	 * Save meta.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['amk_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['amk_meta_nonce'] ) ), 'amk_save_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( self::fields( $post->post_type ) as $key => $def ) {
			if ( 'duration' === $def[0] ) {
				continue; // Saved by AMK_Watch::meta_saved() (hours, minutes, seconds).
			}
			$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			switch ( $def[0] ) {
				case 'checkbox':
					$val = empty( $raw ) ? '' : '1';
					break;
				case 'select':
					$opts = self::options( $def[2] );
					$val  = array_key_exists( (string) $raw, $opts ) ? (string) $raw : '';
					break;
				case 'course':
				case 'number':
					$val = '' === $raw ? '' : absint( $raw );
					break;
				case 'url':
					$val = esc_url_raw( trim( $raw ) );
					break;
				case 'date':
					$val = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
					break;
				case 'time':
					$val = preg_match( '/^\d{2}:\d{2}$/', $raw ) ? $raw : '';
					break;
				default:
					$val = sanitize_text_field( $raw );
			}
			if ( '_amk_login' === $key && 'none' === $val && ! AMK_Access::course_is_free( $post_id ) ) {
				$val = ''; // Paid courses stay "students only"; a lesson's "No login needed" makes a free preview.
			}
			update_post_meta( $post_id, $key, $val );
		}
		do_action( 'amk_meta_saved', $post_id, $post );
	}

	/**
	 * Admin list columns.
	 *
	 * @param array  $cols Columns.
	 * @param string $pt   Post type (default: the current screen's).
	 * @return array
	 */
	public static function columns( $cols, $pt = '' ) {
		if ( ! $pt ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$pt     = $screen ? $screen->post_type : '';
		}
		$date   = isset( $cols['date'] ) ? $cols['date'] : '';
		unset( $cols['date'] );
		switch ( $pt ) {
			case 'amk_course':
				$cols['amk_access']  = __( 'Access', 'amk-platform' );
				$cols['amk_lessons'] = __( 'Lessons', 'amk-platform' );
				$cols['amk_started'] = __( 'Students started', 'amk-platform' );
				break;
			case 'amk_lesson':
				$cols['amk_course'] = __( 'Course', 'amk-platform' );
				$cols['amk_access'] = __( 'Access', 'amk-platform' );
				$cols['amk_video']    = __( 'Video', 'amk-platform' );
				$cols['amk_duration'] = __( 'Length', 'amk-platform' );
				break;
			case 'amk_class_group':
				$cols['amk_when']   = __( 'When', 'amk-platform' );
				$cols['amk_places'] = __( 'Places', 'amk-platform' );
				break;
			case 'amk_masterclass':
				$cols['amk_when']   = __( 'When', 'amk-platform' );
				$cols['amk_places'] = __( 'Places left', 'amk-platform' );
				break;
			case 'amk_testimonial':
				$cols['amk_role'] = __( 'Who', 'amk-platform' );
				break;
			case 'amk_faq':
				$cols['amk_group'] = __( 'Group', 'amk-platform' );
				break;
		}
		if ( $date ) {
			$cols['date'] = $date;
		}
		return $cols;
	}

	/**
	 * Column values.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Post id.
	 */
	public static function column( $col, $post_id ) {
		$post = get_post( $post_id );
		switch ( $col ) {
			case 'amk_access':
				echo wp_kses_post( AMK_Access::badge( $post ) );
				if ( 'amk_course' === $post->post_type ) {
					// Values for Quick Edit.
					echo '<span hidden class="amk-qe-data" data-login="' . esc_attr( AMK_Access::course_login( $post_id ) ) . '" data-paid="' . ( AMK_Access::course_is_free( $post_id ) ? '0' : '1' ) . '"></span>';
				}
				break;
			case 'amk_lessons':
				$n = count( AMK_LMS::lesson_ids( $post_id, false ) );
				echo '<a href="' . esc_url( admin_url( 'edit.php?post_type=amk_lesson&amk_course=' . $post_id ) ) . '">' . esc_html( $n ) . '</a>';
				break;
			case 'amk_started':
				echo esc_html( AMK_LMS::students_started( $post_id ) );
				break;
			case 'amk_course':
				$cid = (int) get_post_meta( $post_id, '_amk_course_id', true );
				echo $cid ? esc_html( get_the_title( $cid ) ) : '—';
				if ( get_post_meta( $post_id, '_amk_edit_me', true ) ) {
					echo ' <span class="amk-badge amk-badge--warn">' . esc_html__( 'Edit me', 'amk-platform' ) . '</span>';
				}
				break;
			case 'amk_video':
				echo AMK_Video::has_video( $post_id ) ? '<span class="amk-ok">✓</span>' : '<span class="amk-no">✗</span>';
				break;
			case 'amk_duration':
				$len = AMK_Watch::duration( $post_id );
				if ( $len ) {
					echo esc_html( AMK_Watch::clock( $len ) );
				} elseif ( AMK_Video::has_video( $post_id ) && 'drive' === AMK_Video::provider( $post_id ) ) {
					echo '<span class="amk-no" title="' . esc_attr__( 'Type the Video playback time on the lesson: watch tracking needs it.', 'amk-platform' ) . '">⚠️ ' . esc_html__( 'Missing', 'amk-platform' ) . '</span>';
				} else {
					echo '—';
				}
				break;
			case 'amk_when':
				if ( 'amk_masterclass' === $post->post_type ) {
					echo esc_html( AMK_LMS::masterclass_when( $post_id ) );
				} else {
					$days = self::options( 'day' );
					$day  = get_post_meta( $post_id, '_amk_day', true );
					echo esc_html( ( isset( $days[ $day ] ) ? $days[ $day ] : '' ) . ' ' . AMK_LMS::time_range( get_post_meta( $post_id, '_amk_start', true ), get_post_meta( $post_id, '_amk_end', true ) ) );
				}
				break;
			case 'amk_places':
				if ( 'amk_masterclass' === $post->post_type ) {
					$left = AMK_Woo::masterclass_places_left( $post_id );
					echo null === $left ? '—' : esc_html( $left );
				} else {
					$info = AMK_LMS::class_availability( $post_id );
					echo esc_html( $info['taken'] . ' / ' . $info['total'] );
				}
				break;
			case 'amk_role':
				echo esc_html( get_post_meta( $post_id, '_amk_role', true ) );
				break;
			case 'amk_group':
				$g    = get_post_meta( $post_id, '_amk_group', true );
				$opts = self::options( 'faq_group' );
				echo esc_html( isset( $opts[ $g ] ) ? $opts[ $g ] : '' );
				break;
		}
	}

	/**
	 * Title placeholders.
	 *
	 * @param string  $text Placeholder.
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function title_placeholder( $text, $post ) {
		$map = array(
			'amk_course'      => __( 'Course title, e.g. Language Paper 1: Getting Started', 'amk-platform' ),
			'amk_lesson'      => __( 'Lesson title, e.g. Question 2: Language analysis', 'amk-platform' ),
			'amk_class_group' => __( 'Class name, e.g. GCSE English Language — Year 11', 'amk-platform' ),
			'amk_masterclass' => __( 'Masterclass title', 'amk-platform' ),
			'amk_testimonial' => __( 'Reviewer name (first name is enough)', 'amk-platform' ),
			'amk_faq'         => __( 'Question', 'amk-platform' ),
		);
		return isset( $map[ $post->post_type ] ) ? $map[ $post->post_type ] : $text;
	}

	/**
	 * Course filter on the lessons list.
	 *
	 * @param string $post_type Post type.
	 */
	public static function lesson_filter( $post_type ) {
		if ( 'amk_lesson' !== $post_type ) {
			return;
		}
		$current = isset( $_GET['amk_course'] ) ? absint( $_GET['amk_course'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$courses = get_posts(
			array(
				'post_type'      => 'amk_course',
				'posts_per_page' => 200,
				'post_status'    => 'any',
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);
		echo '<select name="amk_course"><option value="0">' . esc_html__( 'All courses', 'amk-platform' ) . '</option>';
		foreach ( $courses as $c ) {
			echo '<option value="' . esc_attr( $c->ID ) . '" ' . selected( $current, $c->ID, false ) . '>' . esc_html( $c->post_title ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Apply the lesson filter and a natural order in admin lists.
	 *
	 * @param WP_Query $q Query.
	 */
	public static function admin_query( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() ) {
			return;
		}
		$pt = $q->get( 'post_type' );
		if ( 'amk_lesson' === $pt ) {
			$course = isset( $_GET['amk_course'] ) ? absint( $_GET['amk_course'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			if ( $course ) {
				$q->set( 'meta_key', '_amk_course_id' );
				$q->set( 'meta_value', $course );
			}
		}
		if ( in_array( $pt, array( 'amk_lesson', 'amk_course', 'amk_faq', 'amk_class_group' ), true ) && ! $q->get( 'orderby' ) ) {
			$q->set( 'orderby', 'menu_order title' );
			$q->set( 'order', 'ASC' );
		}
	}

	/**
	 * Show "Edit me" / "Sample" states in lists.
	 *
	 * @param array   $states States.
	 * @param WP_Post $post   Post.
	 * @return array
	 */
	public static function post_states( $states, $post ) {
		if ( get_post_meta( $post->ID, '_amk_sample', true ) ) {
			$states['amk_sample'] = __( 'Sample content', 'amk-platform' );
		}
		if ( get_post_meta( $post->ID, '_amk_needs_client', true ) ) {
			$states['amk_client'] = __( 'Needs client input', 'amk-platform' );
		}
		return $states;
	}

	/**
	 * Published FAQs for a group.
	 *
	 * @param string $group Group key or 'all'.
	 * @param int    $limit Limit.
	 * @return WP_Post[]
	 */
	public static function faqs( $group = 'all', $limit = 50 ) {
		$args = array(
			'post_type'      => 'amk_faq',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'menu_order date',
			'order'          => 'ASC',
		);
		if ( $group && 'all' !== $group ) {
			$args['meta_key']   = '_amk_group'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['meta_value'] = $group; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		return get_posts( $args );
	}

	/**
	 * Approved testimonials.
	 *
	 * @param int  $limit         Limit.
	 * @param bool $featured_first Featured first.
	 * @return WP_Post[]
	 */
	public static function testimonials( $limit = 12, $featured_first = true ) {
		$posts = get_posts(
			array(
				'post_type'      => 'amk_testimonial',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		if ( $featured_first ) {
			usort(
				$posts,
				function ( $a, $b ) {
					return (int) (bool) get_post_meta( $b->ID, '_amk_featured', true ) - (int) (bool) get_post_meta( $a->ID, '_amk_featured', true );
				}
			);
		}
		return $posts;
	}
}
