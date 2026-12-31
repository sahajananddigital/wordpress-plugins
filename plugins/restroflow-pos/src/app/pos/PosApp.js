/**
 * RestroFlow POS — Google Material-3 inspired 3-panel Billing Terminal (/pos/).
 * - Saves unsent draft items PER TABLE / ORDER in React state + IndexedDB when switching.
 * - Prints proforma bills in a dedicated NEW window so /pos/ never loses context.
 * - Settle (F8) handles open orders, open orders with new draft items, AND express checkout.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { apiRequest, getConfig } from '../lib/api';
import hooks from '../lib/hooks';
import { openReceiptPopupShell, writeReceiptToPopup } from '../lib/printReceipt';
import { usePosShortcuts } from '../lib/shortcuts';
import { loadSnapshot, saveSnapshot } from '../lib/store';
import ModifierModal from '../components/ModifierModal';
import SettleModal from '../components/SettleModal';

function getContextKey( table, order ) {
	if ( table && table.id ) {
		return `table:${ table.id }`;
	}
	if ( order && order.id ) {
		return `order:${ order.id }`;
	}
	return 'quick';
}

export default function PosApp() {
	const config = getConfig();
	const settings = config.settings || {};
	const user = config.user || {};
	const currency = settings.currency_symbol || '₹';

	const searchRef = useRef( null );
	const [ queueTab, setQueueTab ] = useState( 'dine_in' );
	const [ tables, setTables ] = useState( [] );
	const [ openOrders, setOpenOrders ] = useState( [] );
	const [ categories, setCategories ] = useState( [] );
	const [ menuItems, setMenuItems ] = useState( [] );
	const [ activeCategory, setActiveCategory ] = useState( 'all' );
	const [ search, setSearch ] = useState( '' );

	const [ selectedTable, setSelectedTable ] = useState( null );
	const [ activeOrder, setActiveOrder ] = useState( null );
	const [ draftsByKey, setDraftsByKey ] = useState( {} );
	const [ modifierItem, setModifierItem ] = useState( null );
	const [ settleOpen, setSettleOpen ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ toast, setToast ] = useState( null );
	const [ lastSettlement, setLastSettlement ] = useState( null );
	const [ clock, setClock ] = useState( '' );

	const showToast = useCallback( ( text, type = 'info', link = null ) => {
		setToast( { text, type, link } );
	}, [] );

	// Live clock
	useEffect( () => {
		const tick = () => {
			setClock(
				new Date().toLocaleTimeString( [], {
					hour: '2-digit',
					minute: '2-digit',
				} )
			);
		};
		tick();
		const id = window.setInterval( tick, 30000 );
		return () => window.clearInterval( id );
	}, [] );

	// Auto-dismiss info/success toasts after 4.5s
	useEffect( () => {
		if ( ! toast || toast.type === 'error' || toast.link ) {
			return undefined;
		}
		const id = window.setTimeout( () => setToast( null ), 4500 );
		return () => window.clearTimeout( id );
	}, [ toast ] );

	// Load initial state + cached drafts
	const loadInitial = useCallback( async () => {
		const [ cachedTables, cachedDrafts ] = await Promise.all( [
			loadSnapshot( 'tables' ),
			loadSnapshot( 'drafts_v1' ),
		] );
		if ( Array.isArray( cachedTables ) ) {
			setTables( cachedTables );
		}
		if ( cachedDrafts && typeof cachedDrafts === 'object' ) {
			setDraftsByKey( cachedDrafts );
		}

		try {
			const [ tData, mData, oData ] = await Promise.all( [
				apiRequest( 'tables' ),
				apiRequest( 'menu' ),
				apiRequest( 'orders' ),
			] );
			setTables( Array.isArray( tData ) ? tData : [] );
			setCategories( mData?.categories || [] );
			setMenuItems( mData?.items || [] );
			setOpenOrders( Array.isArray( oData ) ? oData : [] );
			saveSnapshot( 'tables', tData );
		} catch ( err ) {
			showToast( err.message, 'error' );
		}
	}, [ showToast ] );

	useEffect( () => {
		loadInitial();
	}, [ loadInitial ] );

	// Persist drafts whenever they change
	useEffect( () => {
		saveSnapshot( 'drafts_v1', draftsByKey );
	}, [ draftsByKey ] );

	const contextKey = getContextKey( selectedTable, activeOrder );
	const draftItems = draftsByKey[ contextKey ] || [];

	const setCurrentDraftItems = useCallback(
		( updater ) => {
			setDraftsByKey( ( prev ) => {
				const existing = prev[ contextKey ] || [];
				const next =
					typeof updater === 'function' ? updater( existing ) : updater;
				if ( ! next || next.length === 0 ) {
					const copy = { ...prev };
					delete copy[ contextKey ];
					return copy;
				}
				return { ...prev, [ contextKey ]: next };
			} );
		},
		[ contextKey ]
	);

	const filteredMenu = useMemo( () => {
		const q = search.trim().toLowerCase();
		return menuItems.filter( ( item ) => {
			if (
				activeCategory !== 'all' &&
				! ( item.categories || [] ).includes( activeCategory )
			) {
				return false;
			}
			if ( q && ! item.name.toLowerCase().includes( q ) ) {
				return false;
			}
			return true;
		} );
	}, [ menuItems, activeCategory, search ] );

	const sentItems = activeOrder?.items || [];
	const draftTotal = draftItems.reduce(
		( sum, item ) => sum + item.price * item.qty,
		0
	);
	const sentTotal = sentItems.reduce(
		( sum, item ) => sum + Number( item.total || item.price * item.qty ),
		0
	);
	const combinedTotal = +( sentTotal + draftTotal ).toFixed( 2 );
	const gstEnabled = settings.gst_enabled !== false;
	const gstRate = gstEnabled ? Number( settings.default_gst_rate || 5 ) : 0;
	const gstInclusive = settings.gst_inclusive !== false;
	const taxable =
		gstEnabled && gstInclusive && gstRate > 0
			? +( combinedTotal / ( 1 + gstRate / 100 ) ).toFixed( 2 )
			: combinedTotal;
	const taxTotal = ! gstEnabled || gstRate <= 0
		? 0
		: gstInclusive
			? +( combinedTotal - taxable ).toFixed( 2 )
			: +( ( taxable * gstRate ) / 100 ).toFixed( 2 );
	const cgst = +( taxTotal / 2 ).toFixed( 2 );
	const sgst = +( taxTotal - cgst ).toFixed( 2 );
	const grandTotal = ! gstEnabled || gstInclusive
		? combinedTotal
		: +( taxable + taxTotal ).toFixed( 2 );

	// Count items already in current cart per product id for live tile badges
	const qtyByProduct = useMemo( () => {
		const map = {};
		for ( const item of sentItems ) {
			const pid = item.product_id || 0;
			if ( pid ) {
				map[ pid ] = ( map[ pid ] || 0 ) + item.qty;
			}
		}
		for ( const item of draftItems ) {
			const pid = item.product_id || 0;
			if ( pid ) {
				map[ pid ] = ( map[ pid ] || 0 ) + item.qty;
			}
		}
		return map;
	}, [ sentItems, draftItems ] );

	const addToDraft = useCallback(
		( item, variation = null ) => {
			setLastSettlement( null );
			const key = variation
				? `${ item.id }:${ variation.id }`
				: `${ item.id }`;
			const name = variation
				? `${ item.name } (${ variation.label })`
				: item.name;
			const price = variation
				? Number( variation.price )
				: Number( item.price );

			setCurrentDraftItems( ( prev ) => {
				const existing = prev.find( ( r ) => r.key === key );
				if ( existing ) {
					return prev.map( ( r ) =>
						r.key === key ? { ...r, qty: r.qty + 1 } : r
					);
				}
				return [
					...prev,
					{
						key,
						product_id: item.id,
						variation_id: variation ? variation.id : 0,
						name,
						price,
						qty: 1,
						station: item.station || 'main',
						note: '',
					},
				];
			} );
		},
		[ setCurrentDraftItems ]
	);

	const handleDishTap = ( item ) => {
		if ( item.variations && item.variations.length > 0 ) {
			setModifierItem( item );
			return;
		}
		addToDraft( item );
	};

	const adjustDraftQty = ( key, delta ) => {
		setCurrentDraftItems( ( prev ) =>
			prev
				.map( ( r ) =>
					r.key === key ? { ...r, qty: r.qty + delta } : r
				)
				.filter( ( r ) => r.qty > 0 )
		);
	};

	const removeDraftItem = ( key ) => {
		setCurrentDraftItems( ( prev ) => prev.filter( ( r ) => r.key !== key ) );
	};

	// Switching tables NEVER clears another table's draft!
	const selectTable = async ( table ) => {
		setSelectedTable( table );
		setLastSettlement( null );
		if ( table.current_order_id > 0 ) {
			try {
				const order = await apiRequest(
					`orders/${ table.current_order_id }`
				);
				setActiveOrder( order );
			} catch ( err ) {
				showToast( err.message, 'error' );
			}
		} else {
			setActiveOrder( null );
		}
	};

	const startTakeawayOrder = async () => {
		setBusy( true );
		setSelectedTable( null );
		setLastSettlement( null );
		try {
			const created = await apiRequest( 'orders', {
				method: 'POST',
				body: JSON.stringify( { order_type: 'takeaway' } ),
			} );
			setActiveOrder( created );
			setOpenOrders( ( prev ) => [ created, ...prev ] );
			setQueueTab( 'takeaway' );
			showToast(
				`Created Takeaway ${ created.token_number }`,
				'success'
			);
		} catch ( err ) {
			showToast( err.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	const selectOpenOrder = ( order ) => {
		setSelectedTable( null );
		setActiveOrder( order );
		setLastSettlement( null );
	};

	// Ensures there is a persisted WC order with any pending draft items appended.
	const syncOrderWithDraft = useCallback( async () => {
		let target = activeOrder;
		if ( ! target ) {
			if ( draftItems.length === 0 ) {
				return null;
			}
			target = await apiRequest( 'orders', {
				method: 'POST',
				body: JSON.stringify( {
					order_type: selectedTable ? 'dine_in' : 'takeaway',
					table_id: selectedTable?.id || 0,
					table_name: selectedTable?.table_name || '',
					items: draftItems,
				} ),
			} );
			setActiveOrder( target );
			setOpenOrders( ( prev ) => [
				target,
				...prev.filter( ( o ) => o.id !== target.id ),
			] );
			if ( selectedTable ) {
				setTables( ( prev ) =>
					prev.map( ( t ) =>
						t.id === selectedTable.id
							? {
									...t,
									status: 'occupied',
									current_order_id: target.id,
							  }
							: t
					)
				);
			}
			setCurrentDraftItems( [] );
			return target;
		}

		if ( draftItems.length > 0 ) {
			target = await apiRequest( `orders/${ target.id }`, {
				method: 'PATCH',
				body: JSON.stringify( { items: draftItems } ),
			} );
			setActiveOrder( target );
			setOpenOrders( ( prev ) =>
				prev.map( ( o ) => ( o.id === target.id ? target : o ) )
			);
			setCurrentDraftItems( [] );
		}
		return target;
	}, [ activeOrder, draftItems, selectedTable, setCurrentDraftItems ] );

	const fireKot = useCallback( async () => {
		if ( draftItems.length === 0 ) {
			showToast( 'Add new items before sending a KOT.', 'info' );
			return;
		}

		setBusy( true );
		try {
			let targetOrder = activeOrder;
			let kotRes;

			if ( ! targetOrder ) {
				targetOrder = await apiRequest( 'orders', {
					method: 'POST',
					body: JSON.stringify( {
						order_type: selectedTable ? 'dine_in' : 'takeaway',
						table_id: selectedTable?.id || 0,
						table_name: selectedTable?.table_name || '',
						items: draftItems,
					} ),
				} );
				if ( selectedTable ) {
					setTables( ( prev ) =>
						prev.map( ( t ) =>
							t.id === selectedTable.id
								? {
										...t,
										status: 'occupied',
										current_order_id: targetOrder.id,
								  }
								: t
						)
					);
				}
				kotRes = await apiRequest( `orders/${ targetOrder.id }/kot`, {
					method: 'POST',
					body: JSON.stringify( {} ),
				} );
				showToast(
					`KOT #${ kotRes.kot.kot_number } sent to kitchen`,
					'success'
				);
			} else {
				kotRes = await apiRequest( `orders/${ targetOrder.id }/kot`, {
					method: 'POST',
					body: JSON.stringify( { items: draftItems } ),
				} );
				showToast(
					`Delta KOT #${ kotRes.kot.kot_number } sent to kitchen`,
					'success'
				);
			}

			setActiveOrder( kotRes.order );
			setCurrentDraftItems( [] );
			setOpenOrders( ( prev ) => [
				kotRes.order,
				...prev.filter( ( o ) => o.id !== kotRes.order.id ),
			] );
		} catch ( err ) {
			showToast( err.message, 'error' );
		} finally {
			setBusy( false );
		}
	}, [ activeOrder, draftItems, selectedTable, setCurrentDraftItems, showToast ] );

	// Opens proforma bill in a dedicated NEW window so /pos/ context is never lost.
	const handlePrintBill = useCallback( async () => {
		if ( ! activeOrder && draftItems.length === 0 ) {
			showToast( 'Add items or select an open table to print a bill.', 'info' );
			return;
		}
		// Open popup synchronously inside user click to prevent browser popup blockers.
		const popup = openReceiptPopupShell();
		setBusy( true );
		try {
			const order = await syncOrderWithDraft();
			const receipt = await apiRequest( `orders/${ order.id }/bill`, {
				method: 'POST',
			} );
			if ( selectedTable ) {
				setTables( ( prev ) =>
					prev.map( ( t ) =>
						t.id === selectedTable.id
							? { ...t, status: 'billed', current_order_id: order.id }
							: t
					)
				);
			}
			const wrote = writeReceiptToPopup(
				popup,
				receipt,
				settings.receipt_width || '80mm'
			);
			if ( ! wrote ) {
				showToast(
					'Pop-up blocked — open the receipt in a new tab:',
					'info',
					receipt.bill_url || receipt.pdf_url
				);
			} else {
				showToast( `Opened Bill #${ receipt.order_number } in print window`, 'success' );
			}
		} catch ( err ) {
			if ( popup && ! popup.closed ) {
				popup.close();
			}
			showToast( err.message, 'error' );
		} finally {
			setBusy( false );
		}
	}, [ activeOrder, draftItems.length, selectedTable, settings.receipt_width, showToast, syncOrderWithDraft ] );

	// Settle (F8): supports open orders, open orders with new draft items, AND express checkout!
	const handleOpenSettle = useCallback( async () => {
		if ( ! user.canSettle ) {
			showToast( 'Cashier permission required to settle bills.', 'error' );
			return;
		}
		if ( ! activeOrder && draftItems.length === 0 ) {
			showToast( 'Select a table or add items first.', 'info' );
			return;
		}
		setBusy( true );
		try {
			const synced = await syncOrderWithDraft();
			if ( synced ) {
				setSettleOpen( true );
			}
		} catch ( err ) {
			showToast( err.message, 'error' );
		} finally {
			setBusy( false );
		}
	}, [ activeOrder, draftItems.length, showToast, syncOrderWithDraft, user.canSettle ] );

	const handleConfirmSettle = async ( payments, customerPhone ) => {
		setBusy( true );
		try {
			if ( customerPhone && customerPhone !== ( activeOrder.customer_phone || '' ) ) {
				await apiRequest( `orders/${ activeOrder.id }`, {
					method: 'PATCH',
					body: JSON.stringify( { customer_phone: customerPhone } ),
				} );
			}

			const result = await apiRequest( `orders/${ activeOrder.id }/settle`, {
				method: 'POST',
				body: JSON.stringify( { payments } ),
			} );
			setSettleOpen( false );
			setLastSettlement( result );
			showToast( `Order #${ result.order.order_number } settled`, 'success' );

			if ( activeOrder.table_id > 0 ) {
				setTables( ( prev ) =>
					prev.map( ( t ) =>
						t.id === activeOrder.table_id
							? { ...t, status: 'vacant', current_order_id: 0 }
							: t
					)
				);
			}
			setCurrentDraftItems( [] );
			setOpenOrders( ( prev ) => prev.filter( ( o ) => o.id !== activeOrder.id ) );
			setActiveOrder( null );
			setSelectedTable( null );
		} catch ( err ) {
			showToast( err.message, 'error' );
		} finally {
			setBusy( false );
		}
	};

	const extraCartActions = useMemo(
		() => hooks.applyFilters( 'restroflow.pos.cart_actions', [], activeOrder ),
		[ activeOrder ]
	);

	usePosShortcuts( {
		onFocusSearch: () => searchRef.current?.focus(),
		onKot: fireKot,
		onBill: handlePrintBill,
		onSettle: handleOpenSettle,
		modalOpen: settleOpen || Boolean( modifierItem ),
	} );

	const takeawayQueue = openOrders.filter( ( o ) => o.order_type !== 'dine_in' );
	const occupiedCount = tables.filter( ( t ) => t.status === 'occupied' || t.status === 'billed' ).length;
	const canAct = Boolean( activeOrder || draftItems.length > 0 );
	const hasAnyCart = sentItems.length > 0 || draftItems.length > 0;
	const storeLabel =
		settings.store_name && settings.store_name !== 'RestroFlow POS'
			? settings.store_name
			: 'POS Billing Terminal';

	return (
		<div className="rf-pos-shell">
			<header className="rf-pos-topbar">
				<div className="rf-brand-group">
					<span className="rf-brand-mark" aria-hidden="true">RF</span>
					<div>
						<div className="rf-brand-title">RestroFlow POS</div>
						<div className="rf-brand-sub">{ storeLabel }</div>
					</div>
					<span className="rf-summary-chip">
						{ `${ occupiedCount }/${ tables.length } Tables Active` }
					</span>
				</div>

				<div className="rf-topbar-right">
					{ clock && <span className="rf-clock rf-tabular">{ clock }</span> }
					<a href={ config.kdsUrl || '/kds/' } className="rf-nav-btn">
						KDS
					</a>
					{ user.canReports && (
						<a
							href={ `${ config.adminUrl || '/wp-admin/admin.php?page=restroflow-pos' }#reports` }
							className="rf-nav-btn"
						>
							Reports
						</a>
					) }
					<a href={ config.adminUrl || '/wp-admin/' } className="rf-nav-btn">
						Admin
					</a>
				</div>
			</header>

			{ toast && (
				<div className={ `rf-toast rf-toast-${ toast.type }` } role="status">
					<span>{ toast.text }</span>
					{ toast.link && (
						<a
							href={ toast.link }
							target="_blank"
							rel="noreferrer"
							className="rf-toast-link"
						>
							Open Receipt
						</a>
					) }
					<button
						type="button"
						className="rf-toast-close"
						onClick={ () => setToast( null ) }
						aria-label="Dismiss"
					>
						×
					</button>
				</div>
			) }

			<div className="rf-pos-grid">
				{ /* Left Panel (~20%): Tables & Queue */ }
				<aside className="rf-panel rf-panel-tables">
					<div className="rf-segmented">
						<button
							type="button"
							className={ `rf-seg-btn${ queueTab === 'dine_in' ? ' is-active' : '' }` }
							onClick={ () => setQueueTab( 'dine_in' ) }
						>
							Dine-In
						</button>
						<button
							type="button"
							className={ `rf-seg-btn${ queueTab === 'takeaway' ? ' is-active' : '' }` }
							onClick={ () => setQueueTab( 'takeaway' ) }
						>
							{ `Queue (${ takeawayQueue.length })` }
						</button>
					</div>

					{ queueTab === 'dine_in' ? (
						<>
							<div className="rf-legend">
								<span><i className="rf-dot rf-dot-vacant" />Vacant</span>
								<span><i className="rf-dot rf-dot-occupied" />Occupied</span>
								<span><i className="rf-dot rf-dot-billed" />Billed</span>
							</div>
							<div className="rf-table-grid">
								{ tables.map( ( table ) => {
									const savedDraftCount = ( draftsByKey[ `table:${ table.id }` ] || [] )
										.reduce( ( s, i ) => s + i.qty, 0 );
									return (
										<button
											key={ table.id }
											type="button"
											data-table-id={ table.id }
											data-status={ table.status }
											className={ `rf-table-card rf-status-${ table.status }${
												selectedTable?.id === table.id ? ' is-selected' : ''
											}` }
											onClick={ () => selectTable( table ) }
										>
											<span className="rf-table-top">
												<strong>{ table.table_name }</strong>
												<i className={ `rf-dot rf-dot-${ table.status }` } />
											</span>
											<span className="rf-table-meta">
												{ `${ table.status } · ${ table.capacity }p` }
											</span>
											{ savedDraftCount > 0 && (
												<span className="rf-draft-pill">
													{ `${ savedDraftCount } draft` }
												</span>
											) }
										</button>
									);
								} ) }
							</div>
						</>
					) : (
						<div className="rf-takeaway-list">
							<button
								type="button"
								className="rf-btn rf-btn-primary rf-btn-block"
								onClick={ startTakeawayOrder }
								disabled={ busy }
							>
								+ New Takeaway Token
							</button>
							{ takeawayQueue.length === 0 && (
								<div className="rf-empty-hint">
									No open takeaway tokens yet.
								</div>
							) }
							{ takeawayQueue.map( ( order ) => (
								<button
									key={ order.id }
									type="button"
									className={ `rf-token-card${
										activeOrder?.id === order.id ? ' is-selected' : ''
									}` }
									onClick={ () => selectOpenOrder( order ) }
								>
									<div>
										<strong>{ order.token_number || `#${ order.id }` }</strong>
										<div className="rf-table-meta">
											{ `${ order.items?.length || 0 } items` }
										</div>
									</div>
									<span className="rf-tabular rf-token-price">
										{ `${ currency }${ Number( order.grand_total ).toFixed( 2 ) }` }
									</span>
								</button>
							) ) }
						</div>
					) }
				</aside>

				{ /* Center Panel (~50%): Menu Search & Tiles */ }
				<main className="rf-panel rf-panel-menu">
					<div className="rf-menu-sticky">
						<div className="rf-search-box">
							<svg className="rf-search-icon" viewBox="0 0 24 24" aria-hidden="true">
								<path
									fill="currentColor"
									d="M15.5 14h-.79l-.28-.27A6.47 6.47 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"
								/>
							</svg>
							<input
								ref={ searchRef }
								type="search"
								aria-label="Search dishes"
								placeholder="Search menu items..."
								value={ search }
								onChange={ ( e ) => setSearch( e.target.value ) }
								className="rf-search-input"
							/>
							{ search ? (
								<button
									type="button"
									className="rf-search-clear"
									onClick={ () => setSearch( '' ) }
									aria-label="Clear search"
								>
									×
								</button>
							) : (
								<kbd className="rf-kbd">/</kbd>
							) }
						</div>

						<div className="rf-category-pills">
							<button
								type="button"
								className={ `rf-pill${ activeCategory === 'all' ? ' is-active' : '' }` }
								onClick={ () => setActiveCategory( 'all' ) }
							>
								{ `All (${ menuItems.length })` }
							</button>
							{ categories.map( ( cat ) => (
								<button
									key={ cat.id }
									type="button"
									className={ `rf-pill${
										activeCategory === cat.slug ? ' is-active' : ''
									}` }
									onClick={ () => setActiveCategory( cat.slug ) }
								>
									{ `${ cat.name } (${ cat.count })` }
								</button>
							) ) }
						</div>
					</div>

					<div className="rf-menu-grid">
						{ filteredMenu.map( ( item ) => {
							const inCart = qtyByProduct[ item.id ] || 0;
							return (
								<button
									key={ item.id }
									type="button"
									className={ `rf-dish-tile${ inCart > 0 ? ' has-qty' : '' }` }
									onClick={ () => handleDishTap( item ) }
								>
									<div className="rf-dish-top">
										<span
											className={ `rf-fssai rf-fssai-${ item.dietary || 'veg' }` }
											aria-label={ item.dietary || 'veg' }
										>
											<i />
										</span>
										{ inCart > 0 && (
											<span className="rf-dish-qty">{ inCart }</span>
										) }
									</div>
									<span className="rf-dish-name">{ item.name }</span>
									<div className="rf-dish-bottom">
										<span className="rf-dish-price rf-tabular">
											{ `${ currency }${ Number( item.price ).toFixed( 2 ) }` }
										</span>
										<span className="rf-dish-station">{ item.station || 'main' }</span>
									</div>
								</button>
							);
						} ) }
						{ filteredMenu.length === 0 && (
							<div className="rf-empty-hint rf-empty-grid">
								No menu items match your search.
							</div>
						) }
					</div>
				</main>

				{ /* Right Panel (~30%): Active Order Cart */ }
				<aside className="rf-panel rf-panel-cart">
					<div className="rf-cart-header">
						<div>
							<h3 className="rf-cart-title">
								{ selectedTable
									? `Table ${ selectedTable.table_name }`
									: activeOrder?.token_number || 'Quick Order' }
							</h3>
							<div className="rf-cart-sub">
								{ activeOrder
									? `Order #${ activeOrder.order_number } · ${ activeOrder.status }`
									: draftItems.length > 0
										? 'Draft saved automatically'
										: 'Select a table or tap a dish' }
							</div>
						</div>
						{ draftItems.length > 0 && (
							<button
								type="button"
								className="rf-link-danger"
								onClick={ () => setCurrentDraftItems( [] ) }
							>
								Clear draft
							</button>
						) }
					</div>

					<div className="rf-cart-items">
						{ sentItems.length > 0 && (
							<div className="rf-cart-group rf-cart-sent">
								<div className="rf-group-label">
									<span>Sent to Kitchen</span>
									<span className="rf-badge rf-badge-neutral">KOT Sent</span>
								</div>
								{ sentItems.map( ( item ) => (
									<div key={ `sent-${ item.id }` } className="rf-cart-row">
										<span className="rf-cart-item-name">
											{ `${ item.qty }× ${ item.name }` }
										</span>
										<span className="rf-tabular">
											{ `${ currency }${ Number( item.total ).toFixed( 2 ) }` }
										</span>
									</div>
								) ) }
							</div>
						) }

						{ draftItems.length > 0 && (
							<div className="rf-cart-group rf-cart-draft">
								<div className="rf-group-label">
									<span>New Items (Draft)</span>
									<span className="rf-badge rf-badge-info">Saved</span>
								</div>
								{ draftItems.map( ( item ) => (
									<div key={ item.key } className="rf-cart-row rf-cart-row-draft">
										<div className="rf-cart-item-col">
											<span className="rf-cart-item-name">{ item.name }</span>
											<span className="rf-cart-unit rf-tabular">
												{ `${ currency }${ item.price.toFixed( 2 ) } each` }
											</span>
										</div>
										<div className="rf-cart-controls">
											<button
												type="button"
												className="rf-qty-btn"
												onClick={ () => adjustDraftQty( item.key, -1 ) }
												aria-label="Decrease quantity"
											>
												−
											</button>
											<span className="rf-qty-val rf-tabular">{ item.qty }</span>
											<button
												type="button"
												className="rf-qty-btn"
												onClick={ () => adjustDraftQty( item.key, 1 ) }
												aria-label="Increase quantity"
											>
												+
											</button>
											<span className="rf-line-total rf-tabular">
												{ `${ currency }${ ( item.price * item.qty ).toFixed( 2 ) }` }
											</span>
											<button
												type="button"
												className="rf-remove-btn"
												onClick={ () => removeDraftItem( item.key ) }
												aria-label="Remove item"
											>
												×
											</button>
										</div>
									</div>
								) ) }
							</div>
						) }

						{ lastSettlement && (
							<div className="rf-settlement-banner">
								<div className="rf-settlement-title">
									{ `Order #${ lastSettlement.order.order_number } Settled` }
								</div>
								<div className="rf-settlement-links">
									{ lastSettlement.wa_share_url && (
										<a
											href={ lastSettlement.wa_share_url }
											target="_blank"
											rel="noreferrer"
											className="rf-btn rf-btn-success rf-btn-sm"
										>
											WhatsApp Bill
										</a>
									) }
									{ lastSettlement.pdf_url && (
										<a
											href={ lastSettlement.pdf_url }
											target="_blank"
											rel="noreferrer"
											className="rf-btn rf-btn-outline rf-btn-sm"
										>
											Download PDF
										</a>
									) }
									{ lastSettlement.bill_url && (
										<a
											href={ lastSettlement.bill_url }
											target="_blank"
											rel="noreferrer"
											className="rf-btn rf-btn-outline rf-btn-sm"
										>
											View Receipt
										</a>
									) }
								</div>
							</div>
						) }

						{ ! hasAnyCart && ! lastSettlement && (
							<div className="rf-empty-cart">
								<div className="rf-empty-icon" aria-hidden="true">+</div>
								<strong>Your cart is empty</strong>
								<span>Tap any dish tile to start taking an order. Drafts save automatically per table.</span>
							</div>
						) }
					</div>

					<div className="rf-cart-footer">
						<div className="rf-totals-box rf-tabular">
							{ gstEnabled && gstRate > 0 && (
								<>
									<div>
										<span>{ `CGST (${ ( gstRate / 2 ).toFixed( 2 ) }%)` }</span>
										<span>{ `${ currency }${ cgst.toFixed( 2 ) }` }</span>
									</div>
									<div>
										<span>{ `SGST (${ ( gstRate / 2 ).toFixed( 2 ) }%)` }</span>
										<span>{ `${ currency }${ sgst.toFixed( 2 ) }` }</span>
									</div>
								</>
							) }
							<div className="rf-totals-grand">
								<span>Grand Total</span>
								<span>{ `${ currency }${ grandTotal.toFixed( 2 ) }` }</span>
							</div>
						</div>

						<div className="rf-cart-actions">
							<button
								type="button"
								className="rf-btn rf-btn-primary"
								disabled={ busy || draftItems.length === 0 }
								onClick={ fireKot }
							>
								<span>KOT</span>
								<kbd>F2</kbd>
							</button>
							{ user.canPrintBill && (
								<button
									type="button"
									className="rf-btn rf-btn-outline"
									disabled={ busy || ! canAct }
									onClick={ handlePrintBill }
								>
									<span>Bill</span>
									<kbd>F4</kbd>
								</button>
							) }
							{ user.canSettle && (
								<button
									type="button"
									className="rf-btn rf-btn-success"
									disabled={ busy || ! canAct }
									onClick={ handleOpenSettle }
									data-testid="rf-settle-btn"
								>
									<span>Settle</span>
									<kbd>F8</kbd>
								</button>
							) }
							{ extraCartActions.map( ( action, idx ) => (
								<span key={ idx }>{ action }</span>
							) ) }
						</div>
					</div>
				</aside>
			</div>

			<ModifierModal
				item={ modifierItem }
				currency={ currency }
				onSelect={ ( item, variation ) => {
					addToDraft( item, variation );
					setModifierItem( null );
				} }
				onClose={ () => setModifierItem( null ) }
			/>

			{ settleOpen && activeOrder && (
				<SettleModal
					order={ activeOrder }
					settings={ settings }
					submitting={ busy }
					onConfirm={ handleConfirmSettle }
					onClose={ () => setSettleOpen( false ) }
				/>
			) }
		</div>
	);
}
