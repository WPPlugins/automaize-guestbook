<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Admin
 *
 * Handles all backend functionalities: menus, settings, dashboard widget, etc.
 */
class Automaize_Admin {

    private static $instance = null;
    private $page_slugs = array();

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'wp_dashboard_setup', array( $this, 'add_dashboard_widget' ) );
        add_action( 'admin_notices', array( $this, 'display_db_error_notice' ) );

        $this->load_admin_files();
    }

    /**
     * Includes all necessary admin files and eagerly instantiates classes
     * that need to register admin_init hooks.
     *
     * IMPORTANT: This runs during the 'init' hook (via Automaize_Guestbook::init()),
     * which fires BEFORE 'admin_init'. Calling get_instance() here ensures all
     * admin_action_* and admin_init hooks are registered in time.
     */
    private function load_admin_files() {
        require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-admin-entries.php';
        require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-admin-import.php';
        require_once AUTOMAIZE_GB_INC_DIR . 'class-automaize-admin-import-gwolle.php';

        // Eagerly instantiate so their admin_init/admin_action hooks are registered on time.
        Automaize_Admin_Entries::get_instance();
        Automaize_Admin_Import::get_instance();
        Automaize_Admin_Import_Gwolle::get_instance();
    }

    /**
     * Adds the main and submenu pages to the WordPress admin.
     */
    public function add_admin_menu() {
        $this->page_slugs['main'] = add_menu_page(
            __( 'Guestbook & Testimonials', 'automaize-guestbook' ),
            __( 'Guestbook', 'automaize-guestbook' ),
            'manage_options',
            'automaize-guestbook',
            array( Automaize_Admin_Entries::get_instance(), 'display_entries_page' ),
            'dashicons-testimonial',
            30
        );

        $this->page_slugs['entries'] = add_submenu_page(
            'automaize-guestbook',
            __( 'Guestbook Entries', 'automaize-guestbook' ),
            __( 'Entries', 'automaize-guestbook' ),
            'manage_options',
            'automaize-guestbook',
            array( Automaize_Admin_Entries::get_instance(), 'display_entries_page' )
        );

        $this->page_slugs['import'] = add_submenu_page(
            'automaize-guestbook',
            __( 'Import Entries', 'automaize-guestbook' ),
            __( 'Import', 'automaize-guestbook' ),
            'manage_options',
            'automaize-gb-import',
            array( Automaize_Admin_Import::get_instance(), 'display_import_page' )
        );

        $this->page_slugs['settings'] = add_submenu_page(
            'automaize-guestbook',
            __( 'Guestbook Settings', 'automaize-guestbook' ),
            __( 'Settings', 'automaize-guestbook' ),
            'manage_options',
            'automaize-gb-settings',
            array( Automaize_Admin_Settings::get_instance(), 'display_settings_page' )
        );

        add_action( 'load-' . $this->page_slugs['main'], array( Automaize_Admin_Entries::get_instance(), 'init_list_table' ) );
    }

    /**
     * Enqueues admin scripts and styles only on our plugin pages.
     */
    public function enqueue_admin_assets( $hook ) {
        if ( ! in_array( $hook, $this->page_slugs, true ) ) {
            return;
        }

        wp_enqueue_style(
            'automaize-gb-admin-style',
            AUTOMAIZE_GB_ASSETS_URL . 'css/automaize-gb-admin.css',
            array(),
            AUTOMAIZE_GB_VERSION
        );
    }

    /**
     * Tells administrators when the entries table could not be created,
     * instead of letting the plugin fail on missing-table database errors.
     */
    public function display_db_error_notice() {
        $error = get_option( 'automaize_gb_db_error' );
        if ( ! $error || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Automaize Guestbook:', 'automaize-guestbook' ) . '</strong> ';
        esc_html_e( 'The database table for guestbook entries could not be created, so the guestbook will not work. Please check that the database user is allowed to create tables, then deactivate and reactivate the plugin.', 'automaize-guestbook' );
        if ( 'unknown' !== $error ) {
            echo '<br /><code>' . esc_html( $error ) . '</code>';
        }
        echo '</p></div>';
    }

    /**
     * Adds the Dashboard Widget.
     */
    public function add_dashboard_widget() {
        // Same capability as the Guestbook menu - users who can't moderate shouldn't see the widget.
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // The entries table is missing - display_db_error_notice() explains why.
        if ( get_option( 'automaize_gb_db_error' ) ) {
            return;
        }

        wp_add_dashboard_widget(
            'automaize_gb_dashboard_widget',
            __( 'Guestbook Entries Awaiting Moderation', 'automaize-guestbook' ),
            array( $this, 'display_dashboard_widget' )
        );
    }

    /**
     * Renders the Dashboard Widget content: the latest pending entries.
     */
    public function display_dashboard_widget() {
        $pending_count = Automaize_Entry_Helper::get_entry_count( array( 'status' => 'pending' ) );
        $entries       = Automaize_Entry_Helper::get_entries( array(
            'status'   => 'pending',
            'per_page' => 5,
        ) );

        if ( empty( $entries ) ) {
            echo '<p>' . esc_html__( 'No entries are awaiting moderation.', 'automaize-guestbook' ) . '</p>';
        } else {
            echo '<p>' . esc_html( sprintf(
                /* translators: %d: number of pending entries */
                _n( '%d entry is awaiting moderation.', '%d entries are awaiting moderation.', $pending_count, 'automaize-guestbook' ),
                $pending_count
            ) ) . '</p>';

            echo '<ul class="automaize-gb-dashboard-list">';
            foreach ( $entries as $entry ) {
                $edit_link = add_query_arg( array(
                    'page'     => 'automaize-guestbook',
                    'action'   => 'edit',
                    'entry_id' => absint( $entry->entry_id ),
                ), admin_url( 'admin.php' ) );

                echo '<li>';
                echo '<a href="' . esc_url( $edit_link ) . '"><strong>' . esc_html( $entry->author_name ) . '</strong></a>';
                echo ' <span class="automaize-gb-dashboard-date">' . esc_html( mysql2date( get_option( 'date_format' ), $entry->entry_date ) ) . '</span>';
                echo '<br />' . esc_html( wp_trim_words( wp_strip_all_tags( $entry->entry_content ), 15 ) );
                echo '</li>';
            }
            echo '</ul>';
        }

        echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=automaize-guestbook&status=pending' ) ) . '" class="button button-primary">' . esc_html__( 'Manage All Entries', 'automaize-guestbook' ) . '</a></p>';
    }
}
