<?php
/**
 * W3 Total Cache cache integration manifest.
 *
 * @package SmartMCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'         => 'W3 Total Cache',
	'constant'      => 'W3TC_VERSION',
	'tested_up_to'  => '2.11.1',
	'adapter'       => array( 'class-w3-total-cache-adapter.php' => '\SmartMCP\Integrations\W3_Total_Cache_Adapter' ),
	'settings_tool' => 'w3_total_cache',
);
