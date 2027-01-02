<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\DI\Container;
use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\Scheduler;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\SchedulerInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginBoot;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginKernel;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\WooCommerceRequirement;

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
	public const string SLUG = 'quote-requests-for-woocommerce';

	/**
	 * The prefix of the names the plugin stores its data under, and its Action Scheduler group.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string PREFIX = 'tiparna_qrwc';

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
		Settings::class,
		Quotes\OrderType::class,
		Quotes\Permissions::class,
		Quotes\PersonalData::class,
		Quotes\EndDates::class,
		Emails\QuoteEmails::class,
		Pdf\PdfDownload::class,
		Admin\AdminScreens::class,
		Admin\ListTable::class,
		Admin\EditScreen::class,
		Admin\MetaBox::class,
		Admin\QuoteCreation::class,
		Admin\QuoteAcceptance::class,
		Admin\QuoteSending::class,
		Admin\RequestSettings::class,
		Customer\Blocks::class,
		Customer\QuotePage::class,
		Customer\QuotePreview::class,
		Customer\AccountPages::class,
		Customer\CustomerAnswers::class,
		Customer\LinkSending::class,
		Requests\RequestLock::class,
		Requests\RequestButton::class,
		Requests\SellingRules::class,
		Requests\ProductForm::class,
		Requests\RequestPage::class,
		Requests\RequestForm::class,
		Orders\OrderPayment::class,
		Integrations\LinkedOrders::class,
		Integrations\SequentialOrderNumbersPro::class,
		Integrations\ProductBundles::class,
		Integrations\CompositeProducts::class,
		Integrations\PayPalStandard::class,
	);

	/**
	 * The plugin's stored data by kind, which uninstall and deactivation read beside the names the framework adds itself.
	 *
	 * The quotes are not in it, since uninstall deletes them only on a consent of their own, through QuoteDeletion. Freemius's rows from v1 stay, since they belong to Freemius.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{option_prefixes: list<non-empty-string>, options: list<non-empty-string>, meta: array<string, list<non-empty-string>>, meta_prefixes: array<string, list<non-empty-string>>, user_meta_global: list<non-empty-string>, scheduled_hooks: list<non-empty-string>}
	 */
	public const array FOOTPRINT = array(
		'option_prefixes'  => array( self::PREFIX . '_', '_transient_' . self::PREFIX . '_', '_transient_timeout_' . self::PREFIX . '_', 'woocommerce_' . self::PREFIX . '_', 'dws-qrwc_' ),
		'options'          => array(
			'woocommerce_myaccount_quotes_endpoint',
			'woocommerce_myaccount_view-quote_endpoint',
			// v1's emails, by name, since other plugins share the start of their names.
			'woocommerce_dws_new_quote_request_settings',
			'woocommerce_dws_cancelled_quote_request_settings',
			'woocommerce_dws_rejected_quote_settings',
			'woocommerce_dws_customer_processing_quote_request_settings',
			'woocommerce_dws_customer_waiting_quote_request_settings',
			'quote_requests_for_woocommerce_version',
			'quote_requests_for_woocommerce_original_version',
			'quote_requests_for_woocommerce_invalidation_suffix_key',
			'_quote_requests_for_woocommerce_admin_notices',
		),
		'meta'             => array( 'post' => array( '_tiparna_qrwc_requestable', '_tiparna_qrwc_request_customers', '_tiparna_qrwc_request_roles', '_tiparna_qrwc_request_button_text', '_tiparna_qrwc_disable_purchase', '_tiparna_qrwc_hide_price', '_tiparna_qrwc_allow_out_of_stock' ) ), // By name, since quotes can store meta under the prefix and stay.
		'meta_prefixes'    => array( 'post' => array( '_dws-qrwc_' ) ),
		'user_meta_global' => array( '_quote_requests_for_woocommerce_admin_notices' ),
		'scheduled_hooks'  => array( Quotes\EndDates::HOOK ),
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
		$this->identity  = new PluginIdentity( TIPARNA_QRWC_FILE, self::SLUG, self::PREFIX );
		$this->logger    = new WooCommerceLogger( $this->identity, \defined( 'TIPARNA_QRWC_DEBUG' ) && \filter_var( \constant( 'TIPARNA_QRWC_DEBUG' ), \FILTER_VALIDATE_BOOL ) ? 'debug' : null );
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
		delete_transient( Quotes\EndDates::ENSURED ); // Activated again within the hour, the plugin schedules its job anew.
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
		$this->kernel->boot( self::COMPONENTS );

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
		);
	}

	// endregion
}
