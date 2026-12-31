<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Migrations;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\LoadsAdminScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class MigrationsTest extends TestCase {
	use CreatesQuotesTrait;
	use LoadsAdminScreensTrait;
	use RestoresOptionsTrait;

	protected const string REVISION = Plugin::PREFIX . '_revision';

	protected const array OPTIONS = array( Options::DELETE_DATA, ...self::COPIED, ...self::V1, 'quote_requests_for_woocommerce_version', 'woocommerce_queue_flush_rewrite_rules', 'tiparna_ic_post_types', 'dws-internal-comments_general' );

	// The options the copy of v1's settings writes, beside the uninstall consent.
	protected const array COPIED = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_requests_terms_product_cat',
		'tiparna_qrwc_requests_terms_product_tag',
		'tiparna_qrwc_requests_ask_shipping_address',
		'tiparna_qrwc_validity_days',
		'tiparna_qrwc_linked_orders_link_quotes',
		'tiparna_qrwc_linked_orders_quotes_as_children',
		'tiparna_qrwc_require_decline_reason',
		'tiparna_qrwc_price_disclaimer',
		'tiparna_qrwc_request_button_text',
		'tiparna_qrwc_removed_from_list_message',
		'tiparna_qrwc_tracking_page',
		'woocommerce_tiparna_qrwc_new_request_settings',
		'woocommerce_tiparna_qrwc_cancelled_request_settings',
		'woocommerce_tiparna_qrwc_declined_quote_settings',
		'woocommerce_tiparna_qrwc_customer_request_received_settings',
		'woocommerce_tiparna_qrwc_customer_quote_ready_settings',
	);

	protected const array V1 = array(
		'dws-qrwc_requests_enabled',
		'dws-qrwc_requests_valid-customers',
		'dws-qrwc_requests_valid-products',
		'dws-qrwc_requests_valid-products-categories',
		'dws-qrwc_requests_valid-products-tags',
		'dws-qrwc_requests_disable-shipping-fields',
		'dws-qrwc_linked-orders-for-wc-integration_allow-quotes-linking',
		'dws-qrwc_linked-orders-for-wc-integration_allow-quotes-as-order-children',
		'dws-qrwc_plugin_remove-data-uninstall',
		'dws-qrwc_request-messages_price-subject-to-change',
		'dws-qrwc_request-lists_add-to-list-text',
		'dws-qrwc_request-list-messages_removed-invalid-product-from-list',
		'dws-qrwc_general_tracking-page',
		'woocommerce_dws_new_quote_request_settings',
		'woocommerce_dws_cancelled_quote_request_settings',
		'woocommerce_dws_rejected_quote_settings',
		'woocommerce_dws_customer_processing_quote_request_settings',
		'woocommerce_dws_customer_waiting_quote_request_settings',
	);

	// What the copy stores on a site where v1 ran and nobody saved its settings.
	protected const array V1_DEFAULTS = array(
		'tiparna_qrwc_requests_enabled'                 => 'no',
		'tiparna_qrwc_requests_customers'               => 'logged_in',
		'tiparna_qrwc_requests_products'                => 'all',
		'tiparna_qrwc_requests_terms_product_cat'       => array(),
		'tiparna_qrwc_requests_terms_product_tag'       => array(),
		'tiparna_qrwc_requests_ask_shipping_address'    => 'no',
		'tiparna_qrwc_validity_days'                    => '0',
		'tiparna_qrwc_linked_orders_link_quotes'        => 'no',
		'tiparna_qrwc_linked_orders_quotes_as_children' => 'no',
		'tiparna_qrwc_delete_data'                      => 'no',
	);

	#[After]
	protected function restore_the_revision(): void {
		update_option( self::REVISION, \count( Migrations::get_steps() ) );
	}

	// The runner's time budget lasts for its request, and this process's bootstrap spends it when it migrates a new site, so the row runs as a request of its own.
	#[RunInSeparateProcess]
	public function test_the_runner_stores_only_the_defaults_on_a_new_site_and_autoloads_them(): void {
		global $wpdb;
		$this->delete_options();
		update_option( self::REVISION, 0 );

		tiparna_qrwc_plugin()->migrations?->run();

		self::assertSame( \count( Migrations::get_steps() ), MigrationRunner::get_revision( self::REVISION ) );
		self::assertSame(
			array(
				'tiparna_qrwc_delete_data'               => 'no',
				'tiparna_qrwc_validity_days'             => '14',
				'tiparna_qrwc_linked_orders_link_quotes' => 'no',
				'tiparna_qrwc_linked_orders_quotes_as_children' => 'no',
				'tiparna_qrwc_require_decline_reason'    => 'no',
			),
			\array_diff_key( $this->stored( array( Options::DELETE_DATA, ...self::COPIED ) ), array( 'tiparna_qrwc_tracking_page' => null ) )
		);
		self::assertSame( \array_fill( 0, \count( Options::get_defaults() ), 'on' ), $wpdb->get_col( $wpdb->prepare( "SELECT autoload FROM $wpdb->options WHERE option_name IN ( " . \implode( ', ', \array_fill( 0, \count( Options::get_defaults() ), '%s' ) ) . ' )', \array_keys( Options::get_defaults() ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Reads the stored autoload flags.
	}

	public function test_a_shop_gets_one_page_for_its_quotes_and_keeps_the_one_it_has(): void {
		$create = Migrations::get_steps()[ \count( Migrations::get_steps() ) - 1 ];
		delete_option( 'tiparna_qrwc_tracking_page' );
		update_option( 'woocommerce_queue_flush_rewrite_rules', 'no' );
		$create();
		$made = (int) get_option( 'tiparna_qrwc_tracking_page' );
		self::assertSame( array( 'publish', '<!-- wp:tiparna-quote-requests/quote /-->', 'yes' ), array( get_post_status( $made ), get_post_field( 'post_content', $made ), get_option( 'woocommerce_queue_flush_rewrite_rules' ) ) );

		// v1's page holds the old shortcode, which still works.
		$old = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Angebot',
				'post_content' => '[dws_qrwc_quote_tracking]',
			)
		);
		update_option( 'tiparna_qrwc_tracking_page', (string) $old );
		$pages = static fn (): int => (int) wp_count_posts( 'page' )->publish;
		$count = $pages();

		try {
			$create();
			self::assertSame( array( (string) $old, $count, '[dws_qrwc_quote_tracking]' ), array( (string) get_option( 'tiparna_qrwc_tracking_page' ), $pages(), get_post_field( 'post_content', $old ) ) );

			delete_option( 'tiparna_qrwc_tracking_page' );
			$create();
			self::assertSame( array( $made, $count ), array( (int) get_option( 'tiparna_qrwc_tracking_page' ), $pages() ) );
		} finally {
			wp_delete_post( $old, true );
		}
	}

	public static function failures_of_the_page(): array {
		return array(
			'page'      => array( 'wp_insert_post_empty_content', '__return_true' ),
			'option'    => array( 'pre_update_option_tiparna_qrwc_tracking_page', '__return_false' ),
			'addresses' => array( 'pre_update_option_woocommerce_queue_flush_rewrite_rules', static fn (): string => 'no' ),
		);
	}

	// A step that throws runs again.
	#[DataProvider( 'failures_of_the_page' )]
	public function test_the_step_fails_where_the_shop_gets_no_page( string $hook, callable $fail ): void {
		$page = get_option( 'tiparna_qrwc_tracking_page' );
		foreach ( get_posts( array( 'post_type' => 'page', 's' => 'tiparna-quote-requests/quote' ) ) as $post ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One short line.
			wp_delete_post( $post->ID, true );
		}
		delete_option( 'tiparna_qrwc_tracking_page' );
		update_option( 'woocommerce_queue_flush_rewrite_rules', 'no' );
		add_filter( $hook, $fail );

		try {
			Migrations::get_steps()[5]();
			self::fail( 'The step finished.' );
		} catch ( \RuntimeException $exception ) {
			self::assertSame( 'The page for quotes could not be stored.', $exception->getMessage() );
		} finally {
			remove_filter( $hook, $fail );
			Migrations::get_steps()[5]();
			$this->stored_options['tiparna_qrwc_tracking_page'] = get_option( 'tiparna_qrwc_tracking_page' ); // The site keeps the new page.
		}

		self::assertNotSame( $page, get_option( 'tiparna_qrwc_tracking_page' ) );
		self::assertSame( 'publish', get_post_status( (int) get_option( 'tiparna_qrwc_tracking_page' ) ) );
	}

	// The step runs for whoever opens the first page after an update, such as an administrator who reads wp-admin in another language.
	public function test_the_page_is_made_in_the_sites_language(): void {
		$create = Migrations::get_steps()[5];
		wp_delete_post( (int) get_option( 'tiparna_qrwc_tracking_page' ), true );
		$name = static fn ( string $translation, string $text ): string => 'Your quote' === $text ? 'Your quote in ' . determine_locale() : $translation;
		$user = get_user_by( 'id', 1 );
		update_user_meta( 1, 'locale', 'de_DE' );
		wp_set_current_user( 1 );
		set_current_screen( 'dashboard' );
		add_filter( 'gettext_quote-requests-for-woocommerce', $name, 10, 2 );

		try {
			self::assertSame( 'de_DE', determine_locale() );
			$create();
			self::assertSame( 'de_DE', determine_locale() );
		} finally {
			remove_filter( 'gettext_quote-requests-for-woocommerce', $name );
			unset( $GLOBALS['current_screen'] );
			wp_set_current_user( 0 );
			delete_user_meta( $user->ID, 'locale' );
		}

		$page = (int) get_option( 'tiparna_qrwc_tracking_page' );
		self::assertSame( 'Your quote in en_US', get_post_field( 'post_title', $page ) );
		wp_delete_post( $page, true );
		$create();
		$this->stored_options['tiparna_qrwc_tracking_page'] = get_option( 'tiparna_qrwc_tracking_page' ); // The site keeps the new page.
	}

	// v1 let staff take an accepted quote back and left it the number of its order.
	#[DataProvider( 'storages' )]
	public function test_a_v1_quote_that_was_reopened_no_longer_names_its_old_order( bool $hpos, bool $sync ): void {
		global $wpdb;
		$this->use_storage( $hpos, $sync );
		$quotes = array();
		foreach ( array( 'quote-waiting', 'quote-accepted', 'trash' ) as $status ) {
			$quote = $this->create_quote( 'trash' === $status ? 'quote-accepted' : $status );
			$quote->update_meta_data( '_accepted_order_id', '815' );
			$quote->save();
			$quotes[ $status ] = $quote->get_id();
			'trash' === $status && $quote->delete();
		}
		$order = $this->create_order();
		$order->update_meta_data( '_accepted_order_id', '816' );
		$order->save();
		$ids = \implode( ',', $quotes );
		$wpdb->query( "UPDATE $wpdb->posts SET post_type = 'dws_shop_quote' WHERE ID IN ( $ids ) AND post_type = 'tiparna_shop_quote'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Writes the rows as v1 left them.
		$wpdb->query( "UPDATE {$wpdb->prefix}wc_orders SET type = 'dws_shop_quote' WHERE id IN ( $ids )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Writes the rows as v1 left them.
		wp_cache_flush();

		Migrations::get_steps()[2]();

		self::assertSame( array( '', '815', '815' ), \array_map( static fn ( int $id ): mixed => tiparna_qrwc_get_quote( $id )?->get_meta( '_accepted_order_id' ), \array_values( $quotes ) ) );
		self::assertSame( '816', wc_get_order( $order->get_id() )->get_meta( '_accepted_order_id' ) );
	}

	#[DataProvider( 'storages' )]
	public function test_v1s_quotes_move_unchanged_wherever_the_store_keeps_them_also_after_an_interruption( bool $hpos, bool $sync ): void {
		global $wpdb;
		$this->use_storage( $hpos, $sync );
		$quotes = array();
		foreach ( array( 'quote-request', 'quote-waiting', 'quote-accepted', 'quote-rejected', 'quote-expired', 'quote-cancelled' ) as $status ) {
			$quote = $this->create_quote( $status );
			$quote->add_order_note( 'Called the customer.' );
			$quotes[ $quote->get_id() ] = $this->describe( $quote->get_id() );
			self::assertSame( $status, $quotes[ $quote->get_id() ]['status'] );
		}

		$order = $this->create_order()->get_id();
		$ids   = \implode( ',', \array_keys( $quotes ) );
		$wpdb->query( "UPDATE $wpdb->posts SET post_type = 'dws_shop_quote' WHERE ID IN ( $ids ) AND post_type = 'tiparna_shop_quote'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Writes the rows as v1 left them.
		$wpdb->query( "UPDATE {$wpdb->prefix}wc_orders SET type = 'dws_shop_quote' WHERE id IN ( $ids )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Writes the rows as v1 left them.
		wp_cache_flush();
		self::assertNull( tiparna_qrwc_get_quote( \array_key_first( $quotes ) ) );

		$interrupt  = static fn ( string $query ): string => \str_starts_with( $query, "UPDATE `{$wpdb->prefix}wc_orders`" ) ? 'broken' : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $interrupt );
		try {
			Migrations::get_steps()[2]();
			self::fail( 'The step finished.' );
		} catch ( \RuntimeException $exception ) {
			self::assertSame( "v1's quotes in the table {$wpdb->prefix}wc_orders could not be renamed.", $exception->getMessage() );
		} finally {
			remove_filter( 'query', $interrupt );
			$wpdb->suppress_errors( $suppressed );
		}

		foreach ( array( 'the retry', 'a second run' ) as $run ) {
			Migrations::get_steps()[2]();

			self::assertSame( $quotes, \array_combine( \array_keys( $quotes ), \array_map( $this->describe( ... ), \array_keys( $quotes ) ) ), $run );
			self::assertSame( 'shop_order', wc_get_order( $order )->get_type(), $run );
			self::assertSame( '0', $wpdb->get_var( "SELECT ( SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'dws_shop_quote' ) + ( SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE type = 'dws_shop_quote' )" ), $run ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads both storages, whichever WooCommerce reads.
		}
	}

	public function test_the_move_of_v1s_quotes_passes_over_order_tables_a_site_does_not_have(): void {
		global $wpdb;
		$hide = static fn ( string $query ): string => \str_replace( "{$wpdb->prefix}wc_orders`", "{$wpdb->prefix}wc_missing`", \str_starts_with( $query, 'SHOW TABLES' ) && \str_contains( $query, 'orders' ) ? "SHOW TABLES LIKE 'missing'" : $query );
		add_filter( 'query', $hide );

		try {
			Migrations::get_steps()[2]();
		} finally {
			remove_filter( 'query', $hide );
		}

		self::assertSame( '', $wpdb->last_error );
	}

	public function test_the_type_is_renamed_in_internal_comments_lists(): void {
		update_option( 'tiparna_ic_post_types', array( 'shop_order', 'dws_shop_quote' ) );
		update_option(
			'dws-internal-comments_general',
			array(
				'post-types'              => array( 'dws_shop_quote', 'page' ),
				'enable-private-comments' => 'yes',
			)
		);

		Migrations::get_steps()[3]();

		self::assertSame( array( 'shop_order', 'tiparna_shop_quote' ), get_option( 'tiparna_ic_post_types' ) );
		self::assertSame(
			array(
				'post-types'              => array( 'tiparna_shop_quote', 'page' ),
				'enable-private-comments' => 'yes',
			),
			get_option( 'dws-internal-comments_general' )
		);
	}

	public static function v1_sites(): array {
		return array(
			'nothing-saved'     => array( array(), array() ),
			'chosen-categories' => array(
				array(
					'dws-qrwc_requests_enabled'         => 'yes',
					'dws-qrwc_requests_valid-customers' => 'logged-out',
					'dws-qrwc_requests_valid-products'  => 'categories',
					'dws-qrwc_requests_valid-products-categories' => array( '15', '16' ),
					'dws-qrwc_requests_valid-products-tags' => array( '17' ), // Chosen once and out of use since.
					'dws-qrwc_requests_disable-shipping-fields' => 'no',
				),
				array(
					'tiparna_qrwc_requests_enabled'   => 'yes',
					'tiparna_qrwc_requests_customers' => 'guests',
					'tiparna_qrwc_requests_products'  => 'groups',
					'tiparna_qrwc_requests_terms_product_cat' => array( 15, 16 ),
					'tiparna_qrwc_requests_ask_shipping_address' => 'yes',
				),
			),
			'chosen-tags'       => array(
				array(
					'dws-qrwc_requests_valid-customers' => 'all',
					'dws-qrwc_requests_valid-products'  => 'tags',
					'dws-qrwc_requests_valid-products-tags' => array( '17' ),
				),
				array(
					'tiparna_qrwc_requests_customers' => 'all',
					'tiparna_qrwc_requests_products'  => 'groups',
					'tiparna_qrwc_requests_terms_product_tag' => array( 17 ),
				),
			),
			'unknown-choices'   => array(
				array(
					'dws-qrwc_requests_valid-customers' => 'user-roles',
					'dws-qrwc_requests_valid-products'  => 'callback',
				),
				array(
					'tiparna_qrwc_requests_customers' => 'roles',
					'tiparna_qrwc_requests_products'  => 'groups',
				),
			),
			'everything-else'   => array(
				array(
					'dws-qrwc_requests_valid-products' => 'all',
					'dws-qrwc_linked-orders-for-wc-integration_allow-quotes-linking' => 'yes',
					'dws-qrwc_linked-orders-for-wc-integration_allow-quotes-as-order-children' => 'yes',
					'dws-qrwc_plugin_remove-data-uninstall' => 'yes',
					'dws-qrwc_request-messages_price-subject-to-change' => '<i>Not final</i>',
					'dws-qrwc_request-lists_add-to-list-text' => 'Ask for a price',
					'dws-qrwc_request-list-messages_removed-invalid-product-from-list' => '{product_name} is gone.',
					'dws-qrwc_general_tracking-page'   => '42',
				),
				array(
					'tiparna_qrwc_linked_orders_link_quotes' => 'yes',
					'tiparna_qrwc_linked_orders_quotes_as_children' => 'yes',
					'tiparna_qrwc_delete_data'         => 'yes',
					'tiparna_qrwc_price_disclaimer'    => '<i>Not final</i>',
					'tiparna_qrwc_request_button_text' => 'Ask for a price',
					'tiparna_qrwc_removed_from_list_message' => '{product_name} is gone.',
					'tiparna_qrwc_tracking_page'       => '42',
				),
			),
		);
	}

	#[DataProvider( 'v1_sites' )]
	public function test_v1s_settings_are_copied_with_v1s_defaults_and_v1s_rows_stay( array $v1, array $expected ): void {
		$this->delete_options();
		update_option( 'quote_requests_for_woocommerce_version', '1.0.4' );
		foreach ( $v1 as $key => $value ) {
			update_option( $key, $value );
		}

		Migrations::get_steps()[0]();

		$expected += self::V1_DEFAULTS;
		$copied    = $this->stored( array( Options::DELETE_DATA, ...self::COPIED ) );
		$kept      = $this->stored( self::V1 );
		\ksort( $expected );
		\ksort( $copied );
		\ksort( $v1 );
		\ksort( $kept );

		self::assertSame( $expected, $copied );
		self::assertSame( $v1, $kept );
	}

	public function test_each_emails_settings_are_copied_without_the_one_no_quote_uses(): void {
		$this->delete_options();
		update_option( 'quote_requests_for_woocommerce_version', '1.0.4' );
		$emails = array(
			'new_quote_request'                 => 'new_request',
			'cancelled_quote_request'           => 'cancelled_request',
			'rejected_quote'                    => 'declined_quote',
			'customer_processing_quote_request' => 'customer_request_received',
			'customer_waiting_quote_request'    => 'customer_quote_ready',
		);
		foreach ( \array_keys( $emails ) as $v1 ) {
			update_option(
				"woocommerce_dws_{$v1}_settings",
				array(
					'enabled'                => 'no',
					'subject'                => "About $v1",
					'send_on_unpaid_timeout' => 'yes',
				)
			);
		}

		Migrations::get_steps()[0]();

		foreach ( $emails as $v1 => $email ) {
			self::assertSame(
				array(
					'enabled' => 'no',
					'subject' => "About $v1",
				),
				get_option( "woocommerce_tiparna_qrwc_{$email}_settings" )
			);
		}
	}

	// When WooCommerce is updated, it stores the default of each setting whose field does not opt out, which comes before the migrations where one run updates both plugins.
	public function test_v1s_settings_are_copied_where_woocommerce_was_updated_first(): void {
		$this->delete_options();
		update_option( 'quote_requests_for_woocommerce_version', '1.0.4' );
		update_option( 'dws-qrwc_plugin_remove-data-uninstall', 'yes' );

		new \ReflectionMethod( \WC_Install::class, 'create_options' )->invoke( null );
		Migrations::get_steps()[0]();

		self::assertSame( array( 'yes', '0' ), \array_map( 'get_option', array( Options::DELETE_DATA, 'tiparna_qrwc_validity_days' ) ) );
	}

	public function test_the_settings_steps_keep_the_values_a_site_stored(): void {
		update_option( 'quote_requests_for_woocommerce_version', '1.0.4' );
		update_option( 'dws-qrwc_requests_valid-customers', 'all' );
		update_option( 'tiparna_qrwc_requests_customers', 'guests' );
		update_option( Options::DELETE_DATA, 'yes' );

		Migrations::get_steps()[0]();
		Migrations::get_steps()[1]();

		self::assertSame( 'guests', get_option( 'tiparna_qrwc_requests_customers' ) );
		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
	}

	public function test_the_settings_steps_throw_when_an_option_cannot_be_stored(): void {
		global $wpdb;
		delete_option( Options::DELETE_DATA );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'" . Options::DELETE_DATA . "'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? 'broken' : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option ' . Options::DELETE_DATA . ' could not be stored.' ) );
			Migrations::get_steps()[1]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	public function test_v1s_product_fields_are_renamed_and_those_that_follow_the_settings_dropped(): void {
		$v1       = array(
			'every-field'           => array( 'yes', 'logged-out', 'Ask for a price' ),
			'an-empty-text'         => array( 'no', 'logged-in', '' ),
			'every-customer'        => array( 'global', 'all', '' ),
			'an-unknown-choice'     => array( 'global', 'user-roles', '' ),
			'following-the-setting' => array( 'global', 'global', '' ),
		);
		$expected = array(
			'every-field'           => array( 'yes', 'guests', 'Ask for a price' ),
			'an-empty-text'         => array( 'no', 'logged_in', '' ),
			'every-customer'        => array( '', 'all', '' ),
			'an-unknown-choice'     => array( '', 'roles', '' ),
			'following-the-setting' => array( '', '', '' ),
		);
		$ids      = array();
		foreach ( $v1 as $row => $values ) {
			$product = new \WC_Product_Simple();
			foreach ( \array_combine( array( '_dws-qrwc_general_is-valid-product', '_dws-qrwc_general_valid-customers', '_dws-qrwc_ui_add-to-list-text' ), $values ) as $key => $value ) {
				$product->update_meta_data( $key, $value );
			}

			$ids[ $row ] = $product->save();
		}

		try {
			foreach ( array( 'the first run', 'a second run' ) as $run ) {
				Migrations::get_steps()[4]();

				$found = \array_map( static fn ( int $id ): array => \array_map( static fn ( string $key ): mixed => wc_get_product( $id )->get_meta( $key ), array( '_tiparna_qrwc_requestable', '_tiparna_qrwc_request_customers', '_tiparna_qrwc_request_button_text' ) ), $ids );
				self::assertSame( $expected, $found, $run );
				self::assertSame( array(), \array_filter( \array_keys( get_post_meta( $ids['following-the-setting'] ) ), static fn ( string $key ): bool => \str_contains( $key, 'qrwc' ) ), $run );
				self::assertSame( array(), \array_filter( \array_keys( \array_merge( ...\array_values( \array_map( get_post_meta( ... ), $ids ) ) ) ), static fn ( string $key ): bool => \str_contains( $key, 'dws' ) ), $run );
			}
		} finally {
			foreach ( $ids as $id ) {
				wp_delete_post( $id, true );
			}
		}
	}

	public function test_the_rename_of_v1s_product_fields_throws_when_a_query_fails(): void {
		global $wpdb;
		$fail       = static fn ( string $query ): string => \str_contains( $query, "SET meta_key = '_tiparna_qrwc_requestable'" ) ? 'broken' : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( "v1's product fields could not be renamed." ) );
			Migrations::get_steps()[4]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	protected function delete_options(): void {
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}
	}

	protected function stored( array $keys ): array {
		return \array_filter( \array_combine( $keys, \array_map( 'get_option', $keys ) ), static fn ( mixed $value ): bool => false !== $value );
	}

	protected function describe( int $id ): array {
		$quote = tiparna_qrwc_get_quote( $id );
		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );

		return array(
			'status'   => $quote->get_status(),
			'total'    => $quote->get_total(),
			'email'    => $quote->get_billing_email(),
			'items'    => \array_values( \array_map( static fn ( \WC_Order_Item $item ): string => $item->get_name(), $quote->get_items( 'fee' ) ) ),
			'dates'    => \array_map( static fn ( string $type ): ?string => $quote->get_date( $type )?->format( 'c' ), array( 'accepted', 'rejected', 'expired', 'cancelled' ) ),
			'notes'    => \array_column( wc_get_order_notes( array( 'order_id' => $id ) ), 'content' ),
			'modified' => $quote->get_date_modified()?->format( 'c' ),
		);
	}
}
