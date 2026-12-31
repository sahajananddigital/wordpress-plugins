/**
 * Sales & Item-Wise Reports Tab (Date range, Cash vs Online collection, Items Sold, CSV export).
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { apiRequest } from '../lib/api';

function formatDateLocal( date ) {
	const y = date.getFullYear();
	const m = String( date.getMonth() + 1 ).padStart( 2, '0' );
	const d = String( date.getDate() ).padStart( 2, '0' );
	return `${ y }-${ m }-${ d }`;
}

function getPresetRange( preset ) {
	const now = new Date();
	const today = formatDateLocal( now );
	if ( preset === 'yesterday' ) {
		const y = new Date( now );
		y.setDate( y.getDate() - 1 );
		const str = formatDateLocal( y );
		return { start: str, end: str };
	}
	if ( preset === '7d' ) {
		const d = new Date( now );
		d.setDate( d.getDate() - 6 );
		return { start: formatDateLocal( d ), end: today };
	}
	if ( preset === 'month' ) {
		const m = new Date( now.getFullYear(), now.getMonth(), 1 );
		return { start: formatDateLocal( m ), end: today };
	}
	return { start: today, end: today };
}

function csvSafe( value ) {
	let str = String( value ?? '' );
	if ( /^[=+\-@\t\r]/.test( str ) ) {
		str = `'${ str }`;
	}
	return `"${ str.replace( /"/g, '""' ) }"`;
}

function downloadCsv( rows, currency, startDate, endDate ) {
	const header = [ 'Item Name', 'Qty Sold', 'Avg Price', `Revenue (${ currency })` ];
	const body = rows.map( ( r ) => [
		csvSafe( r.name || '' ),
		Number( r.qty || 0 ),
		Number( r.avg_price || 0 ).toFixed( 2 ),
		Number( r.total || 0 ).toFixed( 2 ),
	] );
	const csv = [ header.join( ',' ), ...body.map( ( line ) => line.join( ',' ) ) ].join( '\n' );
	const blob = new window.Blob( [ csv ], { type: 'text/csv;charset=utf-8;' } );
	const url = window.URL.createObjectURL( blob );
	const a = document.createElement( 'a' );
	a.href = url;
	a.download = `restroflow-sales-${ startDate }-to-${ endDate }.csv`;
	document.body.appendChild( a );
	a.click();
	document.body.removeChild( a );
	window.URL.revokeObjectURL( url );
}

export default function ReportsTab( { currency = '₹' } ) {
	const initial = getPresetRange( 'today' );
	const [ startDate, setStartDate ] = useState( initial.start );
	const [ endDate, setEndDate ] = useState( initial.end );
	const [ activePreset, setActivePreset ] = useState( 'today' );
	const [ itemKey, setItemKey ] = useState( '' );
	const [ report, setReport ] = useState( null );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( '' );

	const fetchReport = useCallback( async () => {
		setLoading( true );
		setError( '' );
		try {
			const params = new URLSearchParams( {
				start_date: startDate,
				end_date: endDate,
			} );
			if ( itemKey ) {
				params.set( 'item_key', itemKey );
			}
			const data = await apiRequest( `reports/day-end?${ params.toString() }` );
			setReport( data );
		} catch ( err ) {
			setError( err.message );
		} finally {
			setLoading( false );
		}
	}, [ startDate, endDate, itemKey ] );

	useEffect( () => {
		fetchReport();
	}, [ fetchReport ] );

	const applyPreset = ( preset ) => {
		const range = getPresetRange( preset );
		setActivePreset( preset );
		setStartDate( range.start );
		setEndDate( range.end );
	};

	const modes = report?.by_payment_mode || { cash: 0, upi: 0, card: 0, online: 0 };
	const totalCollected =
		Number( modes.cash || 0 ) +
		Number( modes.upi || 0 ) +
		Number( modes.card || 0 ) +
		Number( modes.online || 0 );
	const itemsSold = report?.items_sold || [];
	const availableItems = report?.available_items || [];
	const orders = report?.orders || [];
	const grossSales = Number( report?.gross_sales || 0 );

	return (
		<div className="rf-reports">
			<div className="rf-report-toolbar">
				<div className="rf-preset-row">
					{ [
						{ id: 'today', label: 'Today' },
						{ id: 'yesterday', label: 'Yesterday' },
						{ id: '7d', label: 'Last 7 Days' },
						{ id: 'month', label: 'This Month' },
					].map( ( p ) => (
						<button
							key={ p.id }
							type="button"
							className={ `rf-chip-btn${ activePreset === p.id ? ' is-selected' : '' }` }
							onClick={ () => applyPreset( p.id ) }
						>
							{ p.label }
						</button>
					) ) }
				</div>

				<div className="rf-report-filters">
					<div className="rf-field">
						<label className="rf-field-title" htmlFor="rf-rep-start">
							From Date
						</label>
						<input
							id="rf-rep-start"
							type="date"
							className="rf-input"
							value={ startDate }
							onChange={ ( e ) => {
								setActivePreset( 'custom' );
								setStartDate( e.target.value );
							} }
						/>
					</div>

					<div className="rf-field">
						<label className="rf-field-title" htmlFor="rf-rep-end">
							To Date
						</label>
						<input
							id="rf-rep-end"
							type="date"
							className="rf-input"
							value={ endDate }
							onChange={ ( e ) => {
								setActivePreset( 'custom' );
								setEndDate( e.target.value );
							} }
						/>
					</div>

					<div className="rf-field">
						<label className="rf-field-title" htmlFor="rf-rep-item">
							Filter by Item
						</label>
						<select
							id="rf-rep-item"
							className="rf-input rf-select"
							value={ itemKey }
							onChange={ ( e ) => setItemKey( e.target.value ) }
						>
							<option value="">All Items</option>
							{ availableItems.map( ( item ) => (
								<option
									key={ item.item_key || `${ item.product_id }-${ item.name }` }
									value={ item.item_key || '' }
								>
									{ item.name }
								</option>
							) ) }
						</select>
					</div>

					<div className="rf-report-actions">
						<button
							type="button"
							className="rf-btn rf-btn-outline rf-btn-sm"
							disabled={ loading }
							onClick={ fetchReport }
						>
							{ loading ? 'Loading...' : 'Refresh' }
						</button>
						<button
							type="button"
							className="rf-btn rf-btn-primary rf-btn-sm"
							disabled={ itemsSold.length === 0 }
							onClick={ () => downloadCsv( itemsSold, currency, startDate, endDate ) }
						>
							Export CSV
						</button>
					</div>
				</div>
			</div>

			{ error && (
				<div className="rf-alert rf-alert-error" role="alert">
					{ error }
				</div>
			) }

			<div className="rf-kpi-grid">
				<div className="rf-kpi-card">
					<span className="rf-kpi-label">Gross Sales</span>
					<strong className="rf-kpi-value rf-tabular">
						{ `${ currency }${ grossSales.toFixed( 2 ) }` }
					</strong>
				</div>
				<div className="rf-kpi-card">
					<span className="rf-kpi-label">Orders Settled</span>
					<strong className="rf-kpi-value rf-tabular">
						{ Number( report?.order_count || 0 ) }
					</strong>
				</div>
				<div className="rf-kpi-card">
					<span className="rf-kpi-label">Items Sold</span>
					<strong className="rf-kpi-value rf-tabular">
						{ Number( report?.total_items_sold || 0 ) }
					</strong>
				</div>
				{ ! itemKey && (
					<>
						<div className="rf-kpi-card rf-kpi-cash">
							<span className="rf-kpi-label">Cash Collection</span>
							<strong className="rf-kpi-value rf-tabular">
								{ `${ currency }${ Number( report?.cash_total || 0 ).toFixed( 2 ) }` }
							</strong>
						</div>
						<div className="rf-kpi-card rf-kpi-online">
							<span className="rf-kpi-label">Online / Digital</span>
							<strong className="rf-kpi-value rf-tabular">
								{ `${ currency }${ Number( report?.online_total || 0 ).toFixed( 2 ) }` }
							</strong>
						</div>
					</>
				) }
			</div>

			{ ! itemKey && (
				<div className="rf-report-section">
					<h3 className="rf-section-title">Collection by Payment Mode</h3>
					<div className="rf-mode-bars">
						{ [
							{ key: 'cash', label: 'Cash', color: '#16a34a' },
							{ key: 'upi', label: 'UPI', color: '#1a73e8' },
							{ key: 'card', label: 'Card', color: '#7c3aed' },
							{ key: 'online', label: 'Online', color: '#d97706' },
						].map( ( row ) => {
							const amt = Number( modes[ row.key ] || 0 );
							const pct = totalCollected > 0 ? ( amt / totalCollected ) * 100 : 0;
							return (
								<div key={ row.key } className="rf-mode-row">
									<div className="rf-mode-head">
										<span className="rf-mode-name">{ row.label }</span>
										<span className="rf-tabular">
											<strong>{ `${ currency }${ amt.toFixed( 2 ) }` }</strong>
											{ `  (${ pct.toFixed( 1 ) }%)` }
										</span>
									</div>
									<div className="rf-progress-track">
										<div
											className="rf-progress-fill"
											style={ {
												width: `${ pct }%`,
												background: row.color,
											} }
										/>
									</div>
								</div>
							);
						} ) }
					</div>
				</div>
			) }

			<div className="rf-report-section">
				<h3 className="rf-section-title">Item-Wise Sales Breakdown</h3>
				<div className="rf-table-wrap">
					<table className="rf-data-table">
						<thead>
							<tr>
								<th>Item</th>
								<th className="rf-num">Qty Sold</th>
								<th className="rf-num">Avg Price</th>
								<th className="rf-num">Revenue</th>
								<th className="rf-num">Share</th>
							</tr>
						</thead>
						<tbody>
							{ itemsSold.map( ( item ) => {
								const share = grossSales > 0 ? ( item.total / grossSales ) * 100 : 0;
								return (
									<tr key={ `${ item.product_id }-${ item.name }` }>
										<td><strong>{ item.name }</strong></td>
										<td className="rf-num rf-tabular">{ item.qty }</td>
										<td className="rf-num rf-tabular">
											{ `${ currency }${ Number( item.avg_price || 0 ).toFixed( 2 ) }` }
										</td>
										<td className="rf-num rf-tabular">
											<strong>{ `${ currency }${ Number( item.total || 0 ).toFixed( 2 ) }` }</strong>
										</td>
										<td className="rf-num rf-tabular">{ `${ share.toFixed( 1 ) }%` }</td>
									</tr>
								);
							} ) }
							{ itemsSold.length === 0 && (
								<tr>
									<td colSpan={ 5 } className="rf-empty-td">
										No settled sales found for the selected date range.
									</td>
								</tr>
							) }
						</tbody>
					</table>
				</div>
			</div>

			<div className="rf-report-section">
				<h3 className="rf-section-title">Settled Orders ({ orders.length })</h3>
				<div className="rf-table-wrap">
					<table className="rf-data-table">
						<thead>
							<tr>
								<th>Bill #</th>
								<th>Date &amp; Time</th>
								<th>Table / Token</th>
								<th>Payment Mode</th>
								<th className="rf-num">Total</th>
							</tr>
						</thead>
						<tbody>
							{ orders.map( ( ord ) => (
								<tr key={ ord.id }>
									<td><strong>{ `#${ ord.order_number }` }</strong></td>
									<td className="rf-tabular">{ ord.date }</td>
									<td>{ ord.table_name || '—' }</td>
									<td>
										<div className="rf-mode-pills">
											{ ( ord.modes || [] ).map( ( m ) => (
												<span key={ m } className="rf-badge rf-badge-neutral">
													{ m.toUpperCase() }
												</span>
											) ) }
										</div>
									</td>
									<td className="rf-num rf-tabular">
										<strong>{ `${ currency }${ Number( ord.total || 0 ).toFixed( 2 ) }` }</strong>
									</td>
								</tr>
							) ) }
							{ orders.length === 0 && (
								<tr>
									<td colSpan={ 5 } className="rf-empty-td">
										No settled orders in this period.
									</td>
								</tr>
							) }
						</tbody>
					</table>
				</div>
			</div>
		</div>
	);
}
