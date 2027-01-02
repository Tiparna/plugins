<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds what a customer has put on their request and the form they send it with, for the blocks that print them.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-type Row array{key: string, class: string, image: string, name: string, title: string, price: string, quantity: string, subtotal: string, has_price: bool, is_part: bool}
 */
final readonly class RequestView {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<Row>                                      $rows   The requested products, each with its key in the request, its name and details as plain text in title, the HTML of the other columns, and whether customers see its price rather than a text or nothing.
	 * @param   list<array{label: string, value: string}>|null $totals The amounts below the products, with the HTML of each, or null where customers see no total.
	 * @param   string                                         $hash   The fingerprint of the products as they show here.
	 * @param   array<string, array<string, mixed>>            $fields The form's fields by name, as woocommerce_form_field() takes them, each with its value as default.
	 */
	public function __construct(
		public array $rows,
		public ?array $totals,
		public string $hash,
		public array $fields
	) {}

	// endregion
}
