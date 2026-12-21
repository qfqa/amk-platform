<?php
/**
 * Front-end form handlers: enquiry, newsletter, leave a review.
 * AJAX submit with a no-JavaScript fallback (POST + redirect + message).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Forms.
 */
class AMK_Forms {

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'admin_post_amk_form', 'admin_post_nopriv_amk_form', 'wp_ajax_amk_form', 'wp_ajax_nopriv_amk_form' ) as $h ) {
			add_action( $h, array( __CLASS__, 'handle' ) );
		}
	}

	/**
	 * Enquiry topics: fixed topics + every class group and masterclass.
	 *
	 * @return array key => label
	 */
	public static function topics() {
		$topics = array(
			'discovery-call'   => __( 'Free 15-minute discovery call', 'amk-platform' ),
			'language-class'   => __( 'GCSE English Language class', 'amk-platform' ),
			'literature-class' => __( 'GCSE English Literature class', 'amk-platform' ),
			'masterclass'      => __( 'Upcoming masterclass', 'amk-platform' ),
			'resources'        => __( 'Downloadable resources', 'amk-platform' ),
		);
		$groups = get_posts(
			array(
				'post_type'      => 'amk_class_group',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);
		foreach ( $groups as $g ) {
			$when = AMK_LMS::class_when( $g->ID );
			/* translators: 1 class name 2 day/time */
			$topics[ 'class-' . $g->ID ] = sprintf( __( 'Place in: %1$s (%2$s)', 'amk-platform' ), $g->post_title, $when );
			/* translators: %s class name */
			$topics[ 'waitlist-' . $g->ID ] = sprintf( __( 'Waitlist: %s', 'amk-platform' ), $g->post_title );
		}
		$masters = AMK_LMS::upcoming_masterclasses( 20 );
		foreach ( $masters as $m ) {
			/* translators: %s masterclass title */
			$topics[ 'masterclass-' . $m->ID ] = sprintf( __( 'Masterclass: %s', 'amk-platform' ), $m->post_title );
		}
		$topics['other'] = __( 'Something else', 'amk-platform' );
		return apply_filters( 'amk_enquiry_topics', $topics );
	}

	/**
	 * Sign a value for a hidden field (prevents tampering).
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function sign( $value ) {
		$b64 = base64_encode( (string) $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return $b64 . '.' . substr( hash_hmac( 'sha256', $b64, wp_salt( 'secure_auth' ) ), 0, 32 );
	}

	/**
	 * Read a signed value.
	 *
	 * @param string $signed Signed string.
	 * @return string|false
	 */
	public static function unsign( $signed ) {
		$parts = explode( '.', (string) $signed );
		if ( 2 !== count( $parts ) ) {
			return false;
		}
		if ( ! hash_equals( substr( hash_hmac( 'sha256', $parts[0], wp_salt( 'secure_auth' ) ), 0, 32 ), $parts[1] ) ) {
			return false;
		}
		return base64_decode( $parts[0], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	/**
	 * Entry point (AJAX or POST).
	 */
	public static function handle() {
		$data = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- signed time token + honeypot + rate limit protect public forms.
		$form = isset( $data['amk_form'] ) ? sanitize_key( $data['amk_form'] ) : '';
		$map  = array(
			'enquiry'    => 'contact',
			'newsletter' => 'newsletter',
			'review'     => 'review',
		);
		if ( isset( $map[ $form ] ) ) {
			AMK_Features::guard( $map[ $form ] );
		}
		switch ( $form ) {
			case 'enquiry':
				$result = self::process_enquiry( $data );
				break;
			case 'newsletter':
				$result = self::process_newsletter( $data );
				break;
			case 'review':
				$result = self::process_review( $data );
				break;
			default:
				$result = array(
					'ok'      => false,
					'code'    => 'bad_form',
					'message' => __( 'Unknown form.', 'amk-platform' ),
				);
		}
		self::respond( $form, $result, $data );
	}

	/**
	 * Send the response as JSON (AJAX) or redirect (no JavaScript).
	 *
	 * @param string $form   Form.
	 * @param array  $result Result.
	 * @param array  $data   Posted data.
	 */
	public static function respond( $form, $result, $data ) {
		if ( wp_doing_ajax() || ! empty( $data['amk_ajax'] ) ) {
			if ( $result['ok'] ) {
				wp_send_json_success( $result );
			}
			wp_send_json_error( $result, 200 );
		}
		$back = wp_get_referer();
		$back = $back ? $back : home_url( '/' );
		$back = remove_query_arg( array( 'amk_form', 'amk_code', 'amk_ok', 'amk_old' ), $back );
		$back = preg_replace( '/#.*$/', '', $back );
		$args = array(
			'amk_form' => $form,
			'amk_ok'   => $result['ok'] ? '1' : '0',
			'amk_code' => isset( $result['code'] ) ? $result['code'] : '',
		);
		if ( ! $result['ok'] ) {
			$key = wp_generate_password( 12, false );
			set_transient( 'amk_old_' . $key, array_map( 'sanitize_textarea_field', array_filter( $data, 'is_string' ) ), 10 * MINUTE_IN_SECONDS );
			$args['amk_old'] = $key;
		}
		$anchor = 'enquiry' === $form ? '#enquiry-form' : ( 'review' === $form ? '#leave-review' : '#amk-newsletter' );
		wp_safe_redirect( add_query_arg( $args, $back ) . $anchor );
		exit;
	}

	/**
	 * Status message shown after a no-JS submission.
	 *
	 * @param string $form Form id.
	 * @return array|null ok, message, old
	 */
	public static function nojs_status( $form ) {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( empty( $_GET['amk_form'] ) || sanitize_key( wp_unslash( $_GET['amk_form'] ) ) !== $form ) {
			return null;
		}
		$ok   = ! empty( $_GET['amk_ok'] );
		$code = isset( $_GET['amk_code'] ) ? sanitize_key( wp_unslash( $_GET['amk_code'] ) ) : '';
		$old  = array();
		if ( ! empty( $_GET['amk_old'] ) ) {
			$old = get_transient( 'amk_old_' . sanitize_key( wp_unslash( $_GET['amk_old'] ) ) );
			$old = is_array( $old ) ? $old : array();
		}
		// phpcs:enable
		return array(
			'ok'      => $ok,
			'message' => self::message( $form, $code ),
			'old'     => $old,
		);
	}

	/**
	 * Messages by code.
	 *
	 * @param string $form Form.
	 * @param string $code Code.
	 * @return string
	 */
	public static function message( $form, $code ) {
		$contact = self::fallback_contact();
		$map     = array(
			'sent'        => __( 'Thank you — your enquiry has been sent. I\'ll reply personally, usually within one working day.', 'amk-platform' ),
			'subscribed'  => __( 'Thank you — you\'re subscribed. Look out for new resources in your inbox.', 'amk-platform' ),
			'exists'      => __( 'You\'re already subscribed with this email address.', 'amk-platform' ),
			'review_sent' => __( 'Thank you for your review! It will appear on the website once it has been checked.', 'amk-platform' ),
			'invalid'     => __( 'Please check the highlighted fields and try again.', 'amk-platform' ),
			'bad_email'   => __( 'Please enter a valid email address.', 'amk-platform' ),
			'token'       => __( 'Your session timed out. Please refresh the page and try again.', 'amk-platform' ),
			'rate'        => __( 'Too many attempts. Please wait a few minutes and try again.', 'amk-platform' ),
			/* translators: %s phone/email */
			'mail_failed' => sprintf( __( 'Sorry, your message could not be sent right now. Please contact us directly: %s.', 'amk-platform' ), $contact ),
			/* translators: %s phone/email */
			'save_failed' => sprintf( __( 'Sorry, something went wrong. Please contact us directly: %s.', 'amk-platform' ), $contact ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : __( 'Something went wrong. Please try again.', 'amk-platform' );
	}

	/**
	 * Phone/email fallback text.
	 *
	 * @return string
	 */
	public static function fallback_contact() {
		return trim( amk_setting( 'phone' ) . ' / ' . amk_setting( 'email' ), ' /' );
	}

	/**
	 * Shared protection checks.
	 *
	 * @param string $form   Form id.
	 * @param array  $data   Data.
	 * @param int    $max    Rate max.
	 * @return array|null Error result or null when OK.
	 */
	private static function guard( $form, $data, $max ) {
		if ( AMK_Security::honeypot_tripped( $data ) ) {
			// Pretend success so bots learn nothing.
			return array(
				'ok'      => true,
				'code'    => 'enquiry' === $form ? 'sent' : ( 'review' === $form ? 'review_sent' : 'subscribed' ),
				'message' => self::message( $form, 'enquiry' === $form ? 'sent' : ( 'review' === $form ? 'review_sent' : 'subscribed' ) ),
				'spam'    => true,
			);
		}
		$token = AMK_Security::verify_token( $form, isset( $data['amk_token'] ) ? $data['amk_token'] : '' );
		if ( true !== $token ) {
			return array(
				'ok'      => false,
				'code'    => 'token',
				'reason'  => $token,
				'message' => self::message( $form, 'token' ),
			);
		}
		if ( ! AMK_Security::rate_ok( 'form_' . $form, $max, 10 * MINUTE_IN_SECONDS ) ) {
			return array(
				'ok'      => false,
				'code'    => 'rate',
				'message' => self::message( $form, 'rate' ),
			);
		}
		return null;
	}

	/**
	 * Validate + save + email an enquiry.
	 *
	 * @param array $d Posted data (unslashed).
	 * @return array
	 */
	public static function process_enquiry( $d ) {
		$guard = self::guard( 'enquiry', $d, 5 );
		if ( $guard ) {
			return $guard;
		}
		$topics = self::topics();
		$f      = array(
			'name'    => isset( $d['name'] ) ? sanitize_text_field( $d['name'] ) : '',
			'email'   => isset( $d['email'] ) ? sanitize_email( $d['email'] ) : '',
			'phone'   => isset( $d['phone'] ) ? sanitize_text_field( $d['phone'] ) : '',
			'method'  => ( isset( $d['method'] ) && 'phone' === $d['method'] ) ? 'phone' : 'email',
			'year'    => isset( $d['year'] ) ? sanitize_text_field( $d['year'] ) : '',
			'topic'   => isset( $d['topic'] ) ? sanitize_key( $d['topic'] ) : '',
			'message' => isset( $d['message'] ) ? sanitize_textarea_field( $d['message'] ) : '',
			'consent' => ! empty( $d['consent'] ),
		);
		$errors = array();
		if ( '' === $f['name'] || mb_strlen( $f['name'] ) > 100 ) {
			$errors['name'] = __( 'Please enter your name.', 'amk-platform' );
		}
		if ( ! is_email( $f['email'] ) ) {
			$errors['email'] = __( 'Please enter a valid email address.', 'amk-platform' );
		}
		if ( 'phone' === $f['method'] && ! amk_phone_e164( $f['phone'] ) ) {
			$errors['phone'] = __( 'Please enter a phone number so I can call you back.', 'amk-platform' );
		} elseif ( '' !== $f['phone'] && ! amk_phone_e164( $f['phone'] ) ) {
			$errors['phone'] = __( 'Please check the phone number.', 'amk-platform' );
		}
		if ( ! isset( $topics[ $f['topic'] ] ) ) {
			$errors['topic'] = __( 'Please choose what you are enquiring about.', 'amk-platform' );
		}
		if ( mb_strlen( $f['message'] ) < 2 ) {
			$errors['message'] = __( 'Please write a short message.', 'amk-platform' );
		} elseif ( mb_strlen( $f['message'] ) > 5000 ) {
			$errors['message'] = __( 'Please keep your message under 5,000 characters.', 'amk-platform' );
		}
		if ( ! $f['consent'] ) {
			$errors['consent'] = __( 'Please tick to agree to the privacy policy.', 'amk-platform' );
		}
		if ( $errors ) {
			return array(
				'ok'      => false,
				'code'    => 'invalid',
				'errors'  => $errors,
				'message' => self::message( 'enquiry', 'invalid' ),
			);
		}

		$topic_label = $topics[ $f['topic'] ];
		$page        = isset( $d['amk_page'] ) ? esc_url_raw( $d['amk_page'] ) : '';
		$fields      = array(
			__( 'Parent / guardian name', 'amk-platform' ) => $f['name'],
			__( 'Email', 'amk-platform' )                  => $f['email'],
			__( 'Phone', 'amk-platform' )                  => $f['phone'],
			__( 'Preferred contact', 'amk-platform' )      => 'phone' === $f['method'] ? __( 'Telephone', 'amk-platform' ) : __( 'Email', 'amk-platform' ),
			__( 'Child\'s year group', 'amk-platform' )    => $f['year'],
			__( 'Enquiring about', 'amk-platform' )        => $topic_label,
			__( 'Message', 'amk-platform' )                => $f['message'],
			__( 'Sent from page', 'amk-platform' )         => $page,
			__( 'Privacy consent', 'amk-platform' )        => __( 'Agreed to the terms & conditions and privacy policy', 'amk-platform' ),
		);
		$id = AMK_Submissions::save_enquiry(
			$fields,
			array(
				'name'        => $f['name'],
				'email'       => $f['email'],
				'topic'       => $f['topic'],
				'topic_label' => $topic_label,
				'page'        => $page,
				'ip_hash'     => amk_ip_hash(),
			)
		);

		$recipients = AMK_Emails::default_recipients();
		if ( ! empty( $d['amk_rcpt'] ) ) {
			$custom = self::unsign( $d['amk_rcpt'] );
			if ( $custom ) {
				$list = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $custom ) ) ) );
				if ( $list ) {
					$recipients = array_values( $list );
				}
			}
		}
		$body   = '<h2 style="margin:0 0 8px;font:600 22px Georgia,serif;color:#12233F">' . esc_html__( 'New enquiry from the website', 'amk-platform' ) . '</h2>'
			. AMK_Emails::table( $fields )
			. '<p>' . esc_html__( 'Reply to this email to answer directly.', 'amk-platform' ) . '</p>';
		/* translators: 1 topic 2 name */
		// The email can be switched off (Studio → Settings → Email) only while the enquiry is kept in Messages.
		$result = ( amk_setting_on( 'notify_new_enquiry' ) || ! $id ) ? AMK_Emails::send( $recipients, sprintf( __( 'New enquiry: %1$s — %2$s', 'amk-platform' ), $topic_label, $f['name'] ), $body, array( 'reply_to' => $f['email'], 'reply_to_name' => $f['name'] ) ) : null;
		if ( $id && $result ) {
			AMK_Submissions::set_email_status( $id, $result );
		}
		if ( $result && ! $result['ok'] ) {
			return array(
				'ok'      => false,
				'code'    => 'mail_failed',
				'message' => self::message( 'enquiry', 'mail_failed' ),
				'saved'   => (bool) $id,
			);
		}
		if ( amk_setting_on( 'autoreply_on' ) ) {
			$reply = '<p>' . esc_html( sprintf( /* translators: %s name */ __( 'Hi %s,', 'amk-platform' ), $f['name'] ) ) . '</p>'
				. '<p>' . esc_html__( 'Thank you for getting in touch with AMK English Tutoring. I have received your enquiry and will reply personally, usually within one working day.', 'amk-platform' ) . '</p>'
				. AMK_Emails::table(
					array(
						__( 'Enquiring about', 'amk-platform' ) => $topic_label,
						__( 'Your message', 'amk-platform' )    => $f['message'],
					)
				)
				/* translators: %s phone */
				. '<p>' . esc_html( sprintf( __( 'If it is urgent, you can call or text %s.', 'amk-platform' ), amk_setting( 'phone' ) ) ) . '</p>'
				. '<p>' . esc_html( amk_setting( 'tutor_name' ) ) . '</p>';
			AMK_Emails::send( $f['email'], __( 'We have received your enquiry', 'amk-platform' ), $reply, array( 'reply_to' => $recipients ? $recipients[0] : '' ) );
		}
		return array(
			'ok'      => true,
			'code'    => 'sent',
			'message' => self::message( 'enquiry', 'sent' ),
			'id'      => $id,
		);
	}

	/**
	 * Newsletter sign-up.
	 *
	 * @param array $d Data.
	 * @return array
	 */
	public static function process_newsletter( $d ) {
		$guard = self::guard( 'newsletter', $d, 8 );
		if ( $guard ) {
			return $guard;
		}
		$email = isset( $d['email'] ) ? sanitize_email( $d['email'] ) : '';
		if ( ! is_email( $email ) ) {
			return array(
				'ok'      => false,
				'code'    => 'bad_email',
				'errors'  => array( 'email' => self::message( 'newsletter', 'bad_email' ) ),
				'message' => self::message( 'newsletter', 'bad_email' ),
			);
		}
		$consent = isset( $d['amk_consent'] ) ? self::unsign( $d['amk_consent'] ) : '';
		if ( ! $consent ) {
			$consent = __( 'Occasional emails when new resources and masterclasses go live.', 'amk-platform' );
		}
		$res = AMK_Submissions::add_subscriber( $email, isset( $d['amk_page'] ) ? $d['amk_page'] : '', $consent );
		if ( 'exists' === $res['status'] ) {
			return array(
				'ok'      => true,
				'code'    => 'exists',
				'message' => self::message( 'newsletter', 'exists' ),
			);
		}
		if ( amk_setting_on( 'newsletter_notify' ) ) {
			AMK_Emails::send( AMK_Emails::default_recipients(), __( 'New newsletter subscriber', 'amk-platform' ), AMK_Emails::table( array( __( 'Email', 'amk-platform' ) => $email ) ) );
		}
		return array(
			'ok'      => true,
			'code'    => 'subscribed',
			'message' => self::message( 'newsletter', 'subscribed' ),
		);
	}

	/**
	 * Leave a review → pending testimonial (never auto-published).
	 *
	 * @param array $d Data.
	 * @return array
	 */
	public static function process_review( $d ) {
		$guard = self::guard( 'review', $d, 3 );
		if ( $guard ) {
			return $guard;
		}
		$name   = isset( $d['name'] ) ? sanitize_text_field( $d['name'] ) : '';
		$who    = ( isset( $d['who'] ) && 'student' === $d['who'] ) ? 'student' : 'parent';
		$text   = isset( $d['review'] ) ? sanitize_textarea_field( $d['review'] ) : '';
		$errors = array();
		if ( '' === $name || mb_strlen( $name ) > 80 ) {
			$errors['name'] = __( 'Please enter your name.', 'amk-platform' );
		}
		if ( mb_strlen( $text ) < 10 ) {
			$errors['review'] = __( 'Please write a few words about your experience.', 'amk-platform' );
		} elseif ( mb_strlen( $text ) > 3000 ) {
			$errors['review'] = __( 'Please keep your review under 3,000 characters.', 'amk-platform' );
		}
		if ( empty( $d['consent'] ) ) {
			$errors['consent'] = __( 'Please tick to agree that your review may be shown.', 'amk-platform' );
		}
		if ( $errors ) {
			return array(
				'ok'      => false,
				'code'    => 'invalid',
				'errors'  => $errors,
				'message' => self::message( 'review', 'invalid' ),
			);
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'amk_testimonial',
				'post_status'  => 'pending',
				'post_title'   => $name,
				'post_content' => $text,
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			return array(
				'ok'      => false,
				'code'    => 'save_failed',
				'message' => self::message( 'review', 'save_failed' ),
			);
		}
		update_post_meta( $id, '_amk_role', 'student' === $who ? __( 'GCSE student', 'amk-platform' ) : __( 'Parent', 'amk-platform' ) );
		update_post_meta( $id, '_amk_source', 'website' );
		update_post_meta( $id, '_amk_consent', __( 'I agree that my review and first name may be shown on this website.', 'amk-platform' ) . ' ' . gmdate( 'c' ) );
		AMK_Emails::send(
			AMK_Emails::default_recipients(),
			__( 'New review waiting for approval', 'amk-platform' ),
			'<p>' . esc_html__( 'A new review was sent from the website. It is saved as "Pending" and is not visible until you publish it.', 'amk-platform' ) . '</p>'
			. AMK_Emails::table(
				array(
					__( 'Name', 'amk-platform' )   => $name,
					__( 'Who', 'amk-platform' )    => 'student' === $who ? __( 'Student', 'amk-platform' ) : __( 'Parent', 'amk-platform' ),
					__( 'Review', 'amk-platform' ) => $text,
				)
			)
			. AMK_Emails::button( admin_url( 'post.php?action=edit&post=' . $id ), __( 'Review and approve', 'amk-platform' ) )
		);
		return array(
			'ok'      => true,
			'code'    => 'review_sent',
			'message' => self::message( 'review', 'review_sent' ),
			'id'      => (int) $id,
		);
	}
}
