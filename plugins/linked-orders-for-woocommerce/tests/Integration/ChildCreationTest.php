<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\ChildCreation;
use Tiparna\LinkedOrders\Plugin;
use Tiparna\LinkedOrders\Scoped\Psr\Log\NullLogger as PsrNullLogger;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\AdminNotice\NoticeScope;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LinkedOrders\Tests\Support\CreatesUsersTrait;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;

#[CoversClass( ChildCreation::class )]
final class ChildCreationTest extends TestCase {
	use CreatesUsersTrait;
	use OrderStorageTrait;

	protected const string ACTION = 'admin_post_tiparna_lowc_create_linked_child';

	protected AdminNotices $notices;

	protected array $logged = array();

	#[Before]
	protected function prepare_request(): void {
		wp_set_current_user( 1 );
		$this->notices = new AdminNotices( new PluginIdentity( TIPARNA_LOWC_FILE, Plugin::SLUG, Plugin::PREFIX ), new PsrNullLogger() );
		add_filter( 'wp_redirect', array( $this, 'stop_at_redirect' ) );
		add_filter( 'wp_die_handler', array( $this, 'get_die_handler' ) );
		add_filter( 'woocommerce_logger_log_message', array( $this, 'record_message' ), 10, 3 );
	}

	#[After]
	protected function end_request(): void {
		foreach ( $this->notices->get_notices( NoticeScope::User, 1 ) as $notice ) {
			$this->notices->remove( $notice->id, NoticeScope::User, 1 );
		}

		remove_filter( 'wp_redirect', array( $this, 'stop_at_redirect' ) );
		remove_filter( 'wp_die_handler', array( $this, 'get_die_handler' ) );
		remove_filter( 'woocommerce_logger_log_message', array( $this, 'record_message' ) );
		unset( $_GET['parent_id'], $_REQUEST['parent_id'], $_REQUEST['_wpnonce'], $_SERVER['HTTP_REFERER'] );
		wp_set_current_user( 0 );
	}

	// The redirect ends the request with exit, which the test replaces with a throw.
	public function stop_at_redirect( string $location ): never {
		throw new \UnexpectedValueException( $location );
	}

	// A death throws no RuntimeException, so a request that redirected instead, through the redirect's exception, fails the row.
	public function get_die_handler(): callable {
		return static function ( mixed $message ): never {
			throw new class( \is_string( $message ) ? $message : 'wp_die' ) extends \LogicException {};
		};
	}

	// Keyed by message, since WooCommerce filters a message once for each of its log handlers. A message returned as null is not written.
	public function record_message( mixed $message, string $level, array $context ): mixed {
		if ( Plugin::SLUG !== ( $context['source'] ?? null ) ) {
			return $message;
		}

		$this->logged[ $message ] = $level;
		return null;
	}

	#[DataProvider( 'storages' )]
	public function test_a_created_child_opens_in_its_editor( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();

		$this->assert_request_creates_a_child( $parent );

		self::assertSame( array(), $this->notices->get_notices( NoticeScope::User, 1 ) );
		self::assertSame( array(), $this->logged );
	}

	// Other plugins link to the URL a node gives, so the URL alone carries the action, the parent and the nonce.
	#[DataProvider( 'storages' )]
	public function test_a_nodes_create_child_url_creates_a_child_of_its_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();

		$url = (string) tiparna_lowc_get_order_node( $parent->get_id() )?->get_create_child_url();
		\parse_str( (string) wp_parse_url( $url, \PHP_URL_QUERY ), $query );
		self::assertSame( admin_url( 'admin-post.php' ), \strtok( $url, '?' ) );
		self::assertSame( 'tiparna_lowc_create_linked_child', $query['action'] ?? null );
		self::assertSame( (string) $parent->get_id(), $query['parent_id'] ?? null );

		$_GET['parent_id']     = $query['parent_id'];
		$_REQUEST['parent_id'] = $query['parent_id'];
		$_REQUEST['_wpnonce']  = $query['_wpnonce'];
		try {
			do_action( self::ACTION );
			self::fail( 'The request did not redirect.' );
		} catch ( \UnexpectedValueException $redirect ) {
			$location = $redirect->getMessage();
		}

		$children = tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() ?? array();
		self::assertCount( 1, $children );
		$this->orders[] = $children[0]->get_order()->get_id();
		self::assertSame( $children[0]->get_order()->get_edit_order_url(), $location );
	}

	// A nonce that served every order would let whoever has one order's link ask about any other.
	public function test_a_request_without_the_orders_own_nonce_dies_without_a_child(): void {
		$parent = $this->create_order();
		$other  = $this->create_order();

		foreach ( array( 'invalid', self::get_nonce( $other->get_id() ) ) as $nonce ) {
			try {
				$this->request( (string) $parent->get_id(), $nonce );
				self::fail( 'The request did not die.' );
			} catch ( \LogicException ) {
				self::assertSame( array(), tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() );
			}
		}
	}

	public function test_a_missing_parent_returns_to_the_referring_screen_with_a_notice(): void {
		$_SERVER['HTTP_REFERER'] = admin_url( 'edit.php?post_type=shop_order' );

		$location = $this->request( (string) \PHP_INT_MAX );

		self::assertSame( admin_url( 'edit.php?post_type=shop_order' ), $location );
		self::assertSame( array( 'There is no order ' . \PHP_INT_MAX . ' to create a linked child for.' ), $this->get_messages() );
	}

	#[DataProvider( 'storages' )]
	public function test_a_user_who_may_not_create_a_child_returns_to_the_parent_with_a_notice( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$user   = $this->create_user( 'tiparna-lowc-child-creation-manager', 'shop_manager' );
		get_userdata( $user )->add_cap( Capabilities::CREATE_LINKED_CHILDREN, false );
		wp_set_current_user( $user );

		$location = $this->request( (string) $parent->get_id() );

		self::assertSame( $parent->get_edit_order_url(), $location );
		self::assertSame( array( 'Order #' . $parent->get_order_number() . ' cannot have a new linked child.' ), \array_map( static fn ( Notice $notice ): string => $notice->message, $this->notices->get_notices( NoticeScope::User, $user ) ) );
		self::assertSame( array(), tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() );
	}

	#[DataProvider( 'storages' )]
	public function test_an_order_the_user_may_not_edit_answers_like_one_that_does_not_exist( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$user   = $this->create_user( 'tiparna-lowc-child-creation-editor', 'editor' );
		wp_set_current_user( $user );

		$location = $this->request( (string) $parent->get_id() );

		self::assertSame( admin_url( 'index.php' ), $location );
		self::assertSame( array( "There is no order {$parent->get_id()} to create a linked child for." ), \array_map( static fn ( Notice $notice ): string => $notice->message, $this->notices->get_notices( NoticeScope::User, $user ) ) );
		self::assertSame( array(), tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() );
	}

	// A store can hand order editing to a role that may not manage the store.
	#[DataProvider( 'storages' )]
	public function test_a_user_who_may_edit_the_order_but_not_manage_the_store_gets_a_child_or_the_reason_for_none( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$user   = $this->create_holder( 'tiparna-lowc-child-creation', 'edit_shop_orders', 'edit_others_shop_orders' );
		wp_set_current_user( $user );

		$this->request( (string) $parent->get_id() );
		self::assertSame( array( 'Order #' . $parent->get_order_number() . ' cannot have a new linked child.' ), \array_map( static fn ( Notice $notice ): string => $notice->message, $this->notices->get_notices( NoticeScope::User, $user ) ) );

		wp_get_current_user()->add_cap( Capabilities::CREATE_LINKED_CHILDREN );
		$this->assert_request_creates_a_child( $parent );
	}

	#[DataProvider( 'storages' )]
	public function test_a_callback_lets_a_user_create_a_child_of_an_order_they_may_not_edit( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		wp_set_current_user( $this->create_user( 'tiparna-lowc-child-creation-customer', 'customer' ) );
		add_filter( 'linked_orders_for_woocommerce/node/can_create_child', '__return_true' );

		try {
			$this->assert_request_creates_a_child( $parent );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/node/can_create_child', '__return_true' );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_a_failed_creation_returns_to_the_parent_with_the_error( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent  = $this->create_order();
		$creator = static fn ( array $args ): array => array( 'create_function' => static fn (): \WP_Error => new \WP_Error( 'failed', 'The <b>store</b> is closed.' ) ) + $args;
		add_filter( 'linked_orders_for_woocommerce/linked_order/creation_args', $creator );

		try {
			$location = $this->request( (string) $parent->get_id() );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/linked_order/creation_args', $creator );
		}

		self::assertSame( $parent->get_edit_order_url(), $location );
		self::assertSame( array( 'Order #' . $parent->get_order_number() . ' could not get a linked child: The &lt;b&gt;store&lt;/b&gt; is closed.' ), $this->get_messages() );
		self::assertSame( array( "No linked child of order {$parent->get_id()} was created: The <b>store</b> is closed." => 'error' ), $this->logged );
	}

	#[DataProvider( 'storages' )]
	public function test_an_order_at_the_maximum_depth_returns_with_the_setting_that_limits_it( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$child  = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );

		$this->request( (string) $child->get_id() );

		self::assertSame( array( 'Order #' . $child->get_order_number() . ' is at the maximum linked orders depth, set under WooCommerce &gt; Settings &gt; Advanced &gt; Linked Orders.' ), $this->get_messages() );
	}

	#[DataProvider( 'storages' )]
	public function test_a_creator_that_returns_no_order_is_named_in_a_sentence( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent  = $this->create_order();
		$creator = static fn ( array $args ): array => array( 'create_function' => '__return_zero' ) + $args;
		add_filter( 'linked_orders_for_woocommerce/linked_order/creation_args', $creator );
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );

		try {
			$this->request( (string) $parent->get_id() );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/linked_order/creation_args', $creator );
			remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		}

		self::assertSame( array( 'Order #' . $parent->get_order_number() . ' could not get a linked child: The linked child&#039;s create_function returned no new order of a supported type.' ), $this->get_messages() );
		self::assertSame( array( "No linked child of order {$parent->get_id()} was created: The linked child's create_function returned no new order of a supported type." => 'error' ), $this->logged );
	}

	public function test_a_parent_id_that_is_not_a_whole_number_dies_without_a_child(): void {
		$parent = $this->create_order();

		foreach ( array( '-' . $parent->get_id(), $parent->get_id() . 'abc' ) as $parent_id ) {
			try {
				$this->request( $parent_id, self::get_nonce( $parent->get_id() ) );
				self::fail( 'The request did not die.' );
			} catch ( \LogicException ) {
				self::assertSame( array(), $this->get_messages() );
			}
		}

		$children = tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() ?? array();
		foreach ( $children as $child ) {
			$this->orders[] = $child->get_order()->get_id();
		}

		self::assertSame( array(), $children );
	}

	protected function assert_request_creates_a_child( \WC_Order $order ): void {
		$location = $this->request( (string) $order->get_id() );

		$children = tiparna_lowc_get_order_node( $order->get_id() )?->get_children() ?? array();
		self::assertCount( 1, $children );
		$this->orders[] = $children[0]->get_order()->get_id();
		self::assertSame( $children[0]->get_order()->get_edit_order_url(), $location );
	}

	protected function request( string $parent_id, ?string $nonce = null ): string {
		$_GET['parent_id']     = $parent_id;
		$_REQUEST['parent_id'] = $parent_id;
		$_REQUEST['_wpnonce']  = $nonce ?? self::get_nonce( (int) $parent_id );

		try {
			do_action( self::ACTION );
		} catch ( \UnexpectedValueException $redirect ) {
			return $redirect->getMessage();
		}

		self::fail( 'The request did not redirect.' );
	}

	protected static function get_nonce( int $parent_id ): string {
		\parse_str( (string) wp_parse_url( ChildCreation::get_url( $parent_id ), \PHP_URL_QUERY ), $query );
		return (string) $query['_wpnonce'];
	}

	protected function get_messages(): array {
		return \array_map( static fn ( Notice $notice ): string => $notice->message, $this->notices->get_notices( NoticeScope::User, 1 ) );
	}
}
