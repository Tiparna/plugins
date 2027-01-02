<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\Lock;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\LockClaim;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;

\defined( 'ABSPATH' ) || exit;

/**
 * Lets what one customer does with their request happen one after the other, so that a double press sends it once and two products added at the same moment both stay.
 *
 * WooCommerce reads the session at the start of a request and stores it at the end, so the lock spans both. A visitor without a session has none to share yet.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class RequestLock implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The seconds after which a lock that was never given back, such as by a request that crashed, is free again.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     int
	 */
	protected const int TTL = 30;

	/**
	 * The seconds a request waits at most for the one before it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     int
	 */
	protected const int MAX_WAIT = 10;

	/**
	 * The token that names this request as the lock's holder.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected string $owner = '';

	/**
	 * The lock this request holds.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     Lock|null
	 */
	protected ?Lock $lock = null;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PluginIdentity $identity The plugin's identity, whose prefix starts the lock's name.
	 */
	public function __construct( protected PluginIdentity $identity ) {}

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
		add_action( 'init', array( $this, 'acquire' ), -1 ); // WooCommerce loads the session at 0.
		add_action( 'shutdown', array( $this, 'release' ), 21 ); // WooCommerce stores it at 20.
	}

	// endregion

	// region HOOKS

	/**
	 * Waits until no other request of the customer works on their products, and takes the lock.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function acquire(): void {
		if ( ! isset( $_POST[ RequestButton::BUTTON ] ) && ! isset( $_POST[ RequestForm::BUTTON ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- It only decides whether to wait.
			return;
		}

		$customer = is_user_logged_in() ? (string) get_current_user_id() : ( new \WC_Session_Handler() )->get_session_cookie()[0] ?? null;
		if ( ! \is_string( $customer ) ) {
			return;
		}

		$lock        = new Lock( $this->identity, 'request_lock_' . \md5( $customer ), self::TTL );
		$this->owner = wp_generate_uuid4();
		$deadline    = \time() + self::MAX_WAIT;
		while ( LockClaim::Busy === $lock->acquire( $this->owner ) ) {
			if ( \time() >= $deadline ) {
				wp_die(
					esc_html__( 'We are still working on what you sent before. Please wait a moment and try again.', 'quote-requests-for-woocommerce' ),
					'',
					array(
						'response'  => 409,
						'back_link' => true,
					)
				);
			}

			\usleep( 200_000 );
		}

		$this->lock = $lock;
	}

	/**
	 * Gives the lock back.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function release(): void {
		$this->lock?->release( $this->owner );
		$this->lock = null;
	}

	// endregion
}
