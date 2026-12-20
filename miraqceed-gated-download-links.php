<?php
/**
 * Plugin Name:       Miraqceed Gated Download Links for Contact Form 7
 * Description:       Send a time-limited download link to people who submit a Contact Form 7 form, and keep a record of each request.
 * Version:           0.3.5
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Requires Plugins:  contact-form-7
 * Author:            Miraqceed
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       miraqceed-gated-download-links
 * Domain Path:       /languages
 *
 * 資料請求ダウンロード for Contact Form 7
 */

defined( 'ABSPATH' ) || exit;

define( 'GDLINKS_VERSION', '0.3.5' );
define( 'GDLINKS_FILE', __FILE__ );
define( 'GDLINKS_DIR', plugin_dir_path( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'GatedDownloadLinks\\';
		if ( strpos( $class, $prefix ) !== 0 ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$path     = GDLINKS_DIR . 'includes/' . $relative . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'GatedDownloadLinks\\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'GatedDownloadLinks\\Install', 'deactivate' ) );

// do_action() passes '' as the first argument, which would be read as false by boot( ?bool ).
add_action(
	'plugins_loaded',
	static function () {
		\GatedDownloadLinks\Plugin::boot();
	}
);
