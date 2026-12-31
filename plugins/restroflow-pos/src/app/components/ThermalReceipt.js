/**
 * Printable 58mm/80mm Thermal Receipt component.
 */
export default function ThermalReceipt( { receipt, width = '80mm' } ) {
	if ( ! receipt ) {
		return null;
	}

	const currency = receipt.currency || '₹';
	const gst = receipt.gst || {};

	return (
		<div className={ `rf-print-area rf-paper-${ width }` }>
			<div className="rf-receipt-header">
				<strong>{ receipt.store_name }</strong>
				{ receipt.store_address && <div>{ receipt.store_address }</div> }
				{ receipt.gstin && <div>{ `GSTIN: ${ receipt.gstin }` }</div> }
			</div>
			<div className="rf-receipt-meta">
				<div>{ `Bill #: ${ receipt.order_number }` }</div>
				{ receipt.table_name && <div>{ `Table: ${ receipt.table_name }` }</div> }
				<div>{ `Date: ${ receipt.created_at }` }</div>
			</div>
			<hr />
			<table className="rf-receipt-table">
				<thead>
					<tr>
						<th align="left">Item</th>
						<th align="right">Qty</th>
						<th align="right">Amt</th>
					</tr>
				</thead>
				<tbody>
					{ ( receipt.items || [] ).map( ( item, idx ) => (
						<tr key={ idx }>
							<td>{ item.name }</td>
							<td align="right">{ item.qty }</td>
							<td align="right">
								{ `${ currency }${ Number( item.total ).toFixed( 2 ) }` }
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
			<hr />
			<div className="rf-receipt-totals">
				<div>
					<span>Taxable</span>
					<span>{ `${ currency }${ Number( gst.taxable_amount || 0 ).toFixed( 2 ) }` }</span>
				</div>
				<div>
					<span>{ `CGST (${ gst.cgst_rate || 2.5 }%)` }</span>
					<span>{ `${ currency }${ Number( gst.cgst || 0 ).toFixed( 2 ) }` }</span>
				</div>
				<div>
					<span>{ `SGST (${ gst.sgst_rate || 2.5 }%)` }</span>
					<span>{ `${ currency }${ Number( gst.sgst || 0 ).toFixed( 2 ) }` }</span>
				</div>
				<div className="rf-receipt-grand">
					<span>Total</span>
					<span>{ `${ currency }${ Number( receipt.grand_total || 0 ).toFixed( 2 ) }` }</span>
				</div>
			</div>
			<hr />
			<div className="rf-receipt-footer">Thank you! Visit again.</div>
		</div>
	);
}
