<?php
/**
 * WPForms hooks, loaded while WPForms is active.
 *
 * @package SmartMCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'smartmcp_undo_user_can', 'smartmcp_wpforms_undo_user_can', 10, 4 );

/**
 * WPForms turns off WordPress' capability mapping for its forms, so undo asks
 * WPForms itself whether the user may edit or delete the form.
 *
 * @param bool    $can     What WordPress says.
 * @param WP_User $user    User.
 * @param string  $cap     edit_post or delete_post.
 * @param int     $post_id Post id.
 */
function smartmcp_wpforms_undo_user_can( $can, $user, $cap, $post_id ) {
	if ( $can || 'wpforms' !== get_post_type( $post_id ) || ! function_exists( 'wpforms_current_user_can' ) ) {
		return $can;
	}
	$previous = get_current_user_id();
	wp_set_current_user( $user->ID );
	try {
		return wpforms_current_user_can( 'delete_post' === $cap ? 'delete_form_single' : 'edit_form_single', (int) $post_id );
	} finally {
		wp_set_current_user( $previous );
	}
}
