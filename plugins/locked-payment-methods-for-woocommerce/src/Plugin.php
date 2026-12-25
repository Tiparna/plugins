<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods;

use Tiparna\LockedPaymentMethods\Scoped\DI\Container;
use Tiparna\LockedPaymentMethods\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Bootstrap\AdminNotice;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Capability\CapabilityGrants;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\Scheduler;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\SchedulerInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginBoot;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginKernel;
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
	 * The plugin's stored data by kind, which uninstall and deactivation read beside the names the framework adds itself.
	 *
	 * It also covers the grants on Groups groups and WooCommerce Memberships plans, and what v1 stored under its own names.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{option_prefixes: list<non-empty-string>, options: list<non-empty-string>, meta: array<string, list<non-empty-string>>, meta_prefixes: array<string, list<non-empty-string>>, user_meta_site_prefixes: list<non-empty-string>, user_meta_global_prefixes: list<non-empty-string>, user_meta_global: list<non-empty-string>, capabilities: list<non-empty-string>}
	 */
	public const array FOOTPRINT = array(
		'option_prefixes'           => array( self::PREFIX . '_', '_transient_' . self::PREFIX . '_', '_transient_timeout_' . self::PREFIX . '_', 'dws-wc-lpm_' ),
		'options'                   => array( 'locked_payment_methods_for_woocommerce_version', 'locked_payment_methods_for_woocommerce_original_version', '_locked_payment_methods_for_woocommerce_admin_notices' ),
		'meta'                      => array( 'post' => array( '_tiparna_lpmwc_unlocked_payment_methods' ) ),
		'meta_prefixes'             => array( 'order' => array( '_' . self::PREFIX . '_' ) ),
		'user_meta_site_prefixes'   => array( self::PREFIX . '_' ),
		'user_meta_global_prefixes' => array( self::PREFIX . '_', 'dws_wc_lpm_grant_access_' ),
		'user_meta_global'          => array( '_locked_payment_methods_for_woocommerce_admin_notices' ),
		'capabilities'              => array( Capabilities::UNLOCK_VIA_USER_PROFILES, Capabilities::UNLOCK_VIA_ORDERS, Capabilities::UNLOCK_VIA_GROUPS, Capabilities::UNLOCK_VIA_WC_MEMBERSHIPS, ...Capabilities::V1_NAMES ),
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
	 * The kernel, once the composition built it, which lists the components whose gate kept them off.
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
	 * Runs the composition inside the framework's boot boundary, whose outcome fires v1's boot actions and, where the plugin does not run, adds the notice that the lock still holds.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function boot(): void {
		add_action(
			'locked_payment_methods_for_woocommerce/boot/succeeded',
			static function (): void {
				/**
				 * Fires once the plugin has booted.
				 *
				 * @since       1.0.0
				 * @version     2.0.0
				 * @deprecated  2.0.0 Use locked_payment_methods_for_woocommerce/boot/succeeded.
				 */
				do_action_deprecated( 'dws_lpmwc_initialized', array(), '2.0.0', 'locked_payment_methods_for_woocommerce/boot/succeeded' );
			},
			\PHP_INT_MIN
		);
		add_action(
			'locked_payment_methods_for_woocommerce/boot/failed',
			static function ( \Throwable $error ): void {
				/**
				 * Fires when the plugin's boot failed.
				 *
				 * @since       1.0.0
				 * @version     2.0.0
				 * @deprecated  2.0.0 Use locked_payment_methods_for_woocommerce/boot/failed.
				 *
				 * @param       \Throwable $error The failure, where v1 passed its own exception.
				 */
				do_action_deprecated( 'dws_lpmwc_initialization_failure', array( $error ), '2.0.0', 'locked_payment_methods_for_woocommerce/boot/failed' );
			},
			\PHP_INT_MIN
		);
		$add_lock_notice = static function (): void {
			add_action(
				'all_admin_notices',
				static function (): void {
					AdminNotice::print( esc_html__( 'While Locked Payment Methods for WooCommerce is not running, every locked payment method stays hidden from every customer.', 'locked-payment-methods-for-woocommerce' ) );
				}
			);
		};
		add_action( 'locked_payment_methods_for_woocommerce/boot/blocked', $add_lock_notice );
		add_action( 'locked_payment_methods_for_woocommerce/boot/failed', $add_lock_notice );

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
		$renamed = false !== get_option( self::PREFIX . '_revision' ) || false === get_option( 'locked_payment_methods_for_woocommerce_version' );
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
