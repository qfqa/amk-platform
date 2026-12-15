<?php
/**
 * Classes widgets: Class details, Timetable, Masterclasses, Booking embed.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;

/**
 * Class details.
 */
class AMK_Widget_Class_Details extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-class-details';
	}

	public function get_title() {
		return __( 'Class details', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-info-box';
	}

	public function group() {
		return 'classes';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Classes', 'amk-platform' ),
				array(
					'note' => array( 'type' => 'note', 'label' => __( '{price} shows the student membership price from WooCommerce (e.g. £49.00 / month). "Join now" goes straight to the membership checkout.', 'amk-platform' ) ),
					'rows' => array(
						'type'    => 'repeater',
						'label'   => __( 'Classes', 'amk-platform' ),
						'fields'  => array(
							'image'      => array( 'type' => 'media', 'label' => __( 'Image', 'amk-platform' ), 'file' => 'desk-flatlay.jpg' ),
							'tag'        => array( 'type' => 'text', 'label' => __( 'Tag', 'amk-platform' ), 'default' => __( 'Group class', 'amk-platform' ) ),
							'title'      => array( 'type' => 'text', 'label' => __( 'Title', 'amk-platform' ), 'default' => '' ),
							'text'       => array( 'type' => 'textarea', 'label' => __( 'Text', 'amk-platform' ), 'default' => '' ),
							'ticks'      => array( 'type' => 'textarea', 'label' => __( 'What is covered (one per line)', 'amk-platform' ), 'default' => '', 'rows' => 5 ),
							'price'      => array( 'type' => 'text', 'label' => __( 'Price', 'amk-platform' ), 'default' => '{price}' ),
							'btn'        => array( 'type' => 'text', 'label' => __( 'Button', 'amk-platform' ), 'default' => __( 'Request a place', 'amk-platform' ) ),
							'btn_link'   => array( 'type' => 'link', 'label' => __( 'Button link', 'amk-platform' ), 'default' => 'amk:contact:language-class' ),
							'join'       => array( 'type' => 'text', 'label' => __( 'Second button (empty = none)', 'amk-platform' ), 'default' => __( 'Join now', 'amk-platform' ) ),
							'join_link'  => array( 'type' => 'link', 'label' => __( 'Second button link', 'amk-platform' ), 'default' => 'amk:join' ),
						),
						'default' => array(
							array( 'image' => array( 'url' => AMK_URL . 'assets/images/desk-flatlay.jpg' ), 'tag' => __( 'Group class', 'amk-platform' ), 'title' => __( 'GCSE English Language', 'amk-platform' ), 'text' => __( 'Building the reading and writing skills both AQA papers test, with plenty of timed practice and feedback.', 'amk-platform' ), 'ticks' => "Paper 1 reading & creative writing\nPaper 2 viewpoints & persuasive writing\nLanguage analysis\nTimed exam practice", 'price' => '{price}', 'btn' => __( 'Request a place', 'amk-platform' ), 'btn_link' => 'amk:contact:language-class', 'join' => __( 'Join now', 'amk-platform' ), 'join_link' => 'amk:join' ),
							array( 'image' => array( 'url' => AMK_URL . 'assets/images/book-tabs.jpg' ), 'tag' => __( 'Group class', 'amk-platform' ), 'title' => __( 'GCSE English Literature', 'amk-platform' ), 'text' => __( 'Knowing the set texts inside out and writing confident, well-evidenced essays under exam conditions.', 'amk-platform' ), 'ticks' => "Shakespeare: Macbeth\n19th-century novel: A Christmas Carol\nModern text: An Inspector Calls\nPower and Conflict poetry & unseen poetry", 'price' => '{price}', 'btn' => __( 'Request a place', 'amk-platform' ), 'btn_link' => 'amk:contact:literature-class', 'join' => __( 'Join now', 'amk-platform' ), 'join_link' => 'amk:join' ),
						),
						'title_field' => '{{{ title }}}',
					),
				),
			),
		);
	}

	protected function html( $s ) {
		$rows  = '';
		$files = array( 'desk-flatlay.jpg', 'book-tabs.jpg' );
		$has   = (bool) AMK_Subscriptions::membership_product_id();
		foreach ( (array) $this->v( $s, 'rows', array() ) as $i => $r ) {
			if ( ! AMK_UI::visible( $r['title'] ) ) {
				continue;
			}
			$price = trim( AMK_UI::tokens( $r['price'] ) );
			$pr    = '';
			if ( '' !== $price && AMK_UI::visible( $price ) ) {
				$parts = explode( ' / ', $price, 2 );
				$pr    = '<strong class="amk-price amk-price--lg">' . esc_html( $parts[0] ) . ( isset( $parts[1] ) ? ' <span>/ ' . esc_html( $parts[1] ) . '</span>' : '' ) . '</strong>';
			}
			$join  = ( 'amk:join' === trim( $r['join_link'] ) && ! $has ) ? '' : AMK_UI::btn( $r['join'], $r['join_link'], 'gold' );
			$text  = '<div class="amk-cd__text"><span class="amk-tag amk-tag--soft">' . esc_html( $r['tag'] ) . '</span><h2 class="amk-h amk-h2 amk-h--md">' . esc_html( $r['title'] ) . '</h2>' . AMK_UI::text( $r['text'], 'p', 'amk-lead amk-lead--sm' );
			$text .= AMK_UI::ticks( preg_split( '/\r\n|\n/', (string) $r['ticks'] ), 'amk-ticks--grid' );
			$text .= '<div class="amk-cd__foot">' . $pr . '<div class="amk-btn-row">' . AMK_UI::btn( $r['btn'], $r['btn_link'], 'navy' ) . $join . '</div></div></div>';
			$img   = '<div class="amk-cd__media">' . AMK_UI::img( AMK_UI::img_or( $r['image'], $files[ $i % 2 ] ), $r['title'], 'amk-cd__img', 'large' ) . '</div>';
			$rows .= '<article class="amk-split amk-cd amk-reveal' . ( $i % 2 ? ' amk-split--rev' : '' ) . '">' . $img . $text . '</article>';
		}
		return $rows ? $this->section( '<div class="amk-stack">' . $rows . '</div>', 'amk-sec--cd' ) : '';
	}
}

/**
 * Timetable.
 */
class AMK_Widget_Timetable extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-timetable';
	}

	public function get_title() {
		return __( 'Timetable', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-table';
	}

	public function group() {
		return 'classes';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				array(
					'note'          => array( 'type' => 'note', 'label' => __( 'Rows come from AMK Classes → Class groups (and Masterclasses). Places left update automatically. Term name and dates come from Settings.', 'amk-platform' ) ),
					'eyebrow'       => array( 'type' => 'text', 'label' => __( 'Small label above', 'amk-platform' ), 'default' => __( 'Timetable', 'amk-platform' ) ),
					'title'         => array( 'type' => 'textarea', 'label' => __( 'Heading', 'amk-platform' ), 'default' => __( '{term} timetable', 'amk-platform' ) ),
					'side_text'     => array( 'type' => 'text', 'label' => __( 'Text on the right', 'amk-platform' ), 'default' => __( 'All times UK time · Term dates: {term_dates}', 'amk-platform' ) ),
					'link_label'    => array( 'type' => 'text', 'label' => __( 'Link on the right (instead of the text)', 'amk-platform' ), 'default' => '' ),
					'link'          => array( 'type' => 'link', 'label' => __( 'Link', 'amk-platform' ), 'default' => 'amk:page:classes#timetable' ),
					'show_year'     => array( 'type' => 'switcher', 'label' => __( 'Show year-group column', 'amk-platform' ), 'default' => 'yes' ),
					'masterclasses' => array( 'type' => 'switcher', 'label' => __( 'Add upcoming masterclasses', 'amk-platform' ), 'default' => '' ),
					'request_label' => array( 'type' => 'text', 'label' => __( 'Request button', 'amk-platform' ), 'default' => __( 'Request a place', 'amk-platform' ) ),
					'waitlist_label' => array( 'type' => 'text', 'label' => __( 'Waitlist button', 'amk-platform' ), 'default' => __( 'Join waitlist', 'amk-platform' ) ),
					'bg'            => array( 'type' => 'select', 'label' => __( 'Background', 'amk-platform' ), 'options' => array( 'light' => __( 'Light grey', 'amk-platform' ), 'white' => __( 'White', 'amk-platform' ) ), 'default' => 'light' ),
				),
			),
		);
	}

	protected function html( $s ) {
		$side = $this->v( $s, 'link_label' ) ? AMK_UI::btn( $s['link_label'], $this->v( $s, 'link' ), 'link' ) : AMK_UI::text( $this->v( $s, 'side_text' ), 'span', 'amk-muted' );
		$head = '<div class="amk-head-row amk-reveal"><div class="amk-heading">' . AMK_UI::text( $this->v( $s, 'eyebrow' ), 'span', 'amk-eyebrow' ) . AMK_UI::text( $this->v( $s, 'title' ), 'h2', 'amk-h amk-h2', true ) . '</div>' . $side . '</div>';
		$tbl  = AMK_UI::timetable(
			array(
				'show_year'      => $this->on( $s, 'show_year' ),
				'masterclasses'  => $this->on( $s, 'masterclasses' ),
				'request_label'  => $this->v( $s, 'request_label', __( 'Request a place', 'amk-platform' ) ),
				'waitlist_label' => $this->v( $s, 'waitlist_label', __( 'Join waitlist', 'amk-platform' ) ),
			)
		);
		return $this->section( $head . '<div class="amk-reveal">' . $tbl . '</div>', 'amk-sec--timetable' . ( 'white' === $this->v( $s, 'bg' ) ? '' : ' amk-sec--light' ), 'timetable' );
	}
}

/**
 * Masterclasses.
 */
class AMK_Widget_Masterclasses extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-masterclasses';
	}

	public function get_title() {
		return __( 'Masterclasses', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function group() {
		return 'classes';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				self::heading_controls( __( 'Masterclasses', 'amk-platform' ), __( 'Upcoming masterclasses', 'amk-platform' ), __( 'One-off focused sessions, open to any GCSE student.', 'amk-platform' ) ) + array(
					'count'   => array( 'type' => 'number', 'label' => __( 'How many', 'amk-platform' ), 'default' => 3, 'max' => 12 ),
					'reserve' => array( 'type' => 'text', 'label' => __( 'Reserve button', 'amk-platform' ), 'default' => __( 'Reserve', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function html( $s ) {
		return $this->section( $this->head( $s, 'h2', 'amk-reveal' ) . AMK_UI::masterclass_cards( array( 'count' => (int) $this->v( $s, 'count', 3 ), 'reserve_label' => $this->v( $s, 'reserve', __( 'Reserve', 'amk-platform' ) ) ) ), 'amk-sec--mc', 'masterclasses' );
	}
}

/**
 * Booking embed.
 */
class AMK_Widget_Booking_Embed extends AMK_Widget_Base {

	public function get_name() {
		return 'amk-booking-embed';
	}

	public function get_title() {
		return __( 'Booking embed', 'amk-platform' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function group() {
		return 'classes';
	}

	protected function schema() {
		return array(
			'content' => array(
				__( 'Content', 'amk-platform' ),
				self::heading_controls( __( 'Free discovery call', 'amk-platform' ), __( 'Pick a time that suits you', 'amk-platform' ), __( '15 minutes by phone or video call to talk through your child\'s needs and the right class. No obligation.', 'amk-platform' ) ) + array(
					'url'      => array( 'type' => 'link', 'label' => __( 'Booking page link (empty = AMK Settings → Settings → Booking link)', 'amk-platform' ), 'help' => __( 'A secure https booking link, e.g. from Calendly or Google Calendar appointment schedules. With no link, visitors get a button to the enquiry form instead.', 'amk-platform' ) ),
					'mode'     => array( 'type' => 'select', 'label' => __( 'Show as', 'amk-platform' ), 'options' => array( 'iframe' => __( 'Calendar on the page', 'amk-platform' ), 'button' => __( 'Button that opens the booking page', 'amk-platform' ) ), 'default' => 'iframe' ),
					'btn'      => array( 'type' => 'text', 'label' => __( 'Button text', 'amk-platform' ), 'default' => __( 'Pick a time', 'amk-platform' ) ),
					'meeting'  => array( 'type' => 'text', 'label' => __( 'Note under the calendar', 'amk-platform' ), 'default' => __( 'Calls take place by phone or video — you choose when you book.', 'amk-platform' ) ),
				),
			),
		);
	}

	protected function register_controls() {
		parent::register_controls();
		$this->start_controls_section( 'amk_embed_size', array( 'label' => __( 'Calendar height', 'amk-platform' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control(
			'height',
			array(
				'label'           => __( 'Height', 'amk-platform' ),
				'type'            => Controls_Manager::SLIDER,
				'size_units'      => array( 'px' ),
				'range'           => array( 'px' => array( 'min' => 300, 'max' => 1400 ) ),
				'default'         => array( 'size' => 720, 'unit' => 'px' ),
				'tablet_default'  => array( 'size' => 780, 'unit' => 'px' ),
				'mobile_default'  => array( 'size' => 900, 'unit' => 'px' ),
				'selectors'       => array( '{{WRAPPER}} .amk-embed iframe' => 'height: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected function html( $s ) {
		$url  = amk_normalize_url( $this->v( $s, 'url' ) );
		$url  = $url ? $url : amk_normalize_url( amk_setting( 'booking_url' ) );
		$ok   = $url && 0 === strpos( $url, 'https://' );
		$head = $this->head( $s );
		if ( ! $ok ) {
			$body = '<div class="amk-btn-row">' . AMK_UI::btn( $this->v( $s, 'btn' ), amk_contact_url( 'discovery-call' ), 'gold', array( 'size' => 'lg' ) ) . '</div>' . amk_editor_note( __( 'No booking link yet: the button opens the enquiry form with "discovery call" selected. Add a booking link in AMK Settings → Settings to show a calendar.', 'amk-platform' ) );
		} elseif ( 'button' === $this->v( $s, 'mode' ) ) {
			$body = '<div class="amk-btn-row">' . AMK_UI::btn( $this->v( $s, 'btn' ), $url, 'gold', array( 'size' => 'lg' ) ) . '</div>';
		} else {
			$body = '<div class="amk-embed"><iframe src="' . esc_url( $url ) . '" title="' . esc_attr__( 'Book a discovery call', 'amk-platform' ) . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe></div><p class="amk-muted">' . esc_html( $this->v( $s, 'meeting' ) ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open the booking page in a new tab', 'amk-platform' ) . '</a></p>';
		}
		return $this->section( $head . $body, 'amk-sec--booking', 'book' );
	}
}
