<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Customer;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Customer\Templates;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( Templates::class )]
final class TemplatesTest extends TestCase {
	use CreatesOffersTrait;
	use VisitsQuotesTrait;

	protected string $theme = '';

	#[Before]
	protected function use_a_theme_of_its_own(): void {
		$this->theme = get_temp_dir() . 'tiparna-qrwc-theme-' . wp_generate_uuid4(); // Tests also run in parallel processes.
		add_filter( 'stylesheet_directory', array( $this, 'get_theme' ) );
		$this->forget_templates();
	}

	#[After]
	protected function remove_the_theme(): void {
		remove_filter( 'stylesheet_directory', array( $this, 'get_theme' ) );
		$this->forget_templates();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		$GLOBALS['wp_filesystem']->delete( $this->theme, true );
	}

	// WordPress keeps the theme's directory and WooCommerce the place of each template.
	protected function forget_templates(): void {
		wp_set_template_globals();
		wp_cache_flush();
	}

	public function get_theme(): string {
		return $this->theme;
	}

	public function test_a_themes_copy_takes_the_place_of_the_plugins_template(): void {
		$this->copy( 'quote.php', '<?php echo esc_html( "Offer {$quote->get_id()} for you" );' );
		$quote = $this->create_offer();

		self::assertSame( "Offer {$quote->get_id()} for you", self::text( $this->visit_with_key( $quote )->body ) );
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
