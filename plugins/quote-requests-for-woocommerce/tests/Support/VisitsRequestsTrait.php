<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Tiparna\QuoteRequests\Requests\RequestForm;
use Tiparna\QuoteRequests\Requests\RequestList;

// A shop that takes requests from everyone for everything, and a visitor on its page for them.
trait VisitsRequestsTrait {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use StartsSessionTrait;
	use VisitsQuotesTrait;

	protected int $page_id = 0;

	protected array $pages = array();

	#[Before]
	protected function open_page(): void {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		$this->forget_the_limits();
		$this->page_id = $this->create_page();
		update_option( 'tiparna_qrwc_request_page', $this->page_id );
		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		$this->go_to( $this->page_id );
	}

	#[After]
	protected function close_page(): void {
		foreach ( $this->pages as $page ) {
			wp_delete_post( $page, true );
		}

		$this->pages = array();
		$this->forget_the_limits();
		$this->go_to( 0 );
	}

	protected function create_page(): int {
		$page = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Your quote request',
				'post_content' => '<!-- wp:tiparna-quote-requests/request /-->',
				'post_status'  => 'publish',
			)
		);
		self::assertIsInt( $page );
		$this->pages[] = $page;

		return $page;
	}

	protected function forget_the_limits(): void {
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}wc_rate_limits WHERE rate_limit_key LIKE 'tiparna\\_qrwc\\_%'" );
		wp_cache_flush();
	}

	protected function go_to( int $page_id ): void {
		$GLOBALS['wp_query'] = 0 === $page_id ? new \WP_Query() : new \WP_Query( array( 'page_id' => $page_id ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The page a visitor opens.
	}

	protected function add( \WC_Product $product, int $quantity = 1, array $data = array() ): string {
		$list = new RequestList();
		try {
			$key = $list->open()->add_to_cart( $product->get_id(), $quantity, 0, array(), $data );
		} finally {
			$list->close();
		}

		self::assertIsString( $key );
		return $key;
	}

	// The requested quantities by key, as the next page finds them.
	protected static function get_requested(): array {
		return \array_column( (array) WC()->session->get( RequestList::SESSION_KEY, array() ), 'quantity', 'key' );
	}

	protected function open_request( int $user_id = 0 ): \Dom\HTMLDocument {
		return $this->visit( array(), $user_id, '<!-- wp:tiparna-quote-requests/request /-->' );
	}

	// The form of the page as the visitor sends it with one of its buttons, filled in as far as a request needs.
	protected function get_form( string $button, int $user_id = 0 ): array {
		return array(
			'billing_first_name' => 'Grace',
			'billing_last_name'  => 'Hopper',
			'billing_email'      => 'grace@example.com',
		) + $this->get_answer( $this->open_request( $user_id ), $button );
	}

	protected function send_form( array $fields, int $user_id = 0, string $method = 'POST' ): ?string {
		\parse_str( \http_build_query( $fields ), $sent ); // PHP turns the brackets in a field's name into a list.
		return $this->send( $sent, $user_id, $method, RequestForm::class );
	}

	// The quotes the row's own requests became.
	protected function get_quotes(): array {
		return \array_values( \array_filter( \array_map( 'tiparna_qrwc_get_quote', \array_unique( $this->orders ) ) ) );
	}
}
