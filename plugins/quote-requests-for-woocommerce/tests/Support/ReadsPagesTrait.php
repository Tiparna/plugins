<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

trait ReadsPagesTrait {
	protected static function parse( string $html ): \Dom\HTMLDocument {
		return \Dom\HTMLDocument::createFromString( "<!DOCTYPE html><html><body>$html</body></html>", \LIBXML_NOERROR );
	}

	protected static function text( ?\Dom\Node $node ): string {
		return \trim( (string) \preg_replace( '/\s+/u', ' ', (string) $node?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}
}
