<?php
namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Protects visitors from receiving Markdown out of a shared cache. */
class Guard {

	const HOOK = 'ar_poison_check';

	public static function init() {
		add_filter(
			'cron_schedules',
			function ( $s ) {
				$s['ar_six_hours'] = array(
					'interval' => 6 * HOUR_IN_SECONDS,
					'display'  => 'Every 6 hours (Agent Ready)',
				);
				return $s;
			}
		);
		add_action( self::HOOK, array( __CLASS__, 'check' ) );
	}

	public static function schedule() {
		$on = is_live() && Settings::raw()['features']['negotiation'];
		if ( $on && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'ar_six_hours', self::HOOK );
		} elseif ( ! $on ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	private static function get( $url, $accept, $token = '' ) {
		$h = array( 'Accept' => $accept );
		if ( $token ) {
			$h['X-Agent-Ready-Token'] = $token;
		}
		$r = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'headers'    => $h,
				'user-agent' => 'Mozilla/5.0 (compatible; AgentReadyCheck/' . VERSION . ')',
			)
		);
		if ( is_wp_error( $r ) ) {
			return null;
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $r ),
			'type'   => (string) wp_remote_retrieve_header( $r, 'content-type' ),
			'cf'     => strtoupper( (string) wp_remote_retrieve_header( $r, 'cf-cache-status' ) ),
		);
	}

	/** Cron: does any normal page come back as Markdown? */
	public static function check() {
		if ( ! is_live() || ! Settings::raw()['features']['negotiation'] ) {
			return;
		}
		$bad  = array();
		$seen = 0;
		$cf   = false;
		foreach ( Env::samples() as $url ) {
			$r = self::get( $url, 'text/html,application/xhtml+xml,*/*;q=0.8' );
			if ( $r ) {
				++$seen;
				$cf = $cf || '' !== $r['cf'];
				if ( false !== strpos( $r['type'], 'markdown' ) ) {
					$bad[] = $url;
				}
			}
		}
		update_option(
			'ar_last_check',
			array(
				'time' => time(),
				'seen' => $seen,
				'cf'   => $cf,
				'bad'  => $bad,
			),
			false
		);
		if ( $bad ) {
			self::disable( 'הבדיקה התקופתית מצאה עמודים שהוגשו לגולשים כ-Markdown: ' . implode( ' , ', $bad ) );
		}
	}

	/**
	 * Server-side half of the probe. The browser half (assets/admin.js) already ran through
	 * the real public route. This one can only veto. Returns '' or a Hebrew reason.
	 */
	public static function veto() {
		$token = Front::make_token();
		foreach ( Env::samples() as $url ) {
			$u  = add_query_arg( 'ar_check', wp_generate_password( 12, false ), $url );
			$md = self::get( $u, 'text/markdown', $token );
			$ht = self::get( $u, 'text/html' );
			if ( $ht && false !== strpos( $ht['type'], 'markdown' ) ) {
				return 'אחרי בקשת Markdown, בקשת HTML קיבלה Markdown מהמטמון. צריך להוסיף ב-Cloudflare חוק שעוקף את המטמון.';
			}
			if ( $md && '' !== $md['cf'] && ! in_array( $md['cf'], array( 'DYNAMIC', 'BYPASS' ), true ) ) {
				return 'מערכת Cloudflare שומרת תגובות Markdown במטמון (מצב ' . $md['cf'] . '). צריך להוסיף חוק עקיפה אחרון בסדר.';
			}
		}
		return '';
	}

	private static function set( $on, $note ) {
		$s                            = Settings::raw();
		$s['features']['negotiation'] = $on;
		Settings::save( $s, $note );
		self::schedule();
		Sync::purge();
	}

	public static function enable() {
		delete_option( 'ar_alert' );
		self::set( true, 'הפעלת Markdown לפי Accept' );
	}

	public static function disable( $why = '' ) {
		self::set( false, 'כיבוי Markdown לפי Accept' );
		if ( $why ) {
			$text = $why . "\n\nהתוסף כיבה את ההגשה וניקה את WP Rocket אם הוא מותקן. צריך לנקות עכשיו גם את המטמון של Cloudflare או של השרת, אחרת גולשים עלולים להמשיך לקבל את העותק השמור.";
			update_option( 'ar_alert', array( 'time' => time(), 'text' => $text ), false );
			$to = Settings::raw()['alert_email'];
			wp_mail( $to ? $to : get_option( 'admin_email' ), 'התראת Agent Ready באתר ' . wp_parse_url( home_url(), PHP_URL_HOST ), $text . "\n\nמסך ההגדרות: " . admin_url( 'options-general.php?page=agent-ready' ) );
		}
	}
}
