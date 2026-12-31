/**
 * Opens a printable GST thermal receipt in a NEW window/tab so /pos/ never loses context.
 */
function escapeHtml( value ) {
	return String( value ?? '' )
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' )
		.replace( /'/g, '&#39;' );
}

export function buildReceiptDocument( receipt, width = '80mm' ) {
	const currency = receipt.currency || '₹';
	const gst = receipt.gst || {};
	const maxWidth =
		width === '58mm' ? '54mm' : width === 'a4' ? '190mm' : '76mm';

	const rowsHtml = ( receipt.items || [] )
		.map(
			( item ) => `
			<tr>
				<td>${ escapeHtml( item.name ) }</td>
				<td class="right">${ escapeHtml( item.qty ) }</td>
				<td class="right">${ escapeHtml(
					`${ currency }${ Number( item.total ).toFixed( 2 ) }`
				) }</td>
			</tr>`
		)
		.join( '' );

	const safePdfUrl =
		receipt.pdf_url && /^https?:\/\//i.test( String( receipt.pdf_url ) )
			? String( receipt.pdf_url )
			: '';
	const pdfButton = safePdfUrl
		? `<a class="btn btn-secondary" href="${ escapeHtml(
				safePdfUrl
		  ) }" target="_blank" rel="noopener noreferrer">Download PDF</a>`
		: '';

	return `<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title>Bill #${ escapeHtml( receipt.order_number ) } — ${ escapeHtml(
		receipt.store_name || 'RestroFlow POS'
	) }</title>
	<style>
		* { box-sizing: border-box; }
		body {
			margin: 0;
			padding: 16px;
			background: #f1f5f9;
			color: #0f172a;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
		}
		.toolbar {
			max-width: 380px;
			margin: 0 auto 12px;
			display: flex;
			gap: 8px;
			justify-content: center;
			flex-wrap: nowrap;
		}
		.btn {
			padding: 8px 14px;
			border-radius: 8px;
			border: 1px solid #cbd5e1;
			background: #fff;
			color: #0f172a;
			font-size: 13px;
			font-weight: 600;
			text-decoration: none;
			cursor: pointer;
		}
		.btn-primary {
			background: #1a73e8;
			border-color: #1a73e8;
			color: #fff;
		}
		.sheet {
			max-width: ${ maxWidth };
			margin: 0 auto;
			background: #fff;
			padding: 16px;
			border-radius: 8px;
			box-shadow: 0 2px 10px rgba(15, 23, 42, 0.08);
			font-size: 12px;
			line-height: 1.45;
		}
		.center { text-align: center; }
		.right { text-align: right; }
		.sep { border-top: 1px dashed #64748b; margin: 10px 0; }
		table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
		th, td { padding: 4px 0; vertical-align: top; }
		.grand td { font-size: 15px; font-weight: 700; padding-top: 6px; }
		@media print {
			body { background: #fff; padding: 0; }
			.toolbar { display: none !important; }
			.sheet { box-shadow: none; padding: 0; max-width: ${ maxWidth }; }
		}
	</style>
</head>
<body>
	<div class="toolbar">
		<button class="btn btn-primary" onclick="window.print()">Print Receipt</button>
		${ pdfButton }
		<button class="btn" onclick="window.close()">Close</button>
	</div>
	<div class="sheet">
		<div class="center">
			<div style="font-size:16px;font-weight:700;">${ escapeHtml(
				receipt.store_name || 'RestroFlow POS'
			) }</div>
			${
				receipt.store_address
					? `<div>${ escapeHtml( receipt.store_address ) }</div>`
					: ''
			}
			${
				receipt.gstin
					? `<div>GSTIN: ${ escapeHtml( receipt.gstin ) }</div>`
					: ''
			}
		</div>
		<div class="sep"></div>
		<div><strong>Bill #:</strong> ${ escapeHtml( receipt.order_number ) }</div>
		${
			receipt.table_name
				? `<div><strong>Table:</strong> ${ escapeHtml( receipt.table_name ) }</div>`
				: ''
		}
		<div><strong>Date:</strong> ${ escapeHtml( receipt.created_at ) }</div>
		<div class="sep"></div>
		<table>
			<thead>
				<tr>
					<th style="text-align:left;">Item</th>
					<th class="right">Qty</th>
					<th class="right">Amt</th>
				</tr>
			</thead>
			<tbody>${ rowsHtml }</tbody>
		</table>
		<div class="sep"></div>
		<table>
			${
				receipt.gst_enabled !== false &&
				( Number( gst.cgst_rate || 0 ) > 0 || Number( gst.sgst_rate || 0 ) > 0 )
					? `<tr>
						<td>Taxable</td>
						<td class="right">${ escapeHtml(
							`${ currency }${ Number( gst.taxable_amount || 0 ).toFixed( 2 ) }`
						) }</td>
					</tr>
					<tr>
						<td>CGST (${ escapeHtml( gst.cgst_rate ) }%)</td>
						<td class="right">${ escapeHtml(
							`${ currency }${ Number( gst.cgst || 0 ).toFixed( 2 ) }`
						) }</td>
					</tr>
					<tr>
						<td>SGST (${ escapeHtml( gst.sgst_rate ) }%)</td>
						<td class="right">${ escapeHtml(
							`${ currency }${ Number( gst.sgst || 0 ).toFixed( 2 ) }`
						) }</td>
					</tr>`
					: ''
			}
			<tr class="grand">
				<td>Grand Total</td>
				<td class="right">${ escapeHtml(
					`${ currency }${ Number( receipt.grand_total || 0 ).toFixed( 2 ) }`
				) }</td>
			</tr>
		</table>
		<div class="sep"></div>
		<div class="center">Thank you! Visit again.</div>
	</div>
	<script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 180); });</script>
</body>
</html>`;
}

export function openReceiptPopupShell() {
	const win = window.open(
		'',
		'restroflow_bill_print',
		'width=460,height=780,menubar=no,toolbar=no,location=no,status=no'
	);
	if ( win ) {
		win.document.open();
		win.document.write(
			'<!doctype html><html><body style="font-family:sans-serif;padding:24px;text-align:center;color:#475569;">Preparing receipt...</body></html>'
		);
		win.document.close();
	}
	return win;
}

export function writeReceiptToPopup( win, receipt, width = '80mm' ) {
	if ( ! win || win.closed ) {
		return false;
	}
	const html = buildReceiptDocument( receipt, width );
	win.document.open();
	win.document.write( html );
	win.document.close();
	win.focus();
	return true;
}
