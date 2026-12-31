import { createRoot } from '@wordpress/element';
import { ThemeProvider } from '@wordpress/theme';
import '@wordpress/theme/design-tokens.css';
import '../lib/hooks';
import '../styles/main.css';
import AdminApp from './AdminApp';

const rootEl = document.getElementById( 'restroflow-admin-root' );
if ( rootEl ) {
	createRoot( rootEl ).render(
		<ThemeProvider>
			<AdminApp />
		</ThemeProvider>
	);
}
