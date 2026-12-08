<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Entry_Helper
 *
 * Provides static helper methods for fetching and counting Automaize_Entry objects.
 * Handles query construction based on various filters (status, book_id, etc.).
 */
class Automaize_Entry_Helper {

    /**
     * Retrieves a single entry by its ID.
     *
     * @param int $entry_id The ID of the entry to retrieve.
     * @return Automaize_Entry|null The entry object on success, or null if not found.
     */
    public static function get_entry( $entry_id ) {
        global $wpdb;
        $table = Automaize_DB::get_instance()->get_table_name();
        $entry_id = absint( $entry_id );

        if ( $entry_id === 0 ) {
            return null;
        }

        $data = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id = %d', $table, $entry_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.

        if ( $data ) {
            return new Automaize_Entry( $data );
        }
        return null;
    }

    /**
     * Retrieves multiple entries based on given arguments.
     *
     * @param array $args Query arguments.
     * @return Automaize_Entry[] Array of entry objects.
     */
    public static function get_entries( $args = array() ) {
        global $wpdb;
        $table = Automaize_DB::get_instance()->get_table_name();

        $defaults = array(
            'status'   => 'all',
            'book_id'  => 0,
            'per_page' => 20,
            'offset'   => 0,
            'orderby'  => 'entry_date',
            'order'    => 'DESC',
            'search'   => '',
        );
        $args = wp_parse_args( $args, $defaults );

        $where_clauses = self::build_where_clauses( $args );

        $orderby = sanitize_key( $args['orderby'] );
        $order   = strtoupper( sanitize_key( $args['order'] ) ) === 'ASC' ? 'ASC' : 'DESC';
        $limit   = max( 1, absint( $args['per_page'] ) );
        $offset  = absint( $args['offset'] );

        $valid_orderby = array( 'entry_date', 'author_name', 'book_id' );
        if ( ! in_array( $orderby, $valid_orderby, true ) ) {
            $orderby = 'entry_date';
        }

        // $where_clauses is assembled from $wpdb->prepare() fragments in build_where_clauses();
        // $orderby and $order are whitelisted above.
        $sql = $wpdb->prepare( 'SELECT * FROM %i WHERE 1=1', $table )
            . $where_clauses
            . " ORDER BY $orderby $order"
            . $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $offset );

        $results = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- see above.
        $entries = array();

        if ( $results ) {
            foreach ( $results as $data ) {
                $entries[] = new Automaize_Entry( $data );
            }
        }

        return $entries;
    }

    /**
     * Counts the total number of entries based on given arguments.
     *
     * @param array $args Query arguments for filtering.
     * @return int Total number of entries.
     */
    public static function get_entry_count( $args = array() ) {
        global $wpdb;
        $table = Automaize_DB::get_instance()->get_table_name();

        $defaults = array(
            'status'  => 'all',
            'book_id' => 0,
            'search'  => '',
        );
        $args = wp_parse_args( $args, $defaults );

        $where_clauses = self::build_where_clauses( $args );

        // $where_clauses is assembled from $wpdb->prepare() fragments in build_where_clauses().
        $sql = $wpdb->prepare( 'SELECT COUNT(entry_id) FROM %i WHERE 1=1', $table ) . $where_clauses;

        return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- see above.
    }

    /**
     * Permanently deletes an entry from the database.
     *
     * @param int $entry_id The ID of the entry to delete.
     * @return int|false Number of rows deleted, or false on failure.
     */
    public static function delete_entry( $entry_id ) {
        global $wpdb;
        $table = Automaize_DB::get_instance()->get_table_name();

        // Also remove the entry's image from the Media Library, if it is an attachment.
        $entry = self::get_entry( $entry_id );
        if ( $entry && ! empty( $entry->image_url ) ) {
            $attachment_id = attachment_url_to_postid( $entry->image_url );
            if ( $attachment_id ) {
                wp_delete_attachment( $attachment_id, true );
            }
        }

        return $wpdb->delete( $table, array( 'entry_id' => absint( $entry_id ) ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
    }

    /**
     * Builds the WHERE clauses for both get_entries and get_entry_count.
     *
     * @param array $args Query arguments.
     * @return string SQL WHERE clause snippet.
     */
    private static function build_where_clauses( $args ) {
        global $wpdb;
        $where = '';

        switch ( sanitize_key( $args['status'] ) ) {
            case 'pending':
                $where .= " AND entry_status = 'pending' AND is_spam = 0 AND is_trash = 0";
                break;
            case 'approved':
                $where .= " AND entry_status = 'approved' AND is_spam = 0 AND is_trash = 0";
                break;
            case 'spam':
                $where .= " AND is_spam = 1 AND is_trash = 0";
                break;
            case 'trash':
                $where .= " AND is_trash = 1";
                break;
            case 'all':
            default:
                // 'all' in admin shows everything; frontend explicitly requests 'approved'
                break;
        }

        if ( absint( $args['book_id'] ) > 0 ) {
            $where .= $wpdb->prepare( " AND book_id = %d", absint( $args['book_id'] ) );
        }

        if ( ! empty( $args['search'] ) ) {
            $search_term = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $where .= $wpdb->prepare(
                " AND ( author_name LIKE %s OR author_email LIKE %s OR entry_content LIKE %s OR admin_reply LIKE %s OR author_ip LIKE %s )",
                $search_term, $search_term, $search_term, $search_term, $search_term
            );
        }

        return apply_filters( 'automaize_gb_entry_helper_where_clauses', $where, $args );
    }
}
