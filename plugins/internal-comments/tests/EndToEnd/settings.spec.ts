import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import { cli, keepOptions } from './cli';

test.describe( 'Settings page', () => {
	let restore = (): void => {};

	test.beforeAll( () => {
		restore = keepOptions( { tiparna_ic_post_types: [] } );
	} );

	test.afterAll( () => restore() );

	test( 'the registered page saves and clears the post types', async ( {
		admin,
		page,
	} ) => {
		const posts = page.getByRole( 'checkbox', { name: 'Posts' } );
		const save = page.getByRole( 'button', { name: 'Save Changes' } );

		await admin.visitAdminPage(
			'options-general.php',
			'page=tiparna-internal-comments'
		);
		await posts.check();
		await save.click();
		await expect( posts ).toBeChecked();
		expect(
			cli( 'option', 'get', 'tiparna_ic_post_types', '--format=json' )
		).toBe( '["post"]' );

		await posts.uncheck();
		await save.click();
		await expect( posts ).not.toBeChecked();
		expect(
			cli( 'option', 'get', 'tiparna_ic_post_types', '--format=json' )
		).toBe( '[]' );
	} );
} );
