<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds quotes to WordPress's export and erasure of a person's data, through WooCommerce's own tools for orders, which find orders alone.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class PersonalData implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
		add_filter( 'woocommerce_privacy_export_order_personal_data', array( $this, 'export_conditions' ), 10, 2 );
		add_action( 'woocommerce_privacy_before_remove_order_personal_data', array( $this, 'remove_texts' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the export of quotes to WordPress's tools.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, array{exporter_friendly_name: string, callback: callable}> $exporters The exporters.
	 *
	 * @return  array<string, array{exporter_friendly_name: string, callback: callable}>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters[ Plugin::SLUG ] = array(
			'exporter_friendly_name' => __( 'Quotes', 'quote-requests-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the erasure of quotes to WordPress's tools.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, array{eraser_friendly_name: string, callback: callable}> $erasers The erasers.
	 *
	 * @return  array<string, array{eraser_friendly_name: string, callback: callable}>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers[ Plugin::SLUG ] = array(
			'eraser_friendly_name' => __( 'Quotes', 'quote-requests-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Returns a page of the data in the quotes of a person.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $email The person's email address.
	 * @param   int    $page  The page's number, from 1.
	 *
	 * @return  array{data: list<array<mixed>>, done: bool}
	 */
	public function export( string $email, int $page ): array {
		if ( '' === $email ) { // WooCommerce would take every guest's quote without an address for the person's.
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		add_filter( 'woocommerce_order_query_args', array( $this, 'select_quotes' ) );
		$export = \WC_Privacy_Exporters::order_data_exporter( $email, $page );
		$data   = array();
		foreach ( (array) $export['data'] as $item ) {
			$data[] = array(
				'group_id'          => 'tiparna_quotes',
				'group_label'       => __( 'Quotes', 'quote-requests-for-woocommerce' ),
				'group_description' => __( 'The quotes made for the person.', 'quote-requests-for-woocommerce' ),
			) + (array) $item;
		}

		return array(
			'data' => $data,
			'done' => true === $export['done'],
		);
	}

	/**
	 * Removes the person from their quotes where the shop removes them from their orders, all at once, since what a first page erased would no longer count towards the second.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $email The person's email address.
	 *
	 * @return  array<mixed> What WordPress expects of an eraser.
	 */
	public function erase( string $email ): array {
		if ( '' === $email ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		add_filter( 'woocommerce_order_query_args', array( $this, 'select_all_quotes' ) );
		return array( 'done' => true ) + \WC_Privacy_Erasers::order_data_eraser( $email, 1 );
	}

	/**
	 * Lets the next query for orders find quotes in any status and in the trash.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $args The query's arguments.
	 *
	 * @return  array<string, mixed>
	 */
	public function select_quotes( array $args ): array {
		remove_filter( 'woocommerce_order_query_args', array( $this, 'select_quotes' ) );
		return array(
			'type'   => OrderType::NAME,
			'status' => array( ...\array_keys( OrderType::get_statuses() ), 'trash' ),
		) + $args;
	}

	/**
	 * Lets the next query for orders find quotes in any status and in the trash, on one page.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $args The query's arguments.
	 *
	 * @return  array<string, mixed>
	 */
	public function select_all_quotes( array $args ): array {
		remove_filter( 'woocommerce_order_query_args', array( $this, 'select_all_quotes' ) );
		return array( 'limit' => -1 ) + $this->select_quotes( $args );
	}

	/**
	 * Adds a quote's conditions to what WooCommerce exports, since staff write them for the customer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<array{name: string, value: string}> $data  The exported data.
	 * @param   \WC_Order                                $order The order.
	 *
	 * @return  list<array{name: string, value: string}>
	 */
	public function export_conditions( array $data, \WC_Order $order ): array {
		if ( $order instanceof \Tiparna_QRWC_Quote && '' !== $order->get_conditions() ) {
			$data[] = array(
				'name'  => __( 'Conditions', 'quote-requests-for-woocommerce' ),
				'value' => $order->get_conditions(),
			);
		}

		return $data;
	}

	/**
	 * Empties a quote's conditions while WooCommerce removes the person from it, which then saves the quote, and deletes the notes that are in the trash with it, such as the reason a customer gave.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @return  void
	 */
	public function remove_texts( \WC_Order $order ): void {
		global $wpdb;

		if ( ! $order instanceof \Tiparna_QRWC_Quote ) {
			return;
		}

		$order->set_conditions( '' );
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM %i WHERE comment_post_ID = %d AND comment_type = 'order_note' AND comment_approved = 'post-trashed'", $wpdb->comments, $order->get_id() ) ?? '' ) as $note_id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce hides notes from WordPress's queries, and finds none in the trash itself.
			wc_delete_order_note( absint( $note_id ) );
		}
	}

	// endregion
}
