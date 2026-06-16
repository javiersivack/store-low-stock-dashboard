<?php
/**
 * Plugin Name: WooCommerce Low Stock Dashboard
 * Description: Adds a lightweight WooCommerce admin dashboard for stock-related product problems.
 * Version: 1.0.0
 * Author: Sealion Studios
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woocommerce-low-stock-dashboard
 * Requires at least: 5.8
 * Requires PHP: 7.4
 *
 * @package WooCommerceLowStockDashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WLSD_VERSION', '1.0.0' );
define( 'WLSD_OPTION_SETTINGS', 'wlsd_settings' );
define( 'WLSD_NONCE_ACTION', 'wlsd_save_settings' );
define( 'WLSD_NONCE_NAME', 'wlsd_settings_nonce' );

/**
 * Main plugin controller.
 */
final class WLSD_Plugin {
	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Boot plugin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		$plugin = new self();
		add_action( 'admin_notices', array( $plugin, 'maybe_show_woocommerce_notice' ) );
		add_action( 'admin_menu', array( $plugin, 'register_admin_menu' ) );
		add_action( 'admin_init', array( $plugin, 'handle_settings_save' ) );
	}

	/**
	 * Register the WooCommerce submenu when possible.
	 *
	 * @return void
	 */
	public function register_admin_menu() {
		if ( ! $this->is_woocommerce_active() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$this->page_hook = add_submenu_page(
			'woocommerce',
			__( 'Low Stock Dashboard', 'woocommerce-low-stock-dashboard' ),
			__( 'Low Stock Dashboard', 'woocommerce-low-stock-dashboard' ),
			'manage_woocommerce',
			'woocommerce-low-stock-dashboard',
			array( $this, 'render_admin_page' )
		);

		if ( $this->page_hook ) {
			add_action( 'admin_print_styles-' . $this->page_hook, array( $this, 'print_admin_styles' ) );
		}
	}

	/**
	 * Show a notice when WooCommerce is unavailable.
	 *
	 * @return void
	 */
	public function maybe_show_woocommerce_notice() {
		if ( $this->is_woocommerce_active() ) {
			return;
		}

		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'WooCommerce Low Stock Dashboard requires WooCommerce to be active. Product scans are disabled until WooCommerce is active.', 'woocommerce-low-stock-dashboard' );
		echo '</p></div>';
	}

	/**
	 * Save dashboard settings.
	 *
	 * @return void
	 */
	public function handle_settings_save() {
		if ( ! isset( $_POST['wlsd_save_settings'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to save these settings.', 'woocommerce-low-stock-dashboard' ) );
		}

		check_admin_referer( WLSD_NONCE_ACTION, WLSD_NONCE_NAME );

		$settings = array(
			'low_stock_threshold'  => isset( $_POST['wlsd_low_stock_threshold'] ) ? max( 0, absint( wp_unslash( $_POST['wlsd_low_stock_threshold'] ) ) ) : 5,
			'no_recent_sales_days' => isset( $_POST['wlsd_no_recent_sales_days'] ) ? max( 1, absint( wp_unslash( $_POST['wlsd_no_recent_sales_days'] ) ) ) : 60,
		);

		update_option( WLSD_OPTION_SETTINGS, $settings );

		$redirect_url = add_query_arg(
			array(
				'page'         => 'woocommerce-low-stock-dashboard',
				'wlsd_updated' => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Render minimal admin CSS.
	 *
	 * @return void
	 */
	public function print_admin_styles() {
		?>
		<style>
			.wlsd-summary-cards {
				display: grid;
				grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
				gap: 12px;
				margin: 18px 0;
				max-width: 1000px;
			}
			.wlsd-card {
				background: #fff;
				border: 1px solid #c3c4c7;
				padding: 14px;
			}
			.wlsd-card__number {
				display: block;
				font-size: 28px;
				font-weight: 600;
				line-height: 1.2;
			}
			.wlsd-filter-links {
				margin: 12px 0;
			}
			.wlsd-settings {
				background: #fff;
				border: 1px solid #c3c4c7;
				margin-top: 24px;
				max-width: 720px;
				padding: 16px;
			}
			.wlsd-muted {
				color: #646970;
			}
		</style>
		<?php
	}

	/**
	 * Render dashboard page.
	 *
	 * @return void
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'woocommerce-low-stock-dashboard' ) );
		}

		$settings = $this->get_settings();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Low Stock Dashboard', 'woocommerce-low-stock-dashboard' ) . '</h1>';

		if ( isset( $_GET['wlsd_updated'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wlsd_updated'] ) ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'woocommerce-low-stock-dashboard' ) . '</p></div>';
		}

		if ( ! $this->is_woocommerce_active() ) {
			echo '<p>' . esc_html__( 'WooCommerce is not active. Activate WooCommerce to scan products.', 'woocommerce-low-stock-dashboard' ) . '</p>';
			$this->render_settings_form( $settings );
			echo '</div>';
			return;
		}

		$filter       = $this->get_current_filter();
		$current_page = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$scan         = $this->scan_products( $settings, $filter, $current_page );

		$this->render_summary_cards( $scan['summary'] );
		$this->render_filter_links( $filter );
		$this->render_product_table( $scan['rows'] );
		$this->render_pagination( $filter, $current_page, $scan['total_pages'] );
		$this->render_settings_form( $settings );

		echo '</div>';
	}

	/**
	 * Get sanitized dashboard settings.
	 *
	 * @return array
	 */
	private function get_settings() {
		$defaults = array(
			'low_stock_threshold'  => 5,
			'no_recent_sales_days' => 60,
		);

		$settings = get_option( WLSD_OPTION_SETTINGS, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings = wp_parse_args( $settings, $defaults );

		return array(
			'low_stock_threshold'  => max( 0, absint( $settings['low_stock_threshold'] ) ),
			'no_recent_sales_days' => max( 1, absint( $settings['no_recent_sales_days'] ) ),
		);
	}

	/**
	 * Get current issue filter.
	 *
	 * @return string
	 */
	private function get_current_filter() {
		$allowed = array( 'all', 'out_of_stock', 'low_stock', 'never_sold', 'no_recent_sales' );
		$filter  = isset( $_GET['wlsd_filter'] ) ? sanitize_key( wp_unslash( $_GET['wlsd_filter'] ) ) : 'all';

		return in_array( $filter, $allowed, true ) ? $filter : 'all';
	}

	/**
	 * Scan simple products and variations for stock issues.
	 *
	 * @param array  $settings Dashboard settings.
	 * @param string $filter Current table filter.
	 * @param int    $current_page Current page number.
	 * @return array
	 */
	private function scan_products( array $settings, $filter, $current_page ) {
		$product_ids = wc_get_products(
			array(
				'type'   => array( 'simple', 'variation' ),
				'status' => array( 'publish', 'private' ),
				'limit'  => -1,
				'return' => 'ids',
				'orderby' => 'name',
				'order'  => 'ASC',
			)
		);

		$last_sale_dates = $this->get_last_sale_dates( $product_ids );
		$cutoff          = strtotime( '-' . absint( $settings['no_recent_sales_days'] ) . ' days', current_time( 'timestamp' ) );
		$summary         = array(
			'out_of_stock'    => 0,
			'low_stock'       => 0,
			'never_sold'      => 0,
			'no_recent_sales' => 0,
		);
		$matching_rows   = array();

		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			$problems = $this->detect_product_problems( $product, $last_sale_dates, $cutoff, $settings['low_stock_threshold'] );

			foreach ( array_keys( $summary ) as $summary_key ) {
				if ( in_array( $summary_key, $problems['keys'], true ) ) {
					++$summary[ $summary_key ];
				}
			}

			if ( 'all' !== $filter && ! in_array( $filter, $problems['keys'], true ) ) {
				continue;
			}

			if ( empty( $problems['labels'] ) ) {
				continue;
			}

			$matching_rows[] = array(
				'product'        => $product,
				'last_sale_date' => isset( $last_sale_dates[ $product_id ] ) ? $last_sale_dates[ $product_id ] : '',
				'problem_labels' => $problems['labels'],
			);
		}

		$total_rows  = count( $matching_rows );
		$total_pages = max( 1, (int) ceil( $total_rows / 25 ) );
		$offset      = ( max( 1, $current_page ) - 1 ) * 25;

		return array(
			'summary'     => $summary,
			'rows'        => array_slice( $matching_rows, $offset, 25 ),
			'total_pages' => $total_pages,
		);
	}

	/**
	 * Detect stock-related problems for a product.
	 *
	 * @param WC_Product $product Product object.
	 * @param array      $last_sale_dates Last sale dates keyed by product ID.
	 * @param int        $cutoff No recent sales cutoff timestamp.
	 * @param int        $low_stock_threshold Low stock threshold.
	 * @return array
	 */
	private function detect_product_problems( $product, array $last_sale_dates, $cutoff, $low_stock_threshold ) {
		$keys       = array();
		$labels     = array();
		$product_id = $product->get_id();
		$stock_qty  = $product->get_stock_quantity();

		if ( 'outofstock' === $product->get_stock_status() || false === $product->is_in_stock() ) {
			$keys[]   = 'out_of_stock';
			$labels[] = __( 'Out of stock', 'woocommerce-low-stock-dashboard' );
		}

		if ( $product->managing_stock() && null !== $stock_qty && $stock_qty > 0 && $stock_qty <= $low_stock_threshold && ! in_array( 'out_of_stock', $keys, true ) ) {
			$keys[]   = 'low_stock';
			$labels[] = __( 'Low stock', 'woocommerce-low-stock-dashboard' );
		}

		$last_sale_date = isset( $last_sale_dates[ $product_id ] ) ? $last_sale_dates[ $product_id ] : '';
		$last_sale_time = $last_sale_date ? strtotime( $last_sale_date ) : false;

		if ( ! $last_sale_time ) {
			$keys[]   = 'never_sold';
			$labels[] = __( 'Never sold', 'woocommerce-low-stock-dashboard' );
		} elseif ( $last_sale_time < $cutoff ) {
			$keys[]   = 'no_recent_sales';
			$labels[] = __( 'No recent sales', 'woocommerce-low-stock-dashboard' );
		}

		return array(
			'keys'   => array_unique( $keys ),
			'labels' => array_unique( $labels ),
		);
	}

	/**
	 * Get latest sale date for each product from WooCommerce lookup tables.
	 *
	 * @param array $product_ids Product IDs.
	 * @return array
	 */
	private function get_last_sale_dates( array $product_ids ) {
		global $wpdb;

		$product_ids = array_values( array_filter( array_map( 'absint', $product_ids ) ) );
		if ( empty( $product_ids ) ) {
			return array();
		}

		$order_product_lookup = $wpdb->prefix . 'wc_order_product_lookup';
		$order_stats          = $wpdb->prefix . 'wc_order_stats';
		$lookup_exists        = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $order_product_lookup ) ) );
		$stats_exists         = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $order_stats ) ) );

		if ( $lookup_exists !== $order_product_lookup || $stats_exists !== $order_stats ) {
			return array();
		}

		$last_sale_dates = array();
		$chunks          = array_chunk( $product_ids, 500 );

		foreach ( $chunks as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$params       = array_merge(
				array( 'wc-completed', 'wc-processing' ),
				$chunk,
				$chunk
			);

			$sql = "
				SELECT
					CASE WHEN opl.variation_id > 0 THEN opl.variation_id ELSE opl.product_id END AS matched_product_id,
					MAX(os.date_created) AS last_sale_date
				FROM {$order_product_lookup} opl
				INNER JOIN {$order_stats} os ON os.order_id = opl.order_id
				WHERE os.status IN (%s, %s)
					AND (opl.product_id IN ({$placeholders}) OR opl.variation_id IN ({$placeholders}))
				GROUP BY matched_product_id
			";

			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
			foreach ( $rows as $row ) {
				$last_sale_dates[ absint( $row['matched_product_id'] ) ] = sanitize_text_field( $row['last_sale_date'] );
			}
		}

		return $last_sale_dates;
	}

	/**
	 * Render summary cards.
	 *
	 * @param array $summary Summary counts.
	 * @return void
	 */
	private function render_summary_cards( array $summary ) {
		$cards = array(
			'out_of_stock'    => __( 'Out of stock products', 'woocommerce-low-stock-dashboard' ),
			'low_stock'       => __( 'Low stock products', 'woocommerce-low-stock-dashboard' ),
			'never_sold'      => __( 'Never sold products', 'woocommerce-low-stock-dashboard' ),
			'no_recent_sales' => __( 'Products without recent sales', 'woocommerce-low-stock-dashboard' ),
		);

		echo '<div class="wlsd-summary-cards">';
		foreach ( $cards as $key => $label ) {
			echo '<div class="wlsd-card">';
			echo '<span class="wlsd-card__number">' . esc_html( number_format_i18n( isset( $summary[ $key ] ) ? $summary[ $key ] : 0 ) ) . '</span>';
			echo '<span>' . esc_html( $label ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Render filter links.
	 *
	 * @param string $current_filter Current filter.
	 * @return void
	 */
	private function render_filter_links( $current_filter ) {
		$filters = array(
			'all'             => __( 'All', 'woocommerce-low-stock-dashboard' ),
			'out_of_stock'    => __( 'Out of stock', 'woocommerce-low-stock-dashboard' ),
			'low_stock'       => __( 'Low stock', 'woocommerce-low-stock-dashboard' ),
			'never_sold'      => __( 'Never sold', 'woocommerce-low-stock-dashboard' ),
			'no_recent_sales' => __( 'No recent sales', 'woocommerce-low-stock-dashboard' ),
		);

		$links = array();
		foreach ( $filters as $key => $label ) {
			$url     = add_query_arg(
				array(
					'page'        => 'woocommerce-low-stock-dashboard',
					'wlsd_filter' => $key,
					'paged'       => 1,
				),
				admin_url( 'admin.php' )
			);
			$current = $key === $current_filter ? ' class="current" aria-current="page"' : '';
			$links[] = '<a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html( $label ) . '</a>';
		}

		echo '<p class="subsubsub wlsd-filter-links">' . wp_kses_post( implode( ' | ', $links ) ) . '</p>';
		echo '<br class="clear">';
	}

	/**
	 * Render product table.
	 *
	 * @param array $rows Product rows.
	 * @return void
	 */
	private function render_product_table( array $rows ) {
		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Product name', 'woocommerce-low-stock-dashboard' ) . '</th>';
		echo '<th>' . esc_html__( 'SKU', 'woocommerce-low-stock-dashboard' ) . '</th>';
		echo '<th>' . esc_html__( 'Stock quantity', 'woocommerce-low-stock-dashboard' ) . '</th>';
		echo '<th>' . esc_html__( 'Stock status', 'woocommerce-low-stock-dashboard' ) . '</th>';
		echo '<th>' . esc_html__( 'Last sale date', 'woocommerce-low-stock-dashboard' ) . '</th>';
		echo '<th>' . esc_html__( 'Problem detected', 'woocommerce-low-stock-dashboard' ) . '</th>';
		echo '<th>' . esc_html__( 'Edit product link', 'woocommerce-low-stock-dashboard' ) . '</th>';
		echo '</tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No products found for this filter.', 'woocommerce-low-stock-dashboard' ) . '</td></tr>';
		}

		foreach ( $rows as $row ) {
			$product        = $row['product'];
			$stock_quantity = $product->get_stock_quantity();
			$last_sale_date = $row['last_sale_date'] ? date_i18n( get_option( 'date_format' ), strtotime( $row['last_sale_date'] ) ) : __( 'Never', 'woocommerce-low-stock-dashboard' );

			echo '<tr>';
			echo '<td>' . esc_html( $product->get_formatted_name() ) . '</td>';
			echo '<td>' . esc_html( $product->get_sku() ? $product->get_sku() : __( 'N/A', 'woocommerce-low-stock-dashboard' ) ) . '</td>';
			echo '<td>' . esc_html( null === $stock_quantity ? __( 'N/A', 'woocommerce-low-stock-dashboard' ) : wc_stock_amount( $stock_quantity ) ) . '</td>';
			echo '<td>' . esc_html( wc_get_product_stock_status_options()[ $product->get_stock_status() ] ?? $product->get_stock_status() ) . '</td>';
			echo '<td>' . esc_html( $last_sale_date ) . '</td>';
			echo '<td>' . esc_html( implode( ', ', $row['problem_labels'] ) ) . '</td>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '">' . esc_html__( 'Edit', 'woocommerce-low-stock-dashboard' ) . '</a></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Render pagination links.
	 *
	 * @param string $filter Current filter.
	 * @param int    $current_page Current page.
	 * @param int    $total_pages Total pages.
	 * @return void
	 */
	private function render_pagination( $filter, $current_page, $total_pages ) {
		if ( $total_pages <= 1 ) {
			return;
		}

		$base_url = add_query_arg(
			array(
				'page'        => 'woocommerce-low-stock-dashboard',
				'wlsd_filter' => $filter,
				'paged'       => '%#%',
			),
			admin_url( 'admin.php' )
		);

		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => esc_url_raw( $base_url ),
					'format'    => '',
					'current'   => max( 1, $current_page ),
					'total'     => max( 1, $total_pages ),
					'prev_text' => __( '&laquo;', 'woocommerce-low-stock-dashboard' ),
					'next_text' => __( '&raquo;', 'woocommerce-low-stock-dashboard' ),
				)
			)
		);
		echo '</div></div>';
	}

	/**
	 * Render settings form.
	 *
	 * @param array $settings Dashboard settings.
	 * @return void
	 */
	private function render_settings_form( array $settings ) {
		echo '<div class="wlsd-settings">';
		echo '<h2>' . esc_html__( 'Settings', 'woocommerce-low-stock-dashboard' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=woocommerce-low-stock-dashboard' ) ) . '">';
		wp_nonce_field( WLSD_NONCE_ACTION, WLSD_NONCE_NAME );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr>';
		echo '<th scope="row"><label for="wlsd_low_stock_threshold">' . esc_html__( 'Low stock threshold', 'woocommerce-low-stock-dashboard' ) . '</label></th>';
		echo '<td><input name="wlsd_low_stock_threshold" id="wlsd_low_stock_threshold" type="number" min="0" class="small-text" value="' . esc_attr( $settings['low_stock_threshold'] ) . '"></td>';
		echo '</tr>';
		echo '<tr>';
		echo '<th scope="row"><label for="wlsd_no_recent_sales_days">' . esc_html__( 'No recent sales threshold in days', 'woocommerce-low-stock-dashboard' ) . '</label></th>';
		echo '<td><input name="wlsd_no_recent_sales_days" id="wlsd_no_recent_sales_days" type="number" min="1" class="small-text" value="' . esc_attr( $settings['no_recent_sales_days'] ) . '"></td>';
		echo '</tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'woocommerce-low-stock-dashboard' ), 'primary', 'wlsd_save_settings' );
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Check whether WooCommerce is active enough for scans.
	 *
	 * @return bool
	 */
	private function is_woocommerce_active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_products' );
	}
}

WLSD_Plugin::init();

/**
 * Activation callback.
 *
 * @return void
 */
function wlsd_activate() {
	if ( false === get_option( WLSD_OPTION_SETTINGS, false ) ) {
		add_option(
			WLSD_OPTION_SETTINGS,
			array(
				'low_stock_threshold'  => 5,
				'no_recent_sales_days' => 60,
			)
		);
	}
}
register_activation_hook( __FILE__, 'wlsd_activate' );

/**
 * Deactivation callback.
 *
 * @return void
 */
function wlsd_deactivate() {
	// Intentionally keep settings so reactivation preserves dashboard preferences.
}
register_deactivation_hook( __FILE__, 'wlsd_deactivate' );
