/**
 * High-contrast Dark-Mode Kitchen Display System (/kds/).
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { apiRequest, getConfig } from '../lib/api';
import hooks from '../lib/hooks';

function formatElapsed( seconds ) {
	const mins = Math.max( 0, Math.floor( seconds / 60 ) );
	if ( mins < 60 ) {
		return `${ mins }m`;
	}
	const hrs = Math.floor( mins / 60 );
	const rem = mins % 60;
	return `${ hrs }h ${ rem }m`;
}

export default function KdsApp() {
	const config = getConfig();
	const pollMs = Math.max(
		3000,
		Number( config.settings?.kds_poll_seconds || 4 ) * 1000
	);
	const [ kots, setKots ] = useState( [] );
	const [ filter, setFilter ] = useState( 'all' );
	const [ error, setError ] = useState( '' );
	const [ fetchedAt, setFetchedAt ] = useState( Date.now() );

	const fetchKots = useCallback( async () => {
		try {
			const data = await apiRequest( 'kots?status=pending,preparing' );
			setKots( Array.isArray( data ) ? data : [] );
			setFetchedAt( Date.now() );
			setError( '' );
		} catch ( err ) {
			setError( err.message );
		}
	}, [] );

	useEffect( () => {
		fetchKots();
		const timer = window.setInterval( fetchKots, pollMs );
		return () => window.clearInterval( timer );
	}, [ fetchKots, pollMs ] );

	const transitionStatus = async ( id, status ) => {
		setKots( ( prev ) =>
			status === 'ready'
				? prev.filter( ( k ) => k.id !== id )
				: prev.map( ( k ) => ( k.id === id ? { ...k, status } : k ) )
		);
		try {
			await apiRequest( `kots/${ id }`, {
				method: 'PATCH',
				body: JSON.stringify( { status } ),
			} );
		} catch ( err ) {
			setError( err.message );
			fetchKots();
		}
	};

	const visibleKots = kots.filter( ( k ) =>
		filter === 'all' ? true : k.status === filter
	);
	const extraSeconds = Math.floor( ( Date.now() - fetchedAt ) / 1000 );

	return (
		<div className="rf-kds-shell">
			<header className="rf-kds-header">
				<div className="rf-brand-group">
					<span className="rf-brand-mark rf-brand-mark-dark">KDS</span>
					<div>
						<div className="rf-kds-title">RestroFlow Kitchen Display</div>
						<div className="rf-kds-sub">
							{ `${ kots.length } active ticket${ kots.length === 1 ? '' : 's' } · Auto-refresh ${ Math.round( pollMs / 1000 ) }s` }
						</div>
					</div>
				</div>

				<div className="rf-topbar-right">
					<div className="rf-kds-filters">
						{ [ 'all', 'pending', 'preparing' ].map( ( key ) => (
							<button
								key={ key }
								type="button"
								className={ `rf-kds-filter-btn${ filter === key ? ' is-active' : '' }` }
								onClick={ () => setFilter( key ) }
							>
								{ key[ 0 ].toUpperCase() + key.slice( 1 ) }
							</button>
						) ) }
					</div>
					<a href={ config.posUrl || '/pos/' } className="rf-kds-nav-btn">
						Open POS
					</a>
				</div>
			</header>

			{ error && (
				<div className="rf-alert rf-alert-error" style={ { marginBottom: '16px' } }>
					{ error }
				</div>
			) }

			<div className="rf-kds-grid">
				{ visibleKots.map( ( kot ) => {
					const elapsedSec =
						typeof kot.elapsed_seconds === 'number'
							? kot.elapsed_seconds + extraSeconds
							: 0;
					const mins = elapsedSec / 60;
					const urgency = mins >= 15 ? 'late' : mins >= 8 ? 'warn' : 'fresh';
					const metaNodes = hooks.applyFilters(
						'restroflow.kds.ticket_meta',
						[],
						kot
					);

					return (
						<article
							key={ kot.id }
							data-kot-number={ kot.kot_number }
							className={ `rf-kot-card rf-urgency-${ urgency }` }
						>
							<header className="rf-kot-card__head">
								<div>
									<strong className="rf-kot-num">{ `KOT #${ kot.kot_number }` }</strong>
									<div className="rf-kot-table">
										{ kot.table_name || `Order #${ kot.order_id }` }
									</div>
								</div>
								<span className={ `rf-kot-timer rf-timer-${ urgency } rf-tabular` }>
									{ formatElapsed( elapsedSec ) }
								</span>
							</header>

							<div className="rf-kot-card__meta">
								<span className="rf-kot-chip">{ kot.station }</span>
								<span className={ `rf-kot-chip rf-kot-status-${ kot.status }` }>
									{ kot.status }
								</span>
								{ metaNodes.map( ( node, i ) => (
									<span key={ i } className="rf-kot-chip">{ node }</span>
								) ) }
							</div>

							<ul className="rf-kot-card__items">
								{ ( kot.items || [] ).map( ( item, idx ) => (
									<li key={ idx }>
										<span className="rf-kot-qty rf-tabular">{ `${ item.qty }×` }</span>
										<div>
											<span className="rf-kot-name">{ item.name }</span>
											{ item.note && (
												<div className="rf-kot-note">{ item.note }</div>
											) }
										</div>
									</li>
								) ) }
							</ul>

							<footer className="rf-kot-card__actions">
								{ kot.status === 'pending' && (
									<button
										type="button"
										className="rf-kds-btn rf-kds-btn-secondary"
										onClick={ () => transitionStatus( kot.id, 'preparing' ) }
									>
										Start Preparing
									</button>
								) }
								<button
									type="button"
									className="rf-kds-btn rf-kds-btn-primary"
									onClick={ () => transitionStatus( kot.id, 'ready' ) }
								>
									Mark Ready
								</button>
							</footer>
						</article>
					);
				} ) }
				{ visibleKots.length === 0 && (
					<div className="rf-kds-empty">
						<strong>All caught up!</strong>
						<span>No active kitchen tickets match this filter.</span>
					</div>
				) }
			</div>
		</div>
	);
}
