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
			self::create_tables();
			self::add_roles();
			update_option( 'amk_db_version', AMK_DB_VERSION );
		}
		if ( ! wp_next_scheduled( 'amk_daily' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'amk_daily' );
		}
	}

	/**
	 * Custom tables: progress, lesson notes, private folder files.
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
