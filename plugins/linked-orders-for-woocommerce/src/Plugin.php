<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\DI\Container;
use Tiparna\LinkedOrders\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Capability\CapabilityGrants;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\Scheduler;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\SchedulerInterface;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginBoot;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginKernel;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\WooCommerce\WooCommerceRequirement;

\defined( 'ABSPATH' ) || exit;

/**
 * Composes the plugin inside the framework's boot boundary.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Plugin {
	// region FIELDS AND CONSTANTS

	/**
	 * The plugin's slug, which is also its text domain, its log source and, in snake case, the root of its hook names.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SLUG = 'linked-orders-for-woocommerce';

	/**
	 * The prefix of the names the plugin stores its data under, and its Action Scheduler group.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string PREFIX = 'tiparna_lowc';

	/**
	 * The top-level components, in hook-registration order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<class-string>
	 */
	public const array COMPONENTS = array(
		Scheduler::class,
		AdminNotices::class,
		CapabilityGrants::class,
		Settings::class,
		ChildCreation::class,
		MetaBox::class,
		ListTable::class,
		Autocompletion::class,
		OrderDeletion::class,
		Integrations\SequentialOrderNumbersPro::class,
	);

	/**
	 * The plugin's stored data by kind, which uninstall and deactivation read beside the names the framework adds itself.
	 *
	 * It also covers what v1 stored under its own names.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{option_prefixes: list<non-empty-string>, options: list<non-empty-string>, meta_prefixes: array<string, list<non-empty-string>>, user_meta_global: list<non-empty-string>, capabilities: list<non-empty-string>}
	 */
	public const array FOOTPRINT = array(
		'option_prefixes'  => array( self::PREFIX . '_', '_transient_' . self::PREFIX . '_', '_transient_timeout_' . self::PREFIX . '_', 'dws-lowc_' ),
		'options'          => array( 'linked_orders_for_woocommerce_version', 'linked_orders_for_woocommerce_original_version', '_linked_orders_for_woocommerce_admin_notices' ),
		'meta_prefixes'    => array( 'order' => array( '_' . self::PREFIX . '_', '_dws_lo_' ) ),
		'user_meta_global' => array( '_linked_orders_for_woocommerce_admin_notices' ),
		'capabilities'     => array( Capabilities::CREATE_LINKED_CHILDREN, Capabilities::SEE_ORDER_LINKS, Capabilities::SEE_METABOX, Capabilities::SEE_COLUMN, ...Capabilities::V1_NAMES ),
	);

	/**
	 * The boot boundary, whose status tells whether the plugin booted.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     PluginBoot
	 */
	public readonly PluginBoot $boundary;

	/**
	 * The scheduler, which registers its WP-Cron schedules even while the plugin is blocked.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     Scheduler
	 */
	public readonly Scheduler $scheduler;

	/**
	 * The migration runner, once the composition built it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     MigrationRunner|null
	 */
	protected(set) ?MigrationRunner $migrations = null;

	/**
	 * The kernel, once the composition built it, which names the components that were gated off.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     PluginKernel|null
	 */
	protected(set) ?PluginKernel $kernel = null;

	/**
	 * The logger every part of the plugin writes to.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     PsrLoggerInterface
	 */
	protected readonly PsrLoggerInterface $logger;

	/**
	 * The plugin's identity, which every framework class the root builds takes.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     PluginIdentity
	 */
	protected readonly PluginIdentity $identity;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->identity  = new PluginIdentity( TIPARNA_LOWC_FILE, self::SLUG, self::PREFIX );
		$debug           = \array_find( array( 'TIPARNA_LOWC_DEBUG', 'DWS_LOWC_DEBUG' ), static fn ( string $name ): bool => \defined( $name ) ); // A site's configuration can still define v1's constant.
		$this->logger    = new WooCommerceLogger( $this->identity, ! \is_null( $debug ) && \filter_var( \constant( $debug ), \FILTER_VALIDATE_BOOL ) ? 'debug' : null );
		$this->scheduler = new Scheduler( $this->identity, $this->logger );
		$this->boundary  = new PluginBoot( $this->identity, $this->logger );
	}

	// endregion

	// region METHODS

	/**
	 * Runs the composition inside the framework's boot boundary, whose outcome fires v1's boot actions.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function boot(): void {
		add_action(
			'linked_orders_for_woocommerce/boot/succeeded',
			static function (): void {
				/**
				 * Fires once the plugin has booted.
				 *
				 * @since       1.0.0
				 * @version     2.0.0
				 * @deprecated  2.0.0 Use linked_orders_for_woocommerce/boot/succeeded.
				 */
				do_action_deprecated( 'dws_lowc_initialized', array(), '2.0.0', 'linked_orders_for_woocommerce/boot/succeeded' );
			},
			\PHP_INT_MIN
		);
		add_action(
			'linked_orders_for_woocommerce/boot/failed',
			static function ( \Throwable $error ): void {
				/**
				 * Fires when the plugin's boot failed.
				 *
				 * @since       1.0.0
				 * @version     2.0.0
				 * @deprecated  2.0.0 Use linked_orders_for_woocommerce/boot/failed.
				 *
				 * @param       \Throwable $error The failure, where v1 passed its own exception.
				 */
				do_action_deprecated( 'dws_lowc_initialization_failure', array( $error ), '2.0.0', 'linked_orders_for_woocommerce/boot/failed' );
			},
			\PHP_INT_MIN
		);

		$this->boundary->run( $this->compose( ... ) );
	}

	/**
	 * Unschedules the footprint's jobs on the current site, logging each one that could not be unscheduled.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function deactivate(): void {
		$this->scheduler->unschedule_footprint( self::FOOTPRINT );
	}

	// endregion

	// region HELPERS

	/**
	 * Builds the plugin and boots its components, returning false when WooCommerce is missing or too old.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	protected function compose(): bool {
		$this->scheduler->register_hooks(); // Before the WooCommerce check, so the plugin's recurring WP-Cron events keep their schedules while it is blocked.
		if ( ! WooCommerceRequirement::check( $this->identity ) ) {
			return false;
		}

		$this->migrations = new MigrationRunner( $this->identity, Migrations::get_steps(), $this->logger, $this->scheduler );
		$this->migrations->register_hooks();

		$this->kernel = new PluginKernel( new Container( $this->get_definitions() ) );

		// The grants give a role each capability it does not hold, which would undo a denial still stored under v1's name and a removal, so where v1 ran they wait until the first migration step has carried its capabilities and grants over.
		$renamed = false !== get_option( self::PREFIX . '_revision' ) || false === get_option( 'linked_orders_for_woocommerce_version' );
		$this->kernel->boot( $renamed ? self::COMPONENTS : \array_values( \array_diff( self::COMPONENTS, array( CapabilityGrants::class ) ) ) );

		return true;
	}

	/**
	 * Returns the objects the container hands out instead of building, keyed by the type a component asks for.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<class-string, object>
	 */
	protected function get_definitions(): array {
		return array(
			PluginIdentity::class     => $this->identity,
			PsrLoggerInterface::class => $this->logger,
			Scheduler::class          => $this->scheduler,
			SchedulerInterface::class => $this->scheduler,
			CapabilityGrants::class   => new CapabilityGrants( $this->identity, Capabilities::GRANTS, $this->logger ),
		);
	}

	// endregion
}
