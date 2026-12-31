/**
 * Thin REST API client with X-WP-Nonce authentication.
 */
export function getConfig() {
	return typeof window !== 'undefined' && window.restroflowConfig
		? window.restroflowConfig
		: {
				restUrl: '/wp-json/restroflow/v1/',
				nonce: '',
				settings: { currency_symbol: '₹', kds_poll_seconds: 4 },
				user: { canSettle: false, canDiscount: false, canPrintBill: false },
		  };
}

export async function apiRequest( path, options = {} ) {
	const config = getConfig();
	const url = `${ config.restUrl.replace( /\/$/, '' ) }/${ path.replace( /^\//, '' ) }`;
	const headers = {
		'Content-Type': 'application/json',
		'X-WP-Nonce': config.nonce || '',
		...( options.headers || {} ),
	};

	const response = await window.fetch( url, {
		...options,
		credentials: 'same-origin',
		headers,
	} );

	const data = await response.json().catch( () => ( {} ) );
	if ( ! response.ok ) {
		const message = data?.message || `Request failed (${ response.status })`;
		const error = new Error( message );
		error.status = response.status;
		error.data = data;
		throw error;
	}

	return data;
}
