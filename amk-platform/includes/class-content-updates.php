<?php
/**
 * Content updates: after a plugin update, replace default texts on pages
 * built by the setup — only where the text is still exactly the old default
 * (never text the client edited). Backup + undo, once per version.
 *
 * Map file: data/text-updates.json
 * { "1.0.1": [ { "old": "Old text", "new": "New text" } ] }
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Content updates.
 */
class AMK_Content_Updates {

	const OPTION = 'amk_content_version';
	const LOG    = 'amk_content_log';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_auto' ), 20 );
		add_action( 'admin_post_amk_content_update', array( __CLASS__, 'handle' ) );
	}

	/**
	 * The map.
	 *
	 * @return array version => list of old/new
	 */
	public static function map() {
		$file = AMK_DIR . 'data/text-updates.json';
		$data = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$data = is_array( $data ) ? $data : array();
		$data = apply_filters( 'amk_text_updates', $data );
		uksort( $data, 'version_compare' );
		return $data;
	}

	/**
	 * Versions not applied yet.
	 *
	 * @return array
	 */
	public static function pending() {
		$done = get_option( self::OPTION, '0' );
		$out  = array();
		foreach ( self::map() as $ver => $pairs ) {
			if ( version_compare( $ver, $done, '>' ) && version_compare( $ver, AMK_VERSION, '<=' ) ) {
				$out[ $ver ] = $pairs;
			}
		}
		return $out;
	}

	/**
	 * A fresh setup already has the newest wording: mark every version as applied.
	 */
	public static function mark_current() {
		update_option( self::OPTION, AMK_VERSION );
	}

	/**
	 * Auto-run once per version.
	 */
	public static function maybe_auto() {
		if ( ! amk_setting_on( 'auto_content_updates' ) || ! current_user_can( 'manage_amk_settings' ) || wp_doing_ajax() ) {
			return;
		}
		$pending = self::pending();
		if ( ! $pending ) {
			return;
		}
		$undone = (string) get_option( 'amk_content_undone', '' );
		if ( $undone && version_compare( self::newest( array_keys( $pending ) ), $undone, '<=' ) ) {
			return; // The client undid this update: only a manual "Apply" brings it back.
		}
		self::apply();
	}

	/**
	 * Pages to update: pages created by the setup.
	 *
	 * @return int[]
	 */
	public static function target_posts() {
		$ids = array_values( array_filter( array_map( 'intval', (array) get_option( 'amk_pages', array() ) ) ) );
		$more = get_posts(
			array(
				'post_type'      => array( 'page', 'elementor_library' ),
				'post_status'    => 'any',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'meta_key'       => '_amk_page', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return array_values( array_unique( array_merge( $ids, array_map( 'intval', $more ) ) ) );
	}

	/**
	 * Replace exact-match strings inside Elementor settings.
	 *
	 * @param mixed $node  Data node.
	 * @param array $pairs old => new.
	 * @param int   $count Changes (by reference).
	 * @return mixed
	 */
	public static function walk( $node, $pairs, &$count ) {
		if ( is_array( $node ) ) {
			foreach ( $node as $k => $v ) {
				$node[ $k ] = self::walk( $v, $pairs, $count );
			}
			return $node;
		}
		if ( is_string( $node ) && isset( $pairs[ $node ] ) ) {
			++$count;
			return $pairs[ $node ];
		}
		return $node;
	}

	/**
	 * Newest of a list of version numbers, by version order (max() compares
	 * strings, so it would put 1.0.9 above 1.0.10).
	 *
	 * @param array $versions Version numbers.
	 * @return string
	 */
	public static function newest( $versions ) {
		$versions = array_map( 'strval', (array) $versions );
		if ( ! $versions ) {
			return '0';
		}
		usort( $versions, 'version_compare' );
		return (string) end( $versions );
	}

	/**
	 * Apply all pending versions.
	 *
	 * @return array result: changed (int), pages (int), version
	 */
	public static function apply() {
		$pending = self::pending();
		if ( ! $pending ) {
			return array( 'changed' => 0, 'pages' => 0, 'version' => get_option( self::OPTION, '0' ) );
		}
		$pairs = array();
		foreach ( $pending as $list ) {
			foreach ( (array) $list as $p ) {
				if ( isset( $p['old'], $p['new'] ) && is_string( $p['old'] ) && is_string( $p['new'] ) && '' !== $p['old'] ) {
					$pairs[ $p['old'] ] = $p['new'];
				}
			}
		}
		$last    = self::newest( array_keys( $pending ) );
		$changed = 0;
		$pages   = 0;
		$backup  = array();
		foreach ( self::target_posts() as $id ) {
			$raw = get_post_meta( $id, '_elementor_data', true );
			if ( ! $raw ) {
				continue;
			}
			$data = is_array( $raw ) ? $raw : json_decode( $raw, true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$count = 0;
			$new   = self::walk( $data, $pairs, $count );
			if ( $count ) {
				$backup[ $id ] = is_array( $raw ) ? wp_json_encode( $raw ) : $raw;
				update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $new ) ) );
				$changed += $count;
				++$pages;
			}
		}
		update_option( 'amk_content_backup', array( 'from' => get_option( self::OPTION, '0' ), 'to' => $last, 'posts' => $backup, 'time' => time() ), false );
		update_option( self::OPTION, $last, false );
		self::clear_css();
		$result = array( 'changed' => $changed, 'pages' => $pages, 'version' => $last, 'time' => time() );
		update_option( self::LOG, $result, false );
		return $result;
	}

	/**
	 * Undo the last update.
	 *
	 * @return bool
	 */
	public static function undo() {
		$b = get_option( 'amk_content_backup' );
		if ( ! is_array( $b ) || empty( $b['to'] ) ) {
			return false;
		}
		foreach ( (array) $b['posts'] as $id => $raw ) {
			update_post_meta( (int) $id, '_elementor_data', wp_slash( $raw ) );
		}
		update_option( self::OPTION, $b['from'], false );
		update_option( 'amk_content_undone', $b['to'], false );
		delete_option( 'amk_content_backup' );
		// Do not re-apply automatically straight away.
		update_option( self::LOG, array( 'undone' => $b['to'], 'time' => time() ), false );
		self::clear_css();
		return true;
	}

	/**
	 * Clear Elementor's generated CSS.
	 */
	public static function clear_css() {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}

	/**
	 * Admin action.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_amk_settings' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'amk-platform' ), '', 403 );
		}
		check_admin_referer( 'amk_content_update' );
		$op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$msg = '';
		if ( 'apply' === $op ) {
			$r = self::apply();
			/* translators: 1 changes 2 pages */
			$msg = sprintf( __( 'Content update applied: %1$d texts changed on %2$d pages.', 'amk-platform' ), $r['changed'], $r['pages'] );
		} elseif ( 'undo' === $op ) {
			$msg = self::undo() ? __( 'The last content update was undone.', 'amk-platform' ) : __( 'There is nothing to undo.', 'amk-platform' );
		}
		add_settings_error( 'amk', 'amk_content', $msg, 'updated' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=amk-troubleshooting&settings-updated=1' ) );
		exit;
	}

	/**
	 * Box on the Troubleshooting screen.
	 */
	public static function render_admin_box() {
		$pending = self::pending();
		$log     = get_option( self::LOG );
		$backup  = get_option( 'amk_content_backup' );
		echo '<h2>' . esc_html__( 'Content updates', 'amk-platform' ) . '</h2>';
		echo '<p>' . esc_html__( 'Plugin updates can bring improved default texts. They are only applied where a text is still exactly the original default — anything you edited stays as it is. A backup is kept so you can undo the last update.', 'amk-platform' ) . '</p>';
		/* translators: %s version */
		echo '<p>' . esc_html( sprintf( __( 'Content version on this site: %s', 'amk-platform' ), get_option( self::OPTION, '—' ) ) ) . '</p>';
		if ( is_array( $log ) && isset( $log['changed'] ) ) {
			/* translators: 1 changes 2 pages 3 date */
			echo '<p>' . esc_html( sprintf( __( 'Last update: %1$d texts on %2$d pages (%3$s).', 'amk-platform' ), $log['changed'], $log['pages'], wp_date( 'j M Y H:i', $log['time'] ) ) ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:8px">';
		wp_nonce_field( 'amk_content_update' );
		echo '<input type="hidden" name="action" value="amk_content_update">';
		echo '<button class="button button-primary" name="op" value="apply" ' . disabled( empty( $pending ), true, false ) . '>' . esc_html( $pending ? __( 'Apply content update now', 'amk-platform' ) : __( 'No content update waiting', 'amk-platform' ) ) . '</button>';
		echo '<button class="button" name="op" value="undo" ' . disabled( empty( $backup ), true, false ) . '>' . esc_html__( 'Undo last content update', 'amk-platform' ) . '</button>';
		echo '</form>';
	}
}
