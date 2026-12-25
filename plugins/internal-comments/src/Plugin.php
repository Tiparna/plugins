<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\DI\Container;
use Tiparna\InternalComments\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Capability\CapabilityGrants;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Infrastructure\Logging\ErrorLogLogger;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\Scheduler;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\SchedulerInterface;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginBoot;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginKernel;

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
	public const string SLUG = 'internal-comments';

	/**
	 * The prefix of the names the plugin stores its data under, and its Action Scheduler group.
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
	 * The plugin's stored data by kind, which uninstall and deactivation read beside the names the framework adds itself.
	 *
	 * It also covers what v1 stored under its own names.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{option_prefixes: list<non-empty-string>, options: list<non-empty-string>, comment_types: list<non-empty-string>, meta_prefixes: array<string, list<non-empty-string>>, user_meta_global: list<non-empty-string>, capabilities: list<non-empty-string>}
	 */
	public const array FOOTPRINT = array(
		'option_prefixes'  => array( self::PREFIX . '_', '_transient_' . self::PREFIX . '_', '_transient_timeout_' . self::PREFIX . '_', 'dws-internal-comments_' ),
		'options'          => array( 'internal_comments_version', 'internal_comments_original_version', '_internal_comments_admin_notices' ),
		'comment_types'    => array( 'tiparna_internal', 'dws_internal' ),
		'meta_prefixes'    => array( 'comment' => array( '_' . self::PREFIX . '_', '_dws_ic_' ) ),
		'user_meta_global' => array( '_internal_comments_admin_notices' ),
		'capabilities'     => array( Capabilities::INSERT, Capabilities::EDIT, Capabilities::EDIT_OTHERS, Capabilities::TRASH, Capabilities::TRASH_OTHERS, Capabilities::SEE, Capabilities::SEE_TABLE, Capabilities::SEE_METABOX, Capabilities::SEE_COLUMN, Capabilities::MANAGE_OPTIONS, Capabilities::INSERT_PRIVATE, Capabilities::SEE_PRIVATE, ...Capabilities::V1_NAMES ),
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
	 * The scheduler, which the migration runner and the deactivation callback share.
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
	 * The kernel, once the composition built it, whose skipped property lists the components that were gated off.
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
		$this->logger    = new ErrorLogLogger( $this->identity, \defined( 'TIPARNA_IC_DEBUG' ) && \filter_var( \constant( 'TIPARNA_IC_DEBUG' ), \FILTER_VALIDATE_BOOL ) ? 'debug' : null );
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
			'internal_comments/boot/succeeded',
			static function (): void {
				/**
				 * Fires once the plugin has booted.
				 *
				 * @since       1.0.0
				 * @version     2.0.0
				 * @deprecated  2.0.0 Use internal_comments/boot/succeeded.
				 */
				do_action_deprecated( 'dws_ic_initialized', array(), '2.0.0', 'internal_comments/boot/succeeded' );
			},
			\PHP_INT_MIN
		);
		add_action(
			'internal_comments/boot/failed',
			static function ( \Throwable $error ): void {
				/**
				 * Fires when the plugin's boot failed.
				 *
				 * @since       1.0.0
				 * @version     2.0.0
				 * @deprecated  2.0.0 Use internal_comments/boot/failed.
				 *
				 * @param       \Throwable $error The failure, where v1 passed its own exception.
				 */
				do_action_deprecated( 'dws_ic_initialization_failure', array( $error ), '2.0.0', 'internal_comments/boot/failed' );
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

		$this->kernel = new PluginKernel( new Container( $this->get_definitions() ) );

		// The grants give a role each capability it does not hold, which would undo a denial still stored under v1's name and a removal, so where v1 ran they wait until the first migration step has carried its capabilities and grants over.
		$renamed = false !== get_option( self::PREFIX . '_revision' ) || false === get_option( 'internal_comments_version' );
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
