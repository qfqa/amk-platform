<?php
/**
 * Global helper functions.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read one AMK setting (with defaults).
 *
 * @param string $key     Setting key.
 * @param mixed  $default Optional fallback when the key is unknown.
 * @return mixed
 */
function amk_setting( $key, $default = '' ) {
	$all = AMK_Settings::all();
	return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
}

/**
 * True when a switch-type setting is on.
 *
 * @param string $key Setting key.
 * @return bool
 */
function amk_setting_on( $key ) {
	$v = amk_setting( $key );
	return ( true === $v || 1 === $v || '1' === $v || 'yes' === $v || 'on' === $v );
}

/**
 * True while the page is rendered inside the Elementor editor or preview.
 *
 * @return bool
 */
function amk_is_editor() {
	if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
		return false;
	}
	$el = \Elementor\Plugin::$instance;
	if ( isset( $el->editor ) && $el->editor->is_edit_mode() ) {
		return true;
	}
	if ( isset( $el->preview ) && $el->preview->is_preview_mode() ) {
		return true;
	}
	return false;
}

/**
 * Does the text still contain a [square bracket placeholder]?
 *
 * @param string $text Text.
 * @return bool
 */
function amk_has_placeholder( $text ) {
	return is_string( $text ) && (bool) preg_match( '/\[[^\]]{1,200}\]/u', $text );
}

/**
 * Remove [bracketed notes] from text shown to visitors.
 *
 * @param string $text Text.
 * @return string
 */
function amk_strip_placeholders( $text ) {
	return trim( preg_replace( '/\s*\[[^\]]{1,400}\]\s*/u', ' ', (string) $text ) );
}

/**
 * Normalise a UK (or international) phone number to E.164 for tel: links.
 *
 * "07515 533822" -> "+447515533822", "020 4610 0849" -> "+442046100849".
 *
 * @param string $phone Phone as typed.
 * @return string E.164 number or '' when there are not enough digits.
 */
function amk_phone_e164( $phone ) {
	$phone = trim( (string) $phone );
	if ( '' === $phone ) {
		return '';
	}
	$phone  = preg_replace( '/^tel:/i', '', $phone );
	$plus   = ( 0 === strpos( ltrim( $phone ), '+' ) );
	$digits = preg_replace( '/\D+/', '', $phone );
	if ( strlen( $digits ) < 9 ) {
		return '';
	}
	if ( $plus ) {
		return '+' . $digits;
	}
	if ( 0 === strpos( $digits, '00' ) ) {
		return '+' . substr( $digits, 2 );
	}
	if ( 0 === strpos( $digits, '44' ) && strlen( $digits ) >= 12 ) {
		return '+' . $digits;
	}
	if ( 0 === strpos( $digits, '0' ) ) {
		return '+44' . substr( $digits, 1 );
	}
	return '+44' . $digits;
}

/**
 * tel: href for a phone number.
 *
 * @param string $phone Phone.
 * @return string
 */
function amk_tel_href( $phone ) {
	$e164 = amk_phone_e164( $phone );
	return $e164 ? 'tel:' . $e164 : '';
}

/**
 * Normalise any link typed by the owner.
 *
 * - "" or "#" => "" (the caller hides the link from visitors)
 * - a phone number or "tel:..." => tel:+44...
 * - an email or "mailto:..." => mailto:
 * - "www.example.com" => https://www.example.com
 *
 * @param string $raw Raw URL.
 * @return string
 */
function amk_normalize_url( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw || '#' === $raw ) {
		return '';
	}
	if ( 0 === stripos( $raw, 'tel:' ) ) {
		return amk_tel_href( $raw );
	}
	if ( 0 === stripos( $raw, 'mailto:' ) ) {
		$email = sanitize_email( substr( $raw, 7 ) );
		return $email ? 'mailto:' . $email : '';
	}
	if ( is_email( $raw ) ) {
		return 'mailto:' . $raw;
	}
	if ( preg_match( '/^\+?[\d\s\-\(\)]{9,}$/', $raw ) ) {
		return amk_tel_href( $raw );
	}
	if ( preg_match( '/^www\./i', $raw ) ) {
		$raw = 'https://' . $raw;
	}
	return esc_url_raw( $raw );
}

/**
 * Page id stored in settings for a page key (home, about, classes, ...).
 *
 * @param string $key Page key.
 * @return int
 */
function amk_page_id( $key ) {
	$pages = (array) get_option( 'amk_pages', array() );
	$id    = isset( $pages[ $key ] ) ? absint( $pages[ $key ] ) : 0;
	if ( $id && 'publish' === get_post_status( $id ) ) {
		return $id;
	}
	return 0;
}

/**
 * Front-end URL of a site page by key, with a sensible fallback.
 *
 * @param string $key      Page key.
 * @param string $fragment Optional #fragment (without #).
 * @param array  $args     Optional query args.
 * @return string
 */
function amk_page_url( $key, $fragment = '', $args = array() ) {
	$map = array(
		'home'         => '',
		'about'        => 'about',
		'classes'      => 'classes',
		'courses'      => 'courses',
		'resources'    => 'resources',
		'testimonials' => 'testimonials',
		'contact'      => 'contact',
		'login'        => 'login',
		'dashboard'    => 'dashboard',
		'privacy'      => 'privacy-policy',
		'cookies'      => 'cookie-policy',
		'terms'        => 'terms-and-conditions',
	);
	if ( 'home' === $key ) {
		$url = home_url( '/' );
	} elseif ( in_array( $key, array( 'basket', 'checkout', 'myaccount' ), true ) && function_exists( 'wc_get_page_permalink' ) ) {
		$url = wc_get_page_permalink( 'basket' === $key ? 'cart' : $key );
	} else {
		$id  = amk_page_id( $key );
		$url = $id ? get_permalink( $id ) : home_url( '/' . ( isset( $map[ $key ] ) ? $map[ $key ] : $key ) . '/' );
	}
	if ( $args ) {
		$url = add_query_arg( $args, $url );
	}
	if ( $fragment ) {
		$url .= '#' . $fragment;
	}
	return $url;
}

/**
 * Contact form URL with an enquiry topic pre-selected.
 *
 * @param string $topic Topic key.
 * @return string
 */
function amk_contact_url( $topic = '' ) {
	return amk_page_url( 'contact', 'enquiry-form', $topic ? array( 'enquiry' => $topic ) : array() );
}

/**
 * URL of the main call to action (discovery call).
 *
 * @return string
 */
function amk_cta_url() {
	$booking = amk_normalize_url( amk_setting( 'booking_url' ) );
	return $booking ? $booking : amk_contact_url( 'discovery-call' );
}

/**
 * Resolve a link chosen in a widget. Special tokens let page data stay portable:
 * "amk:page:classes#timetable", "amk:cta", "amk:contact:topic".
 *
 * @param string $raw Raw value.
 * @return string
 */
function amk_resolve_link( $raw ) {
	$raw = trim( (string) $raw );
	if ( 0 === strpos( $raw, 'amk:' ) ) {
		$parts = explode( ':', $raw, 3 );
		$type  = isset( $parts[1] ) ? $parts[1] : '';
		$arg   = isset( $parts[2] ) ? $parts[2] : '';
		$frag  = '';
		if ( false !== strpos( $arg, '#' ) ) {
			list( $arg, $frag ) = explode( '#', $arg, 2 );
		}
		$query = array();
		if ( false !== strpos( $arg, '?' ) ) {
			list( $arg, $qs ) = explode( '?', $arg, 2 );
			parse_str( $qs, $query );
		}
		switch ( $type ) {
			case 'cta':
				return amk_cta_url();
			case 'contact':
				return amk_contact_url( sanitize_key( $arg ) );
			case 'page':
				return amk_page_url( sanitize_key( $arg ), $frag, $query );
			case 'join':
				return add_query_arg( 'amk_join', '1', home_url( '/' ) );
			case 'phone':
				return amk_tel_href( amk_setting( 'phone' ) );
			case 'email':
				$e = amk_setting( 'email' );
				return $e ? 'mailto:' . $e : '';
		}
		return '';
	}
	return amk_normalize_url( $raw );
}

/**
 * Visitor IP address.
 *
 * @return string
 */
function amk_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}

/**
 * One-way hash of the visitor IP (never store raw IPs).
 *
 * @param string $ip Optional IP.
 * @return string
 */
function amk_ip_hash( $ip = '' ) {
	return hash_hmac( 'sha256', $ip ? $ip : amk_ip(), wp_salt( 'auth' ) );
}

/**
 * Format money in GBP using WooCommerce when available.
 *
 * @param float $amount Amount.
 * @return string Plain text.
 */
function amk_money( $amount ) {
	$amount = (float) $amount;
	if ( $amount <= 0 ) {
		return __( 'Free', 'amk-platform' );
	}
	return '£' . number_format( $amount, 2 );
}

/**
 * Access check used everywhere (courses, lessons, folders, downloads, widgets).
 *
 * @param int   $user_id User id (0 = guest).
 * @param mixed $object  WP_Post / post id / array( 'type' => 'folder', 'owner' => id ) / 'students'.
 * @return bool
 */
function amk_user_has_access( $user_id, $object ) {
	return AMK_Access::user_has_access( (int) $user_id, $object );
}

/**
 * Is this user an enrolled student right now?
 *
 * @param int $user_id User id.
 * @return bool
 */
function amk_is_student( $user_id ) {
	return AMK_Access::is_student( (int) $user_id );
}

/**
 * Render a small editor-only note (never shown to visitors).
 *
 * @param string $text Note text.
 * @return string HTML.
 */
function amk_editor_note( $text ) {
	if ( ! amk_is_editor() ) {
		return '';
	}
	return '<div class="amk-editor-note" role="note">' . esc_html( $text ) . '</div>';
}

/**
 * Current timestamp in the site timezone as DateTimeImmutable.
 *
 * @return DateTimeImmutable
 */
function amk_now() {
	$override = apply_filters( 'amk_now', null );
	if ( $override instanceof DateTimeImmutable ) {
		return $override;
	}
	return new DateTimeImmutable( 'now', wp_timezone() );
}

/**
 * Escape a CSV cell against spreadsheet formula injection.
 *
 * @param string $value Cell.
 * @return string
 */
function amk_csv_cell( $value ) {
	$value = (string) $value;
	if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		$value = "'" . $value;
	}
	return $value;
}

/**
 * Build a CSV string (UTF-8 with BOM) from rows.
 *
 * @param array $header Header row.
 * @param array $rows   Rows.
 * @return string
 */
function amk_build_csv( $header, $rows ) {
	$fh = fopen( 'php://temp', 'w+' );
	fwrite( $fh, "\xEF\xBB\xBF" );
	fputcsv( $fh, array_map( 'amk_csv_cell', $header ), ',', '"', '\\' );
	foreach ( $rows as $row ) {
		fputcsv( $fh, array_map( 'amk_csv_cell', $row ), ',', '"', '\\' );
	}
	rewind( $fh );
	$csv = stream_get_contents( $fh );
	fclose( $fh );
	return $csv;
}

/**
 * Log a debug message when WP_DEBUG is on.
 *
 * @param string $msg Message.
 */
function amk_log( $msg ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[AMK] ' . $msg ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}
