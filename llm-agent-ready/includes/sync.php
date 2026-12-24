<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps things outside the database in line with the settings: fast static copies,
 * the optional .htaccess block and the page cache. Runs in wp-admin only, and only
 * when something really changed (settings, version, standby/live).
 */
class Sync {

	const MARKER = 'Agent Ready by Lorca';

	public static function init() {
		// Before priority 10, so an older version that was re-activated finds a clean state.
		add_action( 'admin_init', array( __CLASS__, 'maybe' ), 1 );
	}

	private static function signature() {
		return is_live() ? md5( VERSION . '|' . wp_json_encode( Settings::raw() ) . '|' . Env::api_mode() . Env::schema_api() . '|' . Env::sitemap() . '|' . home_url() ) : 'standby';
	}

	public static function maybe() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$now = self::signature();
		$was = get_option( 'ar_sync_signature', 'standby' );
		// A file that was in our way and is gone now: write our copy.
		$freed = is_live() && array_filter(
			(array) get_option( 'ar_static_foreign', array() ),
			function ( $rel ) {
				return ! file_exists( ABSPATH . $rel );
			}
		);
		if ( $now === $was && ! $freed ) {
			return;
		}
		update_option( 'ar_sync_signature', $now, true );
		self::static_files();
		self::htaccess();
		self::fast_404();
		Guard::schedule();
		self::purge();
	}

	public static function cleanup() {
		self::remove_fast_404();
		self::remove_static();
		self::remove_htaccess();
		wp_clear_scheduled_hook( Guard::HOOK );
		delete_option( 'ar_sync_signature' );
		self::purge();
	}

	public static function purge() {
		if ( Env::rocket() ) {
			if ( function_exists( 'flush_rocket_htaccess' ) ) {
				flush_rocket_htaccess();
			}
			if ( function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
			}
		}
	}

	/* ---------- Static copies of the small discovery files ---------- */

	private static function at_root() {
		return ! is_multisite() && '' === trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) && untrailingslashit( home_url() ) === untrailingslashit( site_url() );
	}

	private static function wanted() {
		if ( ! is_live() || ! self::at_root() || ! Env::on( 'static_files' ) ) {
			return array();
		}
		$f = array();
		if ( Env::on( 'skill' ) ) {
			$f['.well-known/agent-skills/index.json'] = Outputs::skills_index();
			$f['.well-known/skills/index.json']       = $f['.well-known/agent-skills/index.json'];
		}
		if ( Env::on( 'ai_catalog' ) ) {
			$f['.well-known/ai-catalog.json'] = Outputs::ai_catalog();
			$f['.well-known/ard.json']        = $f['.well-known/ai-catalog.json'];
		}
		return $f;
	}

	/** Files we did not write are never overwritten or deleted. */
	private static function static_files() {
		$mine    = (array) get_option( 'ar_static_files', array() );
		$want    = self::wanted();
		$foreign = array();
		self::remove_static( array_keys( $want ) );
		$left = array_intersect_key( $mine, $want );
		foreach ( $want as $rel => $body ) {
			$file = ABSPATH . $rel;
			if ( file_exists( $file ) && md5_file( $file ) !== ( $left[ $rel ] ?? '' ) ) {
				$foreign[] = $rel;
				unset( $left[ $rel ] );
				continue;
			}
			if ( wp_mkdir_p( dirname( $file ) ) && false !== @file_put_contents( $file, $body, LOCK_EX ) ) {
				$left[ $rel ] = md5( $body );
			}
		}
		update_option( 'ar_static_files', $left, false );
		update_option( 'ar_static_foreign', $foreign, false );
	}

	private static function remove_static( $keep = array() ) {
		$mine = (array) get_option( 'ar_static_files', array() );
		foreach ( $mine as $rel => $md5 ) {
			$file = ABSPATH . $rel;
			if ( in_array( $rel, $keep, true ) ) {
				continue;
			}
			if ( is_file( $file ) && md5_file( $file ) === $md5 ) {
				wp_delete_file( $file );
				foreach ( array( dirname( $file ), dirname( $file, 2 ) ) as $dir ) {
					// rmdir() only succeeds on empty folders.
					if ( 0 === strpos( $dir, ABSPATH . '.well-known' ) ) {
						@rmdir( $dir );
					}
				}
			}
			unset( $mine[ $rel ] );
		}
		update_option( 'ar_static_files', $mine, false );
	}

	/* ---------- Quick "not found" inside /.well-known/ (optional, self-verifying) ---------- */

	const FAST = 'Agent Ready';

	/** Addresses that agents and scanners ask for, and that most sites do not have. */
	const PROBED = array( 'oauth-authorization-server', 'oauth-protected-resource', 'openid-configuration', 'mcp', 'mcp.json', 'mcp/server-card.json', 'mcp/server-cards.json', 'agent.json', 'agent-card.json', 'ai-plugin.json', 'poppy.json', 'acp.json', 'ucp', 'http-message-signatures-directory' );

	/** Asks for all paths at once. Returns path => array( status, body ). */
	private static function ask( $paths ) {
		$req = array();
		foreach ( $paths as $p ) {
			$req[ $p ] = array( 'url' => add_query_arg( 'ar_check', wp_rand(), home_url( $p ) ) );
		}
		$out = array();
		try {
			$res = \WpOrg\Requests\Requests::request_multiple(
				$req,
				array(
					'timeout'          => 30,
					'follow_redirects' => false,
					'verify'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
				)
			);
			foreach ( $res as $p => $r ) {
				$out[ $p ] = $r instanceof \WpOrg\Requests\Response ? array( (int) $r->status_code, (string) $r->body ) : array( 0, '' );
			}
		} catch ( \Throwable $e ) {
			$out = array();
		}
		return $out;
	}

	/**
	 * Without this, WordPress loads fully for every address that does not exist, and a scan
	 * can keep a small server busy for seconds. Only the listed addresses are answered, and
	 * only those that nothing on this site serves at the moment.
	 */
	private static function fast_404() {
		if ( ! is_live() || ! self::at_root() || ! Settings::raw()['features']['fast_404'] ) {
			self::remove_fast_404();
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		self::remove_fast_404( true );
		$dir  = ABSPATH . '.well-known';
		$file = $dir . '/.htaccess';
		$free = array();
		foreach ( self::ask( preg_filter( '/^/', '/.well-known/', self::PROBED ) ) as $p => $r ) {
			if ( 404 === $r[0] ) {
				$free[] = preg_quote( substr( $p, strlen( '/.well-known/' ) ) );
			}
		}
		$fail = '';
		if ( ! $free ) {
			$fail = 'השרת לא הצליח לבדוק את הכתובות של עצמו, ולכן לא בוצע שינוי.';
		} elseif ( ! wp_mkdir_p( $dir ) || ! wp_is_writable( is_file( $file ) ? $file : $dir ) ) {
			$fail = 'אין הרשאת כתיבה לתיקיית well-known.';
		} else {
			$lines = array(
				'ErrorDocument 404 "Not Found"',
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'RewriteCond %{REQUEST_FILENAME} !-f',
				'RewriteRule ^(' . implode( '|', $free ) . ')$ - [R=404,L]',
				'RewriteCond %{REQUEST_FILENAME} !-f',
				'RewriteCond %{REQUEST_FILENAME} !-d',
				'RewriteRule . /index.php [L]',
				'</IfModule>',
			);
			if ( ! insert_with_markers( $file, self::FAST, $lines ) ) {
				$fail = 'הכתיבה לתיקיית well-known נכשלה.';
			} else {
				$quick = '/.well-known/' . stripslashes( $free[0] );
				$mine  = array_values( array_filter( array( Env::on( 'api_docs' ) ? '/.well-known/api-catalog' : '', Env::on( 'skill' ) ? Outputs::skill_path() : '', Env::on( 'ai_catalog' ) ? '/.well-known/ai-catalog.json' : '' ) ) );
				$r     = self::ask( array_merge( array( '/', $quick ), $mine ) );
				$ok    = 200 === ( $r['/'][0] ?? 0 ) && 404 === ( $r[ $quick ][0] ?? 0 ) && strlen( $r[ $quick ][1] ) < 2000;
				foreach ( $mine as $p ) {
					$ok = $ok && 200 === ( $r[ $p ][0] ?? 0 );
				}
				if ( ! $ok ) {
					$fail = 'השרת לא פעל כמצופה עם ההוראות החדשות. השינוי בוטל והאתר חזר למצב הקודם.';
				}
			}
		}
		if ( $fail ) {
			self::remove_fast_404( true );
			update_option( 'ar_fast_404_note', $fail, false );
		} else {
			update_option( 'ar_fast_404_on', 1, false );
		}
	}

	/** A block that was uploaded by hand stays, unless the option is being turned on ($any). */
	private static function remove_fast_404( $any = false ) {
		delete_option( 'ar_fast_404_note' );
		if ( ! $any && ! get_option( 'ar_fast_404_on' ) ) {
			return;
		}
		delete_option( 'ar_fast_404_on' );
		$file = ABSPATH . '.well-known/.htaccess';
		$txt  = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
		if ( false === strpos( $txt, '# BEGIN ' . self::FAST ) || ! wp_is_writable( $file ) ) {
			return;
		}
		$new = preg_replace( '/\s*# BEGIN ' . self::FAST . '\R.*?# END ' . self::FAST . '\s*/s', "\n", $txt );
		if ( is_string( $new ) && '' === trim( $new ) ) {
			wp_delete_file( $file );
			@rmdir( dirname( $file ) ); // Only succeeds on an empty folder.
		} elseif ( is_string( $new ) ) {
			file_put_contents( $file, ltrim( $new ), LOCK_EX );
		}
	}

	/* ---------- Link headers through .htaccess (optional, self-verifying) ---------- */

	public static function has_wpconfig_snippet() {
		foreach ( array( ABSPATH . 'wp-config.php', dirname( ABSPATH ) . '/wp-config.php' ) as $f ) {
			if ( @is_readable( $f ) ) {
				return false !== strpos( (string) file_get_contents( $f ), 'rel="describedby"' );
			}
		}
		return false;
	}

	private static function home_status() {
		$r = wp_remote_get(
			add_query_arg( 'ar_check', wp_rand(), home_url( '/' ) ),
			array(
				'timeout'     => 20,
				'redirection' => 3,
			)
		);
		return is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
	}

	private static function htaccess() {
		$want = is_live() && Settings::raw()['features']['htaccess_link'] && Env::on( 'link_headers' );
		if ( ! $want ) {
			self::remove_htaccess();
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$file = get_home_path() . '.htaccess';
		$fail = '';
		if ( self::has_wpconfig_snippet() ) {
			$fail = 'הכותרות כבר נשלחות מקטע קיים ב-wp-config.php, ולכן לא נוספו שוב.';
		} elseif ( ! is_file( $file ) || ! wp_is_writable( $file ) ) {
			$fail = 'קובץ htaccess לא נמצא או שאין הרשאת כתיבה אליו.';
		} elseif ( 200 !== self::home_status() ) {
			$fail = 'השרת לא הצליח לבדוק את דף הבית של עצמו, ולכן לא בוצע שינוי.';
		}
		if ( ! $fail ) {
			$lines = array(
				'<IfModule mod_headers.c>',
				'<FilesMatch "\.(php|html|html_gzip)$">',
				'Header add Link "' . str_replace( '"', '\"', Outputs::link_header() ) . '"',
				'</FilesMatch>',
				'</IfModule>',
			);
			if ( ! insert_with_markers( $file, self::MARKER, $lines ) ) {
				$fail = 'הכתיבה לקובץ htaccess נכשלה.';
			} else {
				update_option( 'ar_htaccess_active', 1, true );
				$r    = wp_remote_get( add_query_arg( 'ar_check', wp_rand(), home_url( '/' ) ), array( 'timeout' => 20 ) );
				$link = is_wp_error( $r ) ? '' : implode( ', ', (array) wp_remote_retrieve_header( $r, 'link' ) );
				if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || false === strpos( $link, 'rel="sitemap"' ) ) {
					$fail = 'השרת לא קיבל את ההוראות ב-htaccess. השינוי בוטל והאתר חזר למצב הקודם.';
				}
			}
		}
		if ( $fail ) {
			self::remove_htaccess();
			update_option( 'ar_htaccess_note', $fail, false );
		} else {
			delete_option( 'ar_htaccess_note' );
		}
	}

	private static function remove_htaccess() {
		delete_option( 'ar_htaccess_active' );
		delete_option( 'ar_htaccess_note' );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$file = get_home_path() . '.htaccess';
		$txt  = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
		$rx   = '/\n*# BEGIN ' . preg_quote( self::MARKER, '/' ) . '\R.*?# END ' . preg_quote( self::MARKER, '/' ) . '(\R|$)/s';
		if ( false !== strpos( $txt, '# BEGIN ' . self::MARKER ) && wp_is_writable( $file ) ) {
			$new = preg_replace( $rx, "\n", $txt );
			if ( is_string( $new ) ) {
				file_put_contents( $file, $new, LOCK_EX );
			}
		}
	}
}
