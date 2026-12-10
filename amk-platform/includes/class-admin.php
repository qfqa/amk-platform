<?php
/**
 * Admin menu and admin screens: Overview, Video links, How to use.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class AMK_Admin {

	/**
	 * Start.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_menu', array( __CLASS__, 'order_menu' ), 999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_amk_save_video_links', array( __CLASS__, 'save_video_links' ) );
		add_action( 'admin_post_amk_video_csv_export', array( __CLASS__, 'video_csv_export' ) );
		add_action( 'admin_post_amk_video_csv_import', array( __CLASS__, 'video_csv_import' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AMK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=amk-setup' ) ) . '">' . esc_html__( 'Setup', 'amk-platform' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the AMK menu.
	 */
	public static function menu() {
		$cap = 'manage_options';
		add_menu_page( __( 'AMK English Tutoring', 'amk-platform' ), __( 'AMK', 'amk-platform' ), 'edit_posts', 'amk', array( __CLASS__, 'render_overview' ), 'dashicons-welcome-learn-more', 3 );
		add_submenu_page( 'amk', __( 'Overview', 'amk-platform' ), __( 'Overview', 'amk-platform' ), 'edit_posts', 'amk', array( __CLASS__, 'render_overview' ) );
		add_submenu_page( 'amk', __( 'Full website setup', 'amk-platform' ), __( 'Setup', 'amk-platform' ), $cap, 'amk-setup', array( 'AMK_Setup', 'render_page' ) );
		add_submenu_page( 'amk', __( 'Video links', 'amk-platform' ), __( 'Video links', 'amk-platform' ), 'edit_posts', 'amk-video-links', array( __CLASS__, 'render_video_links' ) );
		$awaiting = AMK_Folders::count_awaiting();
		$label    = __( 'Student folders', 'amk-platform' ) . ( $awaiting ? ' <span class="awaiting-mod">' . (int) $awaiting . '</span>' : '' );
		add_submenu_page( 'amk', __( 'Student folders', 'amk-platform' ), $label, 'edit_posts', 'amk-folders', array( 'AMK_Folders', 'render_admin' ) );
		add_submenu_page( 'amk', __( 'Settings', 'amk-platform' ), __( 'Settings', 'amk-platform' ), $cap, 'amk-settings', array( 'AMK_Settings', 'render_page' ) );
		add_submenu_page( 'amk', __( 'Email delivery', 'amk-platform' ), __( 'Email delivery', 'amk-platform' ), $cap, 'amk-email', array( 'AMK_Submissions', 'render_email_delivery' ) );
		add_submenu_page( 'amk', __( 'Troubleshooting', 'amk-platform' ), __( 'Troubleshooting', 'amk-platform' ), $cap, 'amk-troubleshooting', array( 'AMK_Settings', 'render_troubleshooting' ) );
		add_submenu_page( 'amk', __( 'How to use', 'amk-platform' ), __( 'How to use', 'amk-platform' ), 'edit_posts', 'amk-help', array( __CLASS__, 'render_help' ) );
	}

	/**
	 * Put the sub-menu in a sensible order (post types are added by WordPress in between).
	 */
	public static function order_menu() {
		global $submenu;
		if ( empty( $submenu['amk'] ) ) {
			return;
		}
		$order = array(
			'amk',
			'amk-setup',
			'edit.php?post_type=amk_course',
			'edit.php?post_type=amk_lesson',
			'amk-video-links',
			'edit.php?post_type=amk_class_group',
			'edit.php?post_type=amk_masterclass',
			'amk-folders',
			'edit.php?post_type=amk_testimonial',
			'edit.php?post_type=amk_faq',
			'edit.php?post_type=amk_enquiry',
			'edit.php?post_type=amk_subscriber',
			'amk-settings',
			'amk-email',
			'amk-troubleshooting',
			'amk-help',
		);
		$items = $submenu['amk'];
		usort(
			$items,
			function ( $a, $b ) use ( $order ) {
				$ia = array_search( $a[2], $order, true );
				$ib = array_search( $b[2], $order, true );
				$ia = false === $ia ? 50 : $ia;
				$ib = false === $ib ? 50 : $ib;
				return $ia - $ib;
			}
		);
		$submenu['amk'] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Is the current admin screen one of ours?
	 *
	 * @return bool
	 */
	public static function is_amk_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( false !== strpos( (string) $screen->id, 'amk' ) ) {
			return true;
		}
		return in_array( $screen->post_type, array( 'amk_course', 'amk_lesson', 'amk_class_group', 'amk_masterclass', 'amk_testimonial', 'amk_faq', 'amk_enquiry', 'amk_subscriber', 'product' ), true ) || in_array( $screen->id, array( 'user-edit', 'profile', 'users' ), true );
	}

	/**
	 * Admin assets (only on AMK screens).
	 */
	public static function assets() {
		if ( ! self::is_amk_screen() ) {
			return;
		}
		wp_enqueue_style( 'amk-admin', AMK_URL . 'assets/css/admin.css', array(), AMK_VERSION );
		wp_enqueue_script( 'amk-admin', AMK_URL . 'assets/js/admin.js', array(), AMK_VERSION, true );
		wp_localize_script(
			'amk-admin',
			'AMKAdmin',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'choose' => __( 'Choose image', 'amk-platform' ),
				'use'    => __( 'Use this image', 'amk-platform' ),
				'saved'  => __( 'Order saved', 'amk-platform' ),
				'error'  => __( 'Could not save — please reload the page.', 'amk-platform' ),
				'sure'   => __( 'Are you sure?', 'amk-platform' ),
			)
		);
		$screen = get_current_screen();
		if ( $screen && false !== strpos( (string) $screen->id, 'amk-settings' ) ) {
			wp_enqueue_media();
		}
	}

	/* ---------------------------------------------------------------------
	 * Overview
	 * ------------------------------------------------------------------- */

	/**
	 * Overview screen.
	 */
	public static function render_overview() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$enquiries = wp_count_posts( 'amk_enquiry' );
		$new       = (int) self::count_meta( 'amk_enquiry', '_amk_status', 'new' );
		$subs      = wp_count_posts( 'amk_subscriber' );
		$students  = count( get_users( array( 'role' => 'amk_student', 'fields' => 'ID' ) ) );
		$free      = count( get_users( array( 'role' => 'amk_free', 'fields' => 'ID' ) ) );
		$awaiting  = AMK_Folders::count_awaiting();
		$setup     = AMK_Setup::is_done();

		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'AMK English Tutoring', 'amk-platform' ) . '</h1>';
		if ( ! $setup && current_user_can( 'manage_options' ) ) {
			echo '<div class="amk-callout amk-callout--gold"><h2>' . esc_html__( 'Start here: build the whole website in one click', 'amk-platform' ) . '</h2><p>' . esc_html__( 'The setup creates every page, the menus, the courses and lessons, the resources shop, the class timetable, the student membership and the legal pages, ready for your own words and photos.', 'amk-platform' ) . '</p><p><a class="button button-primary button-hero" href="' . esc_url( admin_url( 'admin.php?page=amk-setup' ) ) . '">' . esc_html__( 'Open Full website setup', 'amk-platform' ) . '</a></p></div>';
		}
		echo '<div class="amk-cards">';
		$cards = array(
			array( __( 'New enquiries', 'amk-platform' ), $new, admin_url( 'edit.php?post_type=amk_enquiry' ), sprintf( /* translators: %d count */ __( '%d in total', 'amk-platform' ), isset( $enquiries->publish ) ? (int) $enquiries->publish + (int) $enquiries->private : 0 ) ),
			array( __( 'Files waiting for feedback', 'amk-platform' ), $awaiting, admin_url( 'admin.php?page=amk-folders' ), __( 'In student folders', 'amk-platform' ) ),
			array( __( 'Enrolled students', 'amk-platform' ), $students, admin_url( 'users.php?role=amk_student' ), sprintf( /* translators: %d count */ __( '%d free accounts', 'amk-platform' ), $free ) ),
			array( __( 'Newsletter subscribers', 'amk-platform' ), isset( $subs->private ) ? (int) $subs->private + (int) $subs->publish : 0, admin_url( 'edit.php?post_type=amk_subscriber' ), __( 'With saved consent', 'amk-platform' ) ),
		);
		foreach ( $cards as $c ) {
			echo '<a class="amk-card" href="' . esc_url( $c[2] ) . '"><span class="amk-card__num">' . esc_html( number_format_i18n( $c[1] ) ) . '</span><strong>' . esc_html( $c[0] ) . '</strong><span>' . esc_html( $c[3] ) . '</span></a>';
		}
		echo '</div>';

		if ( $setup ) {
			AMK_Setup::render_checklist();
		}

		echo '<h2>' . esc_html__( 'Quick links', 'amk-platform' ) . '</h2><ul class="amk-links">';
		$links = array(
			admin_url( 'admin.php?page=amk-video-links' )                => __( 'Paste video links for lessons', 'amk-platform' ),
			admin_url( 'edit.php?post_type=amk_class_group' )            => __( 'Edit class groups and the timetable', 'amk-platform' ),
			admin_url( 'edit.php?post_type=amk_masterclass' )            => __( 'Add a masterclass', 'amk-platform' ),
			admin_url( 'edit.php?post_type=product&product_cat=resources' ) => __( 'Resources in the shop', 'amk-platform' ),
			admin_url( 'users.php' )                                     => __( 'Students, parents and enrolment (Users)', 'amk-platform' ),
			admin_url( 'edit.php?post_type=amk_testimonial&post_status=pending' ) => __( 'Reviews waiting for approval', 'amk-platform' ),
			admin_url( 'admin.php?page=amk-help' )                       => __( 'How to use this website', 'amk-platform' ),
		);
		foreach ( $links as $url => $label ) {
			echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Count posts of a type with a meta value.
	 *
	 * @param string $pt    Post type.
	 * @param string $key   Meta key.
	 * @param string $value Value.
	 * @return int
	 */
	private static function count_meta( $pt, $key, $value ) {
		$q = new WP_Query(
			array(
				'post_type'      => $pt,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $value, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return (int) $q->found_posts;
	}

	/* ---------------------------------------------------------------------
	 * Video links
	 * ------------------------------------------------------------------- */

	/**
	 * Lessons grouped by course (all statuses except bin).
	 *
	 * @return array course_id => [ 'title' => …, 'lessons' => WP_Post[] ]
	 */
	public static function lessons_by_course() {
		$out     = array();
		$courses = get_posts(
			array(
				'post_type'      => 'amk_course',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
			)
		);
		foreach ( $courses as $c ) {
			$out[ $c->ID ] = array( 'title' => $c->post_title, 'status' => $c->post_status, 'lessons' => array() );
		}
		$out[0]  = array( 'title' => __( 'Lessons without a course', 'amk-platform' ), 'status' => 'publish', 'lessons' => array() );
		$lessons = get_posts(
			array(
				'post_type'      => 'amk_lesson',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
			)
		);
		foreach ( $lessons as $l ) {
			$cid = (int) get_post_meta( $l->ID, '_amk_course_id', true );
			$cid = isset( $out[ $cid ] ) ? $cid : 0;
			$out[ $cid ]['lessons'][] = $l;
		}
		if ( ! $out[0]['lessons'] ) {
			unset( $out[0] );
		}
		return $out;
	}

	/**
	 * Count lessons with / without a video.
	 *
	 * @return array [with, total]
	 */
	public static function video_counts() {
		$with  = 0;
		$total = 0;
		foreach ( self::lessons_by_course() as $c ) {
			foreach ( $c['lessons'] as $l ) {
				++$total;
				if ( AMK_Video::has_video( $l->ID ) ) {
					++$with;
				}
			}
		}
		return array( $with, $total );
	}

	/**
	 * Video links screen.
	 */
	public static function render_video_links() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$errors = get_transient( 'amk_video_errors_' . get_current_user_id() );
		$errors = is_array( $errors ) ? $errors : array();
		delete_transient( 'amk_video_errors_' . get_current_user_id() );
		list( $with, $total ) = self::video_counts();

		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'Video links', 'amk-platform' ) . '</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$n = absint( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification
			/* translators: %d number of lessons */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d lesson updated.', '%d lessons updated.', $n, 'amk-platform' ), $n ) ) . '</p></div>';
		}
		if ( isset( $_GET['imported'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$n = absint( $_GET['imported'] ); // phpcs:ignore WordPress.Security.NonceVerification
			/* translators: %d number of lessons */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( 'CSV imported: %d lesson updated.', 'CSV imported: %d lessons updated.', $n, 'amk-platform' ), $n ) ) . '</p></div>';
		}
		if ( isset( $_GET['csv_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The CSV file could not be read. Please upload the file you exported from this screen (columns: course, lesson, drive_link).', 'amk-platform' ) . '</p></div>';
		}
		if ( $errors ) {
			/* translators: %d number of lessons */
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( _n( '%d link was not saved — see the message in red below.', '%d links were not saved — see the messages in red below.', count( $errors ), 'amk-platform' ), count( $errors ) ) ) . '</p></div>';
		}

		/* translators: 1: lessons with a video, 2: all lessons */
		echo '<p class="amk-count"><strong>' . esc_html( sprintf( __( '%1$d of %2$d lessons have a video', 'amk-platform' ), $with, $total ) ) . '</strong></p>';
		echo '<div class="amk-callout"><h2>' . esc_html__( 'How to add a Google Drive video', 'amk-platform' ) . '</h2><ol>'
			. '<li>' . esc_html__( 'Upload the video to Google Drive.', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Right-click it → Share → under "General access" choose "Anyone with the link" and role "Viewer".', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Click the ⚙ (settings) in the Share box and untick "Viewers and commenters can see the option to download, print and copy".', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Click "Copy link" and paste it next to the lesson below. Any Drive link format works — it is turned into a player link automatically.', 'amk-platform' ) . '</li></ol>'
			. '<p class="amk-warn"><strong>' . esc_html__( 'Please note:', 'amk-platform' ) . '</strong> ' . esc_html__( 'Videos are only shown to people who are allowed to watch the lesson, and a cover hides Drive\'s pop-out button. But anyone who gets hold of a Drive link can still share it — the cover does not prevent that. For paid lessons, Bunny Stream (with token security) or a paid Vimeo plan with domain privacy is safer; you can change the provider per lesson.', 'amk-platform' ) . '</p></div>';

		$courses = self::lessons_by_course();
		if ( ! $courses ) {
			echo '<p>' . esc_html__( 'There are no lessons yet. Run AMK → Setup or add a course and lessons first.', 'amk-platform' ) . '</p></div>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'amk_save_video_links', 'amk_nonce' );
		echo '<input type="hidden" name="action" value="amk_save_video_links">';
		foreach ( $courses as $cid => $c ) {
			echo '<h2 class="amk-course-title">' . esc_html( $c['title'] ) . ( 'publish' !== $c['status'] ? ' <em>(' . esc_html( $c['status'] ) . ')</em>' : '' ) . '</h2>';
			echo '<table class="widefat striped amk-video-table"><thead><tr><th class="amk-col-lesson">' . esc_html__( 'Lesson', 'amk-platform' ) . '</th><th class="amk-col-provider">' . esc_html__( 'Provider', 'amk-platform' ) . '</th><th>' . esc_html__( 'Video link', 'amk-platform' ) . '</th><th class="amk-col-status">' . esc_html__( 'Status', 'amk-platform' ) . '</th></tr></thead><tbody>';
			if ( ! $c['lessons'] ) {
				echo '<tr><td colspan="4">' . esc_html__( 'No lessons in this course yet.', 'amk-platform' ) . '</td></tr>';
			}
			foreach ( $c['lessons'] as $l ) {
				$err      = isset( $errors[ $l->ID ] ) ? $errors[ $l->ID ] : null;
				$provider = $err ? $err['provider'] : AMK_Video::provider( $l->ID );
				$value    = $err ? $err['input'] : (string) get_post_meta( $l->ID, '_amk_video_input', true );
				$id       = 'amk-video-' . $l->ID;
				echo '<tr id="lesson-' . esc_attr( $l->ID ) . '"><td><label for="' . esc_attr( $id ) . '"><a href="' . esc_url( get_edit_post_link( $l->ID ) ) . '">' . esc_html( $l->post_title ) . '</a></label>' . ( 'publish' !== $l->post_status ? ' <em>(' . esc_html( $l->post_status ) . ')</em>' : '' ) . '</td>';
				echo '<td><select name="provider[' . esc_attr( $l->ID ) . ']" aria-label="' . esc_attr__( 'Video provider', 'amk-platform' ) . '">';
				foreach ( AMK_Video::providers() as $k => $lab ) {
					echo '<option value="' . esc_attr( $k ) . '" ' . selected( $k, $provider, false ) . '>' . esc_html( $lab ) . '</option>';
				}
				echo '</select></td>';
				echo '<td><input type="text" class="large-text" id="' . esc_attr( $id ) . '" name="video[' . esc_attr( $l->ID ) . ']" value="' . esc_attr( $value ) . '" placeholder="https://drive.google.com/file/d/…/view?usp=sharing">';
				echo '<input type="hidden" name="was[' . esc_attr( $l->ID ) . ']" value="' . esc_attr( $err ? '' : $value ) . '"><input type="hidden" name="was_provider[' . esc_attr( $l->ID ) . ']" value="' . esc_attr( $err ? '' : $provider ) . '">';
				if ( $err ) {
					echo '<p class="amk-field-error" role="alert">' . esc_html( $err['error'] ) . '</p>';
				}
				echo '</td><td>' . ( AMK_Video::has_video( $l->ID ) ? '<span class="amk-ok">✓ ' . esc_html__( 'Video set', 'amk-platform' ) . '</span>' : '<span class="amk-no">✗ ' . esc_html__( 'Video coming soon', 'amk-platform' ) . '</span>' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		submit_button( __( 'Save all', 'amk-platform' ), 'primary large', 'submit', true );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Many links at once (optional)', 'amk-platform' ) . '</h2><p>' . esc_html__( 'Download the list as a spreadsheet (CSV), paste the Drive links into the drive_link column, save it as CSV and upload it again. Lessons are matched by their ID (or by course and lesson title).', 'amk-platform' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amk_video_csv_export' ), 'amk_video_csv_export' ) ) . '">' . esc_html__( 'Download CSV', 'amk-platform' ) . '</a></p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'amk_video_csv_import', 'amk_nonce' );
		echo '<input type="hidden" name="action" value="amk_video_csv_import"><label for="amk-video-csv">' . esc_html__( 'Upload CSV', 'amk-platform' ) . '</label> <input type="file" id="amk-video-csv" name="csv" accept=".csv,text/csv"> ';
		submit_button( __( 'Import links', 'amk-platform' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}

	/**
	 * Save one lesson link; returns '' on success or an error message.
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $provider  Provider.
	 * @param string $input     Raw link.
	 * @return string
	 */
	public static function save_one( $lesson_id, $provider, $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			delete_post_meta( $lesson_id, '_amk_video' );
			delete_post_meta( $lesson_id, '_amk_video_input' );
			update_post_meta( $lesson_id, '_amk_video_provider', array_key_exists( $provider, AMK_Video::providers() ) ? $provider : 'drive' );
			return '';
		}
		return AMK_Video::save( $lesson_id, $provider, $input );
	}

	/**
	 * Handle "Save all".
	 */
	public static function save_video_links() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_save_video_links', 'amk_nonce' );
		$videos    = isset( $_POST['video'] ) ? (array) wp_unslash( $_POST['video'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$providers = isset( $_POST['provider'] ) ? (array) wp_unslash( $_POST['provider'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$was       = isset( $_POST['was'] ) ? (array) wp_unslash( $_POST['was'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$was_prov  = isset( $_POST['was_provider'] ) ? (array) wp_unslash( $_POST['was_provider'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$errors    = array();
		$saved     = 0;
		foreach ( $videos as $id => $input ) {
			$id       = absint( $id );
			$input    = sanitize_text_field( (string) $input );
			$provider = isset( $providers[ $id ] ) ? sanitize_key( $providers[ $id ] ) : 'drive';
			if ( ! $id || 'amk_lesson' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$old      = isset( $was[ $id ] ) ? sanitize_text_field( (string) $was[ $id ] ) : null;
			$old_prov = isset( $was_prov[ $id ] ) ? sanitize_key( $was_prov[ $id ] ) : null;
			if ( $old === $input && $old_prov === $provider ) {
				continue;
			}
			$err = self::save_one( $id, $provider, $input );
			if ( $err ) {
				$errors[ $id ] = array(
					'input'    => $input,
					'provider' => $provider,
					'error'    => $err,
				);
			} else {
				++$saved;
			}
		}
		if ( $errors ) {
			set_transient( 'amk_video_errors_' . get_current_user_id(), $errors, 10 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=amk-video-links&saved=' . $saved ) );
		exit;
	}

	/**
	 * CSV export.
	 */
	public static function video_csv_export() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_video_csv_export' );
		$rows = array();
		foreach ( self::lessons_by_course() as $c ) {
			foreach ( $c['lessons'] as $l ) {
				$rows[] = array( $c['title'], $l->post_title, (string) get_post_meta( $l->ID, '_amk_video_input', true ), AMK_Video::provider( $l->ID ), $l->ID );
			}
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=amk-video-links-' . gmdate( 'Y-m-d' ) . '.csv' );
		echo amk_build_csv( array( 'course', 'lesson', 'drive_link', 'provider', 'lesson_id' ), $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, cells escaped by amk_build_csv.
		exit;
	}

	/**
	 * CSV import.
	 */
	public static function video_csv_import() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		check_admin_referer( 'amk_video_csv_import', 'amk_nonce' );
		$back = admin_url( 'admin.php?page=amk-video-links' );
		if ( empty( $_FILES['csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv']['tmp_name'] ) || (int) $_FILES['csv']['size'] > 2 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_safe_redirect( add_query_arg( 'csv_error', 1, $back ) );
			exit;
		}
		$result = self::import_csv_file( $_FILES['csv']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( null === $result ) {
			wp_safe_redirect( add_query_arg( 'csv_error', 1, $back ) );
			exit;
		}
		if ( $result['errors'] ) {
			set_transient( 'amk_video_errors_' . get_current_user_id(), $result['errors'], 10 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( 'imported', $result['saved'], $back ) );
		exit;
	}

	/**
	 * Import a CSV file (testable without an upload).
	 *
	 * @param string $path File path.
	 * @return array|null saved / errors, null when unreadable.
	 */
	public static function import_csv_file( $path ) {
		$fh = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return null;
		}
		$head = fgetcsv( $fh, 0, ',', '"', '\\' );
		if ( ! $head ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		$head = array_map(
			function ( $h ) {
				return strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) ) );
			},
			$head
		);
		$col  = array_flip( $head );
		if ( ! isset( $col['drive_link'] ) || ( ! isset( $col['lesson_id'] ) && ! isset( $col['lesson'] ) ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		$index = array();
		foreach ( self::lessons_by_course() as $c ) {
			foreach ( $c['lessons'] as $l ) {
				$index[ strtolower( trim( $c['title'] ) ) . '|' . strtolower( trim( $l->post_title ) ) ] = $l->ID;
			}
		}
		$saved  = 0;
		$errors = array();
		while ( ( $row = fgetcsv( $fh, 0, ',', '"', '\\' ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			$get = function ( $k ) use ( $row, $col ) {
				if ( ! isset( $col[ $k ] ) || ! isset( $row[ $col[ $k ] ] ) ) {
					return '';
				}
				// Undo the formula-injection guard added on export.
				return trim( preg_replace( "/^'(?=[=+\-@\t\r])/", '', (string) $row[ $col[ $k ] ] ) );
			};
			$id = absint( $get( 'lesson_id' ) );
			if ( ! $id || 'amk_lesson' !== get_post_type( $id ) ) {
				$key = strtolower( $get( 'course' ) ) . '|' . strtolower( $get( 'lesson' ) );
				$id  = isset( $index[ $key ] ) ? $index[ $key ] : 0;
			}
			if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$link     = sanitize_text_field( $get( 'drive_link' ) );
			$provider = sanitize_key( $get( 'provider' ) );
			$provider = $provider ? $provider : AMK_Video::provider( $id );
			if ( $link === (string) get_post_meta( $id, '_amk_video_input', true ) && $provider === AMK_Video::provider( $id ) ) {
				continue;
			}
			$err = self::save_one( $id, $provider, $link );
			if ( $err ) {
				$errors[ $id ] = array(
					'input'    => $link,
					'provider' => $provider,
					'error'    => $err,
				);
			} else {
				++$saved;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array(
			'saved'  => $saved,
			'errors' => $errors,
		);
	}

	/* ---------------------------------------------------------------------
	 * How to use
	 * ------------------------------------------------------------------- */

	/**
	 * How to use screen.
	 */
	public static function render_help() {
		$sections = array(
			'start'      => array(
				__( 'First steps', 'amk-platform' ),
				array(
					__( 'Go to AMK → Setup and click "Build my website". It is safe to click again later: it only adds what is missing and never overwrites your changes.', 'amk-platform' ),
					__( 'Work through the "What\'s left to do" list on AMK → Overview. Each item ticks itself when it is done.', 'amk-platform' ),
					__( 'Check your business details in AMK → Settings (phone, email, reply time, term dates). Every page uses them, so you only change them once.', 'amk-platform' ),
				),
			),
			'pages'      => array(
				__( 'Editing pages', 'amk-platform' ),
				array(
					__( 'Open a page in Pages and click "Edit with Elementor". Every section is one AMK widget: click it and change the text on the left.', 'amk-platform' ),
					__( 'Text in [square brackets] is a reminder for you. Visitors never see it, so a section stays hidden until you replace the brackets with real words.', 'amk-platform' ),
					__( 'Put *stars* around words in a heading to give them the gold highlight.', 'amk-platform' ),
					__( 'Links can be a normal web address or a shortcut: amk:cta (discovery call), amk:join (membership checkout), amk:page:classes#timetable, amk:contact:discovery-call, amk:phone, amk:email.', 'amk-platform' ),
					__( 'Each widget has an "Animations" switch in its Style tab. Visitors who ask their device for reduced motion never see animations.', 'amk-platform' ),
					__( 'The header and footer on all other pages (shop, basket, checkout, account) come from AMK → Settings and Appearance → Menus.', 'amk-platform' ),
				),
			),
			'classes'    => array(
				__( 'Classes, timetable and masterclasses', 'amk-platform' ),
				array(
					__( 'AMK → Class groups: day, time, places and the Google Meet link. "Places left" and "Filling fast / Full" update by themselves from the students you assign.', 'amk-platform' ),
					__( 'AMK → Masterclasses: date, time, price and places. A WooCommerce product is created for each one so people can reserve a place; sold-out and past masterclasses hide themselves.', 'amk-platform' ),
					__( 'Students see the "Join class" button on their dashboard only for their own group, from a few minutes before the start time.', 'amk-platform' ),
				),
			),
			'students'   => array(
				__( 'Students, parents and enrolment', 'amk-platform' ),
				array(
					__( 'Paying for the AMK Student Membership enrols a student automatically, and cancels access when the subscription ends.', 'amk-platform' ),
					__( 'To enrol someone by hand (bank transfer, cash), open Users → the student → "AMK enrolment", tick "Enrolled by hand" and choose an end date. Access ends by itself on that date.', 'amk-platform' ),
					__( 'Assign each student to their class group on the same screen. Parents are linked automatically when they register with the parent email the student gave, or by hand on the parent\'s profile.', 'amk-platform' ),
					__( 'Students and parents never see the WordPress dashboard; they use the Student dashboard page.', 'amk-platform' ),
				),
			),
			'courses'    => array(
				__( 'Courses, lessons and videos', 'amk-platform' ),
				array(
					__( 'AMK → Courses: "Who can watch" sets Public, Free account or Students. A single lesson can override this.', 'amk-platform' ),
					__( 'AMK → Video links: paste all the Google Drive links on one screen and click "Save all".', 'amk-platform' ),
					__( 'Worksheets and view-only PDFs are added on the lesson screen. They are stored privately and only people who can watch the lesson can open them.', 'amk-platform' ),
					__( 'Drag lessons on the course screen to change their order.', 'amk-platform' ),
				),
			),
			'folders'    => array(
				__( 'Private folders and feedback', 'amk-platform' ),
				array(
					__( 'Students upload work from their dashboard. You get an email, and the file appears in AMK → Student folders.', 'amk-platform' ),
					__( 'Write feedback and set the status to "Marked". The student (and their parent, if linked) gets an email.', 'amk-platform' ),
					__( 'Files are stored outside the public uploads area and are only sent to the student, their linked parents and you.', 'amk-platform' ),
				),
			),
			'shop'       => array(
				__( 'Resources shop', 'amk-platform' ),
				array(
					__( 'Resources are WooCommerce products in the "Resources" category. Price £0 = free download. Tag them "Language" or "Literature" for the subject filter.', 'amk-platform' ),
					__( 'Add the PDF under Product data → Downloadable files. Downloads are protected and only work for the buyer.', 'amk-platform' ),
					__( 'The resources created by the setup are Drafts until you add the real file and click Publish.', 'amk-platform' ),
				),
			),
			'payments'   => array(
				__( 'Payments', 'amk-platform' ),
				array(
					__( 'Checkout shows two choices only: Stripe (card, Apple Pay, Google Pay and Klarna for one-off purchases) and PayPal. Connect both under WooCommerce → Settings → Payments.', 'amk-platform' ),
					__( 'Klarna is never offered for the monthly membership, because it cannot take repeat payments.', 'amk-platform' ),
					__( 'The step-by-step guide is in the plugin folder: docs/SETUP-PAYMENTS.md.', 'amk-platform' ),
				),
			),
			'forms'      => array(
				__( 'Enquiries, reviews and newsletter', 'amk-platform' ),
				array(
					__( 'Every enquiry is saved in AMK → Enquiries even if an email fails. Set where they are emailed in AMK → Email delivery and send a test email.', 'amk-platform' ),
					__( 'If emails do not arrive, install a free SMTP plugin (for example "WP Mail SMTP") and connect it to your email account.', 'amk-platform' ),
					__( 'Reviews from the "Leave a review" form arrive as Pending in AMK → Testimonials. Only publish real reviews, in the reviewer\'s own words.', 'amk-platform' ),
					__( 'Newsletter sign-ups are in AMK → Subscribers with the consent wording and date. Use "Export CSV" to copy them into your mailing tool.', 'amk-platform' ),
				),
			),
			'legal'      => array(
				__( 'Legal pages', 'amk-platform' ),
				array(
					__( 'The Privacy Policy, Cookie Policy and Terms & Conditions are STARTER TEXT. Have them checked (for example by a solicitor) before the website goes live.', 'amk-platform' ),
					__( 'Notes in [square brackets] are only shown to you in the editor.', 'amk-platform' ),
				),
			),
			'problems'   => array(
				__( 'If something goes wrong', 'amk-platform' ),
				array(
					__( 'Elementor slow or freezing: AMK → Troubleshooting → switch off widget groups one by one.', 'amk-platform' ),
					__( 'Page looks unstyled after a change: Elementor → Tools → Regenerate CSS & Data.', 'amk-platform' ),
					__( 'Plugin updates may improve the starter text. Only text you never changed is updated, and you can undo it in AMK → Troubleshooting.', 'amk-platform' ),
				),
			),
		);
		echo '<div class="wrap amk-admin amk-help"><h1>' . esc_html__( 'How to use your website', 'amk-platform' ) . '</h1><nav class="amk-help__toc" aria-label="' . esc_attr__( 'Contents', 'amk-platform' ) . '"><ul>';
		foreach ( $sections as $k => $s ) {
			echo '<li><a href="#amk-help-' . esc_attr( $k ) . '">' . esc_html( $s[0] ) . '</a></li>';
		}
		echo '</ul></nav>';
		foreach ( $sections as $k => $s ) {
			echo '<section class="amk-help__sec" id="amk-help-' . esc_attr( $k ) . '"><h2>' . esc_html( $s[0] ) . '</h2><ul>';
			foreach ( $s[1] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul></section>';
		}
		echo '<p class="amk-credit">' . esc_html__( 'Designed & developed by OROGO ADVERTISING.', 'amk-platform' ) . '</p></div>';
	}
}
