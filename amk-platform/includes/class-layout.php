<?php
/**
 * Site header and footer: shared markup for the AMK Header / Footer widgets
 * and the site-wide header/footer printed on non-Elementor pages
 * (basket, checkout, My account, single lessons, 404, search…).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Header / footer.
 */
class AMK_Layout {

	/**
	 * Printed already on this request?
	 *
	 * @var array
	 */
	private static $printed = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'after_setup_theme', array( __CLASS__, 'menus' ) );
		add_action( 'wp', array( __CLASS__, 'maybe_global' ) );
	}

	/**
	 * Menu locations (optional: the widgets fall back to the design's links).
	 */
	public static function menus() {
		register_nav_menus(
			array(
				'amk_header'         => __( 'AMK header menu', 'amk-platform' ),
				'amk_footer_1'  => __( 'AMK footer — Explore', 'amk-platform' ),
				'amk_footer_2' => __( 'AMK footer — Students', 'amk-platform' ),
			)
		);
	}

	/**
	 * Should the site-wide header/footer be printed on this request?
	 *
	 * @return bool
	 */
	public static function wants_global() {
		if ( is_admin() || wp_doing_ajax() || ! amk_setting_on( 'global_header_footer' ) ) {
			return false;
		}
		if ( isset( $_GET['elementor-preview'] ) || ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return false;
		}
		if ( is_singular() ) {
			$tpl = get_page_template_slug( get_queried_object_id() );
			if ( in_array( $tpl, array( 'elementor_canvas' ), true ) ) {
				return false; // Canvas pages carry their own AMK Header / Footer widgets.
			}
		}
		$theme = get_template();
		$ok    = 'hello-elementor' === $theme;
		return (bool) apply_filters( 'amk_print_global_layout', $ok, $theme );
	}

	/**
	 * Register the site-wide output.
	 */
	public static function maybe_global() {
		if ( ! self::wants_global() ) {
			return;
		}
		add_filter( 'hello_elementor_header_footer', '__return_false' );
		add_filter( 'hello_elementor_enable_skip_link', '__return_false' );
		add_action( 'wp_body_open', array( __CLASS__, 'print_header' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'print_footer' ), 1 );
		add_filter(
			'body_class',
			function ( $c ) {
				$c[] = 'amk-global-layout';
				return $c;
			}
		);
	}

	/**
	 * Print the global header.
	 */
	public static function print_header() {
		if ( ! empty( self::$printed['header'] ) ) {
			return;
		}
		self::$printed['header'] = true;
		echo self::header_html( array( 'skip_target' => '#content' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}

	/**
	 * Print the global footer.
	 */
	public static function print_footer() {
		if ( ! empty( self::$printed['footer'] ) ) {
			return;
		}
		self::$printed['footer'] = true;
		echo self::footer_html( array() ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Default header links.
	 *
	 * @return array label => token
	 */
	public static function default_header_links() {
		return array(
			array( 'label' => __( 'Home', 'amk-platform' ), 'link' => 'amk:page:home' ),
			array( 'label' => __( 'About', 'amk-platform' ), 'link' => 'amk:page:about' ),
			array( 'label' => __( 'Classes', 'amk-platform' ), 'link' => 'amk:page:classes' ),
			array( 'label' => __( 'Courses', 'amk-platform' ), 'link' => 'amk:page:courses' ),
			array( 'label' => __( 'Resources', 'amk-platform' ), 'link' => 'amk:page:resources' ),
			array( 'label' => __( 'Testimonials', 'amk-platform' ), 'link' => 'amk:page:testimonials' ),
			array( 'label' => __( 'Contact', 'amk-platform' ), 'link' => 'amk:page:contact' ),
		);
	}

	/**
	 * Default footer columns.
	 *
	 * @return array
	 */
	public static function default_footer_links() {
		return array(
			'explore'  => array(
				array( 'label' => __( 'About', 'amk-platform' ), 'link' => 'amk:page:about' ),
				array( 'label' => __( 'Classes & timetable', 'amk-platform' ), 'link' => 'amk:page:classes' ),
				array( 'label' => __( 'Courses', 'amk-platform' ), 'link' => 'amk:page:courses' ),
				array( 'label' => __( 'Resources', 'amk-platform' ), 'link' => 'amk:page:resources' ),
				array( 'label' => __( 'Testimonials', 'amk-platform' ), 'link' => 'amk:page:testimonials' ),
			),
			'students' => array(
				array( 'label' => __( 'Log in', 'amk-platform' ), 'link' => 'amk:page:login' ),
				array( 'label' => __( 'Create free account', 'amk-platform' ), 'link' => 'amk:page:login?tab=signup' ),
				array( 'label' => __( 'My dashboard', 'amk-platform' ), 'link' => 'amk:page:dashboard' ),
				array( 'label' => __( 'FAQs & Terms', 'amk-platform' ), 'link' => 'amk:page:contact#help' ),
			),
		);
	}

	/**
	 * Links from a menu location, or the given defaults.
	 *
	 * @param string $location Location.
	 * @param array  $defaults Defaults (label/link).
	 * @return array label/url
	 */
	public static function links( $location, $defaults ) {
		$out       = array();
		$locations = get_nav_menu_locations();
		if ( $location && ! empty( $locations[ $location ] ) ) {
			$items = wp_get_nav_menu_items( $locations[ $location ] );
			if ( $items ) {
				foreach ( $items as $item ) {
					if ( (int) $item->menu_item_parent ) {
						continue;
					}
					$url = amk_normalize_url( $item->url );
					if ( $url ) {
						$out[] = array( 'label' => $item->title, 'url' => $url );
					}
				}
				return $out;
			}
		}
		foreach ( $defaults as $d ) {
			$url = amk_resolve_link( isset( $d['link'] ) ? $d['link'] : '' );
			if ( $url && ! empty( $d['label'] ) ) {
				$out[] = array( 'label' => $d['label'], 'url' => $url );
			}
		}
		return $out;
	}

	/**
	 * Is this URL the current page?
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_current( $url ) {
		$req  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$cur  = untrailingslashit( (string) wp_parse_url( $req, PHP_URL_PATH ) );
		$path = untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( $host && wp_parse_url( home_url(), PHP_URL_HOST ) !== $host ) {
			return false;
		}
		return $cur === $path;
	}

	/**
	 * Brand (logo or text mark).
	 *
	 * @param array $o Options: line1, line2, logo_id.
	 * @return string
	 */
	public static function brand( $o ) {
		$logo  = ! empty( $o['logo_id'] ) ? (int) $o['logo_id'] : (int) amk_setting( 'logo_id' );
		$name  = amk_setting( 'business_name' );
		$line1 = isset( $o['line1'] ) && '' !== $o['line1'] ? $o['line1'] : 'AMK English';
		$line2 = isset( $o['line2'] ) && '' !== $o['line2'] ? $o['line2'] : 'Tutoring';
		$html  = '<a class="amk-brand" href="' . esc_url( home_url( '/' ) ) . '" aria-label="' . esc_attr( $name . ' — ' . __( 'home', 'amk-platform' ) ) . '">';
		if ( $logo && wp_attachment_is_image( $logo ) ) {
			$html .= wp_get_attachment_image( $logo, 'medium', false, array( 'class' => 'amk-brand__logo', 'alt' => $name ) );
		} else {
			$html .= '<span class="amk-brand__mark" aria-hidden="true">' . esc_html( mb_substr( $line1, 0, 1 ) ) . '</span>';
			$html .= '<span class="amk-brand__text"><span class="amk-brand__name">' . esc_html( $line1 ) . '</span><span class="amk-brand__sub">' . esc_html( $line2 ) . '</span></span>';
		}
		return $html . '</a>';
	}

	/**
	 * Header markup.
	 *
	 * @param array $o Options.
	 * @return string
	 */
	public static function header_html( $o = array() ) {
		static $n = 0;
		++$n;
		$o     = wp_parse_args(
			$o,
			array(
				'topbar'        => amk_setting_on( 'topbar_on' ) ? 'yes' : '',
				'show_phone'    => 'yes',
				'show_email'    => 'yes',
				'topbar_label'  => amk_setting( 'topbar_label' ),
				'topbar_text'   => amk_setting( 'topbar_text' ),
				'topbar_link'   => amk_setting( 'topbar_link' ),
				'links'         => array(),
				'menu'          => 'amk_header',
				'login_label'   => __( 'Student log in', 'amk-platform' ),
				'signup_label'  => __( 'Sign up free', 'amk-platform' ),
				'dash_label'    => __( 'My dashboard', 'amk-platform' ),
				'logout_label'  => __( 'Log out', 'amk-platform' ),
				'sticky'        => '',
				'line1'         => '',
				'line2'         => '',
				'logo_id'       => 0,
				'skip_target'   => '#amk-content',
				'extra_class'   => '',
			)
		);
		$phone = amk_setting( 'phone' );
		$email = amk_setting( 'email' );
		$id    = 'amk-nav-' . $n;
		$html  = '<div class="amk amk-header-wrap' . ( 'yes' === $o['sticky'] ? ' amk-header-wrap--sticky' : '' ) . ( $o['extra_class'] ? ' ' . esc_attr( $o['extra_class'] ) : '' ) . '" data-amk-header>';
		$html .= '<a class="amk-skip" href="' . esc_attr( $o['skip_target'] ) . '">' . esc_html__( 'Skip to content', 'amk-platform' ) . '</a>';

		if ( 'yes' === $o['topbar'] ) {
			$contact = '';
			if ( 'yes' === $o['show_phone'] && amk_tel_href( $phone ) ) {
				$contact .= '<a href="' . esc_url( amk_tel_href( $phone ), array( 'tel' ) ) . '">' . AMK_Icons::get( 'phone', 14 ) . '<span>' . esc_html( $phone ) . '</span></a>';
			}
			if ( 'yes' === $o['show_email'] && is_email( $email ) ) {
				$contact .= '<a href="' . esc_url( 'mailto:' . $email, array( 'mailto' ) ) . '">' . AMK_Icons::get( 'mail', 14 ) . '<span class="amk-topbar__full">' . esc_html( $email ) . '</span><span class="amk-topbar__short" aria-hidden="true">' . esc_html__( 'Email us', 'amk-platform' ) . '</span></a>';
			}
			$news = '';
			if ( trim( (string) $o['topbar_text'] ) && ! amk_has_placeholder( $o['topbar_text'] ) ) {
				$inner = ( $o['topbar_label'] ? '<strong>' . esc_html( $o['topbar_label'] ) . '</strong> ' : '' ) . esc_html( $o['topbar_text'] );
				$url   = amk_resolve_link( $o['topbar_link'] );
				$news  = $url ? '<a class="amk-topbar__news" href="' . esc_url( $url ) . '">' . $inner . '</a>' : '<span class="amk-topbar__news">' . $inner . '</span>';
			}
			if ( $contact || $news ) {
				$html .= '<div class="amk-topbar"><div class="amk-topbar__contact">' . $contact . '</div>' . $news . '</div>';
			}
		}

		$links = $o['links'] ? self::links( '', $o['links'] ) : self::links( $o['menu'], self::default_header_links() );
		$nav   = '';
		foreach ( $links as $l ) {
			$cur  = self::is_current( $l['url'] );
			$nav .= '<a class="amk-nav__link' . ( $cur ? ' is-active' : '' ) . '" href="' . esc_url( $l['url'] ) . '"' . ( $cur ? ' aria-current="page"' : '' ) . '>' . esc_html( $l['label'] ) . '</a>';
		}

		if ( is_user_logged_in() ) {
			$actions = '<a class="amk-btn amk-btn--ghost" href="' . esc_url( amk_page_url( 'dashboard' ) ) . '">' . esc_html( $o['dash_label'] ) . '</a>'
				. '<a class="amk-btn amk-btn--navy" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html( $o['logout_label'] ) . '</a>';
		} else {
			$actions = '<a class="amk-btn amk-btn--ghost" href="' . esc_url( amk_page_url( 'login' ) ) . '">' . esc_html( $o['login_label'] ) . '</a>'
				. '<a class="amk-btn amk-btn--navy" href="' . esc_url( amk_page_url( 'login', '', array( 'tab' => 'signup' ) ) ) . '">' . esc_html( $o['signup_label'] ) . '</a>';
		}

		$html .= '<header class="amk-header">' . self::brand( $o );
		$html .= '<button type="button" class="amk-header__toggle" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">'
			. '<span class="amk-header__toggle-open">' . AMK_Icons::get( 'menu', 22 ) . '</span><span class="amk-header__toggle-close">' . AMK_Icons::get( 'close', 22 ) . '</span>'
			. '<span class="amk-sr">' . esc_html__( 'Menu', 'amk-platform' ) . '</span></button>';
		$html .= '<div class="amk-header__panel" id="' . esc_attr( $id ) . '">';
		$html .= '<nav class="amk-nav" aria-label="' . esc_attr__( 'Main', 'amk-platform' ) . '">' . $nav . '</nav>';
		$html .= '<div class="amk-header__actions">' . $actions . '</div>';
		$html .= '</div></header></div>';
		if ( '#amk-content' === $o['skip_target'] ) {
			// Landing point for the skip link on Elementor Canvas pages (right after the header).
			$html .= '<span id="amk-content" class="amk-skip-target" tabindex="-1"></span>';
		}
		return $html;
	}

	/**
	 * Social links (only filled ones).
	 *
	 * @return string
	 */
	public static function socials() {
		$out = '';
		foreach ( array( 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn' ) as $k => $label ) {
			$url = amk_normalize_url( amk_setting( 'social_' . $k ) );
			if ( $url ) {
				$out .= '<a class="amk-social__link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $label . ' ' . __( '(opens in a new tab)', 'amk-platform' ) ) . '">' . AMK_Icons::get( $k, 18 ) . '</a>';
			}
		}
		return $out ? '<div class="amk-social">' . $out . '</div>' : '';
	}

	/**
	 * Footer markup.
	 *
	 * @param array $o Options.
	 * @return string
	 */
	public static function footer_html( $o = array() ) {
		$defaults = self::default_footer_links();
		$o        = wp_parse_args(
			$o,
			array(
				'name'           => amk_setting( 'business_name' ),
				'about'          => amk_setting( 'footer_about' ),
				'show_social'    => 'yes',
				'col1_title'     => __( 'Explore', 'amk-platform' ),
				'col1_links'     => array(),
				'col2_title'     => __( 'Students', 'amk-platform' ),
				'col2_links'     => array(),
				'col3_title'     => __( 'Contact', 'amk-platform' ),
				'enquiry_label'  => __( 'Send an enquiry →', 'amk-platform' ),
				'enquiry_link'   => 'amk:page:contact#enquiry-form',
				'show_reply'     => '',
				'copyright'      => amk_setting( 'footer_copyright' ),
				'show_credit'    => amk_setting_on( 'orogo_credit' ) ? 'yes' : '',
				'col3_html'      => '',
			)
		);
		$col1     = $o['col1_links'] ? self::links( '', $o['col1_links'] ) : self::links( 'amk_footer_1', $defaults['explore'] );
		$col2     = $o['col2_links'] ? self::links( '', $o['col2_links'] ) : self::links( 'amk_footer_2', $defaults['students'] );
		$list     = function ( $links ) {
			$h = '';
			foreach ( $links as $l ) {
				$h .= '<li><a href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['label'] ) . '</a></li>';
			}
			return $h;
		};
		$phone    = amk_setting( 'phone' );
		$email    = amk_setting( 'email' );
		$contact  = '';
		if ( amk_tel_href( $phone ) ) {
			$contact .= '<li><a href="' . esc_url( amk_tel_href( $phone ), array( 'tel' ) ) . '">' . esc_html( $phone ) . '</a></li>';
		}
		if ( is_email( $email ) ) {
			$contact .= '<li><a href="' . esc_url( 'mailto:' . $email, array( 'mailto' ) ) . '">' . esc_html( $email ) . '</a></li>';
		}
		if ( 'yes' === $o['show_reply'] && amk_setting( 'reply_time' ) ) {
			$contact .= '<li class="amk-footer__note">' . esc_html( amk_setting( 'reply_time' ) ) . '</li>';
		}
		$enq = amk_resolve_link( $o['enquiry_link'] );
		if ( $enq && $o['enquiry_label'] ) {
			$contact .= '<li><a class="amk-footer__cta" href="' . esc_url( $enq ) . '">' . esc_html( $o['enquiry_label'] ) . '</a></li>';
		}

		$legal = array();
		foreach ( array( 'terms' => __( 'Terms', 'amk-platform' ), 'privacy' => __( 'Privacy', 'amk-platform' ), 'cookies' => __( 'Cookies', 'amk-platform' ) ) as $k => $label ) {
			if ( amk_page_id( $k ) && 'publish' === get_post_status( amk_page_id( $k ) ) ) {
				$legal[] = '<a href="' . esc_url( amk_page_url( $k ) ) . '">' . esc_html( $label ) . '</a>';
			}
		}

		$html  = '<footer class="amk amk-footer"><div class="amk-footer__inner">';
		$html .= '<div class="amk-footer__grid">';
		$html .= '<div class="amk-footer__about"><span class="amk-footer__name">' . esc_html( $o['name'] ) . '</span>';
		if ( $o['about'] ) {
			$html .= '<p>' . esc_html( $o['about'] ) . '</p>';
		}
		if ( 'yes' === $o['show_social'] ) {
			$html .= self::socials();
		}
		$html .= '</div>';
		if ( $col1 ) {
			$html .= '<div class="amk-footer__col"><strong class="amk-footer__title">' . esc_html( $o['col1_title'] ) . '</strong><ul>' . $list( $col1 ) . '</ul></div>';
		}
		if ( $col2 ) {
			$html .= '<div class="amk-footer__col"><strong class="amk-footer__title">' . esc_html( $o['col2_title'] ) . '</strong><ul>' . $list( $col2 ) . '</ul></div>';
		}
		if ( $o['col3_html'] ) {
			$html .= $o['col3_html']; // Built from escaped parts by the Footer widget.
		} elseif ( $contact ) {
			$html .= '<div class="amk-footer__col"><strong class="amk-footer__title">' . esc_html( $o['col3_title'] ) . '</strong><ul>' . $contact . '</ul></div>';
		}
		$html .= '</div><div class="amk-footer__bottom"><span>© ' . esc_html( wp_date( 'Y' ) . ' ' . $o['copyright'] );
		if ( $legal ) {
			$html .= ' · ' . implode( ' · ', $legal );
		}
		$html .= '</span>';
		if ( 'yes' === $o['show_credit'] ) {
			$html .= '<span>' . esc_html__( 'Designed & developed by OROGO ADVERTISING', 'amk-platform' ) . '</span>';
		}
		$html .= '</div></div></footer>';
		return $html;
	}
}
