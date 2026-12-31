/**
 * Global keyboard shortcuts hook for the /pos/ terminal.
 * - `/`     : focus dish search
 * - `F2`    : fire Delta KOT
 * - `F4`    : print proforma bill
 * - `F8`    : open Settle modal
 * - `Enter` : confirm active modal
 */
import { useEffect } from '@wordpress/element';

export function usePosShortcuts( handlers ) {
	useEffect( () => {
		const onKeyDown = ( event ) => {
			const target = event.target;
			const isTyping =
				target &&
				( target.tagName === 'INPUT' ||
					target.tagName === 'TEXTAREA' ||
					target.isContentEditable );

			if ( event.key === '/' && ! isTyping ) {
				event.preventDefault();
				handlers.onFocusSearch?.();
				return;
			}

			if ( event.key === 'F2' ) {
				event.preventDefault();
				handlers.onKot?.();
				return;
			}

			if ( event.key === 'F4' ) {
				event.preventDefault();
				handlers.onBill?.();
				return;
			}

			if ( event.key === 'F8' ) {
				event.preventDefault();
				handlers.onSettle?.();
				return;
			}

			if ( event.key === 'Enter' && handlers.modalOpen && ! isTyping ) {
				event.preventDefault();
				handlers.onConfirm?.();
			}
		};

		window.addEventListener( 'keydown', onKeyDown );
		return () => window.removeEventListener( 'keydown', onKeyDown );
	}, [ handlers ] );
}
