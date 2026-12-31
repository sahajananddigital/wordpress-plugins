/**
 * RestroFlow POS Admin Settings Screen — clean Material-3 UI (zero unstyled wp-components leakage).
 */
import { useMemo, useState } from '@wordpress/element';
import { apiRequest, getConfig } from '../lib/api';
import hooks from '../lib/hooks';
import MenuTab from './MenuTab';
import ReportsTab from './ReportsTab';

function SwitchField( { id, label, help, checked, onChange } ) {
	return (
		<div className="rf-switch-row">
			<div className="rf-switch-copy">
				<label htmlFor={ id } className="rf-switch-label">
					{ label }
				</label>
				{ help && <p className="rf-field-help">{ help }</p> }
			</div>
			<button
				id={ id }
				type="button"
				role="switch"
				aria-checked={ Boolean( checked ) }
				className={ `rf-switch${ checked ? ' is-on' : '' }` }
				onClick={ () => onChange( ! checked ) }
			>
				<span className="rf-switch-thumb" />
			</button>
		</div>
	);
}

export default function AdminApp() {
	const config = getConfig();
	const [ settings, setSettings ] = useState( config.settings || {} );
	const initialTab =
		typeof window !== 'undefined' && window.location.hash === '#reports'
			? 'reports'
			: typeof window !== 'undefined' && window.location.hash === '#menu'
				? 'menu'
				: 'reports';
	const [ activeTab, setActiveTab ] = useState( initialTab );
	const [ saving, setSaving ] = useState( false );
	const [ checkingUpdate, setCheckingUpdate ] = useState( false );
	const [ updateStatus, setUpdateStatus ] = useState( null );
	const [ status, setStatus ] = useState( null );

	const tabs = useMemo(
		() =>
			hooks.applyFilters( 'restroflow.admin.settings_tabs', [
				{ id: 'reports', label: 'Sales & Reports' },
				{ id: 'menu', label: 'Menu & Categories' },
				{ id: 'store', label: 'Store & GST' },
				{ id: 'whatsapp', label: 'WhatsApp Receipts' },
				{ id: 'hardware', label: 'Printers & KDS' },
			] ),
		[]
	);

	const update = ( key, value ) => {
		setSettings( ( prev ) => ( { ...prev, [ key ]: value } ) );
		setStatus( null );
	};

	const save = async ( e ) => {
		if ( e ) {
			e.preventDefault();
		}
		setSaving( true );
		try {
			const saved = await apiRequest( 'settings', {
				method: 'POST',
				body: JSON.stringify( settings ),
			} );
			setSettings( saved );
			setStatus( { type: 'success', text: 'Settings saved successfully.' } );
		} catch ( err ) {
			setStatus( { type: 'error', text: err.message } );
		} finally {
			setSaving( false );
		}
	};

	const handleCheckUpdates = async () => {
		setCheckingUpdate( true );
		setUpdateStatus( null );
		try {
			const res = await apiRequest( 'updates/check', { method: 'POST' } );
			setUpdateStatus( res );
		} catch ( err ) {
			setUpdateStatus( { error: err.message } );
		} finally {
			setCheckingUpdate( false );
		}
	};

	return (
		<div className="rf-admin-wrap">
			<header className="rf-admin-header">
				<div className="rf-brand-group">
					<span className="rf-brand-mark" aria-hidden="true">RF</span>
					<div>
						<h1 className="rf-admin-title">RestroFlow POS Settings</h1>
						<p className="rf-admin-subtitle">
							WooCommerce HPOS powered restaurant billing, KDS &amp; WhatsApp receipts.
						</p>
					</div>
				</div>
				<div className="rf-topbar-right">
					<button
						type="button"
						className="rf-btn rf-btn-outline rf-btn-sm"
						disabled={ checkingUpdate }
						onClick={ handleCheckUpdates }
					>
						{ checkingUpdate ? 'Checking...' : 'Check for Updates' }
					</button>
					<a href={ config.posUrl || '/pos/' } className="rf-btn rf-btn-primary rf-btn-sm">
						Open POS (/pos/)
					</a>
					<a href={ config.kdsUrl || '/kds/' } className="rf-btn rf-btn-outline rf-btn-sm">
						Open KDS (/kds/)
					</a>
				</div>
			</header>

			{ updateStatus && (
				<div
					className={ `rf-alert ${
						updateStatus.error
							? 'rf-alert-error'
							: updateStatus.has_update
								? 'rf-alert-info'
								: 'rf-alert-success'
					}` }
					style={ { marginBottom: '14px', display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '12px' } }
					role="status"
				>
					<span>
						{ updateStatus.error
							? updateStatus.error
							: updateStatus.has_update
								? `New version v${ updateStatus.latest_version } available (installed: v${ updateStatus.current_version }).`
								: `You are on the latest version (v${ updateStatus.current_version }).` }
					</span>
					{ updateStatus.has_update && (
						<a
							href={ updateStatus.updates_page || '/wp-admin/update-core.php?force-check=1' }
							className="rf-btn rf-btn-primary rf-btn-sm"
						>
							Update Now
						</a>
					) }
				</div>
			) }

			<nav className="rf-admin-tabs" aria-label="Settings sections">
				{ tabs.map( ( tab ) => (
					<button
						key={ tab.id }
						type="button"
						className={ `rf-admin-tab${ activeTab === tab.id ? ' is-active' : '' }` }
						onClick={ () => setActiveTab( tab.id ) }
					>
						{ tab.label }
					</button>
				) ) }
			</nav>

			<div className="rf-admin-card">
				{ activeTab === 'reports' && (
					<ReportsTab currency={ settings.currency_symbol || '₹' } />
				) }

				{ activeTab === 'menu' && (
					<MenuTab currency={ settings.currency_symbol || '₹' } />
				) }

				{ activeTab === 'store' && (
					<div className="rf-admin-fields">
						<div className="rf-field">
							<label className="rf-field-title" htmlFor="rf-store-name">
								Store Name
							</label>
							<input
								id="rf-store-name"
								type="text"
								className="rf-input"
								value={ settings.store_name || '' }
								onChange={ ( e ) => update( 'store_name', e.target.value ) }
							/>
						</div>

						<div className="rf-field">
							<label className="rf-field-title" htmlFor="rf-store-address">
								Store Address
							</label>
							<textarea
								id="rf-store-address"
								rows={ 2 }
								className="rf-input rf-textarea"
								value={ settings.store_address || '' }
								onChange={ ( e ) => update( 'store_address', e.target.value ) }
							/>
						</div>

						<div className="rf-field-grid">
							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-gstin">
									GSTIN
								</label>
								<input
									id="rf-gstin"
									type="text"
									className="rf-input"
									placeholder="22AAAAA0000A1Z5"
									value={ settings.gstin || '' }
									onChange={ ( e ) => update( 'gstin', e.target.value ) }
								/>
							</div>

							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-upi-id">
									Merchant UPI ID (VPA)
								</label>
								<input
									id="rf-upi-id"
									type="text"
									className="rf-input"
									placeholder="restaurant@upi"
									value={ settings.upi_id || '' }
									onChange={ ( e ) => update( 'upi_id', e.target.value ) }
								/>
							</div>
						</div>

						<SwitchField
							id="rf-gst-enabled"
							label="Enable Tax / GST"
							help="When disabled, bills and POS totals skip CGST/SGST tax calculation and display."
							checked={ settings.gst_enabled !== false }
							onChange={ ( v ) => update( 'gst_enabled', v ) }
						/>

						<div className="rf-field-grid">
							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-gst-rate">
									Default GST Rate (%)
								</label>
								<input
									id="rf-gst-rate"
									type="number"
									step="0.1"
									min="0"
									disabled={ settings.gst_enabled === false }
									className="rf-input rf-tabular"
									value={ String( settings.default_gst_rate ?? 5 ) }
									onChange={ ( e ) =>
										update( 'default_gst_rate', parseFloat( e.target.value ) || 0 )
									}
								/>
							</div>

							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-currency">
									Currency Symbol
								</label>
								<input
									id="rf-currency"
									type="text"
									className="rf-input"
									value={ settings.currency_symbol || '₹' }
									onChange={ ( e ) => update( 'currency_symbol', e.target.value ) }
								/>
							</div>
						</div>

						{ settings.gst_enabled !== false && (
							<SwitchField
								id="rf-gst-inclusive"
								label="Prices are GST Inclusive"
								help="Split tax out of menu prices automatically as CGST + SGST."
								checked={ Boolean( settings.gst_inclusive ) }
								onChange={ ( v ) => update( 'gst_inclusive', v ) }
							/>
						) }
					</div>
				) }

				{ activeTab === 'whatsapp' && (
					<div className="rf-admin-fields">
						<SwitchField
							id="rf-wa-enabled"
							label="Enable WhatsApp Receipts"
							help="Generate a signed public bill link and WhatsApp share URL after every settled order."
							checked={ Boolean( settings.whatsapp_enabled ) }
							onChange={ ( v ) => update( 'whatsapp_enabled', v ) }
						/>

						<div className="rf-field">
							<label className="rf-field-title" htmlFor="rf-wa-mode">
								Delivery Mode
							</label>
							<select
								id="rf-wa-mode"
								className="rf-input rf-select"
								value={ settings.whatsapp_mode || 'wa_me' }
								onChange={ ( e ) => update( 'whatsapp_mode', e.target.value ) }
							>
								<option value="wa_me">One-Tap wa.me Share Link (Zero API cost)</option>
								<option value="webhook">Webhook / Evolution / Baileys API Bridge</option>
							</select>
						</div>

						{ settings.whatsapp_mode === 'webhook' && (
							<div className="rf-field-grid">
								<div className="rf-field">
									<label className="rf-field-title" htmlFor="rf-wa-url">
										Webhook URL
									</label>
									<input
										id="rf-wa-url"
										type="url"
										className="rf-input"
										placeholder="https://wa-bridge.example.com/send"
										value={ settings.whatsapp_webhook_url || '' }
										onChange={ ( e ) =>
											update( 'whatsapp_webhook_url', e.target.value )
										}
									/>
								</div>

								<div className="rf-field">
									<label className="rf-field-title" htmlFor="rf-wa-key">
										Webhook Bearer API Key
									</label>
									<input
										id="rf-wa-key"
										type="password"
										className="rf-input"
										value={ settings.whatsapp_webhook_key || '' }
										onChange={ ( e ) =>
											update( 'whatsapp_webhook_key', e.target.value )
										}
									/>
								</div>
							</div>
						) }

						<SwitchField
							id="rf-wa-pdf"
							label="Include PDF Receipt URL"
							help="Attach the signed /receipt.pdf download link inside WhatsApp messages and webhooks."
							checked={ Boolean( settings.whatsapp_send_pdf ) }
							onChange={ ( v ) => update( 'whatsapp_send_pdf', v ) }
						/>

						<div className="rf-field">
							<label className="rf-field-title" htmlFor="rf-wa-tpl">
								WhatsApp Message Template
							</label>
							<textarea
								id="rf-wa-tpl"
								rows={ 4 }
								className="rf-input rf-textarea"
								value={ settings.whatsapp_message_tpl || '' }
								onChange={ ( e ) => update( 'whatsapp_message_tpl', e.target.value ) }
							/>
							<p className="rf-field-help">
								Variables: <code>{ '{store_name}' }</code>, <code>{ '{order_number}' }</code>, <code>{ '{currency}' }</code>, <code>{ '{total}' }</code>, <code>{ '{bill_url}' }</code>, <code>{ '{pdf_url}' }</code>
							</p>
						</div>
					</div>
				) }

				{ activeTab === 'hardware' && (
					<div className="rf-admin-fields">
						<div className="rf-field-grid">
							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-receipt-width">
									Thermal Receipt Width
								</label>
								<select
									id="rf-receipt-width"
									className="rf-input rf-select"
									value={ settings.receipt_width || '80mm' }
									onChange={ ( e ) => update( 'receipt_width', e.target.value ) }
								>
									<option value="80mm">80mm Thermal</option>
									<option value="58mm">58mm Thermal</option>
									<option value="a4">A4 Invoice</option>
								</select>
							</div>

							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-kds-poll">
									KDS Poll Interval (seconds)
								</label>
								<input
									id="rf-kds-poll"
									type="number"
									min="2"
									max="30"
									className="rf-input rf-tabular"
									value={ String( settings.kds_poll_seconds ?? 4 ) }
									onChange={ ( e ) =>
										update( 'kds_poll_seconds', parseInt( e.target.value, 10 ) || 4 )
									}
								/>
							</div>
						</div>
					</div>
				) }

				{ activeTab !== 'reports' && activeTab !== 'menu' && (
					<div className="rf-admin-actions">
						<button
							type="button"
							className="rf-btn rf-btn-primary"
							disabled={ saving }
							onClick={ save }
						>
							{ saving ? 'Saving...' : 'Save Settings' }
						</button>
						{ status && (
							<span
								className={ `rf-badge ${
									status.type === 'error' ? 'rf-badge-danger' : 'rf-badge-success'
								}` }
								role="status"
							>
								{ status.text }
							</span>
						) }
					</div>
				) }
			</div>
		</div>
	);
}
