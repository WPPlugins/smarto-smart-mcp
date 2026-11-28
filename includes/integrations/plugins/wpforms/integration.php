<?php
/**
 * WPForms integration manifest (Lite and Pro).
 *
 * @package SmartMCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'        => 'WPForms',
	'constant'     => 'WPFORMS_VERSION',
	'tested_up_to' => '2.0.5.2',
	'tools'        => array( 'class-wpforms-tool.php' => '\SmartMCP\Integrations\Wpforms_Tool' ),
	'hooks'        => 'hooks.php',
);
