import type { Locator, Page } from '@playwright/test';
import type { Admin } from '@wordpress/e2e-test-utils-playwright';

// The block editor folds the classic meta boxes into a pane below the content, whose resize handle covers the middle of its toggle.
export const openMetaBox = async (
	admin: Admin,
	page: Page,
	post: number
): Promise< { box: Locator; status: Locator } > => {
	await admin.editPost( post );
	const toggle = page.getByRole( 'button', { name: 'Meta Boxes' } );
	if ( ( await toggle.getAttribute( 'aria-expanded' ) ) === 'false' ) {
		await toggle.press( 'Enter' );
	}

	const box = page.locator( '#tiparna-internal-comments' );
	return { box, status: box.locator( '.tiparna-internal-comments__status' ) };
};
