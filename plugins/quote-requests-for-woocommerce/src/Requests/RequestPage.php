<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Admin\RequestSettings;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Settings;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows customers what they have put on their request, with the form that sends it, in blocks on the one page the shop's settings name.
 *
 * A page that shows it unasked could come out of a cache with somebody else's request.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Item from RequestCart
 * @phpstan-import-type Row from RequestView
 */
final class RequestPage implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The name of the block that shows a request.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string BLOCK = 'tiparna-quote-requests/request';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestList $requests Keeps what the customer requests.
	 * @param   RequestForm $form     The form that sends it.
	 */
	public function __construct(
		protected RequestList $requests,
		protected RequestForm $form
	) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'render_block_context', array( $this, 'add_view' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'send_headers' ), 9 ); // Before the form is taken, which can end the request.
		add_action( 'woocommerce_update_options_' . Settings::TAB . '_' . RequestSettings::SECTION, array( $this, 'create_page' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns whether the visitor opened the page for requests.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public static function is_shown(): bool {
		$page = Options::get_request_page();
		return 0 !== $page && is_page( $page );
	}

	// endregion

	// region HOOKS

	/**
	 * Hands the customer's request to the blocks inside.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $context The block's context.
	 * @param   array<string, mixed> $block   The parsed block about to render.
	 *
	 * @return  array<string, mixed>
	 */
	public function add_view( array $context, array $block ): array {
		if ( self::BLOCK !== $block['blockName'] || ! self::is_shown() || \is_null( WC()->session ) ) {
			return $context;
		}

		$cart = $this->requests->open();
		try {
			$cart->calculate_totals();
			$rows      = array();
			$has_total = true;
			foreach ( $cart->get_products() as $key => $item ) {
				$is_part = RequestCart::is_part( $item );
				if ( ! $is_part || (bool) apply_filters( 'woocommerce_cart_item_visible', true, $item, $key ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
					$row       = $this->make_row( $cart, $key, $item, $is_part );
					$rows[]    = $row;
					$has_total = $has_total && ( RequestCart::shows_price( $item ) || ( $is_part && '' === $row['price'] ) ); // A total without a price that is missing would read like that of all products. A part whose row is empty adds nothing to it.
				}
			}

			$context['tiparna-quote-requests/request'] = new RequestView(
				rows: $rows,
				totals: $has_total ? $this->get_totals( $cart ) : null,
				hash: $cart->get_hash(),
				fields: $this->form->get_fields()
			);
		} finally {
			$this->requests->close();
		}

		return $context;
	}

	/**
	 * Keeps the page out of caches and search engines.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function send_headers(): void {
		if ( self::is_shown() ) {
			wc_nocache_headers();
			add_filter( 'wp_robots', 'wp_robots_sensitive_page' );
		}
	}

	/**
	 * Makes the page where the shop takes requests and has none, or brings back one from the trash that still holds the block as it was made.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function create_page(): void {
		if ( ! Options::get_bool( 'tiparna_qrwc_requests_enabled' ) ) {
			return;
		}

		require_once WC()->plugin_path() . '/includes/admin/wc-admin-functions.php';
		wc_switch_to_site_locale();
		wc_create_page( _x( 'your-quote-request', 'page slug', 'quote-requests-for-woocommerce' ), 'tiparna_qrwc_request_page', __( 'Your quote request', 'quote-requests-for-woocommerce' ), '<!-- wp:' . self::BLOCK . ' /-->' );
		wc_restore_locale();
	}

	// endregion

	// region HELPERS

	/**
	 * Returns what the page shows of a requested product, through the filters by which other plugins change a row of WooCommerce's cart.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestCart          $cart    The request's products.
	 * @param   string               $key     The product's key among them.
	 * @param   array<string, mixed> $item    The product as the cart holds it.
	 * @param   bool                 $is_part Whether it is only a part of another one, such as a product in a bundle.
	 *
	 * @phpstan-param Item           $item
	 *
	 * @return  Row
	 */
	protected function make_row( RequestCart $cart, string $key, array $item, bool $is_part ): array {
		$product = $item['data'];
		$title   = esc_html( wp_strip_all_tags( $cart->get_item_product_name( $item ) ) );
		$url     = self::filter( 'woocommerce_cart_item_permalink', $product->is_visible() ? $product->get_permalink( $item ) : '', $item, $key ); // @phpstan-ignore arguments.count (A variation takes the choices of its item.)
		$name    = self::filter( 'woocommerce_cart_item_name', '' === $url ? $title : \sprintf( '<a href="%s">%s</a>', esc_url( $url ), $title ), $item, $key );
		$name   .= wc_get_formatted_cart_item_data( $item, false, $title );
		$title   = wp_strip_all_tags( $name, true ); // The details can be all that tells two rows of one product apart.
		$input   = $is_part ? '&times;&nbsp;' . esc_html( (string) $item['quantity'] ) : woocommerce_quantity_input(
			array(
				'input_name'   => "cart[$key][qty]", // As in WooCommerce's cart, because plugins for bundles print the field of a part themselves.
				'input_value'  => $item['quantity'],
				'min_value'    => $product->is_sold_individually() ? 1 : 0, // None takes the product out.
				'max_value'    => $product->is_sold_individually() ? 1 : $product->get_max_purchase_quantity(),
				'product_name' => $title,
			),
			$product,
			false
		);

		$is_shown = RequestCart::shows_price( $item );
		$price    = self::filter( 'woocommerce_cart_item_price', $cart->get_product_price( $product ), $item, $key );
		$subtotal = self::filter( 'woocommerce_cart_item_subtotal', $cart->get_product_subtotal( $product, $item['quantity'] ), $item, $key ); // @phpstan-ignore argument.type (WooCommerce takes the decimals that other plugins allow.)
		if ( ! $is_shown ) { // What the product's own page shows in place of a price, but nothing where a plugin for bundles names no price because the whole has one.
			$text     = $product->get_price_html();
			$price    = '' === $price ? '' : $text;
			$subtotal = '' === $subtotal ? '' : $text;
		}

		$amount = apply_filters( 'woocommerce_cart_item_quantity', $input, $key, $item ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, which takes the key before the item, unlike those below.
		return array(
			'key'       => $key,
			'class'     => self::filter( 'woocommerce_cart_item_class', 'cart_item', $item, $key ),
			'image'     => self::filter( 'woocommerce_cart_item_thumbnail', $product->get_image(), $item, $key ),
			'name'      => $name,
			'title'     => $title,
			'price'     => $price,
			'quantity'  => \is_string( $amount ) ? $amount : $input,
			'subtotal'  => $subtotal,
			'has_price' => $is_shown && '' !== $price,
			'is_part'   => $is_part,
		);
	}

	/**
	 * Returns what a filter of WooCommerce's cart makes of a text about one of its products.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string               $hook The filter.
	 * @param   string               $text The text.
	 * @param   array<string, mixed> $item The product as the cart holds it.
	 * @param   string               $key  The product's key.
	 *
	 * @phpstan-param non-empty-string $hook
	 *
	 * @return  string
	 */
	protected static function filter( string $hook, string $text, array $item, string $key ): string {
		$filtered = apply_filters( $hook, $text, $item, $key ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WooCommerce's own filters.
		return \is_string( $filtered ) ? $filtered : $text;
	}

	/**
	 * Returns the amounts below the products: the fees and, where the shop shows prices without them, the taxes, then the total.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestCart $cart The request's products.
	 *
	 * @return  list<array{label: string, value: string}>
	 */
	protected function get_totals( RequestCart $cart ): array {
		$with_tax = $cart->display_prices_including_tax();
		$totals   = array();
		foreach ( $cart->get_fees() as $fee ) {
			$totals[] = array(
				'label' => (string) $fee->name, // @phpstan-ignore property.nonObject, cast.string (WooCommerce documents no type for its fees.)
				'value' => self::capture( 'wc_cart_totals_fee_html', $fee ),
			);
		}

		$is_itemized = 'itemized' === get_option( 'woocommerce_tax_total_display' );
		if ( ! $with_tax && ! $is_itemized && wc_tax_enabled() ) {
			$totals[] = array(
				'label' => WC()->countries->tax_or_vat(),
				'value' => self::capture( 'wc_cart_totals_taxes_total_html' ),
			);
		}

		foreach ( $with_tax || ! $is_itemized ? array() : $cart->get_tax_totals() as $tax ) {
			$totals[] = array(
				'label' => (string) $tax->label, // @phpstan-ignore property.nonObject, cast.string (WooCommerce documents no type for its taxes.)
				'value' => (string) $tax->formatted_amount, // @phpstan-ignore property.nonObject, cast.string (WooCommerce documents no type for its taxes.)
			);
		}

		$totals[] = array(
			'label' => __( 'Total', 'quote-requests-for-woocommerce' ),
			'value' => self::capture( 'wc_cart_totals_order_total_html' ),
		);

		return $totals;
	}

	/**
	 * Returns the HTML that a function of WooCommerce prints about the cart, whose place the request has.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   callable $printer      The function.
	 * @param   mixed    ...$arguments What the function takes.
	 *
	 * @return  string
	 */
	protected static function capture( callable $printer, mixed ...$arguments ): string {
		\ob_start();
		$printer( ...$arguments );
		return (string) \ob_get_clean();
	}

	// endregion
}
