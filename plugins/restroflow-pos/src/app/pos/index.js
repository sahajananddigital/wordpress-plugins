import { createRoot } from '@wordpress/element';
import { ThemeProvider } from '@wordpress/theme';
import '@wordpress/theme/design-tokens.css';
import '../lib/hooks';
import '../styles/main.css';
import PosApp from './PosApp';

const rootEl = document.getElementById( 'restroflow-pos-root' );
if ( rootEl ) {
	createRoot( rootEl ).render(
		<ThemeProvider>
			<PosApp />
		</ThemeProvider>
	);
}
