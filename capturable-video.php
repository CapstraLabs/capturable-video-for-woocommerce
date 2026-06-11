<?php
/**
 * Plugin Name:       Capturable Video for WooCommerce
 * Plugin URI:        https://capturable.ai/integrations/woocommerce
 * Description:       Generate AI product placement photos and product videos for your WooCommerce catalog with Capturable. Bring your own Capturable API key — all generation runs on capturable.ai.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Capturable
 * Author URI:        https://capturable.ai
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       capturable-video
 * Domain Path:       /languages
 * WC requires at least: 8.0
 *
 * @package CapturableVideo
 */

defined( 'ABSPATH' ) || exit;

define( 'CAPTURABLE_VIDEO_VERSION', '1.0.0' );
define( 'CAPTURABLE_VIDEO_PLUGIN_FILE', __FILE__ );
define( 'CAPTURABLE_VIDEO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CAPTURABLE_VIDEO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CAPTURABLE_VIDEO_DEFAULT_API_BASE', 'https://api.capturable.ai' );

require_once CAPTURABLE_VIDEO_PLUGIN_DIR . 'includes/class-capturable-api.php';
require_once CAPTURABLE_VIDEO_PLUGIN_DIR . 'includes/class-capturable-settings.php';
require_once CAPTURABLE_VIDEO_PLUGIN_DIR . 'includes/class-capturable-jobs.php';
require_once CAPTURABLE_VIDEO_PLUGIN_DIR . 'includes/class-capturable-cron.php';
require_once CAPTURABLE_VIDEO_PLUGIN_DIR . 'includes/class-capturable-products.php';
require_once CAPTURABLE_VIDEO_PLUGIN_DIR . 'includes/class-capturable-admin.php';
require_once CAPTURABLE_VIDEO_PLUGIN_DIR . 'includes/class-capturable-shortcodes.php';

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 * The plugin never touches order storage directly.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
		}
	}
);

/**
 * Boot the plugin once all plugins are loaded so the WooCommerce check works.
 */
function capturable_video_boot() {
	load_plugin_textdomain( 'capturable-video', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	Capturable_Settings::init();
	Capturable_Cron::init();
	Capturable_Admin::init();
	Capturable_Shortcodes::init();

	if ( class_exists( 'WooCommerce' ) ) {
		Capturable_Products::init();
	} else {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-warning"><p>'
					. esc_html__( 'Capturable Video for WooCommerce requires WooCommerce to be installed and active for product features.', 'capturable-video' )
					. '</p></div>';
			}
		);
	}
}
add_action( 'plugins_loaded', 'capturable_video_boot' );

register_deactivation_hook( __FILE__, array( 'Capturable_Cron', 'clear' ) );
