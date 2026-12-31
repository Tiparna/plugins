import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { keepOptions } from './cli';

const LIST = '/wp-admin/admin.php?page=wc-orders--tiparna_shop_quote';

const getId = ( page: Page ): number =>
	Number( new URL( page.url() ).searchParams.get( 'id' ) ?? 0 );

const expectAccessible = async (
	page: Page,
	selector: string
): Promise< void > => {
	const results = await new AxeBuilder( { page } )
		.include( selector )
		.analyze();
	expect( results.violations ).toEqual( [] );
};

// The tests environment stores orders in WooCommerce's order tables. The Integration suite covers the posts storage.
test.describe( 'Quotes', () => {
	const created: number[] = [];
	let restoreOptions: () => void;

	test.beforeAll( () => {
		restoreOptions = keepOptions( { tiparna_qrwc_validity_days: '14' } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		restoreOptions();
		for ( const id of created ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wc/v3/orders/${ id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'staff make a quote by hand, send it and find it in the list', async ( {
		page,
	} ) => {
		await page.goto( LIST );
		await page.getByRole( 'link', { name: 'Add quote' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Add new quote' } )
		).toBeVisible();
		created.push( Number( await page.locator( '#post_ID' ).inputValue() ) );

		const customer = page.locator( '.order_data_column' ).nth( 1 );
		await customer.locator( 'a.edit_address' ).first().click();
		await customer.getByLabel( 'First name' ).fill( 'Ada' );
		await customer.getByLabel( 'Last name' ).fill( 'Lovelace' );
		await expect( page.locator( '#_payment_method' ) ).toBeHidden();

		page.once( 'dialog', ( dialog ) => dialog.accept( '20' ) );
		await page.getByRole( 'button', { name: 'Add item(s)' } ).click();
		await page.getByRole( 'button', { name: 'Add fee' } ).click();
		await expect( page.locator( '#order_fee_line_items tr' ) ).toHaveCount(
			1
		);
		await expect(
			page.locator( '#woocommerce-order-items' )
		).toContainText( 'Quote Total' );

		const terms = page.locator( '#tiparna_qrwc_terms' );
		const day = terms.locator( 'input[type="date"]' );
		await expect(
			terms.getByLabel( '14 days from the day it goes to the customer' )
		).toBeChecked();
		await expect( day ).toBeHidden();
		await terms.getByLabel( 'Until the end of this day' ).check();
		await day.press( 'Backspace' );
		await terms.getByLabel( 'No end date' ).check();
		await expect( day ).toBeVisible();
		await terms.getByLabel( 'Until the end of this day' ).check();
		await day.fill( '2099-01-15' );
		await terms.getByLabel( 'Conditions' ).fill( 'Half in advance.' );
		await expectAccessible( page, '#tiparna_qrwc_terms' );

		await page
			.locator( '#order_status' )
			.selectOption( { label: 'Waiting on customer' } );
		await page
			.getByRole( 'button', { name: 'Create', exact: true } )
			.click();

		await expect( page.getByText( 'Quote updated.' ) ).toBeVisible();
		await expect( page.locator( '#order_status' ) ).toHaveValue(
			'wc-quote-waiting'
		);
		await expect(
			page.getByText( 'The items of this quote are no longer editable.' )
		).toBeVisible();
		await expect(
			page.getByRole( 'button', { name: 'Refund' } )
		).toHaveCount( 0 );
		await expect( page.locator( '#order_fee_line_items' ) ).toContainText(
			'20.00'
		);
		await expect( day ).toHaveValue( '2099-01-15' );
		await expect( terms.getByLabel( 'Conditions' ) ).toHaveValue(
			'Half in advance.'
		);

		await page.goto( LIST );
		const row = page.locator( `#order-${ created[ 0 ] }` );
		await expect( row.locator( '.column-order_number' ) ).toContainText(
			'Ada Lovelace'
		);
		await expect( row.locator( 'td.column-order_status' ) ).toHaveText(
			'Waiting on customer'
		);
		await expect(
			row.locator( 'td.column-tiparna_qrwc_valid_until' )
		).toHaveText( 'January 15, 2099' );
		await expectAccessible( page, 'td.column-tiparna_qrwc_valid_until' );
		await expectAccessible( page, 'td.column-order_status' );

		await row.locator( 'a.order-preview' ).click();
		const preview = page.locator( '.wc-order-preview' );
		await expect( preview ).toContainText( 'Waiting on customer' );
		await preview.getByRole( 'link', { name: 'Edit' } ).click();
		await expect(
			page.getByRole( 'heading', { name: 'Edit quote' } )
		).toBeVisible();
		expect( getId( page ) ).toBe( created[ 0 ] );
	} );

	test( 'the button on an order opens a quote for its customer and leaves a note on both', async ( {
		page,
		requestUtils,
	} ) => {
		const order = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/orders',
			data: {
				status: 'completed',
				billing: { first_name: 'Grace', last_name: 'Hopper' },
			},
		} );
		created.push( order.id );
		await page.goto(
			`/wp-admin/admin.php?page=wc-orders&action=edit&id=${ order.id }`
		);
		await expectAccessible( page, '[value="tiparna_qrwc_create_quote"]' );
		await page.getByRole( 'button', { name: 'Create quote' } ).click();

		await expect(
			page.getByRole( 'heading', { name: 'Edit quote' } )
		).toBeVisible();
		const quote = getId( page );
		created.push( quote );
		expect( quote ).not.toBe( order.id );
		await expect( page.locator( '#order_data' ) ).toContainText(
			'Grace Hopper'
		);
		await expect(
			page.getByText( `Quote created from order #${ order.id }.` )
		).toBeVisible();

		await page.goto(
			`/wp-admin/admin.php?page=wc-orders&action=edit&id=${ order.id }`
		);
		await expect(
			page.getByText( `Quote #${ quote } created from this order.` )
		).toBeVisible();
	} );
} );
