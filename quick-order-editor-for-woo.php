<?php
/**
 * Plugin Name:       Quick Order Editor for WooCommerce
 * Plugin URI:        https://arsyntax.com
 * Description:       Quickly edit WooCommerce order details directly from the orders list without opening the full order edit screen.
 * Version:           1.0.0
 * Author:            ARSyntax
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quick-order-editor-for-woo
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.0
 *
 * @package QuickOrderEditorforWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'WQOE_VERSION', '1.0.0' );
define( 'WQOE_PATH', plugin_dir_path( __FILE__ ) );
define( 'WQOE_URL', plugin_dir_url( __FILE__ ) );
define( 'WQOE_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check if WooCommerce is active and show an admin notice if not.
 */
function wqoe_check_woocommerce() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wqoe_missing_woocommerce_notice' );
		return false;
	}
	return true;
}

/**
 * Admin notice when WooCommerce is not active.
 */
function wqoe_missing_woocommerce_notice() {
	?>
	<div class="notice notice-error">
		<p>
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: %s: WooCommerce plugin link */
					__( '<strong>WooCommerce Quick Order Editor</strong> requires %s to be installed and active.', 'quick-order-editor-for-woo' ),
					'<a href="https://woocommerce.com/" target="_blank">WooCommerce</a>'
				)
			);
			?>
		</p>
	</div>
	<?php
}

// Translations are loaded automatically by WordPress 4.6+ when the plugin
// is hosted on WordPress.org. No manual load_plugin_textdomain() needed.

/**
 * Initialise the plugin after all plugins are loaded.
 * This ensures WooCommerce is available before we proceed.
 */
function wqoe_init() {
	if ( ! wqoe_check_woocommerce() ) {
		return;
	}

	// Require class files.
	require_once WQOE_PATH . 'includes/class-plugin.php';
	require_once WQOE_PATH . 'includes/class-admin.php';
	require_once WQOE_PATH . 'includes/class-ajax.php';

	// Boot the plugin.
	WQOE_Plugin::instance();
}
add_action( 'plugins_loaded', 'wqoe_init' );

/**
 * Declare compatibility with WooCommerce HPOS (High-Performance Order Storage).
 */
function wqoe_declare_hpos_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);
	}
}
add_action( 'before_woocommerce_init', 'wqoe_declare_hpos_compatibility' );
