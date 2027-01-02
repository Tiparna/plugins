import type { Page } from '@playwright/test';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { cli, keepOptions } from './cli';
import { expectAccessible, QUOTE, visit } from './visitor';

type Product = { id: number; url: string };
type Shop = {
	customer: number;
	pages: number[];
	page: string;
	blockForm: string;
	table: Product;
	shirt: Product;
};

const REQUEST_BUTTON = 'Request a quote';
const ON_REQUEST = 'is on your quote request, which is not sent yet.';

// WooCommerce tells its own scripts the same.
const getCart = async ( page: Page ): Promise< string[] > => {
	const cart = ( await (
		await page.request.get( '/?rest_route=/wc/store/v1/cart' )
	).json() ) as { items: { name: string; quantity: number }[] };
	return cart.items.map( ( item ) => `${ item.quantity } × ${ item.name }` );
};

// The products and the message of each request from an address, as the shop stores them.
const getRequests = ( email: string ): string[][] =>
	JSON.parse(
		cli(
			'eval',
			`echo wp_json_encode( array_map( static fn ( WC_Order $quote ): array => array( ...array_values( array_map( static fn ( WC_Order_Item $item ): string => $item->get_quantity() . ' × ' . $item->get_name(), $quote->get_items() ) ), $quote->get_customer_note() ), wc_get_orders( array( 'type' => 'tiparna_shop_quote', 'status' => 'all', 'billing_email' => '${ email }', 'limit' => -1 ) ) ), JSON_UNESCAPED_UNICODE );`
		)
	) as string[][];

test.describe( 'Requests', () => {
	let restoreOptions: () => void;
	let shop: Shop;

	test.beforeAll( () => {
		restoreOptions = keepOptions( {
			woocommerce_coming_soon: 'no',
			tiparna_qrwc_requests_enabled: 'yes',
			tiparna_qrwc_requests_customers: 'all',
			tiparna_qrwc_requests_products: 'all',
			tiparna_qrwc_requests_ask_address: 'no',
			tiparna_qrwc_request_page: '',
		} );
		shop = JSON.parse(
			cli(
				'eval',
				`global $wpdb;
				$last = (int) $wpdb->get_var( "SELECT MAX( ID ) FROM $wpdb->posts" );
				do_action( 'woocommerce_update_options_tiparna-quote-requests_requests' );
				$table = new WC_Product_Simple();
				$table->set_props( array( 'name' => 'E2E table', 'regular_price' => '100', 'manage_stock' => true, 'stock_quantity' => 5 ) );
				$table->save();
				$size = new WC_Product_Attribute();
				$size->set_name( 'Size' );
				$size->set_options( array( 'Small', 'Large' ) );
				$size->set_visible( true );
				$size->set_variation( true );
				$shirt = new WC_Product_Variable();
				$shirt->set_props( array( 'name' => 'E2E shirt', 'attributes' => array( $size ) ) );
				$shirt->save();
				$large = new WC_Product_Variation();
				$large->set_props( array( 'parent_id' => $shirt->get_id(), 'attributes' => array( 'size' => 'Large' ), 'regular_price' => '20' ) );
				$large->save();
				$form = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E block form', 'post_content' => '<!-- wp:woocommerce/single-product {"productId":' . $table->get_id() . '} --><div class="wp-block-woocommerce-single-product"><!-- wp:woocommerce/add-to-cart-with-options /--></div><!-- /wp:woocommerce/single-product -->' ) );
				$customer = new WC_Customer();
				$customer->set_props( array( 'username' => 'qrwc-e2e-requester', 'password' => 'password', 'email' => 'qrwc-e2e-requester@example.org', 'billing_first_name' => 'Ada', 'billing_last_name' => 'Lovelace' ) );
				$customer->save();
				echo wp_json_encode( array(
					'customer' => $customer->get_id(),
					'pages' => array_values( array_filter( array( $form, (int) get_option( 'tiparna_qrwc_request_page' ) ), static fn ( int $id ): bool => $id > $last ) ),
					'page' => get_permalink( (int) get_option( 'tiparna_qrwc_request_page' ) ),
					'blockForm' => get_permalink( $form ),
					'table' => array( 'id' => $table->get_id(), 'url' => $table->get_permalink() ),
					'shirt' => array( 'id' => $shirt->get_id(), 'url' => $shirt->get_permalink() ),
				) );`
			)
		) as Shop;
	} );

	const requestTable = async ( page: Page ): Promise< void > => {
		await page.goto( shop.table.url );
		await page
			.getByRole( 'button', { name: REQUEST_BUTTON, exact: true } )
			.click();
		await expect( page.getByText( ON_REQUEST ) ).toBeVisible();
		await page.goto( shop.page );
	};

	const enterContact = async (
		page: Page,
		email: string
	): Promise< void > => {
		await page.getByLabel( 'First name' ).fill( 'Grace' );
		await page.getByLabel( 'Last name' ).fill( 'Hopper' );
		await page.getByLabel( 'Email address' ).fill( email );
	};

	// All rows share the table, and come from one address, which can send one request in ten seconds.
	test.beforeEach( () => {
		cli(
			'eval',
			`global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}wc_rate_limits WHERE rate_limit_key LIKE 'tiparna\\_qrwc\\_%'" ); wc_update_product_stock( ${ shop.table.id }, 5 );`
		);
	} );

	test.afterAll( () => {
		cli(
			'eval',
			`foreach ( array( 'qrwc-e2e-visitor@example.org', 'qrwc-e2e-hurried@example.org', 'qrwc-e2e-curious@example.org', 'qrwc-e2e-requester@example.org' ) as $email ) {
				foreach ( wc_get_orders( array( 'type' => 'tiparna_shop_quote', 'status' => 'all', 'billing_email' => $email, 'limit' => -1 ) ) as $quote ) {
					$quote->delete( true );
				}
			}
			foreach ( array( ${ shop.table.id }, ${ shop.shirt.id } ) as $id ) {
				wc_get_product( $id )->delete( true );
			}
			foreach ( array( ${ shop.pages.join() } ) as $id ) {
				wp_delete_post( $id, true );
			}`
		);
		cli( 'user', 'delete', String( shop.customer ), '--yes' );
		restoreOptions();
	} );

	test( 'a visitor without an account sends one request and keeps their cart', async ( {
		browser,
		baseURL,
	} ) => {
		const page = await visit( browser, baseURL );
		const request = page.locator( QUOTE );

		await page.goto( shop.table.url );
		await page
			.getByRole( 'button', { name: 'Add to cart', exact: true } )
			.first()
			.click();
		await expect
			.poll( () => getCart( page ) )
			.toEqual( [ '1 × E2E table' ] );

		await page.goto( shop.shirt.url );
		await page.getByLabel( 'Size' ).selectOption( 'Large' );
		await page
			.getByRole( 'button', { name: REQUEST_BUTTON, exact: true } )
			.click();
		await expect( page.getByText( ON_REQUEST ) ).toBeVisible();

		await page.goto( '/shop/' );
		await page
			.getByRole( 'button', { name: `${ REQUEST_BUTTON }: “E2E table”` } )
			.click();
		await expect( page.getByText( ON_REQUEST ) ).toBeVisible();
		await page.getByRole( 'link', { name: 'review and send it' } ).click();
		await expect( page ).toHaveURL( shop.page );
		await expect( request ).toContainText( 'E2E shirt – Large' );
		await expectAccessible( page );

		await page.getByLabel( 'Your message' ).fill( 'For six people.' );
		await page.getByLabel( 'E2E table quantity' ).fill( '3' );
		await page.getByLabel( 'E2E table quantity' ).press( 'Tab' );
		await expect( request ).toContainText( '$320.00' );
		await expect(
			page.getByRole( 'spinbutton', {
				name: 'E2E table quantity',
				exact: true,
			} )
		).toHaveValue( '3' );
		await page
			.getByRole( 'button', { name: /^Remove “E2E shirt/ } )
			.click();
		await expect( request ).not.toContainText( 'E2E shirt' );
		await expect( request ).toContainText( '$300.00' );

		await page.getByRole( 'button', { name: 'Send request' } ).click();
		await expect(
			page.getByText( 'Email address is a required field.' )
		).toBeVisible();
		await expect( page.getByLabel( 'Your message' ) ).toHaveValue(
			'For six people.'
		);
		await expectAccessible( page );

		await enterContact( page, 'qrwc-e2e-visitor@example.org' );
		await page.getByRole( 'button', { name: 'Send request' } ).dblclick();

		await expect( page ).toHaveURL( /your-quote\/.*quote_key=/ );
		await expect(
			page.getByText( 'We have received your request' )
		).toBeVisible();
		await expect( request ).toContainText( 'E2E table' );
		expect( getRequests( 'qrwc-e2e-visitor@example.org' ) ).toEqual( [
			[ '3 × E2E table', 'For six people.' ],
		] );
		expect( await getCart( page ) ).toEqual( [ '1 × E2E table' ] );
		await page.goto( shop.page );
		await expect( request ).toContainText(
			'There are no products on your quote request.'
		);
		await page.context().close();
	} );

	// Some themes put buttons around a quantity, and plugins for bundles print quantities nobody can change.
	test( 'a quantity changed while the shop still answers stays, and no change goes round in circles', async ( {
		browser,
		baseURL,
	} ) => {
		const page = await visit( browser, baseURL );
		const request = page.locator( QUOTE );
		const quantity = page.getByLabel( 'E2E table quantity' );
		const more = page.getByRole( 'button', { name: 'One more' } );
		const part =
			'<tr><td><input type="number" name="cart[part][qty]" value="2" disabled></td></tr>';
		let sent = 0;
		let answer = (): void => {};
		const held = new Promise< void >( ( resolve ) => {
			answer = resolve;
		} );

		await requestTable( page );
		await request
			.locator( 'tbody' )
			.evaluate(
				( body, html ) => body.insertAdjacentHTML( 'beforeend', html ),
				part
			);
		await quantity.evaluate( ( field: HTMLInputElement ) => {
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.textContent = 'One more';
			field.labels?.[ 0 ]?.append( field ); // As a theme's own template can have it.
			button.addEventListener( 'click', () => {
				field.stepUp();
				field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
			field.closest( 'td' )?.append( button );
		} );
		await page.route( shop.page, async ( route ) => {
			const notice =
				sent++ === 0 ? '<p role="status">The lamp has left.</p>' : '';
			const { html } = ( await ( await route.fetch() ).json() ) as {
				html: string;
			};
			await held;
			await route.fulfill( {
				json: {
					html: html
						.replace( '</tbody>', `${ part }</tbody>` )
						.replace( 'quantity</label>', 'quantity, new</label>' )
						.replace(
							'data-region="notices">',
							`data-region="notices">${ notice }`
						),
				},
			} );
		} );

		await more.click();
		await quantity.fill( '4' );
		answer();
		await expect( request ).toContainText( '$400.00' );
		await expect( page.getByText( 'The lamp has left.' ) ).toBeVisible(); // The shop told so in the answer before.
		await more.click();
		await expect( request ).toContainText( '$500.00' );

		await expect(
			page.getByLabel( 'E2E table quantity, new', { exact: true } )
		).toHaveValue( '5' );
		expect( sent ).toBeLessThan( 5 ); // The browser can tell of the typed number once more as the keyboard leaves the field.
		await page.context().close();
	} );

	test( 'a request pressed during a change waits for it, and stays unsent while the shop has something to say', async ( {
		browser,
		baseURL,
	} ) => {
		const page = await visit( browser, baseURL );
		const request = page.locator( QUOTE );
		const quantity = page.getByLabel( 'E2E table quantity' );
		const send = page.getByRole( 'button', { name: 'Send request' } );
		let notice =
			'<p role="alert">Not that many.</p><p role="status">The chair has left.</p>';
		let isSent = false;
		let answer = (): void => {};
		let held = new Promise< void >( ( resolve ) => {
			answer = resolve;
		} );

		await requestTable( page );
		await enterContact( page, 'qrwc-e2e-hurried@example.org' );
		await page.route( shop.page, async ( route ) => {
			if ( route.request().isNavigationRequest() ) {
				isSent ||= route.request().method() === 'POST';
				await route.continue();
				return;
			}

			const { html } = ( await ( await route.fetch() ).json() ) as {
				html: string;
			};
			const added = notice;
			notice = '';
			await held;
			await route.fulfill( {
				json: {
					html: html.replace(
						'data-region="notices">',
						`data-region="notices">${ added }`
					),
				},
			} );
		} );

		// The shop tells only once, in the answer to the first change, that it has taken a product out. What it refused there is of no use any more.
		await page.setViewportSize( { width: 390, height: 500 } );
		await quantity.fill( '2' );
		await quantity.blur();
		await quantity.fill( '3' );
		await send.click();
		answer();
		await expect( request ).toContainText( '$300.00' );
		await expect(
			page.getByText( 'The chair has left.' )
		).toBeInViewport();
		await expect( page.getByText( 'Not that many.' ) ).toHaveCount( 0 );

		// Somebody else buys meanwhile.
		cli( 'eval', `wc_update_product_stock( ${ shop.table.id }, 3 );` );
		held = new Promise< void >( ( resolve ) => {
			answer = resolve;
		} );
		notice =
			'<p role="status" style="height: 600px">The lamp has left.</p>';
		await quantity.fill( '5' );
		await quantity.blur();
		await quantity.fill( '4' );
		await send.click();
		answer();
		await expect(
			page.getByText( 'we do not have enough "E2E table"' )
		).toBeInViewport();
		await expect( page.getByText( 'The lamp has left.' ) ).toBeAttached();
		await expect( quantity ).toHaveValue( '3' );
		expect( isSent ).toBe( false );

		held = new Promise< void >( ( resolve ) => {
			answer = resolve;
		} );
		await quantity.fill( '2' );
		await send.click();
		answer();
		await expect( page ).toHaveURL( /your-quote\/.*quote_key=/ );
		await expect( request ).toContainText( 'E2E table × 2' );
		await page.context().close();
	} );

	test( 'a request that a change leaves empty is not sent', async ( {
		browser,
		baseURL,
	} ) => {
		const page = await visit( browser, baseURL );
		await requestTable( page );
		await enterContact( page, 'qrwc-e2e-hurried@example.org' );
		let isSent = false;
		page.on( 'request', ( sent ) => {
			isSent ||= sent.isNavigationRequest() && sent.method() === 'POST';
		} );

		await page.getByLabel( 'E2E table quantity' ).fill( '0' );
		await page.getByRole( 'button', { name: 'Send request' } ).click();

		await expect( page.locator( QUOTE ) ).toContainText(
			'There are no products on your quote request.'
		);
		await expect(
			page.getByText( 'Do you have an account? Log in' )
		).toBeHidden();
		await expect(
			page.getByRole( 'button', { name: 'Send request' } )
		).toBeHidden();
		expect( isSent ).toBe( false );
		await page.context().close();
	} );

	test( 'an account logs in on the page, keeps its products and finds the request among its quotes', async ( {
		browser,
		baseURL,
	} ) => {
		const page = await visit( browser, baseURL );

		await requestTable( page );
		await page.getByText( 'Do you have an account? Log in' ).click();
		await page
			.getByLabel( 'Username or email' )
			.fill( 'qrwc-e2e-requester' );
		await page
			.getByLabel( 'Password', { exact: false } )
			.first()
			.fill( 'password' );
		await page.getByRole( 'button', { name: 'Login' } ).click();

		await expect( page ).toHaveURL( shop.page );
		await expect( page.locator( QUOTE ) ).toContainText( 'E2E table' );
		await expect( page.getByLabel( 'Email address' ) ).toHaveValue(
			'qrwc-e2e-requester@example.org'
		);
		await expect( page.getByLabel( 'First name' ) ).toHaveValue( 'Ada' );
		await page.getByRole( 'button', { name: 'Send request' } ).click();
		await expect(
			page.getByText( 'We have received your request' )
		).toBeVisible();

		await page.goto( '/my-account/quotes/' );
		await expect( page.locator( '.woocommerce' ).last() ).toContainText(
			'Request'
		);
		expect( getRequests( 'qrwc-e2e-requester@example.org' ) ).toEqual( [
			[ '1 × E2E table', '' ],
		] );
		await page.context().close();
	} );

	// The script of that form takes each of its buttons for the cart's.
	test( "the button in WooCommerce's block for adding to the cart leaves the cart empty", async ( {
		browser,
		baseURL,
	} ) => {
		const page = await visit( browser, baseURL );

		await page.goto( shop.blockForm );
		await page
			.getByRole( 'spinbutton', { name: 'quantity' } )
			.first()
			.fill( '2' );
		await page.getByRole( 'button', { name: REQUEST_BUTTON } ).click();
		await expect( page.getByText( ON_REQUEST ) ).toBeVisible();

		expect( await getCart( page ) ).toEqual( [] );
		await page.goto( shop.page );
		await expect( page.getByLabel( 'E2E table quantity' ) ).toHaveValue(
			'2'
		);
		await page.context().close();
	} );

	// WooCommerce's scripts refuse a variation that cannot be bought, and hold its price.
	test( 'a shop that sells only by quote tells no price before it sends one', async ( {
		browser,
		baseURL,
	} ) => {
		const page = await visit( browser, baseURL );
		const button = page.getByRole( 'button', {
			name: REQUEST_BUTTON,
			exact: true,
		} );
		const expectNoPrice = async (): Promise< void > =>
			expect( await page.content() ).not.toMatch(
				/\b(?:[12]00|20|220)\.00/
			);
		const restoreSelling = keepOptions( {
			tiparna_qrwc_disable_purchase: 'yes',
			tiparna_qrwc_hide_price: 'yes',
		} );

		try {
			await page.goto( '/shop/' );
			await expect(
				page.getByText( 'Price on request' ).first()
			).toBeVisible();
			await expectNoPrice();

			await page.goto( shop.table.url );
			await expect(
				page.locator( 'form.cart' ).getByRole( 'button' )
			).toHaveText( [ REQUEST_BUTTON ] );
			await expectNoPrice();
			await button.click();
			await expect( page.getByText( ON_REQUEST ) ).toBeVisible();

			await page.goto( shop.shirt.url );
			await page.getByLabel( 'Size' ).selectOption( 'Large' );
			await expectNoPrice();
			await button.click();
			await expect( page.getByText( ON_REQUEST ) ).toBeVisible();

			await page.goto( shop.blockForm );
			await expectNoPrice();
			await page
				.getByRole( 'spinbutton', { name: 'quantity' } )
				.first()
				.press( 'Enter' );
			await expect( page.getByText( ON_REQUEST ) ).toBeVisible();

			await page.goto( shop.page );
			await expect(
				page.getByText( 'You get the prices with our quote.' )
			).toBeVisible();
			await expectNoPrice();
			await expectAccessible( page );
			await enterContact( page, 'qrwc-e2e-curious@example.org' );
			await page.getByRole( 'button', { name: 'Send request' } ).click();
			await expect( page ).toHaveURL( /your-quote\/.*quote_key=/ );
			await expectNoPrice();
		} finally {
			restoreSelling();
		}

		expect( getRequests( 'qrwc-e2e-curious@example.org' ) ).toEqual( [
			[ '2 × E2E table', '1 × E2E shirt - Large', '' ],
		] );
		expect(
			cli(
				'eval',
				`echo wc_get_orders( array( 'type' => 'tiparna_shop_quote', 'status' => 'all', 'billing_email' => 'qrwc-e2e-curious@example.org' ) )[0]->get_total();`
			)
		).toBe( '220.00' );
		await page.context().close();
	} );
} );
