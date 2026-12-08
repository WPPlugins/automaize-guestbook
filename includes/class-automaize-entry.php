<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Entry
 *
 * Handles data mapping and operations for a single Guestbook Entry.
 */
class Automaize_Entry {

    /**
     * @var array Holds the data fields for the entry, mirroring the database structure.
     */
    private $data = array();

    /**
     * Automaize_Entry constructor.
     * Initializes a new entry, optionally loading data from an existing array.
     *
     * @param array $data Optional array of entry data to initialize the object.
     */
    public function __construct( $data = array() ) {
        // Define default structure and sanitize input data
        $this->data = array_merge(
            array(
                'entry_id'        => 0,
                'book_id'         => 1, // Default book ID
                'author_name'     => '',
                'author_email'    => '',
                'author_website'  => '',
                'author_ip'       => '',
                'entry_content'   => '',
                'entry_date'      => '',
                'entry_status'    => 'pending', // 'pending', 'approved', 'spam', 'trash'
                'admin_reply'     => null,
                'image_url'       => null,
                'is_spam'         => 0,
                'is_trash'        => 0,
            ),
            $data
        );

        // Ensure date is set for new entries
        if ( empty( $this->data['entry_date'] ) ) {
            $this->set_date( current_time( 'mysql' ) );
        }
    }

    /**
     * Magic getter to retrieve data fields.
     *
     * @param string $name The field name.
     * @return mixed The field value or null.
     */
    public function __get( $name ) {
        if ( array_key_exists( $name, $this->data ) ) {
            return $this->data[ $name ];
        }
        return null;
    }
    /**
     * Magic isset -- required so empty() works on magic properties.
     * Without this, PHP treats all magic properties as not set and
     * empty($entry->prop) always returns true.
     *
     * @param string $name The field name.
     * @return bool
     */
    public function __isset( $name ) {
        return isset( $this->data[ $name ] );
    }

    /**
     * Magic setter to set data fields.
     *
     * @param string $name The field name.
     * @param mixed $value The value to set.
     */
    public function __set( $name, $value ) {
        if ( array_key_exists( $name, $this->data ) ) {
            $this->data[ $name ] = $value;
        }
    }

    /**
     * Saves the entry (inserts or updates) to the database.
     *
     * @return int|bool The entry ID on success, or false on failure.
     */
    public function save() {
        global $wpdb;
        $table = Automaize_DB::get_instance()->get_table_name();

        // Data array for insertion/update
        // Cast to string: these fields may be null, and passing null to the
        // sanitizers is deprecated as of PHP 8.1.
        $data = array(
            'book_id'        => (int) $this->book_id,
            'author_name'    => sanitize_text_field( (string) $this->author_name ),
            'author_email'   => sanitize_email( (string) $this->author_email ),
            'author_website' => esc_url_raw( (string) $this->author_website ),
            'author_ip'      => sanitize_text_field( (string) $this->author_ip ),
            'entry_content'  => wp_kses_post( (string) $this->entry_content ), // Allows basic HTML
            'entry_date'     => (string) $this->entry_date,
            'entry_status'   => sanitize_key( (string) $this->entry_status ),
            'admin_reply'    => wp_kses_post( (string) $this->admin_reply ),
            'image_url'      => esc_url_raw( (string) $this->image_url ),
            'is_spam'        => (int) $this->is_spam,
            'is_trash'       => (int) $this->is_trash,
        );

        // Format array for wpdb->insert/update
        $format = array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d' );

        if ( $this->entry_id > 0 ) {
            // Update existing entry
            $result = $wpdb->update( $table, $data, array( 'entry_id' => $this->entry_id ), $format, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
            if ( $result !== false ) {
                return $this->entry_id;
            }
        } else {
            // Insert new entry
            $result = $wpdb->insert( $table, $data, $format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
            if ( $result ) {
                $this->entry_id = $wpdb->insert_id;
                return $this->entry_id;
            }
        }
        return false;
    }

    /**
     * Sets the entry date.
     *
     * @param string $date The date string.
     */
    public function set_date( $date ) {
        $this->data['entry_date'] = $date;
    }
    
    // =================================================================
    // Public Getters for easier access and specific sanitization/formatting
    // =================================================================

    public function get_id() {
        return (int) $this->entry_id;
    }

    public function get_book_id() {
        return (int) $this->book_id;
    }

    public function get_author_name() {
        return sanitize_text_field( $this->author_name );
    }

    public function get_image_url() {
        return esc_url( $this->image_url );
    }

    public function is_approved() {
        return $this->entry_status === 'approved' && (int) $this->is_spam === 0 && (int) $this->is_trash === 0;
    }

}