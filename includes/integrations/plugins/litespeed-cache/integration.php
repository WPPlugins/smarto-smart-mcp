<?php
/**
 * LiteSpeed Cache cache integration manifest.
 *
 * @package SmartMCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'         => 'LiteSpeed Cache',
	'constant'      => 'LSCWP_V',
	'tested_up_to'  => '7.9.4',
	'adapter'       => array( 'class-litespeed-cache-adapter.php' => '\SmartMCP\Integrations\Litespeed_Cache_Adapter' ),
	'settings_tool' => 'litespeed_cache',
);
