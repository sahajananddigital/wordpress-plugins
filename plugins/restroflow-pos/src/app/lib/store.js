/**
 * Lightweight IndexedDB cache helper for optimistic POS UI updates.
 */
const DB_NAME = 'restroflow_pos_cache';
const STORE_NAME = 'snapshots';

function openDb() {
	return new Promise( ( resolve, reject ) => {
		if ( typeof window === 'undefined' || ! window.indexedDB ) {
			reject( new Error( 'IndexedDB unavailable' ) );
			return;
		}
		const request = window.indexedDB.open( DB_NAME, 1 );
		request.onupgradeneeded = () => {
			if ( ! request.result.objectStoreNames.contains( STORE_NAME ) ) {
				request.result.createObjectStore( STORE_NAME );
			}
		};
		request.onsuccess = () => resolve( request.result );
		request.onerror = () => reject( request.error );
	} );
}

export async function saveSnapshot( key, value ) {
	try {
		const db = await openDb();
		const tx = db.transaction( STORE_NAME, 'readwrite' );
		tx.objectStore( STORE_NAME ).put( value, key );
	} catch {
		// Fail silently if private browsing disables IndexedDB.
	}
}

export async function loadSnapshot( key ) {
	try {
		const db = await openDb();
		return await new Promise( ( resolve ) => {
			const tx = db.transaction( STORE_NAME, 'readonly' );
			const req = tx.objectStore( STORE_NAME ).get( key );
			req.onsuccess = () => resolve( req.result ?? null );
			req.onerror = () => resolve( null );
		} );
	} catch {
		return null;
	}
}
