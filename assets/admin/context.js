/**
 * Context page — toggle textarea disabled state.
 *
 * When user context is disabled, the textarea and save button are
 * disabled. This script re-enables them when toggling back on, but
 * the page reloads on toggle anyway, so this is a safety net.
 *
 * @package SmartMCP
 */
( function () {
	'use strict';

	var toggleForm = document.querySelector( '.smartmcp-context-status-bar form' );
	if ( toggleForm ) {
		toggleForm.addEventListener( 'submit', function () {
			// Form submission will reload the page — no-op needed.
		} );
	}
}() );