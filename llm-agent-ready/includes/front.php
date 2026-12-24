<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Everything a visitor or an agent can reach. */
class Front {

	const NO_STORE = array( 'Vary: Accept', 'X-Accel-Expires: 0', 'Cache-Control: no-store, private, max-age=0', 'Expires: Thu, 01 Jan 1970 00:00:00 GMT', 'CDN-Cache-Control: no-store', 'Cloudflare-CDN-Cache-Control: no-store', 'cf-edge-cache: no-cache' );

	private static $in_yoast = false;

	public static function init() {
		// Private preview: works in standby too, only with a token created by an administrator.
		add_action( 'parse_request', array( __CLASS__, 'preview' ), -10 );
		if ( ! is_live() ) {
			return;
		}
		add_action( 'parse_request', array( __CLASS__, 'route' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'negotiate' ), 0 );
		add_action( 'send_headers', array( __CLASS__, 'site_links' ) );
		add_action( 'wp', array( __CLASS__, 'page_link' ) );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 99 );
		add_filter( 'wpseo_schema_organization', array( __CLASS__, 'yoast_organization' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'schema' ), 30 );
		add_action( 'wp_footer', array( __CLASS__, 'webmcp' ), 99 );
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_excluded_inline_js_content' ) as $f ) {
			add_filter(
				$f,
				function ( $l ) {
					$l   = (array) $l;
					$l[] = 'ar-webmcp';
					return $l;
				}
			);
		}
		add_filter( 'rocket_htaccess_mod_rewrite', array( __CLASS__, 'rocket_rules' ) );
	}

	private static function send( $body, $type, $status, $headers ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		status_header( $status );
		header( 'Content-Type: ' . $type . '; charset=UTF-8' );
		header( 'Access-Control-Allow-Origin: *' );
		foreach ( $headers as $h ) {
			// Cache headers must stand alone: a second value could win. Link and Vary may repeat.
			header( $h, 1 === preg_match( '/^(Cache-Control|Expires|X-Accel-Expires|CDN-Cache-Control|Cloudflare-CDN-Cache-Control|cf-edge-cache):/i', $h ) );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- Markdown / JSON, never sent as text/html.
		exit;
	}

	/**
	 * Agent files: five minutes. Without an explicit Expires header, Apache's mod_expires may add
	 * 30 days, and a server cache such as Engintron would keep serving an old phone number.
	 */
	private static function short_cache() {
		$ttl = (int) apply_filters( 'agent_ready_file_ttl', 5 * MINUTE_IN_SECONDS );
		return array( 'X-Accel-Expires: ' . $ttl, 'Cache-Control: public, max-age=' . $ttl, 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + $ttl ) . ' GMT' );
	}

	/* ---------- Token (one hour) for previews and for the safety probe ---------- */

	public static function make_token() {
		$t = wp_generate_password( 40, false );
		set_transient( 'ar_probe_token', wp_hash( $t ), HOUR_IN_SECONDS );
		return $t;
	}

	public static function has_token() {
		$sent = isset( $_SERVER['HTTP_X_AGENT_READY_TOKEN'] ) ? (string) $_SERVER['HTTP_X_AGENT_READY_TOKEN'] : '';
		if ( '' === $sent ) {
			return false;
		}
		$want = get_transient( 'ar_probe_token' );
		return is_string( $want ) && hash_equals( $want, wp_hash( $sent ) );
	}

	public static function preview() {
		if ( ! isset( $_GET['ar_preview_path'] ) || ! self::has_token() ) {
			return;
		}
		$path = (string) wp_unslash( $_GET['ar_preview_path'] );
		if ( isset( $_GET['ar_assume_negotiation'] ) ) {
			// Comparison with an older version that has negotiation on: show the text as it will be after enabling it.
			add_filter(
				'agent_ready_settings',
				function ( $s ) {
					$s['features']['negotiation'] = true;
					return $s;
				}
			);
		}
		if ( '@schema' === $path ) {
			$r = array( Outputs::schema_script(), 'text/plain', array() );
		} elseif ( '@robots' === $path ) {
			$r = array( Legacy::robots_after(), 'text/plain', array() );
		} elseif ( '@webmcp' === $path ) {
			$r = array( Outputs::webmcp_script(), 'text/plain', array() );
		} else {
			$r = Outputs::resolve( $path );
		}
		$h = array_merge( self::NO_STORE, array( 'X-Agent-Ready-Preview: ' . ( $r ? 'ok' : 'none' ), 'X-Robots-Tag: noindex' ) );
		self::send( $r ? $r[0] : '', 'text/plain', $r ? 200 : 404, $h );
	}

	/* ---------- Routes ---------- */

	public static function route() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$r   = Outputs::resolve( rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) ) );
		if ( $r ) {
			self::send( $r[0], $r[1], 200, array_merge( $r[2], self::short_cache() ) );
		}
	}

	public static function wants_markdown() {
		$a  = isset( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( (string) $_SERVER['HTTP_ACCEPT'] ) : '';
		$md = strpos( $a, 'text/markdown' );
		if ( false === $md ) {
			return false;
		}
		$html = strpos( $a, 'text/html' );
		return false === $html || $md < $html;
	}

	/**
	 * Accept: text/markdown. A shared cache that ignores Vary can hand this response to
	 * visitors, so it stays off until the probe in Guard passed. The probe itself uses
	 * random URLs plus a token, and therefore cannot affect a real page.
	 */
	public static function negotiate() {
		if ( is_admin() || ! self::wants_markdown() || ( ! Env::on( 'negotiation' ) && ! self::has_token() ) ) {
			return;
		}
		$body   = null;
		$status = 200;
		if ( is_404() ) {
			$body   = Outputs::not_found();
			$status = 404;
		} elseif ( is_front_page() ) {
			$body = Markdown::home();
		} elseif ( is_singular() && Markdown::allowed( get_queried_object_id() ) ) {
			$body = Markdown::post( get_queried_object_id() );
		}
		if ( null !== $body ) {
			self::send( $body, 'text/markdown', $status, self::NO_STORE );
		}
	}

	/* ---------- Discovery ---------- */

	public static function site_links() {
		if ( is_admin() || ! Env::on( 'link_headers' ) || get_option( 'ar_htaccess_active' ) ) {
			return;
		}
		foreach ( headers_list() as $h ) {
			// The wp-config.php snippet of an older version already sent them.
			if ( 0 === stripos( $h, 'link:' ) && false !== strpos( $h, 'rel="describedby"' ) ) {
				return;
			}
		}
		header( 'Link: ' . Outputs::link_header(), false );
	}

	private static function page_id() {
		if ( ! Env::on( 'link_headers' ) || ! Env::on( 'md_urls' ) ) {
			return 0;
		}
		$id = is_front_page() ? (int) get_option( 'page_on_front' ) : ( is_singular() ? get_queried_object_id() : 0 );
		return Markdown::allowed( $id ) ? $id : 0;
	}

	public static function page_link() {
		$id = ( is_admin() || is_404() || headers_sent() ) ? 0 : self::page_id();
		if ( $id ) {
			$url = Markdown::url( $id );
			foreach ( headers_list() as $h ) {
				if ( 0 === stripos( $h, 'link:' ) && false !== strpos( $h, 'rel="alternate"; type="text/markdown"' ) ) {
					return;
				}
			}
			header( 'Link: <' . esc_url_raw( $url ) . '>; rel="alternate"; type="text/markdown"', false );
		}
	}

	public static function head() {
		$id = self::page_id();
		if ( $id ) {
			echo '<link rel="alternate" type="text/markdown" href="' . esc_url( Markdown::url( $id ) ) . '" />' . "\n";
		}
		if ( Env::on( 'ai_catalog' ) ) {
			echo '<link rel="ai-catalog" href="' . esc_url( home_url( '/.well-known/ai-catalog.json' ) ) . '" />' . "\n";
		}
	}

	/** Appends the site's own lines; an empty setting changes nothing. */
	public static function robots( $txt ) {
		$add = Settings::get()['robots_txt'];
		return '' === $add ? $txt : rtrim( $txt ) . "\n" . $add . "\n";
	}

	/** Yoast prints the entity itself, so the data goes into its node instead of a second block. */
	public static function yoast_organization( $data ) {
		if ( is_array( $data ) && Env::on( 'schema' ) ) {
			$node = Outputs::schema_node();
			if ( ( $data['@id'] ?? '' ) === $node['@id'] ) {
				self::$in_yoast = true;
				unset( $node['@context'] );
				return array_merge( $data, $node );
			}
		}
		return $data;
	}

	public static function schema() {
		if ( is_front_page() && ! self::$in_yoast ) {
			echo Outputs::schema_script(); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON with HEX_TAG.
		}
	}

	public static function webmcp() {
		echo Outputs::webmcp_script(); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON with HEX_TAG.
	}

	/** WP Rocket static files: let Markdown requests through to PHP. */
	public static function rocket_rules( $rules ) {
		if ( Env::on( 'negotiation' ) && false === strpos( $rules, 'HTTP_ACCEPT} !text/markdown' ) ) {
			$rules = preg_replace( '#(RewriteCond %\{REQUEST_METHOD\} GET)#', "$1\nRewriteCond %{HTTP_ACCEPT} !text/markdown [NC]", $rules, 1 );
		}
		return $rules;
	}
}
