import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { keepOptions } from './cli';

// The tests environment stores orders in WooCommerce's order tables. The Integration suite covers the posts storage.
test.describe( 'Linked orders', () => {
	const orders: number[] = [];

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of orders ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wc/v3/orders/${ id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'a child created from the order screen links back to its parent and shows its depth in the orders list', async ( {
		page,
		requestUtils,
	} ) => {
		const parent = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/orders',
			data: {
				status: 'pending',
				billing: { email: 'guest@example.com' },
			},
		} );
		orders.push( parent.id );

		await page.goto(
			`/wp-admin/admin.php?page=wc-orders&action=edit&id=${ parent.id }`
		);
		const box = page.locator( '#tiparna-linked-orders' );
		await expect( box ).toContainText( 'There are no attached children.' );
		await box.getByRole( 'link', { name: 'Add new child order' } ).click();

		// The parent's own editor URL also names an id, so the wait is for another one.
		await page.waitForURL(
			( url ) =>
				'edit' === url.searchParams.get( 'action' ) &&
				String( parent.id ) !== url.searchParams.get( 'id' )
		);
		const child = Number(
			new URL( page.url() ).searchParams.get( 'id' ) ?? 0
		);
		orders.push( child );
		expect( child ).not.toBe( parent.id );
		await expect(
			page.locator(
				'#tiparna-linked-orders .tiparna-linked-orders__parent'
			)
		).toContainText( `Order #${ parent.id }` );
		const boxResults = await new AxeBuilder( { page } )
			.include( '#tiparna-linked-orders' )
			.analyze();
		expect( boxResults.violations ).toEqual( [] );

		await page.goto( '/wp-admin/admin.php?page=wc-orders' );
		await expect( page.locator( 'thead #tiparna_lowc_depth' ) ).toHaveText(
			'Depth'
		);
		await expect(
			page.locator( `#order-${ child } td.column-tiparna_lowc_depth` )
		).toHaveText( 'Child (level 2)' );
		await expect(
			page.locator( `#order-${ parent.id } td.column-tiparna_lowc_depth` )
		).toHaveText( 'Root' );
		// The Actions column is hidden until a user shows it, so its links are checked in place.
		for ( const action of [
			'view-all-customer-orders',
			'view-all-linked-orders',
		] ) {
			await expect(
				page.locator( `#order-${ parent.id } a.${ action }` )
			).toHaveAttribute( 'target', '_blank' );
		}
		const listResults = await new AxeBuilder( { page } )
			.include( '#tiparna_lowc_depth_filter_dropdown' )
			.analyze();
		expect( listResults.violations ).toEqual( [] );
	} );

	test( 'the plugin row opens the section on the Advanced tab', async ( {
		page,
	} ) => {
		const restore = keepOptions( { tiparna_lowc_max_depth: '3' } );

		try {
			await page.goto( '/wp-admin/plugins.php' );
			await page
				.locator( 'tr[data-slug="linked-orders-for-woocommerce"]' )
				.getByRole( 'link', { name: 'View settings' } )
				.click();

			await expect( page ).toHaveURL(
				/tab=advanced&section=tiparna-linked-orders/
			);
			await expect(
				page.getByLabel( 'Maximum linked orders depth' )
			).toHaveValue( '3' );
			const results = await new AxeBuilder( { page } )
				.include( '#mainform' )
				.analyze();
			expect( results.violations ).toEqual( [] );
		} finally {
			restore();
		}
	} );
} );
