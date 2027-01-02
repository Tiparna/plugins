<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use Tiparna\QuoteRequests\Customer\CustomerAnswers;

// A visitor's request to the pages of quotes. A form goes back with the fields the page printed, as a browser sends it.
trait VisitsQuotesTrait {
	use ReadsPagesTrait;

	protected function visit( array $query = array(), int $user_id = 0, string $content = '<!-- wp:tiparna-quote-requests/quote /-->' ): \Dom\HTMLDocument {
		wp_set_current_user( $user_id );
		$_SERVER['REQUEST_METHOD'] = array() === $_POST ? 'GET' : 'POST'; // phpcs:ignore WordPress.Security.NonceVerification -- The row's own request.

		$_GET     = wp_slash( \array_map( 'strval', $query ) );
		$_REQUEST = $_POST + $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- The row's own request.

		return self::parse( do_shortcode( wptexturize( do_blocks( $content ) ) ) ); // In the order of a page.
	}

	protected function visit_with_key( \WC_Order $order, int $user_id = 0, string ...$content ): \Dom\HTMLDocument {
		return $this->visit(
			array(
				'quote_id'  => $order->get_id(),
				'quote_key' => $order->get_order_key(),
			),
			$user_id,
			...$content
		);
	}

	protected function look_up( string $number, string $email, int $user_id = 0 ): \Dom\HTMLDocument {
		$_POST = wp_slash(
			array(
				'quote_id'    => $number,
				'quote_email' => $email,
			) + $this->get_fields( $this->visit( array(), $user_id )->querySelector( 'form' ) )
		);

		try {
			return $this->visit( array(), $user_id );
		} finally {
			$_POST = array();
		}
	}

	protected function get_fields( ?\Dom\Element $form ): array {
		self::assertNotNull( $form );
		$fields = array();
		foreach ( $form->querySelectorAll( 'input:not([type="checkbox"]:not([checked])), textarea' ) as $field ) { // A browser leaves out a box that is not ticked.
			$fields[ (string) $field->getAttribute( 'name' ) ] = (string) ( $field->hasAttribute( 'value' ) ? $field->getAttribute( 'value' ) : $field->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		}

		foreach ( $form->querySelectorAll( 'select' ) as $field ) {
			$fields[ (string) $field->getAttribute( 'name' ) ] = (string) ( $field->querySelector( 'option[selected]' ) ?? $field->querySelector( 'option' ) )?->getAttribute( 'value' );
		}

		return $fields;
	}

	// The page's form for an answer with its button, whose value names the answer.
	protected function get_answer( \Dom\HTMLDocument $page, string $answer ): array {
		$button = $page->querySelector( "button[value='$answer']" );
		self::assertNotNull( $button, "The page offers no $answer." );
		self::assertSame( 'post', $button->closest( 'form' )?->getAttribute( 'method' ) );

		return array( (string) $button->getAttribute( 'name' ) => $answer ) + $this->get_fields( $button->closest( 'form' ) );
	}

	// Returns the address an answer leads to, or null where the visitor stays on the page.
	protected function send( array $fields, int $user_id = 0, string $method = 'POST', string $component = CustomerAnswers::class ): ?string {
		wp_set_current_user( $user_id );
		wc_clear_notices();
		$_SERVER['REQUEST_METHOD'] = $method;

		$_GET     = 'GET' === $method ? wp_slash( $fields ) : array();
		$_POST    = 'POST' === $method ? wp_slash( $fields ) : array();
		$_REQUEST = $_GET + $_POST; // phpcs:ignore WordPress.Security.NonceVerification -- The row's own request.
		$leave    = static fn ( string $location ) => throw new \UnexpectedValueException( $location );
		add_filter( 'wp_redirect', $leave );

		try {
			$this->run_hooked( 'template_redirect', $component );
			return null;
		} catch ( \UnexpectedValueException $left ) {
			return $left->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $leave );
			$_GET     = array();
			$_POST    = array();
			$_REQUEST = array();
		}
	}

	// Firing a hook of the page load again would run what WordPress and WooCommerce hook to it too.
	protected function run_hooked( string $hook, string $component, mixed ...$args ): void {
		$ran = 0;
		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( \is_array( $callback['function'] ) && $callback['function'][0] instanceof $component ) {
					++$ran;
					$GLOBALS['wp_current_filter'][] = $hook; // So the callback can ask which hook runs.
					try {
						$callback['function']( ...$args );
					} finally {
						\array_pop( $GLOBALS['wp_current_filter'] );
					}
				}
			}
		}

		self::assertSame( 1, $ran, "$component is not hooked to $hook." );
	}

	protected function get_errors(): array {
		return \array_map( 'wp_strip_all_tags', \array_column( wc_get_notices( 'error' ), 'notice' ) );
	}

	#[After]
	protected function leave(): void {
		unset( $_SERVER['REQUEST_METHOD'] );
		wp_set_current_user( 0 );
		wc_clear_notices();
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}
}
