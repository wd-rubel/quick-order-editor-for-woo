<?php
/**
 * Plugin Name:       OrderClix - Easy order editor For WooCommerce
 * Plugin URI:        https://arsyntax.com
 * Description:       Edit WooCommerce order details directly from the orders list without opening the full order edit screen.
 * Version:           1.0.0
 * Author:            ARsyntax
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       orderclix
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.0
 *
 * @package OrderClix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'OCLXOEW_VERSION', '1.0.0' );
define( 'OCLXOEW_PATH', plugin_dir_path( __FILE__ ) );
define( 'OCLXOEW_URL', plugin_dir_url( __FILE__ ) );
define( 'OCLXOEW_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check if WooCommerce is active and show an admin notice if not.
 */
function oclxoew_check_woocommerce() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'oclxoew_missing_woocommerce_notice' );
		return false;
	}
	return true;
}

/**
 * Admin notice when WooCommerce is not active.
 */
function oclxoew_missing_woocommerce_notice() {
	?>
	<div class="notice notice-error">
		<p>
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: %s: WooCommerce plugin link */
					__( '<strong>WooCommerce Quick Order Editor</strong> requires %s to be installed and active.', 'orderclix' ),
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
// Initialize the plugin
function orderclix_init_tracker() {

    if ( ! class_exists( 'Appsero\Client' ) ) {
        require_once OCLXOEW_PATH . 'includes/opt-in/Client.php';
    }

    $client = new Appsero\Client( '66889afa-bb32-4fbd-8f7a-ba3f0e5dd52b', 'OrderClix - Easy order editor For WooCommerce', __FILE__ );

    // Active insights
    $client->insights()->init();

}
function oclxoew_init() {
	if ( ! oclxoew_check_woocommerce() ) {
		return;
	}

	// Require class files.
	require_once OCLXOEW_PATH . 'includes/class-plugin.php';
	require_once OCLXOEW_PATH . 'includes/class-admin.php';
	require_once OCLXOEW_PATH . 'includes/class-ajax.php';

	// run tracker only admin 
	if(is_admin()){
		orderclix_init_tracker();
	}

	// Boot the plugin.
	OCLXOEW_Plugin::instance();
}
add_action( 'plugins_loaded', 'oclxoew_init' );

/**
 * Declare compatibility with WooCommerce HPOS (High-Performance Order Storage).
 */
function oclxoew_declare_hpos_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);
	}
}
add_action( 'before_woocommerce_init', 'oclxoew_declare_hpos_compatibility' );
