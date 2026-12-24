<?php
/**
 * Plugin Name:       Agent Ready
 * Plugin URI:        https://www.lorca.co.il
 * Description:       מכין את האתר לסוכני AI: גרסאות Markdown לדפים, agents.md, Agent Skill, קטלוגים, כותרות Link, כלי WebMCP לקריאה בלבד ונתונים מובנים. כל נתוני האתר נשמרים במסך ההגדרות ולא בקוד.
 * Version:           3.1.4
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Lorca Digital
 * Author URI:        https://www.lorca.co.il
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/yoav-lorca/agent-ready
 */

namespace Lorca\AgentReady;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '3.1.4';
const REPO    = 'yoav-lorca/agent-ready';
const FILE    = __FILE__;

foreach ( array( 'settings', 'env', 'markdown', 'outputs', 'llms', 'front', 'sync', 'guard', 'legacy', 'updater', 'admin' ) as $lorca_ar_part ) {
	require_once __DIR__ . '/includes/' . $lorca_ar_part . '.php';
}
unset( $lorca_ar_part );

/**
 * The plugin affects visitors only when settings were saved AND no older
 * Agent Ready version is running. Until then it waits ("standby").
 */
function is_live() {
	return Settings::exists() && ! Legacy::active();
}

add_action(
	'plugins_loaded',
	function () {
		Front::init();
		Llms::init();
		Guard::init();
		Updater::init();
		if ( is_admin() ) {
			Sync::init();
			Admin::init();
		}
	},
	20
);

register_deactivation_hook( __FILE__, array( Sync::class, 'cleanup' ) );
