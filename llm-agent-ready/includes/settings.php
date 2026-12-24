<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Site data: storage, cleaning, validation, history, export and import. */
class Settings {

	const KEY     = 'ar_settings';
	const HISTORY = 'ar_settings_history';
	const SCHEMA  = 1;
	const KEEP    = 10;

	const DAYS = array(
		'Sunday'    => 'ראשון',
		'Monday'    => 'שני',
		'Tuesday'   => 'שלישי',
		'Wednesday' => 'רביעי',
		'Thursday'  => 'חמישי',
		'Friday'    => 'שישי',
		'Saturday'  => 'שבת',
	);

	private static $cache = null;

	/** Texts are empty on purpose: the plugin never invents wording for a client. */
	public static function defaults() {
		return array(
			'schema_version' => self::SCHEMA,
			'name'           => '',
			'tagline'        => '',
			'languages'      => '',
			'contact'        => array(),
			'use_cases'      => array(),
			'not_for'        => '',
			'action_hint'    => '',
			'limits'         => '',
			'skill_slug'     => '',
			'skill_desc'     => '',
			'queries'        => array(),
			'webmcp'         => array(
				'info_name'   => '',
				'info_desc'   => '',
				'search_name' => '',
				'search_desc' => '',
			),
			'schema'         => array(
				'enabled'     => false,
				'id'          => '',
				'type'        => array(),
				'name'        => '',
				'description' => '',
				'image'       => '',
				'telephone'   => '',
				'address'     => array(
					'street'  => '',
					'city'    => '',
					'postal'  => '',
					'country' => '',
				),
				'geo'         => array(
					'lat' => '',
					'lng' => '',
				),
				'has_map'     => '',
				'hours'       => array(),
				'same_as'     => array(),
				'extra'       => array(),
			),
			// Empty texts follow the SEO plugin. sections and items hold only what was edited.
			'llms'           => array(
				'enabled'   => false,
				'title'     => '',
				'summary'   => '',
				'notes'     => '',
				'only_lang' => false,
				'sections'  => array(),
				'items'     => array(),
			),
			'features'       => array(
				'md_urls'       => true,
				'agents_md'     => true,
				'skill'         => true,
				'ai_catalog'    => true,
				'api_docs'      => true,
				'link_headers'  => true,
				'webmcp_info'   => true,
				'webmcp_search' => true,
				'llms_txt'      => true,
				'static_files'  => true,
				'htaccess_link' => false,
				'fast_404'      => false,
				'negotiation'   => false,
			),
			'api_mode'       => 'auto',
			'sitemap_path'   => '',
			'robots_txt'     => '',
			'alert_email'    => '',
			'delete_data'    => false,
		);
	}

	public static function labels() {
		return array(
			'name'                  => 'שם',
			'tagline'               => 'תיאור קצר',
			'languages'             => 'שפות',
			'contact'               => 'פרטי קשר',
			'use_cases'             => 'מתי להשתמש באתר',
			'not_for'               => 'לא מתאים ל',
			'action_hint'           => 'איך לעזור לגולש',
			'limits'                => 'מגבלות',
			'skill_slug'            => 'מזהה ה-Skill',
			'skill_desc'            => 'תיאור ה-Skill',
			'queries'               => 'שאילתות לדוגמה',
			'webmcp.info_name'      => 'שם כלי הפרטים (WebMCP)',
			'webmcp.info_desc'      => 'תיאור כלי הפרטים (WebMCP)',
			'webmcp.search_name'    => 'שם כלי החיפוש (WebMCP)',
			'webmcp.search_desc'    => 'תיאור כלי החיפוש (WebMCP)',
			'schema.enabled'        => 'נתונים מובנים פעילים',
			'schema.id'             => 'מזהה למיזוג (@id)',
			'schema.type'           => 'סוג הישות (@type)',
			'schema.name'           => 'שם הישות',
			'schema.description'    => 'תיאור הישות',
			'schema.image'          => 'תמונה או לוגו',
			'schema.telephone'      => 'טלפון',
			'schema.address'        => 'כתובת',
			'schema.geo'            => 'קואורדינטות',
			'schema.has_map'        => 'קישור למפה',
			'schema.hours'          => 'שעות פתיחה',
			'schema.same_as'        => 'קישורי sameAs',
			'schema.extra'          => 'שדות נוספים (JSON)',
			'llms.enabled'          => 'ניהול llms.txt בתוסף',
			'llms.title'            => 'כותרת הקובץ llms.txt',
			'llms.summary'          => 'תקציר בקובץ llms.txt',
			'llms.notes'            => 'טקסט נוסף בקובץ llms.txt',
			'llms.only_lang'        => 'רק השפה הראשית ב-llms.txt',
			'llms.sections'         => 'אזורים ב-llms.txt',
			'llms.items'            => 'עמודים שנערכו ב-llms.txt',
			'features.md_urls'      => 'דפי .md לכל עמוד',
			'features.agents_md'    => 'מדריך agents.md',
			'features.skill'        => 'קובץ Agent Skill',
			'features.ai_catalog'   => 'קטלוג AI',
			'features.api_docs'     => 'קטלוג API ותיעוד',
			'features.link_headers' => 'כותרות Link',
			'features.webmcp_info'  => 'כלי WebMCP: פרטי האתר',
			'features.webmcp_search' => 'כלי WebMCP: חיפוש',
			'features.llms_txt'     => 'הפניה ל-llms.txt',
			'features.static_files' => 'עותקים סטטיים מהירים',
			'features.htaccess_link' => 'כותרות Link דרך htaccess',
			'features.fast_404'     => 'תשובה מהירה לכתובות חסרות',
			'features.negotiation'  => 'הגשת Markdown לפי Accept',
			'api_mode'              => 'סוג ה-API המתועד',
			'sitemap_path'          => 'נתיב מפת האתר',
			'robots_txt'            => 'תוספת ל-robots.txt',
			'alert_email'           => 'מייל להתראות',
			'delete_data'           => 'מחיקת הנתונים בהסרת התוסף',
		);
	}

	public static function exists() {
		return is_array( get_option( self::KEY, null ) );
	}

	public static function get() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::KEY, array() );
			self::$cache = self::merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return apply_filters( 'agent_ready_settings', self::$cache );
	}

	/** Unfiltered stored values, for the admin screen and exports. */
	public static function raw() {
		self::get();
		return self::$cache;
	}

	private static function merge( $defaults, $values ) {
		foreach ( $defaults as $k => $v ) {
			if ( ! array_key_exists( $k, $values ) ) {
				continue;
			}
			$is_map         = is_array( $v ) && $v && array_keys( $v ) !== range( 0, count( $v ) - 1 );
			$defaults[ $k ] = ( $is_map && is_array( $values[ $k ] ) ) ? self::merge( $v, $values[ $k ] ) : $values[ $k ];
		}
		return $defaults;
	}

	public static function path( $data, $path ) {
		foreach ( explode( '.', $path ) as $p ) {
			if ( ! is_array( $data ) || ! array_key_exists( $p, $data ) ) {
				return null;
			}
			$data = $data[ $p ];
		}
		return $data;
	}

	/* ---------- Cleaning. sanitize_text_field() is avoided: it deletes %d7-style octets from Hebrew URLs. ---------- */

	public static function text( $v, $multiline = false ) {
		$v = is_scalar( $v ) ? wp_check_invalid_utf8( (string) $v ) : '';
		$v = str_replace( array( "\r\n", "\r" ), "\n", $v );
		$v = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v );
		$v = preg_replace( '#</?(script|style|iframe)[^>]*>#i', '', $v );
		if ( ! $multiline ) {
			$v = preg_replace( '/\s*\n\s*/', ' ', $v );
		}
		return trim( $v );
	}

	private static function url( $v ) {
		return esc_url_raw( self::text( $v ), array( 'http', 'https' ) );
	}

	private static function rows( $v, $a, $b, $b_is_url = false ) {
		$out = array();
		foreach ( is_array( $v ) ? $v : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$x = self::text( $row[ $a ] ?? '' );
			$y = $b_is_url ? self::url( $row[ $b ] ?? '' ) : self::text( $row[ $b ] ?? '' );
			if ( '' !== $x || '' !== $y ) {
				$out[] = array(
					$a => $x,
					$b => $y,
				);
			}
		}
		return $out;
	}

	private static function lines( $v ) {
		$v = is_array( $v ) ? $v : explode( "\n", (string) $v );
		return array_values( array_filter( array_map( array( __CLASS__, 'text' ), $v ), 'strlen' ) );
	}

	/** Turns form input or imported JSON into the exact stored structure. */
	public static function clean( $in ) {
		$in  = self::merge( self::defaults(), is_array( $in ) ? $in : array() );
		$out = self::defaults();
		foreach ( array( 'name', 'languages', 'not_for', 'skill_desc' ) as $k ) {
			$out[ $k ] = self::text( $in[ $k ] );
		}
		foreach ( array( 'tagline', 'action_hint', 'limits' ) as $k ) {
			$out[ $k ] = self::text( $in[ $k ], true );
		}
		$out['skill_slug'] = strtolower( self::text( $in['skill_slug'] ) );
		$out['contact']    = self::rows( $in['contact'], 'label', 'value' );
		$out['use_cases']  = self::rows( $in['use_cases'], 'label', 'url', true );
		$out['queries']    = self::lines( $in['queries'] );
		foreach ( $out['webmcp'] as $k => $_ ) {
			$out['webmcp'][ $k ] = self::text( $in['webmcp'][ $k ] );
		}

		$s = $in['schema'];
		$o = &$out['schema'];
		$o['enabled'] = self::bool( $s['enabled'] );
		$o['type']    = self::lines( is_array( $s['type'] ) ? $s['type'] : str_replace( ',', "\n", (string) $s['type'] ) );
		foreach ( array( 'name', 'description', 'telephone' ) as $k ) {
			$o[ $k ] = self::text( $s[ $k ] );
		}
		foreach ( array( 'id', 'image', 'has_map' ) as $k ) {
			$o[ $k ] = self::url( $s[ $k ] );
		}
		foreach ( $o['address'] as $k => $_ ) {
			$o['address'][ $k ] = self::text( $s['address'][ $k ] ?? '' );
		}
		foreach ( $o['geo'] as $k => $_ ) {
			$o['geo'][ $k ] = self::text( $s['geo'][ $k ] ?? '' );
		}
		foreach ( is_array( $s['hours'] ) ? $s['hours'] : array() as $h ) {
			$days = array_values( array_intersect( array_keys( self::DAYS ), is_array( $h['days'] ?? null ) ? $h['days'] : array() ) );
			$row  = array(
				'days'   => $days,
				'opens'  => self::text( $h['opens'] ?? '' ),
				'closes' => self::text( $h['closes'] ?? '' ),
			);
			if ( $days || $row['opens'] || $row['closes'] ) {
				$o['hours'][] = $row;
			}
		}
		$o['same_as'] = array_values( array_filter( array_map( array( __CLASS__, 'url' ), self::lines( $s['same_as'] ) ) ) );
		$extra        = $s['extra'];
		if ( is_string( $extra ) ) {
			$extra = '' === trim( $extra ) ? array() : json_decode( $extra, true );
		}
		$o['extra'] = is_array( $extra ) ? $extra : array( '__invalid' => true );

		$out['llms'] = self::clean_llms( $in['llms'] );

		foreach ( $out['features'] as $k => $_ ) {
			$out['features'][ $k ] = self::bool( $in['features'][ $k ] );
		}
		$out['api_mode']     = in_array( $in['api_mode'], array( 'auto', 'woo', 'rest', 'none' ), true ) ? $in['api_mode'] : 'auto';
		$out['sitemap_path'] = self::text( $in['sitemap_path'] );
		$out['robots_txt']   = self::text( $in['robots_txt'], true );
		$out['alert_email']  = self::text( $in['alert_email'] );
		$out['delete_data']  = self::bool( $in['delete_data'] );
		return $out;
	}

	public static function clean_llms( $v ) {
		$out = self::defaults()['llms'];
		$v   = array_merge( $out, is_array( $v ) ? $v : array() );
		foreach ( array( 'enabled', 'only_lang' ) as $k ) {
			$out[ $k ] = self::bool( $v[ $k ] );
		}
		$out['title']   = self::text( $v['title'] );
		$out['summary'] = self::text( $v['summary'] );
		$out['notes']   = self::text( $v['notes'], true );
		// The screen sends one JSON field: a large site would exceed PHP's max_input_vars.
		foreach ( array( 'sections', 'items' ) as $k ) {
			$v[ $k ] = is_string( $v[ $k ] ) ? json_decode( $v[ $k ], true ) : $v[ $k ];
			$v[ $k ] = is_array( $v[ $k ] ) ? $v[ $k ] : array();
		}
		foreach ( $v['sections'] as $k => $r ) {
			if ( is_array( $r ) && preg_match( '/^(post|tax):[a-z0-9_\-]+$/', $k ) ) {
				$out['sections'][ $k ] = array(
					'on'    => self::bool( $r['on'] ?? false ),
					'title' => self::text( $r['title'] ?? '' ),
				);
			}
		}
		foreach ( $v['items'] as $k => $r ) {
			if ( ! is_array( $r ) || ! preg_match( '/^[pt]\d+$/', $k ) ) {
				continue;
			}
			$e = array();
			if ( isset( $r['on'] ) ) {
				$e['on'] = self::bool( $r['on'] );
			}
			if ( isset( $r['title'] ) && '' !== self::text( $r['title'] ) ) {
				$e['title'] = self::text( $r['title'] );
			}
			if ( isset( $r['desc'] ) ) {
				$e['desc'] = self::text( $r['desc'] );
			}
			if ( $e ) {
				$out['items'][ $k ] = $e;
			}
		}
		ksort( $out['sections'] );
		ksort( $out['items'] );
		return $out;
	}

	private static function bool( $v ) {
		return true === $v || 1 === $v || '1' === $v || 'on' === $v;
	}

	/** Returns path => Hebrew message. An empty array means the values can be saved. */
	public static function validate( $s ) {
		$e  = array();
		$ok = function ( $u ) {
			return (bool) preg_match( '#^https?://[^\s/]+#i', $u );
		};
		foreach ( $s['use_cases'] as $r ) {
			if ( '' === $r['label'] || ! $ok( $r['url'] ) ) {
				$e['use_cases'] = 'בכל שורה צריך תיאור וקישור מלא שמתחיל ב-https.';
			}
		}
		foreach ( $s['contact'] as $r ) {
			if ( '' === $r['label'] || '' === $r['value'] ) {
				$e['contact'] = 'בכל שורה צריך גם תווית וגם ערך.';
			}
		}
		if ( '' !== $s['skill_slug'] && ! preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $s['skill_slug'] ) ) {
			$e['skill_slug'] = 'מותר להשתמש רק באותיות אנגליות קטנות, ספרות ומקף בין מילים.';
		}
		if ( $s['queries'] && ( count( $s['queries'] ) < 2 || count( $s['queries'] ) > 5 ) ) {
			$e['queries'] = 'צריך בין 2 ל-5 שאילתות, או להשאיר ריק.';
		}
		foreach ( array( 'info_name', 'search_name' ) as $k ) {
			if ( '' !== $s['webmcp'][ $k ] && ! preg_match( '/^[a-z0-9_]{1,64}$/', $s['webmcp'][ $k ] ) ) {
				$e[ 'webmcp.' . $k ] = 'מותר להשתמש רק באותיות אנגליות קטנות, ספרות וקו תחתון.';
			}
		}
		$sc = $s['schema'];
		if ( $sc['enabled'] ) {
			if ( ! $ok( $sc['id'] ) ) {
				$e['schema.id'] = 'חובה למלא מזהה, למשל https://example.co.il/#organization.';
			}
			if ( ! $sc['type'] ) {
				$e['schema.type'] = 'חובה למלא לפחות סוג אחד, למשל Organization.';
			}
		}
		foreach ( $sc['type'] as $t ) {
			if ( ! preg_match( '/^[A-Z][A-Za-z]+$/', $t ) ) {
				$e['schema.type'] = 'סוג לא תקין. כותבים שם של סוג מ-schema.org, למשל MusicStore.';
			}
		}
		if ( '' !== $sc['telephone'] && ( ! preg_match( '/^\+[1-9][0-9\-]{6,18}$/', $sc['telephone'] ) || 0 === strpos( $sc['telephone'], '+972-0' ) || 0 === strpos( $sc['telephone'], '+9720' ) ) ) {
			$e['schema.telephone'] = 'פורמט בינלאומי בלי אפס מוביל, למשל +972-3-1234567.';
		}
		$lat = $sc['geo']['lat'];
		$lng = $sc['geo']['lng'];
		if ( '' !== $lat . $lng && ( ! is_numeric( $lat ) || ! is_numeric( $lng ) || abs( (float) $lat ) > 90 || abs( (float) $lng ) > 180 ) ) {
			$e['schema.geo'] = 'צריך שני מספרים: קו רוחב וקו אורך.';
		}
		foreach ( $sc['hours'] as $h ) {
			$t = '/^([01]\d|2[0-3]):[0-5]\d$/';
			if ( ! $h['days'] || ! preg_match( $t, $h['opens'] ) || ! preg_match( $t, $h['closes'] ) ) {
				$e['schema.hours'] = 'בכל שורה צריך לבחור ימים ולמלא שעת פתיחה וסגירה בפורמט 09:00.';
			}
		}
		if ( isset( $sc['extra']['__invalid'] ) ) {
			$e['schema.extra'] = 'הטקסט אינו JSON תקין.';
		}
		if ( '' !== $s['sitemap_path'] && ! preg_match( '#^/[A-Za-z0-9_\-/.]+$#', $s['sitemap_path'] ) ) {
			$e['sitemap_path'] = 'נתיב שמתחיל בלוכסן, למשל /sitemap.xml.';
		}
		if ( '' !== $s['alert_email'] && ! is_email( $s['alert_email'] ) ) {
			$e['alert_email'] = 'כתובת המייל אינה תקינה.';
		}
		return $e;
	}

	/** Human readable value, for the "what changes" table. */
	public static function show( $v ) {
		if ( is_bool( $v ) ) {
			return $v ? 'פעיל' : 'כבוי';
		}
		if ( ! is_array( $v ) ) {
			return (string) $v;
		}
		$out = array();
		foreach ( $v as $k => $x ) {
			if ( is_array( $x ) && isset( $x['days'] ) ) {
				$out[] = implode( ', ', array_intersect_key( self::DAYS, array_flip( $x['days'] ) ) ) . ' ' . $x['opens'] . '–' . $x['closes'];
			} elseif ( is_array( $x ) && isset( $x['label'] ) ) {
				$out[] = $x['label'] . ': ' . ( $x['value'] ?? $x['url'] );
			} elseif ( is_array( $x ) ) {
				$out[] = $k . ': ' . wp_json_encode( $x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			} elseif ( '' !== (string) $x ) {
				$out[] = is_int( $k ) ? (string) $x : $k . ': ' . $x;
			}
		}
		return implode( "\n", $out );
	}

	private static function show_sections( $v ) {
		$names = Llms::with( self::defaults()['llms'], array( Llms::class, 'sections' ) );
		$out   = array();
		foreach ( $v as $k => $r ) {
			$out[] = ( $names[ $k ]['title'] ?? $k ) . ': ' . ( $r['on'] ? 'מוצג' : 'לא מוצג' ) . ( '' !== $r['title'] ? ', בכותרת "' . $r['title'] . '"' : '' );
		}
		return implode( "\n", $out );
	}

	/** Rows of label / before / after. */
	public static function diff( $old, $new ) {
		$out = array();
		foreach ( self::labels() as $path => $label ) {
			$a = self::path( $old, $path );
			$b = self::path( $new, $path );
			if ( $a !== $b ) {
				if ( 'llms.items' === $path ) {
					// Only the entries that change: the full list may hold hundreds.
					$x = $a;
					foreach ( $b as $k => $e ) {
						if ( ( $x[ $k ] ?? null ) === $e ) {
							unset( $a[ $k ], $b[ $k ] );
						}
					}
					$a = Llms::describe( $a );
					$b = Llms::describe( $b );
				} elseif ( 'llms.sections' === $path ) {
					list( $a, $b ) = array_map( array( __CLASS__, 'show_sections' ), array( $a, $b ) );
				}
				$out[] = array(
					'path'  => $path,
					'label' => $label,
					'old'   => self::show( $a ),
					'new'   => self::show( $b ),
				);
			}
		}
		return $out;
	}

	public static function save( $new, $note ) {
		if ( self::exists() ) {
			$h = self::history();
			array_unshift(
				$h,
				array(
					'time'     => time(),
					'user'     => wp_get_current_user()->user_login,
					'note'     => $note,
					'settings' => self::raw(),
				)
			);
			update_option( self::HISTORY, array_slice( $h, 0, self::KEEP ), false );
		}
		$new['schema_version'] = self::SCHEMA;
		update_option( self::KEY, $new, true );
		self::$cache = null;
	}

	public static function history() {
		$h = get_option( self::HISTORY, array() );
		return is_array( $h ) ? $h : array();
	}

	public static function export() {
		return wp_json_encode(
			array(
				'format'         => 'agent-ready-settings',
				'schema_version' => self::SCHEMA,
				'plugin_version' => VERSION,
				'site'           => home_url( '/' ),
				'exported'       => gmdate( 'c' ),
				'settings'       => self::raw(),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
		);
	}

	/** Returns settings or a WP_Error. */
	public static function import( $json ) {
		$d = json_decode( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $json ), true );
		if ( ! is_array( $d ) || 'agent-ready-settings' !== ( $d['format'] ?? '' ) || ! is_array( $d['settings'] ?? null ) ) {
			return new \WP_Error( 'format', 'הקובץ אינו קובץ הגדרות של Agent Ready.' );
		}
		if ( (int) ( $d['schema_version'] ?? 0 ) > self::SCHEMA ) {
			return new \WP_Error( 'version', 'הקובץ נוצר בגרסה חדשה יותר של התוסף. צריך לעדכן את התוסף לפני הייבוא.' );
		}
		return self::clean( $d['settings'] );
	}
}
