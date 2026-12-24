<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Older Agent Ready versions (ar_*, dmar_*): detect, back up and copy their data as is. */
class Legacy {

	private static $file = null;

	/** Path of the older plugin file that is running now, or ''. */
	public static function active() {
		if ( null !== self::$file || ! did_action( 'plugins_loaded' ) ) {
			return (string) self::$file;
		}
		self::$file = '';
		$fn         = '';
		foreach ( array( 'ar_config', 'dmar_config' ) as $f ) {
			if ( function_exists( $f ) ) {
				$fn = $f;
				break;
			}
		}
		if ( ! $fn ) {
			foreach ( get_defined_functions()['user'] as $f ) {
				if ( 0 === strncmp( $f, 'dmar_', 5 ) ) {
					$fn = $f;
					break;
				}
			}
		}
		if ( $fn ) {
			self::$file = (string) ( new \ReflectionFunction( $fn ) )->getFileName();
		}
		return self::$file;
	}

	public static function version() {
		$src = self::source();
		return preg_match( '/^[\s*]*Version:\s*(\S+)/mi', $src, $m ) ? $m[1] : '';
	}

	public static function source() {
		$f = self::active();
		return $f && is_readable( $f ) ? (string) file_get_contents( $f ) : '';
	}

	/** Callbacks that the older plugin attached to a hook: priority => list. */
	private static function callbacks( $hook ) {
		global $wp_filter;
		$out = array();
		foreach ( isset( $wp_filter[ $hook ] ) ? $wp_filter[ $hook ]->callbacks : array() as $list ) {
			foreach ( $list as $c ) {
				$f = $c['function'];
				if ( ( $f instanceof \Closure || ( is_string( $f ) && function_exists( $f ) ) ) && self::active() && ( new \ReflectionFunction( $f ) )->getFileName() === self::active() ) {
					$out[] = $f;
				}
			}
		}
		return $out;
	}

	private static function robots_base() {
		$public = get_option( 'blog_public' );
		$txt    = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
		return array( $txt, $public );
	}

	/** The lines that the older version adds to WordPress' generated robots.txt. */
	private static function robots_lines( &$notes ) {
		list( $txt, $public ) = self::robots_base();
		$new = $txt;
		foreach ( self::callbacks( 'robots_txt' ) as $f ) {
			$new = (string) $f( $new, $public );
		}
		if ( $new === $txt ) {
			return '';
		}
		if ( 0 === strpos( $new, rtrim( $txt ) ) ) {
			return trim( substr( $new, strlen( rtrim( $txt ) ) ) );
		}
		// Lines placed inside the "*" group: the same rules in a group of their own mean the same.
		$old = explode( "\n", trim( $txt ) );
		$add = array();
		foreach ( explode( "\n", trim( $new ) ) as $l ) {
			if ( $old && $old[0] === $l ) {
				array_shift( $old );
			} elseif ( '' !== trim( $l ) ) {
				$add[] = trim( $l );
			}
		}
		if ( ! $old && $add ) {
			return "User-agent: *\n" . implode( "\n", $add );
		}
		$notes[] = 'הגרסה הישנה משנה את robots.txt באופן שאי אפשר להעתיק אוטומטית. צריך להעתיק ידנית את ההנחיות לשדה "תוספת ל-robots.txt".';
		return '';
	}

	/** Private preview: robots.txt as it will be without the older plugin. */
	public static function robots_after() {
		if ( Env::robots_file() ) {
			return (string) file_get_contents( ABSPATH . 'robots.txt' );
		}
		foreach ( self::callbacks( 'robots_txt' ) as $f ) {
			foreach ( array( 0, 1, 5, 10, 11, 20, 50, 99, 100, 999, PHP_INT_MAX ) as $p ) {
				remove_filter( 'robots_txt', $f, $p );
			}
		}
		if ( ! is_live() ) {
			add_filter( 'robots_txt', array( Front::class, 'robots' ), 99 );
		}
		ob_start();
		do_robots();
		return (string) ob_get_clean();
	}

	/** Entity fields as the older version really published them through Yoast. */
	private static function yoast_fields() {
		$list = self::callbacks( 'wpseo_schema_organization' );
		if ( ! $list ) {
			return null;
		}
		$base = array(
			'@type' => 'Organization',
			'@id'   => home_url( '/#organization' ),
			'url'   => home_url( '/' ),
		);
		$now  = $base;
		try {
			foreach ( $list as $f ) {
				$now = $f( $now );
			}
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_array( $now ) ? array_diff_key( $now, array( '@id' => 1, 'url' => 1 ) ) : null;
	}

	/**
	 * Copies the old values word for word. Returns array( settings, notes ) or a WP_Error.
	 * Nothing is saved here: the administrator sees every value first.
	 */
	public static function import() {
		$c = null;
		foreach ( array( 'ar_config', 'dmar_config' ) as $f ) {
			if ( function_exists( $f ) ) {
				$c = $f();
				break;
			}
		}
		if ( ! is_array( $c ) ) {
			return new \WP_Error( 'legacy', 'הנתונים של הגרסה הישנה כתובים בפיזור בתוך הקוד, ולא ניתן להעתיק אותם אוטומטית. הורד גיבוי של הקובץ והכן ממנו קובץ JSON.' );
		}
		$src   = self::source();
		$notes = array();
		$in    = array();
		foreach ( array( 'name', 'tagline', 'languages', 'not_for', 'action_hint', 'limits', 'skill_slug', 'skill_desc', 'queries' ) as $k ) {
			if ( isset( $c[ $k ] ) ) {
				$in[ $k ] = $c[ $k ];
			}
		}
		foreach ( (array) ( $c['contact'] ?? array() ) as $k => $v ) {
			$in['contact'][] = array(
				'label' => (string) $k,
				'value' => $v,
			);
		}
		foreach ( (array) ( $c['use_cases'] ?? array() ) as $k => $v ) {
			$in['use_cases'][] = array(
				'label' => (string) $k,
				'url'   => $v,
			);
		}
		$known = array( 'name', 'tagline', 'languages', 'not_for', 'action_hint', 'limits', 'skill_slug', 'skill_desc', 'queries', 'contact', 'use_cases', 'schema' );
		$more  = array_diff( array_keys( $c ), $known );
		if ( $more ) {
			$notes[] = 'שדות שלא הועתקו כי אין להם מקום בגרסה האחידה: ' . implode( ', ', $more );
		}

		// Tool names and descriptions were written inside the old script.
		$at = strpos( $src, 'registerTool' );
		if ( $at && preg_match_all( "/name:\s*'([a-z0-9_]+)',\s*description:\s*'((?:[^'\\\\]|\\\\.)*)'/", substr( $src, $at ), $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $t ) {
				$k = 0 === strpos( $t[1], 'search' ) ? 'search' : ( 0 === strpos( $t[1], 'get' ) ? 'info' : '' );
				if ( $k && empty( $in['webmcp'][ $k . '_name' ] ) ) {
					$in['webmcp'][ $k . '_name' ] = $t[1];
					$in['webmcp'][ $k . '_desc' ] = stripslashes( $t[2] );
				} else {
					$notes[] = 'כלי WebMCP נוסף שלא הועתק: ' . $t[1];
				}
			}
		}
		if ( preg_match( '#\]\((/[a-z0-9_\-]*sitemap[a-z0-9_\-]*\.xml)\)#i', $src, $m ) && $m[1] !== Env::detected_sitemap() ) {
			$in['sitemap_path'] = $m[1];
		}
		$old_api = false !== strpos( $src, 'wc/store/v1' ) ? 'woo' : 'rest';
		if ( ( Env::woo() ? 'woo' : 'rest' ) !== $old_api ) {
			$in['api_mode'] = $old_api;
		}

		$fields = self::yoast_fields();
		$fields = $fields ? $fields : ( $c['schema'] ?? null );
		if ( is_array( $fields ) && $fields ) {
			$in['schema'] = self::schema( $fields, $src, $notes );
		}
		$in['robots_txt'] = self::robots_lines( $notes );
		if ( '' !== $in['robots_txt'] && Env::robots_file() ) {
			$notes[] = 'קיים בשרת קובץ robots.txt פיזי, והוא זה שמוגש. התוספת נשמרת בהגדרות, אבל תשפיע רק אם הקובץ יימחק.';
		}
		$out = Settings::clean( $in );
		if ( function_exists( 'ar_llms_txt' ) && ( new \ReflectionFunction( 'ar_llms_txt' ) )->getFileName() === self::active() ) {
			// This version builds llms.txt by itself: keep the same sections and entries.
			$out['llms']['enabled']   = true;
			$out['llms']['only_lang'] = function_exists( 'ar_llms_is_hebrew' );
			try {
				$out['llms'] = Settings::clean_llms( Llms::from_text( (string) ar_llms_txt(), $out['llms'] ) );
			} catch ( \Throwable $e ) {
				$notes[] = 'לא ניתן היה לקרוא את llms.txt של הגרסה הישנה, ולכן רשימת העמודים היא ברירת המחדל. צריך לעבור עליה.';
			}
			$notes[]                  = 'הגרסה הישנה בונה את llms.txt בעצמה, ולכן הניהול שלו עובר לתוסף עם אותם עמודים. אפשר לערוך אותו בלשונית "קובץ llms.txt".';
		}
		return array( $out, $notes );
	}

	private static function schema( $s, $src, &$notes ) {
		$out = array( 'enabled' => true );
		$at  = strpos( $src, "'@id'" );
		if ( $at ) {
			$near = substr( $src, $at, 800 );
			foreach ( array( 'id' => '@id', 'name' => 'name', 'image' => 'image' ) as $k => $key ) {
				if ( preg_match( "/'" . $key . "'\s*=>\s*'((?:[^'\\\\]|\\\\.)*)'/", $near, $m ) ) {
					$out[ $k ] = stripslashes( $m[1] );
				}
			}
		}
		foreach ( array( '@id' => 'id', 'name' => 'name', 'image' => 'image', 'description' => 'description', 'telephone' => 'telephone', 'hasMap' => 'has_map' ) as $a => $b ) {
			if ( isset( $s[ $a ] ) && is_string( $s[ $a ] ) ) {
				$out[ $b ] = $s[ $a ];
				unset( $s[ $a ] );
			}
		}
		if ( empty( $out['id'] ) && 'Yoast' === Env::seo() ) {
			$out['id'] = home_url( '/#organization' );
			$notes[]   = 'המזהה למיזוג נקבע לפי המבנה של Yoast. צריך לוודא שהוא זהה למזהה שמופיע בקוד של דף הבית.';
		}
		if ( isset( $s['@type'] ) ) {
			$out['type'] = (array) $s['@type'];
			unset( $s['@type'] );
		} else {
			$out['type'] = array( 'Organization' );
		}
		$a = $s['address'] ?? null;
		if ( is_array( $a ) && ! array_diff( array_keys( $a ), array( '@type', 'streetAddress', 'addressLocality', 'postalCode', 'addressCountry' ) ) ) {
			$out['address'] = array(
				'street'  => $a['streetAddress'] ?? '',
				'city'    => $a['addressLocality'] ?? '',
				'postal'  => $a['postalCode'] ?? '',
				'country' => $a['addressCountry'] ?? '',
			);
			unset( $s['address'] );
		}
		if ( isset( $s['geo']['latitude'], $s['geo']['longitude'] ) ) {
			$out['geo'] = array(
				'lat' => (string) $s['geo']['latitude'],
				'lng' => (string) $s['geo']['longitude'],
			);
			unset( $s['geo'] );
		}
		$hours = $s['openingHoursSpecification'] ?? array();
		$hours = isset( $hours['opens'] ) ? array( $hours ) : $hours;
		$plain = true;
		foreach ( $hours as $h ) {
			$days  = (array) ( $h['dayOfWeek'] ?? array() );
			$plain = $plain && isset( $h['opens'], $h['closes'] ) && $days && ! array_diff( $days, array_keys( Settings::DAYS ) ) && ! array_diff( array_keys( $h ), array( '@type', 'dayOfWeek', 'opens', 'closes' ) );
		}
		if ( $hours && $plain ) {
			foreach ( $hours as $h ) {
				$out['hours'][] = array(
					'days'   => (array) $h['dayOfWeek'],
					'opens'  => $h['opens'],
					'closes' => $h['closes'],
				);
			}
			unset( $s['openingHoursSpecification'] );
		}
		if ( isset( $s['sameAs'] ) ) {
			$out['same_as'] = (array) $s['sameAs'];
			unset( $s['sameAs'] );
		}
		$out['extra'] = $s;
		return $out;
	}
}
