<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods;

use Tiparna\LockedPaymentMethods\Scoped\DI\Container;
use Tiparna\LockedPaymentMethods\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Capability\CapabilityGrants;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginBoot;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginKernel;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Scheduling\Scheduler;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Scheduling\SchedulerInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\WooCommerce\WooCommerceRequirement;
use Tiparna\LockedPaymentMethods\UnlockStrategies\GroupsStrategy;
use Tiparna\LockedPaymentMethods\UnlockStrategies\OrderStrategy;
use Tiparna\LockedPaymentMethods\UnlockStrategies\UserProfileStrategy;
use Tiparna\LockedPaymentMethods\UnlockStrategies\UserRoleStrategy;
use Tiparna\LockedPaymentMethods\UnlockStrategies\WooCommerceMembershipsStrategy;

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
	public const string SLUG = 'locked-payment-methods-for-woocommerce';

	/**
	 * The prefix of the names the plugin stores its data under, and its Action Scheduler group.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string PREFIX = 'tiparna_lpmwc';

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
		UnlockStrategies::class,
		UserRoleStrategy::class,
		UserProfileStrategy::class,
		OrderStrategy::class,
		GroupsStrategy::class,
		WooCommerceMembershipsStrategy::class,
	);

	/**
	 * The plugin's stored data by kind, which uninstall and deactivation read.
	 *
	 * It also covers the grants on Groups groups and WooCommerce Memberships plans, and what v1 stored under its own names.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{option_prefixes: list<non-empty-string>, options: list<non-empty-string>, meta: array<string, list<non-empty-string>>, meta_prefixes: array<string, list<non-empty-string>>, user_meta_site_prefixes: list<non-empty-string>, user_meta_global_prefixes: list<non-empty-string>, user_meta_global: list<non-empty-string>, network_options: list<non-empty-string>, capabilities: list<non-empty-string>, cron_hooks: list<non-empty-string>, as_groups: list<non-empty-string>}
	 */
	public const array FOOTPRINT = array(
		'option_prefixes'           => array( self::PREFIX . '_', '_transient_' . self::PREFIX . '_', '_transient_timeout_' . self::PREFIX . '_', 'dws-wc-lpm_' ),
		'options'                   => array( 'locked_payment_methods_for_woocommerce_version', 'locked_payment_methods_for_woocommerce_original_version', '_locked_payment_methods_for_woocommerce_admin_notices' ),
		'meta'                      => array( 'post' => array( '_tiparna_lpmwc_unlocked_payment_methods', '_dws_wc_lpm_unlocked_payment_methods' ) ),
		'meta_prefixes'             => array( 'order' => array( '_' . self::PREFIX . '_', '_dws_wc_lpm_' ) ),
		'user_meta_site_prefixes'   => array( self::PREFIX . '_' ),
		'user_meta_global_prefixes' => array( self::PREFIX . '_', 'dws_wc_lpm_grant_access_' ),
		'user_meta_global'          => array( '_locked_payment_methods_for_woocommerce_admin_notices' ),
		'network_options'           => array( 'tiparna_lpmwc_network_notices' ),
		'capabilities'              => array( Capabilities::UNLOCK_VIA_USER_PROFILES, Capabilities::UNLOCK_VIA_ORDERS, Capabilities::UNLOCK_VIA_GROUPS, Capabilities::UNLOCK_VIA_WC_MEMBERSHIPS, ...Capabilities::V1_NAMES ),
		'cron_hooks'                => array( 'locked_payment_methods_for_woocommerce/migration/run' ),
		'as_groups'                 => array( self::PREFIX ),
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
	 * The kernel, once the composition built it, which tells which components loaded and which were gated off.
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
		$this->identity  = new PluginIdentity( TIPARNA_LPMWC_FILE, self::SLUG, self::PREFIX );
		$debug           = \array_find( array( 'TIPARNA_LPMWC_DEBUG', 'DWS_LPMWC_DEBUG' ), static fn ( string $name ): bool => \defined( $name ) ); // A site's configuration can still define v1's constant.
		$this->logger    = new WooCommerceLogger( $this->identity, ! \is_null( $debug ) && \filter_var( \constant( $debug ), \FILTER_VALIDATE_BOOL ) ? 'debug' : null );
		$this->scheduler = new Scheduler( $this->identity, $this->logger );
		$this->boundary  = new PluginBoot( $this->identity, $this->logger );
	}

	// endregion

	// region METHODS

	/**
	 * Runs the composition inside the framework's boot boundary.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function boot(): void {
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

		// The grants give a role each capability it does not hold, which would undo a denial still stored under v1's name and a removal, and the two strategies that are on by default would unlock where v1 had them off or listed other roles, so where v1 ran they wait until the first two migration steps have carried its capabilities, grants and settings over. v1 recorded its version only where its installer ran, which a network activation does on one site alone, so its stored list counts too.
		$copied = 1 < MigrationRunner::get_revision( self::PREFIX . '_revision' ) || ( false === get_option( 'locked_payment_methods_for_woocommerce_version' ) && false === get_option( 'dws-wc-lpm_general_locked-payment-methods' ) );
		$this->kernel->boot( $copied ? self::COMPONENTS : \array_values( \array_diff( self::COMPONENTS, array( CapabilityGrants::class, UserRoleStrategy::class, UserProfileStrategy::class ) ) ) );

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
