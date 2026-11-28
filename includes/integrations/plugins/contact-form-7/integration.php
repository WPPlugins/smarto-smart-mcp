<?php
/**
 * Contact Form 7 integration manifest.
 *
 * @package SmartMCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'        => 'Contact Form 7',
	'constant'     => 'WPCF7_VERSION',
	'tested_up_to' => '6.2.6',
	'tools'        => array( 'class-contact-form-7-tool.php' => '\SmartMCP\Integrations\Contact_Form_7_Tool' ),
);
