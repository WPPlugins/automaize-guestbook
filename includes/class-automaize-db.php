<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_DB
 *
 * Manages the database tables for Automaize Guestbook.
 * Defines the schema and creates/updates the tables.
 */
class Automaize_DB {

    private static $instance = null;
    private $table_name; // Main table for entries

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        global $wpdb;
        // Set the table name (with prefix)
        $this->table_name = $wpdb->prefix . 'automaize_gb_entries';
    }

    /**
     * Creates or updates the database table via dbDelta().
     *
     * The DB version is only recorded once the table verifiably exists, so a
     * failed dbDelta() is retried and reported instead of silently ignored.
     *
     * @return bool True if the table exists afterwards.
     */
    public function create_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $table           = $this->table_name;

        // TEXT/LONGTEXT columns get no DEFAULT clause: older MySQL versions in
        // strict mode reject one (even DEFAULT NULL). Without NOT NULL they
        // default to NULL anyway.
        $sql = "CREATE TABLE $table (
  entry_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  book_id bigint(20) unsigned NOT NULL DEFAULT 1,
  author_name tinytext NOT NULL,
  author_email varchar(100) NOT NULL DEFAULT '',
  author_website varchar(255) DEFAULT NULL,
  author_ip varchar(100) NOT NULL DEFAULT '',
  entry_content longtext NOT NULL,
  entry_date datetime NOT NULL,
  entry_status varchar(20) NOT NULL DEFAULT 'pending',
  admin_reply longtext,
  image_url text,
  is_spam tinyint(1) NOT NULL DEFAULT 0,
  is_trash tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (entry_id),
  KEY book_id (book_id),
  KEY entry_status (entry_status)
) $charset_collate;";

        // dbDelta() can echo database errors; activation must not print anything.
        $suppress = $wpdb->suppress_errors( true );
        dbDelta( $sql );
        $wpdb->suppress_errors( $suppress );

        // Read the error now: the table_exists() query below resets it.
        $db_error = $wpdb->last_error;

        if ( ! $this->table_exists() ) {
            update_option( 'automaize_gb_db_error', $db_error ? $db_error : 'unknown', false );
            // Avoid running dbDelta() on every request while the problem persists.
            set_transient( 'automaize_gb_db_retry', 1, HOUR_IN_SECONDS );
            return false;
        }

        delete_option( 'automaize_gb_db_error' );
        delete_transient( 'automaize_gb_db_retry' );
        if ( defined( 'AUTOMAIZE_GB_VERSION' ) ) {
            update_option( 'automaize_gb_db_version', AUTOMAIZE_GB_VERSION );
        }

        return true;
    }

    /**
     * Whether the entries table exists.
     *
     * @return bool
     */
    public function table_exists() {
        global $wpdb;
        $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->table_name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check for the plugin's own table.
        return $found === $this->table_name;
    }

    /**
     * Retrieves the database table name.
     * Required by Automaize_Entry and Automaize_Entry_Helper classes.
     * @return string The prefixed table name.
     */
    public function get_table_name() {
        return $this->table_name;
    }
}