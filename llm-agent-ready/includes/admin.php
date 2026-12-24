<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Settings → Agent Ready. Every change goes through a before/after confirmation. */
class Admin {

	const PAGE  = 'agent-ready';
	const NONCE = 'agent_ready_admin';

	private static $form   = null;
	private static $errors = array();

	public static function init() {
		add_action(
			'admin_menu',
			function () {
				$hook = add_options_page( 'Agent Ready', 'Agent Ready', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
				add_action( 'load-' . $hook, array( __CLASS__, 'handle' ) );
				add_action(
					'admin_enqueue_scripts',
					function ( $h ) use ( $hook ) {
						if ( $h === $hook ) {
							self::assets();
						}
					}
				);
			}
		);
		add_action( 'wp_ajax_agent_ready', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_notices', array( __CLASS__, 'alert' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( FILE ),
			function ( $l ) {
				array_unshift( $l, '<a href="' . esc_url( self::url() ) . '">הגדרות</a>' );
				return $l;
			}
		);
	}

	private static function url( $args = array() ) {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'options-general.php' ) );
	}

	private static function pending_key() {
		return 'ar_pending_' . get_current_user_id();
	}

	private static function flash( $text, $type = 'success' ) {
		set_transient( 'ar_flash_' . get_current_user_id(), array( $type, $text ), 5 * MINUTE_IN_SECONDS );
	}

	private static function go( $args = array() ) {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	public static function alert() {
		$a = get_option( 'ar_alert' );
		if ( is_array( $a ) && current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error" dir="rtl"><p><strong>התראת Agent Ready (' . esc_html( wp_date( 'd.m.Y H:i', $a['time'] ) ) . '):</strong> ' . nl2br( esc_html( $a['text'] ) ) . '</p><p><a href="' . esc_url( self::url() ) . '">למסך ההגדרות</a></p></div>';
		}
	}

	/* ---------- Actions ---------- */

	private static function propose( $new, $note, $extra = array() ) {
		$errors = Settings::validate( $new );
		if ( $errors ) {
			self::$form   = $new;
			self::$errors = $errors;
			return;
		}
		if ( Settings::exists() && ! Settings::diff( Settings::raw(), $new ) ) {
			self::flash( 'אין שינויים לשמור.', 'info' );
			self::go();
		}
		set_transient(
			self::pending_key(),
			array(
				'settings' => $new,
				'note'     => $note,
				'extra'    => $extra,
				'base'     => md5( (string) wp_json_encode( Settings::raw() ) ),
			),
			HOUR_IN_SECONDS
		);
		self::go( array( 'confirm' => 1 ) );
	}

	public static function handle() {
		$do = isset( $_REQUEST['ar_do'] ) ? sanitize_key( $_REQUEST['ar_do'] ) : '';
		if ( ! $do ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'אין הרשאה.' );
		}
		check_admin_referer( self::NONCE );

		if ( 'export' === $do ) {
			self::download( 'agent-ready-' . sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . wp_date( 'Y-m-d' ) . '.json', Settings::export() );
		}
		if ( 'backup' === $do && Legacy::active() ) {
			// Sent as text so that no server ever runs the downloaded copy.
			self::download( 'backup-' . sanitize_file_name( basename( Legacy::active() ) ) . '-' . wp_date( 'Y-m-d' ) . '.txt', Legacy::source() );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			self::go();
		}

		switch ( $do ) {
			case 'save':
				$in = isset( $_POST['ar'] ) && is_array( $_POST['ar'] ) ? wp_unslash( $_POST['ar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Settings::clean().
				$n  = Settings::clean( $in );
				$n['features']['negotiation'] = Settings::raw()['features']['negotiation'];
				self::propose( $n, 'עריכה במסך ההגדרות' );
				break;

			case 'import_file':
				$tmp = isset( $_FILES['ar_file']['tmp_name'] ) ? (string) $_FILES['ar_file']['tmp_name'] : '';
				$n   = ( $tmp && is_uploaded_file( $tmp ) && filesize( $tmp ) < MB_IN_BYTES ) ? Settings::import( file_get_contents( $tmp ) ) : new \WP_Error( 'file', 'לא נבחר קובץ, או שהקובץ גדול מדי.' );
				self::imported( $n, 'ייבוא מקובץ JSON', array() );
				break;

			case 'import_legacy':
				$r = Legacy::active() ? Legacy::import() : new \WP_Error( 'legacy', 'לא נמצאה גרסה ישנה פעילה.' );
				self::imported( is_wp_error( $r ) ? $r : $r[0], 'העתקה מהגרסה הישנה', is_wp_error( $r ) ? array() : $r[1] );
				break;

			case 'restore':
				$h = Settings::history();
				$i = isset( $_POST['ar_i'] ) ? absint( $_POST['ar_i'] ) : -1;
				if ( isset( $h[ $i ] ) && (int) $h[ $i ]['time'] === absint( $_POST['ar_t'] ?? 0 ) ) {
					$n = Settings::clean( $h[ $i ]['settings'] );
					$n['features']['negotiation'] = Settings::raw()['features']['negotiation'];
					self::propose( $n, 'שחזור גרסה מ-' . wp_date( 'd.m.Y H:i', $h[ $i ]['time'] ) );
				}
				self::flash( 'הגרסה לא נמצאה. ייתכן שההיסטוריה התעדכנה בינתיים.', 'error' );
				self::go();
				break;

			case 'confirm':
				$p = get_transient( self::pending_key() );
				delete_transient( self::pending_key() );
				if ( ! is_array( $p ) || md5( (string) wp_json_encode( Settings::raw() ) ) !== $p['base'] ) {
					self::flash( 'ההגדרות השתנו מאז התצוגה המקדימה, ולכן לא נשמר דבר. נסה שוב.', 'error' );
					self::go();
				}
				Settings::save( $p['settings'], $p['note'] );
				self::flash( 'ההגדרות נשמרו.' . ( is_live() && Env::cloudflare() ? ' האתר נמצא מאחורי Cloudflare, ולכן צריך לנקות גם שם את המטמון. הכתובות מופיעות בלשונית "בדיקות".' : '' ) );
				self::go();
				break;

			case 'purge_cf':
				if ( Env::cloudflare_plugin() ) {
					// The official plugin purges its zone on this action.
					do_action( 'autoptimize_action_cachepurged' );
					self::flash( 'נשלחה בקשת ניקוי דרך התוסף של Cloudflare. היא פועלת רק אם "Automatic Cache Management" או APO מופעלים בו.', 'info' );
				}
				self::go();
				break;

			case 'dismiss':
				delete_option( 'ar_alert' );
				self::go();
				break;
		}
	}

	private static function imported( $n, $note, $extra ) {
		if ( is_wp_error( $n ) ) {
			self::flash( $n->get_error_message(), 'error' );
			self::go();
		}
		// Negotiation is a property of the server, not of the texts: it is always enabled here, after the probe.
		if ( $n['features']['negotiation'] ) {
			$extra[] = 'הגשת Markdown לפי Accept לא מיובאת. מפעילים אותה בלשונית "בדיקות", אחרי בדיקת בטיחות.';
		}
		$n['features']['negotiation'] = Settings::raw()['features']['negotiation'];
		self::propose( $n, $note, $extra );
	}

	private static function download( $name, $body ) {
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- file download.
		exit;
	}

	public static function ajax() {
		check_ajax_referer( self::NONCE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'אין הרשאה.', 403 );
		}
		switch ( sanitize_key( $_POST['do'] ?? '' ) ) {
			case 'token':
				wp_send_json_success( Front::make_token() );
				break;
			case 'llms_sections':
			case 'llms_items':
			case 'llms_preview':
				$in   = isset( $_POST['ar'] ) && is_array( $_POST['ar'] ) ? wp_unslash( $_POST['ar'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Settings::clean().
				$all  = Settings::clean( $in );
				$what = sanitize_key( $_POST['do'] );
				if ( 'llms_sections' === $what ) {
					wp_send_json_success( Llms::with( $all['llms'], array( Llms::class, 'sections' ) ) );
				}
				if ( 'llms_items' === $what ) {
					$sec = Llms::with( $all['llms'], array( Llms::class, 'sections' ) )[ Settings::text( wp_unslash( $_POST['section'] ?? '' ) ) ] ?? null;
					$sec ? wp_send_json_success(
						Llms::with(
							$all['llms'],
							function () use ( $sec ) {
								return Llms::items( $sec );
							}
						)
					) : wp_send_json_error( 'האזור לא נמצא.' );
				}
				$all['llms']['enabled'] = true;
				add_filter(
					'agent_ready_settings',
					function () use ( $all ) {
						return $all;
					},
					1
				);
				wp_send_json_success( Llms::build() );
				break;
			case 'enable':
				if ( ! is_live() ) {
					wp_send_json_error( 'אפשר להפעיל רק אחרי שהתוסף נכנס לפעולה.' );
				}
				if ( Env::cloudflare() && '1' !== ( $_POST['ack'] ?? '' ) ) {
					wp_send_json_error( 'צריך לאשר שחוק העקיפה קיים ב-Cloudflare.' );
				}
				$why = Guard::veto();
				if ( $why ) {
					wp_send_json_error( $why );
				}
				Guard::enable();
				wp_send_json_success();
				break;
			case 'disable':
				Guard::disable( isset( $_POST['why'] ) ? Settings::text( wp_unslash( $_POST['why'] ) ) : '' );
				wp_send_json_success();
				break;
		}
		wp_send_json_error( 'פעולה לא מוכרת.' );
	}

	/* ---------- Screen ---------- */

	private static function assets() {
		// Printed inside the page: some sites strip "?ver=", and a CDN then keeps serving the
		// previous version of the script that runs the safety checks.
		$dir = dirname( __DIR__ ) . '/assets/';
		wp_register_style( 'agent-ready', false, array(), VERSION );
		wp_enqueue_style( 'agent-ready' );
		wp_add_inline_style( 'agent-ready', (string) file_get_contents( $dir . 'admin.css' ) );
		wp_register_script( 'agent-ready', false, array(), VERSION, true );
		wp_enqueue_script( 'agent-ready' );
		$s     = Settings::raw();
		$paths = array();
		foreach ( array( 'agents_md' => array( '/agents.md', '/llms.md' ), 'skill' => array( Outputs::skill_path(), '/.well-known/agent-skills/index.json' ), 'ai_catalog' => array( '/.well-known/ai-catalog.json', '/.well-known/ard.json' ), 'api_docs' => array( '/.well-known/api-catalog', '/docs/api' ), 'md_urls' => array( '/index.md' ), 'llms' => array( '/llms.txt' ) ) as $cap => $list ) {
			if ( Env::on( $cap ) ) {
				$paths = array_merge( $paths, $list );
			}
		}
		$samples = Env::samples();
		if ( Env::on( 'md_urls' ) ) {
			foreach ( array_slice( $samples, 1 ) as $x ) {
				$paths[] = rawurldecode( (string) wp_parse_url( untrailingslashit( $x ), PHP_URL_PATH ) ) . '.md';
			}
		}
		$home_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		wp_add_inline_script(
			'agent-ready',
			'window.AgentReady=' . Outputs::js(
				array(
					'ajax'        => admin_url( 'admin-ajax.php' ),
					'nonce'       => wp_create_nonce( self::NONCE ),
					'home'        => home_url( '/' ),
					'base'        => home_url(),
					'homePath'    => $home_path,
					'paths'       => array_values( array_unique( $paths ) ),
					'samples'     => $samples,
					'live'        => is_live(),
					'legacy'      => (bool) Legacy::active(),
					'negotiation' => (bool) $s['features']['negotiation'],
					'cloudflare'  => Env::cloudflare(),
					'on'          => array(
						'schema' => (bool) Env::on( 'schema' ),
						'webmcp' => Env::on( 'webmcp_info' ) || Env::on( 'webmcp_search' ),
						'links'  => Env::on( 'link_headers' ),
						'llms'   => Env::on( 'llms_txt' ) && ! Env::on( 'llms' ),
						'md'     => Env::on( 'md_urls' ),
					),
					'sitemap'     => Env::sitemap(),
					'llmsFile'    => Env::on( 'llms' ) && Llms::file_exists(),
				)
			) . ';'
		);
		wp_add_inline_script( 'agent-ready', (string) file_get_contents( $dir . 'admin.js' ) );
	}

	private static function nonce_url( $do ) {
		return wp_nonce_url( self::url( array( 'ar_do' => $do ) ), self::NONCE );
	}

	private static function button_form( $do, $label, $class = 'button', $hidden = array() ) {
		echo '<form method="post" action="' . esc_url( self::url() ) . '" class="ar-inline">';
		wp_nonce_field( self::NONCE, '_wpnonce', false );
		echo '<input type="hidden" name="ar_do" value="' . esc_attr( $do ) . '">';
		foreach ( $hidden as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		echo '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	public static function render() {
		echo '<div class="wrap ar-wrap" dir="rtl"><h1>הגדרות Agent Ready</h1>';
		$f = get_transient( 'ar_flash_' . get_current_user_id() );
		if ( is_array( $f ) ) {
			delete_transient( 'ar_flash_' . get_current_user_id() );
			echo '<div class="notice notice-' . esc_attr( $f[0] ) . '"><p>' . esc_html( $f[1] ) . '</p></div>';
		}
		$pending = isset( $_GET['confirm'] ) ? get_transient( self::pending_key() ) : false;
		if ( is_array( $pending ) ) {
			self::confirm( $pending );
		} else {
			self::main();
		}
		echo '<p class="ar-credit">פותח על ידי <a href="https://www.lorca.co.il" target="_blank" rel="noopener">Lorca Digital</a> · גרסה ' . esc_html( VERSION ) . '</p></div>';
	}

	private static function confirm( $p ) {
		$rows = Settings::diff( Settings::raw(), $p['settings'] );
		echo '<div class="ar-card"><h2>בדיקה לפני שמירה</h2><p>מקור השינוי: ' . esc_html( $p['note'] ) . '. עדיין לא נשמר דבר.</p>';
		foreach ( $p['extra'] as $n ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $n ) . '</p></div>';
		}
		echo '<table class="widefat striped ar-diff"><thead><tr><th>שדה</th><th>ערך נוכחי</th><th>ערך חדש</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><th scope="row">' . esc_html( $r['label'] ) . '</th><td dir="auto">' . ( '' === $r['old'] ? '<em>ריק</em>' : nl2br( esc_html( $r['old'] ) ) ) . '</td><td dir="auto">' . ( '' === $r['new'] ? '<em>ריק</em>' : nl2br( esc_html( $r['new'] ) ) ) . '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="3">אין הבדל בערכים. השמירה תיצור הגדרות ראשונות לאתר.</td></tr>';
		}
		echo '</tbody></table><p>';
		self::button_form( 'confirm', 'אישור ושמירה', 'button button-primary' );
		echo ' <a class="button" href="' . esc_url( self::url() ) . '">ביטול</a></p></div>';
	}

	private static function status() {
		$legacy = Legacy::active();
		if ( is_live() ) {
			$c = 'ok';
			$t = 'התוסף פעיל באתר.';
		} elseif ( $legacy && Settings::exists() ) {
			$c = 'wait';
			$t = 'התוסף ממתין. הנתונים מוכנים, והגרסה הישנה עדיין מגישה את האתר. אחרי כיבוי הגרסה הישנה, התוסף ייכנס לפעולה מיד.';
		} elseif ( $legacy ) {
			$c = 'wait';
			$t = 'התוסף ממתין. נמצאה גרסה ישנה פעילה, וצריך להעתיק ממנה את הנתונים.';
		} else {
			$c = 'wait';
			$t = 'התוסף עדיין לא משפיע על האתר. צריך למלא ולשמור את ההגדרות.';
		}
		$env = array_filter(
			array(
				Env::woo() ? 'חנות WooCommerce' : 'אתר ללא חנות',
				Env::seo() ? 'תוסף SEO: ' . Env::seo() : 'ללא תוסף SEO מוכר',
				Env::rocket() ? 'מטמון WP Rocket' : '',
				Env::cloudflare() ? 'שירות Cloudflare' : '',
				"מפת אתר: \u{2066}" . Env::sitemap() . "\u{2069}",
			)
		);
		echo '<div class="ar-card ar-status ar-' . esc_attr( $c ) . '"><p class="ar-state">' . esc_html( $t ) . '</p><ul class="ar-env">';
		foreach ( $env as $e ) {
			echo '<li>' . esc_html( $e ) . '</li>';
		}
		echo '</ul></div>';
	}

	private static function main() {
		self::status();
		if ( get_option( 'ar_alert' ) ) {
			self::button_form( 'dismiss', 'טיפלתי בהתראה, אפשר להסיר אותה' );
		}
		if ( self::$errors ) {
			echo '<div class="notice notice-error"><p>ההגדרות לא נשמרו. יש שדות שצריך לתקן:</p><ul>';
			foreach ( self::$errors as $k => $m ) {
				echo '<li><strong>' . esc_html( Settings::labels()[ $k ] ?? $k ) . ':</strong> ' . esc_html( $m ) . '</li>';
			}
			echo '</ul></div>';
		}
		$tabs = array(
			'identity' => 'זהות וקשר',
			'usage'    => 'שימוש באתר',
			'skill'    => 'סוכנים וכלים',
			'schema'   => 'נתונים מובנים',
			'llms'     => 'קובץ llms.txt',
			'features' => 'יכולות',
			'checks'   => 'בדיקות',
			'data'     => 'גיבוי והיסטוריה',
		);
		if ( Legacy::active() ) {
			$tabs = array( 'move' => 'מעבר מגרסה ישנה' ) + $tabs;
		}
		echo '<nav class="nav-tab-wrapper ar-tabs" role="tablist">';
		foreach ( $tabs as $k => $l ) {
			echo '<a href="#' . esc_attr( $k ) . '" class="nav-tab" role="tab" data-tab="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav>';
		if ( Legacy::active() ) {
			self::tab_move();
		}
		$s = self::$form ? self::$form : Settings::raw();
		if ( ! self::$form && ! Settings::exists() ) {
			$s['llms']['enabled'] = true; // Offered on a new site; nothing happens before saving.
		}
		self::form( $s );
		self::tab_checks();
		self::tab_data();
	}

	private static function tab_move() {
		$has = Settings::exists();
		echo '<section class="ar-panel" data-panel="move"><h2>מעבר מהגרסה הישנה</h2>';
		echo '<p>נמצאה גרסה ' . esc_html( Legacy::version() ) . ' בקובץ <code dir="ltr">' . esc_html( str_replace( wp_normalize_path( WP_CONTENT_DIR ), 'wp-content', wp_normalize_path( Legacy::active() ) ) ) . '</code>. כל עוד היא פעילה, שום דבר לא משתנה לגולשים.</p><ol class="ar-steps">';
		echo '<li><strong>גיבוי הקובץ הישן.</strong> מוריד למחשב עותק מלא של הקוד. <br><a class="button" href="' . esc_url( self::nonce_url( 'backup' ) ) . '">הורדת גיבוי</a></li>';
		echo '<li><strong>העתקת הנתונים.</strong> הערכים מועתקים מילה במילה, ומוצגים לאישור לפני שמירה. <br>';
		self::button_form( 'import_legacy', $has ? 'העתקה מחדש' : 'העתקת הנתונים', $has ? 'button' : 'button button-primary' );
		echo '</li><li><strong>השוואה.</strong> משווה בין מה שהאתר מגיש עכשיו לבין מה שהגרסה החדשה תגיש. <br><button type="button" class="button' . ( $has ? ' button-primary' : '' ) . '" id="ar-compare"' . disabled( $has, false, false ) . '>הרצת השוואה</button><div id="ar-compare-out" aria-live="polite"></div></li>';
		echo '<li><strong>מעבר.</strong> מכבים את הגרסה הישנה <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">במסך התוספים</a>, בלי למחוק אותה. התוסף החדש נכנס לפעולה מיד. לחזרה לאחור מפעילים אותה שוב.</li></ol></section>';
	}

	/* ---------- Form ---------- */

	private static function err( $path ) {
		if ( isset( self::$errors[ $path ] ) ) {
			echo '<p class="ar-error">' . esc_html( self::$errors[ $path ] ) . '</p>';
		}
	}

	private static function name( $path ) {
		return 'ar[' . str_replace( '.', '][', $path ) . ']';
	}

	private static function field( $s, $path, $help, $rows = 0, $attrs = '' ) {
		$v  = Settings::path( $s, $path );
		$v  = is_array( $v ) ? implode( "\n", $v ) : (string) $v;
		$id = 'ar-' . str_replace( '.', '-', $path );
		echo '<div class="ar-field"><label for="' . esc_attr( $id ) . '">' . esc_html( Settings::labels()[ $path ] ) . '</label>';
		$common = ' id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $path ) ) . '" dir="auto" ' . $attrs;
		if ( $rows ) {
			echo '<textarea rows="' . (int) $rows . '"' . $common . '>' . esc_textarea( $v ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		} else {
			echo '<input type="text"' . $common . ' value="' . esc_attr( $v ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		self::err( $path );
		echo '<p class="description">' . esc_html( $help ) . '</p></div>';
	}

	private static function toggle( $s, $path, $help ) {
		$n = self::name( $path );
		echo '<div class="ar-field"><input type="hidden" name="' . esc_attr( $n ) . '" value="0"><label class="ar-check"><input type="checkbox" name="' . esc_attr( $n ) . '" value="1"' . checked( (bool) Settings::path( $s, $path ), true, false ) . '> ' . esc_html( Settings::labels()[ $path ] ) . '</label><p class="description">' . esc_html( $help ) . '</p></div>';
	}

	private static function repeater( $s, $path, $cols, $help ) {
		$rows = (array) Settings::path( $s, $path );
		$n    = self::name( $path );
		$row  = function ( $i, $r ) use ( $cols, $n ) {
			echo '<div class="ar-row">';
			foreach ( $cols as $k => $label ) {
				echo '<input type="text" dir="auto" class="ar-col-' . esc_attr( $k ) . '" aria-label="' . esc_attr( $label ) . '" placeholder="' . esc_attr( $label ) . '" name="' . esc_attr( $n . '[' . $i . '][' . $k . ']' ) . '" value="' . esc_attr( $r[ $k ] ?? '' ) . '">';
			}
			echo '<button type="button" class="button ar-up" aria-label="הזזה למעלה">↑</button><button type="button" class="button ar-del" aria-label="מחיקת השורה">✕</button></div>';
		};
		echo '<div class="ar-field"><span class="ar-label">' . esc_html( Settings::labels()[ $path ] ) . '</span><div class="ar-rep">';
		foreach ( $rows as $i => $r ) {
			$row( $i, $r );
		}
		echo '<template>';
		$row( '__i__', array() );
		echo '</template><button type="button" class="button ar-add">הוספת שורה</button></div>';
		self::err( $path );
		echo '<p class="description">' . esc_html( $help ) . '</p></div>';
	}

	private static function hours( $s ) {
		$n   = 'ar[schema][hours]';
		$row = function ( $i, $r ) use ( $n ) {
			echo '<div class="ar-row ar-hours"><span class="ar-days">';
			foreach ( Settings::DAYS as $en => $he ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $n . '[' . $i . '][days][]' ) . '" value="' . esc_attr( $en ) . '"' . checked( in_array( $en, $r['days'] ?? array(), true ), true, false ) . '> ' . esc_html( $he ) . '</label>';
			}
			echo '</span>';
			foreach ( array( 'opens' => 'פתיחה', 'closes' => 'סגירה' ) as $k => $l ) {
				echo '<input type="text" class="ar-time" placeholder="' . esc_attr( $l ) . '" aria-label="' . esc_attr( $l ) . '" name="' . esc_attr( $n . '[' . $i . '][' . $k . ']' ) . '" value="' . esc_attr( $r[ $k ] ?? '' ) . '">';
			}
			echo '<button type="button" class="button ar-del" aria-label="מחיקת השורה">✕</button></div>';
		};
		echo '<div class="ar-field"><span class="ar-label">שעות פתיחה</span><div class="ar-rep">';
		foreach ( $s['schema']['hours'] as $i => $r ) {
			$row( $i, $r );
		}
		echo '<template>';
		$row( '__i__', array() );
		echo '</template><button type="button" class="button ar-add">הוספת טווח שעות</button></div>';
		self::err( 'schema.hours' );
		echo '<p class="description">פורמט 24 שעות, למשל 09:00. יש לעדכן גם את שורת השעות בפרטי הקשר.</p></div>';
	}

	private static function form( $s ) {
		echo '<form method="post" action="' . esc_url( self::url() ) . '" id="ar-form">';
		wp_nonce_field( self::NONCE, '_wpnonce', false );
		echo '<input type="hidden" name="ar_do" value="save">';

		echo '<section class="ar-panel" data-panel="identity"><h2>זהות וקשר</h2><p>רק עובדות שכבר פורסמו באתר ואושרו על ידי הלקוח.</p>';
		self::field( $s, 'name', 'מופיע ב-agents.md, בקובץ ה-Skill, בקטלוג ה-AI ובכלי ה-WebMCP.' );
		self::field( $s, 'tagline', 'משפט אחד: מה האתר ולמי. משמש גם כתיאור בנתונים המובנים, אם לא מולא שם תיאור אחר.', 3 );
		self::field( $s, 'languages', 'מופיע ב-agents.md ובכלי ה-WebMCP.' );
		self::repeater( $s, 'contact', array( 'label' => 'תווית', 'value' => 'ערך' ), 'מופיע ב-agents.md, בקובץ ה-Skill, בסוף כל דף .md ובכלי ה-WebMCP.' );
		echo '</section>';

		echo '<section class="ar-panel" data-panel="usage"><h2>שימוש באתר</h2>';
		self::repeater( $s, 'use_cases', array( 'label' => 'תיאור', 'url' => 'קישור' ), 'העמודים החשובים שסוכן צריך להכיר. מופיע ב-agents.md.' );
		self::field( $s, 'not_for', 'מה אין באתר. מופיע ב-agents.md.' );
		self::field( $s, 'action_hint', 'מה הצעד הבא של הגולש, ומה הסוכן צריך לשאול קודם. מופיע ב-agents.md ובקובץ ה-Skill.', 4 );
		self::field( $s, 'limits', 'מופיע ב-agents.md ובקובץ ה-Skill.', 3 );
		echo '</section>';

		echo '<section class="ar-panel" data-panel="skill"><h2>סוכנים וכלים</h2>';
		self::field( $s, 'skill_slug', 'אותיות אנגליות קטנות, ספרות ומקף. קובע את הכתובת של קובץ ה-Skill.' );
		self::field( $s, 'skill_desc', 'מתי סוכן צריך להשתמש ב-Skill.', 2 );
		self::field( $s, 'queries', 'שאילתה בכל שורה, בין 2 ל-5. מופיע בקטלוג ה-AI.', 5 );
		echo '<h3>כלי WebMCP</h3><p>שדה ריק משתמש בניסוח טכני כללי באנגלית.</p>';
		self::field( $s, 'webmcp.info_name', 'שם טכני באנגלית, למשל get_store_info.' );
		self::field( $s, 'webmcp.info_desc', 'מה הכלי מחזיר.', 2 );
		self::field( $s, 'webmcp.search_name', 'שם טכני באנגלית, למשל search_products.' );
		self::field( $s, 'webmcp.search_desc', 'מה הכלי מחפש ומה הוא מחזיר.', 2 );
		echo '</section>';

		echo '<section class="ar-panel" data-panel="schema"><h2>נתונים מובנים</h2><p>הנתונים מתווספים לדף הבית ומתמזגים עם הישות שכבר קיימת בו, לפי המזהה.</p>';
		self::toggle( $s, 'schema.enabled', 'באתר עם Yoast הנתונים נכנסים לישות שלו. באתרים אחרים נוסף לדף הבית בלוק JSON-LD.' );
		self::field( $s, 'schema.id', 'חייב להיות זהה למזהה של הישות הקיימת בקוד דף הבית.' );
		self::field( $s, 'schema.type', 'סוג אחד בכל שורה, למשל Organization ואחריו MusicStore.', 2 );
		self::field( $s, 'schema.name', 'שם העסק או הארגון.' );
		self::field( $s, 'schema.description', 'אפשר להשאיר ריק. אז ישמש התיאור הקצר מלשונית הזהות.', 2 );
		self::field( $s, 'schema.image', 'קישור מלא לתמונה או ללוגו.' );
		self::field( $s, 'schema.telephone', 'פורמט בינלאומי, למשל +972-3-1234567.' );
		echo '<fieldset class="ar-field"><legend>כתובת</legend><div class="ar-grid">';
		foreach ( array( 'street' => 'רחוב ומספר', 'city' => 'עיר', 'postal' => 'מיקוד', 'country' => 'קוד מדינה' ) as $k => $l ) {
			echo '<label>' . esc_html( $l ) . '<input type="text" dir="auto" name="ar[schema][address][' . esc_attr( $k ) . ']" value="' . esc_attr( $s['schema']['address'][ $k ] ) . '"></label>';
		}
		echo '</div></fieldset><fieldset class="ar-field"><legend>קואורדינטות</legend><div class="ar-grid">';
		foreach ( array( 'lat' => 'קו רוחב', 'lng' => 'קו אורך' ) as $k => $l ) {
			echo '<label>' . esc_html( $l ) . '<input type="text" dir="ltr" name="ar[schema][geo][' . esc_attr( $k ) . ']" value="' . esc_attr( $s['schema']['geo'][ $k ] ) . '"></label>';
		}
		echo '</div>';
		self::err( 'schema.geo' );
		echo '</fieldset>';
		self::field( $s, 'schema.has_map', 'קישור לעמוד העסק ב-Google Maps.' );
		self::hours( $s );
		self::field( $s, 'schema.same_as', 'קישור בכל שורה. רק דפים שמוקדשים לעסק עצמו, ורק אחרי אישור של כל קישור.', 5 );
		$x  = $s['schema']['extra'];
		$xt = isset( $x['__invalid'] ) ? '' : ( $x ? wp_json_encode( $x, Outputs::JSON ) : '' );
		echo '<div class="ar-field"><label for="ar-schema-extra">שדות נוספים (JSON)</label><textarea id="ar-schema-extra" dir="ltr" class="code" rows="4" name="ar[schema][extra]">' . esc_textarea( (string) $xt ) . '</textarea>';
		self::err( 'schema.extra' );
		echo '<p class="description">לשדות של schema.org שאין להם מקום למעלה. בדרך כלל נשאר ריק.</p></div></section>';

		self::tab_llms( $s );

		echo '<section class="ar-panel" data-panel="features"><h2>יכולות</h2><p>יכולת שאין לה נתונים או שאינה מתאימה לאתר נשארת כבויה גם כשהמתג פעיל.</p>';
		$help = array(
			'md_urls'       => 'כל עמוד ומוצר זמינים גם כטקסט נקי, בתוספת .md לכתובת.',
			'agents_md'     => 'דורש שם ותיאור קצר.',
			'skill'         => 'דורש מזהה ותיאור.',
			'ai_catalog'    => 'דורש לפחות 2 שאילתות.',
			'api_docs'      => 'מתעד את ה-API הציבורי לקריאה בלבד. נכבה לבד אם robots.txt חוסם אותו.',
			'link_headers'  => 'עוזר לסוכנים למצוא את הקבצים.',
			'webmcp_info'   => 'כלי לקריאה בלבד בתוך הדפדפן.',
			'webmcp_search' => 'חיפוש מוצרים בחנות, או חיפוש עמודים באתר רגיל.',
			'llms_txt'      => 'לאתר שבו תוסף ה-SEO מייצר את llms.txt. אם הקובץ מנוהל בתוסף הזה, ההפניה פעילה תמיד.',
			'static_files'  => 'כותב עותקים של קובצי הגילוי בתיקיית well-known, כדי שיענו מהר גם בשרת חלש. הקבצים נמחקים בכיבוי התוסף.',
			'fast_404'      => 'לשרת חלש: כתובות גילוי שלא קיימות באתר מקבלות תשובה מיידית, בלי לטעון את וורדפרס. נכתב קובץ htaccess בתיקיית well-known בלבד, אחרי בדיקה שאף תוסף אחר לא מגיש אותן. אם מתקינים אחר כך תוסף התחברות לסוכנים (OAuth או MCP), צריך לכבות ולהפעיל שוב.',
			'htaccess_link' => 'לאתרים עם WP Rocket שבהם הכותרות לא מופיעות בעמודים מהמטמון. התוסף בודק את האתר אחרי השינוי ומבטל אותו אם משהו השתבש.',
		);
		foreach ( $help as $k => $h ) {
			self::toggle( $s, 'features.' . $k, $h );
		}
		$note = get_option( 'ar_htaccess_note' );
		if ( $note ) {
			echo '<div class="notice notice-warning inline"><p>כותרות דרך htaccess: ' . esc_html( $note ) . '</p></div>';
		}
		$note = get_option( 'ar_fast_404_note' );
		if ( $note ) {
			echo '<div class="notice notice-warning inline"><p>תשובה מהירה לכתובות חסרות: ' . esc_html( $note ) . '</p></div>';
		}
		foreach ( (array) get_option( 'ar_static_foreign', array() ) as $file ) {
			echo '<div class="notice notice-warning inline"><p>קיים בשרת קובץ שהתוסף לא יצר, ולכן לא נגענו בו: <code dir="ltr">' . esc_html( $file ) . '</code></p></div>';
		}
		echo '<h3>הגדרות טכניות</h3><div class="ar-field"><label for="ar-api_mode">סוג ה-API המתועד</label><select id="ar-api_mode" name="ar[api_mode]">';
		foreach ( array( 'auto' => 'זיהוי אוטומטי', 'woo' => 'חנות: Store API', 'rest' => 'אתר רגיל: REST API', 'none' => 'ללא API' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['api_mode'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></div>';
		self::field( $s, 'sitemap_path', "ריק: זיהוי אוטומטי (\u{2066}" . Env::detected_sitemap() . "\u{2069})." );
		self::field( $s, 'robots_txt', Env::robots_file() ? 'באתר יש קובץ robots.txt פיזי, ולכן השדה הזה לא משפיע כרגע.' : 'שורות שמתווספות בסוף robots.txt, למשל Content-Signal. ריק: ללא שינוי.', 6 );
		self::field( $s, 'alert_email', 'ריק: המייל של מנהל האתר. לשם נשלחת התראה אם עמוד הוגש לגולשים כ-Markdown.' );
		self::toggle( $s, 'delete_data', 'כבוי: ההגדרות נשארות באתר גם אחרי מחיקת התוסף.' );
		echo '</section><p class="ar-save"><button class="button button-primary">שמירה</button> <span class="description">לפני השמירה תוצג רשימת השינויים לאישור.</span></p></form>';
	}

	private static function tab_llms( $s ) {
		$l   = $s['llms'];
		$seo = Env::seo();
		echo '<section class="ar-panel" data-panel="llms"><h2>קובץ llms.txt</h2><p>תוכן העניינים של האתר עבור סוכני AI. הכותרות והתיאורים נלקחים ' . ( $seo ? 'מ-' . esc_html( $seo ) : 'מוורדפרס' ) . ' ומתעדכנים לבד. טקסט שעורכים כאן נשמר ולא משתנה יותר, והשינוי לא משפיע על העמוד עצמו או על תוסף ה-SEO.</p>';
		if ( Llms::file_exists() ) {
			echo '<div class="notice notice-warning inline"><p>בשרת קיים קובץ llms.txt פיזי, והוא זה שמוגש. כדי שהקובץ של התוסף יוצג, צריך לכבות את יצירת llms.txt בתוסף ה-SEO, או למחוק את הקובץ מהתיקייה הראשית.</p></div>';
		}
		self::toggle( $s, 'llms.enabled', 'כבוי: התוסף לא מגיש llms.txt, והקובץ של תוסף ה-SEO נשאר כמו שהוא.' );
		self::field( $s, 'llms.title', 'ריק: ' . Llms::default_title() );
		self::field( $s, 'llms.summary', 'ריק: ' . Llms::default_summary(), 3 );
		self::field( $s, 'llms.notes', 'טקסט חופשי שמופיע לפני הרשימות. אפשר לכתוב Markdown. ריק: ללא תוספת.', 3 );
		self::toggle( $s, 'llms.only_lang', 'משמיט עמודים בשפות אחרות, לפי Polylang או WPML. באתר בעברית מושמטים גם פריטים בלי אף מילה בעברית בכותרת, ולכן בחנות עם שמות מוצרים באנגלית כדאי להשאיר כבוי.' );
		foreach ( array( 'sections', 'items' ) as $k ) {
			echo '<input type="hidden" id="ar-llms-' . esc_attr( $k ) . '" name="ar[llms][' . esc_attr( $k ) . ']" value="' . esc_attr( (string) wp_json_encode( (object) $l[ $k ], JSON_UNESCAPED_UNICODE ) ) . '">';
		}
		echo '<h3>אזורים ועמודים</h3><p>מסמנים מה להציג, ולוחצים על "עמודים" כדי לערוך כותרת ותיאור או להוציא עמוד מהקובץ.</p><div id="ar-llms-ui" aria-live="polite"><p>טוען...</p></div>';
		echo '<p><button type="button" class="button" id="ar-llms-preview">תצוגה מקדימה של הקובץ</button> <span class="description">מציג גם שינויים שעוד לא נשמרו.</span></p><pre id="ar-llms-out" class="ar-pre" dir="auto" hidden></pre></section>';
	}

	private static function tab_checks() {
		$on   = Settings::raw()['features']['negotiation'];
		$last = get_option( 'ar_last_check' );
		echo '<section class="ar-panel" data-panel="checks"><h2>בדיקות</h2><p>הבדיקות רצות מהדפדפן שלך כגולש לא מחובר, ולכן עוברות דרך כל שכבות המטמון.</p>';
		echo '<p><button type="button" class="button button-primary" id="ar-check">בדיקה עכשיו</button></p><div id="ar-check-out" aria-live="polite"></div>';

		echo '<h3>הגשת Markdown לפי Accept</h3><p>מצב: <strong>' . ( $on ? 'פעיל' : 'כבוי' ) . '</strong>. היכולת הזו מגישה Markdown מאותה כתובת של העמוד. אם שירות מטמון שומר את התגובה, גולשים יקבלו טקסט במקום אתר, ולכן היא מופעלת רק אחרי בדיקה.</p>';
		if ( $on ) {
			if ( is_array( $last ) ) {
				echo '<p>בדיקה תקופתית אחרונה: ' . esc_html( wp_date( 'd.m.Y H:i', $last['time'] ) ) . ', ' . (int) $last['seen'] . ' עמודים, ' . ( $last['bad'] ? 'נמצאה בעיה' : 'תקין' ) . '. ' . ( Env::cloudflare() && ! $last['cf'] ? 'הבדיקה מהשרת לא עוברת דרך Cloudflare, ולכן כדאי להריץ מדי פעם גם את הבדיקה מהדפדפן.' : '' ) . '</p>';
			}
			echo '<p><button type="button" class="button" id="ar-neg-off">כיבוי</button></p>';
		} elseif ( is_live() ) {
			if ( Env::cloudflare() ) {
				echo '<p>ב-Cloudflare צריך להיות חוק Cache Rule אחרון בסדר, עם Bypass cache והביטוי:</p><p><code dir="ltr">any(http.request.headers["accept"][*] contains "text/markdown")</code></p><p><label><input type="checkbox" id="ar-ack"> וידאתי שהחוק קיים, פעיל ואחרון בסדר.</label></p>';
			}
			echo '<p><button type="button" class="button" id="ar-neg-on">בדיקת בטיחות והפעלה</button></p>';
		} else {
			echo '<p>אפשר להפעיל רק אחרי שהתוסף נכנס לפעולה באתר.</p>';
		}
		echo '<div id="ar-neg-out" aria-live="polite"></div>';

		echo '<h3>ניקוי מטמון אחרי שינוי הגדרות</h3><p>מטמון WP Rocket מתנקה לבד. אם האתר מאחורי Cloudflare, מנקים שם את הכתובות האלה (Caching, ואז Custom Purge):</p>';
		$urls = array( home_url( '/' ) );
		foreach ( array( 'agents_md' => array( '/agents.md', '/llms.md' ), 'skill' => array( Outputs::skill_path(), '/.well-known/agent-skills/index.json' ), 'ai_catalog' => array( '/.well-known/ai-catalog.json', '/.well-known/ard.json' ), 'api_docs' => array( '/docs/api', '/.well-known/api-catalog' ), 'md_urls' => array( '/index.md' ), 'llms' => array( '/llms.txt' ) ) as $cap => $list ) {
			if ( Env::on( $cap ) ) {
				$urls = array_merge( $urls, array_map( 'home_url', $list ) );
			}
		}
		echo '<textarea readonly dir="ltr" class="code ar-urls" rows="' . count( $urls ) . '" aria-label="כתובות לניקוי">' . esc_textarea( implode( "\n", $urls ) ) . '</textarea><p>פרטי הקשר מופיעים גם בסוף כל דף .md ובכלי ה-WebMCP שבכל עמוד. אחרי שינוי שלהם עדיף ניקוי מלא.</p>';
		if ( Env::cloudflare_plugin() ) {
			self::button_form( 'purge_cf', 'ניקוי דרך התוסף של Cloudflare' );
		}
		echo '</section>';
	}

	private static function tab_data() {
		echo '<section class="ar-panel" data-panel="data"><h2>גיבוי והיסטוריה</h2><h3>קובץ הגדרות</h3>';
		if ( Settings::exists() ) {
			echo '<p><a class="button" href="' . esc_url( self::nonce_url( 'export' ) ) . '">ייצוא לקובץ JSON</a></p>';
		}
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( self::NONCE, '_wpnonce', false );
		echo '<input type="hidden" name="ar_do" value="import_file"><label>ייבוא מקובץ: <input type="file" name="ar_file" accept=".json,application/json" required></label> <button class="button">תצוגה מקדימה</button></form>';
		echo '<h3>גרסאות קודמות</h3>';
		$h = Settings::history();
		if ( ! $h ) {
			echo '<p>עדיין אין גרסאות קודמות. לפני כל שמירה נשמר כאן המצב שקדם לה, עד ' . (int) Settings::KEEP . ' גרסאות.</p></section>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>נשמר בתאריך</th><th>השינוי שבא אחריו</th><th>משתמש</th><th>שחזור</th></tr></thead><tbody>';
		foreach ( $h as $i => $r ) {
			echo '<tr><td>' . esc_html( wp_date( 'd.m.Y H:i', $r['time'] ) ) . '</td><td>' . esc_html( $r['note'] ) . '</td><td>' . esc_html( $r['user'] ? $r['user'] : 'אוטומטי' ) . '</td><td>';
			self::button_form( 'restore', 'שחזור', 'button', array( 'ar_i' => $i, 'ar_t' => $r['time'] ) );
			echo '</td></tr>';
		}
		echo '</tbody></table></section>';
	}
}
