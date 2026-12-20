<?php
/**
 * Lightweight LMS: lesson order, progress, notes, lesson files, single course / lesson
 * templates, plus class-group and masterclass helpers.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * LMS.
 */
class AMK_LMS {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_amk_lesson', array( __CLASS__, 'save_lesson' ), 20, 2 );
		add_action( 'post_edit_form_tag', array( __CLASS__, 'form_enctype' ) );
		add_action( 'wp_ajax_amk_lesson_order', array( __CLASS__, 'ajax_order' ) );
		add_action( 'wp_ajax_amk_progress', array( __CLASS__, 'handle_progress' ) );
		add_action( 'admin_post_amk_progress', array( __CLASS__, 'handle_progress' ) );
		add_action( 'wp_ajax_amk_note', array( __CLASS__, 'handle_note' ) );
		add_action( 'admin_post_amk_note', array( __CLASS__, 'handle_note' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve_lesson_file' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
		add_action( 'before_delete_post', array( __CLASS__, 'cleanup_post' ) );
		add_action( 'deleted_user', array( __CLASS__, 'cleanup_user' ) );
	}

	/* ---------------------------------------------------------------------
	 * Lessons and courses
	 * ------------------------------------------------------------------- */

	/**
	 * Ordered lesson ids of a course.
	 *
	 * @param int  $course_id      Course.
	 * @param bool $published_only Only published lessons.
	 * @return int[]
	 */
	public static function lesson_ids( $course_id, $published_only = true ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'amk_lesson',
					'post_status'    => $published_only ? 'publish' : array( 'publish', 'draft', 'pending', 'private' ),
					'posts_per_page' => 500,
					'fields'         => 'ids',
					'meta_key'       => '_amk_course_id', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'     => (int) $course_id, // phpcs:ignore WordPress.DB.SlowDBQuery
					'orderby'        => array(
						'menu_order' => 'ASC',
						'ID'         => 'ASC',
					),
				)
			)
		);
	}

	/**
	 * Published courses.
	 *
	 * @return WP_Post[]
	 */
	public static function courses() {
		$posts = get_posts(
			array(
				'post_type'      => 'amk_course',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'ASC',
				),
			)
		);
		usort(
			$posts,
			function ( $a, $b ) {
				$fa = (int) (bool) get_post_meta( $a->ID, '_amk_featured', true );
				$fb = (int) (bool) get_post_meta( $b->ID, '_amk_featured', true );
				if ( $fa !== $fb ) {
					return $fb - $fa;
				}
				return $a->menu_order - $b->menu_order;
			}
		);
		return $posts;
	}

	/**
	 * Course of a lesson.
	 *
	 * @param int $lesson_id Lesson.
	 * @return int
	 */
	public static function course_of( $lesson_id ) {
		return (int) get_post_meta( $lesson_id, '_amk_course_id', true );
	}

	/**
	 * Is a course free (public or free account)?
	 *
	 * @param int $course_id Course.
	 * @return bool
	 */
	public static function is_free_course( $course_id ) {
		return 'students' !== AMK_Access::level( get_post( $course_id ) );
	}

	/**
	 * Subject label.
	 *
	 * @param int $post_id Post.
	 * @return string
	 */
	public static function subject_label( $post_id ) {
		$opts = AMK_CPTs::options( 'subject' );
		$s    = get_post_meta( $post_id, '_amk_subject', true );
		return isset( $opts[ $s ] ) ? $opts[ $s ] : '';
	}

	/* ---------------------------------------------------------------------
	 * Progress
	 * ------------------------------------------------------------------- */

	/**
	 * Completed lesson ids of a user (optionally in one course).
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course (0 = all).
	 * @return int[]
	 */
	public static function completed( $user_id, $course_id = 0 ) {
		global $wpdb;
		if ( ! $user_id ) {
			return array();
		}
		$t = $wpdb->prefix . 'amk_progress';
		if ( $course_id ) {
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT lesson_id FROM {$t} WHERE user_id = %d AND course_id = %d", $user_id, $course_id ) ); // phpcs:ignore WordPress.DB
		} else {
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT lesson_id FROM {$t} WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB
		}
		return array_map( 'intval', (array) $rows );
	}

	/**
	 * Mark a lesson complete / not complete.
	 *
	 * @param int  $user_id   User.
	 * @param int  $lesson_id Lesson.
	 * @param bool $done      Done.
	 * @return bool
	 */
	public static function set_complete( $user_id, $lesson_id, $done ) {
		global $wpdb;
		$t      = $wpdb->prefix . 'amk_progress';
		$course = self::course_of( $lesson_id );
		if ( $done ) {
			return false !== $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (user_id, lesson_id, course_id, completed_at) VALUES (%d, %d, %d, %s)", $user_id, $lesson_id, $course, current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB
		}
		return false !== $wpdb->delete( $t, array( 'user_id' => $user_id, 'lesson_id' => $lesson_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Course progress percentage for a user.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return int 0–100
	 */
	public static function percent( $user_id, $course_id ) {
		$ids = self::lesson_ids( $course_id );
		if ( ! $ids || ! $user_id ) {
			return 0;
		}
		$done = array_intersect( $ids, self::completed( $user_id, $course_id ) );
		return (int) round( count( $done ) / count( $ids ) * 100 );
	}

	/**
	 * Lesson to continue in a course: last viewed (if not finished course) → first not done → first.
	 *
	 * @param int $user_id   User.
	 * @param int $course_id Course.
	 * @return int Lesson id (0 when the course has no lessons).
	 */
	public static function continue_lesson( $user_id, $course_id ) {
		$ids = self::lesson_ids( $course_id );
		if ( ! $ids ) {
			return 0;
		}
		if ( $user_id ) {
			$last = (int) get_user_meta( $user_id, 'amk_last_lesson_' . $course_id, true );
			$done = self::completed( $user_id, $course_id );
			if ( $last && in_array( $last, $ids, true ) && ! in_array( $last, $done, true ) ) {
				return $last;
			}
			foreach ( $ids as $id ) {
				if ( ! in_array( $id, $done, true ) ) {
					return $id;
				}
			}
			if ( $last && in_array( $last, $ids, true ) ) {
				return $last;
			}
		}
		return $ids[0];
	}

	/**
	 * Remember where the user is.
	 *
	 * @param int $user_id   User.
	 * @param int $lesson_id Lesson.
	 */
	public static function remember( $user_id, $lesson_id ) {
		if ( ! $user_id ) {
			return;
		}
		$course = self::course_of( $lesson_id );
		update_user_meta( $user_id, 'amk_last_lesson', $lesson_id );
		update_user_meta( $user_id, 'amk_last_lesson_' . $course, $lesson_id );
		$recent = (array) get_user_meta( $user_id, 'amk_recent_courses', true );
		$recent = array_values( array_unique( array_merge( array( $course ), array_map( 'intval', $recent ) ) ) );
		update_user_meta( $user_id, 'amk_recent_courses', array_slice( $recent, 0, 10 ) );
	}

	/**
	 * Courses the user started (most recent first).
	 *
	 * @param int $user_id User.
	 * @return int[]
	 */
	public static function started_courses( $user_id ) {
		global $wpdb;
		$recent = array_map( 'intval', (array) get_user_meta( $user_id, 'amk_recent_courses', true ) );
		$done   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT course_id FROM {$wpdb->prefix}amk_progress WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB
		$ids    = array_values( array_unique( array_filter( array_merge( $recent, array_map( 'intval', $done ) ) ) ) );
		return array_values(
			array_filter(
				$ids,
				function ( $id ) {
					return 'publish' === get_post_status( $id ) && 'amk_course' === get_post_type( $id );
				}
			)
		);
	}

	/**
	 * Students who started a course.
	 *
	 * @param int $course_id Course.
	 * @return int
	 */
	public static function students_started( $course_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->prefix}amk_progress WHERE course_id = %d", $course_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * AJAX / POST: mark complete.
	 */
	public static function handle_progress() {
		$ajax = wp_doing_ajax();
		$feature = AMK_Features::lesson_feature( isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked next.
		if ( $feature ) {
			AMK_Features::guard( $feature );
		}
		if ( ! is_user_logged_in() || ! check_ajax_referer( 'amk_lms', 'nonce', false ) ) {
			$ajax ? wp_send_json_error( array( 'message' => __( 'Please log in again.', 'amk-platform' ) ), 403 ) : wp_die( esc_html__( 'Please log in again.', 'amk-platform' ), 403 );
		}
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		$done   = ! empty( $_POST['done'] );
		$uid    = get_current_user_id();
		if ( ! $lesson || 'amk_lesson' !== get_post_type( $lesson ) || ! amk_user_has_access( $uid, $lesson ) ) {
			$ajax ? wp_send_json_error( array( 'message' => __( 'This lesson is locked.', 'amk-platform' ) ), 403 ) : wp_die( esc_html__( 'This lesson is locked.', 'amk-platform' ), 403 );
		}
		// 1.2.0: "Mark complete" waits for the minimum watched (AMK Settings → Learning, or the course).
		if ( $done && ( AMK_Watch::blocked_by( $uid, $lesson ) || ! AMK_Watch::can_complete( $uid, $lesson ) ) ) {
			$state = AMK_Watch::state( $uid, $lesson );
			/* translators: %d percent */
			$need = __( 'Watch at least %d%% of the video to complete this lesson.', 'amk-platform' );
			$msg  = AMK_Watch::blocked_by( $uid, $lesson ) ? __( 'Please complete the earlier lessons first.', 'amk-platform' ) : ( AMK_Quiz::blocks( $uid, $lesson ) ? __( 'Pass the quiz to complete this lesson.', 'amk-platform' ) : sprintf( $need, $state['min'] ) );
			$ajax ? wp_send_json_error( array( 'message' => $msg, 'watch' => $state ), 403 ) : wp_die( esc_html( $msg ), 403 );
		}
		AMK_Watch::set_complete( $uid, $lesson, $done, 'student' );
		$course = self::course_of( $lesson );
		if ( $ajax ) {
			wp_send_json_success(
				array(
					'done'    => $done,
					'percent' => self::percent( $uid, $course ),
					'watch'   => AMK_Video::has_video( $lesson ) ? AMK_Watch::state( $uid, $lesson ) : null,
				)
			);
		}
		wp_safe_redirect( get_permalink( $lesson ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Notes
	 * ------------------------------------------------------------------- */

	/**
	 * Get a note.
	 *
	 * @param int $user_id   User.
	 * @param int $lesson_id Lesson.
	 * @return string
	 */
	public static function get_note( $user_id, $lesson_id ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT note FROM {$wpdb->prefix}amk_notes WHERE user_id = %d AND lesson_id = %d", $user_id, $lesson_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Save a note.
	 *
	 * @param int    $user_id   User.
	 * @param int    $lesson_id Lesson.
	 * @param string $note      Note.
	 */
	public static function save_note( $user_id, $lesson_id, $note ) {
		global $wpdb;
		$t    = $wpdb->prefix . 'amk_notes';
		$note = mb_substr( sanitize_textarea_field( (string) $note ), 0, 20000 );
		if ( '' === trim( $note ) ) {
			$wpdb->delete( $t, array( 'user_id' => $user_id, 'lesson_id' => $lesson_id ) ); // phpcs:ignore WordPress.DB
			return;
		}
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$t} (user_id, lesson_id, note, updated_at) VALUES (%d, %d, %s, %s) ON DUPLICATE KEY UPDATE note = VALUES(note), updated_at = VALUES(updated_at)", $user_id, $lesson_id, $note, current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * All notes of a user.
	 *
	 * @param int $user_id User.
	 * @return array
	 */
	public static function notes_of( $user_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT lesson_id, note, updated_at FROM {$wpdb->prefix}amk_notes WHERE user_id = %d ORDER BY updated_at DESC LIMIT 50", $user_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * AJAX / POST: save note.
	 */
	public static function handle_note() {
		$ajax = wp_doing_ajax();
		$feature = AMK_Features::lesson_feature( isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- nonce checked next.
		if ( $feature ) {
			AMK_Features::guard( $feature );
		}
		if ( ! is_user_logged_in() || ! check_ajax_referer( 'amk_lms', 'nonce', false ) ) {
			$ajax ? wp_send_json_error( array( 'message' => __( 'Please log in again.', 'amk-platform' ) ), 403 ) : wp_die( esc_html__( 'Please log in again.', 'amk-platform' ), 403 );
		}
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0;
		$note   = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$uid    = get_current_user_id();
		if ( ! $lesson || ! amk_user_has_access( $uid, $lesson ) ) {
			$ajax ? wp_send_json_error( array( 'message' => __( 'This lesson is locked.', 'amk-platform' ) ), 403 ) : wp_die( esc_html__( 'This lesson is locked.', 'amk-platform' ), 403 );
		}
		self::save_note( $uid, $lesson, mb_substr( $note, 0, 20000 ) );
		if ( $ajax ) {
			wp_send_json_success( array( 'message' => __( 'Saved', 'amk-platform' ) ) );
		}
		wp_safe_redirect( add_query_arg( 'tab', 'notes', get_permalink( $lesson ) ) . '#amk-lesson-tabs' );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Lesson files (protected)
	 * ------------------------------------------------------------------- */

	/**
	 * Files attached to a lesson.
	 *
	 * @param int $lesson_id Lesson.
	 * @return array
	 */
	public static function files( $lesson_id ) {
		$files = get_post_meta( $lesson_id, '_amk_files', true );
		return is_array( $files ) ? $files : array();
	}

	/**
	 * URL to open a lesson file (only print after an access check).
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $file_id   File key.
	 * @return string
	 */
	public static function file_url( $lesson_id, $file_id ) {
		return wp_nonce_url( add_query_arg( 'amk_lesson_file', $lesson_id . ':' . $file_id, home_url( '/' ) ), 'amk_lesson_file_' . $lesson_id );
	}

	/**
	 * Serve a lesson file after the access check.
	 */
	public static function serve_lesson_file() {
		if ( empty( $_GET['amk_lesson_file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$raw = sanitize_text_field( wp_unslash( $_GET['amk_lesson_file'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		list( $lesson, $fid ) = array_pad( explode( ':', $raw, 2 ), 2, '' );
		$lesson = absint( $lesson );
		$nonce  = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! $lesson || ! wp_verify_nonce( $nonce, 'amk_lesson_file_' . $lesson ) || ! amk_user_has_access( get_current_user_id(), $lesson ) || AMK_Watch::blocked_by( get_current_user_id(), $lesson ) ) {
			status_header( 403 );
			wp_die( esc_html__( 'Sorry, you do not have access to this file.', 'amk-platform' ), '', 403 );
		}
		foreach ( self::files( $lesson ) as $f ) {
			if ( isset( $f['id'] ) && hash_equals( (string) $f['id'], (string) $fid ) ) {
				$path = AMK_Storage::lesson_dir( $lesson ) . $f['stored'];
				AMK_Storage::serve( $path, AMK_Storage::serve_mime( $f['ext'] ), $f['name'], 'view' === $f['mode'] );
			}
		}
		status_header( 404 );
		wp_die( esc_html__( 'File not found.', 'amk-platform' ), '', 404 );
	}

	/* ---------------------------------------------------------------------
	 * Admin: lesson video + files, course lesson order
	 * ------------------------------------------------------------------- */

	/**
	 * Multipart lesson form.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function form_enctype( $post ) {
		if ( 'amk_lesson' === $post->post_type ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	/**
	 * Meta boxes.
	 */
	public static function meta_boxes() {
		add_meta_box( 'amk_video', __( 'Lesson video', 'amk-platform' ), array( __CLASS__, 'video_box' ), 'amk_lesson', 'normal', 'high' );
		add_meta_box( 'amk_files', __( 'Lesson files (protected)', 'amk-platform' ), array( __CLASS__, 'files_box' ), 'amk_lesson', 'normal', 'default' );
		add_meta_box( 'amk_course_lessons', __( 'Lessons in this course (drag to reorder)', 'amk-platform' ), array( __CLASS__, 'order_box' ), 'amk_course', 'normal', 'default' );
	}

	/**
	 * Video meta box.
	 *
	 * @param WP_Post $post Lesson.
	 */
	public static function video_box( $post ) {
		wp_nonce_field( 'amk_lesson_video', 'amk_video_nonce' );
		$provider = self::provider_or_default( $post->ID );
		$input    = get_post_meta( $post->ID, '_amk_video_input', true );
		$error    = get_transient( 'amk_video_error_' . $post->ID );
		if ( $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
			delete_transient( 'amk_video_error_' . $post->ID );
		}
		echo '<p><label for="amk_video_provider"><strong>' . esc_html__( 'Video provider', 'amk-platform' ) . '</strong></label><br><select id="amk_video_provider" name="amk_video_provider" data-amk-video-provider>';
		foreach ( AMK_Video::providers() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $k, $provider, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="amk_video_input"><strong>' . esc_html__( 'Video link', 'amk-platform' ) . '</strong> ' . esc_html__( '(for Google Drive: paste the "Copy link" link)', 'amk-platform' ) . '</label><br><input type="text" class="large-text" id="amk_video_input" name="amk_video_input" value="' . esc_attr( $input ) . '" placeholder="https://drive.google.com/file/d/…/view?usp=sharing" data-amk-video-input><span class="amk-detected" data-amk-detected aria-live="polite"></span></p>';
		echo '<p class="description">' . esc_html( AMK_Video::provider_note( $provider ) ) . '</p>';
		echo '<p>' . ( AMK_Video::has_video( $post->ID ) ? '<span class="amk-ok">✓ ' . esc_html( sprintf( /* translators: %s provider name */ __( 'Video set · %s', 'amk-platform' ), AMK_Video::provider_label( $post->ID ) ) ) . '</span>' : '<span class="amk-no">✗ ' . esc_html__( 'No video yet — students see "Video coming soon".', 'amk-platform' ) . '</span>' ) . ' · <a href="' . esc_url( admin_url( 'admin.php?page=amk-video-links' ) ) . '">' . esc_html__( 'Paste all video links on one screen', 'amk-platform' ) . '</a></p>';
	}

	/**
	 * Provider default.
	 *
	 * @param int $id Lesson.
	 * @return string
	 */
	private static function provider_or_default( $id ) {
		$p = get_post_meta( $id, '_amk_video_provider', true );
		return $p ? $p : 'drive';
	}

	/**
	 * Files meta box.
	 *
	 * @param WP_Post $post Lesson.
	 */
	public static function files_box( $post ) {
		$files = self::files( $post->ID );
		echo '<p class="description">' . esc_html__( 'Files uploaded here are stored in protected storage (not the public Media Library) and only open for people who can watch this lesson.', 'amk-platform' ) . '</p>';
		if ( $files ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'File', 'amk-platform' ) . '</th><th>' . esc_html__( 'Type', 'amk-platform' ) . '</th><th>' . esc_html__( 'Remove', 'amk-platform' ) . '</th></tr></thead><tbody>';
			foreach ( $files as $f ) {
				echo '<tr><td><a href="' . esc_url( self::file_url( $post->ID, $f['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html( $f['name'] ) . '</a></td><td>' . ( 'view' === $f['mode'] ? esc_html__( 'View only', 'amk-platform' ) : esc_html__( 'Downloadable worksheet', 'amk-platform' ) ) . '</td><td><label><input type="checkbox" name="amk_remove_files[]" value="' . esc_attr( $f['id'] ) . '"> ' . esc_html__( 'Remove', 'amk-platform' ) . '</label></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p><label><strong>' . esc_html__( 'Add files', 'amk-platform' ) . '</strong><br><input type="file" name="amk_lesson_files[]" multiple accept=".pdf,.docx,.doc,.pptx,.jpg,.jpeg,.png"></label> ';
		echo '<select name="amk_lesson_files_mode"><option value="view">' . esc_html__( 'View only (opens in the browser)', 'amk-platform' ) . '</option><option value="download">' . esc_html__( 'Downloadable worksheet', 'amk-platform' ) . '</option></select></p>';
	}

	/**
	 * Save video + files.
	 *
	 * @param int     $post_id Lesson.
	 * @param WP_Post $post    Post.
	 */
	public static function save_lesson( $post_id, $post ) {
		if ( ! isset( $_POST['amk_video_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['amk_video_nonce'] ) ), 'amk_lesson_video' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		$provider = isset( $_POST['amk_video_provider'] ) ? sanitize_key( wp_unslash( $_POST['amk_video_provider'] ) ) : 'drive';
		// A pasted embed code becomes its address first (sanitising would strip the <iframe> with it).
		$input    = isset( $_POST['amk_video_input'] ) ? trim( sanitize_text_field( AMK_Video::clean_input( wp_unslash( $_POST['amk_video_input'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $input ) {
			update_post_meta( $post_id, '_amk_video_provider', $provider );
			delete_post_meta( $post_id, '_amk_video' );
			delete_post_meta( $post_id, '_amk_video_input' );
			delete_post_meta( $post_id, '_amk_video_rkey' );
			delete_post_meta( $post_id, '_amk_drive_check' );
		} else {
			$err = AMK_Video::save( $post_id, $provider, $input );
			if ( $err ) {
				set_transient( 'amk_video_error_' . $post_id, $err, 300 );
			}
		}
		// Files.
		$files = self::files( $post_id );
		if ( ! empty( $_POST['amk_remove_files'] ) ) {
			$remove = array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['amk_remove_files'] ) );
			foreach ( $files as $i => $f ) {
				if ( in_array( $f['id'], $remove, true ) ) {
					AMK_Storage::delete( AMK_Storage::lesson_dir( $post_id ) . $f['stored'] );
					unset( $files[ $i ] );
				}
			}
			$files = array_values( $files );
		}
		$mode = ( isset( $_POST['amk_lesson_files_mode'] ) && 'download' === $_POST['amk_lesson_files_mode'] ) ? 'download' : 'view';
		if ( ! empty( $_FILES['amk_lesson_files']['name'][0] ) ) {
			$up = $_FILES['amk_lesson_files']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$n  = count( (array) $up['name'] );
			for ( $i = 0; $i < $n; $i++ ) {
				if ( UPLOAD_ERR_OK !== (int) $up['error'][ $i ] ) {
					continue;
				}
				$name = sanitize_file_name( $up['name'][ $i ] );
				$v    = AMK_Storage::validate( $up['tmp_name'][ $i ], $name, (int) $up['size'][ $i ], array( 'pdf', 'docx', 'doc', 'pptx', 'jpg', 'jpeg', 'png' ), 50 * MB_IN_BYTES );
				if ( is_wp_error( $v ) ) {
					set_transient( 'amk_video_error_' . $post_id, $name . ': ' . $v->get_error_message(), 300 );
					continue;
				}
				$stored = AMK_Storage::store( $up['tmp_name'][ $i ], AMK_Storage::lesson_dir( $post_id ) );
				if ( is_wp_error( $stored ) ) {
					continue;
				}
				$files[] = array(
					'id'     => wp_generate_password( 10, false ),
					'name'   => $name,
					'stored' => $stored,
					'ext'    => $v['ext'],
					'size'   => $v['size'],
					'mode'   => $mode,
				);
			}
		}
		update_post_meta( $post_id, '_amk_files', $files );
	}

	/**
	 * Add a file to a lesson programmatically (setup / tests).
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $path      Source path (copied).
	 * @param string $name      Display name.
	 * @param string $mode      view|download.
	 * @return array|WP_Error
	 */
	public static function add_file( $lesson_id, $path, $name, $mode = 'download' ) {
		$tmp = wp_tempnam( $name );
		copy( $path, $tmp );
		$v = AMK_Storage::validate( $tmp, $name, filesize( $tmp ), array( 'pdf', 'docx', 'doc', 'pptx', 'jpg', 'jpeg', 'png' ), 50 * MB_IN_BYTES );
		if ( is_wp_error( $v ) ) {
			wp_delete_file( $tmp );
			return $v;
		}
		$stored = AMK_Storage::store( $tmp, AMK_Storage::lesson_dir( $lesson_id ) );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$files   = self::files( $lesson_id );
		$entry   = array(
			'id'     => wp_generate_password( 10, false ),
			'name'   => sanitize_file_name( $name ),
			'stored' => $stored,
			'ext'    => $v['ext'],
			'size'   => $v['size'],
			'mode'   => 'view' === $mode ? 'view' : 'download',
		);
		$files[] = $entry;
		update_post_meta( $lesson_id, '_amk_files', $files );
		return $entry;
	}

	/**
	 * Course → lessons order box.
	 *
	 * @param WP_Post $post Course.
	 */
	public static function order_box( $post ) {
		$ids = self::lesson_ids( $post->ID, false );
		echo '<p class="description">' . esc_html__( 'Drag lessons to change their order (or use the arrows). The order is saved straight away.', 'amk-platform' ) . '</p>';
		echo '<ol class="amk-sortable" data-nonce="' . esc_attr( wp_create_nonce( 'amk_lesson_order' ) ) . '">';
		foreach ( $ids as $id ) {
			$status = get_post_status( $id );
			echo '<li draggable="true" data-id="' . esc_attr( $id ) . '"><span class="amk-drag" aria-hidden="true">⋮⋮</span> <a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>'
				. ( 'publish' !== $status ? ' <em>(' . esc_html( $status ) . ')</em>' : '' )
				. ( AMK_Video::has_video( $id ) ? ' <span class="amk-ok">✓ ' . esc_html__( 'video', 'amk-platform' ) . '</span>' : ' <span class="amk-no">✗ ' . esc_html__( 'no video', 'amk-platform' ) . '</span>' )
				. ' <button type="button" class="button-link amk-up" aria-label="' . esc_attr__( 'Move up', 'amk-platform' ) . '">↑</button> <button type="button" class="button-link amk-down" aria-label="' . esc_attr__( 'Move down', 'amk-platform' ) . '">↓</button></li>';
		}
		echo '</ol><p><a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=amk_lesson&amk_course=' . $post->ID ) ) . '">' . esc_html__( '+ Add a lesson to this course', 'amk-platform' ) . '</a></p>';
	}

	/**
	 * Save lesson order.
	 */
	public static function ajax_order() {
		check_ajax_referer( 'amk_lesson_order', 'nonce' );
		if ( ! current_user_can( 'manage_amk_learning' ) ) {
			wp_send_json_error( null, 403 );
		}
		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) $_POST['ids'] ) : array();
		foreach ( $ids as $i => $id ) {
			if ( 'amk_lesson' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
				wp_update_post(
					array(
						'ID'         => $id,
						'menu_order' => $i + 1,
					)
				);
			}
		}
		wp_send_json_success();
	}

	/* ---------------------------------------------------------------------
	 * Front-end templates
	 * ------------------------------------------------------------------- */

	/**
	 * Use the plugin template for single courses and lessons.
	 *
	 * @param string $template Template.
	 * @return string
	 */
	public static function template( $template ) {
		if ( is_singular( array( 'amk_course', 'amk_lesson' ) ) ) {
			return AMK_DIR . 'templates/single-lms.php';
		}
		return $template;
	}

	/**
	 * Clean progress when a lesson/course is deleted.
	 *
	 * @param int $post_id Post.
	 */
	public static function cleanup_post( $post_id ) {
		global $wpdb;
		$type = get_post_type( $post_id );
		if ( 'amk_lesson' === $type ) {
			$wpdb->delete( $wpdb->prefix . 'amk_progress', array( 'lesson_id' => $post_id ) ); // phpcs:ignore WordPress.DB
			$wpdb->delete( $wpdb->prefix . 'amk_notes', array( 'lesson_id' => $post_id ) ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * Clean user data when a user is deleted.
	 *
	 * @param int $user_id User.
	 */
	public static function cleanup_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'amk_progress', array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB
		$wpdb->delete( $wpdb->prefix . 'amk_notes', array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB
		AMK_Folders::delete_all_for( $user_id );
	}

	/* ---------------------------------------------------------------------
	 * Class groups, timetable, masterclasses
	 * ------------------------------------------------------------------- */

	/**
	 * "5:00–6:00 pm".
	 *
	 * @param string $start HH:MM.
	 * @param string $end   HH:MM.
	 * @return string
	 */
	public static function time_range( $start, $end ) {
		if ( ! $start ) {
			return '';
		}
		$s = DateTimeImmutable::createFromFormat( 'H:i', $start );
		$e = $end ? DateTimeImmutable::createFromFormat( 'H:i', $end ) : null;
		if ( ! $s ) {
			return '';
		}
		if ( ! $e ) {
			return $s->format( 'g:i a' );
		}
		if ( $s->format( 'a' ) === $e->format( 'a' ) ) {
			return $s->format( 'g:i' ) . '–' . $e->format( 'g:i a' );
		}
		return $s->format( 'g:i a' ) . '–' . $e->format( 'g:i a' );
	}

	/**
	 * "Monday, 5:00–6:00 pm".
	 *
	 * @param int $group_id Group.
	 * @return string
	 */
	public static function class_when( $group_id ) {
		$days = AMK_CPTs::options( 'day' );
		$day  = get_post_meta( $group_id, '_amk_day', true );
		return trim( ( isset( $days[ $day ] ) ? $days[ $day ] : '' ) . ', ' . self::time_range( get_post_meta( $group_id, '_amk_start', true ), get_post_meta( $group_id, '_amk_end', true ) ), ', ' );
	}

	/**
	 * Places and status of a class group.
	 *
	 * @param int $group_id Group.
	 * @return array total, taken, left, status (open|filling|full)
	 */
	public static function class_availability( $group_id ) {
		$total = (int) get_post_meta( $group_id, '_amk_places_total', true );
		$raw   = get_post_meta( $group_id, '_amk_places_taken', true );
		$taken = ( '' !== $raw && is_numeric( $raw ) ) ? (int) $raw : AMK_Access::count_group_students( $group_id );
		$left  = max( 0, $total - $taken );
		$set   = get_post_meta( $group_id, '_amk_status', true );
		if ( in_array( $set, array( 'open', 'filling', 'full' ), true ) ) {
			$status = $set;
		} elseif ( $total && 0 === $left ) {
			$status = 'full';
		} elseif ( $total && $left <= 2 ) {
			$status = 'filling';
		} else {
			$status = 'open';
		}
		return compact( 'total', 'taken', 'left', 'status' );
	}

	/**
	 * Published class groups.
	 *
	 * @return WP_Post[]
	 */
	public static function class_groups() {
		return get_posts(
			array(
				'post_type'      => 'amk_class_group',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);
	}

	/**
	 * Masterclass start/end as DateTimes.
	 *
	 * @param int $id Masterclass.
	 * @return array start, end (DateTimeImmutable|null)
	 */
	public static function masterclass_times( $id ) {
		$date  = get_post_meta( $id, '_amk_date', true );
		$start = get_post_meta( $id, '_amk_start', true );
		$end   = get_post_meta( $id, '_amk_end', true );
		$tz    = wp_timezone();
		$s     = $date ? DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . ( $start ? $start : '00:00' ), $tz ) : null;
		$e     = $date ? DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . ( $end ? $end : '23:59' ), $tz ) : null;
		return array(
			'start' => $s ? $s : null,
			'end'   => $e ? $e : null,
		);
	}

	/**
	 * Still to come? A masterclass leaves the listings, and can no longer be
	 * booked, once it has started.
	 *
	 * @param int $id Masterclass.
	 * @return bool
	 */
	public static function masterclass_bookable( $id ) {
		$t = self::masterclass_times( $id );
		return $t['start'] && $t['start'] > amk_now();
	}

	/**
	 * "Saturday 17 January 2027 · 10:00–11:30 am".
	 *
	 * @param int  $id    Masterclass.
	 * @param bool $short Short date.
	 * @return string
	 */
	public static function masterclass_when( $id, $short = false ) {
		$t = self::masterclass_times( $id );
		if ( ! $t['start'] ) {
			return '';
		}
		$date = wp_date( $short ? 'D j M' : 'l j F Y', $t['start']->getTimestamp() );
		return $date . ' · ' . self::time_range( get_post_meta( $id, '_amk_start', true ), get_post_meta( $id, '_amk_end', true ) );
	}

	/**
	 * Upcoming masterclasses (past ones hide automatically).
	 *
	 * @param int $limit Limit.
	 * @return WP_Post[]
	 */
	public static function upcoming_masterclasses( $limit = 6 ) {
		$all = get_posts(
			array(
				'post_type'      => 'amk_masterclass',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'meta_key'       => '_amk_date', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
			)
		);
		$out = array();
		foreach ( $all as $m ) {
			if ( self::masterclass_bookable( $m->ID ) ) {
				$out[] = $m;
			}
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Next live class for a student, within the term dates.
	 *
	 * @param int $user_id User.
	 * @return array|null group_id, start, end, join_open, link
	 */
	public static function next_class( $user_id ) {
		$groups = AMK_Access::groups_of( $user_id );
		if ( ! $groups ) {
			return null;
		}
		$tz         = wp_timezone();
		$now        = amk_now();
		$term_start = amk_setting( 'term_start' ) ? new DateTimeImmutable( amk_setting( 'term_start' ) . ' 00:00', $tz ) : null;
		$term_end   = amk_setting( 'term_end' ) ? new DateTimeImmutable( amk_setting( 'term_end' ) . ' 23:59', $tz ) : null;
		$best       = null;
		foreach ( $groups as $gid ) {
			if ( 'publish' !== get_post_status( $gid ) ) {
				continue;
			}
			$day   = get_post_meta( $gid, '_amk_day', true );
			$start = get_post_meta( $gid, '_amk_start', true );
			$end   = get_post_meta( $gid, '_amk_end', true );
			if ( ! $day || ! $start ) {
				continue;
			}
			$from = ( $term_start && $term_start > $now ) ? $term_start : $now->setTime( 0, 0 );
			for ( $i = 0; $i < 70; $i++ ) {
				$d = $from->modify( '+' . $i . ' days' );
				if ( strtolower( $d->format( 'l' ) ) !== $day ) {
					continue;
				}
				if ( AMK_Attendance::break_on( $d->format( 'Y-m-d' ) ) ) {
					continue; // Holiday: no class that week.
				}
				list( $sh, $sm ) = array_map( 'intval', explode( ':', $start ) );
				list( $eh, $em ) = $end ? array_map( 'intval', explode( ':', $end ) ) : array( $sh + 1, $sm );
				$s               = $d->setTime( $sh, $sm );
				$e               = $d->setTime( $eh, $em );
				if ( $e <= $now ) {
					continue;
				}
				if ( $term_end && $s > $term_end ) {
					break;
				}
				if ( ! $best || $s < $best['start'] ) {
					$best = array(
						'group_id' => $gid,
						'start'    => $s,
						'end'      => $e,
					);
				}
				break;
			}
		}
		if ( ! $best ) {
			return null;
		}
		$before            = (int) amk_setting( 'join_minutes_before', 15 );
		$best['join_open'] = ( $now >= $best['start']->modify( '-' . $before . ' minutes' ) && $now <= $best['end'] );
		$best['link']      = (string) get_post_meta( $best['group_id'], '_amk_meeting_url', true );
		return $best;
	}
}
