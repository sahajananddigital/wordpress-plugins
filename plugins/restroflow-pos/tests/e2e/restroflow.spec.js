import { test, expect } from '@playwright/test';
import { getRestContext, loginToWp } from './helpers/wp';

const ADMIN_USER = process.env.WP_ADMIN_USER || 'admin';
const ADMIN_PASS = process.env.WP_ADMIN_PASS || 'password';
const CAPTAIN_USER = process.env.WP_CAPTAIN_USER || 'captain';
const CAPTAIN_PASS = process.env.WP_CAPTAIN_PASS || 'password';

test.describe( 'RestroFlow POS — Restaurant E2E Workflows', () => {
	test( '1. Dine-In Multi-Round Order & Delta KOT on KDS', async ( { page, browser } ) => {
		const consoleErrors = [];
		page.on( 'console', ( msg ) => {
			if ( msg.type() === 'error' ) {
				consoleErrors.push( msg.text() );
			}
		} );

		await loginToWp( page, ADMIN_USER, ADMIN_PASS );
		await page.goto( '/pos/' );
		await expect( page.getByRole( 'heading', { name: 'RestroFlow POS' } ) ).toBeVisible();

		// Open Table 1
		const table1 = page.locator( '.rf-table-card' ).first();
		await table1.click();

		// Add 2 items
		const tiles = page.locator( '.rf-dish-tile' );
		await tiles.nth( 0 ).click();
		await tiles.nth( 1 ).click();

		// Fire KOT #1 via F2 shortcut
		await page.keyboard.press( 'F2' );
		await expect( page.getByRole( 'status' ) ).toContainText( /KOT #/i );
		await expect( table1 ).toHaveAttribute( 'data-status', 'occupied' );

		// Add 1 more item and fire Delta KOT #2
		await tiles.nth( 0 ).click();
		await page.keyboard.press( 'F2' );
		await expect( page.getByRole( 'status' ) ).toContainText( /Delta KOT #/i );

		// Verify KDS displays KOT #2 with only 1 line item
		const kdsPage = await browser.newPage();
		await loginToWp( kdsPage, ADMIN_USER, ADMIN_PASS );
		await kdsPage.goto( '/kds/' );
		const kotCards = kdsPage.locator( '.rf-kot-card' );
		await expect( kotCards.first() ).toBeVisible();
		await expect( kotCards.last().locator( '.rf-kot-card__items li' ) ).toHaveCount( 1 );
		await kdsPage.close();

		expect( consoleErrors ).toEqual( [] );
	} );

	test( '2. Cashier Split Settlement (Cash + Dynamic UPI QR)', async ( { page } ) => {
		await loginToWp( page, ADMIN_USER, ADMIN_PASS );
		await page.goto( '/pos/' );

		const occupied = page.locator( '.rf-table-card[data-status="occupied"]' ).first();
		await occupied.click();

		await page.keyboard.press( 'F8' );
		await expect( page.locator( '.rf-settle-modal' ) ).toBeVisible();

		// Split ₹500 Cash + remaining UPI
		await page.getByRole( 'button', { name: /500/ } ).click();
		await page.getByRole( 'button', { name: /\+ Split UPI QR/i } ).click();
		await expect( page.locator( '.rf-upi-qr' ) ).toBeVisible();
		await expect( page.locator( '.rf-upi-qr' ) ).toHaveAttribute(
			'data-upi-uri',
			/^upi:\/\/pay\?/
		);

		await page.getByRole( 'button', { name: /Confirm & Settle/i } ).click();
		await expect( page.getByRole( 'status' ) ).toContainText( /settled/i );
	} );

	test( '3. Takeaway Queue supports multiple unsettled orders', async ( { page } ) => {
		await loginToWp( page, ADMIN_USER, ADMIN_PASS );
		await page.goto( '/pos/' );

		await page.getByRole( 'button', { name: /Queue \(/i } ).click();
		await page.getByRole( 'button', { name: '+ New Takeaway' } ).click();
		await expect( page.getByRole( 'status' ) ).toContainText( /Takeaway/i );

		await page.getByRole( 'button', { name: '+ New Takeaway' } ).click();
		const tokens = page.locator( '.rf-token-card' );
		expect( await tokens.count() ).toBeGreaterThanOrEqual( 2 );

		await tokens.nth( 0 ).click();
		await tokens.nth( 1 ).click();
	} );

	test( '4. WhatsApp signed bill link and PDF endpoint return 200 OK', async ( { page, request } ) => {
		await loginToWp( page, ADMIN_USER, ADMIN_PASS );
		await page.goto( '/pos/' );
		const { restUrl, nonce } = await getRestContext( page );

		// Create & settle via REST to verify signed bill + PDF endpoint directly.
		const createRes = await request.post( `${ restUrl }orders`, {
			headers: { 'X-WP-Nonce': nonce },
			data: {
				order_type: 'takeaway',
				customer_phone: '9876543210',
				items: [ { name: 'Cold Coffee', price: 200, qty: 1 } ],
			},
		} );
		expect( createRes.ok() ).toBeTruthy();
		const order = await createRes.json();

		const settleRes = await request.post( `${ restUrl }orders/${ order.id }/settle`, {
			headers: { 'X-WP-Nonce': nonce },
			data: {
				payments: [ { mode: 'cash', amount: order.grand_total, ref: '' } ],
			},
		} );
		expect( settleRes.ok() ).toBeTruthy();
		const settled = await settleRes.json();

		expect( settled.wa_share_url ).toContain( 'https://wa.me/' );
		expect( settled.bill_url ).toContain( `/restroflow-bill/${ order.id }/` );

		const billRes = await request.get( settled.bill_url );
		expect( billRes.status() ).toBe( 200 );

		const pdfRes = await request.get( settled.pdf_url );
		expect( pdfRes.status() ).toBe( 200 );
		expect( pdfRes.headers()[ 'content-type' ] ).toContain( 'application/pdf' );
	} );

	test( '5. Role Guard blocks Captain from settling bills', async ( { page, request } ) => {
		await loginToWp( page, CAPTAIN_USER, CAPTAIN_PASS );
		await page.goto( '/pos/' );

		await expect( page.getByTestId( 'rf-settle-btn' ) ).toHaveCount( 0 );

		const { restUrl, nonce } = await getRestContext( page );
		const res = await request.post( `${ restUrl }orders/1/settle`, {
			headers: { 'X-WP-Nonce': nonce },
			data: { payments: [ { mode: 'cash', amount: 100 } ] },
		} );
		expect( [ 401, 403 ] ).toContain( res.status() );
	} );
} );
