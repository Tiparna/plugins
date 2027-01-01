<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Admin;

use Automattic\WooCommerce\Admin\PageController;
use Automattic\WooCommerce\Internal\Admin\Orders\ListTable as WooCommerceListTable;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Admin\AdminScreens;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;

#[CoversClass( AdminScreens::class )]
final class AdminScreensTest extends TestCase {
	use CreatesQuotesTrait;
	use OpensScreensTrait;

	protected const array HINTS = array(
		'quote-waiting'  => 'To edit the items, change the quote\'s status back to "New request".',
		'quote-accepted' => 'The items cannot be changed while the quote has this status.',
	);

	protected const string STYLE = Plugin::SLUG . '-quotes-screens';

	#[After]
	protected function clear_request(): void {
		unset( $_GET['page'], $_GET['action'], $_GET['id'], $_REQUEST['bulk_action'], $_REQUEST['changed'], $_REQUEST['security'], $GLOBALS['post_type'] );
		$GLOBALS['pagenow'] = 'index.php';
		wp_dequeue_style( self::STYLE );
		wp_deregister_style( self::STYLE );
	}

	// WooCommerce counts a customer's orders by the statuses alone when they are in its order tables, and stores the count.
	#[DataProvider( 'storages' )]
	public function test_woocommerce_knows_the_quotes_statuses_on_their_list_alone( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$statuses = wc_get_order_statuses();
		self::assertArrayNotHasKey( 'wc-quote-waiting', $statuses );

		$this->open_list();
		self::assertSame( 'Waiting on customer', wc_get_order_statuses()['wc-quote-waiting'] ?? null );
		self::assertSame( $statuses, \array_intersect_key( wc_get_order_statuses(), $statuses ) );
		$this->open_editor( $this->create_quote() );
		self::assertSame( $statuses, wc_get_order_statuses() );

		$this->open_list( 'shop_order' );
		self::assertSame( $statuses, wc_get_order_statuses() );
		$this->open_editor( $this->create_order() );
		self::assertSame( $statuses, wc_get_order_statuses() );
	}

	public static function replaced_texts(): array {
		return array(
			'heading'          => array( 'Order', 'src/Internal/Admin/Orders/ListTable.php' ),
			'preview'          => array( 'Order #%s', 'src/Internal/Admin/Orders/ListTable.php' ),
			'locked-row'       => array( 'Order %s is locked.', 'src/Internal/Admin/Orders/ListTable.php' ),
			'total'            => array( 'Order Total', 'includes/admin/meta-boxes/views/html-order-items.php' ),
			'search'           => array( 'Search orders', 'src/Internal/Admin/Orders/ListTable.php' ),
			'search-by'        => array( 'Order ID', 'src/Internal/Admin/Orders/ListTable.php' ),
			'preview-edit'     => array( 'Edit this order', 'src/Internal/Admin/Orders/ListTable.php' ),
			'customer-note'    => array( 'Customer notes about the order', 'includes/admin/meta-boxes/class-wc-meta-box-order-data.php' ),
			'empty-list'       => array( 'When you receive a new order, it will appear here.', 'src/Internal/Admin/Orders/ListTable.php' ),
			'custom-fields'    => array( 'Custom fields can be used to add extra metadata to an order that you can %1$suse in your theme%2$s.', 'src/Internal/Admin/Orders/MetaBoxes/CustomMetaBox.php' ),
			'locked-items'     => array( 'This order is no longer editable.', 'includes/admin/meta-boxes/views/html-order-items.php' ),
			'unlock-items'     => array( 'To edit this order change the status back to "Pending payment"', 'includes/admin/meta-boxes/views/html-order-items.php' ),
			'take-over'        => array( '%s is currently editing this order. Do you want to take over?', 'src/Internal/Admin/Orders/EditLock.php' ),
			'erase-data'       => array( 'This action cannot be reversed. Are you sure you wish to erase personal data from the selected orders?', 'includes/admin/class-wc-admin-assets.php' ),
			'note-added'       => array( 'Order note added.', 'includes/admin/class-wc-admin-assets.php' ),
			'notes-missing'    => array( 'Could not load order notes.', 'includes/admin/meta-boxes/class-wc-meta-box-order-notes.php' ),
			'fee'              => array( 'Amounts are before tax, and percentages apply to the order items after discounts.', 'includes/admin/class-wc-admin-assets.php' ),
			'count-trashed'    => array( '%s order moved to the Trash.', 'src/Internal/Admin/Orders/ListTable.php' ),
			'count-restored'   => array( '%s order restored from the Trash.', 'src/Internal/Admin/Orders/ListTable.php' ),
			'count-deleted'    => array( '%s order permanently deleted.', 'src/Internal/Admin/Orders/ListTable.php' ),
			'count-anonymized' => array( 'Removed personal data from %s order.', 'src/Internal/Admin/Orders/ListTable.php' ),
			'count-locked'     => array( '%s order not updated, somebody is editing it.', 'includes/admin/class-wc-admin-post-types.php' ),
		);
	}

	// A text WooCommerce rewords or translates with a context would say order again without any error.
	#[DataProvider( 'replaced_texts' )]
	public function test_a_text_woocommerce_prints_about_an_order_speaks_of_a_quote( string $text, string $file ): void {
		$is_count = \str_starts_with( (string) $this->dataName(), 'count-' );
		$plural   = \str_replace( array( 'order', 'editing it' ), array( 'orders', 'editing them' ), $text );
		$get      = static fn ( int $number = 2 ): string => $is_count ? apply_filters( 'ngettext_woocommerce', 1 === $number ? $text : $plural, $text, $plural, $number, 'woocommerce' ) : apply_filters( 'gettext_woocommerce', $text, $text, 'woocommerce' );
		self::assertMatchesRegularExpression( ( $is_count ? '/_n' : '/_[_e]' ) . "\(\s*'" . \preg_quote( $text, '/' ) . "'/", (string) \file_get_contents( WC()->plugin_path() . "/$file" ) );
		self::assertSame( $is_count ? $plural : $text, $get() );

		$this->open_list();

		if ( $is_count ) {
			self::assertSame( array( \str_replace( 'order', 'quote', $text ), \str_replace( 'order', 'quote', $plural ) ), array( $get( 1 ), $get() ) );
			return;
		}

		self::assertMatchesRegularExpression( '/quote/i', $get() );
		self::assertDoesNotMatchRegularExpression( '/order/i', $get() );
		self::assertSame( \substr_count( $text, '%' ), \substr_count( $get(), '%' ) );
	}

	// No quote takes anything from the stock, and a note on one that staff have not sent yet goes out in no email.
	public static function untrue_texts(): array {
		return array(
			'stock'          => array( "You may need to manually restore the item's stock.", '', 'includes/admin/class-wc-admin-assets.php' ),
			'note-button'    => array( 'Send note to customer →', 'Add note for the customer', 'includes/admin/meta-boxes/class-wc-meta-box-order-notes.php' ),
			'email-settings' => array( 'Preview or edit %s', '', 'includes/admin/meta-boxes/class-wc-meta-box-order-notes.php' ),
			'note-sent'      => array( 'Order note added and emailed to the customer.', 'Quote note added.', 'includes/admin/class-wc-admin-assets.php' ),
			'note-label'     => array( 'Sent to customer', 'For the customer', 'includes/admin/meta-boxes/views/html-order-notes.php' ),
			'note-deleted'   => array( 'Are you sure you wish to delete this note? This action cannot be undone. Caution: This only removes the note from your records — it does not recall the email already sent to the customer.', 'Are you sure you wish to delete this note? This action cannot be undone, and it does not recall an email that went out with the note.', 'includes/admin/class-wc-admin-assets.php' ),
		);
	}

	#[DataProvider( 'untrue_texts' )]
	public function test_a_quotes_editor_does_not_say_what_holds_for_orders_alone( string $text, string $expected, string $file ): void {
		self::assertMatchesRegularExpression( "/_[_e]\(\s*(['\"])" . \preg_quote( $text, '/' ) . "\\1, 'woocommerce'/", (string) \file_get_contents( WC()->plugin_path() . "/$file" ) );

		$this->open_editor( $this->create_quote() );

		self::assertSame( $expected, apply_filters( 'gettext_woocommerce', $text, $text, 'woocommerce' ) );
	}

	public static function notes_to_customers(): array {
		return array(
			'quote' => array( 'create_quote', 'For the customer' ),
			'order' => array( 'create_order', 'Sent to customer' ),
		);
	}

	// WooCommerce's editor loads the notes again in an AJAX request, which has no screen, once one was added.
	#[DataProvider( 'notes_to_customers' )]
	public function test_a_note_to_a_customer_does_not_count_as_sent_on_a_quote( string $create, string $label ): void {
		$this->open_screen( 'dashboard', '' );
		$order = $this->$create();
		$order->add_order_note( 'Which colour?', 1 );
		$_POST['order_id']    = (string) $order->get_id();
		$_REQUEST['security'] = wp_create_nonce( 'get-order-notes' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', static fn (): \Closure => static fn (): never => throw new \LogicException( 'Done.' ) );

		\ob_start();
		try {
			do_action( 'wp_ajax_woocommerce_get_order_notes' );
		} catch ( \LogicException ) {
			$html = \json_decode( (string) \ob_get_contents(), true )['data']['html'] ?? '';
		} finally {
			\ob_end_clean();
		}

		self::assertStringContainsString( 'Which colour?', $html ?? '' );
		self::assertStringContainsString( ">$label<", $html ?? '' );
	}

	#[DataProvider( 'storages' )]
	public function test_the_item_box_says_what_makes_a_quote_editable( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		foreach ( self::HINTS as $status => $hint ) {
			$quote = $this->create_quote( $status );
			$this->open_editor( $quote );

			$box = $this->render_box( array( \WC_Meta_Box_Order_Items::class, 'output' ), $quote );

			self::assertStringContainsString( 'The items of this quote are no longer editable.', self::text( $box->body ) );
			self::assertStringContainsString( 'Quote Total', self::text( $box->body ) );
			self::assertSame( $hint, $box->querySelector( '.wc-order-bulk-actions .woocommerce-help-tip' )?->getAttribute( 'aria-label' ) );
		}
	}

	public function test_the_item_box_names_no_status_the_quote_cannot_take(): void {
		$quote = $this->create_quote( 'quote-waiting' );
		$this->open_editor( $quote );
		add_filter( 'quote_requests_for_woocommerce/quote/can_change_status', '__return_false' );

		try {
			$box = $this->render_box( array( \WC_Meta_Box_Order_Items::class, 'output' ), $quote );
			self::assertSame( self::HINTS['quote-accepted'], $box->querySelector( '.wc-order-bulk-actions .woocommerce-help-tip' )?->getAttribute( 'aria-label' ) );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote/can_change_status', '__return_false' );
		}
	}

	// WooCommerce prints the item box again in the AJAX request of each change to the items, which has no screen.
	public function test_the_item_box_speaks_of_a_quote_away_from_the_quotes_screens_too(): void {
		$quote = $this->create_quote( 'quote-waiting' );
		$order = $this->create_order( array( 'status' => 'completed' ) );
		$this->open_list( 'shop_order' );

		self::assertStringContainsString( 'This order is no longer editable.', $this->print_items( $order ) );
		self::assertStringContainsString( 'The items of this quote are no longer editable.', $this->print_items( $quote ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_list_speaks_of_quotes_when_it_is_empty_and_once_an_action_ran( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->open_list();
		$GLOBALS['pagenow']      = 'edit.php';
		$GLOBALS['post_type']    = 'tiparna_shop_quote';
		$_REQUEST['bulk_action'] = 'removed_personal_data';
		$_REQUEST['changed']     = '2';

		$GLOBALS['wp_query'] = new \WP_Query();

		$none = static fn (): \stdClass => new \stdClass();
		add_filter( 'wp_count_posts', $none );

		\ob_start();
		$list = $this->woocommerce_list();
		$hpos ? $list->render_blank_state() : do_action( 'manage_posts_extra_tablenav', 'bottom' );
		$hpos ? $list->bulk_action_notices() : do_action( 'admin_notices' );
		$text = self::text( self::parse( (string) \ob_get_clean() )->body );
		remove_filter( 'wp_count_posts', $none );

		self::assertStringContainsString( 'When you receive or add a quote, it will appear here.', $text );
		self::assertStringContainsString( 'Removed personal data from 2 quotes.', $text );
	}

	#[DataProvider( 'storages' )]
	public function test_a_saved_or_trashed_quote_is_confirmed_as_a_quote( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->open_editor( $this->create_quote() );
		$messages = apply_filters( $hpos ? 'woocommerce_order_updated_messages' : 'post_updated_messages', array() )['tiparna_shop_quote'] ?? array();
		self::assertSame( array( 'Quote updated.', 'Quote updated.' ), array( $messages[1] ?? null, $messages[4] ?? null ) );

		$this->open_list();
		$_REQUEST['bulk_action'] = 'trashed';
		$_REQUEST['changed']     = '1';
		\ob_start();
		$this->woocommerce_list()->bulk_action_notices();
		$printed  = self::text( self::parse( (string) \ob_get_clean() )->body );
		$messages = apply_filters( 'bulk_post_updated_messages', array(), \array_fill_keys( array( 'updated', 'locked', 'deleted', 'trashed', 'untrashed' ), 1 ) );
		self::assertSame( '1 quote moved to the Trash.', $hpos ? $printed : \sprintf( $messages['tiparna_shop_quote']['trashed'] ?? '', 1 ) );
	}

	#[DataProvider( 'storages' )]
	public function test_woocommerces_header_and_the_stylesheet_load_on_the_quotes_screens( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$shows = function ( string $screen ): array {
			$this->clear_request();
			PageController::get_instance()->determine_current_page();
			\ob_start(); // WooCommerce prints its preload links here.
			do_action( 'admin_enqueue_scripts', $screen );
			\ob_end_clean();

			return array( PageController::get_instance()->is_connected_page(), wp_style_is( self::STYLE ) );
		};

		self::assertSame( array( true, true ), $shows( $this->open_list() ) );
		self::assertSame( array( true, true ), $shows( $this->open_editor( $this->create_quote() ) ) );
		self::assertSame( array( false, false ), $shows( $this->open_screen( 'edit-post', 'post' ) ) );
		self::assertFalse( $shows( $this->open_list( 'shop_order' ) )[1] );
	}

	#[DataProvider( 'storages' )]
	public function test_the_list_looks_and_works_like_the_list_of_orders( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$class = $hpos ? 'woocommerce_page_wc-orders' : 'post-type-shop_order';

		$this->open_list();
		self::assertContains( $class, \explode( ' ', apply_filters( 'admin_body_class', 'acme' ) ) );
		self::assertContains( 'acme', \explode( ' ', apply_filters( 'admin_body_class', 'acme' ) ) );

		$this->open_screen( 'edit-post', 'post' );
		self::assertNotContains( $class, \explode( ' ', apply_filters( 'admin_body_class', 'acme' ) ) );
	}

	// The preview links every order to the orders' own editor, where WooCommerce dies over a quote.
	public function test_the_orders_editor_sends_a_quote_to_its_own(): void {
		$this->use_storage( true, false );
		$quote = $this->create_quote();
		$stop  = static fn ( string $location ): never => throw new \UnexpectedValueException( $location );
		$opens = function ( \WC_Order $order ) use ( $stop ): ?string {
			$_GET = array(
				'page' => 'wc-orders',
				'id'   => (string) $order->get_id(),
			);
			add_filter( 'wp_redirect', $stop );
			try {
				$this->open_screen( wc_get_page_screen_id( 'shop_order' ), 'shop_order', 'edit' );
			} catch ( \UnexpectedValueException $redirect ) {
				return $redirect->getMessage();
			} finally {
				remove_filter( 'wp_redirect', $stop );
			}

			return null;
		};

		self::assertSame( $quote->get_edit_order_url(), $opens( $quote ) );
		self::assertNull( $opens( $this->create_order() ) );
	}

	protected function print_items( \WC_Order $order ): string { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The view reads it.
		\ob_start();
		include WC_ABSPATH . 'includes/admin/meta-boxes/views/html-order-items.php';

		return self::text( self::parse( (string) \ob_get_clean() )->body );
	}

	protected function woocommerce_list(): WooCommerceListTable {
		return new WooCommerceListTable();
	}
}
