<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\EditScreen\Stores;

use Tiparna\LockedPaymentMethods\Grants;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectStoreInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Stores a grants form's grants field through the grants writer, so a form's save changes and announces the grants as the strategies' grant() and revoke() do, and every field another plugin adds through the host's own store.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class GrantsStore implements ObjectStoreInterface {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string               $strategy_id The id of the strategy whose grants the form edits.
	 * @param   ObjectStoreInterface $store       The host's store, which keeps every other field.
	 */
	public function __construct(
		protected string $strategy_id,
		protected ObjectStoreInterface $store
	) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_values( int $object_id, array $keys ): array {
		$others = \array_values( \array_diff( $keys, array( Grants::FIELD ) ) );
		$values = array() === $others ? array() : $this->store->get_values( $object_id, $others );

		return \in_array( Grants::FIELD, $keys, true ) ? array( Grants::FIELD => Grants::get( $this->strategy_id, $object_id ) ) + $values : $values;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function update_values( int $object_id, array $values ): true|\WP_Error {
		$others = \array_diff_key( $values, array( Grants::FIELD => true ) );

		// The host's store throws on a value it cannot store before it writes any, so it runs first and a refused save leaves the grants as they were.
		$stored  = array() === $others ? true : $this->store->update_values( $object_id, $others );
		$granted = \array_key_exists( Grants::FIELD, $values ) ? Grants::update( $this->strategy_id, $object_id, \is_array( $values[ Grants::FIELD ] ) ? $values[ Grants::FIELD ] : array() ) : true;

		return true === $stored ? $granted : $stored;
	}

	// endregion
}
