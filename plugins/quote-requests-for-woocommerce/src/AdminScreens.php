<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Automattic\WooCommerce\Caches\OrderCountCache;
use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Makes WooCommerce's list and editor of orders speak of quotes, know their statuses and look as they do for orders, on the quotes' screens alone.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class AdminScreens implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The quote whose items WooCommerce prints, if any.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     \Tiparna_QRWC_Quote|null
	 */
	protected ?\Tiparna_QRWC_Quote $printed_quote = null;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Assets $assets The registrar of the plugin's built scripts and styles.
	 */
	public function __construct( protected Assets $assets ) {}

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
		add_action( 'current_screen', array( $this, 'open_quote' ) );
		add_action( 'current_screen', array( $this, 'set_up_screen' ) );
		add_action( 'woocommerce_admin_order_item_headers', array( $this, 'set_up_items' ) );
		add_filter( 'woocommerce_order_updated_messages', array( $this, 'add_updated_messages' ) );
		add_filter( 'post_updated_messages', array( $this, 'add_updated_messages' ) );
		add_filter( 'bulk_post_updated_messages', array( $this, 'add_bulk_updated_messages' ), 11 ); // After WooCommerce, which adds the orders' messages at the default priority.
	}

	// endregion

	// region METHODS

	/**
	 * Returns the ids of the screens that list and edit an order type on the active order storage, or none outside wp-admin.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $order_type The order type.
	 *
	 * @return  array{list?: string, editor?: string}
	 */
	public static function get_screen_ids( string $order_type ): array {
		// WooCommerce defines the function only in wp-admin, where its screens are, while another plugin may set a screen outside it.
		if ( ! \function_exists( 'wc_get_page_screen_id' ) ) {
			return array();
		}

		$editor = wc_get_page_screen_id( $order_type );

		return array(
			'list'   => OrderUtil::custom_orders_table_usage_is_enabled() ? $editor : "edit-$order_type",
			'editor' => $editor,
		);
	}

	// endregion

	// region HOOKS

	/**
	 * Sends a request for a quote in the orders' own editor, to which WooCommerce's preview links every order, to the quote's editor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WP_Screen $screen The current screen.
	 *
	 * @return  void
	 */
	public function open_quote( \WP_Screen $screen ): void {
		if ( ! OrderUtil::custom_orders_table_usage_is_enabled() || ! \in_array( $screen->id, self::get_screen_ids( 'shop_order' ), true ) ) {
			return;
		}

		$quote = OrderType::get_quote( \filter_var( wp_unslash( $_GET['id'] ?? '' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The request only opens an editor, which checks the user's rights.
		if ( ! \is_null( $quote ) ) {
			wp_safe_redirect( $quote->get_edit_order_url() );
			exit;
		}
	}

	/**
	 * Hooks what the quotes' list and editor need for the rest of their request.
	 *
	 * The statuses join WooCommerce's list only on the quotes' own, because it also feeds WooCommerce's reports and its customers' totals.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WP_Screen $screen The current screen.
	 *
	 * @return  void
	 */
	public function set_up_screen( \WP_Screen $screen ): void {
		if ( ! \in_array( $screen->id, self::get_screen_ids( OrderType::NAME ), true ) ) {
			return;
		}

		if ( OrderUtil::is_order_list_table_screen( OrderType::NAME ) ) {
			add_filter( 'wc_order_statuses', array( $this, 'add_statuses' ) );
			new OrderCountCache()->flush( OrderType::NAME ); // A count made elsewhere lacks the quotes' statuses, and the list would look empty.
		}

		add_filter( 'gettext_woocommerce', array( $this, 'replace_text' ), 10, 2 );
		add_filter( 'ngettext_woocommerce', array( $this, 'replace_plural' ), 10, 4 );
		add_filter( 'admin_body_class', array( $this, 'add_body_class' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// WooCommerce prints its page header only on the screens it knows.
		wc_admin_connect_page(
			array(
				'id'        => 'tiparna-quotes',
				'screen_id' => \rtrim( "$screen->id-$screen->action", '-' ),
				'title'     => __( 'Quotes', 'quote-requests-for-woocommerce' ),
			)
		);
	}

	/**
	 * Words a quote's items for a quote also where an AJAX request, which has no screen, prints them, and any other order's as WooCommerce does.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The order whose items WooCommerce prints.
	 *
	 * @return  void
	 */
	public function set_up_items( \WC_Order $order ): void {
		$this->printed_quote = $order instanceof \Tiparna_QRWC_Quote ? $order : null;
		if ( \is_null( $this->printed_quote ) ) {
			remove_filter( 'gettext_woocommerce', array( $this, 'replace_text' ) );
		} else {
			add_filter( 'gettext_woocommerce', array( $this, 'replace_text' ), 10, 2 );
		}
	}

	/**
	 * Adds the quotes' statuses to WooCommerce's.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $statuses The label of each status by the status with its 'wc-' prefix.
	 *
	 * @return  array<string, string>
	 */
	public function add_statuses( array $statuses ): array {
		return $statuses + OrderType::get_statuses();
	}

	/**
	 * Replaces the texts in which WooCommerce's list and editor speak of an order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $translation WooCommerce's translation.
	 * @param   string $text        WooCommerce's text.
	 *
	 * @return  string
	 */
	public function replace_text( string $translation, string $text ): string {
		return match ( $text ) {
			'Order' => __( 'Quote', 'quote-requests-for-woocommerce' ),
			/* translators: %s: The quote's number. */
			'Order #%s' => __( 'Quote #%s', 'quote-requests-for-woocommerce' ),
			/* translators: %s: The quote's number. */
			'Order %s is locked.' => __( 'Quote %s is locked.', 'quote-requests-for-woocommerce' ),
			'Order Total' => __( 'Quote Total', 'quote-requests-for-woocommerce' ),
			'Search orders' => __( 'Search quotes', 'quote-requests-for-woocommerce' ),
			'Order ID' => __( 'Quote ID', 'quote-requests-for-woocommerce' ),
			'Edit this order' => __( 'Edit this quote', 'quote-requests-for-woocommerce' ),
			'Customer notes about the order' => __( 'Customer notes about the quote', 'quote-requests-for-woocommerce' ),
			'When you receive a new order, it will appear here.' => __( 'When you receive or add a quote, it will appear here.', 'quote-requests-for-woocommerce' ),
			/* translators: 1: The start of the link. 2: The end of the link. */
			'Custom fields can be used to add extra metadata to an order that you can %1$suse in your theme%2$s.' => __( 'Custom fields can be used to add extra metadata to a quote that you can %1$suse in your theme%2$s.', 'quote-requests-for-woocommerce' ),
			/* translators: %s: The name of the user who edits the quote. */
			'%s is currently editing this order. Do you want to take over?' => __( '%s is currently editing this quote. Do you want to take over?', 'quote-requests-for-woocommerce' ),
			'Order note added.' => __( 'Quote note added.', 'quote-requests-for-woocommerce' ),
			'Order note added and emailed to the customer.' => __( 'Quote note added and emailed to the customer.', 'quote-requests-for-woocommerce' ),
			"You may need to manually restore the item's stock." => '', // No quote takes anything from the stock.
			'Could not load order notes.' => __( 'Could not load quote notes.', 'quote-requests-for-woocommerce' ),
			'Amounts are before tax, and percentages apply to the order items after discounts.' => __( 'Amounts are before tax, and percentages apply to the quote items after discounts.', 'quote-requests-for-woocommerce' ),
			'This action cannot be reversed. Are you sure you wish to erase personal data from the selected orders?' => __( 'This action cannot be reversed. Are you sure you wish to erase personal data from the selected quotes?', 'quote-requests-for-woocommerce' ),
			'This order is no longer editable.' => __( 'The items of this quote are no longer editable.', 'quote-requests-for-woocommerce' ),
			'To edit this order change the status back to "Pending payment"' => $this->get_locked_hint(),
			default => $translation,
		};
	}

	/**
	 * Replaces the texts in which WooCommerce's list counts orders.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $translation WooCommerce's translation.
	 * @param   string $single      WooCommerce's text for one order.
	 * @param   string $plural      WooCommerce's text for several orders.
	 * @param   int    $number      How many orders there are.
	 *
	 * @return  string
	 */
	public function replace_plural( string $translation, string $single, string $plural, int $number ): string {
		return match ( $single ) {
			/* translators: %s: The number of quotes. */
			'%s order moved to the Trash.' => _n( '%s quote moved to the Trash.', '%s quotes moved to the Trash.', $number, 'quote-requests-for-woocommerce' ),
			/* translators: %s: The number of quotes. */
			'%s order restored from the Trash.' => _n( '%s quote restored from the Trash.', '%s quotes restored from the Trash.', $number, 'quote-requests-for-woocommerce' ),
			/* translators: %s: The number of quotes. */
			'%s order permanently deleted.' => _n( '%s quote permanently deleted.', '%s quotes permanently deleted.', $number, 'quote-requests-for-woocommerce' ),
			/* translators: %s: The number of quotes. */
			'Removed personal data from %s order.' => _n( 'Removed personal data from %s quote.', 'Removed personal data from %s quotes.', $number, 'quote-requests-for-woocommerce' ),
			/* translators: %s: The number of quotes. */
			'%s order not updated, somebody is editing it.' => _n( '%s quote not updated, somebody is editing it.', '%s quotes not updated, somebody is editing them.', $number, 'quote-requests-for-woocommerce' ),
			default => $translation,
		};
	}

	/**
	 * Adds the notices a quote's editor shows once it saved the quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, array<int, string>> $messages The notices by order type or post type and number.
	 *
	 * @return  array<string, array<int, string>>
	 */
	public function add_updated_messages( array $messages ): array {
		return array( OrderType::NAME => \array_fill_keys( array( 1, 4 ), __( 'Quote updated.', 'quote-requests-for-woocommerce' ) ) ) + $messages;
	}

	/**
	 * Adds the notices of the quotes' list in the posts storage, which are those WooCommerce made for orders in the wording of the quotes' screens.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, array<string, string>> $messages The notices by post type and action.
	 *
	 * @return  array<string, array<string, string>>
	 */
	public function add_bulk_updated_messages( array $messages ): array {
		return array( OrderType::NAME => $messages['shop_order'] ?? array() ) + $messages;
	}

	/**
	 * Adds the class of the orders screen, to which WooCommerce binds the look of its list and editor and the click that opens a row.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $classes The page's classes, separated by spaces.
	 *
	 * @return  string
	 */
	public function add_body_class( string $classes ): string {
		return $classes . ( OrderUtil::custom_orders_table_usage_is_enabled() ? ' woocommerce_page_wc-orders ' : ' post-type-shop_order ' );
	}

	/**
	 * Loads the style of the quotes' screens.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function enqueue_assets(): void {
		if ( $this->assets->register_style( Plugin::SLUG . '-quotes-screens', 'assets/build/quotes-screens.css' ) ) {
			wp_enqueue_style( Plugin::SLUG . '-quotes-screens' );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Returns what makes the printed quote's items editable again.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	protected function get_locked_hint(): string {
		return ! \is_null( $this->printed_quote ) && ! $this->printed_quote->has_status( OrderType::STATUS_REQUEST ) && $this->printed_quote->can_change_status_to( OrderType::STATUS_REQUEST )
			/* translators: %s: The name of the status of a new request. */
			? \sprintf( __( 'To edit the items, change the quote\'s status back to "%s".', 'quote-requests-for-woocommerce' ), OrderType::get_statuses()[ 'wc-' . OrderType::STATUS_REQUEST ] ?? '' )
			: __( 'The items cannot be changed while the quote has this status.', 'quote-requests-for-woocommerce' );
	}

	// endregion
}
