<?php
/**
 * Uninstall WooCommerce Low Stock Dashboard.
 *
 * @package WooCommerceLowStockDashboard
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wlsd_settings' );
