<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Settings;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( Settings::class )]
final class SettingsTest extends TestCase {
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( Options::DELETE_DATA, 'tiparna_qrwc_validity_days', 'tiparna_qrwc_linked_orders_link_quotes', 'tiparna_qrwc_linked_orders_quotes_as_children', 'tiparna_qrwc_tracking_page', 'tiparna_qrwc_require_decline_reason', 'tiparna_qrwc_end_date_message', 'tiparna_qrwc_pdf_logo', 'tiparna_qrwc_pdf_footer', 'tiparna_qrwc_pdf_paper', 'tiparna_qrwc_requests_enabled', 'tiparna_qrwc_requests_customers', 'tiparna_qrwc_requests_roles', 'tiparna_qrwc_requests_products', 'tiparna_qrwc_requests_terms_product_cat', 'tiparna_qrwc_requests_terms_product_tag', 'tiparna_qrwc_requests_terms_product_brand', 'tiparna_qrwc_request_page', 'tiparna_qrwc_request_button_text', 'tiparna_qrwc_removed_from_list_message', 'tiparna_qrwc_price_disclaimer', 'tiparna_qrwc_requests_ask_shipping_address' );

	protected const string TAB = 'tiparna-quote-requests';

	protected static \WC_Settings_Page $tab;

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		// WooCommerce builds its settings pages once per request, so the class shares one build of the tab.
		foreach ( \WC_Admin_Settings::get_settings_pages() as $page ) {
			if ( self::TAB === $page->get_id() ) {
				self::$tab = $page;
			}
		}
	}

	public static function invalid_days(): array {
		return array(
			'negative' => array( '-1', 'Enter a number of at least 0.' ),
			'decimal'  => array( '2.5', 'Enter a number in steps of 1 from 0.' ),
			'too-many' => array( '366', 'Enter a number of at most 365.' ),
		);
	}

	#[After]
	protected function forget_the_rejections(): void {
		new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' )->setValue( null, array() );
	}

	public function test_the_tab_is_named_quotes_and_leaves_the_data_in_place_by_default(): void {
		delete_option( Options::DELETE_DATA );

		self::assertSame( 'Quotes', self::$tab->get_label() );
		self::assertFalse( $this->render()->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );
	}

	public function test_the_tab_shows_its_groups(): void {
		self::assertSame( array( 'General settings', 'PDF settings', 'Integrations settings', 'Plugin settings' ), \array_map( static fn ( \Dom\Element $heading ): string => \trim( $heading->textContent ), \iterator_to_array( $this->render()->querySelectorAll( 'h2' ) ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	public function test_each_seeded_option_has_a_field_with_its_default(): void {
		$fields   = \array_filter( \array_merge( ...\array_map( self::$tab->get_settings_for_section( ... ), \array_keys( self::$tab->get_sections() ) ) ), static fn ( array $field ): bool => ! \in_array( $field['type'], array( 'title', 'sectionend' ), true ) );
		$defaults = \array_column( $fields, 'default', 'id' );
		$seeded   = Options::get_defaults();
		\ksort( $defaults );
		\ksort( $seeded );

		self::assertSame( $seeded, \array_intersect_key( $defaults, $seeded ) );
		self::assertSame( array( 'tiparna_qrwc_end_date_message', 'tiparna_qrwc_price_disclaimer', 'tiparna_qrwc_request_page', 'tiparna_qrwc_requests_terms_product_brand', 'tiparna_qrwc_requests_terms_product_cat', 'tiparna_qrwc_requests_terms_product_tag', 'tiparna_qrwc_tracking_page' ), \array_keys( \array_diff_key( $defaults, $seeded ) ) );
	}

	public function test_the_customers_side_round_trips_through_woocommerces_save(): void {
		$page = (int) wc_get_page_id( 'myaccount' );
		$this->save(
			array(
				'tiparna_qrwc_tracking_page'          => (string) $page,
				'tiparna_qrwc_require_decline_reason' => '1',
				'tiparna_qrwc_end_date_message'       => 'Until <strong>{expiration_date}</strong><script></script>',
			)
		);

		$form = $this->render();
		self::assertSame( (string) $page, $form->querySelector( '#tiparna_qrwc_tracking_page option[selected]' )?->getAttribute( 'value' ) );
		self::assertTrue( $form->getElementById( 'tiparna_qrwc_require_decline_reason' )?->hasAttribute( 'checked' ) );
		self::assertSame( 'Until <strong>{expiration_date}</strong>', get_option( 'tiparna_qrwc_end_date_message' ) );

		$this->save( array( 'tiparna_qrwc_end_date_message' => '' ) );
		self::assertSame( array( '', 'no' ), array( get_option( 'tiparna_qrwc_end_date_message' ), get_option( 'tiparna_qrwc_require_decline_reason' ) ) );
	}

	public function test_the_pdfs_settings_round_trip_through_woocommerces_save(): void {
		$this->save(
			array(
				'tiparna_qrwc_pdf_logo'   => ' https://example.org/logo.png ',
				'tiparna_qrwc_pdf_footer' => "Acme Ltd.\nIBAN DE00<script></script>",
				'tiparna_qrwc_pdf_paper'  => 'letter',
			)
		);

		$form = $this->render();
		self::assertSame( array( 'https://example.org/logo.png', "Acme Ltd.\nIBAN DE00", 'letter' ), array( get_option( 'tiparna_qrwc_pdf_logo' ), get_option( 'tiparna_qrwc_pdf_footer' ), get_option( 'tiparna_qrwc_pdf_paper' ) ) );
		self::assertSame( 'letter', $form->querySelector( '#tiparna_qrwc_pdf_paper option[selected]' )?->getAttribute( 'value' ) );
	}

	public function test_who_may_request_what_round_trips_through_woocommerces_save(): void {
		$names  = array( 'tiparna_qrwc_requests_enabled', 'tiparna_qrwc_requests_customers', 'tiparna_qrwc_requests_roles', 'tiparna_qrwc_requests_products', 'tiparna_qrwc_requests_terms_product_cat', 'tiparna_qrwc_requests_terms_product_tag' );
		$lamps  = wp_insert_term( 'Lamps & lights', 'product_cat' );
		$chosen = (string) ( is_wp_error( $lamps ) ? 0 : $lamps['term_id'] );

		try {
			$this->save(
				array(
					'tiparna_qrwc_requests_enabled'   => '1',
					'tiparna_qrwc_requests_customers' => 'roles',
					'tiparna_qrwc_requests_roles'     => array( 'customer', 'subscriber' ),
					'tiparna_qrwc_requests_products'  => 'groups',
					'tiparna_qrwc_requests_terms_product_cat' => array( $chosen ), // Found while typing, so not among the choices the field was printed with.
					'tiparna_qrwc_removed_from_list_message' => '',
					'tiparna_qrwc_price_disclaimer'   => '',
				),
				'requests'
			);

			self::assertSame( array( 'yes', 'roles', array( 'customer', 'subscriber' ), 'groups', array( $chosen ), array() ), \array_map( 'get_option', $names ) );
			$form = $this->render( 'requests' );
			self::assertSame( array( 'Lamps & lights' ), \array_map( static fn ( \Dom\Element $option ): string => \trim( $option->textContent ), \iterator_to_array( $form->querySelectorAll( '#tiparna_qrwc_requests_terms_product_cat option[selected]' ) ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.

			$this->save(
				array(
					'tiparna_qrwc_requests_customers' => 'guests',
					'tiparna_qrwc_requests_products'  => 'all',
					'tiparna_qrwc_removed_from_list_message' => '',
					'tiparna_qrwc_price_disclaimer'   => '',
				),
				'requests'
			);
			self::assertSame( array( 'no', 'guests', array(), 'all', array(), array() ), \array_map( 'get_option', $names ) );
		} finally {
			wp_delete_term( (int) $chosen, 'product_cat' );
		}
	}

	public function test_what_customers_see_of_requests_round_trips_through_woocommerces_save(): void {
		$names = array( 'tiparna_qrwc_request_page', 'tiparna_qrwc_request_button_text', 'tiparna_qrwc_removed_from_list_message', 'tiparna_qrwc_price_disclaimer' );
		\array_walk( $names, 'delete_option' );
		$form = $this->render( 'requests' );
		self::assertSame( 'Request a quote', $form->getElementById( 'tiparna_qrwc_request_button_text' )?->getAttribute( 'placeholder' ) );
		self::assertStringContainsString( '{product_name}', (string) $form->getElementById( 'tiparna_qrwc_removed_from_list_message' )?->getAttribute( 'placeholder' ) );

		self::assertStringStartsWith( 'These prices can still change.', (string) $form->getElementById( 'tiparna_qrwc_price_disclaimer' )?->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.

		$values = array( '1', 'Ask us', '<em>{product_name}</em> is gone.', '<b>Net</b> prices' );
		$this->save( \array_combine( $names, $values ) + array( 'tiparna_qrwc_requests_ask_shipping_address' => '1' ), 'requests' );
		self::assertSame( array( ...$values, 'yes' ), \array_map( 'get_option', array( ...$names, 'tiparna_qrwc_requests_ask_shipping_address' ) ) );

		$this->save( \array_fill_keys( $names, '' ), 'requests' );
		self::assertSame( array( '', '', '', '', 'no' ), \array_map( 'get_option', array( ...$names, 'tiparna_qrwc_requests_ask_shipping_address' ) ) );
	}

	public function test_each_group_of_products_that_staff_work_with_has_a_list_but_not_their_attributes(): void {
		register_taxonomy( 'acme_line', 'product', array( 'label' => 'Lines' ) );
		register_taxonomy( 'acme_ledger', 'product', array( 'show_ui' => false ) );
		register_taxonomy( 'pa_colour', 'product', array( 'label' => 'Colours' ) );
		$GLOBALS['wc_product_attributes']['pa_colour'] = (object) array( 'attribute_name' => 'colour' );

		try {
			$lists = \array_filter( self::$tab->get_settings_for_section( 'requests' ), static fn ( array $field ): bool => \str_starts_with( $field['id'], 'tiparna_qrwc_requests_terms_' ) );
		} finally {
			unregister_taxonomy( 'acme_line' );
			unregister_taxonomy( 'acme_ledger' );
			unregister_taxonomy( 'pa_colour' );
			unset( $GLOBALS['wc_product_attributes']['pa_colour'] );
		}

		self::assertEqualsCanonicalizing(
			array(
				'tiparna_qrwc_requests_terms_product_cat' => 'Product categories',
				'tiparna_qrwc_requests_terms_product_tag' => 'Product tags',
				'tiparna_qrwc_requests_terms_product_brand' => 'Product brands',
				'tiparna_qrwc_requests_terms_acme_line'   => 'Lines',
			),
			\array_column( $lists, 'title', 'id' )
		);
	}

	// The text follows the site's language until the shop writes its own.
	public function test_the_text_on_the_end_date_shows_its_default_until_the_shop_changes_it(): void {
		delete_option( 'tiparna_qrwc_end_date_message' );

		self::assertStringContainsString( '{expiration_date}', (string) $this->render()->getElementById( 'tiparna_qrwc_end_date_message' )?->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	public function test_the_account_addresses_stand_among_woocommerces_own(): void {
		$fields = apply_filters( 'woocommerce_settings_pages', array( array( 'id' => 'woocommerce_myaccount_view_order_endpoint' ), array( 'id' => 'woocommerce_myaccount_downloads_endpoint' ) ) );

		self::assertSame( array( 'woocommerce_myaccount_view_order_endpoint', 'woocommerce_myaccount_quotes_endpoint', 'woocommerce_myaccount_view-quote_endpoint', 'woocommerce_myaccount_downloads_endpoint' ), \array_column( $fields, 'id' ) );
		self::assertSame( array( 'quotes', 'view-quote' ), \array_column( $fields, 'default' ) );
	}

	public function test_the_quotes_days_and_the_links_of_quotes_round_trip_through_woocommerces_save(): void {
		$this->save(
			array(
				'tiparna_qrwc_validity_days'             => '0',
				'tiparna_qrwc_linked_orders_link_quotes' => '1',
			)
		);

		$names = array( 'tiparna_qrwc_validity_days', 'tiparna_qrwc_linked_orders_link_quotes', 'tiparna_qrwc_linked_orders_quotes_as_children' );
		self::assertSame( array( '0', 'yes', 'no' ), \array_map( 'get_option', $names ) );
		$days = $this->render()->getElementById( 'tiparna_qrwc_validity_days' );
		self::assertSame( array( 'number', '0', '0', '365', '1', '14' ), \array_map( static fn ( string $name ): ?string => $days?->getAttribute( $name ), array( 'type', 'value', 'min', 'max', 'step', 'placeholder' ) ) );

		$this->save(
			array(
				'tiparna_qrwc_validity_days' => '30',
				'tiparna_qrwc_linked_orders_quotes_as_children' => '1',
			)
		);
		self::assertSame( array( '30', 'no', 'yes' ), \array_map( 'get_option', $names ) );
	}

	#[DataProvider( 'invalid_days' )]
	public function test_days_that_are_not_a_whole_number_up_to_a_year_keep_the_stored_days( string $posted, string $reason ): void {
		update_option( 'tiparna_qrwc_validity_days', '30' );

		$this->save( array( 'tiparna_qrwc_validity_days' => $posted ) );

		self::assertSame( '30', get_option( 'tiparna_qrwc_validity_days' ) );
		self::assertSame( array( "Days a quote is valid was not saved and keeps its previous value. The other changes were saved. $reason" ), $this->errors() );
	}

	public function test_an_emptied_number_of_days_reads_as_the_default_its_placeholder_shows(): void {
		update_option( 'tiparna_qrwc_validity_days', '30' );

		$this->save( array( 'tiparna_qrwc_validity_days' => '' ) );
		$control = $this->render()->getElementById( 'tiparna_qrwc_validity_days' );

		self::assertSame( '', get_option( 'tiparna_qrwc_validity_days' ) );
		self::assertSame( 14, Options::get_int( 'tiparna_qrwc_validity_days' ) );
		self::assertSame( array(), $this->errors() );
		self::assertSame( '', $control?->getAttribute( 'value' ) );
		self::assertSame( '14', $control?->getAttribute( 'placeholder' ) );
	}

	public function test_without_linked_orders_the_tab_has_no_switches_for_it(): void {
		$request = self::request( 'echo wp_json_encode( array_column( new ' . Settings::class . '()->get_section_fields( "' . self::TAB . '", "" ), "id" ) );', '--skip-plugins=linked-orders-for-woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertStringNotContainsString( 'linked_orders', $request['last'] );
		self::assertStringContainsString( 'tiparna_qrwc_validity_days', $request['last'] );
	}

	public function test_the_uninstall_consent_round_trips_through_woocommerces_save(): void {
		$this->save( array( Options::DELETE_DATA => '1' ) );

		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertTrue( $this->render()->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );

		$this->save( array() );

		self::assertSame( 'no', get_option( Options::DELETE_DATA ) );
	}

	// v1 keyed its row links and named them for screen readers, and other plugins find them by key.
	public function test_the_plugin_row_links_to_the_tab_and_to_the_support_forum_under_v1s_keys(): void {
		$basename = plugin_basename( TIPARNA_QRWC_FILE );

		$links = apply_filters( "plugin_action_links_$basename", array( 'deactivate' => '<a href="#">Deactivate</a>' ), $basename, array(), 'all' );
		$meta  = apply_filters( 'plugin_row_meta', array(), $basename, array(), 'all' );

		self::assertSame( array( 'settings', 'deactivate' ), \array_keys( $links ) );
		self::assertStringContainsString( esc_url( admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB ) ), $links['settings'] );
		self::assertStringContainsString( 'aria-label="View settings"', $links['settings'] );
		self::assertSame( array( 'support' ), \array_keys( $meta ) );
		self::assertStringContainsString( 'https://wordpress.org/support/plugin/quote-requests-for-woocommerce/', $meta['support'] );
		self::assertStringContainsString( 'aria-label="Visit community forums"', $meta['support'] );
		self::assertSame( array(), apply_filters( 'plugin_row_meta', array(), 'another-plugin/another-plugin.php', array(), 'all' ) );
	}

	protected function render( string $section = '' ): \Dom\HTMLDocument {
		\ob_start();
		\WC_Admin_Settings::output_fields( self::$tab->get_settings_for_section( $section ) );

		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );
	}

	// WooCommerce's form always posts its save button, so a save that changes nothing still runs.
	protected function save( array $posted, string $section = '' ): void {
		$posted += array(
			'tiparna_qrwc_end_date_message' => '',
			'tiparna_qrwc_pdf_footer'       => '',
			'save'                          => 'Save changes',
		);
		\WC_Admin_Settings::save_fields( self::$tab->get_settings_for_section( $section ), $posted );
		wp_cache_flush();
	}

	protected function errors(): array {
		\ob_start();
		\WC_Admin_Settings::show_messages();
		$document = \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );

		return \array_map( static fn ( \Dom\Element $error ): string => $error->textContent, \iterator_to_array( $document->querySelectorAll( '.error' ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}
}
