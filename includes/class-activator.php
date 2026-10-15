<?php
/**
 * Fired during plugin activation.
 *
 * @package SmartMCP
 */

namespace SmartMCP;

use SmartMCP\Db\Schema;
use SmartMCP\Settings\Settings;

/**
 * Runs on plugin activation: creates the database schema
 * and seeds default options.
 */
class Activator {

	/**
	 * Activate the plugin.
	 */
	public static function activate(): void {
		// Create/upgrade the database schema.
		Schema::get_instance()->maybe_upgrade();

		// Seed default settings.
		Settings::get_instance()->install_defaults();

		// Show the Getting Started wizard after every activation.
		set_transient( 'smartmcp_onboarding_redirect', 1, 60 );
	}
}
