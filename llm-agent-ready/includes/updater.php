<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updates from a public GitHub repository, through WordPress' own "Update URI" mechanism.
 * No token and no library. The update waits for a click; it never installs itself.
 */
class Updater {

	const ASSET = 'llm-agent-ready.zip';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'offer' ), 10, 3 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'manual_only' ), 99, 2 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
	}

	public static function manual_only( $auto, $item ) {
		return ( isset( $item->plugin ) && plugin_basename( FILE ) === $item->plugin ) ? false : $auto;
	}

	/** Latest release as array( version, package, notes, url, date ), or an empty array. */
	public static function latest( $fresh = false ) {
		$c = $fresh ? false : get_site_transient( 'ar_latest_release' );
		if ( is_array( $c ) ) {
			return $c;
		}
		$out = array();
		$r   = wp_remote_get(
			'https://api.github.com/repos/' . REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		$d   = ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
		if ( is_array( $d ) && preg_match( '/^v?(\d+\.\d+\.\d+)$/', (string) ( $d['tag_name'] ?? '' ), $m ) ) {
			foreach ( (array) ( $d['assets'] ?? array() ) as $a ) {
				$url = (string) ( $a['browser_download_url'] ?? '' );
				if ( self::ASSET === ( $a['name'] ?? '' ) && 0 === strpos( $url, 'https://github.com/' . REPO . '/releases/download/' ) ) {
					$out = array(
						'version' => $m[1],
						'package' => $url,
						'notes'   => (string) ( $d['body'] ?? '' ),
						'url'     => (string) ( $d['html_url'] ?? '' ),
						'date'    => (string) ( $d['published_at'] ?? '' ),
					);
				}
			}
		}
		set_site_transient( 'ar_latest_release', $out, $out ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $out;
	}

	public static function offer( $update, $data, $file ) {
		if ( plugin_basename( FILE ) !== $file ) {
			return $update;
		}
		// "Check again" on the Updates screen asks GitHub now instead of using the six-hour copy.
		$l = self::latest( isset( $_GET['force-check'] ) && is_admin() && current_user_can( 'update_plugins' ) );
		return $l ? array(
			'slug'         => 'llm-agent-ready',
			'version'      => $l['version'],
			'url'          => $l['url'],
			'package'      => $l['package'],
			'requires_php' => '7.4',
		) : $update;
	}

	public static function details( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || 'llm-agent-ready' !== ( $args->slug ?? '' ) ) {
			return $res;
		}
		$l = self::latest();
		return (object) array(
			'name'          => 'Agent Ready',
			'slug'          => 'llm-agent-ready',
			'version'       => $l['version'] ?? VERSION,
			'author'        => '<a href="https://www.lorca.co.il">Lorca Digital</a>',
			'homepage'      => 'https://www.lorca.co.il',
			'last_updated'  => $l['date'] ?? '',
			'download_link' => $l['package'] ?? '',
			'sections'      => array( 'changelog' => nl2br( esc_html( $l['notes'] ?? 'אין מידע על הגרסה.' ) ) ),
		);
	}
}
