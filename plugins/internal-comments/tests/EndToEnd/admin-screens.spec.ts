import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

import { keepOptions } from './cli';

test.describe( 'Posts list and Comments screen', () => {
	let post = 0;
	let restore = (): void => {};

	test.beforeAll( async ( { requestUtils } ) => {
		restore = keepOptions( { tiparna_ic_post_types: [ 'post' ] } );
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
		// WordPress's own stylesheet draws the bubble.
		await expect(
			row.locator( 'a.post-com-count > .comment-count' )
		).not.toHaveCSS( 'background-color', 'rgba(0, 0, 0, 0)' );

		await row.getByRole( 'button', { name: 'Quick view' } ).click();
		const popover = page.getByRole( 'dialog', {
			name: '1 internal comment',
		} );
		await expect( popover ).toContainText( 'Seen in the list' );
		const results = await new AxeBuilder( { page } )
			.include( `#tiparna-internal-comments-quick-view-${ post }` )
			.analyze();
		expect( results.violations ).toEqual( [] );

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

		const cell = row.locator( '.column-tiparna-internal-comments' );
		await expect( cell ).toContainText( '1 internal comment' );
		await expect( cell.locator( '[aria-hidden="true"]' ) ).toBeHidden();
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
