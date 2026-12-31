<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Autocompletion;
use Tiparna\LinkedOrders\Options;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;
use Tiparna\LinkedOrders\Tests\Support\RestoresOptionsTrait;

#[CoversClass( Autocompletion::class )]
final class AutocompletionTest extends TestCase {
	use OrderStorageTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_lowc_autocomplete_descendants', 'tiparna_lowc_autocomplete_unpaid' );

	#[Before]
	protected function enable_autocompletion(): void {
		update_option( 'tiparna_lowc_autocomplete_descendants', 'yes' );
	}

	#[DataProvider( 'storages' )]
	public function test_completing_an_order_completes_its_descendants_with_a_note( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		list( $root, $child, $grandchild ) = $this->create_tree();

		$root->update_status( 'completed' );

		foreach ( array( $child, $grandchild ) as $descendant ) {
			$stored = wc_get_order( $descendant->get_id() );
			self::assertSame( 'completed', $stored->get_status() );
			self::assertSame( array( 'Status set by Linked Orders\' autocompletion. Order status changed from Pending payment to Completed.' ), \array_values( \array_filter( \array_map( static fn ( \stdClass $note ): string => $note->content, wc_get_order_notes( array( 'order_id' => $descendant->get_id() ) ) ), static fn ( string $content ): bool => \str_starts_with( $content, 'Status set by Linked Orders\' autocompletion.' ) ) ) );
		}
	}

	// v1 walked the completed order's whole tree, the order first, so its filters see the order too.
	#[DataProvider( 'storages' )]
	public function test_the_completed_order_passes_the_filters_before_its_descendants( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		list( $root, $child ) = $this->create_tree();

		$seen   = array();
		$record = static function ( bool $should, int $order_id ) use ( &$seen ): bool {
			$seen[] = $order_id;
			return $should;
		};
		add_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $record, 10, 2 );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $record );
		}

		self::assertSame( array( $root->get_id(), $child->get_id() ), \array_slice( $seen, 0, 2 ) );
	}

	// Completing each descendant fires the completion hook again, so a pass covers each order once, while an order outside the pass that a callback completes still completes its own descendants.
	#[DataProvider( 'storages' )]
	public function test_each_order_of_a_tree_is_completed_once_and_with_one_note( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		list( $root, $child, $grandchild )              = $this->create_tree();
		list( $other, $other_child, $other_grandchild ) = $this->create_tree();

		$seen   = array();
		$record = static function ( bool $should, int $order_id ) use ( &$seen, $child, $other ): bool {
			$seen[] = $order_id;
			if ( $child->get_id() === $order_id ) {
				wc_get_order( $other->get_id() )->update_status( 'completed' );
			}

			return $should;
		};
		add_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $record, 10, 2 );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $record );
		}

		self::assertSame( array( $root->get_id(), $child->get_id(), $other->get_id(), $other_child->get_id(), $other_grandchild->get_id(), $grandchild->get_id() ), $seen );
		foreach ( array( $child, $grandchild, $other_child, $other_grandchild ) as $descendant ) {
			self::assertSame( 'completed', wc_get_order( $descendant->get_id() )->get_status() );
			self::assertCount( 1, \array_filter( wc_get_order_notes( array( 'order_id' => $descendant->get_id() ) ), static fn ( \stdClass $note ): bool => \str_starts_with( $note->content, 'Status set by Linked Orders\' autocompletion.' ) ) );
		}
	}

	// WooCommerce catches an exception thrown while a status changes, so the request goes on, and an order it completes again must still complete its descendants.
	public function test_an_order_completed_again_after_a_callback_threw_completes_its_descendants(): void {
		list( $root, $child ) = $this->create_tree();
		$throw                = static fn () => throw new \Exception( 'A callback failed.' );
		add_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $throw );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $throw );
		}

		self::assertSame( 'pending', wc_get_order( $child->get_id() )->get_status() );
		$root->update_status( 'processing' );
		$root->update_status( 'completed' );
		self::assertSame( 'completed', wc_get_order( $child->get_id() )->get_status() );
	}

	// The pass lists the tree before it completes the first order, and an error in it would end the request that takes the payment.
	#[DataProvider( 'storages' )]
	public function test_a_descendant_a_callback_deletes_during_the_pass_is_passed_over( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		list( $root, $child, $grandchild ) = $this->create_tree();
		$sibling                           = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $sibling->get_id() ) );
		$delete = static function ( int $order_id ) use ( $child, $grandchild ): void {
			if ( $child->get_id() === $order_id ) {
				wc_get_order( $grandchild->get_id() )->delete( true );
			}
		};
		add_action( 'woocommerce_order_status_completed', $delete );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_action( 'woocommerce_order_status_completed', $delete );
		}

		self::assertFalse( wc_get_order( $grandchild->get_id() ) );
		self::assertSame( 'completed', wc_get_order( $sibling->get_id() )->get_status() );
	}

	#[DataProvider( 'storages' )]
	public function test_completing_a_child_leaves_its_parent_alone( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		list( $root, $child, $grandchild ) = $this->create_tree();

		$child->update_status( 'completed' );

		self::assertSame( 'pending', wc_get_order( $root->get_id() )->get_status() );
		self::assertSame( 'completed', wc_get_order( $grandchild->get_id() )->get_status() );
	}

	#[DataProvider( 'storages' )]
	public function test_nothing_is_autocompleted_while_the_setting_is_off( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( 'tiparna_lowc_autocomplete_descendants', 'no' );
		list( $root, $child ) = $this->create_tree();

		$root->update_status( 'completed' );

		self::assertSame( 'pending', wc_get_order( $child->get_id() )->get_status() );
	}

	#[DataProvider( 'storages' )]
	public function test_a_filter_keeps_a_descendant_or_sets_another_status( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		list( $root, $child, $grandchild ) = $this->create_tree();

		$skip   = static fn ( bool $should, int $descendant_id ): bool => $should && $descendant_id !== $child->get_id();
		$status = static fn (): string => 'processing';
		add_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $skip, 10, 2 );
		add_filter( 'linked_orders_for_woocommerce/autocompletion/completed_status', $status );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $skip );
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/completed_status', $status );
		}

		self::assertSame( 'processing', wc_get_order( $root->get_id() )->get_status() );
		self::assertSame( array( 'Status set by Linked Orders\' autocompletion. Order status changed from Completed to Processing.' ), \array_values( \array_filter( \array_map( static fn ( \stdClass $note ): string => $note->content, wc_get_order_notes( array( 'order_id' => $root->get_id() ) ) ), static fn ( string $content ): bool => \str_starts_with( $content, 'Status set by Linked Orders\' autocompletion.' ) ) ) );
		self::assertSame( 'pending', wc_get_order( $child->get_id() )->get_status() );
		self::assertSame( 'processing', wc_get_order( $grandchild->get_id() )->get_status() );
	}

	public static function unknown_statuses(): array {
		return array(
			'unregistered' => array( 'no-such-status' ),
			'nothing'      => array( null ),
		);
	}

	#[DataProvider( 'unknown_statuses' )]
	public function test_a_status_the_store_does_not_know_leaves_the_tree_as_it_is( ?string $unknown ): void {
		list( $root, $child ) = $this->create_tree();
		$child->update_status( 'processing' );
		$status = static fn (): ?string => $unknown;
		add_filter( 'linked_orders_for_woocommerce/autocompletion/completed_status', $status );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/completed_status', $status );
		}

		self::assertSame( 'completed', wc_get_order( $root->get_id() )->get_status() );
		self::assertSame( 'processing', wc_get_order( $child->get_id() )->get_status() );
	}

	#[DataProvider( 'storages' )]
	public function test_the_status_filter_receives_an_order_as_the_filter_before_it_saved_it( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		list( $root, $child ) = $this->create_tree();

		$hold     = static function ( bool $should, int $order_id ) use ( $child ): bool {
			if ( $child->get_id() === $order_id ) {
				wc_get_order( $order_id )->update_status( 'on-hold' );
			}

			return $should;
		};
		$received = array();
		$record   = static function ( string $status, \WC_Order $order ) use ( &$received ): string {
			$received[ $order->get_id() ] = $order->get_status();
			return $status;
		};
		add_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $hold, 10, 2 );
		add_filter( 'linked_orders_for_woocommerce/autocompletion/completed_status', $record, 10, 2 );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $hold );
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/completed_status', $record );
		}

		self::assertSame( 'on-hold', $received[ $child->get_id() ] );
	}

	public function test_a_status_that_the_status_filter_sets_without_saving_the_order_is_stored(): void {
		list( $root, $child ) = $this->create_tree();
		$set                  = static function ( string $status, \WC_Order $order ): string {
			$order->set_status( $status );
			return $status;
		};
		add_filter( 'linked_orders_for_woocommerce/autocompletion/completed_status', $set, 10, 2 );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/completed_status', $set );
		}

		self::assertSame( 'completed', wc_get_order( $child->get_id() )->get_status() );
	}

	// Completing any of these would email its customer about an order that the shop gave up, that nobody placed yet or that nobody paid, and count its sales.
	#[DataProvider( 'storages' )]
	public function test_a_descendant_the_plugin_leaves_alone_is_noted_on_the_completed_order_and_its_own_child_is_completed( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$reasons = array(
			'trash'          => 'it is in the trash',
			'cancelled'      => 'it is cancelled',
			'refunded'       => 'it has been refunded',
			'auto-draft'     => 'it is a draft',
			'checkout-draft' => 'it is a draft',
			'pending'        => 'it has not been paid',
			'failed'         => 'it has not been paid',
			'on-hold'        => 'it has not been paid',
		) + ( $hpos ? array() : \array_fill_keys( array( 'draft', 'new' ), 'it is a draft' ) ); // WooCommerce sets only the statuses it lists, but WordPress gives a post any.
		foreach ( $reasons as $status => $reason ) {
			list( $root, $child, $grandchild ) = $this->create_tree();
			$child_id                          = $child->get_id(); // An order in the trash forgets its id.
			$child->set_total( '10' );
			$child->save();
			match ( $status ) {
				'trash' => $child->delete(),
				'draft', 'new' => wp_update_post(
					array(
						'ID'          => $child_id,
						'post_status' => $status,
					)
				),
				default => $child->update_status( $status ),
			};

			$root->update_status( 'completed' );

			self::assertSame( $status, wc_get_order( $child_id )->get_status() );
			self::assertSame( 'completed', wc_get_order( $grandchild->get_id() )->get_status() );
			self::assertSame( array( \sprintf( 'Linked order <a href="%s">#%d</a> was not completed, because %s.', esc_url( wc_get_order( $child_id )->get_edit_order_url() ), $child_id, $reason ) ), $this->get_left_alone_notes( $root ) );
		}
	}

	public function test_a_descendant_with_nothing_due_is_completed_without_a_note(): void {
		$register = static fn ( array $statuses ): array => $statuses + array( 'wc-packed' => 'Packed' );
		add_filter( 'wc_order_statuses', $register );

		try {
			$root     = $this->create_order();
			$children = array(
				$this->create_order( array( 'status' => 'failed' ) ),
				$this->create_order( array( 'status' => 'on-hold' ) ),
				$this->create_due_order( 'processing' ),
				$this->create_due_order( 'packed' ),
			);
			foreach ( $children as $child ) {
				self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
			}

			wc_get_order( $root->get_id() )->update_status( 'completed' );

			self::assertSame( array( 'completed', 'completed', 'completed', 'completed' ), \array_map( static fn ( \WC_Order $child ): string => wc_get_order( $child->get_id() )->get_status(), $children ) );
			self::assertSame( array(), $this->get_left_alone_notes( $root ) );
		} finally {
			remove_filter( 'wc_order_statuses', $register );
		}
	}

	// A shop whose customers pay at the counter completes the parent alone, and an order nobody placed or the shop gave up is no more paid there than elsewhere.
	public function test_the_unpaid_setting_completes_the_descendants_whose_money_is_due_and_no_others(): void {
		update_option( 'tiparna_lowc_autocomplete_unpaid', 'yes' );
		$root     = $this->create_order();
		$statuses = array( 'pending', 'failed', 'on-hold', 'checkout-draft', 'cancelled', 'refunded' );
		$children = \array_map( $this->create_due_order( ... ), $statuses );
		foreach ( $children as $child ) {
			self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		}

		wc_get_order( $root->get_id() )->update_status( 'completed' );

		self::assertSame( array( 'completed', 'completed', 'completed', 'checkout-draft', 'cancelled', 'refunded' ), \array_map( static fn ( \WC_Order $child ): string => wc_get_order( $child->get_id() )->get_status(), $children ) );
	}

	// The site's own filter needs no explanation from the plugin, and an order that was completed before has nothing left to do. A shop can number its orders itself, and show another status or total than the stored one.
	public function test_one_note_names_each_descendant_the_plugin_left_alone_and_no_other(): void {
		$root      = $this->create_order();
		$unpaid    = $this->create_due_order( 'pending' );
		$beneath   = $this->create_due_order( 'on-hold' );
		$cancelled = $this->create_due_order( 'cancelled' );
		$forced    = $this->create_due_order( 'cancelled' );
		$kept_back = $this->create_order();
		$completed = $this->create_due_order( 'completed' );
		foreach ( array( $unpaid, $cancelled, $forced, $kept_back, $completed ) as $child ) {
			self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		}

		self::assertTrue( tiparna_lowc_link_orders( $unpaid->get_id(), $beneath->get_id() ) );

		$decide = static fn ( bool $should, int $order_id ): bool => match ( $order_id ) {
			$forced->get_id() => true,
			$kept_back->get_id() => false,
			default => $should,
		};
		$number = static fn ( int|string $number, \WC_Order $order ): int|string => $beneath->get_id() === $order->get_id() ? 'A-7' : $number;
		$status = static fn ( string $status, \WC_Order $order ): string => match ( $order->get_id() ) {
			$cancelled->get_id() => 'processing',
			$completed->get_id() => 'on-hold',
			default => $status,
		};
		$fired  = did_action( 'woocommerce_order_status_completed' );
		$total  = static fn (): string => '0';
		add_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $decide, 10, 2 );
		add_filter( 'woocommerce_order_number', $number, 10, 2 );
		add_filter( 'woocommerce_order_get_status', $status, 10, 2 );
		add_filter( 'woocommerce_order_get_total', $total );

		try {
			wc_get_order( $root->get_id() )->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $decide );
			remove_filter( 'woocommerce_order_number', $number );
			remove_filter( 'woocommerce_order_get_status', $status );
			remove_filter( 'woocommerce_order_get_total', $total );
		}

		self::assertSame( 2, did_action( 'woocommerce_order_status_completed' ) - $fired );
		self::assertSame( array( 'completed', 'pending' ), array( wc_get_order( $forced->get_id() )->get_status(), wc_get_order( $kept_back->get_id() )->get_status() ) );
		self::assertSame(
			array(
				\implode(
					"\n",
					array(
						\sprintf( 'Linked order <a href="%s">#%d</a> was not completed, because it has not been paid.', esc_url( $unpaid->get_edit_order_url() ), $unpaid->get_id() ),
						\sprintf( 'Linked order <a href="%s">#A-7</a> was not completed, because it has not been paid.', esc_url( $beneath->get_edit_order_url() ) ),
						\sprintf( 'Linked order <a href="%s">#%d</a> was not completed, because it is cancelled.', esc_url( $cancelled->get_edit_order_url() ), $cancelled->get_id() ),
					)
				),
			),
			$this->get_left_alone_notes( $root )
		);
	}

	#[DataProvider( 'storages' )]
	public function test_a_filter_completes_a_descendant_that_would_keep_its_status( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		list( $root, $child, $grandchild ) = $this->create_tree();
		$child->update_status( 'cancelled' );
		$grandchild->set_total( '10' );
		$grandchild->save();

		$defaults = array();
		$complete = static function ( bool $should, int $order_id ) use ( &$defaults ): bool {
			$defaults[ $order_id ] = $should;
			return true;
		};
		add_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $complete, 10, 2 );

		try {
			$root->update_status( 'completed' );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', $complete );
		}

		self::assertSame(
			array(
				$root->get_id()       => true,
				$child->get_id()      => false,
				$grandchild->get_id() => false,
			),
			$defaults
		);
		self::assertSame( 'completed', wc_get_order( $child->get_id() )->get_status() );
		self::assertSame( 'completed', wc_get_order( $grandchild->get_id() )->get_status() );
	}

	protected function create_tree(): array {
		$root       = $this->create_order();
		$child      = $this->create_order();
		$grandchild = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $child->get_id(), $grandchild->get_id() ) );

		return array( wc_get_order( $root->get_id() ), wc_get_order( $child->get_id() ), wc_get_order( $grandchild->get_id() ) );
	}
	protected function create_due_order( string $status ): \WC_Order {
		$order = $this->create_order( array( 'status' => $status ) );
		$order->set_total( '10' );
		$order->save();

		return $order;
	}

	// WooCommerce emails a customer note to the customer, so only the private ones count.
	protected function get_left_alone_notes( \WC_Order $order ): array {
		$args = array(
			'order_id' => $order->get_id(),
			'type'     => 'internal',
		);
		return \array_values( \array_filter( \array_map( static fn ( \stdClass $note ): string => $note->content, wc_get_order_notes( $args ) ), static fn ( string $content ): bool => \str_contains( $content, 'was not completed' ) ) );
	}
}
