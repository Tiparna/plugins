<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

use Tiparna\QuoteRequests\Requests\RequestPage;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Registers the blocks of the customers' pages and does for the page of a quote and the page of a request what both need.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Blocks implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The names of the blocks that hold a page's others.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<string>
	 */
	protected const array PAGES = array( QuotePage::BLOCK, RequestPage::BLOCK );

	/**
	 * What a parsed block without attributes and content holds beside its name.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{attrs: array<string, mixed>, innerBlocks: array<never>, innerHTML: string, innerContent: array<never>}
	 */
	public const array EMPTY_BLOCK = array(
		'attrs'        => array(),
		'innerBlocks'  => array(),
		'innerHTML'    => '',
		'innerContent' => array(),
	);

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_filter( 'render_block_data', array( $this, 'add_default_blocks' ) );
		add_filter( 'render_block', array( $this, 'escape_block' ), 10, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Registers the plugin's blocks from the build manifest, which holds all their metadata in one file.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function register_blocks(): void {
		wp_register_block_types_from_metadata_collection( plugin_dir_path( TIPARNA_QRWC_FILE ) . 'blocks/build', plugin_dir_path( TIPARNA_QRWC_FILE ) . 'blocks/build/blocks-manifest.php' );
	}

	/**
	 * Gives a quote or a request without blocks of its own the ones the editor starts it with.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $block The parsed block about to render.
	 *
	 * @return  array<string, mixed>
	 */
	public function add_default_blocks( array $block ): array {
		if ( \in_array( $block['blockName'], self::PAGES, true ) && array() === $block['innerBlocks'] ) {
			$names                 = \array_column( \WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] )->example['innerBlocks'] ?? array(), 'name' ); // @phpstan-ignore argument.type (The block's own metadata lists its blocks.)
			$block['innerBlocks']  = \array_map( static fn ( mixed $name ): array => array( 'blockName' => $name ) + self::EMPTY_BLOCK, $names );
			$block['innerContent'] = \array_fill( 0, \count( $names ), null );
		}

		return $block;
	}

	/**
	 * Escapes the shortcodes in what one of the plugin's blocks printed, but for the two that hold what a shop puts inside.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string                        $content The printed block.
	 * @param   array{blockName: string|null} $block   The parsed block.
	 *
	 * @return  string
	 */
	public function escape_block( string $content, array $block ): string {
		$name = $block['blockName'] ?? '';
		return \str_starts_with( $name, 'tiparna-quote-requests/' ) && ! \in_array( $name, self::PAGES, true ) ? self::escape_shortcodes( $content ) : $content;
	}

	// endregion

	// region METHODS

	/**
	 * Returns HTML in which no registered shortcode runs.
	 *
	 * WordPress runs the shortcodes of a page once its blocks have printed, also in what a customer or a visitor sent. What follows a name does not matter, because WordPress changes dashes and digits in between. Other brackets stay, because browsers read no entities in the scripts that other plugins add to WooCommerce's forms.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  array<string, callable> $shortcode_tags The registered shortcodes, by name.
	 *
	 * @param   string $html The HTML.
	 *
	 * @return  string
	 */
	public static function escape_shortcodes( string $html ): string {
		global $shortcode_tags;

		$names = \implode( '|', \array_map( static fn ( int|string $name ): string => \preg_quote( (string) $name, '~' ), \array_keys( $shortcode_tags ) ) );
		return (string) \preg_replace( "~\\[(?=/?(?:$names))~", '&#091;', $html );
	}

	// endregion
}
