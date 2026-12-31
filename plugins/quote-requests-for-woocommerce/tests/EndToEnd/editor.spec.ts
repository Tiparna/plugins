import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { cli, keepOptions } from './cli';
import { expectAccessible, QUOTE, visit } from './visitor';

const BLOCK = 'tiparna-quote-requests/quote';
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
	let quote: { id: number; key: string };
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
			`tiparna_qrwc_get_quote( ${ quote.id } )?->delete( true );`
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
		baseURL,
		browser,
		editor,
		page,
	} ) => {
		await admin.createNewPost( { postType: 'page', title: 'Your offer' } );
		await editor.insertBlock( { name: BLOCK } );
		for ( const text of PREVIEWS ) {
			await expect(
				editor.canvas.getByText( text ).first()
			).toBeVisible();
		}

		// A customer accepts what the page shows, so a shop has to unlock the parts of the offer before it can take one away.
		const select = ( name: string ) =>
			editor.selectBlocks(
				editor.canvas.locator( `[data-type="${ BLOCK }-${ name }"]` )
			);
		const option = ( name: string ) =>
			page.getByRole( 'menuitem', { name: new RegExp( `^${ name }` ) } );
		for ( const name of [ 'items', 'conditions', 'answer' ] ) {
			await select( name );
			await editor.clickBlockToolbarButton( 'Options' );
			await expect( option( 'Unlock' ) ).toBeVisible();
			await expect( option( 'Delete' ) ).toHaveCount( 0 );
			await expect( option( 'Hide' ) ).toHaveCount( 0 );
			await page.keyboard.press( 'Escape' );
		}

		await select( 'addresses' );
		await editor.clickBlockToolbarButton( 'Options' );
		await expect( option( 'Hide' ) ).toBeVisible();
		await option( 'Delete' ).click();
		pageId = await editor.publishPost();

		const customer = await visit( browser, baseURL );
		await customer.goto(
			`/?page_id=${ pageId }&quote_id=${ quote.id }&quote_key=${ quote.key }`
		);
		const block = customer.locator( QUOTE );
		await expect( block ).toContainText( 'Half in advance.' );
		await expect(
			block.getByRole( 'button', { name: 'Accept quote' } )
		).toBeVisible();
		await expect( block ).not.toContainText( 'Arlington' );
		await expectAccessible( customer );
		await customer.context().close();
	} );
} );
