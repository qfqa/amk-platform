<?php
/**
 * Private student folders: uploads, protected serving, tutor feedback, notifications,
 * and the AMK Students → Student folders admin screen.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Folders.
 */
class AMK_Folders {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_amk_folder_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_amk_folder_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 1 );
		add_action( 'admin_post_amk_admin_folder', array( __CLASS__, 'handle_admin' ) );
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'awaiting' => __( 'Awaiting review', 'amk-platform' ),
			'feedback' => __( 'Feedback added', 'amk-platform' ),
			'new'      => __( 'New', 'amk-platform' ),
		);
	}

	/**
	 * Allowed extensions (settings).
	 *
	 * @return array
	 */
	public static function allowed_types() {
		$types = array_filter( array_map( 'trim', explode( ',', strtolower( (string) amk_setting( 'folder_types' ) ) ) ) );
		return $types ? array_values( $types ) : array( 'docx', 'pdf', 'jpg', 'png' );
	}

	/**
	 * Max upload bytes.
	 *
	 * @return int
	 */
	public static function max_bytes() {
		return max( 1, (int) amk_setting( 'folder_max_mb', 10 ) ) * MB_IN_BYTES;
	}

	/**
	 * Files of a student (newest first).
	 *
	 * @param int $student_id Student.
	 * @return array
	 */
	public static function files_of( $student_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}amk_files WHERE student_id = %d ORDER BY created_at DESC, id DESC", $student_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * One file.
	 *
	 * @param int $id File id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}amk_files WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Latest feedback for a student.
	 *
	 * @param int $student_id Student.
	 * @return object|null
	 */
	public static function latest_feedback( $student_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}amk_files WHERE student_id = %d AND feedback IS NOT NULL AND feedback <> '' ORDER BY feedback_at DESC LIMIT 1", $student_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Count files awaiting review.
	 *
	 * @return int
	 */
	public static function count_awaiting() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}amk_files WHERE status = 'awaiting'" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Protected URL of a file (nonce + access check on open).
	 *
	 * @param int $id File id.
	 * @return string
	 */
	public static function url( $id ) {
		return wp_nonce_url( add_query_arg( 'amk_file', (int) $id, home_url( '/' ) ), 'amk_file_' . (int) $id );
	}

	/**
	 * Store a validated upload for a student.
	 *
	 * @param int    $student_id  Student.
	 * @param int    $uploaded_by Uploader.
	 * @param string $tmp         Temp path.
	 * @param string $name        Original name.
	 * @param int    $size        Size.
	 * @param bool   $by_admin    Uploaded by the tutor (relaxed types).
	 * @return int|WP_Error File id.
	 */
	public static function add_file( $student_id, $uploaded_by, $tmp, $name, $size, $by_admin = false ) {
		global $wpdb;
		$allowed = $by_admin ? array_keys( AMK_Storage::mime_map() ) : self::allowed_types();
		$max     = $by_admin ? 50 * MB_IN_BYTES : self::max_bytes();
		$v       = AMK_Storage::validate( $tmp, $name, $size, $allowed, $max );
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		$stored = AMK_Storage::store( $tmp, AMK_Storage::student_dir( $student_id ) );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$wpdb->prefix . 'amk_files',
			array(
				'student_id'    => $student_id,
				'uploaded_by'   => $uploaded_by,
				'kind'          => 'file',
				'original_name' => mb_substr( sanitize_file_name( $name ), 0, 250 ),
				'stored_name'   => $stored,
				'mime'          => $v['mime'],
				'size'          => $v['size'],
				'status'        => $by_admin ? 'new' : 'awaiting',
				'created_at'    => current_time( 'mysql', true ),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $by_admin && amk_setting_on( 'notify_admin_upload' ) ) {
			$student = get_userdata( $student_id );
			AMK_Emails::send(
				AMK_Emails::default_recipients(),
				/* translators: %s student name */
				sprintf( __( 'New upload from %s', 'amk-platform' ), $student ? $student->display_name : '' ),
				'<p>' . esc_html__( 'A student has uploaded work to their private folder.', 'amk-platform' ) . '</p>'
				. AMK_Emails::table(
					array(
						__( 'Student', 'amk-platform' ) => $student ? $student->display_name : '',
						__( 'File', 'amk-platform' )    => sanitize_file_name( $name ),
					)
				)
				. AMK_Emails::button( admin_url( 'admin.php?page=amk-folders&student=' . $student_id ), __( 'Open the student folder', 'amk-platform' ) )
			);
		}
		if ( $by_admin && amk_setting_on( 'notify_student_upload' ) ) {
			self::notify_student_upload( $student_id, $name );
		}
		return $id;
	}

	/**
	 * Email the student when the tutor adds a file to their folder.
	 *
	 * @param int    $student_id Student.
	 * @param string $name       File name.
	 */
	public static function notify_student_upload( $student_id, $name ) {
		$student = get_userdata( $student_id );
		if ( ! $student ) {
			return;
		}
		$tutor = amk_setting( 'tutor_name' );
		/* translators: %s tutor */
		$subject = sprintf( __( '%s added a file to your folder', 'amk-platform' ), $tutor );
		$body    = '<p>' . esc_html( sprintf( /* translators: %s name */ __( 'Hi %s,', 'amk-platform' ), $student->first_name ? $student->first_name : $student->display_name ) ) . '</p>'
			/* translators: 1 tutor 2 file */
			. '<p>' . esc_html( sprintf( __( '%1$s has added "%2$s" to your private folder.', 'amk-platform' ), $tutor, sanitize_file_name( $name ) ) ) . '</p>'
			. AMK_Emails::button( add_query_arg( 'view', 'folder', amk_page_url( 'dashboard' ) ), __( 'Open my folder', 'amk-platform' ) );
		AMK_Emails::send( $student->user_email, $subject, $body );
	}

	/**
	 * Upload (student, from the dashboard).
	 */
	public static function handle_upload() {
		AMK_Features::guard( 'private_folders', amk_page_url( 'dashboard' ) );
		$ajax = wp_doing_ajax();
		if ( ! is_user_logged_in() || ! check_ajax_referer( 'amk_folder', 'nonce', false ) ) {
			$ajax ? wp_send_json_error( array( 'message' => __( 'Please log in again.', 'amk-platform' ) ), 403 ) : wp_die( esc_html__( 'Please log in again.', 'amk-platform' ), 403 );
		}
		$uid = get_current_user_id();
		if ( AMK_Access::is_parent( $uid ) ) {
			$ajax ? wp_send_json_error( array( 'message' => __( 'Parent accounts can view folders but not upload.', 'amk-platform' ) ), 403 ) : wp_die( esc_html__( 'Parent accounts can view folders but not upload.', 'amk-platform' ), 403 );
		}
		if ( ! AMK_Access::is_student( $uid ) && ! AMK_Caps::is_staff( $uid ) ) {
			$msg = __( 'Your private folder opens when you are enrolled as a student.', 'amk-platform' );
			$ajax ? wp_send_json_error( array( 'message' => $msg ), 403 ) : wp_die( esc_html( $msg ), 403 );
		}
		if ( ! AMK_Security::rate_ok( 'upload', 30, HOUR_IN_SECONDS, (string) $uid ) ) {
			$msg = __( 'Too many uploads in a short time. Please try again later.', 'amk-platform' );
			$ajax ? wp_send_json_error( array( 'message' => $msg ) ) : wp_die( esc_html( $msg ) );
		}
		$results = array();
		$files   = isset( $_FILES['files'] ) ? $_FILES['files'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $files || empty( $files['name'] ) ) {
			$msg = __( 'Please choose a file to upload.', 'amk-platform' );
			$ajax ? wp_send_json_error( array( 'message' => $msg ) ) : wp_die( esc_html( $msg ) );
		}
		$names = (array) $files['name'];
		foreach ( $names as $i => $n ) {
			$name = sanitize_file_name( wp_unslash( $n ) );
			$err  = (int) ( is_array( $files['error'] ) ? $files['error'][ $i ] : $files['error'] );
			if ( UPLOAD_ERR_OK !== $err ) {
				$results[] = array(
					'name'  => $name,
					'ok'    => false,
					/* translators: %d MB */
					'error' => in_array( $err, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? sprintf( __( 'This file is too large. The maximum is %d MB.', 'amk-platform' ), (int) amk_setting( 'folder_max_mb', 10 ) ) : __( 'The upload failed. Please try again.', 'amk-platform' ),
				);
				continue;
			}
			$tmp  = is_array( $files['tmp_name'] ) ? $files['tmp_name'][ $i ] : $files['tmp_name'];
			$size = (int) ( is_array( $files['size'] ) ? $files['size'][ $i ] : $files['size'] );
			$id   = self::add_file( $uid, $uid, $tmp, $name, $size );
			$results[] = is_wp_error( $id ) ? array( 'name' => $name, 'ok' => false, 'error' => $id->get_error_message() ) : array( 'name' => $name, 'ok' => true, 'id' => $id );
		}
		$ok = (bool) array_filter( wp_list_pluck( $results, 'ok' ) );
		if ( $ajax ) {
			$payload = array(
				'results' => $results,
				'html'    => self::table_html( $uid, false ),
			);
			$ok ? wp_send_json_success( $payload ) : wp_send_json_error( $payload + array( 'message' => $results[0]['error'] ) );
		}
		$back = add_query_arg( array( 'view' => 'folder', 'amk_upload' => $ok ? 'ok' : 'error' ), amk_page_url( 'dashboard' ) );
		if ( ! $ok ) {
			set_transient( 'amk_upload_err_' . $uid, $results[0]['error'], 300 );
		}
		wp_safe_redirect( $back . '#amk-folder' );
		exit;
	}

	/**
	 * Serve a private file: logged in AND (owner OR linked parent OR admin) + nonce.
	 */
	public static function serve() {
		if ( empty( $_GET['amk_file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id    = absint( $_GET['amk_file'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$file  = $id ? self::get( $id ) : null;
		$uid   = get_current_user_id();
		if ( ! $file || ! $uid || ! wp_verify_nonce( $nonce, 'amk_file_' . $id ) || ! amk_user_has_access( $uid, array( 'type' => 'folder', 'owner' => (int) $file->student_id ) ) ) {
			status_header( 403 );
			nocache_headers();
			wp_die( esc_html__( 'Sorry, you do not have access to this file.', 'amk-platform' ), esc_html__( 'Access denied', 'amk-platform' ), 403 );
		}
		if ( 'link' === $file->kind ) {
			wp_redirect( esc_url_raw( $file->url ) ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}
		$path = AMK_Storage::student_dir( (int) $file->student_id ) . $file->stored_name;
		$ext  = strtolower( pathinfo( $file->original_name, PATHINFO_EXTENSION ) );
		AMK_Storage::serve( $path, $file->mime, $file->original_name, in_array( $ext, array( 'pdf', 'jpg', 'jpeg', 'png' ), true ) );
	}

	/**
	 * Save feedback / status and notify.
	 *
	 * @param int    $file_id  File.
	 * @param string $feedback Feedback.
	 * @param string $status   Status.
	 * @return bool
	 */
	public static function save_feedback( $file_id, $feedback, $status ) {
		global $wpdb;
		$file = self::get( $file_id );
		if ( ! $file ) {
			return false;
		}
		$status   = array_key_exists( $status, self::statuses() ) ? $status : $file->status;
		$feedback = trim( $feedback );
		$changed  = $feedback !== (string) $file->feedback && '' !== $feedback;
		if ( $changed ) {
			$status = 'feedback';
		}
		$wpdb->update( // phpcs:ignore WordPress.DB
			$wpdb->prefix . 'amk_files',
			array(
				'feedback'    => $feedback,
				'status'      => $status,
				'feedback_at' => $changed ? current_time( 'mysql', true ) : $file->feedback_at,
			),
			array( 'id' => $file_id )
		);
		if ( $changed ) {
			self::notify_feedback( $file, $feedback );
		}
		return true;
	}

	/**
	 * Email the student (and parents) about new feedback.
	 *
	 * @param object $file     File row.
	 * @param string $feedback Feedback.
	 */
	public static function notify_feedback( $file, $feedback ) {
		$to      = array();
		$student = get_userdata( (int) $file->student_id );
		if ( ! $student ) {
			return;
		}
		// Each person can turn feedback emails off in Hub → Account settings.
		if ( amk_setting_on( 'notify_student_feedback' ) && ! get_user_meta( $student->ID, 'amk_no_feedback_email', true ) ) {
			$to[] = $student->user_email;
		}
		if ( amk_setting_on( 'notify_parent_feedback' ) ) {
			foreach ( AMK_Access::parents_of( $student->ID ) as $pid ) {
				$pu = get_userdata( $pid );
				if ( $pu && ! get_user_meta( $pid, 'amk_no_feedback_email', true ) ) {
					$to[] = $pu->user_email;
				}
			}
		}
		if ( ! $to ) {
			return;
		}
		$tutor = amk_setting( 'tutor_name' );
		/* translators: %s tutor */
		$subject = sprintf( __( 'New feedback from %s', 'amk-platform' ), $tutor );
		$body    = '<p>' . esc_html( sprintf( /* translators: %s name */ __( 'Hi %s,', 'amk-platform' ), $student->first_name ? $student->first_name : $student->display_name ) ) . '</p>'
			/* translators: 1 tutor 2 file */
			. '<p>' . esc_html( sprintf( __( '%1$s has added feedback on "%2$s".', 'amk-platform' ), $tutor, $file->original_name ) ) . '</p>'
			. '<blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #F2B035;background:#F5F6FA">' . nl2br( esc_html( $feedback ) ) . '</blockquote>'
			. AMK_Emails::button( add_query_arg( 'view', 'folder', amk_page_url( 'dashboard' ) ), __( 'Open my folder', 'amk-platform' ) );
		AMK_Emails::send( array_unique( $to ), $subject, $body );
	}

	/**
	 * Delete a file.
	 *
	 * @param int $file_id File.
	 */
	public static function delete( $file_id ) {
		global $wpdb;
		$file = self::get( $file_id );
		if ( ! $file ) {
			return;
		}
		if ( 'file' === $file->kind && $file->stored_name ) {
			AMK_Storage::delete( AMK_Storage::student_dir( (int) $file->student_id ) . $file->stored_name );
		}
		$wpdb->delete( $wpdb->prefix . 'amk_files', array( 'id' => $file_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Delete everything for a user.
	 *
	 * @param int $user_id User.
	 */
	public static function delete_all_for( $user_id ) {
		foreach ( self::files_of( $user_id ) as $f ) {
			self::delete( (int) $f->id );
		}
	}

	/**
	 * Files table (front end).
	 *
	 * @param int  $student_id Student.
	 * @param bool $read_only  Parent view.
	 * @return string
	 */
	public static function table_html( $student_id, $read_only ) {
		$files    = self::files_of( $student_id );
		$statuses = self::statuses();
		$tutor    = amk_setting( 'tutor_name' );
		$html     = '<div class="amk-table-wrap" id="amk-folder-table"><table class="amk-table amk-table--files"><thead><tr><th scope="col">' . esc_html__( 'File', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Added by', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Date', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Status', 'amk-platform' ) . '</th></tr></thead><tbody>';
		$links    = array(
			'amk_live_doc'     => __( 'Live document', 'amk-platform' ),
			'amk_drive_folder' => __( 'Google Drive folder', 'amk-platform' ),
		);
		foreach ( $links as $meta => $label ) {
			$url = get_user_meta( $student_id, $meta, true );
			if ( $url ) {
				$html .= '<tr><td class="amk-strong" data-label="' . esc_attr__( 'File', 'amk-platform' ) . '">' . esc_html( $label ) . '</td><td data-label="' . esc_attr__( 'Added by', 'amk-platform' ) . '">' . esc_html( $tutor ) . '</td><td data-label="' . esc_attr__( 'Date', 'amk-platform' ) . '">—</td><td data-label="' . esc_attr__( 'Status', 'amk-platform' ) . '"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open live doc', 'amk-platform' ) . '</a></td></tr>';
			}
		}
		if ( ! $files && ! get_user_meta( $student_id, 'amk_live_doc', true ) && ! get_user_meta( $student_id, 'amk_drive_folder', true ) ) {
			$html .= '<tr><td colspan="4" class="amk-empty">' . esc_html__( 'No files yet. Upload your first piece of work above.', 'amk-platform' ) . '</td></tr>';
		}
		foreach ( $files as $f ) {
			$by     = (int) $f->uploaded_by === (int) $student_id ? __( 'You', 'amk-platform' ) : $tutor;
			if ( $read_only && (int) $f->uploaded_by === (int) $student_id ) {
				$by = __( 'Student', 'amk-platform' );
			}
			$status = isset( $statuses[ $f->status ] ) ? $statuses[ $f->status ] : $f->status;
			$html  .= '<tr><td class="amk-strong" data-label="' . esc_attr__( 'File', 'amk-platform' ) . '"><a href="' . esc_url( self::url( (int) $f->id ) ) . '">' . esc_html( $f->original_name ) . '</a>';
			if ( $f->feedback ) {
				$html .= '<div class="amk-feedback"><strong>' . esc_html( sprintf( /* translators: %s tutor */ __( 'Feedback from %s:', 'amk-platform' ), $tutor ) ) . '</strong> ' . nl2br( esc_html( $f->feedback ) ) . '</div>';
			}
			$html .= '</td><td data-label="' . esc_attr__( 'Added by', 'amk-platform' ) . '">' . esc_html( $by ) . '</td><td data-label="' . esc_attr__( 'Date', 'amk-platform' ) . '">' . esc_html( wp_date( 'j M Y', strtotime( $f->created_at . ' UTC' ) ) ) . '</td><td data-label="' . esc_attr__( 'Status', 'amk-platform' ) . '"><span class="amk-pill amk-pill--' . esc_attr( $f->status ) . '">' . esc_html( $status ) . '</span></td></tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/**
	 * Admin screen.
	 */
	public static function render_admin() {
		if ( ! current_user_can( 'manage_amk_students' ) ) {
			return;
		}
		$student_id = isset( $_GET['student'] ) ? absint( $_GET['student'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$msg        = isset( $_GET['amk_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['amk_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$students   = get_users(
			array(
				'role__in' => array( 'amk_student', 'amk_free' ),
				'orderby'  => 'display_name',
				'number'   => 1000,
			)
		);
		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'Student folders', 'amk-platform' ) . '</h1>';
		if ( $msg ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		echo '<form method="get" class="amk-card"><input type="hidden" name="page" value="amk-folders"><label for="amk-student"><strong>' . esc_html__( 'Choose a student', 'amk-platform' ) . '</strong></label> <select id="amk-student" name="student"><option value="0">—</option>';
		foreach ( $students as $s ) {
			$count = count( self::files_of( $s->ID ) );
			echo '<option value="' . esc_attr( $s->ID ) . '" ' . selected( $student_id, $s->ID, false ) . '>' . esc_html( $s->display_name . ' — ' . $s->user_email . ' (' . $count . ')' ) . '</option>';
		}
		echo '</select> <button class="button button-primary">' . esc_html__( 'Open folder', 'amk-platform' ) . '</button>';
		/* translators: %d count */
		echo ' <span class="description">' . esc_html( sprintf( __( '%d upload(s) awaiting review across all students.', 'amk-platform' ), self::count_awaiting() ) ) . '</span></form>';

		if ( $student_id && get_userdata( $student_id ) ) {
			$student = get_userdata( $student_id );
			echo '<h2>' . esc_html( $student->display_name ) . ' <a class="page-title-action" href="' . esc_url( get_edit_user_link( $student_id ) . '#amk-student' ) . '">' . esc_html__( 'Drive folder / live doc / class groups', 'amk-platform' ) . '</a></h2>';
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-card">';
			wp_nonce_field( 'amk_admin_folder' );
			echo '<input type="hidden" name="action" value="amk_admin_folder"><input type="hidden" name="op" value="upload"><input type="hidden" name="student" value="' . esc_attr( $student_id ) . '">';
			echo '<label><strong>' . esc_html__( 'Upload files to this student', 'amk-platform' ) . '</strong> <input type="file" name="files[]" multiple></label> <button class="button">' . esc_html__( 'Upload', 'amk-platform' ) . '</button></form>';

			$files = self::files_of( $student_id );
			if ( ! $files ) {
				echo '<p>' . esc_html__( 'No files in this folder yet.', 'amk-platform' ) . '</p>';
			}
			foreach ( $files as $f ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-card amk-file-card">';
				wp_nonce_field( 'amk_admin_folder' );
				echo '<input type="hidden" name="action" value="amk_admin_folder"><input type="hidden" name="student" value="' . esc_attr( $student_id ) . '"><input type="hidden" name="file" value="' . esc_attr( $f->id ) . '">';
				echo '<p><strong><a href="' . esc_url( self::url( (int) $f->id ) ) . '">' . esc_html( $f->original_name ) . '</a></strong> · ' . esc_html( size_format( (int) $f->size ) ) . ' · ' . esc_html( wp_date( 'j M Y H:i', strtotime( $f->created_at . ' UTC' ) ) ) . ' · ' . ( (int) $f->uploaded_by === $student_id ? esc_html__( 'uploaded by the student', 'amk-platform' ) : esc_html__( 'added by you', 'amk-platform' ) ) . '</p>';
				echo '<p><label>' . esc_html__( 'Written feedback', 'amk-platform' ) . '<br><textarea name="feedback" rows="3" class="large-text">' . esc_textarea( (string) $f->feedback ) . '</textarea></label></p>';
				echo '<p><label>' . esc_html__( 'Status', 'amk-platform' ) . ' <select name="status">';
				foreach ( self::statuses() as $k => $l ) {
					echo '<option value="' . esc_attr( $k ) . '" ' . selected( $k, $f->status, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select></label> <button class="button button-primary" name="op" value="save">' . esc_html__( 'Save feedback', 'amk-platform' ) . '</button> <button class="button-link-delete" name="op" value="delete" onclick="return confirm(\'' . esc_js( __( 'Delete this file?', 'amk-platform' ) ) . '\')">' . esc_html__( 'Delete', 'amk-platform' ) . '</button></p></form>';
			}
		}
		echo '</div>';
	}

	/**
	 * Admin actions: upload, save feedback, delete.
	 */
	public static function handle_admin() {
		if ( ! current_user_can( 'manage_amk_students' ) || ! check_admin_referer( 'amk_admin_folder' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		$student = isset( $_POST['student'] ) ? absint( $_POST['student'] ) : 0;
		$op      = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$file    = isset( $_POST['file'] ) ? absint( $_POST['file'] ) : 0;
		$msg     = '';
		if ( 'upload' === $op && $student && ! empty( $_FILES['files']['name'][0] ) ) {
			$f = $_FILES['files']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			foreach ( (array) $f['name'] as $i => $n ) {
				if ( UPLOAD_ERR_OK !== (int) $f['error'][ $i ] ) {
					continue;
				}
				$res = self::add_file( $student, get_current_user_id(), $f['tmp_name'][ $i ], sanitize_file_name( $n ), (int) $f['size'][ $i ], true );
				$msg .= is_wp_error( $res ) ? $n . ': ' . $res->get_error_message() . ' ' : $n . ': ' . __( 'uploaded.', 'amk-platform' ) . ' ';
			}
		} elseif ( 'save' === $op && $file ) {
			$row = self::get( $file );
			if ( $row && (int) $row->student_id === $student ) {
				self::save_feedback( $file, isset( $_POST['feedback'] ) ? sanitize_textarea_field( wp_unslash( $_POST['feedback'] ) ) : '', isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '' );
				$msg = __( 'Feedback saved.', 'amk-platform' );
			}
		} elseif ( 'delete' === $op && $file ) {
			$row = self::get( $file );
			if ( $row && (int) $row->student_id === $student ) {
				self::delete( $file );
				$msg = __( 'File deleted.', 'amk-platform' );
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'amk-folders', 'student' => $student, 'amk_msg' => rawurlencode( trim( $msg ) ) ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
