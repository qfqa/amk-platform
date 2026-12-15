<?php
/**
 * Home page widgets.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Home — Hero.
 */
class AMK_Widget_Hero extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-hero';
	}

	public function get_title() {
		return __( 'Home — Hero', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-banner';
	}

	public function group() {
		return 'home';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Text and buttons', 'amk-platform' ),
				array(
					'badge_tag' => array( 'type' => 'text', 'label' => __( 'Badge tag', 'amk-platform' ), 'default' => 'AQA' ),
					'badge'     => array( 'type' => 'text', 'label' => __( 'Badge text', 'amk-platform' ), 'default' => __( 'Taught by an experienced AQA examiner', 'amk-platform' ) ),
					'title'     => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'GCSE English, taught by someone who *marks the exam.*', 'amk-platform' ), 'help' => __( 'Wrap words in *stars* to give them the gold highlight.', 'amk-platform' ) ),
					'text'      => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => __( 'Live online small-group classes for GCSE English Language and Literature. Capped at 8–10 students, with regular parent updates and a private study space for every student.', 'amk-platform' ) ),
					'btn1'      => array( 'type' => 'text', 'label' => __( 'Main button', 'amk-platform' ), 'default' => __( 'Book a free 15-min discovery call', 'amk-platform' ) ),
					'btn1_link' => array( 'type' => 'link', 'label' => __( 'Main button link', 'amk-platform' ), 'default' => 'amk:cta' ),
					'btn2'      => array( 'type' => 'text', 'label' => __( 'Second button', 'amk-platform' ), 'default' => __( 'View classes & timetable', 'amk-platform' ) ),
					'btn2_link' => array( 'type' => 'link', 'label' => __( 'Second button link', 'amk-platform' ), 'default' => 'amk:page:classes' ),
					'stats'     => array(
						'type'    => 'repeater',
						'label'   => __( 'Facts under the buttons', 'amk-platform' ),
						'fields'  => array(
							'value' => array( 'type' => 'text', 'label' => __( 'Big text', 'amk-platform' ), 'default' => '' ),
							'label' => array( 'type' => 'text', 'label' => __( 'Small text', 'amk-platform' ), 'default' => '' ),
						),
						'default' => array(
							array( 'value' => '8–10', 'label' => __( 'students per group', 'amk-platform' ) ),
							array( 'value' => 'AQA', 'label' => __( 'examiner experience', 'amk-platform' ) ),
							array( 'value' => __( 'Live', 'amk-platform' ), 'label' => __( 'online lessons', 'amk-platform' ) ),
							array( 'value' => __( 'Free', 'amk-platform' ), 'label' => __( 'resources for all', 'amk-platform' ) ),
						),
						'title_field' => '{{{ value }}}',
					),
				),
			),
			'media'   => array(
				__( 'Images and floating cards', 'amk-platform' ),
				array(
					'image'      => array( 'type' => 'media', 'label' => __( 'Main image', 'amk-platform' ), 'file' => 'student-writing.jpg' ),
					'image_alt'  => array( 'type' => 'text', 'label' => __( 'Main image description (alt text)', 'amk-platform' ), 'default' => __( 'GCSE student writing at her desk', 'amk-platform' ) ),
					'live_on'    => array( 'type' => 'switcher', 'label' => __( 'Show "live class" card', 'amk-platform' ), 'default' => 'yes' ),
					'live_image' => array( 'type' => 'media', 'label' => __( 'Live card image', 'amk-platform' ), 'file' => 'teacher-video-call.jpg', 'condition' => array( 'live_on' => 'yes' ) ),
					'live_label' => array( 'type' => 'text', 'label' => __( 'Live card text', 'amk-platform' ), 'default' => __( 'Live class in session', 'amk-platform' ), 'condition' => array( 'live_on' => 'yes' ) ),
					'card_on'    => array( 'type' => 'switcher', 'label' => __( 'Show badge card', 'amk-platform' ), 'default' => 'yes' ),
					'card_title' => array( 'type' => 'text', 'label' => __( 'Badge card title', 'amk-platform' ), 'default' => __( 'AQA Examiner', 'amk-platform' ), 'condition' => array( 'card_on' => 'yes' ) ),
					'card_text'  => array( 'type' => 'text', 'label' => __( 'Badge card text', 'amk-platform' ), 'default' => __( 'Knows what earns marks', 'amk-platform' ), 'condition' => array( 'card_on' => 'yes' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		$stats = '';
		foreach ( (array) $this->v( $s, 'stats', array() ) as $st ) {
			if ( AMK_UI::visible( $st['value'] ) ) {
				$stats .= '<div class="amk-stat"><strong>' . esc_html( AMK_UI::tokens( $st['value'] ) ) . '</strong><span>' . esc_html( AMK_UI::tokens( $st['label'] ) ) . '</span></div>';
			}
		}
		$left  = '<div class="amk-hero__text">';
		if ( $this->v( $s, 'badge' ) ) {
			$left .= '<span class="amk-badge amk-rise">' . ( $this->v( $s, 'badge_tag' ) ? '<span class="amk-badge__tag">' . esc_html( $s['badge_tag'] ) . '</span>' : '' ) . esc_html( $s['badge'] ) . '</span>';
		}
		$left .= AMK_UI::text( $this->v( $s, 'title' ), 'h1', 'amk-h amk-h1 amk-rise amk-d1', true );
		$left .= AMK_UI::text( $this->v( $s, 'text' ), 'p', 'amk-lead amk-rise amk-d2' );
		$left .= '<div class="amk-btn-row amk-rise amk-d3">' . AMK_UI::btn( $this->v( $s, 'btn1' ), $this->v( $s, 'btn1_link' ), 'gold', array( 'icon' => 'arrow', 'size' => 'lg' ) ) . AMK_UI::btn( $this->v( $s, 'btn2' ), $this->v( $s, 'btn2_link' ), 'white', array( 'size' => 'lg' ) ) . '</div>';
		$left .= $stats ? '<div class="amk-stats amk-rise amk-d4">' . $stats . '</div>' : '';
		$left .= '</div>';

		$right = '<div class="amk-hero__media"><div class="amk-hero__frame amk-rise amk-d2">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'image' ), 'student-writing.jpg' ), $this->v( $s, 'image_alt' ), 'amk-hero__img', 'large', array( 'loading' => 'eager', 'fetchpriority' => 'high' ) );
		if ( $this->on( $s, 'live_on' ) ) {
			$right .= '<div class="amk-float amk-float--live amk-bob">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'live_image' ), 'teacher-video-call.jpg' ), __( 'Live online lesson on a laptop', 'amk-platform' ), 'amk-float__img', 'medium_large' ) . '<div class="amk-float__row"><strong>' . esc_html( $this->v( $s, 'live_label' ) ) . '</strong><span class="amk-live"><span class="amk-live__dot amk-pulse"></span>' . esc_html__( 'LIVE', 'amk-platform' ) . '</span></div></div>';
		}
		if ( $this->on( $s, 'card_on' ) ) {
			$right .= '<div class="amk-float amk-float--badge amk-bob2"><span class="amk-float__icon">' . AMK_Icons::get( 'award', 22 ) . '</span><div><strong>' . esc_html( $this->v( $s, 'card_title' ) ) . '</strong><span>' . esc_html( $this->v( $s, 'card_text' ) ) . '</span></div></div>';
		}
		$right .= '</div></div>';
		return $this->section( '<div class="amk-hero">' . $left . $right . '</div><span class="amk-rings" aria-hidden="true"></span>', 'amk-sec--hero amk-sec--light' );
	}
}

/**
 * Feature strip.
 */
class AMK_Widget_Feature_Strip extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-feature-strip';
	}

	public function get_title() {
		return __( 'Feature strip', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-icon-box';
	}

	public function group() {
		return 'home';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Items', 'amk-platform' ),
				array(
					'items'   => array(
						'type'    => 'repeater',
						'label'   => __( 'Items', 'amk-platform' ),
						'fields'  => array(
							'icon'  => array( 'type' => 'select', 'label' => __( 'Icon', 'amk-platform' ), 'options' => AMK_Icons::options(), 'default' => 'checkbox' ),
							'title' => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => '' ),
							'text'  => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => '' ),
						),
						'default' => array(
							array( 'icon' => 'checkbox', 'title' => __( 'Examiner insight', 'amk-platform' ), 'text' => __( 'Teaching shaped by real AQA marking.', 'amk-platform' ) ),
							array( 'icon' => 'users', 'title' => __( 'Small groups', 'amk-platform' ), 'text' => __( 'Capped at 8–10, so no one gets lost.', 'amk-platform' ) ),
							array( 'icon' => 'monitor', 'title' => __( 'Live online', 'amk-platform' ), 'text' => __( 'Interactive lessons with live documents.', 'amk-platform' ) ),
							array( 'icon' => 'message', 'title' => __( 'Parent updates', 'amk-platform' ), 'text' => __( 'Regular progress reports, no surprises.', 'amk-platform' ) ),
						),
						'title_field' => '{{{ title }}}',
					),
					'overlap' => array( 'type' => 'switcher', 'label' => __( 'Overlap the section above', 'amk-platform' ), 'default' => 'yes' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$items = '';
		foreach ( (array) $this->v( $s, 'items', array() ) as $it ) {
			if ( ! AMK_UI::visible( $it['title'] ) ) {
				continue;
			}
			$items .= '<div class="amk-feature"><span class="amk-iconbox">' . AMK_Icons::get( $it['icon'], 22 ) . '</span><div><strong>' . esc_html( AMK_UI::tokens( $it['title'] ) ) . '</strong>' . AMK_UI::text( $it['text'], 'span' ) . '</div></div>';
		}
		return $items ? $this->section( '<div class="amk-strip amk-rise amk-d4">' . $items . '</div>', 'amk-sec--strip' . ( $this->on( $s, 'overlap' ) ? ' amk-sec--overlap' : '' ) ) : '';
	}
}

/**
 * Class cards.
 */
class AMK_Widget_Class_Cards extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-class-cards';
	}

	public function get_title() {
		return __( 'Class cards', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-posts-grid';
	}

	public function group() {
		return 'home';
	}

	protected function schema() {
		return array(
			'head'  => array(
				__( 'Heading', 'amk-platform' ),
				self::heading_controls( __( 'Classes', 'amk-platform' ), __( 'Small groups. Big progress.', 'amk-platform' ), __( 'Near one-to-one attention at a group price, from the comfort of home.', 'amk-platform' ) ) + array(
					'link_label' => array( 'type' => 'text', 'label' => __( 'Link label', 'amk-platform' ), 'default' => __( 'See all classes & what to expect →', 'amk-platform' ) ),
					'link'       => array( 'type' => 'link', 'label' => __( 'Link', 'amk-platform' ), 'default' => 'amk:page:classes' ),
				),
			),
			'cards' => array(
				__( 'Class cards', 'amk-platform' ),
				array(
					'cards' => array(
						'type'    => 'repeater',
						'label'   => __( 'Cards', 'amk-platform' ),
						'fields'  => array(
							'image'      => array( 'type' => 'media', 'label' => __( 'Image', 'amk-platform' ), 'file' => 'desk-flatlay.jpg' ),
							'tag'        => array( 'type' => 'text', 'label' => __( 'Tag', 'amk-platform' ), 'default' => __( 'Group class', 'amk-platform' ) ),
							'title'      => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => '' ),
							'text'       => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => '' ),
							'chips'      => array( 'type' => 'textarea', 'label' => __( 'Small facts (one per line)', 'amk-platform' ), 'default' => "{session}\n8–10 students\nLive online", 'help' => __( '{session} shows the session length from Settings.', 'amk-platform' ) ),
							'link_label' => array( 'type' => 'text', 'label' => __( 'Link label', 'amk-platform' ), 'default' => __( 'Enquire about a place →', 'amk-platform' ) ),
							'link'       => array( 'type' => 'link', 'label' => __( 'Link', 'amk-platform' ), 'default' => 'amk:contact:language-class' ),
						),
						'default' => array(
							array( 'image' => array( 'url' => AMK_URL . 'assets/images/desk-flatlay.jpg' ), 'tag' => __( 'Group class', 'amk-platform' ), 'title' => __( 'GCSE English Language', 'amk-platform' ), 'text' => __( 'Reading analysis, creative and persuasive writing, and exam technique for both papers.', 'amk-platform' ), 'chips' => "{session}\n8–10 students\nLive online", 'link_label' => __( 'Enquire about a place →', 'amk-platform' ), 'link' => 'amk:contact:language-class' ),
							array( 'image' => array( 'url' => AMK_URL . 'assets/images/book-tabs.jpg' ), 'tag' => __( 'Group class', 'amk-platform' ), 'title' => __( 'GCSE English Literature', 'amk-platform' ), 'text' => __( 'Set texts, poetry and Shakespeare, and how to build confident, well-evidenced essays.', 'amk-platform' ), 'chips' => "{session}\n8–10 students\nLive online", 'link_label' => __( 'Enquire about a place →', 'amk-platform' ), 'link' => 'amk:contact:literature-class' ),
						),
						'title_field' => '{{{ title }}}',
					),
				),
			),
			'mc'    => array(
				__( 'Masterclass card', 'amk-platform' ),
				array(
					'mc_on'    => array( 'type' => 'switcher', 'label' => __( 'Show masterclass card', 'amk-platform' ), 'default' => 'yes' ),
					'mc_image' => array( 'type' => 'media', 'label' => __( 'Image', 'amk-platform' ), 'file' => 'books-stack.jpg' ),
					'mc_tag'   => array( 'type' => 'text', 'label' => __( 'Tag', 'amk-platform' ), 'default' => __( 'Coming up', 'amk-platform' ) ),
					'mc_title' => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => __( 'Masterclasses', 'amk-platform' ) ),
					'mc_text'  => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => __( 'Focused one-off sessions on a single paper, text or skill, ideal before mocks and exams.', 'amk-platform' ) ),
					'mc_count' => array( 'type' => 'number', 'label' => __( 'How many upcoming masterclasses to list', 'amk-platform' ), 'default' => 2, 'max' => 6 ),
					'mc_label' => array( 'type' => 'text', 'label' => __( 'Link label', 'amk-platform' ), 'default' => __( 'Reserve a masterclass spot →', 'amk-platform' ) ),
					'mc_link'  => array( 'type' => 'link', 'label' => __( 'Link', 'amk-platform' ), 'default' => 'amk:page:classes#masterclasses' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$head  = '<div class="amk-head-row">' . $this->head( $s ) . AMK_UI::btn( $this->v( $s, 'link_label' ), $this->v( $s, 'link' ), 'link' ) . '</div>';
		$cards = '';
		$files = array( 'desk-flatlay.jpg', 'book-tabs.jpg', 'student-writing.jpg' );
		foreach ( (array) $this->v( $s, 'cards', array() ) as $i => $c ) {
			if ( ! AMK_UI::visible( $c['title'] ) ) {
				continue;
			}
			$cards .= '<article class="amk-card amk-lift amk-zoom amk-reveal"><div class="amk-card__media amk-card__media--1610">' . AMK_UI::img( AMK_UI::img_or( $c['image'], $files[ $i % 3 ] ), $c['title'], 'amk-card__img', 'medium_large' ) . ( $c['tag'] ? '<span class="amk-tag">' . esc_html( $c['tag'] ) . '</span>' : '' ) . '</div>';
			$cards .= '<div class="amk-card__body amk-card__body--lg"><h3 class="amk-card__title amk-card__title--lg">' . esc_html( $c['title'] ) . '</h3>' . AMK_UI::text( $c['text'], 'p', 'amk-card__text' );
			$cards .= AMK_UI::chips( preg_split( '/\r\n|\n/', (string) $c['chips'] ), 'amk-chips--soft' );
			$cards .= '<div class="amk-card__end">' . AMK_UI::btn( $c['link_label'], $c['link'], 'link' ) . '</div></div></article>';
		}
		if ( $this->on( $s, 'mc_on' ) ) {
			$rows = '';
			foreach ( AMK_LMS::upcoming_masterclasses( max( 1, (int) $this->v( $s, 'mc_count', 2 ) ) ) as $m ) {
				$t     = AMK_LMS::masterclass_times( $m->ID );
				$rows .= '<li><span>' . esc_html( get_the_title( $m ) ) . '</span><span class="amk-gold-text">' . esc_html( $t['start'] ? wp_date( 'j M', $t['start']->getTimestamp() ) : '' ) . '</span></li>';
			}
			$cards .= '<article class="amk-card amk-card--navy amk-lift amk-zoom amk-reveal"><div class="amk-card__media amk-card__media--1610">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'mc_image' ), 'books-stack.jpg' ), __( 'Stacks of novels', 'amk-platform' ), 'amk-card__img', 'medium_large' ) . ( $this->v( $s, 'mc_tag' ) ? '<span class="amk-tag amk-tag--gold">' . esc_html( $s['mc_tag'] ) . '</span>' : '' ) . '</div>';
			$cards .= '<div class="amk-card__body amk-card__body--lg"><h3 class="amk-card__title amk-card__title--lg">' . esc_html( $this->v( $s, 'mc_title' ) ) . '</h3>' . AMK_UI::text( $this->v( $s, 'mc_text' ), 'p', 'amk-card__text' );
			$cards .= $rows ? '<ul class="amk-mc-list">' . $rows . '</ul>' : '';
			$cards .= '<div class="amk-card__end">' . AMK_UI::btn( $this->v( $s, 'mc_label' ), $this->v( $s, 'mc_link' ), 'link-gold' ) . '</div></div></article>';
		}
		return $this->section( $head . '<div class="amk-grid amk-grid--3">' . $cards . '</div>', 'amk-sec--classes' );
	}
}

/**
 * Student hub.
 */
class AMK_Widget_Student_Hub extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-student-hub';
	}

	public function get_title() {
		return __( 'Student hub', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-dashboard';
	}

	public function group() {
		return 'home';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'eyebrow'   => array( 'type' => 'text', 'label' => __( 'Small label above', 'amk-platform' ), 'default' => __( 'The Student Hub', 'amk-platform' ) ),
					'title'     => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'One login for lessons, resources and your own private folder.', 'amk-platform' ) ),
					'steps'     => array(
						'type'    => 'repeater',
						'label'   => __( 'Steps', 'amk-platform' ),
						'fields'  => array(
							'title' => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => '' ),
							'text'  => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => '' ),
						),
						'default' => array(
							array( 'title' => __( 'Create a free account', 'amk-platform' ), 'text' => __( 'Instant access to all free courses and resources.', 'amk-platform' ) ),
							array( 'title' => __( 'Join a class to unlock more', 'amk-platform' ), 'text' => __( 'Enrolled students get the paid courses. Pay by card, Apple Pay, Google Pay, PayPal or Klarna.', 'amk-platform' ) ),
							array( 'title' => __( 'Your private folder', 'amk-platform' ), 'text' => __( 'Save your work in a folder only you and {tutor} can see.', 'amk-platform' ) ),
						),
						'title_field' => '{{{ title }}}',
					),
					'btn'       => array( 'type' => 'text', 'label' => __( 'Button', 'amk-platform' ), 'default' => __( 'Create my free account', 'amk-platform' ) ),
					'btn_link'  => array( 'type' => 'link', 'label' => __( 'Button link', 'amk-platform' ), 'default' => 'amk:page:login?tab=signup' ),
				),
			),
			'preview' => array(
				__( 'Dashboard preview', 'amk-platform' ),
				array(
					'preview_on'   => array( 'type' => 'switcher', 'label' => __( 'Show the dashboard preview picture', 'amk-platform' ), 'default' => 'yes' ),
					'preview_name' => array( 'type' => 'text', 'label' => __( 'Example student name', 'amk-platform' ), 'default' => 'Alex' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$steps = '';
		foreach ( (array) $this->v( $s, 'steps', array() ) as $i => $st ) {
			if ( AMK_UI::visible( $st['title'] ) ) {
				$steps .= '<li class="amk-step"><span class="amk-step__num" aria-hidden="true">' . ( $i + 1 ) . '</span><div><strong>' . esc_html( AMK_UI::tokens( $st['title'] ) ) . '</strong>' . AMK_UI::text( $st['text'], 'span' ) . '</div></li>';
			}
		}
		$link  = is_user_logged_in() ? 'amk:page:dashboard' : $this->v( $s, 'btn_link' );
		$label = is_user_logged_in() ? __( 'Go to my dashboard', 'amk-platform' ) : $this->v( $s, 'btn' );
		$left  = '<div class="amk-hub__text"><div class="amk-heading">' . AMK_UI::text( $this->v( $s, 'eyebrow' ), 'span', 'amk-eyebrow amk-eyebrow--gold' ) . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2', true ) . '</div>';
		$left .= $steps ? '<ol class="amk-steps">' . $steps . '</ol>' : '';
		$left .= AMK_UI::btn( $label, $link, 'gold', array( 'size' => 'lg' ) ) . '</div>';
		$right = '';
		if ( $this->on( $s, 'preview_on' ) ) {
			$tutor = amk_setting( 'tutor_name' );
			$right = '<div class="amk-mock amk-reveal" role="img" aria-label="' . esc_attr__( 'Preview of the student dashboard', 'amk-platform' ) . '"><div class="amk-mock__side" aria-hidden="true"><strong>' . esc_html__( 'AMK Hub', 'amk-platform' ) . '</strong><span class="is-active">' . esc_html__( 'Dashboard', 'amk-platform' ) . '</span><span>' . esc_html__( 'My courses', 'amk-platform' ) . '</span><span>' . esc_html__( 'Resources', 'amk-platform' ) . '</span><span>' . esc_html__( 'My folder', 'amk-platform' ) . '</span><span>' . esc_html__( 'Timetable', 'amk-platform' ) . '</span></div>'
				. '<div class="amk-mock__main" aria-hidden="true"><div class="amk-mock__top"><div><span class="amk-muted">' . esc_html__( 'Welcome back', 'amk-platform' ) . '</span><strong>' . esc_html( sprintf( /* translators: %s name */ __( 'Hi, %s', 'amk-platform' ), $this->v( $s, 'preview_name', 'Alex' ) ) ) . '</strong></div><span class="amk-pill amk-pill--gold">' . esc_html__( 'Enrolled', 'amk-platform' ) . '</span></div>'
				. '<div class="amk-mock__grid"><div class="amk-mock__card"><span>' . esc_html__( 'Language Paper 1', 'amk-platform' ) . '</span><span class="amk-progress"><span style="width:72%"></span></span><strong>' . esc_html__( '72% complete', 'amk-platform' ) . '</strong></div><div class="amk-mock__card"><span>' . esc_html__( 'Poetry Anthology', 'amk-platform' ) . '</span><span class="amk-progress"><span style="width:40%"></span></span><strong>' . esc_html__( '40% complete', 'amk-platform' ) . '</strong></div></div>'
				. '<div class="amk-mock__next"><div><span>' . esc_html__( 'Next live class', 'amk-platform' ) . '</span><strong>' . esc_html__( 'English Literature · Wednesday 5pm', 'amk-platform' ) . '</strong></div><span class="amk-mock__join">' . esc_html__( 'Join', 'amk-platform' ) . '</span></div>'
				. '<div class="amk-mock__folder"><div class="amk-mock__row"><strong>' . esc_html__( 'My Private Folder', 'amk-platform' ) . '</strong><span class="amk-muted">' . AMK_Icons::get( 'lock', 13 ) . esc_html( sprintf( /* translators: %s tutor */ __( 'Only you & %s', 'amk-platform' ), $tutor ) ) . '</span></div><div class="amk-mock__row"><span>' . esc_html__( 'Macbeth essay – draft 2.docx', 'amk-platform' ) . '</span><span class="amk-muted">' . esc_html__( 'Reviewed', 'amk-platform' ) . '</span></div><div class="amk-mock__row"><span>' . esc_html__( 'Paper 1 Q4 practice.docx', 'amk-platform' ) . '</span><span class="amk-muted">' . esc_html__( 'New', 'amk-platform' ) . '</span></div></div></div></div>';
		}
		return $this->section( '<div class="amk-hub">' . $left . $right . '</div>', 'amk-sec--navy amk-sec--hub' );
	}
}

/**
 * Tutor intro.
 */
class AMK_Widget_Tutor_Intro extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-tutor-intro';
	}

	public function get_title() {
		return __( 'Tutor intro', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-person';
	}

	public function group() {
		return 'home';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'image'     => array( 'type' => 'media', 'label' => __( 'Photo', 'amk-platform' ), 'file' => 'teacher-video-call.jpg', 'help' => __( 'Replace with a photo of the tutor.', 'amk-platform' ) ),
					'image_alt' => array( 'type' => 'text', 'label' => __( 'Photo description (alt text)', 'amk-platform' ), 'default' => __( 'Tutor teaching a live online lesson', 'amk-platform' ) ),
					'quote'     => array( 'type' => 'textarea', 'label' => __( 'Quote card', 'amk-platform' ), 'default' => __( '"Every lesson is built around what examiners reward."', 'amk-platform' ) ),
				) + self::heading_controls( __( 'Meet your tutor', 'amk-platform' ), __( 'Hi, I\'m {tutor}. I help students understand exactly what examiners are looking for.', 'amk-platform' ), __( '[A short introduction: teaching background, experience as an AQA examiner, and why you started AMK English Tutoring.]', 'amk-platform' ) ) + array(
					'ticks'    => array(
						'type'    => 'repeater',
						'label'   => __( 'Ticks (a tick with [brackets] stays hidden from visitors)', 'amk-platform' ),
						'fields'  => array( 'text' => array( 'type' => 'text', 'label' => __( 'Text', 'amk-platform' ), 'default' => '' ) ),
						'default' => array(
							array( 'text' => __( 'Experienced AQA examiner', 'amk-platform' ) ),
							array( 'text' => __( 'GCSE Language & Literature', 'amk-platform' ) ),
							array( 'text' => __( 'Regular parent updates', 'amk-platform' ) ),
							array( 'text' => __( '[Years] years teaching', 'amk-platform' ) ),
						),
					),
					'btn'      => array( 'type' => 'text', 'label' => __( 'Button', 'amk-platform' ), 'default' => __( 'Read more about me', 'amk-platform' ) ),
					'btn_link' => array( 'type' => 'link', 'label' => __( 'Button link', 'amk-platform' ), 'default' => 'amk:page:about' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$img   = '<div class="amk-intro__media amk-reveal">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'image' ), 'teacher-video-call.jpg' ), $this->v( $s, 'image_alt' ), 'amk-intro__img', 'large' ) . ( AMK_UI::visible( $this->v( $s, 'quote' ) ) ? '<div class="amk-quotecard"><strong>' . esc_html( AMK_UI::tokens( $s['quote'] ) ) . '</strong></div>' : '' ) . '</div>';
		$text  = '<div class="amk-intro__text">' . $this->head( $s ) . AMK_UI::ticks( $this->v( $s, 'ticks', array() ), 'amk-ticks--grid' ) . AMK_UI::btn( $this->v( $s, 'btn' ), $this->v( $s, 'btn_link' ), 'navy', array( 'size' => 'lg' ) ) . '</div>';
		$notes = '';
		foreach ( (array) $this->v( $s, 'ticks', array() ) as $t ) {
			if ( amk_has_placeholder( $t['text'] ) ) {
				$notes = amk_editor_note( __( 'Ticks with [brackets] are hidden from visitors until you replace the bracketed text.', 'amk-platform' ) );
			}
		}
		return $this->section( $notes . '<div class="amk-split">' . $img . $text . '</div>', 'amk-sec--intro' );
	}
}

/**
 * Testimonials showcase (home).
 */
class AMK_Widget_Testimonials_Showcase extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-testimonials-showcase';
	}

	public function get_title() {
		return __( 'Testimonials showcase', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-testimonial';
	}

	public function group() {
		return 'home';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'note'    => array( 'type' => 'note', 'label' => __( 'Shows real, approved testimonials only (AMK Content → Testimonials). The whole section stays hidden from visitors until at least one testimonial is published. No star ratings are shown.', 'amk-platform' ) ),
					'eyebrow' => array( 'type' => 'text', 'label' => __( 'Small label above', 'amk-platform' ), 'default' => __( 'Testimonials', 'amk-platform' ) ),
					'title'   => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'What parents & students say', 'amk-platform' ) ),
					'link_label' => array( 'type' => 'text', 'label' => __( 'Link label', 'amk-platform' ), 'default' => __( 'Read more reviews →', 'amk-platform' ) ),
					'link'    => array( 'type' => 'link', 'label' => __( 'Link', 'amk-platform' ), 'default' => 'amk:page:testimonials' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$list = AMK_UI::testimonials( 3 );
		if ( ! $list ) {
			return AMK_UI::editor_empty( __( 'Testimonials showcase: hidden from visitors until you publish an approved testimonial (AMK Content → Testimonials).', 'amk-platform' ) );
		}
		$first = array_shift( $list );
		$html  = '<div class="amk-heading amk-heading--center">' . AMK_UI::text( $this->v( $s, 'eyebrow' ), 'span', 'amk-eyebrow' ) . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2', true ) . '</div>';
		$html .= '<div class="amk-tgrid">' . AMK_UI::testimonial( $first, 'amk-quote--feature amk-reveal' );
		if ( $list ) {
			$html .= '<div class="amk-tgrid__col">';
			foreach ( $list as $p ) {
				$html .= AMK_UI::testimonial( $p, 'amk-quote--soft amk-lift amk-reveal' );
			}
			$html .= '</div>';
		}
		$html .= '</div><div class="amk-center">' . AMK_UI::btn( $this->v( $s, 'link_label' ), $this->v( $s, 'link' ), 'link' ) . '</div>';
		return $this->section( $html, 'amk-sec--testimonials' );
	}
}

/**
 * FAQs with contact box.
 */
class AMK_Widget_Faq_Contact extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-faq-contact';
	}

	public function get_title() {
		return __( 'FAQs with contact box', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-accordion';
	}

	public function group() {
		return 'home';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				self::heading_controls( __( 'FAQs', 'amk-platform' ), __( 'Questions parents ask', 'amk-platform' ), __( 'Can\'t find your answer? Get in touch and I\'ll reply personally.', 'amk-platform' ) ) + array(
					'group'       => array( 'type' => 'select', 'label' => __( 'FAQ group', 'amk-platform' ), 'options' => array( 'all' => __( 'All', 'amk-platform' ) ) + AMK_CPTs::options( 'faq_group' ), 'default' => 'all' ),
					'count'       => array( 'type' => 'number', 'label' => __( 'How many questions', 'amk-platform' ), 'default' => 5, 'max' => 30 ),
					'box_title'   => array( 'type' => 'text', 'label' => __( 'Contact box title', 'amk-platform' ), 'default' => __( 'Contact {tutor}', 'amk-platform' ) ),
					'box_link'    => array( 'type' => 'text', 'label' => __( 'Contact box link label', 'amk-platform' ), 'default' => __( 'Send an enquiry →', 'amk-platform' ) ),
					'link_label'  => array( 'type' => 'text', 'label' => __( 'Link under the questions', 'amk-platform' ), 'default' => __( 'All FAQs, terms & conditions →', 'amk-platform' ) ),
					'link'        => array( 'type' => 'link', 'label' => __( 'Link', 'amk-platform' ), 'default' => 'amk:page:contact#help' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$items = AMK_UI::faq_items( $this->v( $s, 'group', 'all' ), (int) $this->v( $s, 'count', 5 ) );
		$acc   = AMK_UI::accordion( $items );
		if ( ! $acc ) {
			$acc = AMK_UI::editor_empty( __( 'No published FAQs in this group yet (AMK Content → FAQs).', 'amk-platform' ) );
		}
		$left  = '<div class="amk-faqc__left">' . $this->head( $s ) . AMK_UI::contact_box( array( 'title' => AMK_UI::tokens( $this->v( $s, 'box_title' ) ), 'show_reply' => false, 'link_label' => $this->v( $s, 'box_link' ) ) ) . '</div>';
		$right = '<div class="amk-faqc__right">' . $acc . AMK_UI::btn( $this->v( $s, 'link_label' ), $this->v( $s, 'link' ), 'link' ) . '</div>';
		return $this->section( '<div class="amk-faqc">' . $left . $right . '</div>', 'amk-sec--faq' );
	}
}

/**
 * CTA — Photo banner.
 */
class AMK_Widget_Cta_Photo extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-cta-photo';
	}

	public function get_title() {
		return __( 'CTA — Photo banner', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-call-to-action';
	}

	public function group() {
		return 'home';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'image'    => array( 'type' => 'media', 'label' => __( 'Background photo', 'amk-platform' ), 'file' => 'student-writing.jpg' ),
					'title'    => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( 'Not sure where to start?', 'amk-platform' ) ),
					'text'     => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => __( 'Book a free 15-minute discovery call. We\'ll talk through your child\'s goals and find the right class for them.', 'amk-platform' ) ),
					'btn'      => array( 'type' => 'text', 'label' => __( 'Button', 'amk-platform' ), 'default' => __( 'Book my free call', 'amk-platform' ) ),
					'btn_link' => array( 'type' => 'link', 'label' => __( 'Button link', 'amk-platform' ), 'default' => 'amk:cta' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$inner = '<div class="amk-photo-cta amk-reveal">' . AMK_UI::img( AMK_UI::img_or( $this->v( $s, 'image' ), 'student-writing.jpg' ), '', 'amk-photo-cta__img', 'large', array( 'aria-hidden' => 'true' ) ) . '<div class="amk-photo-cta__in"><div>' . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2', true ) . AMK_UI::text( $this->v( $s, 'text' ), 'p', 'amk-lead' ) . '</div>' . AMK_UI::btn( $this->v( $s, 'btn' ), $this->v( $s, 'btn_link' ), 'gold', array( 'size' => 'lg' ) ) . '</div></div>';
		return $this->section( $inner, 'amk-sec--cta' );
	}
}
