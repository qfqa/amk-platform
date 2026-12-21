<?php
/**
 * AMK Settings → Settings (one option array, register_setting + sanitize callback).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class AMK_Settings {

	const OPTION = 'amk_settings';

	/**
	 * Cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'option_page_capability_amk_settings_group', array( __CLASS__, 'option_page_cap' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush_cache' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Reset the in-memory cache.
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * Default values (agency defaults for this project).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Business.
			'business_name'        => 'AMK English Tutoring',
			'tutor_name'           => 'Andrea',
			'site_domain'          => 'https://amkenglishtutoring.co.uk',
			'phone'                => '07515 533822',
			'email'                => 'amkenglishtutoring@gmail.co.uk',
			'reply_time'           => 'Usually within one working day',
			'booking_url'          => '',
			'cta_label'            => 'Book a free 15-minute discovery call',
			'google_review_url'    => '',
			'social_instagram'     => '',
			'social_facebook'      => '',
			'social_linkedin'      => '',
			// Header & footer.
			'topbar_on'            => '1',
			'topbar_label'         => 'New:',
			'topbar_text'          => 'Spring Term 2027 masterclasses — places now open',
			'topbar_link'          => 'amk:page:classes#masterclasses',
			'logo_id'              => 0,
			'footer_about'         => 'Live online GCSE English Language & Literature classes, taught by an AQA examiner.',
			'footer_copyright'     => 'AMK English Tutoring. All rights reserved.',
			'orogo_credit'         => '1',
			'global_header_footer' => '1',
			// Classes & timetable.
			'term_name'            => 'Spring Term 2027',
			'term_start'           => '2027-01-05',
			'term_end'             => '2027-03-27',
			'session_length'       => '60 minutes',
			'join_minutes_before'  => 15,
			// Learning.
			'free_resource_mode'   => 'checkout',
			'drive_popout'         => 'desktop',
			'custom_player'        => 'on',
			'drive_theatre'        => 'on',
			'drive_api_key'        => '',
			'bunny_token_key'      => '',
			'vimeo_token'          => '',
			'bunny_library_id'     => '',
			'bunny_api_key'        => '',
			// Watch tracking (1.2.0).
			'watch_min_pct'        => 90,
			'watch_lock_complete'  => '1',
			'watch_lock_next'      => '0',
			'watch_no_skip'        => '0',
			'watch_muted'          => '0',
			'watch_drive_manual'   => '0',
			// Quizzes (2.2.0).
			'quiz_pass_pct'        => 70,
			'folder_types'         => 'docx,pdf,jpg,png',
			'folder_max_mb'        => 10,
			'folder_path_outside'  => '',
			// Payments & subscriptions.
			'subscription_driver'  => 'wps',
			'grace_days'           => 0,
			'vat_registered'       => '0',
			'stripe_secret_key'    => '',
			'stripe_webhook_secret'=> '',
			'stripe_price_id'      => '',
			// Emails.
			'enquiry_recipients'   => '',
			'from_name'            => 'AMK English Tutoring',
			'from_email'           => '',
			'autoreply_on'         => '1',
			'newsletter_notify'    => '0',
			'notify_admin_upload'  => '1',
			'notify_new_enquiry'   => '1',
			'notify_new_member'    => '1',
			'notify_failed_payment' => '1',
			'notify_student_feedback' => '1',
			'notify_student_upload'   => '1',
			'notify_parent_feedback'  => '1',
			'notify_parent_consent'   => '1',
			'brand_woo_emails'     => '1',
			'retention_days'       => 365,
			// Troubleshooting.
			'google_fonts'         => '1',
			'editor_css'           => '1',
			'auto_content_updates' => '1',
			'disabled_groups'      => array(),
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Save some values (merged).
	 *
	 * @param array $values Values.
	 */
	public static function update( $values ) {
		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		update_option( self::OPTION, array_merge( $current, $values ) );
		self::flush_cache();
	}

	/**
	 * Widget groups that can be switched off in Troubleshooting.
	 *
	 * @return array
	 */
	public static function widget_groups() {
		return array(
			'layout'   => __( 'Header and Footer', 'amk-platform' ),
			'home'     => __( 'Home page widgets', 'amk-platform' ),
			'pages'    => __( 'Page widgets (heroes, cards, banners)', 'amk-platform' ),
			'classes'  => __( 'Classes, timetable and masterclasses', 'amk-platform' ),
			'learning' => __( 'Courses, lesson player and dashboard', 'amk-platform' ),
			'shop'     => __( 'Resources shop', 'amk-platform' ),
			'forms'    => __( 'Forms, login, newsletter, reviews and booking', 'amk-platform' ),
			'legal'    => __( 'Legal documents and help tabs', 'amk-platform' ),
		);
	}

	/**
	 * Field definitions per tab.
	 *
	 * @return array
	 */
	public static function fields() {
		$driver_opts = array(
			'wps'            => __( 'Subscriptions for WooCommerce by WP Swings (free plugin) — recommended', 'amk-platform' ),
			'stripe_billing' => __( 'Built-in Stripe Billing (no extra plugin, Stripe Billing fee per payment)', 'amk-platform' ),
		);
		return array(
			'business'      => array(
				'title'  => __( 'Business details', 'amk-platform' ),
				'fields' => array(
					'business_name'     => array( 'text', __( 'Business name', 'amk-platform' ) ),
					'tutor_name'        => array( 'text', __( 'Tutor first name (used in texts such as "Only you & Andrea")', 'amk-platform' ) ),
					'site_domain'       => array( 'url', __( 'Website address', 'amk-platform' ) ),
					'phone'             => array( 'text', __( 'Phone (shown as typed; links dial +44 automatically)', 'amk-platform' ) ),
					'email'             => array( 'email', __( 'Public email', 'amk-platform' ), __( 'Please confirm this address: Gmail addresses normally end in @gmail.com.', 'amk-platform' ) ),
					'reply_time'        => array( 'text', __( 'Reply time (Contact page)', 'amk-platform' ) ),
					'cta_label'         => array( 'text', __( 'Main call to action label', 'amk-platform' ) ),
					'booking_url'       => array( 'url', __( 'Booking link (Calendly / Microsoft Bookings)', 'amk-platform' ), __( 'Leave empty: discovery-call buttons open the Contact form with "Free discovery call" selected.', 'amk-platform' ) ),
					'google_review_url' => array( 'url', __( 'Google review link', 'amk-platform' ), __( 'Leave empty to hide the "Review us on Google" button.', 'amk-platform' ) ),
					'social_instagram'  => array( 'url', __( 'Instagram link', 'amk-platform' ) ),
					'social_facebook'   => array( 'url', __( 'Facebook link', 'amk-platform' ) ),
					'social_linkedin'   => array( 'url', __( 'LinkedIn link', 'amk-platform' ), __( 'Icons with an empty link are hidden from visitors.', 'amk-platform' ) ),
				),
			),
			'header_footer' => array(
				'title'  => __( 'Header and footer', 'amk-platform' ),
				'fields' => array(
					'topbar_on'            => array( 'checkbox', __( 'Show the top announcement bar', 'amk-platform' ) ),
					'topbar_label'         => array( 'text', __( 'Announcement label', 'amk-platform' ) ),
					'topbar_text'          => array( 'text', __( 'Announcement text', 'amk-platform' ) ),
					'topbar_link'          => array( 'text', __( 'Announcement link', 'amk-platform' ), __( 'A full link, or amk:page:classes#masterclasses to link to a site page.', 'amk-platform' ) ),
					'logo_id'              => array( 'media', __( 'Logo image (optional — the "A" monogram is used when empty)', 'amk-platform' ) ),
					'footer_about'         => array( 'textarea', __( 'Footer about text', 'amk-platform' ) ),
					'footer_copyright'     => array( 'text', __( 'Copyright text (the year is added automatically)', 'amk-platform' ) ),
					'orogo_credit'         => array( 'checkbox', __( 'Show "Designed & developed by OROGO ADVERTISING"', 'amk-platform' ) ),
					'global_header_footer' => array( 'checkbox', __( 'Use AMK header and footer on all non-Elementor pages (basket, checkout, my account, courses, lessons, 404, search)', 'amk-platform' ) ),
				),
			),
			'classes'       => array(
				'title'  => __( 'Classes and learning', 'amk-platform' ),
				'fields' => array(
					'term_name'           => array( 'text', __( 'Term name', 'amk-platform' ) ),
					'term_start'          => array( 'date', __( 'Term start', 'amk-platform' ) ),
					'term_end'            => array( 'date', __( 'Term end', 'amk-platform' ) ),
					'session_length'      => array( 'text', __( 'Session length', 'amk-platform' ) ),
					'join_minutes_before' => array( 'number', __( '"Join class" button appears this many minutes before the start', 'amk-platform' ) ),
					'free_resource_mode'  => array(
						'select',
						__( 'Free resources', 'amk-platform' ),
						'',
						array(
							'checkout' => __( 'Quick £0 checkout with email only (works for everyone, no account needed)', 'amk-platform' ),
							'direct'   => __( 'Direct download for logged-in free accounts (others use the quick checkout)', 'amk-platform' ),
						),
					),
					'folder_types'        => array( 'text', __( 'Private folder: allowed file types', 'amk-platform' ), __( 'Comma separated. Supported: docx, doc, pdf, jpg, jpeg, png, pptx, txt.', 'amk-platform' ) ),
					'folder_max_mb'       => array( 'number', __( 'Private folder: maximum file size (MB)', 'amk-platform' ) ),
					'folder_path_outside' => array( 'text', __( 'Private folder: storage path outside the web root (optional, advanced)', 'amk-platform' ), __( 'Example: /home/account/amk-private. Leave empty to use wp-content/uploads/amk-private (protected by .htaccess and index.php — see readme for the Nginx rule).', 'amk-platform' ) ),
				),
			),
			'video'         => array(
				'title'  => __( 'Video', 'amk-platform' ),
				'fields' => array(
					'custom_player'       => array(
						'select',
						__( 'AMK video player', 'amk-platform' ),
						__( 'One player for every lesson, in AMK colours: play, progress bar, time, volume, speed and full screen. Google Drive videos need the API key below; YouTube videos need nothing. If a video cannot play in the AMK player, the lesson switches to the Drive or YouTube player by itself and the reason is listed in AMK → Troubleshooting.', 'amk-platform' ),
						array(
							'on'  => __( 'On (recommended)', 'amk-platform' ),
							'off' => __( 'Off: always use the Drive / YouTube player', 'amk-platform' ),
						),
					),
					'drive_api_key'       => array( 'password', __( 'Google Drive API key', 'amk-platform' ), __( 'Without a key, Google Drive videos keep using the Drive player. How to create the key: see the steps below.', 'amk-platform' ) ),
					'drive_popout'        => array(
						'select',
						__( 'Hide Drive pop-out button', 'amk-platform' ),
						__( 'A transparent cover over the small pop-out button in the top-right corner of Google Drive videos. It covers nothing else: play, the progress bar and full screen always work. It does not stop anyone sharing a Drive link.', 'amk-platform' ),
						array(
							'desktop' => __( 'On computers only (recommended: phones show Drive\'s own mobile player)', 'amk-platform' ),
							'all'     => __( 'On computers, tablets and phones', 'amk-platform' ),
							'off'     => __( 'Never', 'amk-platform' ),
						),
					),
					'drive_theatre'       => array(
						'select',
						__( 'Mobile theatre mode for Drive', 'amk-platform' ),
						__( 'On phones and tablets (a touch screen up to 1024 px wide) a Drive lesson shows a picture with a large play button. A tap opens the video on a black full-screen layer, where Google\'s own Drive player is built at full size. ✕, the phone\'s Back button or Esc closes it. Computers, touch-screen laptops and desktop windows of any width keep the Drive player on the page, unchanged. YouTube and the AMK player are not affected.', 'amk-platform' ),
						array(
							'on'  => __( 'On (recommended)', 'amk-platform' ),
							'off' => __( 'Off: show the Drive player on the page on every device', 'amk-platform' ),
						),
					),
					'vimeo_token'         => array( 'password', __( 'Vimeo access token (optional)', 'amk-platform' ), __( 'Vimeo videos play in the AMK player without a token. The token is only used by "Check video" below, to read a video\'s privacy, download and embed settings. Administrators only; it is never sent to visitors.', 'amk-platform' ) ),
					'bunny_library_id'    => array( 'text', __( 'Bunny Stream library ID (optional)', 'amk-platform' ) ),
					'bunny_token_key'     => array( 'password', __( 'Bunny Stream token authentication key (optional, enables signed video links)', 'amk-platform' ) ),
					'bunny_api_key'       => array( 'password', __( 'Bunny Stream API key (optional)', 'amk-platform' ), __( 'Only used to read each Bunny video\'s length for watch tracking (Bunny → Stream → your library → API → API Key). Administrators only; never sent to visitors. Without it, the length is taken from the player or typed on the lesson.', 'amk-platform' ) ),
				),
			),
			'learning'      => array(
				'title'  => __( 'Learning', 'amk-platform' ),
				'fields' => array(
					'watch_min_pct'       => array( 'number', __( 'Minimum watched to complete a lesson (%)', 'amk-platform' ), __( 'Only the parts of the video really played count: skipping ahead does not, and watching a part again is not counted twice. Playback up to 2× speed counts. Default 90.', 'amk-platform' ) ),
					'watch_lock_complete' => array( 'checkbox', __( 'Lock "Mark complete" until the minimum is reached', 'amk-platform' ) ),
					'watch_lock_next'     => array( 'checkbox', __( 'Lock the next lesson until this lesson is complete', 'amk-platform' ) ),
					'watch_no_skip'       => array( 'checkbox', __( 'Stop students skipping ahead beyond the furthest point they have watched', 'amk-platform' ), __( 'AMK player and Bunny Stream only. Google Drive\'s own player cannot be controlled by the website.', 'amk-platform' ) ),
					'watch_muted'         => array( 'checkbox', __( 'Do not count a visit in which the video stayed muted (or at volume 0) the whole time', 'amk-platform' ) ),
					'watch_drive_manual'  => array( 'checkbox', __( 'Google Drive player: allow "Mark complete" without the minimum', 'amk-platform' ), __( 'Google Drive\'s own player does not tell the website what was played, so for those lessons only the time the lesson page was open and visible is counted, labelled "Estimated (Drive)". With this on, students can mark any Google Drive lesson complete themselves (the AMK player can fall back to Drive\'s own player at any time). Their watched time is still recorded and shown in the report.', 'amk-platform' ) ),
					'quiz_pass_pct'       => array( 'number', __( 'Quiz pass mark (%)', 'amk-platform' ), __( 'Used by every lesson quiz unless the lesson sets its own pass mark (AMK Studio → Courses & videos → a lesson → Quiz). Default 70.', 'amk-platform' ) ),
				),
			),
			'payments'      => array(
				'title'  => __( 'Payments and subscriptions', 'amk-platform' ),
				'fields' => array(
					'subscription_driver'   => array( 'select', __( 'Subscription system', 'amk-platform' ), '', $driver_opts ),
					'grace_days'            => array( 'number', __( 'Grace period after a failed or cancelled subscription (days)', 'amk-platform' ) ),
					'vat_registered'        => array( 'checkbox', __( 'The business is VAT registered (prices entered including VAT)', 'amk-platform' ) ),
					'stripe_secret_key'     => array( 'password', __( 'Stripe Billing only: secret key (sk_test_… / sk_live_…)', 'amk-platform' ) ),
					'stripe_webhook_secret' => array( 'password', __( 'Stripe Billing only: webhook signing secret (whsec_…)', 'amk-platform' ), sprintf( /* translators: %s webhook URL */ __( 'Webhook URL: %s', 'amk-platform' ), rest_url( 'amk/v1/stripe-webhook' ) ) ),
					'stripe_price_id'       => array( 'text', __( 'Stripe Billing only: recurring Price ID (price_…)', 'amk-platform' ) ),
				),
			),
			'emails'        => array(
				'title'  => __( 'Notifications', 'amk-platform' ),
				'fields' => array(
					'notify_new_enquiry'      => array( 'checkbox', __( 'Email me each new enquiry (enquiries are always kept in Messages)', 'amk-platform' ) ),
					'autoreply_on'            => array( 'checkbox', __( 'Send an automatic reply to people who send an enquiry', 'amk-platform' ) ),
					'newsletter_notify'       => array( 'checkbox', __( 'Email me for each new newsletter subscriber', 'amk-platform' ) ),
					'notify_admin_upload'     => array( 'checkbox', __( 'Email me when a student uploads a file', 'amk-platform' ) ),
					'notify_new_member'       => array( 'checkbox', __( 'Email me when someone becomes a member', 'amk-platform' ) ),
					'notify_failed_payment'   => array( 'checkbox', __( 'Email me when a membership payment fails', 'amk-platform' ) ),
					'notify_student_feedback' => array( 'checkbox', __( 'Email the student when I add feedback', 'amk-platform' ) ),
					'notify_student_upload'   => array( 'checkbox', __( 'Email the student when I add a file to their folder', 'amk-platform' ) ),
					'notify_parent_feedback'  => array( 'checkbox', __( 'Also email linked parents when I add feedback', 'amk-platform' ) ),
					'notify_parent_consent'   => array( 'checkbox', __( 'Email the parent/guardian when a student registers', 'amk-platform' ) ),
					'brand_woo_emails'        => array( 'checkbox', __( 'Use AMK colours in WooCommerce emails', 'amk-platform' ) ),
					'retention_days'          => array( 'number', __( 'Delete saved enquiries after this many days', 'amk-platform' ) ),
				),
			),
		);
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			'amk_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * The settings form may be saved by anyone with the AMK Settings capability.
	 *
	 * @return string
	 */
	public static function option_page_cap() {
		return 'manage_amk_settings';
	}

	/**
	 * Sanitize the submitted settings (only the tab that was posted changes).
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		if ( ! is_array( $input ) ) {
			return $current;
		}
		// Programmatic updates (AMK_Settings::update) pass already-clean full arrays.
		if ( empty( $input['_amk_tab'] ) ) {
			// A settings form must say which tab it saves; only code may save the whole array.
			if ( isset( $_POST['option_page'] ) && ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- options.php checked the nonce.
				return $current;
			}
			return $input;
		}
		$tab    = sanitize_key( $input['_amk_tab'] );
		$fields = self::fields();
		$out    = $current;

		if ( 'troubleshooting' === $tab ) {
			foreach ( array( 'google_fonts', 'editor_css', 'auto_content_updates' ) as $k ) {
				$out[ $k ] = empty( $input[ $k ] ) ? '0' : '1';
			}
			$groups                 = isset( $input['disabled_groups'] ) ? (array) $input['disabled_groups'] : array();
			$out['disabled_groups'] = array_values( array_intersect( array_map( 'sanitize_key', $groups ), array_keys( self::widget_groups() ) ) );
			return $out;
		}
		if ( ! isset( $fields[ $tab ] ) ) {
			return $current;
		}
		foreach ( $fields[ $tab ]['fields'] as $key => $def ) {
			$type = $def[0];
			$raw  = isset( $input[ $key ] ) ? $input[ $key ] : '';
			switch ( $type ) {
				case 'checkbox':
					$out[ $key ] = empty( $raw ) ? '0' : '1';
					break;
				case 'email':
					$out[ $key ] = sanitize_email( $raw );
					break;
				case 'url':
					$out[ $key ] = esc_url_raw( trim( $raw ) );
					break;
				case 'number':
					$out[ $key ] = max( 0, (int) $raw );
					break;
				case 'media':
					$out[ $key ] = absint( $raw );
					break;
				case 'textarea':
					$out[ $key ] = sanitize_textarea_field( $raw );
					break;
				case 'date':
					$out[ $key ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
					break;
				case 'select':
					$opts        = isset( $def[3] ) ? $def[3] : array();
					$out[ $key ] = array_key_exists( $raw, $opts ) ? $raw : ( isset( $current[ $key ] ) ? $current[ $key ] : '' );
					break;
				case 'password':
					// Secrets: administrators only. Empty field = keep the saved secret.
					if ( ! current_user_can( 'manage_options' ) ) {
						break;
					}
					$raw = trim( sanitize_text_field( $raw ) );
					if ( '' !== $raw ) {
						$out[ $key ] = $raw;
					}
					if ( ! empty( $input[ $key . '_clear' ] ) ) {
						$out[ $key ] = '';
					}
					break;
				default:
					$out[ $key ] = sanitize_text_field( $raw );
			}
		}
		if ( isset( $out['folder_types'] ) ) {
			$allowed             = array_keys( AMK_Storage::mime_map() );
			$types               = array_filter( array_map( 'trim', explode( ',', strtolower( $out['folder_types'] ) ) ) );
			$out['folder_types'] = implode( ',', array_intersect( $types, $allowed ) );
		}
		if ( isset( $out['quiz_pass_pct'] ) ) {
			$out['quiz_pass_pct'] = (int) $out['quiz_pass_pct'] ? min( 100, max( 1, (int) $out['quiz_pass_pct'] ) ) : 70;
		}
		if ( isset( $out['watch_min_pct'] ) ) {
			$out['watch_min_pct'] = (int) $out['watch_min_pct'] ? min( 100, max( 1, (int) $out['watch_min_pct'] ) ) : 90;
		}
		if ( isset( $out['folder_max_mb'] ) ) {
			$out['folder_max_mb'] = min( 100, max( 1, (int) $out['folder_max_mb'] ) );
		}
		return $out;
	}

	/**
	 * Render the Settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			return;
		}
		$fields = self::fields();
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'business'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $fields[ $tab ] ) ) {
			$tab = 'business';
		}
		$values = self::all();
		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'AMK Settings', 'amk-platform' ) . '</h1>';
		settings_errors();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $fields as $key => $group ) {
			printf(
				'<a class="nav-tab %1$s" href="%2$s">%3$s</a>',
				$key === $tab ? 'nav-tab-active' : '',
				esc_url( admin_url( 'admin.php?page=amk-settings&tab=' . $key ) ),
				esc_html( $group['title'] )
			);
		}
		echo '</nav><form method="post" action="options.php">';
		settings_fields( 'amk_settings_group' );
		echo '<input type="hidden" name="amk_settings[_amk_tab]" value="' . esc_attr( $tab ) . '">';
		echo '<table class="form-table" role="presentation">';
		foreach ( $fields[ $tab ]['fields'] as $key => $def ) {
			self::render_field( $key, $def, isset( $values[ $key ] ) ? $values[ $key ] : '' );
		}
		echo '</table>';
		submit_button();
		echo '</form>';
		if ( 'video' === $tab ) {
			self::render_video_help();
			self::render_vimeo_help();
		}
		if ( 'learning' === $tab ) {
			self::render_learning_help();
		}
		echo '</div>';
	}

	/**
	 * AMK Settings → Learning: how watch tracking works.
	 */
	private static function render_learning_help() {
		echo '<div class="amk-callout"><h2>' . esc_html__( 'How watch tracking works', 'amk-platform' ) . '</h2><ul class="ul-disc">'
			. '<li>' . esc_html__( 'For logged-in students the website records which seconds of each lesson video were really played. Skipping ahead does not count, watching a part again is not counted twice, and time only counts while the video plays and the page is on screen.', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Exact for the AMK player (YouTube, Vimeo, Google Drive with the API key) and Bunny Stream. Google Drive\'s own player (no API key, or on phones in the theatre) does not tell the website what was played: there only the time the page was open and visible is counted, always labelled "Estimated (Drive)".', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'A lesson needs its length to work out the percentage. Vimeo lengths are read automatically; YouTube lengths with the Google API key (with "YouTube Data API v3" switched on) or from the player; Bunny with the Bunny Stream API key; Google Drive lengths are typed on the lesson under "Video playback time". Video links shows the lessons that still need one.', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Each course can use its own rules: edit the course → Details.', 'amk-platform' ) . '</li>'
			. '<li>' . esc_html__( 'Reports: AMK Students → Progress. Linked parents see the same summary on their dashboard.', 'amk-platform' ) . '</li>'
			. '</ul></div>';
	}

	/**
	 * AMK Settings → Video: how to create the Google Drive API key, and the "Test key" box.
	 */
	private static function render_video_help() {
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		echo '<div class="amk-callout amk-key-help"><h2>' . esc_html__( 'How to create the Google Drive API key (about 5 minutes)', 'amk-platform' ) . '</h2><ol>';
		$steps = array(
			__( 'Open console.cloud.google.com and sign in with a Google account (the one that owns the videos is easiest).', 'amk-platform' ),
			__( 'Create a project: click the project list at the top → "New project" → name it, for example, "AMK website" → Create. Make sure the new project is selected.', 'amk-platform' ),
			__( 'Switch on the Drive API: menu → "APIs & Services" → "Library" → search for "Google Drive API" → open it → "Enable".', 'amk-platform' ),
			__( 'Create the key: "APIs & Services" → "Credentials" → "Create credentials" → "API key". Copy the key that appears (it starts with AIza).', 'amk-platform' ),
			/* translators: %s website host, e.g. amkenglishtutoring.co.uk */
			sprintf( __( 'Restrict the key (click the key\'s name, or "Edit API key"): under "Application restrictions" choose "Websites" and add %1$s/* and www.%1$s/*. Under "API restrictions" choose "Restrict key" and tick only "Google Drive API". Save. Changes can take up to 5 minutes.', 'amk-platform' ), $host ),
			__( 'Paste the key in the "Google Drive API key" field above, click "Save Changes", then press "Test key" below.', 'amk-platform' ),
			__( 'In Google Drive, every lesson video must be shared as "Anyone with the link – Viewer", and viewers must be allowed to download it (Share → ⚙ → tick "Viewers and commenters can see the option to download, print and copy"). Videos with downloading switched off keep using the Drive player.', 'amk-platform' ),
		);
		foreach ( $steps as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><p class="amk-key-note"><strong>' . esc_html__( 'Good to know:', 'amk-platform' ) . '</strong> ' . esc_html__( 'The key is part of the video address in the lesson page, so anyone who can watch a lesson can see it. That is normal for this kind of key: the website and API restrictions above stop it being used elsewhere. Anyone who can watch a lesson can also save the video file from the AMK player, as with most web videos, so for paid lessons Bunny Stream with token security is safer. Google also limits how often one file can be streamed: if a video gets very many plays in a short time, Google stops serving it for a while and the lesson switches to the Drive player by itself. MP4 files (H.264 video, AAC sound) play in every browser.', 'amk-platform' ) . '</p></div>';

		echo '<h2 id="amk-test-key">' . esc_html__( 'Test key', 'amk-platform' ) . '</h2>';
		$lessons = AMK_Player::drive_lessons();
		if ( ! $lessons ) {
			echo '<p>' . esc_html__( 'Add a Google Drive video to a lesson first (Courses → Video links); the test checks one lesson\'s video.', 'amk-platform' ) . '</p>';
			return;
		}
		echo '<div class="amk-key-test" data-amk-key-test data-nonce="' . esc_attr( wp_create_nonce( 'amk_drive_test' ) ) . '"><p><label for="amk-key-test-lesson">' . esc_html__( 'Check the video of this lesson:', 'amk-platform' ) . '</label> <select id="amk-key-test-lesson">';
		foreach ( $lessons as $l ) {
			echo '<option value="' . (int) $l->ID . '">' . esc_html( $l->post_title ) . '</option>';
		}
		echo '</select> <button type="button" class="button button-secondary" data-amk-key-test-run>' . esc_html__( 'Test key', 'amk-platform' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Uses the key typed in the field above, or the saved key when the field is empty.', 'amk-platform' ) . '</p>';
		echo '<div class="amk-key-test__result" data-amk-key-test-result aria-live="polite"></div></div>';
	}

	/**
	 * AMK Settings → Video: the Vimeo steps, what each plan can hide, and "Check video" (1.1.0).
	 */
	private static function render_vimeo_help() {
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		echo '<div class="amk-callout amk-key-help" id="amk-vimeo-help"><h2>' . esc_html__( 'Vimeo', 'amk-platform' ) . '</h2>';
		echo '<p>' . esc_html__( 'Paste a Vimeo link (vimeo.com/123456789, an unlisted link vimeo.com/123456789/abcdef1234, player.vimeo.com/video/…?h=…) or the whole embed code on the Video links screen or the lesson screen. It shows "Detected: Vimeo". Vimeo lessons always play in the AMK player: students see only the AMK controls (play, ±10 seconds, progress bar, time, volume, speed, captions when the video has them, full screen), never Vimeo\'s, and nothing in the player leads to vimeo.com. The video number is not in the lesson page: the player asks the website for it, and only people who may watch the lesson get it.', 'amk-platform' ) . '</p>';
		echo '<h3>' . esc_html__( 'Settings to choose in Vimeo for each lesson video', 'amk-platform' ) . '</h3><ol>';
		$steps = array(
			__( 'Privacy: "Embed only" (best: the video plays only where it is embedded, not on vimeo.com; formerly "Hide from Vimeo") or "Unlisted" (only people with the link). Both need a paid plan. On the Free plan only "Public" can play on a website. Not "Private" or a password: those cannot play for students.', 'amk-platform' ),
			/* translators: %s website host */
			sprintf( __( 'Privacy → "Where can this video be embedded?": "Specific domains" with %s (Core and higher: other websites then cannot show it), otherwise "Anywhere".', 'amk-platform' ), $host ),
			__( 'Downloads: off.', 'amk-platform' ),
			__( 'Appearance → Embed (paid plans): switch off the title, byline (owner\'s name) and portrait (owner\'s picture), Like, Watch later, Share and Embed, the Vimeo logo (Professional and higher), and choose an end screen with nothing after the video ("Empty" or "Loop"). The AMK player also hides the title, name and picture itself on every plan.', 'amk-platform' ),
			__( 'Captions: open the video in your Vimeo Library → Languages → + → upload a WebVTT or SRT file and switch it on. The CC button then appears in the AMK player by itself.', 'amk-platform' ),
		);
		foreach ( $steps as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><h3>' . esc_html__( 'Set it once for every upload: an embed preset', 'amk-platform' ) . '</h3><ol>';
		$preset = array(
			__( 'In Vimeo click your profile picture → Settings → Videos → "Embed presets" → "+ Add new preset".', 'amk-platform' ),
			__( 'Choose the settings above (no title, byline, portrait, Like, Watch later, Share, Embed or logo; an empty end screen), name it, for example, "AMK lessons" and save. Tick "Also apply to all existing videos" to change the videos you already have.', 'amk-platform' ),
			__( 'Make it the default preset so new uploads get it, or pick it per video: open the video → Appearance → Embed tab → "Embed preset" → "AMK lessons" → Save.', 'amk-platform' ),
			__( 'Presets exist on every Vimeo account, but the options in them depend on the plan: on the Free plan most of them cannot be changed.', 'amk-platform' ),
		);
		foreach ( $preset as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><h3>' . esc_html__( 'Free and paid Vimeo plans', 'amk-platform' ) . '</h3><ul>';
		$plans = array(
			__( 'Every plan: the AMK player hides the title, owner\'s name and picture, and uses its own controls. Students cannot tap anything of Vimeo\'s.', 'amk-platform' ),
			__( 'Free plan: Vimeo ignores the request to hide its own controls, Like, Watch later, Share and logo. The AMK player crops Vimeo\'s player and covers it so none of them can be tapped, but parts can show for a moment while the video loads. The video must be "Public" (on the Free plan "Private" cannot be embedded), so it is on your Vimeo profile, in search results and in Vimeo\'s "More videos" list, where anyone can find it. "Specific domains" is not available.', 'amk-platform' ),
			__( 'Creator, Core, Professional, Studio and Enterprise: Vimeo\'s own controls and buttons can be hidden (the AMK player asks for this). "Specific domains" needs Core or higher.', 'amk-platform' ),
			__( 'Professional, Studio and Enterprise: the Vimeo logo can be hidden too.', 'amk-platform' ),
		);
		foreach ( $plans as $p ) {
			echo '<li>' . esc_html( $p ) . '</li>';
		}
		echo '</ul><h3>' . esc_html__( 'Optional: the access token for "Check video"', 'amk-platform' ) . '</h3><ol>';
		$token = array(
			__( 'Sign in at developer.vimeo.com with the Vimeo account that owns the videos → "My apps" → "Create an app" (any name, for example "AMK website check").', 'amk-platform' ),
			__( 'In the app → "Generate an access token" → "Authenticated (you)" → tick the scopes "Public" and "Private" only → Generate. Copy the token.', 'amk-platform' ),
			__( 'Paste it in "Vimeo access token" above and save. The website only reads with it; it never changes your videos.', 'amk-platform' ),
		);
		foreach ( $token as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol></div>';
		echo '<h2 id="amk-vimeo-check">' . esc_html__( 'Check video (Vimeo)', 'amk-platform' ) . '</h2>';
		$lessons = AMK_Player::vimeo_lessons();
		if ( ! $lessons ) {
			echo '<p>' . esc_html__( 'Add a Vimeo video to a lesson first (Courses → Video links); the check reads one lesson\'s video.', 'amk-platform' ) . '</p>';
			return;
		}
		echo '<div class="amk-key-test" data-amk-vimeo-test data-nonce="' . esc_attr( wp_create_nonce( 'amk_vimeo_test' ) ) . '"><p><label for="amk-vimeo-test-lesson">' . esc_html__( 'Check the video of this lesson:', 'amk-platform' ) . '</label> <select id="amk-vimeo-test-lesson">';
		foreach ( $lessons as $l ) {
			echo '<option value="' . (int) $l->ID . '">' . esc_html( $l->post_title ) . '</option>';
		}
		echo '</select> <button type="button" class="button button-secondary" data-amk-vimeo-test-run>' . esc_html__( 'Check video', 'amk-platform' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Without a token it checks that Vimeo lets the video play on this website and which plan it is on. With a token (typed above, or saved) it also checks privacy, downloads and Vimeo\'s embed buttons and logo.', 'amk-platform' ) . '</p>';
		echo '<div class="amk-key-test__result" data-amk-vimeo-test-result aria-live="polite"></div></div>';
	}

	/**
	 * Render one field row.
	 *
	 * @param string $key   Key.
	 * @param array  $def   Definition.
	 * @param mixed  $value Value.
	 */
	private static function render_field( $key, $def, $value ) {
		$type  = $def[0];
		$label = $def[1];
		$help  = isset( $def[2] ) ? $def[2] : '';
		$name  = self::OPTION . '[' . $key . ']';
		$id    = 'amk-' . $key;
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		switch ( $type ) {
			case 'checkbox':
				printf( '<input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s>', esc_attr( $id ), esc_attr( $name ), checked( '1', (string) $value, false ) );
				break;
			case 'textarea':
				printf( '<textarea id="%1$s" name="%2$s" rows="3" class="large-text">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
				break;
			case 'select':
				printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $def[3] as $k => $l ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $k ), selected( $k, $value, false ), esc_html( $l ) );
				}
				echo '</select>';
				break;
			case 'password':
				if ( ! current_user_can( 'manage_options' ) ) {
					echo '<em>' . esc_html( $value ? __( 'Saved. Only an administrator can see or change this.', 'amk-platform' ) : __( 'Not set. Only an administrator can set this.', 'amk-platform' ) ) . '</em>';
					break;
				}
				printf( '<input type="password" id="%1$s" name="%2$s" value="" class="regular-text" autocomplete="new-password" placeholder="%3$s">', esc_attr( $id ), esc_attr( $name ), $value ? esc_attr__( 'Saved — leave empty to keep', 'amk-platform' ) : '' );
				if ( $value ) {
					printf( ' <label><input type="checkbox" name="%1$s" value="1"> %2$s</label>', esc_attr( self::OPTION . '[' . $key . '_clear]' ), esc_html__( 'Remove saved value', 'amk-platform' ) );
				}
				break;
			case 'media':
				printf( '<input type="number" min="0" id="%1$s" name="%2$s" value="%3$s" class="small-text"> ', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				echo '<button type="button" class="button amk-media-pick" data-target="' . esc_attr( $id ) . '">' . esc_html__( 'Choose image', 'amk-platform' ) . '</button> ';
				if ( $value ) {
					echo wp_get_attachment_image( (int) $value, 'thumbnail', false, array( 'style' => 'vertical-align:middle;max-height:48px;width:auto' ) );
				}
				break;
			default:
				$input_type = in_array( $type, array( 'email', 'url', 'number', 'date' ), true ) ? $type : 'text';
				printf( '<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text">', esc_attr( $input_type ), esc_attr( $id ), esc_attr( $name ), esc_attr( is_array( $value ) ? '' : $value ) );
		}
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Troubleshooting screen.
	 */
	public static function render_troubleshooting() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			return;
		}
		$v = self::all();
		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'AMK Troubleshooting', 'amk-platform' ) . '</h1>';
		settings_errors();
		echo '<p>' . esc_html__( 'If the Elementor editor becomes slow or freezes, switch off widget groups here one by one to find the cause — no need to deactivate the plugin. Switched-off widgets disappear from the editor and render nothing on the site.', 'amk-platform' ) . '</p>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'amk_settings_group' );
		echo '<input type="hidden" name="amk_settings[_amk_tab]" value="troubleshooting"><table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Switch off widget groups', 'amk-platform' ) . '</th><td><fieldset>';
		foreach ( self::widget_groups() as $k => $label ) {
			printf(
				'<label style="display:block;margin-bottom:6px"><input type="checkbox" name="amk_settings[disabled_groups][]" value="%1$s" %2$s> %3$s</label>',
				esc_attr( $k ),
				checked( in_array( $k, (array) $v['disabled_groups'], true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset></td></tr>';
		$switches = array(
			'editor_css'           => __( 'Load AMK front-end styles inside the Elementor editor', 'amk-platform' ),
			'google_fonts'         => __( 'Load Fraunces and Inter from Google Fonts (switch off if your theme loads them)', 'amk-platform' ),
			'auto_content_updates' => __( 'Automatic content updates after a plugin update (only changes text you never edited)', 'amk-platform' ),
		);
		foreach ( $switches as $k => $label ) {
			printf(
				'<tr><th scope="row">%3$s</th><td><label><input type="checkbox" name="amk_settings[%1$s]" value="1" %2$s> %4$s</label></td></tr>',
				esc_attr( $k ),
				checked( '1', (string) $v[ $k ], false ),
				esc_html( $label ),
				esc_html__( 'On', 'amk-platform' )
			);
		}
		echo '</table>';
		submit_button();
		echo '</form>';
		AMK_Content_Updates::render_admin_box();
		AMK_Player::render_log();
		echo '<h2>' . esc_html__( 'System check', 'amk-platform' ) . '</h2><table class="widefat striped" style="max-width:760px"><tbody>';
		$checks = array(
			'WordPress'              => get_bloginfo( 'version' ),
			'PHP'                    => PHP_VERSION,
			'Elementor'              => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : __( 'Not active', 'amk-platform' ),
			'WooCommerce'            => defined( 'WC_VERSION' ) ? WC_VERSION : __( 'Not active', 'amk-platform' ),
			'Subscription system'    => AMK_Subscriptions::driver()->label() . ( AMK_Subscriptions::driver()->is_available() ? '' : ' — ' . __( 'not available', 'amk-platform' ) ),
			'Private folder storage' => AMK_Storage::is_protected() ? __( 'Protected', 'amk-platform' ) : __( 'Check: protection files missing', 'amk-platform' ),
			'Daily tasks (cron)'     => wp_next_scheduled( 'amk_daily' ) ? __( 'Scheduled', 'amk-platform' ) : __( 'Not scheduled', 'amk-platform' ),
		);
		foreach ( $checks as $k => $val ) {
			echo '<tr><th style="width:240px">' . esc_html( $k ) . '</th><td>' . esc_html( $val ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Is a widget group switched off?
	 *
	 * @param string $group Group key.
	 * @return bool
	 */
	public static function group_disabled( $group ) {
		return in_array( $group, (array) amk_setting( 'disabled_groups', array() ), true );
	}
}
