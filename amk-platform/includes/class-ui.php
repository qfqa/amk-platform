<?php
/**
 * Shared front-end markup used by the Elementor widgets, the lesson
 * template and the site-wide header/footer. Everything is escaped here.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * UI helpers.
 */
class AMK_UI {

	/**
	 * Can the current viewer see editor-only notes?
	 *
	 * @return bool
	 */
	public static function can_see_notes() {
		return amk_is_editor() || current_user_can( 'edit_pages' );
	}

	/**
	 * Text with [placeholders]: hidden for visitors, marked for editors.
	 *
	 * @param string $text  Text.
	 * @param string $tag   Tag.
	 * @param string $class Class.
	 * @param bool   $accent Apply *accent* markup.
	 * @return string
	 */
	public static function text( $text, $tag = 'p', $class = '', $accent = false ) {
		$text = self::tokens( (string) $text );
		if ( '' === trim( $text ) ) {
			return '';
		}
		$ph = amk_has_placeholder( $text );
		if ( $ph && ! self::can_see_notes() ) {
			return '';
		}
		$inner = $accent ? self::accent( $text ) : nl2br( esc_html( $text ) );
		$class = trim( $class . ( $ph ? ' amk-placeholder' : '' ) );
		$attr  = $class ? ' class="' . esc_attr( $class ) . '"' : '';
		if ( $ph ) {
			$attr .= ' title="' . esc_attr__( 'Placeholder — only you can see this. Visitors do not see text in [brackets].', 'amk-platform' ) . '"';
		}
		return '<' . $tag . $attr . '>' . $inner . '</' . $tag . '>';
	}

	/**
	 * Replace {tokens} with values from Settings.
	 *
	 * {tutor} {session} {term} {term_dates} {price} {reply} {phone} {email} {business}
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function tokens( $text ) {
		$text = (string) $text;
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		static $map = null;
		if ( null === $map ) {
			$start = amk_setting( 'term_start' ) ? wp_date( 'j M', strtotime( amk_setting( 'term_start' ) . ' 12:00' ) ) : '';
			$end   = amk_setting( 'term_end' ) ? wp_date( 'j M Y', strtotime( amk_setting( 'term_end' ) . ' 12:00' ) ) : '';
			$map   = array(
				'{tutor}'      => amk_setting( 'tutor_name' ),
				'{session}'    => amk_setting( 'session_length' ),
				'{term}'       => amk_setting( 'term_name' ),
				'{term_dates}' => $start && $end ? $start . ' – ' . $end : '',
				'{price}'      => class_exists( 'AMK_Subscriptions' ) ? AMK_Subscriptions::price_text() : '',
				'{reply}'      => amk_setting( 'reply_time' ),
				'{phone}'      => amk_setting( 'phone' ),
				'{email}'      => amk_setting( 'email' ),
				'{business}'   => amk_setting( 'business_name' ),
			);
		}
		return strtr( $text, $map );
	}

	/**
	 * Is this text visible to visitors (no placeholders, not empty)?
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function visible( $text ) {
		$text = self::tokens( $text );
		return '' !== trim( (string) $text ) && ( ! amk_has_placeholder( $text ) || self::can_see_notes() );
	}

	/**
	 * Escape a heading and turn *words* into the gold highlight.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function accent( $text ) {
		$html = esc_html( (string) $text );
		return preg_replace( '/\*([^*]+)\*/u', '<em class="amk-accent">$1</em>', $html );
	}

	/**
	 * Button / link.
	 *
	 * @param string $label   Label.
	 * @param string $link    URL or amk: token.
	 * @param string $variant gold|navy|outline|white|ghost|teal|link|link-gold.
	 * @param array  $args    icon, class, attrs, size.
	 * @return string
	 */
	public static function btn( $label, $link, $variant = 'navy', $args = array() ) {
		$url = amk_resolve_link( $link );
		if ( ! $url || '' === trim( (string) $label ) ) {
			return '';
		}
		$label = self::tokens( $label );
		$cls  = 0 === strpos( $variant, 'link' ) ? 'amk-link' . ( 'link-gold' === $variant ? ' amk-link--gold' : '' ) : 'amk-btn amk-btn--' . $variant;
		$cls .= ! empty( $args['size'] ) ? ' amk-btn--' . $args['size'] : '';
		$cls .= ! empty( $args['class'] ) ? ' ' . $args['class'] : '';
		$icon = ! empty( $args['icon'] ) ? AMK_Icons::get( $args['icon'], 18 ) : '';
		$ext  = 0 === strpos( $url, 'http' ) && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST );
		$attr = $ext ? ' target="_blank" rel="noopener noreferrer"' : '';
		$prot = array( 'http', 'https', 'mailto', 'tel' );
		return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url, $prot ) . '"' . $attr . '>' . esc_html( $label ) . $icon . '</a>';
	}

	/**
	 * Eyebrow + heading + text block.
	 *
	 * @param array $o eyebrow, title, text, tag, align, class, light.
	 * @return string
	 */
	public static function heading( $o ) {
		$o    = wp_parse_args( $o, array( 'eyebrow' => '', 'title' => '', 'text' => '', 'tag' => 'h2', 'class' => '' ) );
		$tag  = in_array( $o['tag'], array( 'h1', 'h2', 'h3' ), true ) ? $o['tag'] : 'h2';
		$html = self::text( $o['eyebrow'], 'span', 'amk-eyebrow' );
		$html .= self::text( $o['title'], $tag, 'amk-h amk-' . $tag, true );
		$html .= self::text( $o['text'], 'p', 'amk-lead' );
		return $html ? '<div class="amk-heading ' . esc_attr( $o['class'] ) . '">' . $html . '</div>' : '';
	}

	/**
	 * Breadcrumb "Home / Page".
	 *
	 * @param string $label Current page label.
	 * @return string
	 */
	public static function breadcrumb( $label ) {
		if ( '' === trim( (string) $label ) ) {
			return '';
		}
		return '<nav class="amk-crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'amk-platform' ) . '"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home', 'amk-platform' ) . '</a> <span aria-hidden="true">/</span> <span aria-current="page">' . esc_html( $label ) . '</span></nav>';
	}

	/**
	 * Tick list.
	 *
	 * @param array  $items Strings.
	 * @param string $class Class.
	 * @return string
	 */
	public static function ticks( $items, $class = '' ) {
		$li = '';
		foreach ( (array) $items as $t ) {
			$t = self::tokens( is_array( $t ) ? ( isset( $t['text'] ) ? $t['text'] : '' ) : $t );
			if ( self::visible( $t ) ) {
				$li .= '<li' . ( amk_has_placeholder( $t ) ? ' class="amk-placeholder"' : '' ) . '>' . AMK_Icons::get( 'check', 20 ) . '<span>' . esc_html( $t ) . '</span></li>';
			}
		}
		return $li ? '<ul class="amk-ticks ' . esc_attr( $class ) . '">' . $li . '</ul>' : '';
	}

	/**
	 * Chips row.
	 *
	 * @param array  $items Strings.
	 * @param string $class Extra class.
	 * @return string
	 */
	public static function chips( $items, $class = '' ) {
		$out = '';
		foreach ( (array) $items as $t ) {
			$t = self::tokens( is_array( $t ) ? ( isset( $t['text'] ) ? $t['text'] : '' ) : $t );
			if ( self::visible( $t ) ) {
				$out .= '<span class="amk-chip' . ( amk_has_placeholder( $t ) ? ' amk-placeholder' : '' ) . '">' . esc_html( $t ) . '</span>';
			}
		}
		return $out ? '<div class="amk-chips ' . esc_attr( $class ) . '">' . $out . '</div>' : '';
	}

	/**
	 * Image from an Elementor media setting / attachment id / plugin image.
	 *
	 * @param mixed  $img   Array (id,url) | int | file name in assets/images.
	 * @param string $alt   Alt text.
	 * @param string $class Class.
	 * @param string $size  Size.
	 * @param array  $attrs Extra attributes.
	 * @return string
	 */
	public static function img( $img, $alt = '', $class = '', $size = 'large', $attrs = array() ) {
		$id  = 0;
		$url = '';
		if ( is_array( $img ) ) {
			$id  = ! empty( $img['id'] ) ? (int) $img['id'] : 0;
			$url = ! empty( $img['url'] ) ? $img['url'] : '';
		} elseif ( is_numeric( $img ) ) {
			$id = (int) $img;
		} elseif ( is_string( $img ) && '' !== $img ) {
			$url = preg_match( '/^[a-z0-9-]+\.(jpg|png|webp)$/', $img ) ? AMK_URL . 'assets/images/' . $img : $img;
		}
		// Bundled photo? Use the copy the setup imported into the Media Library (gives srcset).
		if ( ! $id && $url && 0 === strpos( $url, AMK_URL . 'assets/images/' ) ) {
			$map  = (array) get_option( 'amk_media', array() );
			$file = basename( $url );
			if ( ! empty( $map[ $file ] ) && wp_attachment_is_image( (int) $map[ $file ] ) ) {
				$id = (int) $map[ $file ];
			}
		}
		$attrs = array_merge( array( 'class' => $class, 'loading' => 'lazy', 'decoding' => 'async' ), $attrs );
		if ( $id && wp_attachment_is_image( $id ) ) {
			$attrs['alt'] = '' !== $alt ? $alt : (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			return wp_get_attachment_image( $id, $size, false, $attrs );
		}
		if ( ! $url ) {
			return '';
		}
		$a = '';
		foreach ( $attrs as $k => $v ) {
			if ( '' !== $v && null !== $v ) {
				$a .= ' ' . $k . '="' . esc_attr( $v ) . '"';
			}
		}
		return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '"' . $a . '>';
	}

	/**
	 * Placeholder image used when nothing was chosen.
	 *
	 * @param string $file Default file.
	 * @param mixed  $img  Chosen image.
	 * @return mixed
	 */
	public static function img_or( $img, $file ) {
		if ( is_array( $img ) && ( ! empty( $img['id'] ) || ! empty( $img['url'] ) ) ) {
			// Elementor's own "placeholder.png" means "nothing chosen".
			if ( empty( $img['id'] ) && false !== strpos( (string) $img['url'], 'placeholder.png' ) ) {
				return $file;
			}
			return $img;
		}
		return $img ? $img : $file;
	}

	/* ---------------------------------------------------------------------
	 * Forms
	 * ------------------------------------------------------------------- */

	/**
	 * Notice area for a form (no-JS result + aria-live).
	 *
	 * @param string $form Form.
	 * @return array html, old
	 */
	public static function form_status( $form ) {
		$st = AMK_Forms::nojs_status( $form );
		if ( ! $st ) {
			return array( 'html' => '<div class="amk-form__status" role="status" aria-live="polite"></div>', 'old' => array(), 'ok' => false );
		}
		$cls = $st['ok'] ? 'is-success' : 'is-error';
		return array(
			'html' => '<div class="amk-form__status ' . $cls . '" role="status" aria-live="polite" tabindex="-1">' . esc_html( $st['message'] ) . '</div>',
			'old'  => $st['ok'] ? array() : $st['old'],
			'ok'   => $st['ok'],
		);
	}

	/**
	 * Form field.
	 *
	 * @param string $type    text|email|tel|textarea|select|checkbox|password.
	 * @param string $name    Name.
	 * @param string $label   Label.
	 * @param array  $o       id, value, required, options, autocomplete, class, rows, help, attrs.
	 * @return string
	 */
	public static function field( $type, $name, $label, $o = array() ) {
		static $n = 0;
		++$n;
		$o     = wp_parse_args( $o, array( 'id' => 'amk-f-' . $name . '-' . $n, 'value' => '', 'required' => false, 'options' => array(), 'autocomplete' => '', 'class' => '', 'rows' => 5, 'help' => '', 'attrs' => '', 'wide' => false ) );
		$id    = $o['id'];
		$req   = $o['required'] ? ' required aria-required="true"' : '';
		$ac    = $o['autocomplete'] ? ' autocomplete="' . esc_attr( $o['autocomplete'] ) . '"' : '';
		$err   = '<span class="amk-field__error" id="' . esc_attr( $id ) . '-err" data-amk-error="' . esc_attr( $name ) . '"></span>';
		$desc  = ' aria-describedby="' . esc_attr( $id ) . '-err' . ( $o['help'] ? ' ' . esc_attr( $id ) . '-help' : '' ) . '"';
		$help  = $o['help'] ? '<span class="amk-field__help" id="' . esc_attr( $id ) . '-help">' . esc_html( $o['help'] ) . '</span>' : '';
		$wrap  = 'amk-field amk-field--' . $type . ( $o['wide'] ? ' amk-field--wide' : '' ) . ( $o['class'] ? ' ' . $o['class'] : '' );
		$star  = $o['required'] ? '' : ' <span class="amk-field__opt">' . esc_html__( '(optional)', 'amk-platform' ) . '</span>';
		if ( 'checkbox' === $type ) {
			return '<div class="' . esc_attr( $wrap ) . '"><label class="amk-check" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $o['value'] ), true, false ) . $req . $desc . $o['attrs'] . '><span>' . wp_kses( $label, array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ) . '</span></label>' . $help . $err . '</div>';
		}
		$html = '<div class="' . esc_attr( $wrap ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ( 'radio' === $type ? '' : $star ) . '</label>';
		if ( 'textarea' === $type ) {
			$html .= '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="' . (int) $o['rows'] . '"' . $req . $desc . $o['attrs'] . '>' . esc_textarea( $o['value'] ) . '</textarea>';
		} elseif ( 'select' === $type ) {
			$html .= '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $req . $desc . $o['attrs'] . '>';
			foreach ( $o['options'] as $k => $l ) {
				$html .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $o['value'], (string) $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$html .= '</select>';
		} else {
			$html .= '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( 'password' === $type ? '' : $o['value'] ) . '"' . $req . $ac . $desc . $o['attrs'] . '>';
		}
		return $html . $help . $err . '</div>';
	}

	/**
	 * Privacy consent label with links.
	 *
	 * @param string $text Text (use {terms} and {privacy}).
	 * @return string
	 */
	public static function consent_label( $text ) {
		$text  = esc_html( $text );
		$terms = amk_page_id( 'terms' ) ? '<a href="' . esc_url( amk_page_url( 'terms' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'terms & conditions', 'amk-platform' ) . '</a>' : esc_html__( 'terms & conditions', 'amk-platform' );
		$priv  = amk_page_id( 'privacy' ) ? '<a href="' . esc_url( amk_page_url( 'privacy' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'amk-platform' ) . '</a>' : esc_html__( 'privacy policy', 'amk-platform' );
		return str_replace( array( '{terms}', '{privacy}' ), array( $terms, $priv ), $text );
	}

	/**
	 * Hidden fields for public forms.
	 *
	 * @param string $form Form key.
	 * @return string
	 */
	public static function hidden( $form ) {
		return '<input type="hidden" name="action" value="amk_form"><input type="hidden" name="amk_form" value="' . esc_attr( $form ) . '">'
			. '<input type="hidden" name="amk_page" value="' . esc_attr( self::current_url() ) . '">'
			. AMK_Security::fields( $form );
	}

	/**
	 * Current URL (no query noise).
	 *
	 * @return string
	 */
	public static function current_url() {
		$req = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$url = home_url( (string) wp_parse_url( $req, PHP_URL_PATH ) );
		return esc_url_raw( $url );
	}

	/**
	 * Enquiry form.
	 *
	 * @param array $o Options.
	 * @return string
	 */
	public static function enquiry_form( $o = array() ) {
		$o      = wp_parse_args(
			$o,
			array(
				'title'         => __( 'Send an enquiry', 'amk-platform' ),
				'name_label'    => __( 'Parent / guardian name', 'amk-platform' ),
				'email_label'   => __( 'Email', 'amk-platform' ),
				'phone_label'   => __( 'Phone', 'amk-platform' ),
				'method_label'  => __( 'How should I reply?', 'amk-platform' ),
				'year_label'    => __( 'Child\'s year group', 'amk-platform' ),
				'topic_label'   => __( 'I\'m enquiring about', 'amk-platform' ),
				'message_label' => __( 'Message', 'amk-platform' ),
				'consent'       => __( 'I agree to the {terms} and {privacy}.', 'amk-platform' ),
				'button'        => __( 'Send enquiry', 'amk-platform' ),
				'recipients'    => '',
				'default_topic' => '',
			)
		);
		$st     = self::form_status( 'enquiry' );
		$old    = $st['old'];
		$topics = AMK_Forms::topics();
		$pre    = isset( $_GET['enquiry'] ) ? sanitize_key( wp_unslash( $_GET['enquiry'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$topic  = isset( $old['topic'] ) ? $old['topic'] : ( isset( $topics[ $pre ] ) ? $pre : ( isset( $topics[ $o['default_topic'] ] ) ? $o['default_topic'] : 'discovery-call' ) );
		$v      = function ( $k ) use ( $old ) {
			return isset( $old[ $k ] ) ? $old[ $k ] : '';
		};
		$html  = '<form class="amk-form amk-form--enquiry" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-amk-form="enquiry" novalidate>';
		$html .= self::text( $o['title'], 'h2', 'amk-form__title amk-h3' );
		$html .= $st['html'];
		$html .= self::hidden( 'enquiry' );
		if ( $o['recipients'] ) {
			$html .= '<input type="hidden" name="amk_rcpt" value="' . esc_attr( AMK_Forms::sign( $o['recipients'] ) ) . '">';
		}
		$html .= '<div class="amk-form__grid">';
		$html .= self::field( 'text', 'name', $o['name_label'], array( 'required' => true, 'autocomplete' => 'name', 'value' => $v( 'name' ) ) );
		$html .= self::field( 'email', 'email', $o['email_label'], array( 'required' => true, 'autocomplete' => 'email', 'value' => $v( 'email' ) ) );
		$html .= self::field( 'tel', 'phone', $o['phone_label'], array( 'autocomplete' => 'tel', 'value' => $v( 'phone' ), 'help' => __( 'Needed if you would like a call back.', 'amk-platform' ) ) );
		$html .= self::field( 'select', 'year', $o['year_label'], array( 'options' => array( '' => __( 'Choose…', 'amk-platform' ), 'Year 10' => __( 'Year 10', 'amk-platform' ), 'Year 11' => __( 'Year 11', 'amk-platform' ), 'Other' => __( 'Other', 'amk-platform' ) ), 'value' => $v( 'year' ) ) );
		$html .= '<fieldset class="amk-field amk-field--wide amk-field--radios"><legend>' . esc_html( $o['method_label'] ) . '</legend><div class="amk-radios">';
		$method = 'phone' === $v( 'method' ) ? 'phone' : 'email';
		foreach ( array( 'email' => __( 'By email', 'amk-platform' ), 'phone' => __( 'By phone', 'amk-platform' ) ) as $k => $l ) {
			$html .= '<label class="amk-radio"><input type="radio" name="method" value="' . esc_attr( $k ) . '"' . checked( $method, $k, false ) . '><span>' . esc_html( $l ) . '</span></label>';
		}
		$html .= '</div></fieldset>';
		$html .= self::field( 'select', 'topic', $o['topic_label'], array( 'required' => true, 'options' => $topics, 'value' => $topic, 'wide' => true ) );
		$html .= self::field( 'textarea', 'message', $o['message_label'], array( 'required' => true, 'value' => $v( 'message' ), 'wide' => true ) );
		$html .= self::field( 'checkbox', 'consent', self::consent_label( $o['consent'] ), array( 'required' => true, 'wide' => true ) );
		$html .= '</div><button type="submit" class="amk-btn amk-btn--gold amk-btn--lg" data-amk-submit>' . esc_html( $o['button'] ) . '</button>';
		$html .= '</form>';
		return $html;
	}

	/**
	 * Newsletter form.
	 *
	 * @param array $o Options.
	 * @return string
	 */
	public static function newsletter_form( $o = array() ) {
		$o    = wp_parse_args(
			$o,
			array(
				'label'   => __( 'Email address', 'amk-platform' ),
				'placeholder' => __( 'Your email', 'amk-platform' ),
				'button'  => __( 'Join', 'amk-platform' ),
				'consent' => __( 'Occasional emails when new resources and masterclasses go live. Unsubscribe any time.', 'amk-platform' ),
				'dark'    => true,
			)
		);
		$st   = self::form_status( 'newsletter' );
		$html = '<form class="amk-form amk-form--newsletter' . ( $o['dark'] ? ' amk-form--dark' : '' ) . '" id="amk-newsletter" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-amk-form="newsletter" novalidate>';
		$html .= self::hidden( 'newsletter' );
		$html .= '<input type="hidden" name="amk_consent" value="' . esc_attr( AMK_Forms::sign( $o['consent'] ) ) . '">';
		$id    = 'amk-nl-' . wp_rand( 100, 99999 );
		$html .= '<label class="amk-sr" for="' . esc_attr( $id ) . '">' . esc_html( $o['label'] ) . '</label>';
		$html .= '<div class="amk-inline"><input type="email" id="' . esc_attr( $id ) . '" name="email" required autocomplete="email" placeholder="' . esc_attr( $o['placeholder'] ) . '" aria-describedby="' . esc_attr( $id ) . '-c"><button type="submit" class="amk-btn amk-btn--gold" data-amk-submit>' . esc_html( $o['button'] ) . '</button></div>';
		$html .= '<p class="amk-form__consent" id="' . esc_attr( $id ) . '-c">' . esc_html( $o['consent'] ) . '</p>';
		$html .= $st['html'] . '</form>';
		return $html;
	}

	/**
	 * Review form.
	 *
	 * @param array $o Options.
	 * @return string
	 */
	public static function review_form( $o = array() ) {
		$o    = wp_parse_args(
			$o,
			array(
				'name_label'   => __( 'Your name', 'amk-platform' ),
				'who_label'    => __( 'I am a…', 'amk-platform' ),
				'review_label' => __( 'Your review', 'amk-platform' ),
				'consent'      => __( 'I agree that my review and first name may be shown on this website. See the {privacy}.', 'amk-platform' ),
				'button'       => __( 'Submit review', 'amk-platform' ),
			)
		);
		$st   = self::form_status( 'review' );
		$old  = $st['old'];
		$html = '<form class="amk-form amk-form--review" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-amk-form="review" novalidate>';
		$html .= $st['html'] . self::hidden( 'review' ) . '<div class="amk-form__grid">';
		$html .= self::field( 'text', 'name', $o['name_label'], array( 'required' => true, 'autocomplete' => 'name', 'value' => isset( $old['name'] ) ? $old['name'] : '' ) );
		$html .= self::field( 'select', 'who', $o['who_label'], array( 'options' => array( 'parent' => __( 'Parent', 'amk-platform' ), 'student' => __( 'Student', 'amk-platform' ) ), 'value' => isset( $old['who'] ) ? $old['who'] : 'parent' ) );
		$html .= self::field( 'textarea', 'review', $o['review_label'], array( 'required' => true, 'rows' => 4, 'wide' => true, 'value' => isset( $old['review'] ) ? $old['review'] : '' ) );
		$html .= self::field( 'checkbox', 'consent', self::consent_label( $o['consent'] ), array( 'required' => true, 'wide' => true ) );
		$html .= '</div><button type="submit" class="amk-btn amk-btn--navy" data-amk-submit>' . esc_html( $o['button'] ) . '</button></form>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * FAQs, timetable, masterclasses, testimonials
	 * ------------------------------------------------------------------- */

	/**
	 * Accordion.
	 *
	 * @param array $items q/a pairs.
	 * @param array $o     open_first, id.
	 * @return string
	 */
	public static function accordion( $items, $o = array() ) {
		$o    = wp_parse_args( $o, array( 'open_first' => true, 'id' => 'amk-acc-' . wp_rand( 100, 99999 ), 'legal' => false ) );
		$html = '<div class="amk-acc" data-amk-accordion>';
		$i    = 0;
		foreach ( $items as $it ) {
			$q = isset( $it['q'] ) ? $it['q'] : '';
			$a = isset( $it['a'] ) ? $it['a'] : '';
			if ( ! self::visible( $q ) ) {
				continue;
			}
			$a_ph = ! $o['legal'] && amk_has_placeholder( $a );
			if ( $a_ph && ! self::can_see_notes() ) {
				continue; // Unanswered placeholder questions stay hidden from visitors.
			}
			$open  = $o['open_first'] && 0 === $i;
			$pid   = $o['id'] . '-' . $i;
			$html .= '<div class="amk-acc__item' . ( $open ? ' is-open' : '' ) . ( $a_ph ? ' amk-placeholder' : '' ) . '">';
			$html .= '<h3 class="amk-acc__h"><button type="button" class="amk-acc__btn" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $pid ) . '" id="' . esc_attr( $pid ) . '-b"><span>' . esc_html( $q ) . '</span><span class="amk-acc__icon" aria-hidden="true">+</span></button></h3>';
			$html .= '<div class="amk-acc__panel" id="' . esc_attr( $pid ) . '" role="region" aria-labelledby="' . esc_attr( $pid ) . '-b"' . ( $open ? '' : ' hidden' ) . '>' . ( $o['legal'] ? AMK_Legal::body( $a ) : wpautop( esc_html( self::tokens( $a ) ) ) ) . '</div></div>';
			++$i;
		}
		return $i ? $html . '</div>' : '';
	}

	/**
	 * FAQ items from the FAQ post type.
	 *
	 * @param string $group Group.
	 * @param int    $limit Limit.
	 * @return array
	 */
	public static function faq_items( $group = 'all', $limit = 50 ) {
		$out = array();
		foreach ( AMK_CPTs::faqs( $group, $limit ) as $p ) {
			$out[] = array( 'q' => get_the_title( $p ), 'a' => wp_strip_all_tags( $p->post_content ) );
		}
		return $out;
	}

	/**
	 * Availability pill for a class group.
	 *
	 * @param int $gid Group.
	 * @return string
	 */
	public static function availability_pill( $gid ) {
		$a = AMK_LMS::class_availability( $gid );
		if ( 'full' === $a['status'] ) {
			return '<span class="amk-pill amk-pill--full">' . esc_html__( 'Full – join waitlist', 'amk-platform' ) . '</span>';
		}
		if ( 'filling' === $a['status'] ) {
			/* translators: %d places */
			$t = $a['total'] ? sprintf( _n( 'Filling fast · %d place left', 'Filling fast · %d places left', $a['left'], 'amk-platform' ), $a['left'] ) : __( 'Filling fast', 'amk-platform' );
			return '<span class="amk-pill amk-pill--filling">' . esc_html( $t ) . '</span>';
		}
		/* translators: %d places */
		$t = $a['total'] ? sprintf( _n( '%d place left', '%d places left', $a['left'], 'amk-platform' ), $a['left'] ) : __( 'Places available', 'amk-platform' );
		return '<span class="amk-pill amk-pill--open">' . esc_html( $t ) . '</span>';
	}

	/**
	 * Timetable table.
	 *
	 * @param array $o show_year, masterclasses, request_label, waitlist_label, reserve_label.
	 * @return string
	 */
	public static function timetable( $o = array() ) {
		$o      = wp_parse_args(
			$o,
			array(
				'show_year'      => true,
				'masterclasses'  => false,
				'request_label'  => __( 'Request a place', 'amk-platform' ),
				'waitlist_label' => __( 'Join waitlist', 'amk-platform' ),
				'reserve_label'  => __( 'Reserve', 'amk-platform' ),
			)
		);
		$groups = AMK_LMS::class_groups();
		$years  = AMK_CPTs::options( 'year' );
		$days   = AMK_CPTs::options( 'day' );
		$rows   = '';
		foreach ( $groups as $g ) {
			$a     = AMK_LMS::class_availability( $g->ID );
			$full  = 'full' === $a['status'];
			$y     = get_post_meta( $g->ID, '_amk_year', true );
			$d     = get_post_meta( $g->ID, '_amk_day', true );
			$btn   = $full ? self::btn( $o['waitlist_label'], amk_contact_url( 'waitlist-' . $g->ID ), 'outline', array( 'size' => 'sm' ) ) : self::btn( $o['request_label'], amk_contact_url( 'class-' . $g->ID ), 'navy', array( 'size' => 'sm' ) );
			$rows .= '<tr><th scope="row">' . esc_html( get_the_title( $g ) ) . '</th>';
			if ( $o['show_year'] ) {
				$rows .= '<td data-label="' . esc_attr__( 'Year group', 'amk-platform' ) . '">' . esc_html( isset( $years[ $y ] ) ? $years[ $y ] : '' ) . '</td>';
			}
			$rows .= '<td data-label="' . esc_attr__( 'Day', 'amk-platform' ) . '">' . esc_html( isset( $days[ $d ] ) ? $days[ $d ] : '' ) . '</td>';
			$rows .= '<td data-label="' . esc_attr__( 'Time', 'amk-platform' ) . '">' . esc_html( AMK_LMS::time_range( get_post_meta( $g->ID, '_amk_start', true ), get_post_meta( $g->ID, '_amk_end', true ) ) ) . '</td>';
			$rows .= '<td data-label="' . esc_attr__( 'Availability', 'amk-platform' ) . '">' . self::availability_pill( $g->ID ) . '</td><td class="amk-table__action">' . $btn . '</td></tr>';
		}
		if ( $o['masterclasses'] ) {
			foreach ( AMK_LMS::upcoming_masterclasses( 3 ) as $m ) {
				$left  = AMK_Woo::masterclass_places_left( $m->ID );
				$t     = AMK_LMS::masterclass_times( $m->ID );
				$pill  = ( null !== $left && 0 === $left ) ? '<span class="amk-pill amk-pill--full">' . esc_html__( 'Sold out', 'amk-platform' ) . '</span>' : ( ( null !== $left && $left <= 3 ) ? '<span class="amk-pill amk-pill--filling">' . esc_html__( 'Filling fast', 'amk-platform' ) . '</span>' : '<span class="amk-pill amk-pill--open">' . esc_html__( 'Places available', 'amk-platform' ) . '</span>' );
				$btn   = ( null !== $left && 0 === $left ) ? '' : self::btn( $o['reserve_label'], AMK_Woo::masterclass_url( $m->ID ), 'gold', array( 'size' => 'sm' ) );
				/* translators: %s title */
				$rows .= '<tr><th scope="row">' . esc_html( sprintf( __( 'Masterclass: %s', 'amk-platform' ), get_the_title( $m ) ) ) . '</th>';
				if ( $o['show_year'] ) {
					$rows .= '<td data-label="' . esc_attr__( 'Year group', 'amk-platform' ) . '">' . esc_html__( 'Any GCSE student', 'amk-platform' ) . '</td>';
				}
				$rows .= '<td data-label="' . esc_attr__( 'Day', 'amk-platform' ) . '">' . esc_html( $t['start'] ? wp_date( 'D j M', $t['start']->getTimestamp() ) : '' ) . '</td>';
				$rows .= '<td data-label="' . esc_attr__( 'Time', 'amk-platform' ) . '">' . esc_html( AMK_LMS::time_range( get_post_meta( $m->ID, '_amk_start', true ), get_post_meta( $m->ID, '_amk_end', true ) ) ) . '</td>';
				$rows .= '<td data-label="' . esc_attr__( 'Availability', 'amk-platform' ) . '">' . $pill . '</td><td class="amk-table__action">' . $btn . '</td></tr>';
			}
		}
		if ( ! $rows ) {
			return '<p class="amk-empty">' . esc_html__( 'The timetable for next term will appear here soon. Get in touch to register your interest.', 'amk-platform' ) . '</p>';
		}
		$head = '<tr><th scope="col">' . esc_html__( 'Class', 'amk-platform' ) . '</th>' . ( $o['show_year'] ? '<th scope="col">' . esc_html__( 'Year group', 'amk-platform' ) . '</th>' : '' ) . '<th scope="col">' . esc_html__( 'Day', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Time', 'amk-platform' ) . '</th><th scope="col">' . esc_html__( 'Availability', 'amk-platform' ) . '</th><th scope="col"><span class="amk-sr">' . esc_html__( 'Action', 'amk-platform' ) . '</span></th></tr>';
		return '<div class="amk-table-wrap"><table class="amk-table amk-table--timetable"><thead>' . $head . '</thead><tbody>' . $rows . '</tbody></table></div>';
	}

	/**
	 * Masterclass cards.
	 *
	 * @param array $o count, reserve_label, empty.
	 * @return string
	 */
	public static function masterclass_cards( $o = array() ) {
		$o    = wp_parse_args( $o, array( 'count' => 3, 'reserve_label' => __( 'Reserve', 'amk-platform' ), 'empty' => __( 'New masterclasses will be announced soon. Join the mailing list or get in touch to hear first.', 'amk-platform' ) ) );
		$list = AMK_LMS::upcoming_masterclasses( max( 1, (int) $o['count'] ) );
		if ( ! $list ) {
			return '<p class="amk-empty">' . esc_html( $o['empty'] ) . '</p>';
		}
		$html = '<div class="amk-grid amk-grid--3">';
		foreach ( $list as $m ) {
			$left  = AMK_Woo::masterclass_places_left( $m->ID );
			$sold  = null !== $left && 0 === $left;
			$cap   = (int) get_post_meta( $m->ID, '_amk_capacity', true );
			$html .= '<article class="amk-mc amk-lift amk-reveal">';
			$html .= '<span class="amk-mc__when">' . esc_html( AMK_LMS::masterclass_when( $m->ID ) ) . '</span>';
			$html .= '<h3 class="amk-mc__title">' . esc_html( get_the_title( $m ) ) . '</h3>';
			if ( $m->post_excerpt ) {
				$html .= self::text( $m->post_excerpt, 'p', 'amk-mc__text' );
			}
			if ( $sold ) {
				$html .= '<span class="amk-pill amk-pill--full">' . esc_html__( 'Sold out', 'amk-platform' ) . '</span>';
			} elseif ( null !== $left && $cap ) {
				/* translators: 1 left 2 capacity */
				$html .= '<span class="amk-mc__places">' . esc_html( sprintf( __( '%1$d of %2$d places left', 'amk-platform' ), $left, $cap ) ) . '</span>';
			}
			$html .= '<div class="amk-mc__foot"><strong class="amk-price">' . esc_html( AMK_Woo::masterclass_price( $m->ID ) ) . '</strong>' . ( $sold ? '' : self::btn( $o['reserve_label'], AMK_Woo::masterclass_url( $m->ID ), 'gold', array( 'size' => 'sm' ) ) ) . '</div>';
			$html .= '</article>';
		}
		return $html . '</div>';
	}

	/**
	 * Approved testimonials (never invented: empty → nothing for visitors).
	 *
	 * @param int  $limit          Limit.
	 * @param bool $featured_first Featured first.
	 * @return WP_Post[]
	 */
	public static function testimonials( $limit = 12, $featured_first = true ) {
		return AMK_CPTs::testimonials( $limit, $featured_first );
	}

	/**
	 * One testimonial figure (no star ratings are ever shown).
	 *
	 * @param WP_Post $p     Post.
	 * @param string  $class Class.
	 * @return string
	 */
	public static function testimonial( $p, $class = '' ) {
		$role = (string) get_post_meta( $p->ID, '_amk_role', true );
		return '<figure class="amk-quote ' . esc_attr( $class ) . '"><blockquote>' . wpautop( esc_html( '“' . trim( wp_strip_all_tags( $p->post_content ) ) . '”' ) ) . '</blockquote>'
			. '<figcaption><strong>' . esc_html( get_the_title( $p ) ) . '</strong>' . ( $role ? ' · ' . esc_html( $role ) : '' ) . '</figcaption></figure>';
	}

	/**
	 * Editor-only notice used when a section has nothing to show yet.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function editor_empty( $text ) {
		return self::can_see_notes() ? '<div class="amk-editor-note" role="note">' . esc_html( $text ) . '</div>' : '';
	}

	/**
	 * Contact details box.
	 *
	 * @param array $o title, show_reply, link_label.
	 * @return string
	 */
	public static function contact_box( $o = array() ) {
		$o     = wp_parse_args( $o, array( 'title' => __( 'Contact details', 'amk-platform' ), 'show_reply' => true, 'link_label' => '', 'class' => '' ) );
		$phone = amk_setting( 'phone' );
		$email = amk_setting( 'email' );
		$html  = '<div class="amk-contact-box ' . esc_attr( $o['class'] ) . '">' . self::text( $o['title'], 'strong', 'amk-contact-box__title' );
		if ( amk_tel_href( $phone ) ) {
			$html .= '<div class="amk-contact-box__row"><span>' . esc_html__( 'Phone', 'amk-platform' ) . '</span><a href="' . esc_url( amk_tel_href( $phone ), array( 'tel' ) ) . '">' . esc_html( $phone ) . '</a></div>';
		}
		if ( is_email( $email ) ) {
			$html .= '<div class="amk-contact-box__row"><span>' . esc_html__( 'Email', 'amk-platform' ) . '</span><a class="amk-break" href="' . esc_url( 'mailto:' . $email, array( 'mailto' ) ) . '">' . esc_html( $email ) . '</a></div>';
		}
		if ( $o['show_reply'] && amk_setting( 'reply_time' ) ) {
			$html .= '<div class="amk-contact-box__row"><span>' . esc_html__( 'Reply time', 'amk-platform' ) . '</span><strong>' . esc_html( amk_setting( 'reply_time' ) ) . '</strong></div>';
		}
		if ( $o['link_label'] ) {
			$html .= self::btn( $o['link_label'], amk_contact_url(), 'link' );
		}
		return $html . '</div>';
	}

	/**
	 * Visitor's plan (for the courses hero info box).
	 *
	 * @return string free|student|guest|parent
	 */
	public static function plan() {
		if ( ! is_user_logged_in() ) {
			return 'guest';
		}
		$uid = get_current_user_id();
		if ( current_user_can( 'manage_options' ) || AMK_Access::is_student( $uid ) ) {
			return 'student';
		}
		return AMK_Access::is_parent( $uid ) ? 'parent' : 'free';
	}
}
