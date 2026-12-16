<?php
/**
 * States for the mobile audit (tests/browser/mobile.js). TEST SITES ONLY.
 *
 *   wp eval-file tests/fixtures/mobile-states.php setup     → prints JSON (URLs, test logins)
 *   wp eval-file tests/fixtures/mobile-states.php state <name> <on|off>
 *   wp eval-file tests/fixtures/mobile-states.php teardown  → removes everything it made
 *
 * States: resources-empty, testimonials-hidden, folder-files, feature-off.
 * Everything created is listed in the option amk_mobile_fixture and removed by teardown.
 *
 * @package AMK
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// WP-CLI only: never from a web request.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

$cmd  = isset( $args[0] ) ? $args[0] : 'setup';
$key  = 'amk_mobile_fixture';
$data = get_option( $key, array() );
$data = is_array( $data ) ? $data : array();

$out = function ( $v ) {
	echo wp_json_encode( $v, JSON_UNESCAPED_SLASHES ) . "\n";
};

if ( 'setup' === $cmd ) {
	if ( ! empty( $data['ready'] ) ) {
		$out( $data['public'] );
		return;
	}
	$made = array(
		'posts' => array(),
		'users' => array(),
	);
	$user = function ( $login, $role ) use ( &$made ) {
		$pass = wp_generate_password( 20, false );
		$id   = wp_insert_user(
			array(
				'user_login'   => $login . '_' . wp_generate_password( 4, false, false ),
				'user_email'   => $login . '_' . wp_generate_password( 4, false, false ) . '@example.test',
				'user_pass'    => $pass,
				'role'         => $role,
				'display_name' => ucfirst( str_replace( 'amkmob', '', $login ) ) . ' Tester',
				'first_name'   => ucfirst( str_replace( 'amkmob', '', $login ) ),
			)
		);
		update_user_meta( $id, 'show_admin_bar_front', 'false' );
		$made['users'][] = $id;
		return array(
			'id'   => $id,
			'user' => get_userdata( $id )->user_login,
			'pass' => $pass,
		);
	};
	$post = function ( $args, $meta = array() ) use ( &$made ) {
		$id = wp_insert_post( array_merge( array( 'post_status' => 'publish' ), $args ) );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, $k, $v );
		}
		$made['posts'][] = $id;
		return $id;
	};
	$free    = $user( 'amkmobfree', 'amk_free' );
	$student = $user( 'amkmobstudent', 'amk_free' );
	$parent  = $user( 'amkmobparent', 'amk_parent' );
	update_user_meta( $student['id'], 'amk_manual_enrolled', '1' );
	update_user_meta( $student['id'], 'amk_manual_end', '' );
	AMK_Access::sync_user( $student['id'] );
	$groups = AMK_LMS::class_groups();
	if ( $groups ) {
		update_user_meta( $student['id'], 'amk_class_groups', array( (int) $groups[0]->ID ) );
	}
	AMK_Access::link_parent( $parent['id'], $student['id'] );

	$free_course   = $post( array( 'post_type' => 'amk_course', 'post_title' => 'Mobile test: free course', 'post_excerpt' => 'A free course used by the mobile audit.' ), array( '_amk_access' => 'free', '_amk_login' => '' ) );
	$member_course = $post( array( 'post_type' => 'amk_course', 'post_title' => 'Mobile test: member course', 'post_excerpt' => 'A member course used by the mobile audit.' ), array( '_amk_access' => 'students' ) );
	$public_course = $post( array( 'post_type' => 'amk_course', 'post_title' => 'Mobile test: open course', 'post_excerpt' => 'An open course used by the mobile audit.' ), array( '_amk_access' => 'free', '_amk_login' => 'none' ) );
	$body          = "In this lesson we look at how the paper is structured and how to plan your time.\n\nTake notes as you watch.";
	$l_free        = $post( array( 'post_type' => 'amk_lesson', 'post_title' => 'How Paper 1 works', 'post_content' => $body, 'menu_order' => 1 ), array( '_amk_course_id' => $free_course ) );
	$l_member      = $post( array( 'post_type' => 'amk_lesson', 'post_title' => 'Planning a Grade 9 answer', 'post_content' => $body, 'menu_order' => 1 ), array( '_amk_course_id' => $member_course ) );
	$l_member2     = $post( array( 'post_type' => 'amk_lesson', 'post_title' => 'Writing the conclusion', 'post_content' => $body, 'menu_order' => 2 ), array( '_amk_course_id' => $member_course ) );
	$l_soon        = $post( array( 'post_type' => 'amk_lesson', 'post_title' => 'Model answers explained', 'post_content' => $body, 'menu_order' => 3 ), array( '_amk_course_id' => $member_course ) );
	$l_preview     = $post( array( 'post_type' => 'amk_lesson', 'post_title' => 'Free preview: what examiners look for', 'post_content' => $body, 'menu_order' => 4 ), array( '_amk_course_id' => $member_course, '_amk_access' => 'public' ) );
	$l_public      = $post( array( 'post_type' => 'amk_lesson', 'post_title' => 'Welcome to the course', 'post_content' => $body, 'menu_order' => 1 ), array( '_amk_course_id' => $public_course ) );
	foreach ( array( $l_free, $l_member, $l_member2, $l_public, $l_preview ) as $l ) {
		AMK_Video::save( $l, 'drive', 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345/view' );
	}

	$ids = array();
	if ( function_exists( 'wc_get_product' ) ) {
		$cat = get_term_by( 'slug', 'resources', 'product_cat' );
		$cat = $cat ? (int) $cat->term_id : (int) wp_insert_term( 'Resources', 'product_cat', array( 'slug' => 'resources' ) )['term_id'];
		foreach ( array( array( 'Mobile test: Grade 9 revision pack', '4.99' ), array( 'Mobile test: free quotation cards', '0' ) ) as $r ) {
			$p = new WC_Product_Simple();
			$p->set_name( $r[0] );
			$p->set_regular_price( $r[1] );
			$p->set_status( 'publish' );
			$p->set_virtual( true );
			$p->set_short_description( 'A printable resource used by the mobile audit.' );
			$p->set_category_ids( array( $cat ) );
			$ids[]           = $p->save();
			$made['posts'][] = end( $ids );
		}
		$order = wc_create_order( array( 'customer_id' => $student['id'] ) );
		$order->add_product( wc_get_product( $ids[0] ), 1 );
		$order->set_billing_first_name( 'Student' );
		$order->set_billing_last_name( 'Tester' );
		$order->set_billing_email( get_userdata( $student['id'] )->user_email );
		$order->set_billing_country( 'GB' );
		$order->set_billing_postcode( 'SW1A 1AA' );
		$order->calculate_totals();
		$order->set_status( 'completed' );
		$order->save();
		$made['order'] = $order->get_id();
	}
	$made['posts'][] = $post( array( 'post_type' => 'amk_testimonial', 'post_title' => 'Mobile test parent', 'post_content' => 'Test text for the mobile audit only. It is removed when the audit ends.' ), array( '_amk_role' => 'Parent' ) );

	$data = array(
		'ready'  => true,
		'made'   => $made,
		'public' => array(
			'free'          => $free,
			'student'       => $student,
			'parent'        => $parent,
			'course_member' => get_permalink( $member_course ),
			'lesson_free'   => get_permalink( $l_free ),
			'lesson_member' => get_permalink( $l_member ),
			'lesson_soon'   => get_permalink( $l_soon ),
			'lesson_public' => get_permalink( $l_public ),
			'lesson_preview' => get_permalink( $l_preview ),
			'order_received' => isset( $made['order'] ) ? wc_get_order( $made['order'] )->get_checkout_order_received_url() : '',
			'product'       => $ids ? (int) $ids[0] : 0,
			'basket'        => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
			'checkout'      => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
			'account'       => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '',
		),
	);
	update_option( $key, $data, false );
	$out( $data['public'] );
	return;
}

if ( 'state' === $cmd ) {
	$name = isset( $args[1] ) ? $args[1] : '';
	$on   = isset( $args[2] ) && 'on' === $args[2];
	$hide = function ( $type, $meta_cat = '' ) use ( &$data ) {
		$q = array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' );
		if ( $meta_cat ) {
			$q['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => array( $meta_cat ) ) ); // phpcs:ignore
		}
		$ids = get_posts( $q );
		foreach ( $ids as $id ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		}
		return $ids;
	};
	$show = function ( $ids ) {
		foreach ( (array) $ids as $id ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		}
	};
	switch ( $name ) {
		case 'resources-empty':
			if ( $on && empty( $data['hidden_resources'] ) ) {
				$data['hidden_resources'] = $hide( 'product', 'resources' );
			} elseif ( ! $on && ! empty( $data['hidden_resources'] ) ) {
				$show( $data['hidden_resources'] );
				unset( $data['hidden_resources'] );
			}
			break;
		case 'testimonials-hidden':
			if ( $on && empty( $data['hidden_testimonials'] ) ) {
				$data['hidden_testimonials'] = $hide( 'amk_testimonial' );
			} elseif ( ! $on && ! empty( $data['hidden_testimonials'] ) ) {
				$show( $data['hidden_testimonials'] );
				unset( $data['hidden_testimonials'] );
			}
			break;
		case 'folder-files':
			$sid = (int) $data['public']['student']['id'];
			if ( $on && empty( $data['folder_files'] ) ) {
				$data['folder_files'] = array();
				foreach ( array( 'Language Paper 1 practice essay - final draft.pdf', 'Poetry comparison notes.pdf' ) as $i => $name_ ) {
					$tmp = wp_tempnam( 'amk' );
					file_put_contents( $tmp, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n" ); // phpcs:ignore
					$fid = AMK_Folders::add_file( $sid, $sid, $tmp, $name_, filesize( $tmp ), false );
					@unlink( $tmp ); // phpcs:ignore
					if ( ! is_wp_error( $fid ) ) {
						$data['folder_files'][] = (int) $fid;
						if ( 0 === $i && true ) {
							AMK_Folders::save_feedback( $fid, 'Good structure. Add one more quotation in paragraph two.', 'feedback' );
						}
					}
				}
			} elseif ( ! $on && ! empty( $data['folder_files'] ) ) {
				foreach ( $data['folder_files'] as $fid ) {
					if ( true ) {
						AMK_Folders::delete( $fid );
					}
				}
				unset( $data['folder_files'] );
			}
			break;
		case 'feature-off':
			if ( $on ) {
				$data['features_backup'] = get_option( AMK_Features::OPTION, null );
				$v                       = AMK_Features::stored();
				$v['on']['login']        = false;
				AMK_Features::update( $v );
			} elseif ( array_key_exists( 'features_backup', $data ) ) {
				null === $data['features_backup'] ? delete_option( AMK_Features::OPTION ) : update_option( AMK_Features::OPTION, $data['features_backup'] );
				unset( $data['features_backup'] );
			}
			break;
	}
	update_option( $key, $data, false );
	$out( array( 'state' => $name, 'on' => $on ) );
	return;
}

if ( 'teardown' === $cmd ) {
	foreach ( array( 'resources-empty', 'testimonials-hidden', 'folder-files', 'feature-off' ) as $st ) {
		WP_CLI::runcommand( 'eval-file ' . escapeshellarg( __FILE__ ) . ' state ' . $st . ' off', array( 'launch' => false, 'return' => true ) );
	}
	$data = get_option( $key, array() );
	if ( ! empty( $data['made']['order'] ) && function_exists( 'wc_get_order' ) ) {
		$o = wc_get_order( $data['made']['order'] );
		if ( $o ) {
			$o->delete( true );
		}
	}
	foreach ( isset( $data['made']['posts'] ) ? $data['made']['posts'] : array() as $p ) {
		wp_delete_post( $p, true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( isset( $data['made']['users'] ) ? $data['made']['users'] : array() as $u ) {
		wp_delete_user( $u );
	}
	delete_option( $key );
	$out( array( 'teardown' => true ) );
}
