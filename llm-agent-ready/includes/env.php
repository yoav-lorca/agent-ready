<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** What the site runs on, and which capabilities are really available. */
class Env {

	public static function woo() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	public static function seo() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'Yoast';
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return 'AIOSEO';
		}
		return defined( 'RANK_MATH_VERSION' ) ? 'Rank Math' : '';
	}

	public static function sitemap() {
		$set = Settings::get()['sitemap_path'];
		return $set ? $set : self::detected_sitemap();
	}

	public static function detected_sitemap() {
		switch ( self::seo() ) {
			case 'Yoast':
			case 'Rank Math':
				return '/sitemap_index.xml';
			case 'AIOSEO':
				return '/sitemap.xml';
		}
		return '/wp-sitemap.xml';
	}

	public static function rocket() {
		return defined( 'WP_ROCKET_VERSION' );
	}

	public static function cloudflare() {
		return ! empty( $_SERVER['HTTP_CF_RAY'] );
	}

	public static function cloudflare_plugin() {
		return in_array( 'cloudflare/cloudflare.php', (array) get_option( 'active_plugins', array() ), true );
	}

	/** woo | rest | '' (nothing to document). */
	public static function api_mode() {
		$mode = Settings::get()['api_mode'];
		if ( 'none' === $mode ) {
			return '';
		}
		if ( 'woo' === $mode || 'rest' === $mode ) {
			return ( 'woo' === $mode && ! self::woo() ) ? '' : $mode;
		}
		if ( self::woo() ) {
			return self::robots_blocks( '/wp-json/wc/store/v1/products' ) ? '' : 'woo';
		}
		return self::robots_blocks( '/wp-json/wp/v2/search' ) ? '' : 'rest';
	}

	/** Yoast's schema aggregation endpoint, when the site owner turned it on. Path or ''. */
	public static function schema_api() {
		if ( 'Yoast' !== self::seo() || ! class_exists( 'WPSEO_Options' ) || true !== \WPSEO_Options::get( 'enable_schema_aggregation_endpoint', false ) ) {
			return '';
		}
		$path = '/wp-json/yoast/v1/schema-aggregator/get-schema/' . ( self::woo() ? 'product' : 'page' );
		return self::robots_blocks( $path ) ? '' : $path;
	}

	/** A real robots.txt file makes WordPress' own output irrelevant. */
	public static function robots_file() {
		return is_file( ABSPATH . 'robots.txt' );
	}

	/** Minimal robots.txt check: Disallow prefixes in the "*" group. */
	public static function robots_blocks( $path ) {
		static $rules = null;
		if ( null === $rules ) {
			$file = ABSPATH . 'robots.txt';
			$txt  = is_readable( $file ) ? (string) file_get_contents( $file ) : (string) apply_filters( 'robots_txt', '', get_option( 'blog_public' ) );
			$rules    = array();
			$star     = false;
			$in_rules = true;
			foreach ( preg_split( '/\R/', $txt ) as $line ) {
				$line = trim( preg_replace( '/#.*/', '', $line ) );
				if ( ! preg_match( '/^([a-z\-]+)\s*:\s*(.*)$/i', $line, $m ) ) {
					continue;
				}
				$k = strtolower( $m[1] );
				if ( 'user-agent' === $k ) {
					$star     = ( $in_rules ? false : $star ) || '*' === $m[2];
					$in_rules = false;
				} else {
					$in_rules = true;
					if ( $star && 'disallow' === $k && '' !== $m[2] ) {
						$rules[] = $m[2];
					}
				}
			}
		}
		foreach ( $rules as $r ) {
			$rx = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $r, '#' ) ) . '#';
			if ( preg_match( $rx, $path ) ) {
				return true;
			}
		}
		return false;
	}

	/** Switch is on AND the data it needs exists. */
	public static function on( $cap ) {
		$s = Settings::get();
		if ( 'schema' === $cap ) {
			return $s['schema']['enabled'] && $s['schema']['id'] && $s['schema']['type'];
		}
		if ( 'llms' === $cap || ( 'llms_txt' === $cap && $s['llms']['enabled'] ) ) {
			// llms: the plugin builds the file. llms_txt: a file exists and may be linked to.
			return (bool) $s['llms']['enabled'];
		}
		if ( empty( $s['features'][ $cap ] ) ) {
			return false;
		}
		switch ( $cap ) {
			case 'agents_md':
				return '' !== $s['name'] && '' !== $s['tagline'];
			case 'skill':
				return '' !== $s['name'] && '' !== $s['skill_slug'] && '' !== $s['skill_desc'];
			case 'ai_catalog':
				return '' !== $s['name'] && count( $s['queries'] ) >= 2;
			case 'webmcp_info':
				return '' !== $s['name'];
			case 'api_docs':
			case 'webmcp_search':
				return '' !== self::api_mode();
		}
		return true;
	}

	/** Home page, an inner page and a product (if any): used by all checks. */
	public static function samples() {
		$urls  = array( home_url( '/' ) );
		$front = (int) get_option( 'page_on_front' );
		$skip  = array( $front, (int) get_option( 'page_for_posts' ) );
		foreach ( array( 'cart', 'checkout', 'myaccount', 'shop' ) as $p ) {
			$skip[] = (int) get_option( 'woocommerce_' . $p . '_page_id' );
		}
		foreach ( array_filter( array( 'page', 'post', self::woo() ? 'product' : '' ) ) as $type ) {
			$ids = get_posts(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'has_password' => false,
					'numberposts'  => 1,
					'exclude'      => array_filter( $skip ),
					'fields'       => 'ids',
				)
			);
			if ( $ids ) {
				$urls[] = get_permalink( $ids[0] );
			}
		}
		return $urls;
	}
}
