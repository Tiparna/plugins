import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import type { Locator, Page } from '@playwright/test';
import { cli, keepOptions } from './cli';

const SAVED = 'Your settings have been saved.';

const tabTo = async ( page: Page, target: Locator ): Promise< void > => {
	for ( let presses = 0; presses < 10; presses++ ) {
		await page.keyboard.press( 'Tab' );
		if (
			await target.evaluate(
				( element ) => element === element.ownerDocument.activeElement
			)
		) {
			return;
		}
	}

	throw new Error( 'Tab never reached the element.' );
};

const save = async ( page: Page ): Promise< void > => {
	await tabTo( page, page.getByRole( 'button', { name: 'Save changes' } ) );
	await page.keyboard.press( 'Enter' );
	await page.waitForLoadState();
	await expect( page.getByText( SAVED ) ).toBeVisible();
};

test.describe( 'Settings tab', () => {
	let restoreOptions: () => void;

	test.beforeAll( () => {
		restoreOptions = keepOptions( { tiparna_qrwc_delete_data: 'no' } );
	} );

	test.afterAll( () => restoreOptions() );

	test( 'saves the uninstall consent by keyboard, in a form without accessibility violations', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'admin.php',
			'page=wc-settings&tab=tiparna-quote-requests'
		);
		const consent = page.getByRole( 'checkbox', {
			name: "Delete the plugin's settings when it is uninstalled",
		} );
		await expect( consent ).not.toBeChecked();

		await consent.focus();
		await page.keyboard.press( 'Space' );
		await save( page );
		await expect( consent ).toBeChecked();
		expect( cli( 'option', 'get', 'tiparna_qrwc_delete_data' ) ).toBe(
			'yes'
		);

		const results = await new AxeBuilder( { page } )
			.include( '#mainform' )
			.analyze();
		expect( results.violations ).toEqual( [] );
	} );
} );
