import { createRoot } from '@wordpress/element';
import { ThemeProvider } from '@wordpress/theme';
import '@wordpress/theme/design-tokens.css';
import '../lib/hooks';
import '../styles/main.css';
import KdsApp from './KdsApp';

const rootEl = document.getElementById( 'restroflow-kds-root' );
if ( rootEl ) {
	createRoot( rootEl ).render(
		<ThemeProvider>
			<KdsApp />
		</ThemeProvider>
	);
}
