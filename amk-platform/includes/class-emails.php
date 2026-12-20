<?php
/**
 * Branded emails + delivery error capture.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Emails.
 */
class AMK_Emails {

	/**
	 * Last wp_mail error during the current request.
	 *
	 * @var string
	 */
	private static $last_error = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_mail_failed', array( __CLASS__, 'capture_error' ) );
		if ( amk_setting_on( 'brand_woo_emails' ) ) {
			add_filter( 'woocommerce_email_styles', array( __CLASS__, 'woo_styles' ), 20 );
		}
	}

	/**
	 * Remember mail errors.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function capture_error( $error ) {
		self::$last_error = is_wp_error( $error ) ? $error->get_error_message() : __( 'Unknown mail error', 'amk-platform' );
		update_option(
			'amk_last_mail_error',
			array(
				'time'    => time(),
				'message' => self::$last_error,
			),
			false
		);
	}

	/**
	 * Default recipients for enquiries (Email delivery settings, then the public email).
	 * Never silently falls back to the WordPress admin email.
	 *
	 * @return array
	 */
	public static function default_recipients() {
		$raw  = amk_setting( 'enquiry_recipients' );
		$list = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', (string) $raw ) ) ) );
		if ( ! $list ) {
			$public = sanitize_email( amk_setting( 'email' ) );
			if ( $public ) {
				$list = array( $public );
			}
		}
		return array_values( $list );
	}

	/**
	 * From header values.
	 *
	 * @return array name, email
	 */
	public static function from() {
		$email = sanitize_email( amk_setting( 'from_email' ) );
		if ( ! $email ) {
			$host  = wp_parse_url( home_url(), PHP_URL_HOST );
			$host  = preg_replace( '/^www\./', '', (string) $host );
			$email = ( $host && false !== strpos( $host, '.' ) ) ? 'wordpress@' . $host : '';
		}
		$name = amk_setting( 'from_name' );
		return array(
			'name'  => $name ? $name : amk_setting( 'business_name' ),
			'email' => $email,
		);
	}

	/**
	 * Send a branded HTML email.
	 *
	 * @param string|array $to      Recipient(s).
	 * @param string       $subject Subject.
	 * @param string       $body    HTML body (already escaped).
	 * @param array        $args    reply_to, attachments, plain_heading, headers (List-Unsubscribe only).
	 * @return array ok (bool), error (string)
	 */
	public static function send( $to, $subject, $body, $args = array() ) {
		$to = array_filter( (array) $to );
		if ( ! $to ) {
			return array(
				'ok'    => false,
				'error' => __( 'No recipient email address is set. Add one in AMK Settings → Email delivery.', 'amk-platform' ),
			);
		}
		self::$last_error = '';
		$headers          = array( 'Content-Type: text/html; charset=UTF-8' );
		$from             = self::from();
		if ( $from['email'] ) {
			$headers[] = sprintf( 'From: %s <%s>', self::header_safe( $from['name'] ), $from['email'] );
		}
		if ( ! empty( $args['reply_to'] ) && is_email( $args['reply_to'] ) ) {
			$name      = ! empty( $args['reply_to_name'] ) ? self::header_safe( $args['reply_to_name'] ) . ' ' : '';
			$headers[] = 'Reply-To: ' . $name . '<' . $args['reply_to'] . '>';
		}
		foreach ( isset( $args['headers'] ) ? (array) $args['headers'] : array() as $h ) {
			$h = trim( preg_replace( '/[\r\n]+/', ' ', (string) $h ) );
			if ( preg_match( '/^List-Unsubscribe(-Post)?: /', $h ) ) {
				$headers[] = $h; // Only the unsubscribe headers are passed through.
			}
		}
		$html = self::wrap( $subject, $body );
		$ok   = wp_mail( $to, self::header_safe( $subject ), $html, $headers, isset( $args['attachments'] ) ? $args['attachments'] : array() );
		return array(
			'ok'    => (bool) $ok,
			'error' => $ok ? '' : ( self::$last_error ? self::$last_error : __( 'The email could not be sent (wp_mail returned false).', 'amk-platform' ) ),
		);
	}

	/**
	 * Strip line breaks from header values.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	public static function header_safe( $v ) {
		return trim( preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( (string) $v ) ) );
	}

	/**
	 * Branded template (logo, navy/gold).
	 *
	 * @param string $title Title.
	 * @param string $body  Body HTML.
	 * @return string
	 */
	public static function wrap( $title, $body ) {
		$name    = esc_html( amk_setting( 'business_name' ) );
		$logo_id = (int) amk_setting( 'logo_id' );
		$logo    = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
		$mark    = $logo ? '<img src="' . esc_url( $logo ) . '" alt="' . $name . '" style="max-height:48px;width:auto;display:block">'
			: '<table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="width:44px;height:44px;border-radius:12px;background:#F2B035;color:#12233F;font:700 20px Georgia,serif;text-align:center;vertical-align:middle">A</td><td style="padding-left:12px;font:700 19px Georgia,serif;color:#FFFFFF">' . $name . '</td></tr></table>';
		$phone   = esc_html( amk_setting( 'phone' ) );
		$email   = esc_html( amk_setting( 'email' ) );
		return '<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( $title ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#F5F6FA;font-family:Inter,Arial,Helvetica,sans-serif;color:#12233F">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F6FA"><tr><td align="center" style="padding:28px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:18px;overflow:hidden">'
			. '<tr><td style="background:#12233F;padding:22px 28px">' . $mark . '</td></tr>'
			. '<tr><td style="height:4px;background:#F2B035;font-size:0;line-height:0">&nbsp;</td></tr>'
			. '<tr><td style="padding:30px 28px;font-size:15px;line-height:1.65;color:#3F4A5E">' . $body . '</td></tr>'
			. '<tr><td style="background:#0B1830;color:#C9D3E6;padding:18px 28px;font-size:12px;line-height:1.6">' . $name . ' · ' . $phone . ' · ' . $email . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	/**
	 * Build a simple key/value table for emails.
	 *
	 * @param array $rows label => value.
	 * @return string
	 */
	public static function table( $rows ) {
		$html = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:12px 0">';
		foreach ( $rows as $label => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$html .= '<tr><td style="padding:8px 10px 8px 0;border-bottom:1px solid #E6E9F0;font-weight:600;color:#12233F;vertical-align:top;width:38%">' . esc_html( $label ) . '</td><td style="padding:8px 0;border-bottom:1px solid #E6E9F0;vertical-align:top">' . nl2br( esc_html( $value ) ) . '</td></tr>';
		}
		return $html . '</table>';
	}

	/**
	 * Button for emails.
	 *
	 * @param string $url   URL.
	 * @param string $label Label.
	 * @return string
	 */
	public static function button( $url, $label ) {
		return '<p style="margin:22px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#F2B035;color:#12233F;font-weight:700;text-decoration:none;padding:13px 22px;border-radius:10px">' . esc_html( $label ) . '</a></p>';
	}

	/**
	 * WooCommerce email colours.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	public static function woo_styles( $css ) {
		return $css . ' #template_header{background-color:#12233F !important;border-bottom:4px solid #F2B035 !important} #template_header h1{color:#FFFFFF !important} a{color:#B7791F} h2,h3{color:#12233F !important}';
	}

	/**
	 * Detect an SMTP plugin.
	 *
	 * @return string Plugin name or ''.
	 */
	public static function smtp_plugin() {
		if ( defined( 'WPMS_PLUGIN_VER' ) || class_exists( 'WPMailSMTP\Core' ) ) {
			return 'WP Mail SMTP';
		}
		if ( defined( 'FLUENTMAIL' ) || defined( 'FLUENTMAIL_PLUGIN_FILE' ) ) {
			return 'FluentSMTP';
		}
		if ( class_exists( 'PostmanOptions' ) ) {
			return 'Post SMTP';
		}
		return '';
	}
}
