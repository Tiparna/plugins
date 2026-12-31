<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Integrations;

use Tiparna\QuoteRequests\OrderType;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ConditionalComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Lets a customer look up a quote by the number that WooCommerce Sequential Order Numbers Pro gave it.
 *
 * That plugin finds orders alone by their number.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class SequentialOrderNumbersPro implements ComponentInterface, ConditionalComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public static function should_load(): bool {
		return \function_exists( 'wc_seq_order_number_pro' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'quote_requests_for_woocommerce/quote_lookup/quote_id', array( $this, 'find_quote_id' ), 10, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Returns the id of the quote with a number, or the id the number is where no quote has it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int    $quote_id The id.
	 * @param   string $number   The number the customer entered.
	 *
	 * @return  int
	 */
	public function find_quote_id( int $quote_id, string $number ): int {
		$quotes = '' === $number ? array() : wc_get_orders(
			array(
				'type'       => OrderType::NAME,
				'status'     => \array_keys( OrderType::get_statuses() ),
				'meta_key'   => '_order_number_formatted', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- That plugin stores the number nowhere else.
				'meta_value' => $number, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- That plugin stores the number nowhere else.
				'limit'      => 1,
			)
		);
		return \is_array( $quotes ) && array() !== $quotes ? $quotes[0]->get_id() : $quote_id;
	}

	// endregion
}
