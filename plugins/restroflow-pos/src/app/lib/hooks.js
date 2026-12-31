/**
 * WordPress hooks bridge exposed on window.restroflow.hooks.
 *
 * Supported extension points:
 * - restroflow.pos.payment_modes
 * - restroflow.pos.cart_actions
 * - restroflow.admin.settings_tabs
 * - restroflow.kds.ticket_meta
 */
import { createHooks } from '@wordpress/hooks';

const hooks = createHooks();

if ( typeof window !== 'undefined' ) {
	window.restroflow = window.restroflow || {};
	window.restroflow.hooks = hooks;
}

export default hooks;
