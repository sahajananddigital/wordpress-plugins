/**
 * Shared Playwright helpers for logging into WordPress and reading REST nonce.
 */
export async function loginToWp( page, username, password ) {
	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', username );
	await page.fill( '#user_pass', password );
	await page.click( '#wp-submit' );
	await page.waitForLoadState( 'networkidle' );
}

export async function getRestContext( page ) {
	return page.evaluate( () => ( {
		restUrl: window.restroflowConfig?.restUrl || '/wp-json/restroflow/v1/',
		nonce: window.restroflowConfig?.nonce || '',
	} ) );
}
