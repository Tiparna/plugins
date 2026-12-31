<?php declare( strict_types=1 );

use Automattic\WooCommerce\Enums\OrderStatus;
use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\Answering;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\OrderType;

defined( 'ABSPATH' ) || exit;

/**
 * Models a quote, an order of a type of its own that is answered instead of paid.
 *
 * WooCommerce's own data stores read and write it on either order storage. The rules on what may follow which status live here, where forms, jobs and WooCommerce's REST API all meet them.
 *
 * @api
 *
 * @since   1.0.0
 * @version 2.0.0
 */
final class Tiparna_QRWC_Quote extends WC_Order {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|object $quote Optional. The quote, its post or its id. Default is a new quote, which save() stores.
	 *
	 * @throws  InvalidArgumentException Thrown when the order is not a quote, which save() would turn it into.
	 */
	public function __construct( $quote = 0 ) {
		parent::__construct( $quote );

		if ( 0 < $this->get_id() && OrderType::NAME !== OrderUtil::get_order_type( $this->get_id() ) ) {
			throw new InvalidArgumentException( 'The order is not a quote.' );
		}
	}

	// endregion

	// region GETTERS

	/**
	 * Returns when the quote was accepted, rejected or cancelled, when it expired or when it ends, or null when it stores no such date or none that can be read.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @param   'accepted'|'rejected'|'expired'|'cancelled'|'expiring' $type The date to return, where 'expiring' is the end date.
	 *
	 * @return  WC_DateTime|null
	 */
	public function get_date( string $type ): ?WC_DateTime {
		$date = $this->get_meta( OrderType::META_DATES[ $type ] ?? '' );
		$date = is_string( $date ) ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $date, new DateTimeZone( 'UTC' ) ) : false;
		return false === $date ? null : wc_string_to_datetime( $date->format( 'Y-m-d\TH:i:s\Z' ) ); // In the site's time zone, as WooCommerce's own dates.
	}

	/**
	 * Returns whether the quote's end date has passed, whatever its status.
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

	/**
	 * Returns the conditions the quote is offered under, as plain text that can hold several lines, or an empty string when it has none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function get_conditions(): string {
		$conditions = $this->get_meta( OrderType::META_CONDITIONS );
		return is_string( $conditions ) ? $conditions : '';
	}

	/**
	 * Returns the order made from the accepted quote, or null when it has none or the order is gone.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  WC_Order|null
	 */
	public function get_accepted_order(): ?WC_Order {
		$order = wc_get_order( filter_var( $this->get_meta( OrderType::META_ACCEPTED_ORDER ), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ) ?? 0 );
		return $order instanceof WC_Order ? $order : null;
	}

	/**
	 * Returns the status the customer reads: accepted once the quote names its order, and expired once its end date has passed without an answer, whatever its own status says by then.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function get_customer_status(): string {
		return match ( true ) {
			'' !== $this->get_meta( OrderType::META_ACCEPTED_ORDER ) => OrderType::STATUS_ACCEPTED,
			$this->has_status( OrderType::STATUS_WAITING ) && $this->has_ended() => OrderType::STATUS_EXPIRED,
			default => $this->get_status(),
		};
	}

	/**
	 * Returns the label of the status the customer reads.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function get_customer_status_label(): string {
		$status = $this->get_customer_status();
		return match ( $status ) {
			OrderType::STATUS_REQUEST   => _x( 'Request received', 'quote status for customers', 'quote-requests-for-woocommerce' ),
			OrderType::STATUS_WAITING   => _x( 'Waiting for your answer', 'quote status for customers', 'quote-requests-for-woocommerce' ),
			OrderType::STATUS_EXPIRED   => _x( 'Expired', 'quote status for customers', 'quote-requests-for-woocommerce' ),
			OrderType::STATUS_REJECTED  => _x( 'Declined', 'quote status for customers', 'quote-requests-for-woocommerce' ),
			OrderType::STATUS_ACCEPTED  => _x( 'Accepted', 'quote status for customers', 'quote-requests-for-woocommerce' ),
			OrderType::STATUS_CANCELLED => _x( 'Cancelled', 'quote status for customers', 'quote-requests-for-woocommerce' ),
			default                     => OrderType::get_statuses()[ "wc-$status" ] ?? '',
		};
	}

	/**
	 * Returns whether the customer may know of the quote: not while it is a draft or in the trash, and as a request or a cancelled quote only where they asked for it, since staff can still be working on theirs.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public function is_visible_to_customer(): bool {
		return $this->is_valid_status( $this->get_status() )
			&& ( 'checkout' === $this->get_created_via() || $this->has_offer() )
			&& 'yes' !== $this->get_meta( '_anonymized' ); // WooCommerce leaves the key of an order whose personal data it removed, and gives all of them the same email address.
	}

	/**
	 * Returns whether the customer may see the quote's amounts, which staff can still be working on while it is a request.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public function has_offer(): bool {
		return ! in_array( $this->get_customer_status(), array( OrderType::STATUS_REQUEST, OrderType::STATUS_CANCELLED ), true );
	}

	/**
	 * Returns a hash of everything the customer agrees to by accepting the stored quote, which changes when any part of it does.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function get_offer_hash(): string {
		$props = array( 'customer_id', 'billing', 'shipping', 'currency', 'prices_include_tax', 'discount_total', 'discount_tax', 'shipping_total', 'shipping_tax', 'cart_tax', 'total', 'total_tax' );
		$offer = array(
			array_intersect_key( $this->get_base_data(), array_flip( $props ) ),
			array_map( static fn ( WC_Order_Item $item ): array => $item->get_data(), $this->get_items( Answering::ITEM_TYPES ) ),
			$this->get_conditions(),
			$this->get_meta( OrderType::META_DATES['expiring'] ),
		);
		return hash( 'sha256', (string) wp_json_encode( $offer ) );
	}

	// endregion

	// region SETTERS

	/**
	 * Sets the moment after which the quote can no longer be accepted.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   DateTimeInterface|null $date The moment, or null for a quote that never ends.
	 *
	 * @return  void
	 */
	public function set_date_expiring( ?DateTimeInterface $date ): void {
		$this->update_meta_data( OrderType::META_DATES['expiring'], is_null( $date ) ? '' : gmdate( 'Y-m-d H:i:s', $date->getTimestamp() ) );
	}

	/**
	 * Sets the conditions the quote is offered under.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $conditions The conditions as plain text, or an empty string for none.
	 *
	 * @return  void
	 */
	public function set_conditions( string $conditions ): void {
		$this->update_meta_data( OrderType::META_CONDITIONS, $conditions );
	}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_type(): string {
		return OrderType::NAME;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function needs_payment(): bool {
		return false;
	}

	/**
	 * Returns whether staff can edit the quote's items, which stay as the customer sees them while the customer can accept the quote.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	#[\Override]
	public function is_editable(): bool {
		/** This filter is documented in woocommerce/includes/class-wc-order.php */
		return true === apply_filters( 'wc_order_is_editable', $this->has_status( array( OrderType::STATUS_REQUEST, OrderType::STATUS_REJECTED, OrderStatus::AUTO_DRAFT ) ), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
	}

	/**
	 * Returns the address at which the customer sees the quote: in their account, or with its key on the shop's page for quotes, or an empty string where the shop has neither.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	#[\Override]
	public function get_view_order_url(): string {
		$page = Options::get_tracking_page();
		$url  = match ( true ) {
			0 !== $this->get_customer_id() && '' !== get_option( 'woocommerce_myaccount_view-quote_endpoint', 'view-quote' ) => wc_get_endpoint_url( 'view-quote', (string) $this->get_id(), wc_get_page_permalink( 'myaccount' ) ),
			0 !== $page => add_query_arg(
				array(
					'quote_id'  => $this->get_id(),
					'quote_key' => $this->get_order_key(),
				),
				(string) get_permalink( $page )
			),
			default => '',
		};

		/** This filter is documented in woocommerce/includes/class-wc-order.php */
		$url = apply_filters( 'woocommerce_get_view_order_url', $url, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
		return is_string( $url ) ? $url : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_remaining_refund_amount(): string {
		return '0';
	}

	/**
	 * Sets several properties at once, the status without the rules for a change and without a new date, because WooCommerce copies a quote from one order storage to the other this way.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $props   The values by property.
	 * @param   string       $context Optional. The context WooCommerce hands on. Default is 'set'.
	 *
	 * @return  bool|WP_Error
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
	 * Sets the status and the date that belongs to it, and leaves both as they are where the quote refuses the change, which the answer shows by naming the same status twice. Where it refuses a person's change of a draft, the draft becomes a request instead.
	 *
	 * A quote that goes to the customer without an end date of its own, or with one that has passed, takes the one the shop's settings give it.
	 *
	 * It throws nothing, since WooCommerce calls it from its order form outside any catch.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @param   string       $new_status    The status, with or without its 'wc-' prefix.
	 * @param   string|false $note          Optional. A text before the note the change leaves on the quote, or false for no note. Default is none.
	 * @param   bool         $manual_update Optional. Whether a person changes the status by hand. Default is false.
	 *
	 * @return  array{from: string, to: string}
	 */
	#[\Override]
	public function set_status( $new_status, $note = '', $manual_update = false ): array {
		$from = $this->get_status( 'edit' );
		$to   = OrderUtil::remove_status_prefix( (string) $new_status );
		if ( $this->object_read && $from === $to ) { // WooCommerce would turn the status of a plugin that is gone into pending.
			return array(
				'from' => $from,
				'to'   => $to,
			);
		}

		$is_restored = OrderStatus::TRASH === $from;
		$is_allowed  = ! $this->object_read || ( $this->can_change_status_to( $to ) && ( OrderType::STATUS_ACCEPTED !== $to || $is_restored || '' !== $this->get_meta( OrderType::META_ACCEPTED_ORDER ) ) );
		if ( ! $is_allowed && $manual_update && in_array( $from, array( OrderStatus::AUTO_DRAFT, OrderStatus::DRAFT ), true ) ) {
			$is_allowed = true;
			$to         = OrderType::STATUS_REQUEST; // WooCommerce deletes drafts, and its editor does not say that a status was refused.
		}

		if ( $is_allowed ) {
			parent::set_status( $to, $note, $manual_update );
			if ( $this->object_read && ! $is_restored && $this->is_valid_status( $to ) ) {
				$dates = array(
					OrderType::STATUS_ACCEPTED  => OrderType::META_DATES['accepted'],
					OrderType::STATUS_REJECTED  => OrderType::META_DATES['rejected'],
					OrderType::STATUS_EXPIRED   => OrderType::META_DATES['expired'],
					OrderType::STATUS_CANCELLED => OrderType::META_DATES['cancelled'],
				);
				foreach ( $dates as $status => $key ) {
					$status === $to ? $this->update_meta_data( $key, gmdate( 'Y-m-d H:i:s' ) ) : $this->delete_meta_data( $key );
				}

				if ( OrderType::STATUS_WAITING === $to && ( $this->has_ended() || ! $this->meta_exists( OrderType::META_DATES['expiring'] ) ) ) {
					$days = Options::get_int( 'tiparna_qrwc_validity_days' );
					$this->set_date_expiring( 0 === $days ? null : current_datetime()->modify( "+$days days" )->setTime( 23, 59, 59 ) );
				}
			}
		}

		return array(
			'from' => $from,
			'to'   => $this->get_status( 'edit' ),
		);
	}

	/**
	 * Sets the status and saves the quote, returning whether the quote took the status.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $new_status The status, with or without its 'wc-' prefix.
	 * @param   string $note       Optional. A text before the note the change leaves on the quote. Default is none.
	 * @param   bool   $manual     Optional. Whether a person changes the status by hand. Default is false.
	 *
	 * @return  bool
	 */
	#[\Override]
	public function update_status( $new_status, $note = '', $manual = false ): bool {
		parent::update_status( $new_status, $note, $manual ); // Its answer is no where another plugin throws once the status is stored.
		return 0 !== $this->get_id() && OrderUtil::remove_status_prefix( (string) $new_status ) === $this->data['status'];
	}

	/**
	 * Applies a coupon without counting it as used, since a quote is only an offer and its order uses the coupon.
	 *
	 * WooCommerce counts no use for an order in one of its unpaid ends, so the quote's status joins those for this call alone.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string|WC_Coupon $raw_coupon The coupon or its code.
	 *
	 * @return  true|WP_Error
	 */
	#[\Override]
	public function apply_coupon( $raw_coupon ): true|WP_Error {
		$add_status = fn ( array $statuses ): array => array( ...$statuses, $this->get_status( 'edit' ) ); // Unlike a new quote's empty status, the pending WooCommerce shows for it is also an order's.
		add_filter( 'woocommerce_update_coupon_usage_invalid_statuses', $add_status );
		try {
			return parent::apply_coupon( $raw_coupon );
		} finally {
			remove_filter( 'woocommerce_update_coupon_usage_invalid_statuses', $add_status );
		}
	}

	/**
	 * Restores the quote from the trash with the status it had.
	 *
	 * WooCommerce's order tables restore only a status of its own list, so the quotes' statuses join the list for this call alone.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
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
	 * Saves the quote, one without a status as a new request, where WooCommerce would store an order pending payment.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  int
	 */
	#[\Override]
	public function save(): int {
		if ( '' === $this->get_status( 'edit' ) ) {
			$this->set_status( OrderType::STATUS_REQUEST );
		}

		return parent::save();
	}

	/**
	 * Returns the statuses the quote can have, with their 'wc-' prefix.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @return  list<string>
	 */
	#[\Override]
	protected function get_valid_statuses(): array {
		return array_keys( OrderType::get_statuses() );
	}

	/**
	 * Runs WooCommerce's hooks for a change of status, then notes the change by the quotes' own labels, which WooCommerce does not know, and announces it.
	 *
	 * A change that could not be stored waits for the save that stores it. The status tells whether it is stored, since WooCommerce also calls a save failed when another plugin throws once the quote is written.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	#[\Override]
	protected function status_transition(): void {
		if ( isset( $this->get_changes()['status'] ) ) {
			return;
		}

		/**
		 * The change WooCommerce recorded.
		 *
		 * @var array{from: string, to: string, note: string|false, manual: bool}|false $change
		 */
		$change = $this->status_transition;
		if ( false !== $change ) {
			$this->status_transition = array( 'note' => false ) + $change;
		}

		parent::status_transition();

		if ( false === $change || in_array( $change['from'], array( OrderStatus::TRASH, $change['to'] ), true ) || ! $this->is_valid_status( $change['to'] ) ) {
			return;
		}

		$status   = $change['to'];
		$previous = $this->is_valid_status( $change['from'] ) ? $change['from'] : '';
		if ( false !== $change['note'] ) {
			$labels = OrderType::get_statuses();
			/* translators: 1: The status the quote had. 2: The status it has. */
			$note = '' === $previous ? '' : sprintf( __( 'Quote status changed from %1$s to %2$s.', 'quote-requests-for-woocommerce' ), $labels[ "wc-$previous" ], $labels[ "wc-$status" ] );
			$note = trim( "{$change['note']} $note" );
			if ( '' !== $note ) {
				$this->add_order_note( $note, 0, $change['manual'] );
			}
		}

		/**
		 * Fires once a quote is stored with another status, a new quote included, but not when it goes to the trash or comes back.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   Tiparna_QRWC_Quote $quote    The quote.
		 * @param   string             $status   The status without its 'wc-' prefix.
		 * @param   string             $previous The status before, or an empty string where the quote is new or had none of a quote's.
		 */
		do_action( 'quote_requests_for_woocommerce/quote/status_changed', $this, $status, $previous );
	}

	// endregion

	// region METHODS

	/**
	 * Returns whether the quote's status and end date let it take a status now.
	 *
	 * To be accepted, it also has to name the order made from it, which only set_status() checks, so this answers before that order exists.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $status The status without its 'wc-' prefix.
	 *
	 * @return  bool
	 */
	public function can_change_status_to( string $status ): bool {
		if ( OrderStatus::TRASH === $status ) {
			return true;
		}

		$from = $this->get_status( 'edit' );
		if ( OrderStatus::TRASH === $from ) { // Out of the trash, a quote only takes back the status it had, which WooCommerce and WordPress store with their prefix.
			$had = $this->get_meta( '_wp_trash_meta_status' );
			return in_array( $had, $this->get_valid_statuses(), true ) ? "wc-$status" === $had : OrderStatus::PENDING === $status && '' === $this->get_meta( OrderType::META_ACCEPTED_ORDER ); // WooCommerce restores an order whose status it does not know as pending.
		}

		$is_new = ! $this->is_valid_status( $from );
		if ( OrderStatus::AUTO_DRAFT === $status || ! in_array( "wc-$status", $this->get_valid_statuses(), true ) ) { // is_valid_status() passes a status with its prefix, which the comparisons below do not know.
			return $is_new && OrderStatus::AUTO_DRAFT === $status;
		}

		if ( $is_new && OrderType::STATUS_REQUEST === $status ) { // A new quote needs one status to be stored with.
			return true;
		}

		$can_change = match ( true ) {
			$is_new => true,
			OrderType::STATUS_ACCEPTED === $from => false,
			OrderType::STATUS_ACCEPTED === $status => OrderType::STATUS_WAITING === $from && ! $this->has_ended(),
			in_array( $status, array( OrderType::STATUS_REJECTED, OrderType::STATUS_EXPIRED ), true ) => OrderType::STATUS_WAITING === $from,
			default => true,
		};

		/**
		 * Filters whether a quote may take a status, where a new quote may always be a request.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   bool               $can_change Whether the quote may take the status.
		 * @param   string             $status     The status without its 'wc-' prefix.
		 * @param   Tiparna_QRWC_Quote $quote      The quote, which still has its present status.
		 */
		return true === apply_filters( 'quote_requests_for_woocommerce/quote/can_change_status', $can_change, $status, $this );
	}

	// endregion
}
