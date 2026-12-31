/**
 * Material-3 Split Settlement Dialog (Cash presets, smart split, dynamic UPI QR, WhatsApp phone).
 */
import { useEffect, useMemo, useState } from '@wordpress/element';
import hooks from '../lib/hooks';
import UpiQr, { buildUpiUri } from './UpiQr';

const DEFAULT_MODES = [
	{ id: 'cash', label: 'Cash' },
	{ id: 'upi', label: 'UPI QR' },
	{ id: 'card', label: 'Card' },
	{ id: 'online', label: 'Online' },
];

export default function SettleModal( {
	order,
	settings,
	onConfirm,
	onClose,
	submitting,
} ) {
	const currency = settings?.currency_symbol || '₹';
	const total = Number( order?.grand_total || 0 );

	const modes = useMemo(
		() => hooks.applyFilters( 'restroflow.pos.payment_modes', DEFAULT_MODES ),
		[]
	);

	const [ rows, setRows ] = useState( [
		{ mode: 'cash', amount: total.toFixed( 2 ), ref: '' },
	] );
	const [ customerPhone, setCustomerPhone ] = useState(
		order?.customer_phone || ''
	);
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		const onKey = ( e ) => {
			if ( e.key === 'Escape' && ! submitting ) {
				onClose();
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	}, [ onClose, submitting ] );

	const paidTotal = rows.reduce(
		( sum, r ) => sum + ( parseFloat( r.amount ) || 0 ),
		0
	);
	const remaining = Math.max( 0, +( total - paidTotal ).toFixed( 2 ) );
	const changeDue = Math.max( 0, +( paidTotal - total ).toFixed( 2 ) );
	const pct = total > 0 ? Math.min( 100, ( paidTotal / total ) * 100 ) : 100;

	const upiRow = rows.find( ( r ) => r.mode === 'upi' );
	const upiAmount = upiRow ? parseFloat( upiRow.amount ) || 0 : 0;
	const showUpiQr = Boolean( upiRow ) && upiAmount > 0;

	const upiUri = useMemo(
		() =>
			buildUpiUri( {
				upiId: settings?.upi_id || 'store@upi',
				storeName: settings?.store_name || 'RestroFlow POS',
				amount: upiAmount,
				orderNumber: order?.order_number || order?.id || '',
			} ),
		[ settings?.upi_id, settings?.store_name, upiAmount, order ]
	);

	const updateRow = ( index, patch ) => {
		setRows( ( prev ) =>
			prev.map( ( row, idx ) =>
				idx === index ? { ...row, ...patch } : row
			)
		);
		setError( '' );
	};

	const addSplit = ( mode ) => {
		setError( '' );
		if ( remaining > 0.01 ) {
			setRows( ( prev ) => [
				...prev,
				{ mode, amount: remaining.toFixed( 2 ), ref: '' },
			] );
			return;
		}
		// Smart split: if already fully allocated in 1 row, split evenly so the user immediately sees both modes & QR.
		if ( rows.length === 1 && total > 0 ) {
			const firstHalf = Math.floor( total / 2 );
			const secondHalf = +( total - firstHalf ).toFixed( 2 );
			setRows( [
				{ ...rows[ 0 ], amount: firstHalf.toFixed( 2 ) },
				{ mode, amount: secondHalf.toFixed( 2 ), ref: '' },
			] );
			return;
		}
		setRows( ( prev ) => [ ...prev, { mode, amount: '0.00', ref: '' } ] );
	};

	const removeRow = ( index ) => {
		if ( rows.length <= 1 ) {
			return;
		}
		setRows( ( prev ) => prev.filter( ( _, idx ) => idx !== index ) );
		setError( '' );
	};

	const applyCashPreset = ( amount ) => {
		setError( '' );
		const idx = rows.findIndex( ( r ) => r.mode === 'cash' );
		if ( idx >= 0 ) {
			updateRow( idx, { amount: Number( amount ).toFixed( 2 ) } );
		} else {
			setRows( ( prev ) => [
				{ mode: 'cash', amount: Number( amount ).toFixed( 2 ), ref: '' },
				...prev,
			] );
		}
	};

	const handleSubmit = ( e ) => {
		if ( e ) {
			e.preventDefault();
		}
		const normalized = rows
			.map( ( r ) => ( {
				mode: r.mode,
				amount: parseFloat( r.amount ) || 0,
				ref: r.ref || '',
			} ) )
			.filter( ( r ) => r.amount > 0 );

		const sum = normalized.reduce( ( s, r ) => s + r.amount, 0 );
		if ( sum + 0.01 < total ) {
			setError(
				`Short by ${ currency }${ ( total - sum ).toFixed( 2 ) }. Add the remaining balance to settle.`
			);
			return;
		}

		onConfirm( normalized, customerPhone.trim() );
	};

	return (
		<div
			className="rf-dialog-backdrop"
			role="dialog"
			aria-modal="true"
			aria-label={ `Settle Bill — Order #${ order?.order_number || order?.id }` }
			onClick={ () => ! submitting && onClose() }
		>
			<form
				className="rf-dialog-card rf-settle-modal"
				onSubmit={ handleSubmit }
				onClick={ ( e ) => e.stopPropagation() }
			>
				<div className="rf-dialog-head">
					<div>
						<h3 className="rf-dialog-title">
							{ `Settle Bill · #${ order?.order_number || order?.id }` }
						</h3>
						<p className="rf-dialog-subtitle">
							{ order?.table_name
								? `Table ${ order.table_name }`
								: order?.token_number || 'Direct Order' }
						</p>
					</div>
					<button
						type="button"
						className="rf-icon-btn"
						onClick={ onClose }
						aria-label="Close"
						disabled={ submitting }
					>
						×
					</button>
				</div>

				<div className="rf-dialog-body">
					<div className="rf-settle-hero">
						<div>
							<div className="rf-settle-label">Total Payable</div>
							<div className="rf-settle-amount rf-tabular">
								{ `${ currency }${ total.toFixed( 2 ) }` }
							</div>
						</div>
						<div className="rf-settle-status">
							{ changeDue > 0 ? (
								<span className="rf-badge rf-badge-success rf-tabular">
									{ `Change: ${ currency }${ changeDue.toFixed( 2 ) }` }
								</span>
							) : remaining > 0 ? (
								<span className="rf-badge rf-badge-danger rf-tabular">
									{ `Remaining: ${ currency }${ remaining.toFixed( 2 ) }` }
								</span>
							) : (
								<span className="rf-badge rf-badge-success">
									Exact Amount
								</span>
							) }
						</div>
					</div>

					<div className="rf-progress-track" aria-hidden="true">
						<div
							className={ `rf-progress-fill${
								remaining <= 0.01 ? ' is-complete' : ''
							}` }
							style={ { width: `${ pct }%` } }
						/>
					</div>

					<div className="rf-preset-row">
						<span className="rf-field-label">Quick Cash:</span>
						{ [
							{ label: 'Exact', amount: total },
							{ label: `${ currency }500`, amount: 500 },
							{ label: `${ currency }1000`, amount: 1000 },
							{ label: `${ currency }2000`, amount: 2000 },
						].map( ( preset ) => (
							<button
								key={ preset.label }
								type="button"
								className="rf-chip-btn"
								onClick={ () => applyCashPreset( preset.amount ) }
							>
								{ preset.label }
							</button>
						) ) }
					</div>

					<div className="rf-payment-list">
						{ rows.map( ( row, index ) => (
							<div
								key={ `${ row.mode }-${ index }` }
								className="rf-payment-row"
							>
								<select
									aria-label={ `Payment mode ${ index + 1 }` }
									value={ row.mode }
									onChange={ ( e ) =>
										updateRow( index, { mode: e.target.value } )
									}
									className="rf-input rf-select"
								>
									{ modes.map( ( m ) => (
										<option key={ m.id } value={ m.id }>
											{ m.label }
										</option>
									) ) }
								</select>
								<input
									type="number"
									step="0.01"
									min="0"
									aria-label={ `Amount ${ index + 1 }` }
									placeholder="Amount"
									value={ row.amount }
									onChange={ ( e ) =>
										updateRow( index, { amount: e.target.value } )
									}
									className="rf-input rf-tabular"
								/>
								<input
									type="text"
									aria-label={ `Reference ${ index + 1 }` }
									placeholder="UTR / Ref / Last 4"
									value={ row.ref }
									onChange={ ( e ) =>
										updateRow( index, { ref: e.target.value } )
									}
									className="rf-input"
								/>
								{ rows.length > 1 && (
									<button
										type="button"
										className="rf-icon-btn rf-icon-btn-danger"
										onClick={ () => removeRow( index ) }
										aria-label="Remove payment row"
									>
										×
									</button>
								) }
							</div>
						) ) }
					</div>

					<div className="rf-preset-row">
						<span className="rf-field-label">Split with:</span>
						{ modes.map( ( m ) => (
							<button
								key={ m.id }
								type="button"
								className="rf-chip-btn rf-chip-btn-add"
								onClick={ () => addSplit( m.id ) }
							>
								{ `+ Split ${ m.label }` }
							</button>
						) ) }
					</div>

					{ showUpiQr && <UpiQr uri={ upiUri } size={ 152 } /> }

					<div className="rf-wa-phone-box">
						<label className="rf-field-label" htmlFor="rf-wa-phone">
							Customer WhatsApp (optional for receipt link)
						</label>
						<input
							id="rf-wa-phone"
							type="tel"
							placeholder="e.g. 9876543210"
							value={ customerPhone }
							onChange={ ( e ) => setCustomerPhone( e.target.value ) }
							className="rf-input"
						/>
					</div>

					{ error && (
						<div className="rf-alert rf-alert-error" role="alert">
							{ error }
						</div>
					) }
				</div>

				<div className="rf-dialog-foot">
					<button
						type="button"
						className="rf-btn rf-btn-outline"
						onClick={ onClose }
						disabled={ submitting }
					>
						Cancel
					</button>
					<button
						type="submit"
						className="rf-btn rf-btn-success"
						disabled={ submitting }
					>
						{ submitting
							? 'Settling Order...'
							: `Confirm & Settle (${ currency }${ total.toFixed( 2 ) })` }
					</button>
				</div>
			</form>
		</div>
	);
}
