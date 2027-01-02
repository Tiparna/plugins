<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Admin;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Requests\RequestRules;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Settings\Forms;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\ProductData\ProductDataTab;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\ProductData\ProductDataTabDefinitionInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the fields in which the shop says who can request a quote for what: a section of the plugin's settings, and a tab of each product for its exceptions.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Field from Forms
 */
final class RequestSettings implements ComponentInterface, ProductDataTabDefinitionInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The id of the section in the plugin's tab of WooCommerce's settings.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SECTION = 'requests';

	/**
	 * The id of the tab in a product's editor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string TAB = 'tiparna_qrwc_requests';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PluginIdentity $identity The plugin's identity, which the product's tab takes.
	 * @param   Assets         $assets   The registrar of the plugin's built scripts and styles.
	 */
	public function __construct(
		protected PluginIdentity $identity,
		protected Assets $assets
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
	public function register_hooks(): void {
		new ProductDataTab( $this->identity, self::TAB, $this )->register_hooks();
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_style' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_product_data_tab( string $tab_id, \WC_Product $product ): ?array {
		if ( ! Options::get_bool( 'tiparna_qrwc_requests_enabled' ) ) {
			return null;
		}

		$follow = array( '' => __( 'As in the shop\'s settings', 'quote-requests-for-woocommerce' ) );
		$choice = $follow + array(
			'yes' => __( 'Yes', 'quote-requests-for-woocommerce' ),
			'no'  => __( 'No', 'quote-requests-for-woocommerce' ),
		);
		return array(
			'label'  => __( 'Quote requests', 'quote-requests-for-woocommerce' ),
			'class'  => array( 'hide_if_grouped', 'hide_if_external' ),
			'groups' => array(
				array(
					'fields' => array(
						array(
							'type'    => 'select',
							'id'      => RequestRules::META_REQUESTABLE,
							'title'   => __( 'Can be requested', 'quote-requests-for-woocommerce' ),
							'options' => $choice,
						),
						array(
							'type'    => 'select',
							'id'      => RequestRules::META_CUSTOMERS,
							'title'   => __( 'Who can request a quote', 'quote-requests-for-woocommerce' ),
							'options' => $follow + self::get_customer_choices(),
						),
						array(
							'type' => 'multiselect',
							'id'   => RequestRules::META_ROLES,
							'css'  => 'width: 50%;',
						) + self::get_roles_field(),
						array(
							'type'        => 'text',
							'id'          => Options::META_BUTTON_TEXT,
							'title'       => __( 'Text of the button', 'quote-requests-for-woocommerce' ),
							'placeholder' => Options::get_request_button_text(),
						),
					),
				),
				array(
					'fields' => array(
						array(
							'type'    => 'select',
							'id'      => RequestRules::META_DISABLE_PURCHASE,
							'title'   => __( 'Sold only by quote', 'quote-requests-for-woocommerce' ),
							'options' => $choice,
						),
						array(
							'type'    => 'select',
							'id'      => RequestRules::META_HIDE_PRICE,
							'title'   => __( 'Hide the price', 'quote-requests-for-woocommerce' ),
							'desc'    => __( 'Only a product that is sold only by quote can hide its price.', 'quote-requests-for-woocommerce' ),
							'options' => $choice,
						),
						array(
							'type'    => 'select',
							'id'      => RequestRules::META_ALLOW_OUT_OF_STOCK,
							'title'   => __( 'Can be requested out of stock', 'quote-requests-for-woocommerce' ),
							'options' => $choice,
						),
					),
				),
			),
		);
	}

	// endregion

	// region METHODS

	/**
	 * Returns the fields of the section in the plugin's settings.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<Field>
	 */
	public static function get_settings_fields(): array {
		return array(
			array(
				'type'  => 'title',
				'id'    => 'tiparna_qrwc_requests',
				'title' => __( 'Requests on the website', 'quote-requests-for-woocommerce' ),
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_qrwc_requests_enabled',
					'title' => __( 'Enable requests', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Let customers choose products on the website and request a quote for them', 'quote-requests-for-woocommerce' ),
				)
			),
			Options::prepare_field(
				array(
					'type'    => 'select',
					'id'      => 'tiparna_qrwc_requests_customers',
					'title'   => __( 'Who can request a quote', 'quote-requests-for-woocommerce' ),
					'desc'    => __( 'Exceptions for a single product are set in its own settings.', 'quote-requests-for-woocommerce' ),
					'options' => self::get_customer_choices(),
				)
			),
			Options::prepare_field(
				array(
					'type' => 'multiselect',
					'id'   => 'tiparna_qrwc_requests_roles',
					'css'  => 'width: 400px;',
				) + self::get_roles_field()
			),
			Options::prepare_field(
				array(
					'type'    => 'select',
					'id'      => 'tiparna_qrwc_requests_products',
					'title'   => __( 'Products', 'quote-requests-for-woocommerce' ),
					'desc'    => __( 'With certain groups, a product in any of them can be requested, and a category counts with its subcategories. While no group is chosen, no product can be.', 'quote-requests-for-woocommerce' ),
					'options' => array(
						'all'    => __( 'All products', 'quote-requests-for-woocommerce' ),
						'groups' => __( 'Only products in certain groups', 'quote-requests-for-woocommerce' ),
					),
				)
			),
			...self::get_product_group_fields(),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_qrwc_allow_out_of_stock',
					'title' => __( 'Out of stock', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Let customers request products that are not in stock', 'quote-requests-for-woocommerce' ),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_qrwc_requests',
			),
			array(
				'type'  => 'title',
				'id'    => 'tiparna_qrwc_selling',
				'title' => __( 'Selling only by quote', 'quote-requests-for-woocommerce' ),
				'desc'  => __( 'This applies to the products that can be requested. Exceptions for a single product are set in its own settings.', 'quote-requests-for-woocommerce' ),
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_qrwc_disable_purchase',
					'title' => __( 'Buying', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Turn off buying, so customers can only request a quote', 'quote-requests-for-woocommerce' ),
				)
			),
			Options::prepare_field(
				array(
					'type'     => 'checkbox',
					'id'       => 'tiparna_qrwc_hide_price',
					'title'    => __( 'Prices', 'quote-requests-for-woocommerce' ),
					'desc'     => __( 'Hide the prices of products that customers cannot buy', 'quote-requests-for-woocommerce' ),
					'desc_tip' => __( 'Nobody sees them on the website, and search engines and product feeds do not get them either. You see them in the admin area. If your shop uses a page cache, empty it after a change. The prices show again when you stop taking requests or deactivate this plugin.', 'quote-requests-for-woocommerce' ),
				)
			),
			array(
				'type'              => 'text',
				'id'                => 'tiparna_qrwc_hidden_price_text',
				'title'             => __( 'Text instead of the price', 'quote-requests-for-woocommerce' ),
				'placeholder'       => Options::get_default_hidden_price_text(),
				'css'               => 'min-width: 400px;',
				'skip_initial_save' => true,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_qrwc_selling',
			),
			array(
				'type'  => 'title',
				'id'    => 'tiparna_qrwc_request_display',
				'title' => __( 'What customers see', 'quote-requests-for-woocommerce' ),
			),
			array(
				'type'              => 'single_select_page',
				'id'                => 'tiparna_qrwc_request_page',
				'title'             => __( 'Page for requests', 'quote-requests-for-woocommerce' ),
				'desc'              => __( 'Customers review and send their request here. The page needs the Quote Request block. Without a published page, no product shows a button.', 'quote-requests-for-woocommerce' ),
				'default'           => '',
				'class'             => 'wc-enhanced-select-nostd',
				'css'               => 'min-width: 300px;',
				'skip_initial_save' => true,
			),
			array(
				'type'              => 'text',
				'id'                => 'tiparna_qrwc_request_button_text',
				'title'             => __( 'Text of the button', 'quote-requests-for-woocommerce' ),
				'desc'              => __( 'It puts a product on the customer\'s request. A product can have a text of its own.', 'quote-requests-for-woocommerce' ),
				'placeholder'       => Options::get_default_request_button_text(),
				'css'               => 'min-width: 400px;',
				'skip_initial_save' => true,
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_qrwc_requests_ask_address',
					'title' => __( 'Address', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Ask customers for their address. It is also where you deliver, unless they name another one in their message.', 'quote-requests-for-woocommerce' ),
				)
			),
			array(
				'type'              => 'textarea',
				'id'                => 'tiparna_qrwc_price_disclaimer',
				'title'             => __( 'Text below the prices', 'quote-requests-for-woocommerce' ),
				'desc'              => __( 'Customers read it on the page for requests. Leave it empty to show none.', 'quote-requests-for-woocommerce' ),
				'default'           => Options::get_default_price_disclaimer(),
				'css'               => 'min-width: 400px; height: 75px;',
				'skip_initial_save' => true, // An update of WooCommerce would keep the text in the language of the moment.
			),
			array(
				'type'              => 'textarea',
				'id'                => 'tiparna_qrwc_removed_from_list_message',
				'title'             => __( 'Text on a removed product', 'quote-requests-for-woocommerce' ),
				'desc'              => __( 'Customers read it when a product has left their request because they can no longer request it. {product_name} stands for its name.', 'quote-requests-for-woocommerce' ),
				'placeholder'       => Options::get_default_removed_message(),
				'css'               => 'min-width: 400px; height: 75px;',
				'skip_initial_save' => true,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_qrwc_request_display',
			),
		);
	}

	// endregion

	// region HOOKS

	/**
	 * Loads the style that shows a list of roles or groups only beside the choice that needs it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function enqueue_style(): void {
		if ( \in_array( get_current_screen()?->id, array( 'product', 'woocommerce_page_wc-settings' ), true ) ) {
			$this->assets->register_style( Plugin::SLUG . '-request-settings', 'assets/build/request-settings.css' );
			wp_enqueue_style( Plugin::SLUG . '-request-settings' );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Returns a searchable list for each kind of product groups, by which the shop chooses the products that can be requested.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<Field>
	 */
	protected static function get_product_group_fields(): array {
		$taxonomies = RequestRules::get_product_groups();
		$groups     = array();
		foreach ( \array_intersect_key( $taxonomies, array( 'product_cat' => null ) ) + $taxonomies as $taxonomy ) { // Most shops choose by category.
			$choices = array();
			foreach ( Options::get_request_terms( $taxonomy->name ) as $id ) {
				$term = get_term( $id, $taxonomy->name );
				if ( $term instanceof \WP_Term ) {
					$choices[ $id ] = $term->name;
				}
			}

			$groups[] = array(
				'type'              => 'multiselect',
				'id'                => "tiparna_qrwc_requests_terms_$taxonomy->name",
				'title'             => $taxonomy->label,
				'class'             => 'product_cat' === $taxonomy->name ? 'wc-category-search' : 'wc-taxonomy-term-search', // WooCommerce's search for categories names the ones above each, too.
				'css'               => 'width: 400px;',
				'default'           => array(),
				'options'           => $choices,
				'custom_attributes' => array(
					'data-taxonomy'             => $taxonomy->name,
					'data-return_id'            => 'id',
					'data-minimum_input_length' => 1,
					'data-placeholder'          => __( 'Type to search', 'quote-requests-for-woocommerce' ),
				),
				'skip_initial_save' => true, // An update of WooCommerce would keep the migrations from copying v1's choice.
			);
		}

		return $groups;
	}

	/**
	 * Returns the groups of customers that can request a quote, as the shop and each product offer them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, string>
	 */
	protected static function get_customer_choices(): array {
		return array(
			'all'       => __( 'Everyone', 'quote-requests-for-woocommerce' ),
			'logged_in' => __( 'Only logged-in customers', 'quote-requests-for-woocommerce' ),
			'guests'    => __( 'Only visitors who are not logged in', 'quote-requests-for-woocommerce' ),
			'roles'     => __( 'Only certain user roles', 'quote-requests-for-woocommerce' ),
		);
	}

	/**
	 * Returns what the shop's and a product's list of roles have in common.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array{title: string, desc: string, class: string, options: array<int|string, string>}
	 */
	protected static function get_roles_field(): array {
		return array(
			'title'   => __( 'User roles', 'quote-requests-for-woocommerce' ),
			'desc'    => __( 'While no role is chosen, nobody can request a quote.', 'quote-requests-for-woocommerce' ),
			'class'   => 'wc-enhanced-select',
			'options' => \array_map( 'translate_user_role', wp_roles()->get_names() ),
		);
	}

	// endregion
}
