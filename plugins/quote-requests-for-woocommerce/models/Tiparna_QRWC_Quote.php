<?php declare( strict_types=1 );

use Automattic\WooCommerce\Enums\OrderStatus;
use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\OrderType;

defined( 'ABSPATH' ) || exit;

/**
 * Models a quote, an order of a type of its own that is answered instead of paid.
 *
 * WooCommerce's own data stores read and write it on either order storage. The rules on what may follow which status live here, where forms, jobs and WooCommerce's REST API all meet them.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Tiparna_QRWC_Quote extends WC_Order {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_type(): string {
		return OrderType::NAME;
	}

	/**
	 * {@inheritDoc}
	 *
	 * A quote is answered, and the order made from it is paid.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function needs_payment(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * A quote the customer can accept stays as they see it until staff take it back.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function is_editable(): bool {
		/** This filter is documented in woocommerce/includes/class-wc-order.php */
		return (bool) apply_filters( 'wc_order_is_editable', $this->has_status( array( 'quote-request', 'quote-rejected', OrderStatus::AUTO_DRAFT ) ), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
	}

	/**
	 * {@inheritDoc}
	 *
	 * A quote that nobody paid has nothing to refund.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_remaining_refund_amount(): string {
		return '0';
	}

	/**
	 * {@inheritDoc}
	 *
	 * WooCommerce copies an order from one storage to the other this way, so the status arrives as it is, without the rules for a change and without a new date.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $props   The values by property.
	 * @param   string       $context Optional. The context WooCommerce hands on. Default is 'set'.
	 */
	#[\Override]
	public function set_props( $props, $context = 'set' ): bool|WP_Error {
		if ( is_string( $props['status'] ?? null ) ) {
			parent::set_status( $props['status'] );
			unset( $props['status'] );
		}

		return parent::set_props( $props, $context );
	}

	/**
	 * Sets the status and the date of a quote that was accepted, rejected or cancelled or has expired, and leaves both as they are where the change is refused.
	 *
	 * The answer names the same status twice after a refusal. An exception would end the request, since WooCommerce catches none in its order form. An accepted quote names its order, so the order's id is stored first.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string       $new_status    The status, with or without its 'wc-' prefix.
	 * @param   string|false $note          Optional. The note the change leaves on the quote. Default is none beside WooCommerce's own.
	 * @param   bool         $manual_update Optional. Whether a person changes the status by hand. Default is false.
	 *
	 * @return  array{from: string, to: string}
	 */
	#[\Override]
	public function set_status( $new_status, $note = '', $manual_update = false ): array {
		$from        = $this->get_status( 'edit' );
		$to          = OrderUtil::remove_status_prefix( (string) $new_status );
		$is_restored = OrderStatus::TRASH === $from;
		$is_change   = $this->object_read && $from !== $to;
		if ( ! $is_change || ( $this->can_change_status_to( $to ) && ( 'quote-accepted' !== $to || $is_restored || '' !== $this->get_meta( '_accepted_order_id' ) ) ) ) {
			parent::set_status( $to, $note, $manual_update );
			if ( $is_change && ! $is_restored && $this->is_valid_status( $to ) ) {
				foreach ( array( 'accepted', 'rejected', 'expired', 'cancelled' ) as $type ) {
					"quote-$type" === $to ? $this->update_meta_data( "_date_$type", gmdate( 'Y-m-d H:i:s' ) ) : $this->delete_meta_data( "_date_$type" );
				}
			}
		}

		return array(
			'from' => $from,
			'to'   => $this->get_status( 'edit' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * It answers false for a status the quote refuses too.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function update_status( $new_status, $note = '', $manual = false ): bool {
		return parent::update_status( $new_status, $note, $manual ) && $this->has_status( OrderUtil::remove_status_prefix( (string) $new_status ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * WooCommerce's order tables restore only a status of its own list, which feeds its reports and customers' totals too, so the quotes' statuses join the list for this call alone.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function untrash(): bool {
		$add_statuses = static fn ( array $statuses ): array => $statuses + OrderType::get_statuses();
		add_filter( 'wc_order_statuses', $add_statuses );
		try {
			return parent::untrash();
		} finally {
			remove_filter( 'wc_order_statuses', $add_statuses );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * A quote saved without a status is a new request, which staff see, rather than an order pending payment, which no quote screen lists.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function save(): int {
		if ( '' === $this->get_status( 'edit' ) ) {
			$this->set_status( 'quote-request' );
		}

		return parent::save();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<string>
	 */
	#[\Override]
	protected function get_valid_statuses(): array {
		return array_keys( OrderType::get_statuses() );
	}

	// endregion

	// region METHODS

	/**
	 * Returns whether the quote may take a status now: an accepted quote keeps its status, and only a quote that waits on the customer can be accepted, until its end date, rejected or expire. A quote in the trash can only take back the status it had.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $status The status without its 'wc-' prefix.
	 *
	 * @return  bool
	 */
	public function can_change_status_to( string $status ): bool {
		$from = $this->get_status();
		if ( OrderStatus::TRASH === $status ) {
			return true;
		}

		if ( OrderStatus::TRASH === $from ) { // Out of the trash, a quote only takes back the status it had, which WooCommerce and WordPress store with their prefix.
			return "wc-$status" === $this->get_meta( '_wp_trash_meta_status' );
		}

		$is_new = ! $this->is_valid_status( $from );
		if ( OrderStatus::AUTO_DRAFT === $status || ! $this->is_valid_status( $status ) ) {
			return $is_new && OrderStatus::AUTO_DRAFT === $status;
		}

		$can_change = match ( true ) {
			$is_new => true,
			'quote-accepted' === $from => false,
			'quote-accepted' === $status => 'quote-waiting' === $from && ! $this->has_ended(),
			in_array( $status, array( 'quote-rejected', 'quote-expired' ), true ) => 'quote-waiting' === $from,
			default => true,
		};

		/**
		 * Filters whether a quote may take a status.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   bool               $can_change Whether the quote may take the status.
		 * @param   string             $status     The status without its 'wc-' prefix.
		 * @param   Tiparna_QRWC_Quote $quote      The quote, which still has its present status.
		 */
		return (bool) apply_filters( 'quote_requests_for_woocommerce/quote/can_change_status', $can_change, $status, $this );
	}

	/**
	 * Returns when the quote was accepted, rejected or cancelled, when it expired or when it ends, or null when it has no such date.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   'accepted'|'rejected'|'expired'|'cancelled'|'expiring' $type Which date, where 'expiring' is the end date.
	 *
	 * @return  WC_DateTime|null
	 */
	public function get_date( string $type ): ?WC_DateTime {
		$date = $this->get_meta( "_date_$type" );
		$date = is_string( $date ) ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $date, new DateTimeZone( 'UTC' ) ) : false;
		return false === $date ? null : wc_string_to_datetime( $date->format( 'Y-m-d\TH:i:s\Z' ) ); // In the site's time zone, as WooCommerce's own dates.
	}

	/**
	 * Sets the moment after which the quote can no longer be accepted, or removes it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   DateTimeInterface|null $date The moment, or null for a quote that never ends.
	 *
	 * @return  void
	 */
	public function set_date_expiring( ?DateTimeInterface $date ): void {
		is_null( $date ) ? $this->delete_meta_data( '_date_expiring' ) : $this->update_meta_data( '_date_expiring', gmdate( 'Y-m-d H:i:s', $date->getTimestamp() ) );
	}

	/**
	 * Returns whether the quote's end date has passed, whatever its status, which a job changes only later.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public function has_ended(): bool {
		$date = $this->get_date( 'expiring' );
		return ! is_null( $date ) && time() >= $date->getTimestamp();
	}

	// endregion
}
