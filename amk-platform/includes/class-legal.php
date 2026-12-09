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

	/**
	 * Preset documents.
	 *
	 * @return array key => title, sections (title, body)
	 */
	public static function presets() {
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
