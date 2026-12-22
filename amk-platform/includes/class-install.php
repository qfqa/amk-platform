<?php
/**
 * Activation, database tables, roles and clean-up.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install routines.
 */
class AMK_Install {

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		self::add_roles();
		AMK_Storage::ensure_base_dir();
		if ( ! wp_next_scheduled( 'amk_daily' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'amk_daily' );
		}
		update_option( 'amk_flush_rewrite', 1 );
		if ( ! get_option( 'amk_installed_at' ) ) {
			update_option( 'amk_installed_at', time() );
		}
	}

	/**
	 * Plugin deactivation: remove scheduled events and rewrite rules. Data is kept.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'amk_daily' );
		wp_clear_scheduled_hook( 'amk_sync_user' );
		flush_rewrite_rules();
	}

	/**
	 * Run upgrades when the DB version changes (also after a plugin update).
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'amk_db_version' ) !== AMK_DB_VERSION ) {
			$from = (string) get_option( 'amk_db_version' );
			self::create_tables();
			self::add_roles();
			if ( '' !== $from && version_compare( $from, '3', '<' ) ) {
				self::lesson_lengths();
			}
			update_option( 'amk_db_version', AMK_DB_VERSION );
		}
		if ( ! wp_next_scheduled( 'amk_daily' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'amk_daily' );
		}
	}

	/**
	 * Custom tables: progress, lesson notes, private folder files, watch time, quiz attempts, attendance.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}amk_progress (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				lesson_id bigint(20) unsigned NOT NULL,
				course_id bigint(20) unsigned NOT NULL,
				completed_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY user_lesson (user_id,lesson_id),
				KEY user_course (user_id,course_id)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}amk_notes (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				lesson_id bigint(20) unsigned NOT NULL,
				note longtext NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY user_lesson (user_id,lesson_id)
			) $c;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}amk_files (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				student_id bigint(20) unsigned NOT NULL,
				uploaded_by bigint(20) unsigned NOT NULL,
				kind varchar(20) NOT NULL DEFAULT 'file',
				original_name varchar(255) NOT NULL DEFAULT '',
				stored_name varchar(255) NOT NULL DEFAULT '',
				mime varchar(100) NOT NULL DEFAULT '',
				size bigint(20) unsigned NOT NULL DEFAULT 0,
				url text NULL,
				status varchar(20) NOT NULL DEFAULT 'awaiting',
				feedback longtext NULL,
				feedback_at datetime NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY student (student_id)
			) $c;"
		);
		// 1.2.0: what each student really watched of each lesson.
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}amk_watch (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				lesson_id bigint(20) unsigned NOT NULL,
				course_id bigint(20) unsigned NOT NULL DEFAULT 0,
				watched_ranges longtext NULL,
				watched_seconds int(10) unsigned NOT NULL DEFAULT 0,
				est_seconds int(10) unsigned NOT NULL DEFAULT 0,
				percent tinyint(3) unsigned NOT NULL DEFAULT 0,
				last_position int(10) unsigned NOT NULL DEFAULT 0,
				duration int(10) unsigned NOT NULL DEFAULT 0,
				estimated tinyint(1) unsigned NOT NULL DEFAULT 0,
				sessions text NULL,
				first_watched datetime NULL,
				last_watched datetime NULL,
				completed_at datetime NULL,
				completion_method varchar(20) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY user_lesson (user_id,lesson_id),
				KEY course_user (course_id,user_id),
				KEY last_watched (last_watched)
			) $c;"
		);
		// 2.2.0: quiz attempts (one row per attempt).
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}amk_quiz (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				lesson_id bigint(20) unsigned NOT NULL,
				course_id bigint(20) unsigned NOT NULL DEFAULT 0,
				score tinyint(3) unsigned NOT NULL DEFAULT 0,
				total tinyint(3) unsigned NOT NULL DEFAULT 0,
				percent tinyint(3) unsigned NOT NULL DEFAULT 0,
				passed tinyint(1) unsigned NOT NULL DEFAULT 0,
				answers text NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY user_lesson (user_id,lesson_id),
				KEY course_user (course_id,user_id)
			) $c;"
		);
		// 2.2.0: class registers (one row per student, group and class date).
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}amk_attendance (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				group_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				class_date date NOT NULL,
				status varchar(10) NOT NULL DEFAULT '',
				note varchar(255) NOT NULL DEFAULT '',
				marked_by bigint(20) unsigned NOT NULL DEFAULT 0,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY group_user_date (group_id,user_id,class_date),
				KEY user_date (user_id,class_date),
				KEY group_date (group_id,class_date)
			) $c;"
		);
		// 2.5.0: watched seconds per day, for "watched this week" on the dashboards.
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}amk_watch_day (
				user_id bigint(20) unsigned NOT NULL,
				lesson_id bigint(20) unsigned NOT NULL,
				day date NOT NULL,
				seconds int(10) unsigned NOT NULL DEFAULT 0,
				estimated tinyint(1) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (user_id,lesson_id,day),
				KEY user_day (user_id,day)
			) $c;"
		);
	}

	/**
	 * 1.2.0: lesson lengths typed as text ("12:30") are also saved in seconds, for watch tracking.
	 */
	public static function lesson_lengths() {
		$ids = get_posts(
			array(
				'post_type'      => 'amk_lesson',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			if ( '' !== (string) get_post_meta( $id, '_amk_duration_s', true ) ) {
				continue;
			}
			$text = (string) get_post_meta( $id, '_amk_duration', true );
			$s    = amk_has_placeholder( $text ) ? 0 : AMK_Watch::parse_duration( $text );
			if ( $s ) {
				update_post_meta( $id, '_amk_duration_s', $s );
				update_post_meta( $id, '_amk_duration_src', 'manual' );
			}
		}
	}

	/**
	 * Roles: free account, student, parent.
	 */
	public static function add_roles() {
		$caps = array( 'read' => true );
		if ( ! get_role( 'amk_free' ) ) {
			add_role( 'amk_free', __( 'AMK Free account', 'amk-platform' ), $caps );
		}
		if ( ! get_role( 'amk_student' ) ) {
			add_role( 'amk_student', __( 'AMK Student (enrolled)', 'amk-platform' ), $caps );
		}
		if ( ! get_role( 'amk_parent' ) ) {
			add_role( 'amk_parent', __( 'AMK Parent', 'amk-platform' ), $caps );
		}
		AMK_Caps::sync_roles();
	}
}
