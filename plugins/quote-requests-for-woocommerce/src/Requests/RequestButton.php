<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows the button that puts a product on the customer's request, beside WooCommerce's own for the cart, and takes the press.
 *
 * The button sends the product's own form, so what other plugins ask for there comes along.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class RequestButton implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The name of the button, whose value is the product's id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string BUTTON = 'tiparna_qrwc_request_product';

	/**
	 * The id of the empty form at the end of the page, to which the buttons belong that have no form of their own.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string FORM = 'tiparna-qrwc-request';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestList $requests Holds the customer's request.
	 * @param   Assets      $assets   The registrar of the plugin's built scripts and styles.
	 */
	public function __construct(
		protected RequestList $requests,
		protected Assets $assets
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
		add_action( 'wp_loaded', array( $this, 'add_product' ), 15 ); // Before WooCommerce looks at the same request for a product to put into the cart.
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'print_button' ) );
		add_filter( 'render_block_woocommerce/add-to-cart-with-options', array( $this, 'add_button_to_block' ), 10, 3 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'add_button_to_link' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'print_form' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns whether the visitor sees the button of a product, and can press it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 *
	 * @return  bool
	 */
	public static function can_show( \WC_Product $product ): bool {
		return self::can_request() && ( $product->is_in_stock() || RequestRules::allows_out_of_stock( $product ) ) && RequestRules::can_request_product( $product, get_current_user_id() );
	}

	// endregion

	// region HOOKS

	/**
	 * Puts the product of a pressed button on the customer's request, with WooCommerce's own handling of the form, and tells the customer where to send it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function add_product(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nothing is sent to the shop yet, and a nonce on a cached page no longer holds, which is why WooCommerce's cart asks for none either.
		if ( ! isset( $_POST[ self::BUTTON ] ) || ! WC()->cart instanceof \WC_Cart ) {
			return;
		}

		$product = wc_get_product( \filter_var( wp_unslash( $_POST[ self::BUTTON ] ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0 );
		// phpcs:enable
		if ( $product instanceof \WC_Product && self::can_show( $product ) ) {
			$_REQUEST['add-to-cart'] = (string) $product->get_id();
			$this->add_from_form();
		} else {
			wc_add_notice( esc_html__( 'A quote for this product cannot be requested.', 'quote-requests-for-woocommerce' ), 'error' );
		}

		unset( $_REQUEST['add-to-cart'] ); // The form of a product with options has the field too, and WooCommerce would put the product into the cart next.
		if ( wp_is_json_request() ) {
			wp_send_json( array( 'notices' => wc_print_notices( true ) ) );
		}
	}

	/**
	 * Returns what tells the customer that a product is on their request, in place of WooCommerce's message on the cart.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string                $message  WooCommerce's message.
	 * @param   array<int, int|float> $products The quantity of the product by its id.
	 *
	 * @return  string
	 */
	public function get_added_message( string $message, array $products ): string {
		return \sprintf(
			/* translators: 1: product name, 2: the address of the page on which the request is sent */
			__( '&ldquo;%1$s&rdquo; is on your quote request, which is not sent yet. Add more products, or <a class="tiparna-quote-requests-button__link" href="%2$s">review and send it</a>.', 'quote-requests-for-woocommerce' ),
			esc_html( wp_strip_all_tags( get_the_title( (int) \array_key_first( $products ) ) ) ),
			esc_url( Options::get_request_page_url() )
		);
	}

	/**
	 * Returns what tells the customer that a product can only be requested once, in place of WooCommerce's message on the cart.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $message WooCommerce's message.
	 * @param   \WC_Product $product The product.
	 *
	 * @return  string
	 */
	public function get_only_one_message( string $message, \WC_Product $product ): string {
		/* translators: %s: product name */
		return \sprintf( __( 'You can only request one of &ldquo;%s&rdquo;.', 'quote-requests-for-woocommerce' ), esc_html( wp_strip_all_tags( $product->get_name() ) ) );
	}

	/**
	 * Returns what tells the customer that there is less in stock than they want, in place of WooCommerce's message on the cart.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $message WooCommerce's message.
	 * @param   \WC_Product $product The product.
	 * @param   int|float   $stock   Optional. How much there is. Default is nothing.
	 *
	 * @return  string
	 */
	public function get_stock_message( string $message, \WC_Product $product, int|float $stock = 0 ): string {
		/* translators: 1: product name, 2: quantity in stock */
		return \sprintf( __( 'There is not enough of &ldquo;%1$s&rdquo; in stock for your request (%2$s available).', 'quote-requests-for-woocommerce' ), esc_html( wp_strip_all_tags( $product->get_name() ) ), wc_format_stock_quantity_for_display( $stock, $product ) ); // @phpstan-ignore argument.type (WooCommerce takes the decimals that other plugins allow.)
	}

	/**
	 * Prints the button in the form of the product that the page shows.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  mixed $product The product.
	 *
	 * @return  void
	 */
	public function print_button(): void {
		global $product;

		// WooCommerce's block Add to Cart with Options runs this hook outside its type's action, and loads the page again for its own button too once it finds another one there.
		if ( $product instanceof \WC_Product && doing_action( "woocommerce_{$product->get_type()}_add_to_cart" ) && self::can_show( $product ) ) {
			$attributes = 'composite' === $product->get_type() ? array( 'class' => 'button composite_add_to_cart_button' ) : array(); // Composites copy the customer's choices into the form for a button of this class.
			echo self::render_button( $product, $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped there.
		}
	}

	/**
	 * Adds the button to WooCommerce's block Add to Cart with Options, unless it holds the button already because the product brings the classic form along.
	 *
	 * The button belongs to the plugin's own form at the end of the page, because the block puts the product into the cart whenever its form is sent.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string               $html  The form.
	 * @param   array<string, mixed> $block The parsed block.
	 * @param   \WP_Block            $form  The block, whose context names the product.
	 *
	 * @return  string
	 */
	public function add_button_to_block( string $html, array $block, \WP_Block $form ): string {
		$product = wc_get_product( $form->context['postId'] ?? 0 );
		$end     = \stripos( $html, '</form>' );
		if ( false === $end || \str_contains( $html, self::BUTTON ) || ! $product instanceof \WC_Product || ! self::can_show( $product ) ) {
			return $html;
		}

		$attributes = array(
			'form'  => self::FORM,
			'class' => 'wp-block-button__link',
		);
		return \substr_replace( $html, self::render_button( $product, $attributes, array( 'class' => 'wp-block-button' ) ), $end, 0 );
	}

	/**
	 * Adds the button to the link of a product in a list, where WooCommerce puts the product into the cart without a visit to its page.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $html    The link.
	 * @param   mixed  $product The product.
	 *
	 * @return  string
	 */
	public function add_button_to_link( string $html, mixed $product ): string {
		if ( ! $product instanceof \WC_Product || ! $product->supports( 'ajax_add_to_cart' ) || ! self::can_show( $product ) ) {
			return $html;
		}

		$box  = array();
		$look = array();
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( array() === $look && $tags->next_tag() ) { // The block of a list prints a box around its button, a theme's template the link alone.
			$found = array(
				'class' => (string) \preg_replace( '/\S*(?:add_to_cart|product_type_|wc-interactive)\S*/', '', (string) $tags->get_attribute( 'class' ) ), // Scripts act on these.
				'style' => (string) $tags->get_attribute( 'style' ),
			);
			if ( 'DIV' === $tags->get_tag() ) {
				$box = $found;
			} else {
				$look = $found;
			}
		}

		$attributes = array(
			'form'       => self::FORM,
			/* translators: 1: text of the button, 2: product name */
			'aria-label' => \sprintf( __( '%1$s: &ldquo;%2$s&rdquo;', 'quote-requests-for-woocommerce' ), Options::get_request_button_text( $product ), wp_strip_all_tags( $product->get_name() ) ),
		);
		$is_sold    = $product->is_purchasable() && $product->is_in_stock(); // Else WooCommerce's link only leads to the product.
		return ( $is_sold ? $html : '' ) . self::render_button( $product, $attributes + $look, $box );
	}

	/**
	 * Loads the script that sends the buttons and their style, on every page, since a list of products can come later without a new page.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function enqueue_assets(): void {
		if ( ! self::can_request() ) {
			return;
		}

		$this->assets->register_script( Plugin::SLUG . '-request-button', 'assets/build/request-button.js', array(), array( 'strategy' => 'defer' ) );
		wp_enqueue_script( Plugin::SLUG . '-request-button' );
		$this->assets->register_style( Plugin::SLUG . '-request-button', 'assets/build/request-button.css' );
		wp_enqueue_style( Plugin::SLUG . '-request-button' );
	}

	/**
	 * Prints the empty form, which also holds what the script says when it reaches no answer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function print_form(): void {
		if ( self::can_request() ) {
			\printf( '<form id="%s" method="post" data-failed="%s" hidden></form>', esc_attr( self::FORM ), esc_attr__( 'The product could not be added to your quote request. Please try again.', 'quote-requests-for-woocommerce' ) );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Runs WooCommerce's handler for adding to the cart on the request, with messages about the request and without leading the customer to another page.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	protected function add_from_form(): void {
		$filters = array(
			'wc_add_to_cart_message_html'      => array( $this, 'get_added_message' ),
			'woocommerce_add_to_cart_redirect' => '__return_empty_string',
			'pre_option_woocommerce_cart_redirect_after_add' => '__return_empty_string',
			'woocommerce_get_cart_page_id'     => '__return_zero', // Without the page, no message links to it.
			'woocommerce_cart_product_cannot_add_another_message' => array( $this, 'get_only_one_message' ),
			'woocommerce_cart_product_out_of_stock_message' => array( $this, 'get_stock_message' ),
			'woocommerce_cart_product_not_enough_stock_message' => array( $this, 'get_stock_message' ),
			'woocommerce_cart_product_not_enough_stock_already_in_cart_message' => array( $this, 'get_stock_message' ),
		);
		foreach ( $filters as $hook => $callback ) {
			add_filter( $hook, $callback, \PHP_INT_MAX, 3 );
		}

		$this->requests->open();
		try {
			\WC_Form_Handler::add_to_cart_action();
		} finally {
			$this->requests->close();
			foreach ( $filters as $hook => $callback ) {
				remove_filter( $hook, $callback, \PHP_INT_MAX );
			}
		}
	}

	/**
	 * Returns whether the shop takes requests and has the page to send them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	protected static function can_request(): bool {
		return Options::get_bool( 'tiparna_qrwc_requests_enabled' ) && '' !== Options::get_request_page_url();
	}

	/**
	 * Returns the button of a product in a box of its own, in which the script also shows the messages.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product           $product    The product.
	 * @param   array<string, string> $attributes Optional. Further attributes of the button. Default is the class of WooCommerce's buttons.
	 * @param   array<string, string> $box        Optional. Further attributes of the box. Default is none.
	 *
	 * @return  string
	 */
	protected static function render_button( \WC_Product $product, array $attributes = array(), array $box = array() ): string {
		$attributes += array(
			'type'  => 'submit',
			'name'  => self::BUTTON,
			'value' => (string) $product->get_id(),
			'class' => 'button',
		);

		$attributes['class'] .= ' tiparna-quote-requests-button__button ' . wc_wp_theme_get_element_class_name( 'button' );
		$box['class']         = 'tiparna-quote-requests-button ' . ( RequestRules::shows_price( $product ) ? '' : 'tiparna-quote-requests-button--without-price ' ) . ( $box['class'] ?? '' );
		return \sprintf( '<div %1$s><button %2$s>%3$s</button></div>', wc_implode_html_attributes( $box ), wc_implode_html_attributes( $attributes ), esc_html( Options::get_request_button_text( $product ) ) );
	}

	// endregion
}
