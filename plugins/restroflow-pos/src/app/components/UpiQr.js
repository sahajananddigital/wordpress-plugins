/**
 * Dynamic UPI QR code component built with qrcode package.
 */
import { useEffect, useState } from '@wordpress/element';
import QRCode from 'qrcode';

export function buildUpiUri( { upiId, storeName, amount, orderNumber } ) {
	const params = new URLSearchParams( {
		pa: upiId || 'merchant@upi',
		pn: storeName || 'RestroFlow POS',
		am: Number( Math.max( 0, amount ) ).toFixed( 2 ),
		tr: String( orderNumber || '' ),
		cu: 'INR',
	} );
	return `upi://pay?${ params.toString() }`;
}

export default function UpiQr( { uri, size = 168 } ) {
	const [ dataUrl, setDataUrl ] = useState( '' );

	useEffect( () => {
		let cancelled = false;
		if ( ! uri ) {
			setDataUrl( '' );
			return undefined;
		}
		QRCode.toDataURL( uri, { width: size, margin: 1 } )
			.then( ( url ) => {
				if ( ! cancelled ) {
					setDataUrl( url );
				}
			} )
			.catch( () => {
				if ( ! cancelled ) {
					setDataUrl( '' );
				}
			} );
		return () => {
			cancelled = true;
		};
	}, [ uri, size ] );

	if ( ! uri ) {
		return null;
	}

	return (
		<div className="rf-upi-qr" data-upi-uri={ uri }>
			{ dataUrl ? (
				<img
					src={ dataUrl }
					width={ size }
					height={ size }
					alt="UPI QR Code"
				/>
			) : (
				<div className="rf-upi-qr__placeholder">{ uri }</div>
			) }
			<p className="rf-upi-qr__caption">{ uri }</p>
		</div>
	);
}
