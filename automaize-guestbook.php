<?php
/**
 * Plugin Name: Automaize Guestbook and Testimonials
 * Description: A feature-rich guestbook and testimonials plugin for WordPress, supporting CSV import, anti-spam, and image uploads.
 * Version:     1.2.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author:      Automaize
 * Author URI:  https://automaize.app
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: automaize-guestbook
 * Domain Path: /languages
 */

// Exit if accessed directly (Security check)
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Define Plugin Constants
 */
define( 'AUTOMAIZE_GB_VERSION', '1.2.1' );
define( 'AUTOMAIZE_GB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AUTOMAIZE_GB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AUTOMAIZE_GB_BASENAME', plugin_basename( __FILE__ ) );
define( 'AUTOMAIZE_GB_INC_DIR', AUTOMAIZE_GB_PLUGIN_DIR . 'includes/' );
define( 'AUTOMAIZE_GB_ASSETS_URL', AUTOMAIZE_GB_PLUGIN_URL . 'assets/' );

/**
 * The Main Plugin Class
 */
if ( ! class_exists( 'Automaize_Guestbook' ) ) {

    class Automaize_Guestbook {

        private static $instance = null;

        public static function get_instance() {
            if ( is_null( self::$instance ) ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            register_activation_hook( __FILE__, array( $this, 'activate' ) );
            register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

            $this->includes();

            add_action( 'init', array( $this, 'init' ) );
        }

        private function includes() {
            // Core classes — always loaded
            require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-db.php';
            require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-entry.php';
            require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-entry-helper.php';

            // Settings class must be loaded before Frontend (provides default options)
            require_once AUTOMAIZE_GB_PLUGIN_DIR . 'admin/class-automaize-admin-settings.php';

            // Frontend class
            require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-frontend.php';

            // Admin classes (backend only)
            if ( is_admin() ) {
                require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-admin.php';
            }

            // Elementor integration — always loaded.
            // Automaize_Elementor itself extends nothing; the widget file (which extends
            // \Elementor\Widget_Base) is only require_once'd inside register_widgets(),
            // which only fires when Elementor triggers elementor/widgets/register.
            require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-elementor.php';
        }

        public function init() {
            // Run DB migrations when the plugin version changes (after a failure,
            // retry at most once an hour; the admin sees a notice meanwhile).
            if ( get_option( 'automaize_gb_db_version' ) !== AUTOMAIZE_GB_VERSION && ! get_transient( 'automaize_gb_db_retry' ) ) {
                Automaize_DB::get_instance()->create_tables();
            }

            Automaize_Frontend::get_instance();

            if ( is_admin() ) {
                Automaize_Admin::get_instance();
            }

            Automaize_Elementor::get_instance();
        }

        public function activate() {
            if ( ! class_exists( 'Automaize_DB' ) ) {
                require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-db.php';
            }
            Automaize_DB::get_instance()->create_tables();
        }

        public function deactivate() {
            // Cleanup tasks (delete options, stop cron jobs, etc.)
        }
    }
}

/**
 * Start the Plugin
 */
Automaize_Guestbook::get_instance();
