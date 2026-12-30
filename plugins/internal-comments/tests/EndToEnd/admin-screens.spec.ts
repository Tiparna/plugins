import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import { keepOptions } from './cli';

test.describe( 'Posts list and Comments screen', () => {
	let post = 0;
	let restore = (): void => {};

	test.beforeAll( async ( { requestUtils } ) => {
		restore = keepOptions( {
			tiparna_ic_post_types: [ 'post', 'product' ],
		} );
		post = (
			await requestUtils.rest< { id: number } >( {
				method: 'POST',
				path: '/wp/v2/posts',
				data: { title: 'Listed', status: 'publish' },
			} )
		).id;
		await requestUtils.rest( {
			method: 'POST',
			path: `/internal-comments/v1/posts/${ post }/comments`,
			data: { content: 'Seen in the list' },
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		restore();
	} );

	test( 'the quick view shows a post’s internal comments', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		const row = page.locator( `#post-${ post }` );
		await expect(
			row.locator( '.column-tiparna-internal-comments' )
		).toContainText( '1' );
		const bubble = row.getByRole( 'button', {
			name: '1 internal comment on “Listed”',
		} );
		// WordPress's own stylesheet draws the bubble.
		const count = bubble.locator( '.comment-count' );
		await expect( count ).not.toHaveCSS(
			'background-color',
			'rgba(0, 0, 0, 0)'
		);
		const resting = await count.evaluate(
			( element ) => getComputedStyle( element ).backgroundColor
		);
		await bubble.hover();
		await expect( count ).not.toHaveCSS( 'background-color', resting );

		await bubble.click();
		const popover = page.getByRole( 'dialog', {
			name: '1 internal comment on “Listed”',
		} );
		await expect( popover ).toContainText( 'Seen in the list' );
		await expect(
			popover.getByRole( 'link', { name: 'View on the Comments screen' } )
		).toHaveAttribute( 'href', new RegExp( `p=${ post }&comment_type=` ) );
		const results = await new AxeBuilder( { page } )
			.include( `#tiparna-internal-comments-quick-view-${ post }` )
			.analyze();
		expect( results.violations ).toEqual( [] );

		const close = popover.getByRole( 'button', { name: 'Close' } );
		const closeBox = await close.boundingBox();
		const comment = await popover.getByRole( 'listitem' ).boundingBox();
		expect(
			( closeBox?.y ?? 0 ) + ( closeBox?.height ?? 0 )
		).toBeLessThanOrEqual( comment?.y ?? 0 );
		await close.click();
		await expect( popover ).toBeHidden();

		await bubble.click();
		await page.keyboard.press( 'Escape' );
		await expect( popover ).toBeHidden();
	} );

	test( 'a phone shows the column’s count once', async ( {
		admin,
		page,
	} ) => {
		await page.setViewportSize( { width: 375, height: 800 } );
		await admin.visitAdminPage( 'edit.php' );
		const row = page.locator( `#post-${ post }` );
		await row.getByRole( 'button', { name: 'Show more details' } ).click();

		const bubble = row.locator(
			'.column-tiparna-internal-comments .post-com-count'
		);
		await expect( bubble ).toContainText( '1 internal comment' );
		await expect( bubble.locator( '.comment-count' ) ).toBeHidden();
	} );

	// Quick Edit replaces the row, and its quick view with it.
	test( 'the quick view still loads after a Quick Edit', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		const row = page.locator( `#post-${ post }` );
		await row.getByRole( 'link', { name: 'Listed' } ).first().hover();
		await row.getByRole( 'button', { name: 'Quick edit' } ).click();
		await page
			.locator( `#edit-${ post }` )
			.getByRole( 'button', { name: 'Update' } )
			.click();

		await row
			.getByRole( 'button', { name: '1 internal comment on “Listed”' } )
			.click();
		await expect( page.locator( ':popover-open' ) ).toContainText(
			'Seen in the list'
		);
	} );

	// WooCommerce's widths for the products list's own columns fill the table.
	test( 'the products list leaves the column room', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const product = await requestUtils.rest< { id: number } >( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Listed product' },
		} );

		try {
			await admin.visitAdminPage( 'edit.php', 'post_type=product' );
			const heading = await page
				.locator( 'thead .column-tiparna-internal-comments' )
				.boundingBox();
			expect( heading?.width ).toBeGreaterThan( 80 );
		} finally {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wc/v3/products/${ product.id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'the Comments screen lists internal comments under their own view', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'edit-comments.php',
			'comment_type=tiparna_internal'
		);

		await expect( page.locator( '#the-comment-list' ) ).toContainText(
			'Seen in the list'
		);

		await admin.visitAdminPage( 'edit-comments.php' );
		await expect( page.locator( '#the-comment-list' ) ).not.toContainText(
			'Seen in the list'
		);
	} );

	test( 'an internal comment’s edit screen shows only what saving changes', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'edit-comments.php',
			'comment_type=tiparna_internal'
		);
		const href = await page
			.locator( '#the-comment-list' )
			.getByRole( 'link', { name: 'Edit this comment' } )
			.first()
			.getAttribute( 'href' );
		const id = new URL( href ?? '', page.url() ).searchParams.get( 'c' );

		await admin.visitAdminPage(
			'comment.php',
			`action=editcomment&c=${ id ?? '' }`
		);

		await expect( page.locator( '#content' ) ).toHaveValue(
			'Seen in the list'
		);
		for ( const selector of [
			'#namediv',
			'#comment-status',
			'.misc-pub-curtime',
			'.misc-pub-reply-to',
		] ) {
			await expect( page.locator( selector ) ).toBeHidden();
		}
	} );
} );
