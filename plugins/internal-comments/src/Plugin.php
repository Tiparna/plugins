<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\DI\ContainerBuilder;
use Tiparna\InternalComments\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Capability\CapabilityGrants;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Logging\ErrorLogLogger;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginBoot;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginKernel;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Scheduling\Scheduler;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Scheduling\SchedulerInterface;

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
	 * The plugin's slug, which is also its text domain and its log source.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SLUG = 'internal-comments';

	/**
	 * The prefix of the plugin's hook names, options, transients and scheduled jobs.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string PREFIX = 'tiparna_ic';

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
		Permissions::class,
		Comments::class,
		MetaBox::class,
		RestRoutes::class,
		ListColumn::class,
		CommentsScreen::class,
		CommentEditScreen::class,
		PersonalData::class,
	);

	/**
	 * The plugin's stored data by kind, which uninstall and deactivation read.
	 *
	 * It also covers what v1 stored under its own names.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{option_prefixes: list<non-empty-string>, options: list<non-empty-string>, comment_types: list<non-empty-string>, meta_prefixes: array<string, list<non-empty-string>>, user_meta_site_prefixes: list<non-empty-string>, user_meta_global_prefixes: list<non-empty-string>, user_meta_global: list<non-empty-string>, network_options: list<non-empty-string>, capabilities: list<non-empty-string>, cron_hooks: list<non-empty-string>, as_groups: list<non-empty-string>}
	 */
	public const array FOOTPRINT = array(
		'option_prefixes'           => array( self::PREFIX . '_', '_transient_' . self::PREFIX . '_', '_transient_timeout_' . self::PREFIX . '_', 'dws-internal-comments_' ),
		'options'                   => array( 'internal_comments_version', 'internal_comments_original_version', '_internal_comments_admin_notices' ),
		'comment_types'             => array( 'tiparna_internal', 'dws_internal' ),
		'meta_prefixes'             => array( 'comment' => array( '_tiparna_ic_', '_dws_ic_' ) ),
		'user_meta_site_prefixes'   => array( self::PREFIX . '_' ),
		'user_meta_global_prefixes' => array( self::PREFIX . '_' ),
		'user_meta_global'          => array( '_internal_comments_admin_notices' ),
		'network_options'           => array( 'tiparna_ic_network_notices' ),
		'capabilities'              => array( Capabilities::INSERT, Capabilities::EDIT, Capabilities::EDIT_OTHERS, Capabilities::TRASH, Capabilities::TRASH_OTHERS, Capabilities::SEE, Capabilities::SEE_TABLE, Capabilities::SEE_METABOX, Capabilities::SEE_COLUMN, Capabilities::MANAGE_OPTIONS, Capabilities::INSERT_PRIVATE, Capabilities::SEE_PRIVATE, ...Capabilities::V1_NAMES ),
		'cron_hooks'                => array( 'internal_comments/migration/run' ),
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
	 * The scheduler, which the components and the deactivation callback share.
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
		$this->identity  = new PluginIdentity( TIPARNA_IC_FILE, self::SLUG, self::PREFIX );
		$this->logger    = new ErrorLogLogger( $this->identity );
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
		foreach ( array( 'cron_hooks', 'as_hooks' ) as $kind ) {
			foreach ( self::FOOTPRINT[ $kind ] ?? array() as $hook ) {
				$unscheduled = $this->scheduler->unschedule_hook( $hook );
				if ( true !== $unscheduled ) {
					$this->logger->warning(
						'Could not unschedule {hook} on deactivation: {error}',
						array(
							'hook'      => $hook,
							'error'     => $unscheduled->get_error_message(),
							'exception' => $unscheduled->get_error_data(),
						)
					);
				}
			}
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Registers the scheduler and the migrations, then builds the kernel and boots the plugin's components.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	protected function compose(): bool {
		$this->scheduler->register_hooks();
		$this->migrations = new MigrationRunner( $this->identity, Migrations::get_steps(), $this->logger, $this->scheduler );
		$this->migrations->register_hooks();

		$this->kernel = new PluginKernel( new ContainerBuilder()->addDefinitions( $this->get_definitions( $this->identity, $this->logger, $this->scheduler ) )->build() );

		// The grants give a role each capability it does not hold, which would undo a denial still stored under v1's name and a removal, so where v1 ran they wait until the first migration step has carried its capabilities and grants over.
		$renamed = false !== get_option( self::PREFIX . '_revision' ) || false === get_option( 'internal_comments_version' );
		$this->kernel->boot( $renamed ? self::COMPONENTS : \array_values( \array_diff( self::COMPONENTS, array( CapabilityGrants::class ) ) ) );
		return true;
	}

	/**
	 * Returns the container's definitions of the services the root builds, which the kernel's components share.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PluginIdentity     $identity  The plugin's identity.
	 * @param   PsrLoggerInterface $logger    The plugin's logger.
	 * @param   Scheduler          $scheduler The plugin's scheduler.
	 *
	 * @return  array<string, \Closure(): object>
	 */
	protected function get_definitions( PluginIdentity $identity, PsrLoggerInterface $logger, Scheduler $scheduler ): array {
		return array(
			PluginIdentity::class     => static fn (): PluginIdentity => $identity,
			PsrLoggerInterface::class => static fn (): PsrLoggerInterface => $logger,
			Scheduler::class          => static fn (): Scheduler => $scheduler,
			SchedulerInterface::class => static fn (): Scheduler => $scheduler,
			AdminNotices::class       => static fn (): AdminNotices => new AdminNotices( $identity, $logger ),
			Assets::class             => static fn (): Assets => new Assets( $identity ),
			CapabilityGrants::class   => static fn (): CapabilityGrants => new CapabilityGrants( $identity, Capabilities::GRANTS, $logger ),
		);
	}

	// endregion
}
