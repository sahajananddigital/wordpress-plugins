/**
 * Menu & Categories Manager Tab (direct WooCommerce products & product_cat taxonomy).
 */
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { apiRequest } from '../lib/api';

const EMPTY_ITEM = {
	id: 0,
	name: '',
	price: '',
	category_id: '0',
	dietary: 'veg',
	station: 'main',
	in_stock: true,
};

export default function MenuTab( { currency = '₹' } ) {
	const [ categories, setCategories ] = useState( [] );
	const [ items, setItems ] = useState( [] );
	const [ catName, setCatName ] = useState( '' );
	const [ form, setForm ] = useState( EMPTY_ITEM );
	const [ search, setSearch ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ status, setStatus ] = useState( null );

	const loadMenu = useCallback( async () => {
		try {
			const data = await apiRequest( 'menu' );
			setCategories( data?.categories || [] );
			setItems( data?.items || [] );
		} catch ( err ) {
			setStatus( { type: 'error', text: err.message } );
		}
	}, [] );

	useEffect( () => {
		loadMenu();
	}, [ loadMenu ] );

	const handleAddCategory = async ( e ) => {
		e.preventDefault();
		const trimmed = catName.trim();
		if ( ! trimmed ) {
			return;
		}
		setBusy( true );
		setStatus( null );
		try {
			const created = await apiRequest( 'menu/categories', {
				method: 'POST',
				body: JSON.stringify( { name: trimmed } ),
			} );
			setCatName( '' );
			setStatus( { type: 'success', text: `Category "${ created.name }" added.` } );
			await loadMenu();
		} catch ( err ) {
			setStatus( { type: 'error', text: err.message } );
		} finally {
			setBusy( false );
		}
	};

	const handleDeleteCategory = async ( cat ) => {
		setBusy( true );
		setStatus( null );
		try {
			await apiRequest( `menu/categories/${ cat.id }`, { method: 'DELETE' } );
			setStatus( { type: 'success', text: `Category "${ cat.name }" deleted.` } );
			await loadMenu();
		} catch ( err ) {
			setStatus( { type: 'error', text: err.message } );
		} finally {
			setBusy( false );
		}
	};

	const handleSaveItem = async ( e ) => {
		e.preventDefault();
		if ( ! form.name.trim() || form.price === '' ) {
			setStatus( { type: 'error', text: 'Item name and price are required.' } );
			return;
		}
		setBusy( true );
		setStatus( null );
		try {
			const payload = {
				name: form.name.trim(),
				price: parseFloat( form.price ) || 0,
				category_id: parseInt( form.category_id, 10 ) || 0,
				dietary: form.dietary,
				station: form.station,
				in_stock: Boolean( form.in_stock ),
			};
			if ( form.id > 0 ) {
				await apiRequest( `menu/items/${ form.id }`, {
					method: 'PATCH',
					body: JSON.stringify( payload ),
				} );
				setStatus( { type: 'success', text: `Updated "${ payload.name }".` } );
			} else {
				await apiRequest( 'menu/items', {
					method: 'POST',
					body: JSON.stringify( payload ),
				} );
				setStatus( { type: 'success', text: `Added "${ payload.name }" to menu.` } );
			}
			setForm( EMPTY_ITEM );
			await loadMenu();
		} catch ( err ) {
			setStatus( { type: 'error', text: err.message } );
		} finally {
			setBusy( false );
		}
	};

	const startEdit = ( item ) => {
		const slug = item.categories?.[ 0 ] || '';
		const matchCat = categories.find( ( c ) => c.slug === slug );
		setForm( {
			id: item.id,
			name: item.name,
			price: String( item.price ),
			category_id: matchCat ? String( matchCat.id ) : '0',
			dietary: item.dietary || 'veg',
			station: item.station || 'main',
			in_stock: item.in_stock !== false,
		} );
		setStatus( null );
	};

	const handleDeleteItem = async ( item ) => {
		setBusy( true );
		setStatus( null );
		try {
			await apiRequest( `menu/items/${ item.id }`, { method: 'DELETE' } );
			if ( form.id === item.id ) {
				setForm( EMPTY_ITEM );
			}
			setStatus( { type: 'success', text: `Removed "${ item.name }".` } );
			await loadMenu();
		} catch ( err ) {
			setStatus( { type: 'error', text: err.message } );
		} finally {
			setBusy( false );
		}
	};

	const filteredItems = useMemo( () => {
		const q = search.trim().toLowerCase();
		if ( ! q ) {
			return items;
		}
		return items.filter( ( item ) =>
			item.name.toLowerCase().includes( q ) ||
			( item.categories || [] ).join( ' ' ).toLowerCase().includes( q )
		);
	}, [ items, search ] );

	return (
		<div className="rf-menu-admin">
			{ status && (
				<div
					className={ `rf-alert ${
						status.type === 'error' ? 'rf-alert-error' : 'rf-alert-success'
					}` }
					role="status"
				>
					{ status.text }
				</div>
			) }

			<div className="rf-menu-admin-top">
				{ /* Add / Edit Product Form */ }
				<div className="rf-subcard">
					<div className="rf-subcard-head">
						<h3 className="rf-section-title">
							{ form.id > 0 ? 'Edit Menu Item' : 'Add Menu Item (Product)' }
						</h3>
						{ form.id > 0 && (
							<button
								type="button"
								className="rf-link-danger"
								onClick={ () => setForm( EMPTY_ITEM ) }
							>
								Cancel edit
							</button>
						) }
					</div>

					<form className="rf-admin-fields" onSubmit={ handleSaveItem }>
						<div className="rf-field-grid">
							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-item-name">
									Dish Name
								</label>
								<input
									id="rf-item-name"
									type="text"
									className="rf-input"
									placeholder="e.g. Paneer Tikka"
									value={ form.name }
									onChange={ ( e ) =>
										setForm( ( prev ) => ( { ...prev, name: e.target.value } ) )
									}
									required
								/>
							</div>

							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-item-price">
									{ `Price (${ currency })` }
								</label>
								<input
									id="rf-item-price"
									type="number"
									step="0.01"
									min="0"
									className="rf-input rf-tabular"
									placeholder="250.00"
									value={ form.price }
									onChange={ ( e ) =>
										setForm( ( prev ) => ( { ...prev, price: e.target.value } ) )
									}
									required
								/>
							</div>
						</div>

						<div className="rf-field-grid-3">
							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-item-cat">
									Category
								</label>
								<select
									id="rf-item-cat"
									className="rf-input rf-select"
									value={ form.category_id }
									onChange={ ( e ) =>
										setForm( ( prev ) => ( {
											...prev,
											category_id: e.target.value,
										} ) )
									}
								>
									<option value="0">Uncategorized</option>
									{ categories.map( ( cat ) => (
										<option key={ cat.id } value={ String( cat.id ) }>
											{ cat.name }
										</option>
									) ) }
								</select>
							</div>

							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-item-diet">
									Dietary
								</label>
								<select
									id="rf-item-diet"
									className="rf-input rf-select"
									value={ form.dietary }
									onChange={ ( e ) =>
										setForm( ( prev ) => ( { ...prev, dietary: e.target.value } ) )
									}
								>
									<option value="veg">Veg</option>
									<option value="non-veg">Non-Veg</option>
								</select>
							</div>

							<div className="rf-field">
								<label className="rf-field-title" htmlFor="rf-item-station">
									KDS Station
								</label>
								<select
									id="rf-item-station"
									className="rf-input rf-select"
									value={ form.station }
									onChange={ ( e ) =>
										setForm( ( prev ) => ( { ...prev, station: e.target.value } ) )
									}
								>
									<option value="main">Main Kitchen</option>
									<option value="grill">Grill / Tandoor</option>
									<option value="bar">Beverages / Bar</option>
									<option value="dessert">Dessert</option>
									<option value="bakery">Bakery</option>
								</select>
							</div>
						</div>

						<div className="rf-subcard-foot">
							<label className="rf-inline-check">
								<input
									type="checkbox"
									checked={ Boolean( form.in_stock ) }
									onChange={ ( e ) =>
										setForm( ( prev ) => ( {
											...prev,
											in_stock: e.target.checked,
										} ) )
									}
								/>
								<span>Available / In Stock</span>
							</label>
							<button
								type="submit"
								className="rf-btn rf-btn-primary rf-btn-sm"
								disabled={ busy }
							>
								{ form.id > 0 ? 'Update Item' : '+ Add Menu Item' }
							</button>
						</div>
					</form>
				</div>

				{ /* Categories Card */ }
				<div className="rf-subcard">
					<h3 className="rf-section-title" style={ { marginBottom: '12px' } }>
						Categories ({ categories.length })
					</h3>
					<form className="rf-cat-form" onSubmit={ handleAddCategory }>
						<input
							type="text"
							aria-label="New category name"
							className="rf-input"
							placeholder="New category (e.g. Starters)"
							value={ catName }
							onChange={ ( e ) => setCatName( e.target.value ) }
						/>
						<button
							type="submit"
							className="rf-btn rf-btn-primary rf-btn-sm"
							disabled={ busy || ! catName.trim() }
						>
							+ Add
						</button>
					</form>

					<div className="rf-cat-list">
						{ categories.map( ( cat ) => (
							<div key={ cat.id } className="rf-cat-chip">
								<span>
									<strong>{ cat.name }</strong>
									{ ` (${ cat.count })` }
								</span>
								<button
									type="button"
									className="rf-cat-del"
									aria-label={ `Delete ${ cat.name }` }
									disabled={ busy }
									onClick={ () => handleDeleteCategory( cat ) }
								>
									×
								</button>
							</div>
						) ) }
						{ categories.length === 0 && (
							<p className="rf-field-help">No categories yet. Add your first category above.</p>
						) }
					</div>
				</div>
			</div>

			{ /* Menu Items Table */ }
			<div className="rf-report-section">
				<div className="rf-subcard-head">
					<h3 className="rf-section-title">
						Menu Items ({ filteredItems.length })
					</h3>
					<input
						type="search"
						aria-label="Search menu items"
						placeholder="Filter items..."
						className="rf-input rf-table-search"
						value={ search }
						onChange={ ( e ) => setSearch( e.target.value ) }
					/>
				</div>

				<div className="rf-table-wrap">
					<table className="rf-data-table">
						<thead>
							<tr>
								<th>Dish</th>
								<th>Category</th>
								<th>Dietary</th>
								<th>Station</th>
								<th className="rf-num">Price</th>
								<th>Status</th>
								<th className="rf-num">Actions</th>
							</tr>
						</thead>
						<tbody>
							{ filteredItems.map( ( item ) => (
								<tr key={ item.id }>
									<td><strong>{ item.name }</strong></td>
									<td>{ ( item.categories || [] ).join( ', ' ) || '—' }</td>
									<td>
										<span
											className={ `rf-badge ${
												item.dietary === 'non-veg'
													? 'rf-badge-danger'
													: 'rf-badge-success'
											}` }
										>
											{ item.dietary === 'non-veg' ? 'Non-Veg' : 'Veg' }
										</span>
									</td>
									<td style={ { textTransform: 'capitalize' } }>{ item.station || 'main' }</td>
									<td className="rf-num rf-tabular">
										<strong>{ `${ currency }${ Number( item.price ).toFixed( 2 ) }` }</strong>
									</td>
									<td>
										<span
											className={ `rf-badge ${
												item.in_stock ? 'rf-badge-info' : 'rf-badge-neutral'
											}` }
										>
											{ item.in_stock ? 'In Stock' : 'Out' }
										</span>
									</td>
									<td className="rf-num">
										<div className="rf-row-actions">
											<button
												type="button"
												className="rf-btn rf-btn-outline rf-btn-xs"
												onClick={ () => startEdit( item ) }
											>
												Edit
											</button>
											<button
												type="button"
												className="rf-btn rf-btn-outline rf-btn-xs rf-btn-danger-outline"
												disabled={ busy }
												onClick={ () => handleDeleteItem( item ) }
											>
												Delete
											</button>
										</div>
									</td>
								</tr>
							) ) }
							{ filteredItems.length === 0 && (
								<tr>
									<td colSpan={ 7 } className="rf-empty-td">
										No menu items found. Add one using the form above.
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
