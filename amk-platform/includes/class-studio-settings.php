<?php
/**
 * AMK Studio REST API: Settings (2.4.0).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/*
 * Guided cards over the existing settings: payments (status and links), feature
 * switches, video services (with tests), learning rules, email (sender, who gets
 * emails, notifications, test email), Site Manager users (administrators only)
 * and the Studio profile (name and photo). Also the first-login tour flag.
 *
 * Every route uses AMK_Studio_API::perm(): logged in, REST nonce, the capability
 * (manage_amk_settings; manage_options for users and secrets), rate limit on changes.
 * Secrets (API keys, tokens) are never sent to the browser: only whether one is saved.
 */

/**
 * Settings for AMK Studio.
 */
class AMK_Studio_Settings {

	const CAP       = 'manage_amk_settings';
	const TOUR_META = 'amk_studio_tour';
	const PHOTO     = 'amk_studio_photo';
	const NOTIFY    = array( 'notify_new_enquiry', 'notify_admin_upload', 'notify_new_member', 'notify_failed_payment', 'newsletter_notify', 'autoreply_on' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'amk_student_granted', array( __CLASS__, 'new_member_email' ), 20 );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'failed_payment_email' ), 20 );
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		$r   = WP_REST_Server::READABLE;
		$w   = WP_REST_Server::CREATABLE;
		$d   = WP_REST_Server::DELETABLE;
		$map = array(
			array( '/settings', $r, 'overview', self::CAP, '' ),
			array( '/settings/features', $w, 'save_features', self::CAP, 'write' ),
			array( '/settings/features/launch', $w, 'launch', self::CAP, 'write' ),
			array( '/settings/video', $w, 'save_video', 'manage_options', 'write' ),
			array( '/settings/video/test/(?P<service>drive|youtube|vimeo|bunny)', $w, 'test_video', self::CAP, 'check' ),
			array( '/settings/learning', $w, 'save_learning', self::CAP, 'write' ),
			array( '/settings/email', $w, 'save_email', self::CAP, 'write' ),
			array( '/settings/email/test', $w, 'test_email', self::CAP, 'upload' ),
			array( '/settings/managers', $w, 'add_manager', 'manage_options', 'upload' ),
			array( '/settings/managers/(?P<id>\d+)', $d, 'remove_manager', 'manage_options', 'write' ),
			array( '/settings/profile', $w, 'save_profile', 'amk_studio', 'upload' ),
			array( '/settings/profile/photo', $d, 'remove_photo', 'amk_studio', 'write' ),
			array( '/settings/tour', $w, 'save_tour', 'amk_studio', 'write' ),
		);
		foreach ( $map as $m ) {
			register_rest_route(
				AMK_Studio_API::NS,
				$m[0],
				array(
					'methods'             => $m[1],
					'callback'            => array( __CLASS__, $m[2] ),
					'permission_callback' => AMK_Studio_API::perm( $m[3], $m[4] ),
				)
			);
		}
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------- */

	/**
	 * The membership plan sold by the Join buttons: name and price text.
	 *
	 * @return array|null
	 */
	private static function main_plan() {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$p = wc_get_product( (int) get_option( 'amk_membership_product' ) );
		if ( ! $p ) {
			return null;
		}
		return array(
			'name'  => html_entity_decode( wp_strip_all_tags( $p->get_name() ), ENT_QUOTES, 'UTF-8' ),
			'price' => '' === (string) $p->get_price() ? '' : '£' . number_format( (float) $p->get_price(), 2 ),
		);
	}

	/**
	 * How many lessons use a video service.
	 *
	 * @param string $provider drive|youtube|vimeo|bunny.
	 * @return int[] Lesson ids (up to 200).
	 */
	private static function lessons_of( $provider ) {
		return get_posts(
			array(
				'post_type'      => 'amk_lesson',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'AND',
					array(
						'key'   => '_amk_video_provider',
						'value' => $provider,
					),
					array(
						'key'     => '_amk_video',
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);
	}

	/**
	 * Saved check results for a service (last test).
	 *
	 * @param string $service Service.
	 * @return array|null
	 */
	private static function last_test( $service ) {
		$all = get_option( 'amk_studio_video_tests', array() );
		return is_array( $all ) && isset( $all[ $service ] ) && is_array( $all[ $service ] ) ? $all[ $service ] : null;
	}

	/**
	 * GET /settings: every card with its status.
	 *
	 * @return WP_REST_Response
	 */
	public static function overview() {
		$admin = current_user_can( 'manage_options' );
		$set   = AMK_Settings::all();
		$woo   = class_exists( 'WooCommerce' );

		// Payments.
		$stripe = $woo && AMK_Setup::stripe_ready();
		$paypal = $woo && AMK_Setup::paypal_ready();
		$plan   = $woo ? self::main_plan() : null;

		// Feature switches.
		$stored   = AMK_Features::stored();
		$features = array();
		foreach ( AMK_Features::defs() as $k => $d ) {
			$features[] = array(
				'key'   => $k,
				'label' => $d[0],
				'desc'  => $d[1],
				'on'    => AMK_Features::on( $k ),
				'msg'   => isset( $stored['msg'][ $k ] ) && '' !== $stored['msg'][ $k ] ? (string) $stored['msg'][ $k ] : $d[2],
			);
		}

		// Video services.
		$video = array();
		foreach ( array(
			'drive'   => array( __( 'Google Drive', 'amk-platform' ), '' !== trim( (string) $set['drive_api_key'] ) ),
			'youtube' => array( __( 'YouTube', 'amk-platform' ), true ),
			'vimeo'   => array( __( 'Vimeo', 'amk-platform' ), '' !== trim( (string) $set['vimeo_token'] ) ),
			'bunny'   => array( __( 'Bunny Stream', 'amk-platform' ), '' !== trim( (string) $set['bunny_library_id'] ) && '' !== trim( (string) $set['bunny_api_key'] ) ),
		) as $k => $v ) {
			$video[] = array(
				'key'     => $k,
				'label'   => $v[0],
				'keySaved' => $v[1],
				'lessons' => count( self::lessons_of( $k ) ),
				'last'    => self::last_test( $k ),
			);
		}

		// Email.
		$from   = AMK_Emails::from();
		$notify = array();
		foreach ( self::NOTIFY as $k ) {
			$notify[ $k ] = amk_setting_on( $k );
		}

		$users = null;
		if ( $admin ) {
			$users = array();
			foreach ( get_users( array( 'role' => AMK_Caps::ROLE, 'orderby' => 'display_name', 'number' => 50 ) ) as $u ) {
				$users[] = array(
					'id'    => (int) $u->ID,
					'name'  => $u->display_name,
					'email' => $u->user_email,
					'self'  => get_current_user_id() === (int) $u->ID,
				);
			}
		}

		$me = wp_get_current_user();
		return rest_ensure_response(
			array(
				'admin'    => $admin,
				'woo'      => $woo,
				'payments' => array(
					'stripe' => $stripe,
					'paypal' => $paypal,
					'plan'   => $plan,
					'done'   => $stripe || $paypal,
				),
				'features' => array(
					'list'  => $features,
					'off'   => count( array_filter( $features, fn( $f ) => ! $f['on'] ) ),
					'admin' => $admin ? esc_url_raw( admin_url( 'admin.php?page=amk-features' ) ) : '',
				),
				'video'    => array(
					'list' => $video,
					'mux'  => false,
				),
				'learning' => array(
					'watchPct'     => (int) $set['watch_min_pct'],
					'lockComplete' => '1' === (string) $set['watch_lock_complete'],
					'lockNext'     => '1' === (string) $set['watch_lock_next'],
					'quizPass'     => (int) $set['quiz_pass_pct'],
				),
				'email'    => array(
					'fromName'   => (string) $set['from_name'],
					'fromEmail'  => (string) $set['from_email'],
					'sender'     => $from['email'],
					'recipients' => (string) $set['enquiry_recipients'],
					'sendsTo'    => implode( ', ', AMK_Emails::default_recipients() ),
					'notify'     => $notify,
					'lastTest'   => (int) get_option( 'amk_test_email_ok', 0 ) ? wp_date( 'j F Y, H:i', (int) get_option( 'amk_test_email_ok' ) ) : '',
					'smtp'       => (string) AMK_Emails::smtp_plugin(),
				),
				'users'    => $users,
				'profile'  => array(
					'name'  => $me->display_name,
					'email' => $me->user_email,
					'photo' => self::photo_url( $me->ID ),
				),
			)
		);
	}

	/**
	 * The Studio photo of a user, if any.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public static function photo_url( $user_id ) {
		$id = (int) get_user_meta( $user_id, self::PHOTO, true );
		if ( ! $id ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $id, 'thumbnail' );
		return $src ? (string) $src[0] : '';
	}

	/* ---------------------------------------------------------------------
	 * Saving
	 * ------------------------------------------------------------------- */

	/**
	 * POST /settings/features: { on: { key: bool }, msg: { key: text } }.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_features( $req ) {
		$defs  = AMK_Features::defs();
		$on    = (array) $req->get_param( 'on' );
		$msg   = (array) $req->get_param( 'msg' );
		$value = AMK_Features::stored();
		foreach ( $defs as $k => $d ) {
			if ( array_key_exists( $k, $on ) ) {
				$value['on'][ $k ] = rest_sanitize_boolean( $on[ $k ] );
			} elseif ( ! array_key_exists( $k, $value['on'] ) ) {
				$value['on'][ $k ] = true;
			}
			if ( array_key_exists( $k, $msg ) ) {
				$m = sanitize_text_field( (string) $msg[ $k ] );
				if ( mb_strlen( $m ) > 200 ) {
					return AMK_Studio_API::invalid( 'msg.' . $k, __( 'Keep the message under 200 characters.', 'amk-platform' ) );
				}
				$value['msg'][ $k ] = ( $m === $d[2] ) ? '' : $m;
			}
		}
		AMK_Features::update( $value );
		return self::overview();
	}

	/**
	 * POST /settings/features/launch: every switch on.
	 *
	 * @return WP_REST_Response
	 */
	public static function launch() {
		AMK_Features::launch_all();
		return self::overview();
	}

	/**
	 * POST /settings/video (administrators): keys and tokens. An empty value keeps the saved one;
	 * clear: [keys] removes them.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_video( $req ) {
		$vals = array();
		foreach ( array(
			'driveKey'      => array( 'drive_api_key', '/^[A-Za-z0-9_\-]{20,80}$/', __( 'A Google API key is one word of letters, numbers, - and _ (it usually starts with AIza).', 'amk-platform' ) ),
			'vimeoToken'    => array( 'vimeo_token', '/^[A-Za-z0-9]{20,80}$/', __( 'A Vimeo token is one word of letters and numbers. Copy it again from your Vimeo app page.', 'amk-platform' ) ),
			'bunnyLibrary'  => array( 'bunny_library_id', '/^\d{1,12}$/', __( 'The Bunny library ID is a number, e.g. 123456.', 'amk-platform' ) ),
			'bunnyKey'      => array( 'bunny_api_key', '/^[A-Za-z0-9\-]{20,80}$/', __( 'Copy the API key again from Bunny Stream → your library → API.', 'amk-platform' ) ),
			'bunnyTokenKey' => array( 'bunny_token_key', '/^[A-Za-z0-9\-]{10,80}$/', __( 'Copy the token authentication key again from Bunny Stream → your library → Security.', 'amk-platform' ) ),
		) as $field => $def ) {
			$raw = trim( sanitize_text_field( (string) $req->get_param( $field ) ) );
			if ( '' === $raw ) {
				continue;
			}
			if ( ! preg_match( $def[1], $raw ) ) {
				return AMK_Studio_API::invalid( $field, $def[2] );
			}
			$vals[ $def[0] ] = $raw;
		}
		$keys = array( 'driveKey' => 'drive_api_key', 'vimeoToken' => 'vimeo_token', 'bunnyLibrary' => 'bunny_library_id', 'bunnyKey' => 'bunny_api_key', 'bunnyTokenKey' => 'bunny_token_key' );
		foreach ( (array) $req->get_param( 'clear' ) as $c ) {
			if ( isset( $keys[ $c ] ) ) {
				$vals[ $keys[ $c ] ] = '';
			}
		}
		if ( $vals ) {
			AMK_Settings::update( $vals );
			$tests = get_option( 'amk_studio_video_tests', array() );
			$tests = is_array( $tests ) ? $tests : array();
			foreach ( array( 'drive' => 'drive_api_key', 'vimeo' => 'vimeo_token', 'bunny' => 'bunny_api_key' ) as $svc => $k ) {
				if ( array_key_exists( $k, $vals ) ) {
					unset( $tests[ $svc ] );
				}
			}
			update_option( 'amk_studio_video_tests', $tests, false );
		}
		return self::overview();
	}

	/**
	 * POST /settings/video/test/{service}: checks one lesson's video with the saved key.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function test_video( $req ) {
		$svc     = (string) $req['service'];
		$lessons = self::lessons_of( $svc );
		$lesson  = $lessons ? (int) $lessons[0] : 0;
		$title   = $lesson ? html_entity_decode( get_the_title( $lesson ), ENT_QUOTES, 'UTF-8' ) : '';
		$res     = array(
			'ok'     => false,
			'title'  => '',
			'detail' => '',
			'lesson' => $title,
			'time'   => wp_date( 'j F Y, H:i' ),
		);
		if ( 'drive' === $svc ) {
			if ( '' === AMK_Player::key() ) {
				$res['title']  = __( 'No Google Drive API key is saved yet.', 'amk-platform' );
				$res['detail'] = __( 'Videos still play in the Google Drive player. With a key they play in the AMK player.', 'amk-platform' );
			} elseif ( ! $lesson ) {
				$res['title']  = __( 'The key is saved, but no lesson has a Google Drive video to test it with.', 'amk-platform' );
				$res['detail'] = __( 'Add a Drive video to a lesson, then test again.', 'amk-platform' );
			} else {
				$r            = AMK_Player::check( $lesson, null, true );
				$res['ok']    = 'custom' === $r['status'];
				$key_level    = in_array( $r['code'], array( 'key_invalid', 'key_missing', 'referrer_blocked', 'api_blocked', 'api_disabled' ), true );
				$res['title'] = $res['ok'] ? __( 'The key works.', 'amk-platform' ) : ( $key_level ? __( 'The key does not work yet.', 'amk-platform' ) : __( 'The key works, but this video cannot use the AMK player.', 'amk-platform' ) );
				$res['detail'] = $res['ok'] ? __( 'Google let the AMK player read this lesson\'s video.', 'amk-platform' ) : (string) $r['message'];
			}
		} elseif ( 'vimeo' === $svc ) {
			if ( ! $lesson ) {
				$res['title']  = __( 'No lesson has a Vimeo video to test with.', 'amk-platform' );
				$res['detail'] = __( 'Add a Vimeo link to a lesson, then test again.', 'amk-platform' );
			} else {
				$r             = AMK_Player::vimeo_check( $lesson, null, true );
				$res['ok']     = 'fail' !== $r['status'];
				$res['title']  = 'ok' === $r['status'] ? __( 'This video is ready for the AMK player.', 'amk-platform' ) : ( 'warn' === $r['status'] ? __( 'This video plays in the AMK player. Please read the notes.', 'amk-platform' ) : __( 'This video cannot play on the website yet.', 'amk-platform' ) );
				$res['detail'] = implode( ' ', array_map( fn( $i ) => wp_strip_all_tags( (string) $i[1] ), array_slice( (array) $r['items'], 0, 3 ) ) );
			}
		} elseif ( 'youtube' === $svc ) {
			$bad = 0;
			foreach ( $lessons as $l ) {
				$n    = AMK_Video::normalise( 'youtube', (string) get_post_meta( $l, '_amk_video', true ) );
				$bad += '' !== $n['error'] ? 1 : 0;
			}
			$res['ok']     = 0 === $bad;
			$res['lesson'] = '';
			if ( ! $lessons ) {
				$res['title']  = __( 'YouTube needs no key. No lesson uses a YouTube video yet.', 'amk-platform' );
				$res['detail'] = __( 'Paste a YouTube link in a lesson and it plays on the website.', 'amk-platform' );
			} else {
				/* translators: %d: number of lessons */
				$res['title']  = $bad ? sprintf( _n( '%d YouTube link needs checking.', '%d YouTube links need checking.', $bad, 'amk-platform' ), $bad ) : __( 'YouTube needs no key. Every YouTube link is in a form the player understands.', 'amk-platform' );
				$res['detail'] = $bad ? __( 'Open Courses & videos and paste those links again.', 'amk-platform' ) : __( 'The video must be Public or Unlisted on YouTube to play.', 'amk-platform' );
			}
		} else {
			$set = AMK_Settings::all();
			if ( '' === trim( (string) $set['bunny_api_key'] ) || '' === trim( (string) $set['bunny_library_id'] ) ) {
				$res['title']  = __( 'Bunny Stream is not connected.', 'amk-platform' );
				$res['detail'] = __( 'An administrator adds the library ID and API key. Bunny is only needed if your videos are stored there.', 'amk-platform' );
			} elseif ( ! $lesson ) {
				$res['title']  = __( 'Bunny is connected, but no lesson has a Bunny video to test with.', 'amk-platform' );
			} else {
				$b             = AMK_Video::parse_bunny( (string) get_post_meta( $lesson, '_amk_video', true ) );
				$len           = AMK_Watch::bunny_duration( $b['library'], $b['id'] );
				$res['ok']     = $len > 0;
				$res['title']  = $res['ok'] ? __( 'Bunny answered: the key works.', 'amk-platform' ) : __( 'Bunny did not answer with this key.', 'amk-platform' );
				$res['detail'] = $res['ok'] ? '' : __( 'Check the library ID and API key in Bunny Stream → your library → API.', 'amk-platform' );
			}
		}
		$all         = get_option( 'amk_studio_video_tests', array() );
		$all         = is_array( $all ) ? $all : array();
		$all[ $svc ] = $res;
		update_option( 'amk_studio_video_tests', $all, false );
		return rest_ensure_response( $res );
	}

	/**
	 * POST /settings/learning.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_learning( $req ) {
		$vals = array();
		foreach ( array( 'watchPct' => 'watch_min_pct', 'quizPass' => 'quiz_pass_pct' ) as $f => $k ) {
			$raw = trim( (string) $req->get_param( $f ) );
			if ( ! preg_match( '/^\d{1,3}$/', $raw ) || (int) $raw < 1 || (int) $raw > 100 ) {
				return AMK_Studio_API::invalid( $f, __( 'Type a whole number from 1 to 100.', 'amk-platform' ) );
			}
			$vals[ $k ] = (int) $raw;
		}
		$vals['watch_lock_complete'] = rest_sanitize_boolean( $req->get_param( 'lockComplete' ) ) ? '1' : '0';
		$vals['watch_lock_next']     = rest_sanitize_boolean( $req->get_param( 'lockNext' ) ) ? '1' : '0';
		AMK_Settings::update( $vals );
		return self::overview();
	}

	/**
	 * POST /settings/email.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_email( $req ) {
		$name = trim( sanitize_text_field( (string) $req->get_param( 'fromName' ) ) );
		if ( '' === $name ) {
			return AMK_Studio_API::invalid( 'fromName', __( 'Type the name people see when you email them, e.g. your business name.', 'amk-platform' ) );
		}
		if ( mb_strlen( $name ) > 80 ) {
			return AMK_Studio_API::invalid( 'fromName', __( 'Keep the name under 80 characters.', 'amk-platform' ) );
		}
		$list = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) $req->get_param( 'recipients' ) ) ) ) as $e ) {
			if ( ! is_email( $e ) ) {
				/* translators: %s: what was typed */
				return AMK_Studio_API::invalid( 'recipients', sprintf( __( '"%s" is not an email address. Separate addresses with commas.', 'amk-platform' ), mb_substr( sanitize_text_field( $e ), 0, 60 ) ) );
			}
			$list[] = sanitize_email( $e );
		}
		if ( count( $list ) > 5 ) {
			return AMK_Studio_API::invalid( 'recipients', __( 'Up to 5 addresses.', 'amk-platform' ) );
		}
		$vals = array(
			'from_name'          => $name,
			'enquiry_recipients' => implode( ', ', array_unique( $list ) ),
		);
		$notify = (array) $req->get_param( 'notify' );
		foreach ( self::NOTIFY as $k ) {
			if ( array_key_exists( $k, $notify ) ) {
				$vals[ $k ] = rest_sanitize_boolean( $notify[ $k ] ) ? '1' : '0';
			}
		}
		AMK_Settings::update( $vals );
		return self::overview();
	}

	/**
	 * POST /settings/email/test: a test email to the people who get the website's emails.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test_email() {
		if ( ! AMK_Security::rate_ok( 'studio_test_email', 5, 10 * MINUTE_IN_SECONDS, 'u' . get_current_user_id() ) ) {
			return new WP_Error( 'amk_rate', __( 'Several test emails were sent just now. Please wait 10 minutes and try again.', 'amk-platform' ), array( 'status' => 429 ) );
		}
		$to = AMK_Emails::default_recipients();
		if ( ! $to ) {
			return AMK_Studio_API::invalid( 'recipients', __( 'Add the email address that should get the website\'s emails first.', 'amk-platform' ) );
		}
		$r = AMK_Emails::send( $to, __( 'Test email from your website', 'amk-platform' ), '<p>' . esc_html__( 'Good news: your website can send email. Enquiries, notifications and receipts will arrive like this one.', 'amk-platform' ) . '</p>' );
		if ( ! $r['ok'] ) {
			return new WP_Error( 'amk_mail', __( 'The website could not send the email. An administrator can set up an email-sending plugin (for example WP Mail SMTP) to fix this.', 'amk-platform' ), array( 'status' => 502 ) );
		}
		update_option( 'amk_test_email_ok', time(), false );
		return rest_ensure_response(
			array(
				/* translators: %s: email addresses */
				'message' => sprintf( __( 'Test email sent to %s. If it isn\'t there in a few minutes, look in the spam folder.', 'amk-platform' ), implode( ', ', $to ) ),
			)
		);
	}

	/**
	 * POST /settings/managers (administrators): { name, email }.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_manager( $req ) {
		$name  = trim( sanitize_text_field( (string) $req->get_param( 'name' ) ) );
		$email = trim( (string) $req->get_param( 'email' ) );
		if ( '' === $name ) {
			return AMK_Studio_API::invalid( 'name', __( 'Type their name.', 'amk-platform' ) );
		}
		if ( ! is_email( $email ) ) {
			return AMK_Studio_API::invalid( 'email', __( 'Type their email address, e.g. name@gmail.com.', 'amk-platform' ) );
		}
		$id = AMK_Caps::add_site_manager( $name, $email );
		if ( is_wp_error( $id ) ) {
			return AMK_Studio_API::invalid( 'amk_exists' === $id->get_error_code() ? 'email' : 'name', $id->get_error_message() );
		}
		return self::overview();
	}

	/**
	 * DELETE /settings/managers/{id} (administrators): takes away Site Manager access (the account stays,
	 * as an ordinary account with no access to Studio or the dashboard).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remove_manager( $req ) {
		$u = get_userdata( (int) $req['id'] );
		if ( ! $u || ! in_array( AMK_Caps::ROLE, (array) $u->roles, true ) ) {
			return new WP_Error( 'amk_missing', __( 'That Site Manager could not be found.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		if ( get_current_user_id() === (int) $u->ID || user_can( $u, 'manage_options' ) ) {
			return new WP_Error( 'amk_self', __( 'You can\'t take away your own access, or an administrator\'s, here.', 'amk-platform' ), array( 'status' => 409 ) );
		}
		$u->remove_role( AMK_Caps::ROLE );
		if ( ! $u->roles ) {
			$u->set_role( 'subscriber' );
		}
		return self::overview();
	}

	/**
	 * POST /settings/profile: { name } and/or an image file.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_profile( $req ) {
		$uid  = get_current_user_id();
		$name = $req->get_param( 'name' );
		if ( null !== $name ) {
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $name ) {
				return AMK_Studio_API::invalid( 'name', __( 'Type your name.', 'amk-platform' ) );
			}
			if ( mb_strlen( $name ) > 60 ) {
				return AMK_Studio_API::invalid( 'name', __( 'Keep your name under 60 characters.', 'amk-platform' ) );
			}
			$parts = explode( ' ', $name, 2 );
			$res   = wp_update_user(
				array(
					'ID'           => $uid,
					'display_name' => $name,
					'first_name'   => $parts[0],
					'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
				)
			);
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'amk_save', __( 'Your name could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
			}
		}
		$files = $req->get_file_params();
		if ( ! empty( $files['image']['tmp_name'] ) ) {
			$f  = $files['image'];
			$ok = ( isset( $f['error'] ) && UPLOAD_ERR_OK !== (int) $f['error'] ) ? AMK_Studio_API::invalid( 'image', __( 'The picture did not arrive. Please try again.', 'amk-platform' ) ) : AMK_Studio_Shop::check_image( $f['tmp_name'], $f['name'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$att = AMK_Studio_Site::store_image( $f['tmp_name'], $f['name'], wp_get_current_user()->display_name );
			if ( is_wp_error( $att ) ) {
				return $att;
			}
			$old = (int) get_user_meta( $uid, self::PHOTO, true );
			update_user_meta( $uid, self::PHOTO, (int) $att );
			if ( $old && $old !== (int) $att && get_post_meta( $old, '_amk_studio_photo', true ) ) {
				wp_delete_attachment( $old, true );
			}
		} elseif ( null === $name ) {
			return AMK_Studio_API::invalid( 'image', __( 'Choose a JPG or PNG picture.', 'amk-platform' ) );
		}
		return self::overview();
	}

	/**
	 * DELETE /settings/profile/photo.
	 *
	 * @return WP_REST_Response
	 */
	public static function remove_photo() {
		$uid = get_current_user_id();
		$old = (int) get_user_meta( $uid, self::PHOTO, true );
		delete_user_meta( $uid, self::PHOTO );
		if ( $old && get_post_meta( $old, '_amk_studio_photo', true ) ) {
			wp_delete_attachment( $old, true );
		}
		return self::overview();
	}

	/**
	 * POST /settings/tour: { done: bool } — the first-login tour was finished or skipped (false: show it again).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function save_tour( $req ) {
		if ( rest_sanitize_boolean( $req->get_param( 'done' ) ) ) {
			update_user_meta( get_current_user_id(), self::TOUR_META, 'done' );
		} else {
			delete_user_meta( get_current_user_id(), self::TOUR_META );
		}
		return rest_ensure_response( array( 'done' => self::tour_done() ) );
	}

	/**
	 * Has the current user finished or skipped the tour?
	 *
	 * @return bool
	 */
	public static function tour_done() {
		return 'done' === get_user_meta( get_current_user_id(), self::TOUR_META, true );
	}

	/* ---------------------------------------------------------------------
	 * Notifications
	 * ------------------------------------------------------------------- */

	/**
	 * Email the tutor when someone becomes a member (not when staff gave the access themselves).
	 *
	 * @param int $user_id User.
	 */
	public static function new_member_email( $user_id ) {
		if ( ! amk_setting_on( 'notify_new_member' ) || ( is_user_logged_in() && current_user_can( 'manage_amk_students' ) ) ) {
			return;
		}
		$u = get_userdata( (int) $user_id );
		if ( ! $u ) {
			return;
		}
		AMK_Emails::send(
			AMK_Emails::default_recipients(),
			/* translators: %s: member name */
			sprintf( __( 'New member: %s', 'amk-platform' ), $u->display_name ),
			'<p>' . esc_html__( 'Someone has just become a member.', 'amk-platform' ) . '</p>'
			. AMK_Emails::table(
				array(
					__( 'Name', 'amk-platform' )  => $u->display_name,
					__( 'Email', 'amk-platform' ) => $u->user_email,
				)
			)
			. AMK_Emails::button( AMK_Studio::url( 'students/' . (int) $u->ID ), __( 'Open in AMK Studio', 'amk-platform' ) )
		);
	}

	/**
	 * Email the tutor when a membership renewal payment fails.
	 *
	 * @param int $order_id Order.
	 */
	public static function failed_payment_email( $order_id ) {
		if ( ! amk_setting_on( 'notify_failed_payment' ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || 'yes' !== (string) $order->get_meta( 'wps_sfw_renewal_order' ) ) {
			return;
		}
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		AMK_Emails::send(
			AMK_Emails::default_recipients(),
			/* translators: %s: member name */
			sprintf( __( 'Membership payment failed: %s', 'amk-platform' ), $name ),
			'<p>' . esc_html__( 'A membership payment did not go through, so the membership is on hold. You can send the member a payment reminder from AMK Studio.', 'amk-platform' ) . '</p>'
			. AMK_Emails::table(
				array(
					__( 'Member', 'amk-platform' ) => $name,
					__( 'Email', 'amk-platform' )  => $order->get_billing_email(),
					__( 'Amount', 'amk-platform' ) => html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total() ) ), ENT_QUOTES, 'UTF-8' ),
				)
			)
			. AMK_Emails::button( AMK_Studio::url( 'orders/subscriptions/failed' ), __( 'Open in AMK Studio', 'amk-platform' ) )
		);
	}
}
