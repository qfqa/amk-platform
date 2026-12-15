<?php
/**
 * Saved enquiries and newsletter subscribers (private post types), CSV export,
 * retention clean-up and the Email delivery screen.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Submissions.
 */
class AMK_Submissions {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_filter( 'manage_amk_enquiry_posts_columns', array( __CLASS__, 'enquiry_columns' ) );
		add_action( 'manage_amk_enquiry_posts_custom_column', array( __CLASS__, 'enquiry_column' ), 10, 2 );
		add_filter( 'manage_amk_subscriber_posts_columns', array( __CLASS__, 'subscriber_columns' ) );
		add_action( 'manage_amk_subscriber_posts_custom_column', array( __CLASS__, 'subscriber_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_amk_export_subscribers', array( __CLASS__, 'export_subscribers' ) );
		add_action( 'admin_post_amk_test_email', array( __CLASS__, 'send_test_email' ) );
		add_action( 'admin_post_amk_save_email_delivery', array( __CLASS__, 'save_email_delivery' ) );
		add_action( 'admin_post_amk_enquiry_status', array( __CLASS__, 'set_status' ) );
		add_action( 'amk_daily', array( __CLASS__, 'retention_cleanup' ) );
		add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'export_button' ) );
	}

	/**
	 * Register private post types for personal data.
	 */
	public static function register() {
		$base = array(
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => 'edit.php?post_type=amk_enquiry',
			'show_in_rest'        => false,
			'show_in_nav_menus'   => false,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'supports'            => array( 'title' ),
			'map_meta_cap'        => true,
			'capability_type'     => array( 'amk_inbox_item', 'amk_inbox_items' ),
			'capabilities'        => array_merge( AMK_Caps::post_type_caps( 'manage_amk_inbox' ), array( 'create_posts' => 'do_not_allow' ) ),
		);
		register_post_type(
			'amk_enquiry',
			array_merge(
				$base,
				array(
					'labels' => array(
						'name'          => __( 'Enquiries', 'amk-platform' ),
						'singular_name' => __( 'Enquiry', 'amk-platform' ),
						'edit_item'     => __( 'Enquiry', 'amk-platform' ),
						'not_found'     => __( 'No enquiries yet', 'amk-platform' ),
					),
				)
			)
		);
		register_post_type(
			'amk_subscriber',
			array_merge(
				$base,
				array(
					'labels' => array(
						'name'          => __( 'Subscribers', 'amk-platform' ),
						'singular_name' => __( 'Subscriber', 'amk-platform' ),
						'edit_item'     => __( 'Subscriber', 'amk-platform' ),
						'not_found'     => __( 'No subscribers yet', 'amk-platform' ),
					),
				)
			)
		);
	}

	/**
	 * Save an enquiry.
	 *
	 * @param array $fields label => value.
	 * @param array $meta   Extra meta (email, topic, page).
	 * @return int Post id.
	 */
	public static function save_enquiry( $fields, $meta ) {
		$title = trim( ( isset( $meta['name'] ) ? $meta['name'] : '' ) . ' — ' . ( isset( $meta['topic_label'] ) ? $meta['topic_label'] : '' ), ' —' );
		$id    = wp_insert_post(
			array(
				'post_type'   => 'amk_enquiry',
				'post_status' => 'private',
				'post_title'  => $title ? $title : __( 'Enquiry', 'amk-platform' ),
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_post_meta( $id, '_amk_fields', $fields );
			foreach ( $meta as $k => $v ) {
				update_post_meta( $id, '_amk_' . $k, $v );
			}
			update_post_meta( $id, '_amk_email_status', 'pending' );
			update_post_meta( $id, '_amk_status', 'new' );
			return (int) $id;
		}
		return 0;
	}

	/**
	 * Record mail result on an enquiry.
	 *
	 * @param int   $id     Enquiry id.
	 * @param array $result ok/error.
	 */
	public static function set_email_status( $id, $result ) {
		update_post_meta( $id, '_amk_email_status', $result['ok'] ? 'sent' : 'failed' );
		update_post_meta( $id, '_amk_email_error', $result['ok'] ? '' : $result['error'] );
	}

	/**
	 * Find a subscriber by email.
	 *
	 * @param string $email Email.
	 * @return int
	 */
	public static function find_subscriber( $email ) {
		$found = get_posts(
			array(
				'post_type'      => 'amk_subscriber',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_amk_email', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => strtolower( $email ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Add a subscriber (no duplicate).
	 *
	 * @param string $email   Email.
	 * @param string $page    Page URL.
	 * @param string $consent Consent wording shown.
	 * @param string $source  Source (form / checkout).
	 * @return array status (added|exists), id
	 */
	public static function add_subscriber( $email, $page, $consent, $source = 'form' ) {
		$email = strtolower( sanitize_email( $email ) );
		$id    = self::find_subscriber( $email );
		if ( $id ) {
			return array(
				'status' => 'exists',
				'id'     => $id,
			);
		}
		$id = wp_insert_post(
			array(
				'post_type'   => 'amk_subscriber',
				'post_status' => 'private',
				'post_title'  => $email,
			)
		);
		update_post_meta( $id, '_amk_email', $email );
		update_post_meta( $id, '_amk_page', esc_url_raw( $page ) );
		update_post_meta( $id, '_amk_consent', sanitize_text_field( $consent ) );
		update_post_meta( $id, '_amk_source', sanitize_key( $source ) );
		update_post_meta( $id, '_amk_ip_hash', amk_ip_hash() );
		return array(
			'status' => 'added',
			'id'     => (int) $id,
		);
	}

	/**
	 * Enquiry workflow statuses.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'new'     => __( 'New', 'amk-platform' ),
			'replied' => __( 'Replied', 'amk-platform' ),
			'closed'  => __( 'Closed', 'amk-platform' ),
		);
	}

	/**
	 * Status of an enquiry.
	 *
	 * @param int $id Enquiry.
	 * @return string
	 */
	public static function status_of( $id ) {
		$s = (string) get_post_meta( $id, '_amk_status', true );
		return isset( self::statuses()[ $s ] ) ? $s : 'new';
	}

	/**
	 * Link that changes an enquiry status.
	 *
	 * @param int    $id     Enquiry.
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_url( $id, $status ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=amk_enquiry_status&id=' . (int) $id . '&status=' . rawurlencode( $status ) ), 'amk_enquiry_status_' . (int) $id );
	}

	/**
	 * Change an enquiry status.
	 */
	public static function set_status() {
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		check_admin_referer( 'amk_enquiry_status_' . $id );
		if ( ! $id || 'amk_enquiry' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || ! isset( self::statuses()[ $status ] ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		update_post_meta( $id, '_amk_status', $status );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'edit.php?post_type=amk_enquiry' ) );
		exit;
	}

	/**
	 * Read-only meta boxes.
	 */
	public static function meta_boxes() {
		remove_meta_box( 'submitdiv', 'amk_enquiry', 'side' );
		remove_meta_box( 'submitdiv', 'amk_subscriber', 'side' );
		add_meta_box( 'amk_enquiry_view', __( 'Enquiry details', 'amk-platform' ), array( __CLASS__, 'render_enquiry' ), 'amk_enquiry', 'normal', 'high' );
		add_meta_box( 'amk_subscriber_view', __( 'Subscriber', 'amk-platform' ), array( __CLASS__, 'render_subscriber' ), 'amk_subscriber', 'normal', 'high' );
	}

	/**
	 * Enquiry view.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_enquiry( $post ) {
		$fields = (array) get_post_meta( $post->ID, '_amk_fields', true );
		$status = get_post_meta( $post->ID, '_amk_email_status', true );
		$error  = get_post_meta( $post->ID, '_amk_email_error', true );
		$email  = get_post_meta( $post->ID, '_amk_email', true );
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th style="width:220px">' . esc_html__( 'Received', 'amk-platform' ) . '</th><td>' . esc_html( get_the_date( 'j F Y, H:i', $post ) ) . '</td></tr>';
		$cur = self::status_of( $post->ID );
		echo '<tr><th>' . esc_html__( 'Status', 'amk-platform' ) . '</th><td><strong class="amk-status amk-status--' . esc_attr( $cur ) . '">' . esc_html( self::statuses()[ $cur ] ) . '</strong>';
		foreach ( self::statuses() as $k => $l ) {
			if ( $k !== $cur ) {
				/* translators: %s status */
				echo ' &nbsp;<a class="button button-small" href="' . esc_url( self::status_url( $post->ID, $k ) ) . '">' . esc_html( sprintf( __( 'Mark as %s', 'amk-platform' ), strtolower( $l ) ) ) . '</a>';
			}
		}
		echo '</td></tr>';
		foreach ( $fields as $label => $value ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
		}
		echo '<tr><th>' . esc_html__( 'Email to you', 'amk-platform' ) . '</th><td>' . ( 'sent' === $status ? '<span class="amk-ok">' . esc_html__( 'Sent', 'amk-platform' ) . '</span>' : '<span class="amk-no">' . esc_html__( 'Failed', 'amk-platform' ) . '</span> ' . esc_html( $error ) ) . '</td></tr>';
		echo '</tbody></table>';
		if ( $email ) {
			echo '<p><a class="button button-primary" href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html__( 'Reply by email', 'amk-platform' ) . '</a> ';
		}
		echo '<a class="button" href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">' . esc_html__( 'Move to bin', 'amk-platform' ) . '</a></p>';
	}

	/**
	 * Subscriber view.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_subscriber( $post ) {
		echo '<table class="widefat striped"><tbody>';
		$rows = array(
			__( 'Email', 'amk-platform' )      => get_post_meta( $post->ID, '_amk_email', true ),
			__( 'Subscribed', 'amk-platform' ) => get_the_date( 'j F Y, H:i', $post ),
			__( 'Page', 'amk-platform' )       => get_post_meta( $post->ID, '_amk_page', true ),
			__( 'Consent shown', 'amk-platform' ) => get_post_meta( $post->ID, '_amk_consent', true ),
		);
		foreach ( $rows as $k => $v ) {
			echo '<tr><th style="width:220px">' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		}
		echo '</tbody></table><p><a class="button" href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">' . esc_html__( 'Remove subscriber', 'amk-platform' ) . '</a></p>';
	}

	/**
	 * Enquiry columns.
	 *
	 * @param array $c Columns.
	 * @return array
	 */
	public static function enquiry_columns( $c ) {
		return array(
			'cb'         => $c['cb'],
			'title'      => __( 'Enquiry', 'amk-platform' ),
			'amk_email'  => __( 'Email', 'amk-platform' ),
			'amk_flow'   => __( 'Status', 'amk-platform' ),
			'amk_status' => __( 'Email to you', 'amk-platform' ),
			'date'       => __( 'Date', 'amk-platform' ),
		);
	}

	/**
	 * Enquiry column values.
	 *
	 * @param string $col Column.
	 * @param int    $id  Post id.
	 */
	public static function enquiry_column( $col, $id ) {
		if ( 'amk_email' === $col ) {
			echo esc_html( get_post_meta( $id, '_amk_email', true ) );
		}
		if ( 'amk_flow' === $col ) {
			$cur = self::status_of( $id );
			echo '<span class="amk-status amk-status--' . esc_attr( $cur ) . '">' . esc_html( self::statuses()[ $cur ] ) . '</span>';
		}
		if ( 'amk_status' === $col ) {
			$s = get_post_meta( $id, '_amk_email_status', true );
			echo 'sent' === $s ? '<span class="amk-ok">' . esc_html__( 'Sent', 'amk-platform' ) . '</span>' : '<span class="amk-no">' . esc_html__( 'Failed', 'amk-platform' ) . '</span>';
		}
	}

	/**
	 * Subscriber columns.
	 *
	 * @param array $c Columns.
	 * @return array
	 */
	public static function subscriber_columns( $c ) {
		return array(
			'cb'       => $c['cb'],
			'title'    => __( 'Email', 'amk-platform' ),
			'amk_page' => __( 'Page', 'amk-platform' ),
			'date'     => __( 'Subscribed', 'amk-platform' ),
		);
	}

	/**
	 * Subscriber column values.
	 *
	 * @param string $col Column.
	 * @param int    $id  Post id.
	 */
	public static function subscriber_column( $col, $id ) {
		if ( 'amk_page' === $col ) {
			echo esc_html( wp_parse_url( (string) get_post_meta( $id, '_amk_page', true ), PHP_URL_PATH ) );
		}
	}

	/**
	 * Read-only row actions.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( in_array( $post->post_type, array( 'amk_enquiry', 'amk_subscriber' ), true ) ) {
			unset( $actions['inline hide-if-no-js'] );
			if ( isset( $actions['edit'] ) ) {
				$actions['edit'] = '<a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'View', 'amk-platform' ) . '</a>';
			}
		}
		return $actions;
	}

	/**
	 * Download CSV button on the Subscribers list.
	 *
	 * @param string $which top/bottom.
	 */
	public static function export_button( $which ) {
		$screen = get_current_screen();
		if ( 'top' === $which && $screen && 'edit-amk_subscriber' === $screen->id ) {
			echo '<div class="alignleft actions"><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amk_export_subscribers' ), 'amk_export_subscribers' ) ) . '">' . esc_html__( 'Download CSV', 'amk-platform' ) . '</a></div>';
		}
	}

	/**
	 * Subscribers CSV rows.
	 *
	 * @return array
	 */
	public static function subscriber_rows() {
		$rows = array();
		$ids  = get_posts(
			array(
				'post_type'      => 'amk_subscriber',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'ASC',
			)
		);
		foreach ( $ids as $id ) {
			$rows[] = array(
				get_post_meta( $id, '_amk_email', true ),
				get_the_date( 'Y-m-d H:i', $id ),
				get_post_meta( $id, '_amk_page', true ),
				get_post_meta( $id, '_amk_consent', true ),
			);
		}
		return $rows;
	}

	/**
	 * Export subscribers.
	 */
	public static function export_subscribers() {
		if ( ! current_user_can( 'manage_amk_inbox' ) || ! check_admin_referer( 'amk_export_subscribers' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		$csv = amk_build_csv( array( 'Email', 'Subscribed', 'Page', 'Consent' ), self::subscriber_rows() );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="amk-subscribers-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV escaped by amk_csv_cell.
		exit;
	}

	/**
	 * Delete enquiries older than the retention period.
	 *
	 * @return int Deleted.
	 */
	public static function retention_cleanup() {
		$days = (int) amk_setting( 'retention_days', 365 );
		if ( $days < 1 ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'amk_enquiry',
				'post_status'    => 'any',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'date_query'     => array( array( 'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ),
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		return count( $ids );
	}

	/**
	 * Email delivery page.
	 */
	public static function render_email_delivery() {
		if ( ! current_user_can( 'amk_email_delivery' ) ) {
			return;
		}
		$s     = AMK_Settings::all();
		$err   = get_option( 'amk_last_mail_error' );
		$smtp  = AMK_Emails::smtp_plugin();
		$notice = isset( $_GET['amk_msg'] ) ? sanitize_key( wp_unslash( $_GET['amk_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'Email delivery', 'amk-platform' ) . '</h1>';
		if ( 'test_ok' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Test email sent. Check the inbox (and the spam folder).', 'amk-platform' ) . '</p></div>';
		} elseif ( 'test_fail' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The test email could not be sent. See "Last mail error" below.', 'amk-platform' ) . '</p></div>';
		} elseif ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'amk-platform' ) . '</p></div>';
		}
		echo '<div class="amk-card"><h2>' . esc_html__( 'Delivery status', 'amk-platform' ) . '</h2><p>';
		if ( $smtp ) {
			/* translators: %s plugin name */
			echo '<span class="amk-ok">✓</span> ' . esc_html( sprintf( __( '%s is active. Make sure it is connected with Google sign-in (OAuth) or Microsoft 365 — not a password.', 'amk-platform' ), $smtp ) );
		} else {
			echo '<span class="amk-no">✗</span> ' . esc_html__( 'No SMTP plugin found. Emails are sent by the web server and often land in spam. Install the free "WP Mail SMTP" or "FluentSMTP" plugin and connect it with Google sign-in (OAuth) — do not use password SMTP.', 'amk-platform' );
		}
		echo '</p><p><strong>' . esc_html__( 'Last mail error:', 'amk-platform' ) . '</strong> ';
		echo $err ? esc_html( wp_date( 'j M Y H:i', (int) $err['time'] ) . ' — ' . $err['message'] ) : esc_html__( 'None recorded.', 'amk-platform' );
		echo '</p></div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-card">';
		wp_nonce_field( 'amk_save_email_delivery' );
		echo '<input type="hidden" name="action" value="amk_save_email_delivery"><h2>' . esc_html__( 'Settings', 'amk-platform' ) . '</h2><table class="form-table" role="presentation">';
		$rows = array(
			'enquiry_recipients' => array( __( 'Send enquiries to', 'amk-platform' ), __( 'One or more addresses, separated by commas. Empty = the public email in AMK Settings → Settings.', 'amk-platform' ), 'text' ),
			'from_name'          => array( __( 'From name', 'amk-platform' ), '', 'text' ),
			'from_email'         => array( __( 'From email', 'amk-platform' ), __( 'Use an address on your own domain (or the address your SMTP plugin is connected to). Empty = wordpress@yourdomain.', 'amk-platform' ), 'email' ),
		);
		foreach ( $rows as $k => $r ) {
			printf( '<tr><th><label for="amk-%1$s">%2$s</label></th><td><input type="%5$s" class="regular-text" id="amk-%1$s" name="%1$s" value="%3$s"><p class="description">%4$s</p></td></tr>', esc_attr( $k ), esc_html( $r[0] ), esc_attr( $s[ $k ] ), esc_html( $r[1] ), esc_attr( $r[2] ) );
		}
		echo '</table>';
		submit_button( __( 'Save', 'amk-platform' ) );
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-card">';
		wp_nonce_field( 'amk_test_email' );
		echo '<input type="hidden" name="action" value="amk_test_email"><h2>' . esc_html__( 'Send a test email', 'amk-platform' ) . '</h2>';
		echo '<p><label>' . esc_html__( 'Send to', 'amk-platform' ) . ' <input type="email" name="to" class="regular-text" value="' . esc_attr( implode( ',', AMK_Emails::default_recipients() ) ) . '"></label></p>';
		submit_button( __( 'Send test email', 'amk-platform' ), 'secondary' );
		echo '</form>';

		echo '<div class="amk-card"><h2>' . esc_html__( 'Subscribers', 'amk-platform' ) . '</h2><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=amk_export_subscribers' ), 'amk_export_subscribers' ) ) . '">' . esc_html__( 'Download subscribers CSV', 'amk-platform' ) . '</a></p></div>';
		echo '<div class="amk-card"><h2>' . esc_html__( 'How to set up reliable email (5 minutes)', 'amk-platform' ) . '</h2><ol>'
			. '<li>' . esc_html__( 'Plugins → Add New → search "WP Mail SMTP" (or "FluentSMTP") → Install → Activate.', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Choose the "Google / Gmail" mailer and follow the "Sign in with Google" steps (OAuth). Do not type your email password.', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Set the From email to the same Google address, then come back here and press "Send test email".', 'amk-platform' ) . '</li>'
			. '</ol></div></div>';
	}

	/**
	 * Save email delivery settings.
	 */
	public static function save_email_delivery() {
		if ( ! current_user_can( 'amk_email_delivery' ) || ! check_admin_referer( 'amk_save_email_delivery' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		$list = isset( $_POST['enquiry_recipients'] ) ? sanitize_text_field( wp_unslash( $_POST['enquiry_recipients'] ) ) : '';
		$list = implode( ', ', array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $list ) ) ) ) );
		AMK_Settings::update(
			array(
				'enquiry_recipients' => $list,
				'from_name'          => isset( $_POST['from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['from_name'] ) ) : '',
				'from_email'         => isset( $_POST['from_email'] ) ? sanitize_email( wp_unslash( $_POST['from_email'] ) ) : '',
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=amk-email&amk_msg=saved' ) );
		exit;
	}

	/**
	 * Send a test email.
	 */
	public static function send_test_email() {
		if ( ! current_user_can( 'amk_email_delivery' ) || ! check_admin_referer( 'amk_test_email' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		$to     = isset( $_POST['to'] ) ? array_filter( array_map( 'sanitize_email', explode( ',', sanitize_text_field( wp_unslash( $_POST['to'] ) ) ) ) ) : array();
		$result = AMK_Emails::send( $to, __( 'Test email from your website', 'amk-platform' ), '<p>' . esc_html__( 'Good news: your website can send email. Enquiries, feedback notifications and newsletter alerts will arrive like this one.', 'amk-platform' ) . '</p>' );
		if ( $result['ok'] ) {
			update_option( 'amk_test_email_ok', time(), false );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=amk-email&amk_msg=' . ( $result['ok'] ? 'test_ok' : 'test_fail' ) ) );
		exit;
	}
}
