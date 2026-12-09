<?php
/**
 * Inner page widgets.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Page hero.
 */
class AMK_Widget_Page_Hero extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-page-hero';
	}

	public function get_title() {
		return __( 'Page hero', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-header';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Text and buttons', 'amk-platform' ),
				array(
					'crumb' => array( 'type' => 'text', 'label' => __( 'Breadcrumb (current page name, empty = hide)', 'amk-platform' ), 'default' => __( 'About', 'amk-platform' ) ),
				) + self::heading_controls( __( 'About me', 'amk-platform' ), __( 'Hi, I\'m {tutor}. I teach students to write the way *examiners reward.*', 'amk-platform' ), __( '[One or two sentences on who you are: English teacher, AQA examiner, and founder of AMK English Tutoring.]', 'amk-platform' ) ) + array(
					'btn1'      => array( 'type' => 'text', 'label' => __( 'Main button', 'amk-platform' ), 'default' => '' ),
					'btn1_link' => array( 'type' => 'link', 'label' => __( 'Main button link', 'amk-platform' ), 'default' => 'amk:cta' ),
					'btn2'      => array( 'type' => 'text', 'label' => __( 'Second button', 'amk-platform' ), 'default' => '' ),
					'btn2_link' => array( 'type' => 'link', 'label' => __( 'Second button link', 'amk-platform' ), 'default' => '' ),
					'chips'     => array( 'type' => 'textarea', 'label' => __( 'Small facts (one per line)', 'amk-platform' ), 'default' => '' ),
				),
			),
			'layout'  => array(
				__( 'Style and side content', 'amk-platform' ),
				array(
					'style'     => array( 'type' => 'select', 'label' => __( 'Colour', 'amk-platform' ), 'options' => array( 'light' => __( 'Light', 'amk-platform' ), 'navy' => __( 'Navy', 'amk-platform' ) ), 'default' => 'light' ),
					'align'     => array( 'type' => 'select', 'label' => __( 'Alignment', 'amk-platform' ), 'options' => array( 'left' => __( 'Left', 'amk-platform' ), 'center' => __( 'Centre', 'amk-platform' ) ), 'default' => 'left' ),
					'side'      => array( 'type' => 'select', 'label' => __( 'Right-hand side', 'amk-platform' ), 'options' => array( 'none' => __( 'Nothing', 'amk-platform' ), 'image' => __( 'Photo with badge', 'amk-platform' ), 'plan' => __( 'Visitor\'s plan (courses page)', 'amk-platform' ), 'search' => __( 'Resource search box', 'amk-platform' ) ), 'default' => 'none' ),
					'image'     => array( 'type' => 'media', 'label' => __( 'Photo', 'amk-platform' ), 'file' => 'teacher-video-call.jpg', 'condition' => array( 'side' => 'image' ) ),
					'image_alt' => array( 'type' => 'text', 'label' => __( 'Photo description (alt text)', 'amk-platform' ), 'default' => __( 'Teaching a live online lesson', 'amk-platform' ), 'condition' => array( 'side' => 'image' ) ),
					'badge_value' => array( 'type' => 'text', 'label' => __( 'Badge big text (hidden while it has [brackets])', 'amk-platform' ), 'default' => '[X]+ years', 'condition' => array( 'side' => 'image' ) ),
					'badge_label' => array( 'type' => 'text', 'label' => __( 'Badge small text', 'amk-platform' ), 'default' => __( 'teaching GCSE English', 'amk-platform' ), 'condition' => array( 'side' => 'image' ) ),
					'search_label' => array( 'type' => 'text', 'label' => __( 'Search label', 'amk-platform' ), 'default' => __( 'Search resources', 'amk-platform' ), 'condition' => array( 'side' => 'search' ) ),
					'search_ph'    => array( 'type' => 'text', 'label' => __( 'Search placeholder', 'amk-platform' ), 'default' => __( 'e.g. Macbeth, Paper 1, poetry', 'amk-platform' ), 'condition' => array( 'side' => 'search' ) ),
					'overlap'   => array( 'type' => 'switcher', 'label' => __( 'Extra space below (for an overlapping form)', 'amk-platform' ), 'default' => '' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$navy  = 'navy' === $this->v( $s, 'style' );
		$side  = $this->v( $s, 'side', 'none' );
		$text  = '<div class="amk-phero__text">' . AMK_UI::breadcrumb( $this->v( $s, 'crumb' ) );
		$text .= AMK_UI::heading(
			array(
				'eyebrow' => $this->v( $s, 'eyebrow' ),
				'title'   => $this->v( $s, 'title' ),
				'text'    => $this->v( $s, 'text' ),
				'tag'     => 'h1',
				'class'   => 'amk-rise',
			)
		);
		$chips = AMK_UI::chips( preg_split( '/\r\n|\n/', (string) $this->v( $s, 'chips' ) ), 'amk-chips--pill amk-rise amk-d3' );
		$btns  = AMK_UI::btn( $this->v( $s, 'btn1' ), $this->v( $s, 'btn1_link' ), 'gold', array( 'size' => 'lg' ) ) . AMK_UI::btn( $this->v( $s, 'btn2' ), $this->v( $s, 'btn2_link' ), $navy ? 'outline-light' : 'white', array( 'size' => 'lg' ) );
		$text .= ( $btns ? '<div class="amk-btn-row amk-rise amk-d3">' . $btns . '</div>' : '' ) . $chips . '</div>';
		$aside = '';
		if ( 'image' === $side ) {
			$badge = '';
			if ( AMK_UI::visible( $this->v( $s, 'badge_value' ) ) ) {
				$badge = '<div class="amk-float amk-float--years' . ( amk_has_placeholder( $s['badge_value'] ) ? ' amk-placeholder' : '' ) . '"><strong>' . esc_html( AMK_UI::tokens( $s['badge_value'] ) ) . '</strong><span>' . esc_html( $this->v( $s, 'badge_label' ) ) . '</span></div>';
			}
			$aside = '<div class="amk-phero__media amk-rise amk-d2">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'image' ), 'teacher-video-call.jpg' ), $this->v( $s, 'image_alt' ), 'amk-phero__img', 'large', array( 'loading' => 'eager' ) ) . $badge . '</div>';
		} elseif ( 'plan' === $side ) {
			$plan  = AMK_UI::plan();
			$map   = array(
				'guest'   => array( __( 'Free courses with a free account', 'amk-platform' ), __( 'Create a free account to start the free courses.', 'amk-platform' ) ),
				'free'    => array( __( 'You\'re on the Free plan', 'amk-platform' ), __( 'Paid courses unlock when you join a class.', 'amk-platform' ) ),
				'student' => array( __( 'You\'re enrolled', 'amk-platform' ), __( 'Every course in the library is unlocked for you.', 'amk-platform' ) ),
				'parent'  => array( __( 'Parent account', 'amk-platform' ), __( 'Your child logs in with their own account to watch lessons.', 'amk-platform' ) ),
			);
			$aside = '<div class="amk-infobox amk-rise amk-d3"><span class="amk-iconbox amk-iconbox--gold">' . AMK_Icons::get( 'student' === $plan ? 'check' : 'lock', 22 ) . '</span><div><strong>' . esc_html( $map[ $plan ][0] ) . '</strong><span>' . esc_html( $map[ $plan ][1] ) . '</span></div></div>';
		} elseif ( 'search' === $side ) {
			$q     = isset( $_GET['rs'] ) ? sanitize_text_field( wp_unslash( $_GET['rs'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$aside = '<form class="amk-search amk-rise amk-d3" role="search" method="get" action="' . esc_url( amk_page_url( 'resources' ) ) . '" data-amk-search><label for="amk-res-search">' . esc_html( $this->v( $s, 'search_label' ) ) . '</label><div class="amk-search__row"><input type="search" id="amk-res-search" name="rs" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr( $this->v( $s, 'search_ph' ) ) . '">' . '<button type="submit" class="amk-btn amk-btn--navy" aria-label="' . esc_attr__( 'Search', 'amk-platform' ) . '">' . AMK_Icons::get( 'search', 18 ) . '</button></div></form>';
		}
		$cls = 'amk-sec--phero ' . ( $navy ? 'amk-sec--navy' : 'amk-sec--light' ) . ( 'center' === $this->v( $s, 'align' ) ? ' amk-sec--center' : '' ) . ( $this->on( $s, 'overlap' ) ? ' amk-sec--overlap-below' : '' );
		return $this->section( '<div class="amk-phero' . ( $aside ? ' amk-phero--split amk-phero--' . esc_attr( $side ) : '' ) . '">' . $text . $aside . '</div>', $cls );
	}
}

/**
 * Story — two columns.
 */
class AMK_Widget_Story extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-story';
	}

	public function get_title() {
		return __( 'Story — two columns', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-column';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'eyebrow' => array( 'type' => 'text', 'label' => __( 'Small label above', 'amk-platform' ), 'default' => __( 'My story', 'amk-platform' ) ),
					'title'   => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'Why I started AMK English Tutoring', 'amk-platform' ) ),
					'paras'   => array(
						'type'    => 'repeater',
						'label'   => __( 'Paragraphs (a paragraph with [brackets] stays hidden from visitors)', 'amk-platform' ),
						'fields'  => array( 'text' => array( 'type' => 'textarea', 'label' => __( 'Paragraph', 'amk-platform' ), 'default' => '', 'rows' => 5 ) ),
						'default' => array(
							array( 'text' => __( '[Your teaching background: where you have taught, for how long, and what you love about teaching English.]', 'amk-platform' ) ),
							array( 'text' => __( '[Your experience as an AQA examiner: what marking has taught you about where students gain and lose marks.]', 'amk-platform' ) ),
							array( 'text' => __( '[Why small online groups: the attention each student gets, and the confidence that builds.]', 'amk-platform' ) ),
						),
						'title_field' => '{{{ text.substring(0, 40) }}}',
					),
				),
			),
		);
	}

	protected function html( $s ) {
		$paras = '';
		foreach ( (array) $this->v( $s, 'paras', array() ) as $p ) {
			$paras .= AMK_UI::text( $p['text'], 'p' );
		}
		if ( ! $paras ) {
			return AMK_UI::editor_empty( __( 'Story: all paragraphs still have [brackets], so this section is hidden from visitors.', 'amk-platform' ) );
		}
		$left = '<div class="amk-story__head amk-reveal">' . AMK_UI::text( $this->v( $s, 'eyebrow' ), 'span', 'amk-eyebrow' ) . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2', true ) . '</div>';
		return $this->section( '<div class="amk-story">' . $left . '<div class="amk-story__body amk-reveal">' . $paras . '</div></div>', 'amk-sec--story amk-sec--narrow' );
	}
}

/**
 * Stat cards.
 */
class AMK_Widget_Stat_Cards extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-stat-cards';
	}

	public function get_title() {
		return __( 'Stat cards', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-counter';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Cards', 'amk-platform' ),
				array(
					'note'  => array( 'type' => 'note', 'label' => __( 'Only real facts. A card whose text still has [brackets] (years teaching, qualification) is hidden from visitors until you fill it in.', 'amk-platform' ) ),
					'cards' => array(
						'type'    => 'repeater',
						'label'   => __( 'Cards', 'amk-platform' ),
						'fields'  => array(
							'value' => array( 'type' => 'text', 'label' => __( 'Big text', 'amk-platform' ), 'default' => '' ),
							'label' => array( 'type' => 'text', 'label' => __( 'Small text', 'amk-platform' ), 'default' => '' ),
							'dark'  => array( 'type' => 'switcher', 'label' => __( 'Navy card', 'amk-platform' ), 'default' => '' ),
						),
						'default' => array(
							array( 'value' => 'AQA', 'label' => __( 'Experienced examiner', 'amk-platform' ), 'dark' => 'yes' ),
							array( 'value' => '[X]+', 'label' => __( 'Years teaching', 'amk-platform' ), 'dark' => '' ),
							array( 'value' => '8–10', 'label' => __( 'Students per group', 'amk-platform' ), 'dark' => '' ),
							array( 'value' => '[PGCE]', 'label' => __( '[Your qualification]', 'amk-platform' ), 'dark' => '' ),
						),
						'title_field' => '{{{ value }}} — {{{ label }}}',
					),
				),
			),
		);
	}

	protected function html( $s ) {
		$cards = '';
		$note  = false;
		foreach ( (array) $this->v( $s, 'cards', array() ) as $c ) {
			$ph = amk_has_placeholder( $c['value'] . ' ' . $c['label'] );
			if ( $ph ) {
				$note = true;
				if ( ! AMK_UI::can_see_notes() ) {
					continue;
				}
			}
			if ( '' === trim( $c['value'] ) ) {
				continue;
			}
			$cards .= '<div class="amk-statcard' . ( 'yes' === $c['dark'] ? ' amk-statcard--navy' : '' ) . ( $ph ? ' amk-placeholder' : '' ) . '"><strong>' . esc_html( AMK_UI::tokens( $c['value'] ) ) . '</strong><span>' . esc_html( AMK_UI::tokens( $c['label'] ) ) . '</span></div>';
		}
		if ( ! $cards ) {
			return '';
		}
		$n = $note ? amk_editor_note( __( 'Cards with [brackets] are hidden from visitors until you fill them in.', 'amk-platform' ) ) : '';
		return $this->section( $n . '<div class="amk-grid amk-grid--4 amk-reveal">' . $cards . '</div>', 'amk-sec--stats' );
	}
}

/**
 * Numbered cards.
 */
class AMK_Widget_Numbered_Cards extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-numbered-cards';
	}

	public function get_title() {
		return __( 'Numbered cards', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-number-field';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				self::heading_controls( __( 'My approach', 'amk-platform' ), __( 'How I teach', 'amk-platform' ) ) + array(
					'style' => array( 'type' => 'select', 'label' => __( 'Number style', 'amk-platform' ), 'options' => array( 'big' => __( 'Big gold number (01, 02…) on white cards', 'amk-platform' ), 'badge' => __( 'Gold square badge (1, 2…) on outlined cards', 'amk-platform' ) ), 'default' => 'big' ),
					'bg'    => array( 'type' => 'select', 'label' => __( 'Background', 'amk-platform' ), 'options' => array( 'light' => __( 'Light grey', 'amk-platform' ), 'white' => __( 'White', 'amk-platform' ) ), 'default' => 'light' ),
					'cards' => array(
						'type'    => 'repeater',
						'label'   => __( 'Cards', 'amk-platform' ),
						'fields'  => array(
							'title' => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => '' ),
							'text'  => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => '' ),
						),
						'default' => array(
							array( 'title' => __( 'Examiner insight', 'amk-platform' ), 'text' => __( 'Students learn exactly how answers are marked, and how to hit the top bands.', 'amk-platform' ) ),
							array( 'title' => __( 'Small, live groups', 'amk-platform' ), 'text' => __( 'Capped at 8–10, so everyone is heard, questioned and supported.', 'amk-platform' ) ),
							array( 'title' => __( 'Work you can see', 'amk-platform' ), 'text' => __( 'Live documents in class and a private folder, so progress is always visible.', 'amk-platform' ) ),
						),
						'title_field' => '{{{ title }}}',
					),
				),
			),
		);
	}

	protected function html( $s ) {
		$big   = 'badge' !== $this->v( $s, 'style' );
		$cards = '';
		$n     = 0;
		foreach ( (array) $this->v( $s, 'cards', array() ) as $c ) {
			if ( ! AMK_UI::visible( $c['title'] ) ) {
				continue;
			}
			++$n;
			$num    = $big ? sprintf( '%02d', $n ) : (string) $n;
			$text   = AMK_UI::text( $c['text'], $big ? 'p' : 'span' );
			$cards .= '<div class="amk-ncard ' . ( $big ? 'amk-ncard--big' : 'amk-ncard--badge' ) . ' amk-lift amk-reveal"><span class="amk-ncard__num" aria-hidden="true">' . esc_html( $num ) . '</span><strong class="amk-ncard__title">' . esc_html( AMK_UI::tokens( $c['title'] ) ) . '</strong>' . $text . '</div>';
		}
		if ( ! $cards ) {
			return '';
		}
		$cols = $n >= 4 ? 'amk-grid--4' : 'amk-grid--3';
		return $this->section( $this->head( $s, 'h2', 'amk-reveal' ) . '<div class="amk-grid ' . $cols . '">' . $cards . '</div>', 'amk-sec--numbered ' . ( 'white' === $this->v( $s, 'bg' ) ? '' : 'amk-sec--light' ) );
	}
}

/**
 * Image and text.
 */
class AMK_Widget_Image_Text extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-image-text';
	}

	public function get_title() {
		return __( 'Image and text', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-image-box';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'image'     => array( 'type' => 'media', 'label' => __( 'Image', 'amk-platform' ), 'file' => 'student-writing.jpg' ),
					'image_alt' => array( 'type' => 'text', 'label' => __( 'Image description (alt text)', 'amk-platform' ), 'default' => __( 'Student studying at home', 'amk-platform' ) ),
					'side'      => array( 'type' => 'select', 'label' => __( 'Image side', 'amk-platform' ), 'options' => array( 'left' => __( 'Left', 'amk-platform' ), 'right' => __( 'Right', 'amk-platform' ) ), 'default' => 'left' ),
				) + self::heading_controls( __( 'For parents', 'amk-platform' ), __( 'You\'ll always know how your child is doing', 'amk-platform' ), __( 'A short progress update every half term, plus written feedback on marked work.', 'amk-platform' ) ) + array(
					'btn'      => array( 'type' => 'text', 'label' => __( 'Button', 'amk-platform' ), 'default' => __( 'Ask me a question', 'amk-platform' ) ),
					'btn_link' => array( 'type' => 'link', 'label' => __( 'Button link', 'amk-platform' ), 'default' => 'amk:contact:other' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$img  = '<div class="amk-it__media amk-reveal">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'image' ), 'student-writing.jpg' ), $this->v( $s, 'image_alt' ), 'amk-it__img', 'large' ) . '</div>';
		$text = '<div class="amk-it__text amk-reveal">' . $this->head( $s ) . AMK_UI::btn( $this->v( $s, 'btn' ), $this->v( $s, 'btn_link' ), 'navy', array( 'size' => 'lg' ) ) . '</div>';
		return $this->section( '<div class="amk-split amk-split--it' . ( 'right' === $this->v( $s, 'side' ) ? ' amk-split--rev' : '' ) . '">' . $img . $text . '</div>', 'amk-sec--it' );
	}
}

/**
 * CTA — Banner.
 */
class AMK_Widget_Cta_Banner extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-cta-banner';
	}

	public function get_title() {
		return __( 'CTA — Banner', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-call-to-action';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'title'    => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'Not sure which class is right?', 'amk-platform' ) ),
					'text'     => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => __( 'Book a free 15-minute discovery call.', 'amk-platform' ) ),
					'btn'      => array( 'type' => 'text', 'label' => __( 'Button', 'amk-platform' ), 'default' => __( 'Book my free call', 'amk-platform' ) ),
					'btn_link' => array( 'type' => 'link', 'label' => __( 'Button link', 'amk-platform' ), 'default' => 'amk:cta' ),
					'colour'   => array( 'type' => 'select', 'label' => __( 'Colour', 'amk-platform' ), 'options' => array( 'gold' => __( 'Gold', 'amk-platform' ), 'navy' => __( 'Navy', 'amk-platform' ) ), 'default' => 'gold' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$gold = 'navy' !== $this->v( $s, 'colour' );
		$in   = '<div class="amk-banner amk-banner--' . ( $gold ? 'gold' : 'navy' ) . ' amk-reveal"><div>' . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2 amk-h--sm', true ) . AMK_UI::text( $this->v( $s, 'text' ), 'p' ) . '</div>' . AMK_UI::btn( $this->v( $s, 'btn' ), $this->v( $s, 'btn_link' ), $gold ? 'navy' : 'gold', array( 'size' => 'lg' ) ) . '</div>';
		return $this->section( $in, 'amk-sec--banner' );
	}
}

/**
 * Feature band.
 */
class AMK_Widget_Feature_Band extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-feature-band';
	}

	public function get_title() {
		return __( 'Feature band', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-info-box';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'colour'   => array( 'type' => 'select', 'label' => __( 'Colour', 'amk-platform' ), 'options' => array( 'light' => __( 'Light', 'amk-platform' ), 'navy' => __( 'Navy', 'amk-platform' ) ), 'default' => 'light' ),
					'items'    => array(
						'type'    => 'repeater',
						'label'   => __( 'Items', 'amk-platform' ),
						'fields'  => array(
							'title' => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => '' ),
							'text'  => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => '' ),
						),
						'default' => array(
							array( 'title' => __( 'Watch anywhere', 'amk-platform' ), 'text' => __( 'Lessons stream on any phone, tablet or laptop.', 'amk-platform' ) ),
							array( 'title' => __( 'Track progress', 'amk-platform' ), 'text' => __( 'Pick up where you left off from your dashboard.', 'amk-platform' ) ),
							array( 'title' => __( 'Unlock everything', 'amk-platform' ), 'text' => __( 'Join a class to get every paid course included.', 'amk-platform' ) ),
						),
						'title_field' => '{{{ title }}}',
					),
					'btn'      => array( 'type' => 'text', 'label' => __( 'Button (empty = none)', 'amk-platform' ), 'default' => __( 'See classes', 'amk-platform' ) ),
					'btn_link' => array( 'type' => 'link', 'label' => __( 'Button link', 'amk-platform' ), 'default' => 'amk:page:classes' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$navy  = 'navy' === $this->v( $s, 'colour' );
		$items = '';
		foreach ( (array) $this->v( $s, 'items', array() ) as $it ) {
			if ( AMK_UI::visible( $it['title'] ) ) {
				$items .= '<div class="amk-band__item"><strong>' . esc_html( AMK_UI::tokens( $it['title'] ) ) . '</strong>' . AMK_UI::text( $it['text'], 'span' ) . '</div>';
			}
		}
		$btn = AMK_UI::btn( $this->v( $s, 'btn' ), $this->v( $s, 'btn_link' ), $navy ? 'gold' : 'navy', array( 'size' => 'lg', 'class' => 'amk-band__btn' ) );
		return $items ? $this->section( '<div class="amk-band amk-band--' . ( $navy ? 'navy' : 'light' ) . ' amk-reveal">' . $items . $btn . '</div>', 'amk-sec--band' ) : '';
	}
}

/**
 * Featured testimonial.
 */
class AMK_Widget_Featured_Testimonial extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-featured-testimonial';
	}

	public function get_title() {
		return __( 'Featured testimonial', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-testimonial';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'note'      => array( 'type' => 'note', 'label' => __( 'Shows the approved testimonial marked "Featured" (or the newest). Hidden from visitors until one is published. No star ratings.', 'amk-platform' ) ),
					'image'     => array( 'type' => 'media', 'label' => __( 'Photo', 'amk-platform' ), 'file' => 'student-writing.jpg' ),
					'image_alt' => array( 'type' => 'text', 'label' => __( 'Photo description (alt text)', 'amk-platform' ), 'default' => __( 'Student studying at home', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		$list = AMK_UI::testimonials( 1, true );
		if ( ! $list ) {
			return AMK_UI::editor_empty( __( 'Featured testimonial: hidden from visitors until an approved testimonial is published.', 'amk-platform' ) );
		}
		$in = '<div class="amk-featured amk-reveal">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'image' ), 'student-writing.jpg' ), $this->v( $s, 'image_alt' ), 'amk-featured__img', 'large' ) . AMK_UI::testimonial( $list[0], 'amk-quote--big' ) . '</div>';
		return $this->section( $in, 'amk-sec--featured' );
	}
}

/**
 * Testimonials grid.
 */
class AMK_Widget_Testimonials_Grid extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-testimonials-grid';
	}

	public function get_title() {
		return __( 'Testimonials grid', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-gallery-masonry';
	}

	public function group() {
		return 'pages';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'count'     => array( 'type' => 'number', 'label' => __( 'How many', 'amk-platform' ), 'default' => 12, 'max' => 60 ),
					'skip_first' => array( 'type' => 'switcher', 'label' => __( 'Skip the featured one (shown above)', 'amk-platform' ), 'default' => 'yes' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$list = AMK_UI::testimonials( (int) $this->v( $s, 'count', 12 ) + 1, true );
		if ( $this->on( $s, 'skip_first' ) ) {
			array_shift( $list );
		}
		$list = array_slice( $list, 0, (int) $this->v( $s, 'count', 12 ) );
		if ( ! $list ) {
			return AMK_UI::editor_empty( __( 'Testimonials grid: hidden from visitors until approved testimonials are published.', 'amk-platform' ) );
		}
		$tones = array( 'soft', 'white', 'cream', 'white', 'soft', 'navy' );
		$html  = '<div class="amk-masonry">';
		foreach ( $list as $i => $p ) {
			$html .= AMK_UI::testimonial( $p, 'amk-quote--' . $tones[ $i % 6 ] . ' amk-lift amk-reveal' );
		}
		return $this->section( $html . '</div>', 'amk-sec--tgrid' );
	}
}
