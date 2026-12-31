<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\EditScreen\Stores;

use Tiparna\LockedPaymentMethods\Grants;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectStoreInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Stores a grants form's grants field through the grants writer, so a form's save changes and announces the grants as the strategies' grant() and revoke() do, and every field another plugin adds through the host's own store.
 *
 * @since   2.0.0
 * @version 2.0.3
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
	 * @version 2.0.3
	 */
	#[\Override]
	public function get_values( int $object_id, array $keys ): array {
		return array( Grants::FIELD => Grants::get( $this->strategy_id, $object_id ) ) + $this->store->get_values( $object_id, $keys );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 */
	#[\Override]
	public function update_values( int $object_id, array $values ): true|\WP_Error {
		$others  = \array_diff_key( $values, array( Grants::FIELD => true ) );
		$stored  = array() === $others ? true : $this->store->update_values( $object_id, $others );
		$granted = isset( $values[ Grants::FIELD ] ) ? Grants::update( $this->strategy_id, $object_id, (array) $values[ Grants::FIELD ] ) : true;

		return true === $stored ? $granted : $stored;
	}

	// endregion
}
