import AxeBuilder from '@axe-core/playwright';
import type { Browser, Page } from '@playwright/test';
import { expect } from '@wordpress/e2e-test-utils-playwright';

export const QUOTE = '.tiparna-quote-requests';

// A context takes the config's storage state, the administrator's session, unless it names its own.
export const visit = async (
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

export const expectAccessible = async ( page: Page ): Promise< void > => {
	const results = await new AxeBuilder( { page } ).include( QUOTE ).analyze();
	expect( results.violations ).toEqual( [] );
};
