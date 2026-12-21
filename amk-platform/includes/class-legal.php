<?php
/**
 * Legal starter texts (Terms, Privacy, Cookies) and their rendering.
 *
 * STARTER TEXT ONLY — the client must have these checked before launch.
 * Text in [square brackets] is an editor note: visitors never see it.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Legal texts.
 */
class AMK_Legal {

	const OPTION = 'amk_legal_texts';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_amk_legal_save', array( __CLASS__, 'save' ) );
	}

	/**
	 * Documents as shown on the site: the text edited under AMK Content →
	 * Legal text, or the starter text when it has not been edited.
	 *
	 * @return array key => title, sections (title, body)
	 */
	public static function presets() {
		$docs  = self::starter();
		$saved = get_option( self::OPTION, array() );
		foreach ( $docs as $key => $doc ) {
			if ( ! empty( $saved[ $key ]['sections'] ) && is_array( $saved[ $key ]['sections'] ) ) {
				$docs[ $key ]['sections'] = $saved[ $key ]['sections'];
				$docs[ $key ]['edited']   = true;
			}
		}
		return $docs;
	}

	/**
	 * The "last updated" date set in AMK Studio for a document.
	 *
	 * @param string $key Document key.
	 * @param bool   $raw Y-m-d (true) or as shown on the website, e.g. 21 December 2026 (false).
	 * @return string '' when not set.
	 */
	public static function updated( $key, $raw = false ) {
		$saved = get_option( self::OPTION, array() );
		$date  = is_array( $saved ) && isset( $saved[ $key ]['updated'] ) ? (string) $saved[ $key ]['updated'] : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}
		if ( $raw ) {
			return $date;
		}
		$ts = strtotime( $date . ' 12:00:00' );
		return $ts ? wp_date( 'j F Y', $ts, new DateTimeZone( 'UTC' ) ) : '';
	}

	/**
	 * Save a document from AMK Studio. Sections that are exactly the starter text are not
	 * stored, so later improvements to the starter text still reach the website.
	 *
	 * @param string     $key      Document key.
	 * @param array|null $sections Sections (title, body), or null to go back to the starter text.
	 * @param string     $date     Last updated (Y-m-d) or ''.
	 */
	public static function store( $key, $sections, $date ) {
		$starter = self::starter();
		if ( ! isset( $starter[ $key ] ) ) {
			return;
		}
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$doc   = array();
		if ( is_array( $sections ) && $sections !== $starter[ $key ]['sections'] ) {
			$doc['sections'] = array_values( $sections );
		}
		if ( '' !== (string) $date ) {
			$doc['updated'] = (string) $date;
		}
		if ( $doc ) {
			$saved[ $key ] = $doc;
		} else {
			unset( $saved[ $key ] );
		}
		update_option( self::OPTION, $saved, false );
	}

	/**
	 * Sections as editable text: "## Heading" lines, then the body.
	 *
	 * @param array $sections Sections.
	 * @return string
	 */
	public static function to_text( $sections ) {
		$out = array();
		foreach ( $sections as $sec ) {
			$out[] = '## ' . $sec[0] . "\n" . $sec[1];
		}
		return implode( "\n\n", $out );
	}

	/**
	 * Parse editable text back into sections.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	public static function from_text( $text ) {
		$text     = str_replace( "\r\n", "\n", (string) $text );
		$sections = array();
		foreach ( preg_split( '/^##[ \t]*/m', $text ) as $i => $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk ) {
				continue;
			}
			$parts = explode( "\n", $chunk, 2 );
			if ( 0 === $i && ! preg_match( '/^##/', ltrim( $text ) ) ) {
				$sections[] = array( '', sanitize_textarea_field( $chunk ) );
				continue;
			}
			$sections[] = array( sanitize_text_field( $parts[0] ), isset( $parts[1] ) ? sanitize_textarea_field( trim( $parts[1] ) ) : '' );
		}
		return $sections;
	}

	/**
	 * Save handler.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_amk_content' ) || ! check_admin_referer( 'amk_legal_save' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), 403 );
		}
		$key   = isset( $_POST['doc'] ) ? sanitize_key( wp_unslash( $_POST['doc'] ) ) : '';
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( isset( self::starter()[ $key ] ) ) {
			if ( ! empty( $_POST['reset'] ) ) {
				unset( $saved[ $key ] );
			} else {
				$text            = isset( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised per section.
				$sections = self::from_text( $text );
				$date     = isset( $saved[ $key ]['updated'] ) ? (string) $saved[ $key ]['updated'] : '';
				$saved[ $key ] = array_filter(
					array(
						'sections' => $sections,
						'updated'  => $date,
					)
				);
				if ( ! $saved[ $key ] ) {
					unset( $saved[ $key ] );
				}
			}
			update_option( self::OPTION, $saved, false );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=amk-legal&doc=' . $key . '&saved=1' ) );
		exit;
	}

	/**
	 * AMK Content → Legal text.
	 */
	public static function render_admin() {
		if ( ! current_user_can( 'manage_amk_content' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to see this page.', 'amk-platform' ), 403 );
		}
		$docs = self::presets();
		$doc  = isset( $_GET['doc'] ) ? sanitize_key( wp_unslash( $_GET['doc'] ) ) : 'terms'; // phpcs:ignore WordPress.Security.NonceVerification
		$doc  = isset( $docs[ $doc ] ) ? $doc : 'terms';
		echo '<div class="wrap amk-admin"><h1>' . esc_html__( 'Legal text', 'amk-platform' ) . '</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved. The Legal page widgets now show this text.', 'amk-platform' ) . '</p></div>';
		}
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Starter text only — have it checked before launch. Text in [square brackets] is a note to you: visitors never see it. Start each section with a line beginning "## ". {business}, {email}, {phone} and {tutor} are filled in from Settings.', 'amk-platform' ) . '</p></div>';
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $docs as $k => $d ) {
			echo '<a class="nav-tab' . ( $k === $doc ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=amk-legal&doc=' . $k ) ) . '">' . esc_html( $d['title'] ) . '</a>';
		}
		echo '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'amk_legal_save' );
		echo '<input type="hidden" name="action" value="amk_legal_save"><input type="hidden" name="doc" value="' . esc_attr( $doc ) . '">';
		echo '<p><label for="amk-legal-text" class="screen-reader-text">' . esc_html( $docs[ $doc ]['title'] ) . '</label><textarea id="amk-legal-text" name="text" rows="28" class="large-text code">' . esc_textarea( self::to_text( $docs[ $doc ]['sections'] ) ) . '</textarea></p>';
		echo '<p>' . ( empty( $docs[ $doc ]['edited'] ) ? esc_html__( 'Showing the starter text.', 'amk-platform' ) : esc_html__( 'Showing your edited text.', 'amk-platform' ) ) . '</p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'amk-platform' ) . '</button> ';
		if ( ! empty( $docs[ $doc ]['edited'] ) ) {
			echo '<button class="button" name="reset" value="1" onclick="return confirm(this.dataset.c)" data-c="' . esc_attr__( 'Go back to the starter text? Your edits to this document will be lost.', 'amk-platform' ) . '">' . esc_html__( 'Reset to starter text', 'amk-platform' ) . '</button>';
		}
		echo '</p></form></div>';
	}

	/**
	 * Starter documents, written in code.
	 *
	 * @return array key => title, sections (title, body)
	 */
	public static function starter() {
		$biz   = '{business}';
		$email = '{email}';
		return array(
			'terms'   => array(
				'title'    => __( 'Terms & Conditions', 'amk-platform' ),
				'sections' => array(
					array( __( '1. Bookings & payments', 'amk-platform' ), __( "Places in group classes are booked through the student membership, which is paid monthly in advance by card, Apple Pay, Google Pay or PayPal. Your membership starts when the first payment is taken and renews automatically each month until you cancel.\n\nMasterclasses and premium resources are paid in full at checkout. Prices are shown in pounds sterling (GBP). [Say here if you are VAT registered — prices are currently shown without VAT.]", 'amk-platform' ) ),
					array( __( '2. Cancellations & refunds', 'amk-platform' ), __( "You can cancel the membership at any time from My account. Cancelling stops future payments; access continues until the end of the month you have paid for.\n\nUnder the Consumer Contracts Regulations you have 14 days to cancel a new membership. If classes have already started within those 14 days at your request, we may keep a fair amount for the lessons already given.\n\nDigital resources are delivered straight away. When you buy one, you agree to immediate delivery and accept that you lose the 14-day right to cancel once the download is available. If a file is faulty, contact us and we will put it right or refund you. [Add your refund policy for masterclasses, e.g. full refund up to 48 hours before.]", 'amk-platform' ) ),
					array( __( '3. Missed sessions', 'amk-platform' ), __( "If a student misses a live class, the lesson materials are shared in their student account so they can catch up. [Say whether lessons are recorded, and whether missed classes are refunded or moved.]", 'amk-platform' ) ),
					array( __( '4. Online safety & conduct', 'amk-platform' ), __( "Classes take place online. Students should join from a quiet place, use their real first name and treat everyone with respect. Class links are for the enrolled student only and must not be shared.\n\nWe may remove a student from a live class if their behaviour disrupts others. [Add your safeguarding approach and camera/microphone expectations.]", 'amk-platform' ) ),
					array( __( '5. Resources & copyright', 'amk-platform' ), __( "All lessons, videos and resources are protected by copyright. Purchased and free resources are for the personal use of the buyer and their household only. They must not be shared, uploaded, sold or used to teach others without written permission. Lesson videos are for streaming only and must not be downloaded or recorded.", 'amk-platform' ) ),
					array( __( '6. Accounts', 'amk-platform' ), __( "Students under 18 need a parent or guardian's agreement to create an account; we ask for their email address when you sign up. Keep your password private. We may suspend an account that is misused.", 'amk-platform' ) ),
					array( __( '7. Privacy & data', 'amk-platform' ), __( "We look after personal information as explained in our Privacy Policy. Work saved in a student's private folder can only be seen by the student, their linked parent or guardian, and their tutor.", 'amk-platform' ) ),
					array( __( '8. Changes and contact', 'amk-platform' ), __( "We may update these terms from time to time; the version on this page applies to new bookings. Questions? Email {email} or call {phone}. [Add your trading name and address if you are a company.]", 'amk-platform' ) ),
				),
			),
			'privacy' => array(
				'title'    => __( 'Privacy Policy', 'amk-platform' ),
				'sections' => array(
					array( __( 'Who we are', 'amk-platform' ), __( "{business} is run by {tutor} and is the data controller for the personal information collected on this website. Contact: {email}. [Add your address and, if you have one, your ICO registration number.]", 'amk-platform' ) ),
					array( __( 'What we collect', 'amk-platform' ), __( "• Enquiries: your name, email, phone number (if given), your child's year group and your message.\n• Accounts: name, email, password (stored encrypted), year group, and for students under 18 their parent or guardian's email and a record of their consent.\n• Learning: lesson progress, notes, and work uploaded to the private folder, with your tutor's feedback.\n• Orders: name, email, billing country and postcode, and what you bought. Card and PayPal details are handled by Stripe and PayPal — we never see or store them.\n• Newsletter: your email address and the wording you agreed to.", 'amk-platform' ) ),
					array( __( 'Why we use it', 'amk-platform' ), __( "We use your information to reply to enquiries, provide classes, courses and resources, take payments, send parent updates and, if you asked for them, occasional emails about new resources and masterclasses. The legal bases are: performing our contract with you, our legitimate interest in running and improving the service, legal obligations (such as keeping accounts), and your consent for the newsletter.", 'amk-platform' ) ),
					array( __( 'Who we share it with', 'amk-platform' ), __( "Only with services that help us run the business: our website host, Stripe and PayPal (payments), Google (Google Meet links and Google Drive videos) and our email provider. We never sell your information. [List your website host and email provider.]", 'amk-platform' ) ),
					array( __( 'How long we keep it', 'amk-platform' ), __( "Enquiries are deleted automatically after 12 months. Account and learning records are kept while the account is open and for up to one year after. Order records are kept for six years for tax purposes. You can unsubscribe from emails at any time.", 'amk-platform' ) ),
					array( __( 'Your rights', 'amk-platform' ), __( "You can ask to see, correct or delete your information, object to its use, or ask us to stop emailing you. Contact {email}. If you are unhappy with how we handle your information you can complain to the Information Commissioner's Office (ico.org.uk).", 'amk-platform' ) ),
					array( __( 'Children', 'amk-platform' ), __( "Our students are teenagers. When a student under 18 creates an account we ask for a parent or guardian's email address and confirmation that they agree, and we let them know about the account.", 'amk-platform' ) ),
				),
			),
			'cookies' => array(
				'title'    => __( 'Cookie Policy', 'amk-platform' ),
				'sections' => array(
					array( __( 'What cookies are', 'amk-platform' ), __( "Cookies are small files saved by your browser. This website only uses cookies that are needed for it to work: keeping you logged in, remembering your basket and taking payments securely. We do not use advertising or tracking cookies.", 'amk-platform' ) ),
					array( __( 'Videos and payments', 'amk-platform' ), __( "Lesson videos are played from Google Drive (or YouTube/Vimeo where used), and payments are handled by Stripe and PayPal. These services may set their own cookies when you watch a video or pay. See their privacy policies for details.", 'amk-platform' ) ),
					array( __( 'Managing cookies', 'amk-platform' ), __( "You can delete or block cookies in your browser settings. If you block essential cookies you will not be able to log in or buy anything. [If you add analytics later, you will need a cookie banner — ask your developer.]", 'amk-platform' ) ),
				),
			),
		);
	}

	/**
	 * Default cookie register.
	 *
	 * @return array
	 */
	public static function cookie_register() {
		return array(
			array( 'name' => 'wordpress_logged_in_*, wordpress_sec_*', 'provider' => __( 'This website', 'amk-platform' ), 'purpose' => __( 'Keeps you logged in', 'amk-platform' ), 'duration' => __( 'Session or 14 days', 'amk-platform' ) ),
			array( 'name' => 'wordpress_test_cookie', 'provider' => __( 'This website', 'amk-platform' ), 'purpose' => __( 'Checks your browser accepts cookies', 'amk-platform' ), 'duration' => __( 'Session', 'amk-platform' ) ),
			array( 'name' => 'woocommerce_cart_hash, woocommerce_items_in_cart, wp_woocommerce_session_*', 'provider' => __( 'This website (WooCommerce)', 'amk-platform' ), 'purpose' => __( 'Remembers your basket', 'amk-platform' ), 'duration' => __( 'Session or 2 days', 'amk-platform' ) ),
			array( 'name' => '__stripe_mid, __stripe_sid', 'provider' => 'Stripe', 'purpose' => __( 'Fraud prevention during payment', 'amk-platform' ), 'duration' => __( '1 year / 30 minutes', 'amk-platform' ) ),
			array( 'name' => 'ts, ts_c, x-pp-s, tsrce', 'provider' => 'PayPal', 'purpose' => __( 'Secure PayPal checkout', 'amk-platform' ), 'duration' => __( 'Up to 3 years', 'amk-platform' ) ),
		);
	}

	/**
	 * Body text: [notes] shown to editors only, stripped for visitors.
	 *
	 * @param string $text Text.
	 * @return string HTML
	 */
	public static function body( $text ) {
		$text  = AMK_UI::tokens( (string) $text );
		$notes = AMK_UI::can_see_notes();
		$out   = '';
		foreach ( preg_split( "/\n\s*\n/", $text ) as $para ) {
			$para = trim( $para );
			if ( ! $notes ) {
				$para = amk_strip_placeholders( $para );
			}
			if ( '' === $para ) {
				continue;
			}
			$html = esc_html( $para );
			if ( $notes ) {
				$html = preg_replace( '/\[([^\]]{1,400})\]/u', '<mark class="amk-note-inline" title="' . esc_attr__( 'Editor note — visitors do not see this', 'amk-platform' ) . '">[$1]</mark>', $html );
			}
			if ( preg_match( '/^• /m', $para ) ) {
				$items = array_filter( array_map( 'trim', explode( '•', $html ) ) );
				$out  .= '<ul>';
				foreach ( $items as $it ) {
					$out .= '<li>' . nl2br( $it ) . '</li>';
				}
				$out .= '</ul>';
			} else {
				$out .= '<p>' . nl2br( $html ) . '</p>';
			}
		}
		return $out;
	}

	/**
	 * Sections of a preset as q/a items for accordions.
	 *
	 * @param string $key Preset.
	 * @return array
	 */
	public static function as_items( $key ) {
		$p   = self::presets();
		$out = array();
		if ( isset( $p[ $key ] ) ) {
			foreach ( $p[ $key ]['sections'] as $sec ) {
				$out[] = array( 'q' => $sec[0], 'a' => $sec[1] );
			}
		}
		return $out;
	}
}
