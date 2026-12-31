import AxeBuilder from '@axe-core/playwright';
import type { Browser, Page } from '@playwright/test';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { cli, keepOptions } from './cli';

type Quote = { id: number; url: string };

const QUOTE = '.tiparna-quote-requests';

// A context takes the config's storage state, the administrator's session, unless it names its own.
const visit = async (
	browser: Browser,
	baseURL: string | undefined
): Promise< Page > =>
	(
		await browser.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
			viewport: { width: 375, height: 800 },
		} )
	).newPage();

const expectAccessible = async ( page: Page ): Promise< void > => {
	const results = await new AxeBuilder( { page } ).include( QUOTE ).analyze();
	expect( results.violations ).toEqual( [] );
};

// The tests environment stores orders in WooCommerce's order tables. The Integration suite covers the posts storage.
test.describe( 'Customers', () => {
	let customer: number;
	let restoreOptions: () => void;
	const quotes: number[] = [];

	const createQuote = ( customerId: number ): Quote => {
		const quote = JSON.parse(
			cli(
				'eval',
				`$quote = tiparna_qrwc_create_quote( array( 'customer_id' => ${ customerId } ) );
				$quote->set_billing_email( 'qrwc-e2e@example.org' );
				$quote->set_conditions( 'Half in advance.' );
				$fee = new WC_Order_Item_Fee();
				$fee->set_props( array( 'name' => 'Repair', 'amount' => '20', 'total' => '20' ) );
				$quote->add_item( $fee );
				$quote->set_total( '20' );
				$quote->set_status( 'quote-waiting' );
				$quote->save();
				echo wp_json_encode( array( 'id' => $quote->get_id(), 'url' => $quote->get_view_order_url() ) );`
			)
		) as Quote;
		quotes.push( quote.id );
		return quote;
	};

	test.beforeAll( () => {
		// A new store shows its pages as coming soon to everyone but its managers, so the rows open it while they run.
		restoreOptions = keepOptions( {
			woocommerce_coming_soon: 'no',
			woocommerce_bacs_settings: { enabled: 'yes' },
			tiparna_qrwc_require_decline_reason: 'yes',
		} );
		customer = Number(
			cli(
				'user',
				'create',
				'qrwc-e2e-customer',
				'qrwc-e2e@example.org',
				'--role=customer',
				'--user_pass=password',
				'--porcelain'
			)
		);
	} );

	test.afterAll( () => {
		restoreOptions();
		cli(
			'eval',
			`foreach ( ${ JSON.stringify( quotes ) } as $id ) {
				$quote = tiparna_qrwc_get_quote( $id );
				$quote?->get_accepted_order()?->delete( true );
				$quote?->delete( true );
			}`
		);
		cli( 'user', 'delete', String( customer ), '--yes' );
	} );

	test( 'a customer without an account accepts a quote by its link and pays for the order', async ( {
		browser,
		baseURL,
	} ) => {
		const quote = createQuote( 0 );
		const page = await visit( browser, baseURL );

		await page.goto( quote.url );
		await expect( page.locator( QUOTE ) ).toContainText(
			'Waiting for your answer'
		);
		await expect( page.locator( QUOTE ) ).toContainText(
			'Half in advance.'
		);
		await expectAccessible( page );
		await page.getByRole( 'button', { name: 'Accept quote' } ).click();

		await expect( page ).toHaveURL( /order-pay/ );
		await expect( page.locator( '#order_review' ) ).toContainText(
			'$20.00'
		);
		await page.getByRole( 'button', { name: 'Pay for order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );

		await page.goto( quote.url );
		await expect( page.locator( QUOTE ) ).toContainText( 'Accepted' );
		await expect(
			page.getByRole( 'button', { name: 'Accept quote' } )
		).toHaveCount( 0 );
		await page.getByRole( 'link', { name: 'View the order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );
		await page.context().close();
	} );

	test( 'an account logs in from the look-up form and declines its quote with a reason', async ( {
		browser,
		baseURL,
	} ) => {
		const quote = createQuote( customer );
		const page = await visit( browser, baseURL );

		await page.goto( '/your-quote/' );
		await expectAccessible( page );
		await page.getByLabel( 'Quote number' ).fill( `#${ quote.id }` );
		await page.getByLabel( 'Email address' ).fill( 'qrwc-e2e@example.org' );
		await page.getByRole( 'button', { name: 'Show quote' } ).click();
		await expect( page.locator( QUOTE ) ).toContainText(
			'Please log in to your account to see this quote.'
		);
		await expect( page.locator( QUOTE ) ).not.toContainText( 'Repair' );

		await page
			.getByLabel( 'Username or email' )
			.fill( 'qrwc-e2e-customer' );
		await page
			.getByLabel( 'Password', { exact: false } )
			.first()
			.fill( 'password' );
		await page.getByRole( 'button', { name: 'Login' } ).click();
		await expect(
			page.getByRole( 'heading', { name: `Quote #${ quote.id }` } )
		).toBeVisible();

		await page.getByText( 'Decline this quote' ).click();
		await expectAccessible( page );
		await page.getByRole( 'button', { name: 'Decline quote' } ).click();
		await expect( page.getByLabel( 'Why do you decline?' ) ).toBeFocused();
		await page.getByLabel( 'Why do you decline?' ).fill( 'Too late.' );
		await page.getByRole( 'button', { name: 'Decline quote' } ).click();
		await expect( page.locator( QUOTE ) ).toContainText( 'Declined' );

		await page.getByRole( 'link', { name: 'Quotes', exact: true } ).click();
		await expect(
			page.getByRole( 'row', { name: String( quote.id ) } )
		).toContainText( 'Declined' );
		await page.context().close();
	} );
} );
