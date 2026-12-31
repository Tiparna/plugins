<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Templates;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( Templates::class )]
final class TemplatesTest extends TestCase {
	use CreatesOffersTrait;
	use RecordsMessagesTrait;
	use VisitsQuotesTrait;

	protected string $theme = '';

	#[Before]
	protected function use_a_theme_of_its_own(): void {
		$this->theme = get_temp_dir() . 'tiparna-qrwc-theme';
		wp_mkdir_p( "$this->theme/woocommerce/quote-requests" );
		add_filter( 'stylesheet_directory', array( $this, 'get_theme' ) );
		wp_cache_flush(); // WooCommerce remembers where it found a template.
	}

	#[After]
	protected function remove_the_theme(): void {
		remove_filter( 'stylesheet_directory', array( $this, 'get_theme' ) );
		foreach ( \glob( "$this->theme/woocommerce/quote-requests/*.php" ) ?: array() as $file ) { // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- glob() answers false on an error.
			\unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- The row's own file.
		}
		wp_cache_flush();
	}

	public function get_theme(): string {
		return $this->theme;
	}

	public function test_a_themes_copy_takes_the_place_of_the_plugins_template(): void {
		$this->copy( 'quote.php', '<?php echo esc_html( "Offer {$quote->get_id()} for you" );' );
		$quote = $this->create_offer();

		self::assertSame( "Offer {$quote->get_id()} for you", self::text( $this->visit_with_key( $quote )->body ) );
		self::assertSame( array(), $this->logged );
	}

	// A copy made for another version can call what is not there any more.
	public function test_a_copy_that_fails_gives_way_to_the_plugins_template_and_the_error_is_logged(): void {
		$this->copy( 'quote.php', '<p>Half of it</p><?php ob_start(); $quote->get_what_is_gone();' );
		$quote  = $this->create_offer();
		$levels = \ob_get_level();

		$text = self::text( $this->visit_with_key( $quote )->body );

		self::assertSame( $levels, \ob_get_level() );
		self::assertStringContainsString( 'Engine', $text );
		self::assertStringNotContainsString( 'Half of it', $text );
		self::assertSame( array( 'error' ), \array_values( $this->logged ) );
		self::assertStringContainsString( 'quote-requests/quote.php', \array_key_first( $this->logged ) );
	}

	// v1's copies lie under other names, since what they call is gone.
	public function test_a_copy_of_v1s_template_is_not_loaded(): void {
		$this->copy( 'myaccount/view-quote.php', 'From v1' );
		$this->copy( 'quote/tracking.php', 'From v1' );

		$text = self::text( $this->visit_with_key( $this->create_offer() )->body );
		self::assertStringContainsString( 'Engine', $text );
		self::assertStringNotContainsString( 'From v1', $text );
	}

	protected function copy( string $name, string $code ): void {
		wp_mkdir_p( \dirname( "$this->theme/woocommerce/quote-requests/$name" ) );
		\file_put_contents( "$this->theme/woocommerce/quote-requests/$name", $code ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The row's own file.
	}
}
