/**
 * Clean Material-3 Modifier / Variation selector dialog.
 */
import { useEffect } from '@wordpress/element';

export default function ModifierModal( { item, currency, onSelect, onClose } ) {
	useEffect( () => {
		if ( ! item ) {
			return undefined;
		}
		const onKey = ( e ) => {
			if ( e.key === 'Escape' ) {
				onClose();
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	}, [ item, onClose ] );

	if ( ! item ) {
		return null;
	}

	return (
		<div
			className="rf-dialog-backdrop"
			role="dialog"
			aria-modal="true"
			aria-label={ item.name }
			onClick={ onClose }
		>
			<div
				className="rf-dialog-card"
				onClick={ ( e ) => e.stopPropagation() }
			>
				<div className="rf-dialog-head">
					<div>
						<h3 className="rf-dialog-title">{ item.name }</h3>
						<p className="rf-dialog-subtitle">Choose a variant or size</p>
					</div>
					<button
						type="button"
						className="rf-icon-btn"
						onClick={ onClose }
						aria-label="Close"
					>
						×
					</button>
				</div>

				<div className="rf-dialog-body">
					<div className="rf-modifier-list">
						{ item.variations.map( ( variation ) => (
							<button
								key={ variation.id }
								type="button"
								className="rf-modifier-option"
								onClick={ () => onSelect( item, variation ) }
							>
								<span className="rf-modifier-label">{ variation.label }</span>
								<span className="rf-modifier-price rf-tabular">
									{ `${ currency }${ Number( variation.price ).toFixed( 2 ) } +` }
								</span>
							</button>
						) ) }
					</div>
				</div>

				<div className="rf-dialog-foot">
					<button
						type="button"
						className="rf-btn rf-btn-outline"
						onClick={ onClose }
					>
						Cancel
					</button>
				</div>
			</div>
		</div>
	);
}
