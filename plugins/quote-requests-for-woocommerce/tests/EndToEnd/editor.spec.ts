import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { cli, keepOptions } from './cli';

const QUOTE = 'tiparna-quote-requests/quote';
const PREVIEWS = [
	'Waiting for your answer',
	'Quote details',
	'Conditions',
	'Accept quote',
	'Messages',
	'Billing address',
	'Show quote',
];

test.describe( 'Block editor', () => {
	let pageId: number | null = null;
	let quote: { id: number; key: string } | null = null;
	let restoreOptions: () => void;

	test.beforeAll( () => {
		restoreOptions = keepOptions( { woocommerce_coming_soon: 'no' } );
		quote = JSON.parse(
			cli(
				'eval',
				`$quote = tiparna_qrwc_create_quote();
				$quote->set_billing_email( 'qrwc-e2e@example.org' );
				$quote->set_billing_city( 'Arlington' );
				$quote->set_conditions( 'Half in advance.' );
				$quote->set_status( 'quote-waiting' );
				$quote->save();
				echo wp_json_encode( array( 'id' => $quote->get_id(), 'key' => $quote->get_order_key() ) );`
			)
		);
	} );

	test.afterAll( async ( { requestUtils } ) => {
		restoreOptions();
		cli(
			'eval',
			`tiparna_qrwc_get_quote( ${ quote?.id } )?->delete( true );`
		);
		if ( null !== pageId ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/pages/${ pageId }`,
				params: { force: true },
			} );
		}
	} );

	test( 'a shop arranges the page of a quote', async ( {
		admin,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page', title: 'Your offer' } );
		await editor.insertBlock( { name: QUOTE } );
		for ( const text of PREVIEWS ) {
			await expect(
				editor.canvas.getByText( text ).first()
			).toBeVisible();
		}

		// A customer accepts what the page shows, so WordPress keeps the parts of the offer from being removed by accident.
		await editor.selectBlocks(
			editor.canvas.locator( `[data-type="${ QUOTE }-conditions"]` )
		);
		await editor.clickBlockToolbarButton( 'Options' );
		await expect(
			page.getByRole( 'menuitem', { name: 'Unlock' } )
		).toBeVisible();
		await expect(
			page.getByRole( 'menuitem', { name: 'Delete' } )
		).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );

		await editor.selectBlocks(
			editor.canvas.locator( `[data-type="${ QUOTE }-addresses"]` )
		);
		await editor.clickBlockOptionsMenuItem( 'Delete' );
		pageId = await editor.publishPost();

		const customer = await page
			.context()
			.browser()
			?.newContext( {
				storageState: { cookies: [], origins: [] },
				viewport: { width: 375, height: 800 },
			} );
		const visit = await customer?.newPage();
		await visit?.goto(
			new URL(
				`/?page_id=${ pageId }&quote_id=${ quote?.id }&quote_key=${ quote?.key }`,
				page.url()
			).href
		);
		const block = visit!.locator( '.tiparna-quote-requests' );
		await expect( block ).toContainText( 'Half in advance.' );
		await expect(
			block.getByRole( 'button', { name: 'Accept quote' } )
		).toBeVisible();
		await expect( block ).not.toContainText( 'Arlington' );
		const results = await new AxeBuilder( { page: visit! } )
			.include( '.tiparna-quote-requests' )
			.analyze();
		expect( results.violations ).toEqual( [] );
		await customer?.close();
	} );
} );
