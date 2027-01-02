<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

// An administrator who reads wp-admin in another language than the site's. The plugin's texts name the language they are read in.
trait WorksInGermanTrait {
	use LoadsAdminScreensTrait;

	protected function work_in_german( \Closure $work ): void {
		$locale = get_user_meta( 1, 'locale', true );
		$name   = static fn ( string $translation, string $text ): string => "$text in " . determine_locale();
		update_user_meta( 1, 'locale', 'de_DE' );
		wp_set_current_user( 1 );
		$GLOBALS['current_screen'] = \WP_Screen::get( 'dashboard' ); // Only is_admin() has to be true, so no screen hooks run.
		add_filter( 'gettext_quote-requests-for-woocommerce', $name, 10, 2 );

		try {
			self::assertSame( 'de_DE', determine_locale() );
			$work();
			self::assertSame( 'de_DE', determine_locale() );
		} finally {
			remove_filter( 'gettext_quote-requests-for-woocommerce', $name );
			unset( $GLOBALS['current_screen'] );
			wp_set_current_user( 0 );
			update_user_meta( 1, 'locale', $locale );
		}
	}
}
