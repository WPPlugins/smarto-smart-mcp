<?php
/**
 * WP Rocket cache integration manifest.
 *
 * @package SmartMCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'         => 'WP Rocket',
	'constant'      => 'WP_ROCKET_VERSION',
	'tested_up_to'  => '3.24.2',
	'adapter'       => array( 'class-wp-rocket-adapter.php' => '\SmartMCP\Integrations\Wp_Rocket_Adapter' ),
	'settings_tool' => 'wp_rocket',
);
