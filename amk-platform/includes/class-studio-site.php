<?php
/**
 * AMK Studio REST API: Website content (2.4.0).
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/*
 * Top bar, contact and social links are the existing AMK settings. FAQs are the
 * amk_faq posts and legal pages the amk_legal_texts option. The Home and About
 * texts and photos are kept in the option amk_site_content: only what was changed
 * in Studio is stored there, per section ("slot"). Each AMK widget that shows a
 * slot has a "Use the text from AMK Studio" switch (on by default); it applies to
 * that widget on its own page only (Home or About), so the same widget on other
 * pages keeps its own settings. A field never changed in Studio keeps the value
 * set in Elementor.
 *
 * Every route uses AMK_Studio_API::perm(): logged in, REST nonce, manage_amk_content,
 * rate limit on changes.
 */

/**
 * Website content for AMK Studio.
 */
class AMK_Studio_Site {

	const CAP       = 'manage_amk_content';
	const OPTION    = 'amk_site_content';
	const MAX_STATS = 4;
	const MAX_PARAS = 8;
	const MAX_QUALS = 3;
	const MAX_FAQS  = 100;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		$id  = '(?P<id>\d+)';
		$r   = WP_REST_Server::READABLE;
		$w   = WP_REST_Server::CREATABLE;
		$d   = WP_REST_Server::DELETABLE;
		$map = array(
			array( '/site', $r, 'site', '' ),
			array( '/site/(?P<section>topbar|home|about|contact|social|aqa)', $w, 'save_section', 'write' ),
			array( '/site/photos/(?P<photo>hero|live|about|intro|cta)', $w, 'save_photo', 'upload' ),
			array( '/site/photos/(?P<photo>hero|live|about|intro|cta)', $d, 'reset_photo', 'write' ),
			array( '/site/faqs', $r, 'faqs', '' ),
			array( '/site/faqs', $w, 'create_faq', 'write' ),
			array( '/site/faqs/order', $w, 'order_faqs', 'write' ),
			array( '/site/faqs/' . $id, $w, 'update_faq', 'write' ),
			array( '/site/faqs/' . $id, $d, 'delete_faq', 'write' ),
			array( '/site/faqs/' . $id . '/restore', $w, 'restore_faq', 'write' ),
			array( '/site/legal', $r, 'legal', '' ),
			array( '/site/legal/(?P<doc>terms|privacy|cookies)', $w, 'save_legal', 'write' ),
			array( '/site/legal/(?P<doc>terms|privacy|cookies)/reset', $w, 'reset_legal', 'write' ),
		);
		foreach ( $map as $m ) {
			register_rest_route(
				AMK_Studio_API::NS,
				$m[0],
				array(
					'methods'             => $m[1],
					'callback'            => array( __CLASS__, $m[2] ),
					'permission_callback' => AMK_Studio_API::perm( self::CAP, $m[3] ),
				)
			);
		}
	}

	/* ---------------------------------------------------------------------
	 * The store and the widgets
	 * ------------------------------------------------------------------- */

	/**
	 * Studio sections shown by widgets: slot => widget name, page key.
	 *
	 * @return array
	 */
	public static function slots() {
		return array(
			'home_hero'   => array( 'amk-hero', 'home' ),
			'home_intro'  => array( 'amk-tutor-intro', 'home' ),
			'home_cta'    => array( 'amk-cta-photo', 'home' ),
			'about_hero'  => array( 'amk-page-hero', 'about' ),
			'about_story' => array( 'amk-story', 'about' ),
			'about_facts' => array( 'amk-stat-cards', 'about' ),
		);
	}

	/**
	 * Widgets that have the "Use the text from AMK Studio" switch: widget => page key ('' = every page).
	 *
	 * @return array
	 */
	public static function studio_widgets() {
		$out = array( 'amk-legal' => '' );
		foreach ( self::slots() as $slot ) {
			$out[ $slot[0] ] = $slot[1];
		}
		return $out;
	}

	/**
	 * What Studio has saved (only changed fields), per slot, plus 'about' (years, quals).
	 *
	 * @return array
	 */
	public static function store() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Save fields of one slot (merged with what is there).
	 *
	 * @param string $slot   Slot.
	 * @param array  $values Values.
	 */
	public static function put( $slot, $values ) {
		$s          = self::store();
		$s[ $slot ] = array_merge( isset( $s[ $slot ] ) && is_array( $s[ $slot ] ) ? $s[ $slot ] : array(), $values );
		update_option( self::OPTION, $s, true );
	}

	/**
	 * Forget fields of one slot (back to the widget's own value).
	 *
	 * @param string $slot Slot.
	 * @param array  $keys Keys.
	 */
	public static function forget( $slot, $keys ) {
		$s = self::store();
		foreach ( $keys as $k ) {
			unset( $s[ $slot ][ $k ] );
		}
		update_option( self::OPTION, $s, true );
	}

	/**
	 * The page being drawn (the Elementor document while Elementor draws one).
	 *
	 * @return int
	 */
	public static function current_post_id() {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) ) {
			$doc = \Elementor\Plugin::$instance->documents->get_current();
			if ( $doc ) {
				return (int) $doc->get_main_id();
			}
		}
		$id = (int) get_the_ID();
		return $id ? $id : (int) get_queried_object_id();
	}

	/**
	 * The slot a widget shows here, or ''.
	 *
	 * @param string $widget  Widget name.
	 * @param int    $post_id Page (default: the page being drawn).
	 * @return string
	 */
	public static function slot_for( $widget, $post_id = 0 ) {
		$post_id = $post_id ? (int) $post_id : self::current_post_id();
		foreach ( self::slots() as $slot => $def ) {
			if ( $widget === $def[0] ) {
				$page = amk_page_id( $def[1] );
				return ( $page && $page === $post_id ) ? $slot : '';
			}
		}
		return '';
	}

	/**
	 * Years teaching as shown on the website ("12+ years"), or '' when not given.
	 *
	 * @param string $years Years.
	 * @param string $what  'badge' or 'tick'.
	 * @return string
	 */
	public static function years_text( $years, $what = 'badge' ) {
		if ( '' === (string) $years ) {
			return '';
		}
		if ( 'tick' === $what ) {
			/* translators: %d: number of years */
			return sprintf( __( '%d+ years teaching', 'amk-platform' ), (int) $years );
		}
		/* translators: %d: number of years */
		return sprintf( __( '%d+ years', 'amk-platform' ), (int) $years );
	}

	/**
	 * Widget settings with the Studio content applied (called by every AMK widget before it draws).
	 *
	 * @param string $widget Widget name.
	 * @param array  $s      Settings.
	 * @param int    $post_id Page (default: the page being drawn).
	 * @return array
	 */
	public static function apply( $widget, $s, $post_id = 0 ) {
		if ( ! array_key_exists( $widget, self::studio_widgets() ) || ( isset( $s['amk_studio'] ) && 'yes' !== $s['amk_studio'] ) ) {
			return $s;
		}
		if ( 'amk-legal' === $widget ) {
			$key  = isset( $s['preset'] ) && '' !== $s['preset'] ? $s['preset'] : 'terms';
			$date = AMK_Legal::updated( $key );
			if ( $date ) {
				$s['updated'] = $date;
			}
			return $s;
		}
		$slot = self::slot_for( $widget, $post_id );
		if ( ! $slot ) {
			return $s;
		}
		$store = self::store();
		if ( ! empty( $store[ $slot ] ) && is_array( $store[ $slot ] ) ) {
			$s = array_merge( $s, $store[ $slot ] );
		}
		$about = isset( $store['about'] ) && is_array( $store['about'] ) ? $store['about'] : array();
		switch ( $slot ) {
			case 'home_hero':
				if ( isset( $store['home_hero']['aqa_on'] ) && '0' === $store['home_hero']['aqa_on'] ) {
					$s['badge']   = '';
					$s['card_on'] = '';
				}
				break;
			case 'about_hero':
				if ( array_key_exists( 'years', $about ) ) {
					$s['badge_value'] = self::years_text( $about['years'] );
				}
				break;
			case 'home_intro':
				if ( array_key_exists( 'years', $about ) ) {
					$ticks = array();
					foreach ( (array) ( isset( $s['ticks'] ) ? $s['ticks'] : array() ) as $t ) {
						$text = isset( $t['text'] ) ? (string) $t['text'] : '';
						if ( self::is_years_line( $text ) ) {
							$text = self::years_text( $about['years'], 'tick' );
							if ( '' === $text ) {
								continue;
							}
							$t['text'] = $text;
						}
						$ticks[] = $t;
					}
					$s['ticks'] = $ticks;
				}
				break;
			case 'about_facts':
				$s['cards'] = self::fact_cards( isset( $s['cards'] ) ? (array) $s['cards'] : array(), $about );
				break;
		}
		return $s;
	}

	/**
	 * Is this a "years teaching" line (the starter text or one Studio wrote)?
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function is_years_line( $text ) {
		return (bool) preg_match( '/^\s*(\[[^\]]*\]|\d+\+?)\s*years\s+teaching\s*$/iu', (string) $text );
	}

	/**
	 * Fact cards on the About page: the cards set in Elementor, with the years-teaching
	 * card and the qualification cards taken from Studio when Studio has them.
	 *
	 * @param array $cards Cards (value, label, dark).
	 * @param array $about Studio about values (years, quals).
	 * @return array
	 */
	public static function fact_cards( $cards, $about ) {
		$has_years = array_key_exists( 'years', $about );
		$has_quals = array_key_exists( 'quals', $about );
		if ( ! $has_years && ! $has_quals ) {
			return $cards;
		}
		$keep  = array();
		$years = null;
		foreach ( $cards as $c ) {
			$value = isset( $c['value'] ) ? (string) $c['value'] : '';
			$label = isset( $c['label'] ) ? (string) $c['label'] : '';
			$is_y  = (bool) preg_match( '/years?\s+teaching/i', $label );
			$is_q  = amk_has_placeholder( $value . ' ' . $label ) && ! $is_y;
			if ( $is_y && $has_years ) {
				$years = count( $keep );
				continue;
			}
			if ( $is_q && $has_quals ) {
				continue;
			}
			$keep[] = $c;
		}
		if ( $has_years && '' !== (string) $about['years'] ) {
			$card = array(
				'value' => (int) $about['years'] . '+',
				'label' => __( 'Years teaching', 'amk-platform' ),
				'dark'  => '',
			);
			array_splice( $keep, null === $years ? min( 1, count( $keep ) ) : $years, 0, array( $card ) );
		}
		if ( $has_quals ) {
			foreach ( (array) $about['quals'] as $q ) {
				if ( ! empty( $q['short'] ) ) {
					$keep[] = array(
						'value' => (string) $q['short'],
						'label' => isset( $q['what'] ) ? (string) $q['what'] : '',
						'dark'  => '',
					);
				}
			}
		}
		return $keep;
	}

	/**
	 * Defaults of an AMK widget (needs Elementor: the widget classes extend it).
	 *
	 * @param string $widget Widget name.
	 * @return array
	 */
	public static function widget_defaults( $widget ) {
		static $cache = array();
		if ( isset( $cache[ $widget ] ) ) {
			return $cache[ $widget ];
		}
		$cache[ $widget ] = array();
		if ( ! class_exists( '\Elementor\Widget_Base' ) || ! AMK_Plugin::elementor_ok() ) {
			return $cache[ $widget ];
		}
		require_once AMK_DIR . 'includes/widgets/class-widget-base.php';
		foreach ( AMK_Plugin::$widgets as $group => $classes ) {
			require_once AMK_DIR . 'includes/widgets/' . $group . '.php';
			foreach ( $classes as $class ) {
				if ( ! class_exists( $class ) ) {
					continue;
				}
				$w = new $class();
				if ( $widget === $w->get_name() ) {
					$cache[ $widget ] = $w->amk_defaults();
					return $cache[ $widget ];
				}
			}
		}
		return $cache[ $widget ];
	}

	/**
	 * The settings of the first widget of a type on a site page, as saved in Elementor
	 * (null when the page or the widget is not there).
	 *
	 * @param string $page   Page key.
	 * @param string $widget Widget name.
	 * @return array|null
	 */
	public static function page_widget( $page, $widget ) {
		$id = amk_page_id( $page );
		if ( ! $id ) {
			return null;
		}
		$raw  = get_post_meta( $id, '_elementor_data', true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $data ) ? self::find_widget( $data, $widget ) : null;
	}

	/**
	 * Find a widget in Elementor data.
	 *
	 * @param array  $elements Elements.
	 * @param string $widget   Widget name.
	 * @return array|null
	 */
	private static function find_widget( $elements, $widget ) {
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['widgetType'] ) && $widget === $el['widgetType'] ) {
				return isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$found = self::find_widget( $el['elements'], $widget );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * What a slot shows now: widget defaults, then Elementor, then Studio.
	 *
	 * @param string $slot Slot.
	 * @return array values, onPage, studioOn
	 */
	public static function effective( $slot ) {
		$def   = self::slots()[ $slot ];
		$saved = self::page_widget( $def[1], $def[0] );
		$store = self::store();
		$vals  = array_merge( self::widget_defaults( $def[0] ), (array) $saved, isset( $store[ $slot ] ) && is_array( $store[ $slot ] ) ? $store[ $slot ] : array() );
		return array(
			'values'   => $vals,
			'onPage'   => null !== $saved,
			'studioOn' => ! is_array( $saved ) || ! isset( $saved['amk_studio'] ) || 'yes' === $saved['amk_studio'],
		);
	}

	/**
	 * A photo setting as a URL for Studio's preview.
	 *
	 * @param mixed $img Setting (array url/id, id or bundled file name).
	 * @return string
	 */
	public static function photo_url( $img ) {
		if ( is_array( $img ) && ! empty( $img['id'] ) ) {
			$u = wp_get_attachment_image_url( (int) $img['id'], 'medium_large' );
			if ( $u ) {
				return $u;
			}
		}
		$url = is_array( $img ) && ! empty( $img['url'] ) ? (string) $img['url'] : '';
		if ( 0 === strpos( $url, AMK_URL . 'assets/images/' ) ) {
			$map  = (array) get_option( 'amk_media', array() );
			$file = basename( $url );
			if ( ! empty( $map[ $file ] ) ) {
				$u = wp_get_attachment_image_url( (int) $map[ $file ], 'medium_large' );
				if ( $u ) {
					return $u;
				}
			}
		}
		return $url;
	}

	/**
	 * Photos Studio can replace: key => slot, setting, alt setting, label, page.
	 *
	 * @return array
	 */
	public static function photos() {
		return array(
			'hero'  => array( 'home_hero', 'image', 'image_alt', __( 'Home: main photo', 'amk-platform' ), 'home' ),
			'live'  => array( 'home_hero', 'live_image', '', __( 'Home: "live class" card', 'amk-platform' ), 'home' ),
			'intro' => array( 'home_intro', 'image', 'image_alt', __( 'Home: "Meet your tutor" photo', 'amk-platform' ), 'home' ),
			'cta'   => array( 'home_cta', 'image', '', __( 'Home: banner at the bottom', 'amk-platform' ), 'home' ),
			'about' => array( 'about_hero', 'image', 'image_alt', __( 'About: your photo', 'amk-platform' ), 'about' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------- */

	/**
	 * Top bar link choices (site pages), plus the saved link when it is none of them.
	 *
	 * @param string $current Saved link.
	 * @return array value, label
	 */
	public static function link_choices( $current = '' ) {
		$out = array(
			array( 'amk:page:classes#masterclasses', __( 'Classes: masterclasses', 'amk-platform' ) ),
			array( 'amk:page:classes#timetable', __( 'Classes: timetable', 'amk-platform' ) ),
			array( 'amk:page:classes', __( 'Classes & timetable', 'amk-platform' ) ),
			array( 'amk:page:courses', __( 'Courses', 'amk-platform' ) ),
			array( 'amk:page:resources', __( 'Resources', 'amk-platform' ) ),
			array( 'amk:page:about', __( 'About', 'amk-platform' ) ),
			array( 'amk:page:testimonials', __( 'Reviews', 'amk-platform' ) ),
			array( 'amk:page:contact', __( 'Contact', 'amk-platform' ) ),
			array( 'amk:cta', __( 'Book a discovery call', 'amk-platform' ) ),
			array( 'amk:join', __( 'Join (membership)', 'amk-platform' ) ),
		);
		$values = array_map( fn( $c ) => $c[0], $out );
		if ( $current && 0 === strpos( $current, 'amk:' ) && ! in_array( $current, $values, true ) ) {
			$out[] = array( $current, amk_resolve_link( $current ) );
		}
		return array_map(
			fn( $c ) => array(
				'value' => $c[0],
				'label' => $c[1],
			),
			$out
		);
	}

	/**
	 * Details that still hold [example text], for Home and the Website content screen.
	 *
	 * @return array section, label
	 */
	public static function placeholders() {
		$out   = array();
		$store = self::store();
		$about = isset( $store['about'] ) && is_array( $store['about'] ) ? $store['about'] : array();
		$story = self::effective( 'about_story' );
		if ( $story['onPage'] ) {
			$left = 0;
			foreach ( (array) ( $story['values']['paras'] ?? array() ) as $p ) {
				$left += amk_has_placeholder( isset( $p['text'] ) ? (string) $p['text'] : '' ) ? 1 : 0;
			}
			if ( $left ) {
				/* translators: %d: number of paragraphs */
				$out[] = array( 'about', sprintf( _n( 'About: %d story paragraph still has example text', 'About: %d story paragraphs still have example text', $left, 'amk-platform' ), $left ) );
			}
		}
		$hero = self::effective( 'about_hero' );
		if ( $hero['onPage'] && amk_has_placeholder( (string) ( $hero['values']['text'] ?? '' ) ) ) {
			$out[] = array( 'about', __( 'About: the introduction under the heading', 'amk-platform' ) );
		}
		if ( $hero['onPage'] && ! array_key_exists( 'years', $about ) && amk_has_placeholder( (string) ( $hero['values']['badge_value'] ?? '' ) ) ) {
			$out[] = array( 'about', __( 'About: years teaching', 'amk-platform' ) );
		}
		$facts = self::effective( 'about_facts' );
		if ( $facts['onPage'] && ! array_key_exists( 'quals', $about ) ) {
			foreach ( (array) ( $facts['values']['cards'] ?? array() ) as $c ) {
				$text = ( $c['value'] ?? '' ) . ' ' . ( $c['label'] ?? '' );
				if ( amk_has_placeholder( $text ) && ! preg_match( '/years?\s+teaching/i', (string) ( $c['label'] ?? '' ) ) ) {
					$out[] = array( 'about', __( 'About: qualifications', 'amk-platform' ) );
					break;
				}
			}
		}
		$intro = self::effective( 'home_intro' );
		if ( $intro['onPage'] && amk_has_placeholder( (string) ( $intro['values']['text'] ?? '' ) ) ) {
			$out[] = array( 'about', __( 'Home: the "Meet your tutor" introduction', 'amk-platform' ) );
		}
		if ( preg_match( '/@gmail\.co\.uk$/i', (string) amk_setting( 'email' ) ) ) {
			$out[] = array( 'contact', __( 'Contact: check the public email address (Gmail addresses end in @gmail.com)', 'amk-platform' ) );
		}
		$faq_left = 0;
		foreach ( get_posts( array( 'post_type' => 'amk_faq', 'post_status' => 'publish', 'numberposts' => self::MAX_FAQS ) ) as $f ) {
			$faq_left += amk_has_placeholder( wp_strip_all_tags( $f->post_content ) ) ? 1 : 0;
		}
		if ( $faq_left ) {
			/* translators: %d: number of questions */
			$out[] = array( 'faqs', sprintf( _n( 'FAQs: %d answer still has example text (hidden from visitors)', 'FAQs: %d answers still have example text (hidden from visitors)', $faq_left, 'amk-platform' ), $faq_left ) );
		}
		foreach ( AMK_Legal::presets() as $key => $doc ) {
			$n = 0;
			foreach ( $doc['sections'] as $sec ) {
				$n += preg_match_all( '/\[[^\]]{1,400}\]/u', $sec[0] . ' ' . $sec[1] );
			}
			if ( $n ) {
				/* translators: 1: document title, 2: number of notes */
				$out[] = array( 'legal', sprintf( _n( '%1$s: %2$d note to fill in', '%1$s: %2$d notes to fill in', $n, 'amk-platform' ), $doc['title'], $n ) );
			}
		}
		return $out;
	}

	/**
	 * GET /site: every Website content section as Studio shows it.
	 *
	 * @return WP_REST_Response
	 */
	public static function site() {
		$set   = AMK_Settings::all();
		$store = self::store();
		$about = isset( $store['about'] ) && is_array( $store['about'] ) ? $store['about'] : array();
		$home  = self::effective( 'home_hero' );
		$hv    = $home['values'];
		$ah    = self::effective( 'about_hero' );
		$st    = self::effective( 'about_story' );
		$facts = self::effective( 'about_facts' );
		$stats = array();
		foreach ( (array) ( $hv['stats'] ?? array() ) as $x ) {
			$stats[] = array(
				'value' => (string) ( $x['value'] ?? '' ),
				'label' => (string) ( $x['label'] ?? '' ),
			);
		}
		$paras = array();
		foreach ( (array) ( $st['values']['paras'] ?? array() ) as $p ) {
			$paras[] = (string) ( $p['text'] ?? '' );
		}
		$quals = array();
		if ( array_key_exists( 'quals', $about ) ) {
			foreach ( (array) $about['quals'] as $q ) {
				$quals[] = array(
					'short' => (string) ( $q['short'] ?? '' ),
					'what'  => (string) ( $q['what'] ?? '' ),
				);
			}
		}
		$other = array();
		foreach ( self::fact_cards( (array) ( $facts['values']['cards'] ?? array() ), array( 'years' => '', 'quals' => array() ) ) as $c ) {
			$other[] = trim( ( $c['value'] ?? '' ) . ' · ' . ( $c['label'] ?? '' ), ' ·' );
		}
		$years = array_key_exists( 'years', $about ) ? (string) $about['years'] : '';
		if ( ! array_key_exists( 'years', $about ) && preg_match( '/^(\d+)\+?\s*years?$/i', trim( (string) ( $ah['values']['badge_value'] ?? '' ) ), $m ) ) {
			$years = $m[1];
		}
		$photos = array();
		foreach ( self::photos() as $key => $p ) {
			$eff      = self::effective( $p[0] );
			$photos[] = array(
				'key'     => $key,
				'label'   => $p[3],
				'url'     => self::photo_url( $eff['values'][ $p[1] ] ?? '' ),
				'alt'     => $p[2] ? (string) ( $eff['values'][ $p[2] ] ?? '' ) : '',
				'hasAlt'  => '' !== $p[2],
				'changed' => isset( $store[ $p[0] ][ $p[1] ] ),
				'onPage'  => $eff['onPage'],
				'preview' => amk_page_url( $p[4] ),
			);
		}
		$elementor = class_exists( '\Elementor\Plugin' ) && AMK_Plugin::elementor_ok();
		return rest_ensure_response(
			array(
				'elementor'    => $elementor,
				'topbar'       => array(
					'on'    => '1' === (string) $set['topbar_on'],
					'label' => (string) $set['topbar_label'],
					'text'  => (string) $set['topbar_text'],
					'link'  => (string) $set['topbar_link'],
					'links' => self::link_choices( (string) $set['topbar_link'] ),
				),
				'home'         => array(
					'onPage'   => $home['onPage'],
					'studioOn' => $home['studioOn'],
					'title'    => (string) ( $hv['title'] ?? '' ),
					'text'     => (string) ( $hv['text'] ?? '' ),
					'btn1'     => (string) ( $hv['btn1'] ?? '' ),
					'btn2'     => (string) ( $hv['btn2'] ?? '' ),
					'stats'    => $stats,
				),
				'about'        => array(
					'onPage'   => $ah['onPage'] || $st['onPage'],
					'studioOn' => $ah['studioOn'] && $st['studioOn'],
					'eyebrow'  => (string) ( $ah['values']['eyebrow'] ?? '' ),
					'title'    => (string) ( $ah['values']['title'] ?? '' ),
					'text'     => (string) ( $ah['values']['text'] ?? '' ),
					'storyTitle' => (string) ( $st['values']['title'] ?? '' ),
					'homeIntro'  => (string) ( self::effective( 'home_intro' )['values']['text'] ?? '' ),
					'paras'    => $paras,
					'years'    => $years,
					'quals'    => $quals,
					'otherCards' => $other,
				),
				'contact'      => array(
					'phone'     => (string) $set['phone'],
					'email'     => (string) $set['email'],
					'replyTime' => (string) $set['reply_time'],
					'booking'   => (string) $set['booking_url'],
					'cta'       => (string) $set['cta_label'],
				),
				'social'       => array(
					'instagram' => (string) $set['social_instagram'],
					'facebook'  => (string) $set['social_facebook'],
					'linkedin'  => (string) $set['social_linkedin'],
				),
				'aqa'          => array(
					'on'        => ! ( isset( $store['home_hero']['aqa_on'] ) && '0' === $store['home_hero']['aqa_on'] ),
					'tag'       => (string) ( $hv['badge_tag'] ?? '' ),
					'badge'     => (string) ( $hv['badge'] ?? '' ),
					'cardTitle' => (string) ( $hv['card_title'] ?? '' ),
					'cardText'  => (string) ( $hv['card_text'] ?? '' ),
				),
				'photos'       => $photos,
				'preview'      => array(
					'home'    => amk_page_url( 'home' ),
					'about'   => amk_page_url( 'about' ),
					'contact' => amk_page_url( 'contact' ),
				),
				'placeholders' => array_map(
					fn( $p ) => array(
						'section' => $p[0],
						'label'   => $p[1],
					),
					self::placeholders()
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Saving
	 * ------------------------------------------------------------------- */

	/**
	 * A trimmed one-line text from the request, or a 422 error.
	 *
	 * @param WP_REST_Request $req   Request.
	 * @param string          $key   Field.
	 * @param int             $max   Maximum length.
	 * @param string          $label Name of the field for the message.
	 * @param bool            $need  Required.
	 * @return string|WP_Error
	 */
	private static function line( $req, $key, $max, $label, $need = false ) {
		$v = trim( sanitize_text_field( (string) $req->get_param( $key ) ) );
		if ( $need && '' === $v ) {
			/* translators: %s: field name */
			return AMK_Studio_API::invalid( $key, sprintf( __( 'Please fill in %s.', 'amk-platform' ), $label ) );
		}
		if ( mb_strlen( $v ) > $max ) {
			/* translators: 1: field name, 2: number of characters */
			return AMK_Studio_API::invalid( $key, sprintf( __( '%1$s is too long: %2$d characters at most.', 'amk-platform' ), $label, $max ) );
		}
		return $v;
	}

	/**
	 * A trimmed multi-line text, or a 422 error.
	 *
	 * @param mixed  $raw   Raw value.
	 * @param string $field Field (for the error).
	 * @param int    $max   Maximum length.
	 * @param string $label Name of the field.
	 * @param bool   $need  Required.
	 * @return string|WP_Error
	 */
	private static function para( $raw, $field, $max, $label, $need = false ) {
		$v = trim( sanitize_textarea_field( (string) $raw ) );
		if ( $need && '' === $v ) {
			/* translators: %s: field name */
			return AMK_Studio_API::invalid( $field, sprintf( __( 'Please fill in %s.', 'amk-platform' ), $label ) );
		}
		if ( mb_strlen( $v ) > $max ) {
			/* translators: 1: field name, 2: number of characters */
			return AMK_Studio_API::invalid( $field, sprintf( __( '%1$s is too long: %2$d characters at most.', 'amk-platform' ), $label, $max ) );
		}
		return $v;
	}

	/**
	 * A web address (https:// added when missing), '' when empty, or a 422 error.
	 *
	 * @param string $raw   Raw value.
	 * @param string $field Field.
	 * @param string $host  Required host (e.g. instagram.com), or ''.
	 * @param string $name  Site name for the message.
	 * @return string|WP_Error
	 */
	public static function web_address( $raw, $field, $host = '', $name = '' ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $raw ) ) {
			$raw = 'https://' . $raw;
		}
		$url = esc_url_raw( $raw, array( 'http', 'https' ) );
		$h   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $url || '' === $h || false === strpos( $h, '.' ) || mb_strlen( $url ) > 500 ) {
			return AMK_Studio_API::invalid( $field, __( 'This doesn\'t look like a web address. Copy it from your browser\'s address bar.', 'amk-platform' ) );
		}
		if ( $host && $h !== $host && '.' . $host !== substr( $h, -1 - strlen( $host ) ) ) {
			/* translators: %s: site name, e.g. Instagram */
			return AMK_Studio_API::invalid( $field, sprintf( __( 'This isn\'t a %s link. Open your page there and copy the address.', 'amk-platform' ), $name ) );
		}
		return $url;
	}

	/**
	 * POST /site/{section}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_section( $req ) {
		$section = (string) $req['section'];
		$res     = call_user_func( array( __CLASS__, 'save_' . $section ), $req );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return self::site();
	}

	/**
	 * Top bar.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return true|WP_Error
	 */
	private static function save_topbar( $req ) {
		$on    = rest_sanitize_boolean( $req->get_param( 'on' ) );
		$label = self::line( $req, 'label', 20, __( 'the small label', 'amk-platform' ) );
		$text  = self::line( $req, 'text', 120, __( 'the announcement', 'amk-platform' ), $on );
		foreach ( array( $label, $text ) as $v ) {
			if ( is_wp_error( $v ) ) {
				return $v;
			}
		}
		$link = trim( (string) $req->get_param( 'link' ) );
		if ( '' !== $link ) {
			$choices = wp_list_pluck( self::link_choices( (string) amk_setting( 'topbar_link' ) ), 'value' );
			if ( ! in_array( $link, $choices, true ) ) {
				$link = self::web_address( $link, 'link' );
				if ( is_wp_error( $link ) ) {
					return $link;
				}
			}
		}
		AMK_Settings::update(
			array(
				'topbar_on'    => $on ? '1' : '0',
				'topbar_label' => $label,
				'topbar_text'  => $text,
				'topbar_link'  => $link,
			)
		);
		return true;
	}

	/**
	 * Home hero texts and key numbers.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return true|WP_Error
	 */
	private static function save_home( $req ) {
		$title = self::para( $req->get_param( 'title' ), 'title', 160, __( 'the heading', 'amk-platform' ), true );
		$text  = self::para( $req->get_param( 'text' ), 'text', 500, __( 'the text under the heading', 'amk-platform' ) );
		$btn1  = self::line( $req, 'btn1', 50, __( 'the main button', 'amk-platform' ), true );
		$btn2  = self::line( $req, 'btn2', 50, __( 'the second button', 'amk-platform' ) );
		foreach ( array( $title, $text, $btn1, $btn2 ) as $v ) {
			if ( is_wp_error( $v ) ) {
				return $v;
			}
		}
		$stats = array();
		$raw   = $req->get_param( 'stats' );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		if ( count( $raw ) > self::MAX_STATS ) {
			/* translators: %d: number */
			return AMK_Studio_API::invalid( 'stats', sprintf( __( 'Up to %d key numbers fit under the buttons.', 'amk-platform' ), self::MAX_STATS ) );
		}
		foreach ( array_values( $raw ) as $i => $x ) {
			$value = trim( sanitize_text_field( (string) ( is_array( $x ) && isset( $x['value'] ) ? $x['value'] : '' ) ) );
			$label = trim( sanitize_text_field( (string) ( is_array( $x ) && isset( $x['label'] ) ? $x['label'] : '' ) ) );
			if ( '' === $value && '' === $label ) {
				continue;
			}
			if ( '' === $value || mb_strlen( $value ) > 12 ) {
				return AMK_Studio_API::invalid( 'stats.' . $i . '.value', '' === $value ? __( 'Type the big text (e.g. 8–10), or remove this number.', 'amk-platform' ) : __( 'Keep the big text short: 12 characters at most.', 'amk-platform' ) );
			}
			if ( mb_strlen( $label ) > 40 ) {
				return AMK_Studio_API::invalid( 'stats.' . $i . '.label', __( 'Keep the small text short: 40 characters at most.', 'amk-platform' ) );
			}
			$stats[] = array(
				'_id'   => 'st' . $i,
				'value' => $value,
				'label' => $label,
			);
		}
		self::put(
			'home_hero',
			array(
				'title' => $title,
				'text'  => $text,
				'btn1'  => $btn1,
				'btn2'  => $btn2,
				'stats' => $stats,
			)
		);
		return true;
	}

	/**
	 * About: intro, story, years teaching, qualifications.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return true|WP_Error
	 */
	private static function save_about( $req ) {
		$title = self::para( $req->get_param( 'title' ), 'title', 160, __( 'the heading', 'amk-platform' ), true );
		$text  = self::para( $req->get_param( 'text' ), 'text', 600, __( 'the introduction', 'amk-platform' ) );
		$stt   = self::para( $req->get_param( 'storyTitle' ), 'storyTitle', 120, __( 'the story heading', 'amk-platform' ) );
		$intro = self::para( $req->get_param( 'homeIntro' ), 'homeIntro', 400, __( 'the introduction on the Home page', 'amk-platform' ) );
		foreach ( array( $title, $text, $stt, $intro ) as $v ) {
			if ( is_wp_error( $v ) ) {
				return $v;
			}
		}
		$raw = $req->get_param( 'paras' );
		$raw = is_array( $raw ) ? array_values( $raw ) : array();
		if ( count( $raw ) > self::MAX_PARAS ) {
			/* translators: %d: number */
			return AMK_Studio_API::invalid( 'paras', sprintf( __( 'Up to %d paragraphs, please.', 'amk-platform' ), self::MAX_PARAS ) );
		}
		$paras = array();
		foreach ( $raw as $i => $p ) {
			$p = self::para( $p, 'paras.' . $i, 1500, __( 'This paragraph', 'amk-platform' ) );
			if ( is_wp_error( $p ) ) {
				return $p;
			}
			if ( '' !== $p ) {
				$paras[] = array(
					'_id'  => 'p' . $i,
					'text' => $p,
				);
			}
		}
		$years = trim( (string) $req->get_param( 'years' ) );
		if ( '' !== $years && ( ! preg_match( '/^\d{1,2}$/', $years ) || (int) $years < 1 ) ) {
			return AMK_Studio_API::invalid( 'years', __( 'Type a whole number of years (e.g. 12), or leave it empty to hide it.', 'amk-platform' ) );
		}
		$raw = $req->get_param( 'quals' );
		$raw = is_array( $raw ) ? array_values( $raw ) : array();
		if ( count( $raw ) > self::MAX_QUALS ) {
			/* translators: %d: number */
			return AMK_Studio_API::invalid( 'quals', sprintf( __( 'Up to %d qualifications fit on the page.', 'amk-platform' ), self::MAX_QUALS ) );
		}
		$quals = array();
		foreach ( $raw as $i => $q ) {
			$short = trim( sanitize_text_field( (string) ( is_array( $q ) && isset( $q['short'] ) ? $q['short'] : '' ) ) );
			$what  = trim( sanitize_text_field( (string) ( is_array( $q ) && isset( $q['what'] ) ? $q['what'] : '' ) ) );
			if ( '' === $short && '' === $what ) {
				continue;
			}
			if ( '' === $short || mb_strlen( $short ) > 16 ) {
				return AMK_Studio_API::invalid( 'quals.' . $i . '.short', '' === $short ? __( 'Type the short name (e.g. PGCE), or remove this qualification.', 'amk-platform' ) : __( 'Keep the short name short: 16 characters at most.', 'amk-platform' ) );
			}
			if ( amk_has_placeholder( $short . ' ' . $what ) ) {
				return AMK_Studio_API::invalid( 'quals.' . $i . '.short', __( 'Replace the [example text] with your real qualification.', 'amk-platform' ) );
			}
			if ( mb_strlen( $what ) > 60 ) {
				return AMK_Studio_API::invalid( 'quals.' . $i . '.what', __( 'Keep the description short: 60 characters at most.', 'amk-platform' ) );
			}
			$quals[] = array(
				'short' => $short,
				'what'  => $what,
			);
		}
		self::put(
			'about_hero',
			array(
				'title' => $title,
				'text'  => $text,
			)
		);
		self::put(
			'about_story',
			array(
				'title' => $stt,
				'paras' => $paras,
			)
		);
		self::put( 'home_intro', array( 'text' => $intro ) );
		self::put(
			'about',
			array(
				'years' => $years,
				'quals' => $quals,
			)
		);
		return true;
	}

	/**
	 * Contact details.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return true|WP_Error
	 */
	private static function save_contact( $req ) {
		$phone = self::line( $req, 'phone', 30, __( 'the phone number', 'amk-platform' ) );
		if ( is_wp_error( $phone ) ) {
			return $phone;
		}
		if ( '' !== $phone && ( ! preg_match( '/^[0-9 +()\-]{7,30}$/', $phone ) || strlen( preg_replace( '/\D/', '', $phone ) ) < 7 ) ) {
			return AMK_Studio_API::invalid( 'phone', __( 'Type the phone number with digits and spaces only, e.g. 07123 456789.', 'amk-platform' ) );
		}
		$email = trim( (string) $req->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return AMK_Studio_API::invalid( 'email', __( 'Type the email address people should write to, e.g. name@gmail.com.', 'amk-platform' ) );
		}
		$reply = self::line( $req, 'replyTime', 80, __( 'the reply time', 'amk-platform' ) );
		$cta   = self::line( $req, 'cta', 60, __( 'the button text', 'amk-platform' ), true );
		foreach ( array( $reply, $cta ) as $v ) {
			if ( is_wp_error( $v ) ) {
				return $v;
			}
		}
		$booking = self::web_address( $req->get_param( 'booking' ), 'booking' );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		AMK_Settings::update(
			array(
				'phone'       => $phone,
				'email'       => sanitize_email( $email ),
				'reply_time'  => $reply,
				'booking_url' => $booking,
				'cta_label'   => $cta,
			)
		);
		return true;
	}

	/**
	 * Social links.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return true|WP_Error
	 */
	private static function save_social( $req ) {
		$out = array();
		foreach ( array(
			'instagram' => array( 'instagram.com', 'Instagram' ),
			'facebook'  => array( 'facebook.com', 'Facebook' ),
			'linkedin'  => array( 'linkedin.com', 'LinkedIn' ),
		) as $k => $site ) {
			$v = self::web_address( $req->get_param( $k ), $k, $site[0], $site[1] );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
			$out[ 'social_' . $k ] = $v;
		}
		AMK_Settings::update( $out );
		return true;
	}

	/**
	 * The AQA badge on the Home page.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return true|WP_Error
	 */
	private static function save_aqa( $req ) {
		$on    = rest_sanitize_boolean( $req->get_param( 'on' ) );
		$tag   = self::line( $req, 'tag', 10, __( 'the small tag', 'amk-platform' ) );
		$badge = self::line( $req, 'badge', 80, __( 'the badge text', 'amk-platform' ), $on );
		$ct    = self::line( $req, 'cardTitle', 40, __( 'the card title', 'amk-platform' ), $on );
		$cx    = self::line( $req, 'cardText', 60, __( 'the card text', 'amk-platform' ) );
		foreach ( array( $tag, $badge, $ct, $cx ) as $v ) {
			if ( is_wp_error( $v ) ) {
				return $v;
			}
		}
		$vals = array( 'aqa_on' => $on ? '1' : '0' );
		if ( $on ) {
			$vals += array(
				'badge_tag'  => $tag,
				'badge'      => $badge,
				'card_on'    => 'yes',
				'card_title' => $ct,
				'card_text'  => $cx,
			);
		}
		self::put( 'home_hero', $vals );
		return true;
	}

	/**
	 * POST /site/photos/{photo} (multipart: image and/or alt).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_photo( $req ) {
		$p     = self::photos()[ (string) $req['photo'] ];
		$files = $req->get_file_params();
		$vals  = array();
		if ( $p[2] && null !== $req->get_param( 'alt' ) ) {
			$alt = self::line( $req, 'alt', 150, __( 'the photo description', 'amk-platform' ) );
			if ( is_wp_error( $alt ) ) {
				return $alt;
			}
			$vals[ $p[2] ] = $alt;
		}
		if ( ! empty( $files['image']['tmp_name'] ) ) {
			$f  = $files['image'];
			$ok = ( isset( $f['error'] ) && UPLOAD_ERR_OK !== (int) $f['error'] ) ? AMK_Studio_API::invalid( 'image', __( 'The picture did not arrive. Please try again.', 'amk-platform' ) ) : AMK_Studio_Shop::check_image( $f['tmp_name'], $f['name'] );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$att = self::store_image( $f['tmp_name'], $f['name'], isset( $vals[ $p[2] ] ) ? $vals[ $p[2] ] : $p[3] );
			if ( is_wp_error( $att ) ) {
				return $att;
			}
			$vals[ $p[1] ] = array(
				'id'  => $att,
				'url' => (string) wp_get_attachment_url( $att ),
			);
		}
		if ( ! $vals ) {
			return AMK_Studio_API::invalid( 'image', __( 'Choose a JPG or PNG picture.', 'amk-platform' ) );
		}
		self::put( $p[0], $vals );
		return self::site();
	}

	/**
	 * Put a checked picture in the media library (WordPress makes the smaller sizes).
	 *
	 * @param string $tmp  Checked temporary file.
	 * @param string $name Original name.
	 * @param string $alt  Description.
	 * @return int|WP_Error Attachment id.
	 */
	public static function store_image( $tmp, $name, $alt ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$copy = wp_tempnam( $name );
		if ( ! $copy || ! @copy( $tmp, $copy ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return new WP_Error( 'amk_save', __( 'The picture could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		$att = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( (string) $name ),
				'tmp_name' => $copy,
			),
			0
		);
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $copy );
			return new WP_Error( 'amk_save', __( 'The picture could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		update_post_meta( (int) $att, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		update_post_meta( (int) $att, '_amk_studio_photo', '1' );
		return (int) $att;
	}

	/**
	 * DELETE /site/photos/{photo}: back to the photo set on the page.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function reset_photo( $req ) {
		$p = self::photos()[ (string) $req['photo'] ];
		self::forget( $p[0], array_filter( array( $p[1], $p[2] ) ) );
		return self::site();
	}

	/* ---------------------------------------------------------------------
	 * FAQs
	 * ------------------------------------------------------------------- */

	/**
	 * One FAQ for Studio.
	 *
	 * @param WP_Post $p Post.
	 * @return array
	 */
	public static function faq_row( $p ) {
		$groups = AMK_CPTs::options( 'faq_group' );
		$g      = (string) get_post_meta( $p->ID, '_amk_group', true );
		return array(
			'id'         => (int) $p->ID,
			'q'          => html_entity_decode( wp_strip_all_tags( $p->post_title ), ENT_QUOTES, 'UTF-8' ),
			'a'          => html_entity_decode( wp_strip_all_tags( $p->post_content ), ENT_QUOTES, 'UTF-8' ),
			'example'    => amk_has_placeholder( wp_strip_all_tags( $p->post_content ) ),
			'group'      => isset( $groups[ $g ] ) ? $g : 'general',
			'groupLabel' => isset( $groups[ $g ] ) ? $groups[ $g ] : $groups['general'],
			'published'  => 'publish' === $p->post_status,
		);
	}

	/**
	 * GET /site/faqs.
	 *
	 * @return WP_REST_Response
	 */
	public static function faqs() {
		$posts = get_posts(
			array(
				'post_type'      => 'amk_faq',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => self::MAX_FAQS,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'ASC',
				),
			)
		);
		$groups = array();
		foreach ( AMK_CPTs::options( 'faq_group' ) as $k => $l ) {
			$groups[] = array(
				'value' => $k,
				'label' => $l,
			);
		}
		return rest_ensure_response(
			array(
				'faqs'    => array_map( array( __CLASS__, 'faq_row' ), $posts ),
				'groups'  => $groups,
				'preview' => amk_page_url( 'contact', 'help' ),
			)
		);
	}

	/**
	 * Checked FAQ fields, or a 422 error.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array|WP_Error
	 */
	private static function faq_fields( $req ) {
		$q = self::line( $req, 'q', 200, __( 'the question', 'amk-platform' ), true );
		if ( is_wp_error( $q ) ) {
			return $q;
		}
		$a = self::para( $req->get_param( 'a' ), 'a', 3000, __( 'the answer', 'amk-platform' ), true );
		if ( is_wp_error( $a ) ) {
			return $a;
		}
		$g = sanitize_key( (string) $req->get_param( 'group' ) );
		if ( ! array_key_exists( $g, AMK_CPTs::options( 'faq_group' ) ) ) {
			return AMK_Studio_API::invalid( 'group', __( 'Choose where this question belongs.', 'amk-platform' ) );
		}
		return array(
			'q'       => $q,
			'a'       => $a,
			'group'   => $g,
			'publish' => null === $req->get_param( 'published' ) ? true : rest_sanitize_boolean( $req->get_param( 'published' ) ),
		);
	}

	/**
	 * An FAQ the user may edit, or an error.
	 *
	 * @param int  $id    Post.
	 * @param bool $trash Also a trashed one (restore).
	 * @return WP_Post|WP_Error
	 */
	private static function faq_of( $id, $trash = false ) {
		$p = get_post( (int) $id );
		if ( ! $p || 'amk_faq' !== $p->post_type || ( ! $trash && 'trash' === $p->post_status ) ) {
			return new WP_Error( 'amk_missing', __( 'That question could not be found. It may have been deleted.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $p->ID ) ) {
			return new WP_Error( 'amk_cap', __( 'Sorry, your account is not allowed to do that.', 'amk-platform' ), array( 'status' => 403 ) );
		}
		return $p;
	}

	/**
	 * POST /site/faqs.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_faq( $req ) {
		$f = self::faq_fields( $req );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		global $wpdb;
		$last = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(menu_order) FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'trash'", 'amk_faq' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id   = wp_insert_post(
			array(
				'post_type'    => 'amk_faq',
				'post_status'  => $f['publish'] ? 'publish' : 'draft',
				'post_title'   => $f['q'],
				'post_content' => $f['a'],
				'menu_order'   => $last + 1,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'amk_save', __( 'The question could not be saved. Please try again.', 'amk-platform' ), array( 'status' => 500 ) );
		}
		update_post_meta( $id, '_amk_group', $f['group'] );
		return rest_ensure_response( self::faq_row( get_post( $id ) ) );
	}

	/**
	 * POST /site/faqs/{id}.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_faq( $req ) {
		$p = self::faq_of( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$f = self::faq_fields( $req );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		wp_update_post(
			array(
				'ID'           => $p->ID,
				'post_title'   => $f['q'],
				'post_content' => $f['a'],
				'post_status'  => $f['publish'] ? 'publish' : 'draft',
			)
		);
		update_post_meta( $p->ID, '_amk_group', $f['group'] );
		return rest_ensure_response( self::faq_row( get_post( $p->ID ) ) );
	}

	/**
	 * DELETE /site/faqs/{id}: to the bin (Undo restores it).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_faq( $req ) {
		$p = self::faq_of( $req['id'] );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		update_post_meta( $p->ID, '_amk_studio_status', $p->post_status );
		wp_trash_post( $p->ID );
		return rest_ensure_response( array( 'deleted' => (int) $p->ID ) );
	}

	/**
	 * POST /site/faqs/{id}/restore.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore_faq( $req ) {
		$p = self::faq_of( $req['id'], true );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( 'trash' === $p->post_status ) {
			$was = (string) get_post_meta( $p->ID, '_amk_studio_status', true );
			wp_untrash_post( $p->ID );
			wp_update_post(
				array(
					'ID'          => $p->ID,
					'post_status' => in_array( $was, array( 'publish', 'draft' ), true ) ? $was : 'publish',
				)
			);
			delete_post_meta( $p->ID, '_amk_studio_status' );
		}
		return rest_ensure_response( self::faq_row( get_post( $p->ID ) ) );
	}

	/**
	 * POST /site/faqs/order: ids in the new order.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order_faqs( $req ) {
		$ids = $req->get_param( 'ids' );
		if ( ! is_array( $ids ) || count( $ids ) > self::MAX_FAQS ) {
			return AMK_Studio_API::invalid( 'ids', __( 'The new order could not be read. Please reload and try again.', 'amk-platform' ) );
		}
		$ids = array_values( array_unique( array_map( 'absint', $ids ) ) );
		foreach ( $ids as $id ) {
			$p = self::faq_of( $id );
			if ( is_wp_error( $p ) ) {
				return $p;
			}
		}
		foreach ( $ids as $i => $id ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'menu_order' => $i + 1,
				)
			);
		}
		return self::faqs();
	}

	/* ---------------------------------------------------------------------
	 * Legal pages
	 * ------------------------------------------------------------------- */

	/**
	 * GET /site/legal.
	 *
	 * @return WP_REST_Response
	 */
	public static function legal() {
		$docs = array();
		foreach ( AMK_Legal::presets() as $key => $doc ) {
			$secs = array();
			foreach ( $doc['sections'] as $sec ) {
				$secs[] = array(
					'title' => (string) $sec[0],
					'body'  => (string) $sec[1],
				);
			}
			$docs[] = array(
				'key'      => $key,
				'title'    => $doc['title'],
				'sections' => $secs,
				'edited'   => ! empty( $doc['edited'] ),
				'updated'  => AMK_Legal::updated( $key, true ),
				'url'      => amk_page_id( $key ) ? amk_page_url( $key ) : '',
			);
		}
		return rest_ensure_response( array( 'docs' => $docs ) );
	}

	/**
	 * POST /site/legal/{doc}: sections and the "last updated" date.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_legal( $req ) {
		$key = (string) $req['doc'];
		$raw = $req->get_param( 'sections' );
		if ( ! is_array( $raw ) || ! $raw ) {
			return AMK_Studio_API::invalid( 'sections', __( 'A legal page needs at least one section.', 'amk-platform' ) );
		}
		if ( count( $raw ) > 30 ) {
			return AMK_Studio_API::invalid( 'sections', __( 'Up to 30 sections, please.', 'amk-platform' ) );
		}
		$secs = array();
		foreach ( array_values( $raw ) as $i => $s ) {
			$title = trim( sanitize_text_field( (string) ( is_array( $s ) && isset( $s['title'] ) ? $s['title'] : '' ) ) );
			$body  = trim( sanitize_textarea_field( (string) ( is_array( $s ) && isset( $s['body'] ) ? $s['body'] : '' ) ) );
			if ( '' === $title && '' === $body ) {
				continue;
			}
			if ( '' === $body ) {
				return AMK_Studio_API::invalid( 'sections.' . $i . '.body', __( 'Write the text of this section, or remove it.', 'amk-platform' ) );
			}
			if ( mb_strlen( $title ) > 120 ) {
				return AMK_Studio_API::invalid( 'sections.' . $i . '.title', __( 'Keep the section title short: 120 characters at most.', 'amk-platform' ) );
			}
			if ( mb_strlen( $body ) > 8000 ) {
				return AMK_Studio_API::invalid( 'sections.' . $i . '.body', __( 'This section is too long: 8,000 characters at most. Split it in two.', 'amk-platform' ) );
			}
			$secs[] = array( $title, $body );
		}
		if ( ! $secs ) {
			return AMK_Studio_API::invalid( 'sections', __( 'A legal page needs at least one section.', 'amk-platform' ) );
		}
		$date = trim( (string) $req->get_param( 'updated' ) );
		if ( '' !== $date && ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! wp_checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ), $date ) ) ) {
			return AMK_Studio_API::invalid( 'updated', __( 'Choose the date you last checked this page.', 'amk-platform' ) );
		}
		if ( '' !== $date && $date > wp_date( 'Y-m-d' ) ) {
			return AMK_Studio_API::invalid( 'updated', __( 'The date can\'t be in the future.', 'amk-platform' ) );
		}
		AMK_Legal::store( $key, $secs, $date );
		return self::legal();
	}

	/**
	 * POST /site/legal/{doc}/reset: back to the starter text.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function reset_legal( $req ) {
		AMK_Legal::store( (string) $req['doc'], null, '' );
		return self::legal();
	}
}
