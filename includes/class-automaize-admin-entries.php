<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Ensure the necessary WordPress core file is included for WP_List_Table
if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once( ABSPATH . 'wp-admin/includes/class-wp-list-table.php' );
}

/**
 * Class Automaize_Admin_Entries
 *
 * Handles the main entries management page, using WP_List_Table for display.
 */
class Automaize_Admin_Entries {

    private static $instance = null;
    private $list_table;

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Actions are processed in init_list_table() via the load-{page} hook,
        // which is the canonical WordPress pattern for WP_List_Table bulk actions.
    }

    /**
     * Initializes the list table and processes any pending bulk/row actions.
     * Called via the load-{page} hook — fires before page output, allowing redirects.
     */
    public function init_list_table() {
        $this->list_table = new Automaize_Entries_List_Table();
        $this->handle_current_action(); // process & redirect before any output

        // The list form is submitted via GET (so search terms survive pagination). Like
        // edit-comments.php, strip the nonce/referer fields it adds to the URL when only
        // searching or filtering.
        if ( ! empty( $_GET['_wp_http_referer'] ) && isset( $_SERVER['REQUEST_URI'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            wp_safe_redirect( remove_query_arg( array( '_wp_http_referer', '_wpnonce', 'action', 'action2' ), esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) );
            exit;
        }

        $this->list_table->prepare_items();
    }

    /**
     * Renders the entries page — either the list view or the editor for a single entry.
     */
    public function display_entries_page() {
        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view switch only.

        if ( $action === 'edit' ) {
            $this->display_editor_page();
            return;
        }

        ?>
        <div class="wrap automaize-gb-wrap">
            <h1><?php esc_html_e( 'Guestbook Entries', 'automaize-guestbook' ); ?></h1>

            <?php
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display of a status notice only.
            if ( isset( $_GET['automaize_updated'] ) ) {
                $updated = sanitize_key( wp_unslash( $_GET['automaize_updated'] ) );
                $count   = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 1;
                // phpcs:enable
                $msgs    = array(
                    /* translators: %d: number of entries */
                    'approve' => sprintf( _n( '%d entry approved.', '%d entries approved.', $count, 'automaize-guestbook' ), $count ),
                    /* translators: %d: number of entries */
                    'spam'    => sprintf( _n( '%d entry marked as spam.', '%d entries marked as spam.', $count, 'automaize-guestbook' ), $count ),
                    /* translators: %d: number of entries */
                    'unspam'  => sprintf( _n( '%d entry marked as not spam.', '%d entries marked as not spam.', $count, 'automaize-guestbook' ), $count ),
                    /* translators: %d: number of entries */
                    'trash'   => sprintf( _n( '%d entry moved to trash.', '%d entries moved to trash.', $count, 'automaize-guestbook' ), $count ),
                    /* translators: %d: number of entries */
                    'restore' => sprintf( _n( '%d entry restored from trash.', '%d entries restored from trash.', $count, 'automaize-guestbook' ), $count ),
                    /* translators: %d: number of entries */
                    'delete'  => sprintf( _n( '%d entry permanently deleted.', '%d entries permanently deleted.', $count, 'automaize-guestbook' ), $count ),
                );
                if ( isset( $msgs[ $updated ] ) ) {
                    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msgs[ $updated ] ) . '</p></div>';
                }
            }
            ?>

            <?php $this->list_table->views(); ?>

            <form method="get">
                <input type="hidden" name="page" value="automaize-guestbook" />
                <input type="hidden" name="status" value="<?php echo esc_attr( $this->list_table->get_current_view() ); ?>" />
                <?php $this->list_table->search_box( __( 'Search Entries', 'automaize-guestbook' ), 'automaize-gb-search' ); ?>
                <?php $this->list_table->display(); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Renders the editor page for a single entry (edit + admin reply).
     */
    private function display_editor_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'automaize-guestbook' ) );
        }

        $entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the save is nonce-checked in handle_editor_save().
        $entry    = Automaize_Entry_Helper::get_entry( $entry_id );

        if ( ! $entry ) {
            wp_die( esc_html__( 'Entry not found.', 'automaize-guestbook' ) );
        }

        if ( isset( $_POST['automaize_gb_save_entry'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified in handle_editor_save().
            $entry = $this->handle_editor_save( $entry );
            add_settings_error( 'automaize-gb-editor', 'entry_saved', __( 'Entry updated successfully.', 'automaize-guestbook' ), 'success' );
        }

        ?>
        <div class="wrap automaize-gb-wrap">
            <h1><?php esc_html_e( 'Edit Guestbook Entry', 'automaize-guestbook' ); ?></h1>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=automaize-guestbook' ) ); ?>">&laquo; <?php esc_html_e( 'Back to all entries', 'automaize-guestbook' ); ?></a>

            <?php settings_errors( 'automaize-gb-editor' ); ?>

            <form method="post" action="">
                <?php wp_nonce_field( 'automaize_gb_save_editor_entry', 'automaize_gb_editor_nonce' ); ?>
                <input type="hidden" name="entry_id" value="<?php echo absint( $entry->entry_id ); ?>" />
                <input type="hidden" name="automaize_gb_save_entry" value="1" />

                <div id="poststuff">
                    <div id="post-body" class="metabox-holder columns-2">
                        <div id="post-body-content" style="position: relative;">
                            <div id="titlediv">
                                <div id="titlewrap">
                                    <label class="screen-reader-text" for="author_name"><?php esc_html_e( 'Author Name', 'automaize-guestbook' ); ?></label>
                                    <input type="text" name="author_name" size="30" value="<?php echo esc_attr( $entry->author_name ); ?>" id="author_name" autocomplete="off" />
                                </div>
                            </div>

                            <?php if ( ! empty( $entry->image_url ) ) : ?>
                            <div class="postbox">
                                <h2 class="hndle"><span><?php esc_html_e( 'Uploaded Image', 'automaize-guestbook' ); ?></span></h2>
                                <div class="inside">
                                    <img src="<?php echo esc_url( $entry->image_url ); ?>" style="max-width: 100%; height: auto;" alt="<?php esc_attr_e( 'Entry Image', 'automaize-guestbook' ); ?>" />
                                </div>
                            </div>
                            <?php endif; ?>

                            <div class="postbox">
                                <h2 class="hndle"><span><?php esc_html_e( 'Entry Content', 'automaize-guestbook' ); ?></span></h2>
                                <div class="inside">
                                    <textarea name="entry_content" rows="10" class="large-text"><?php echo esc_textarea( $entry->entry_content ); ?></textarea>
                                </div>
                            </div>

                            <div class="postbox">
                                <h2 class="hndle"><span><?php esc_html_e( 'Admin Reply', 'automaize-guestbook' ); ?></span></h2>
                                <div class="inside">
                                    <textarea name="admin_reply" rows="5" class="large-text"><?php echo esc_textarea( $entry->admin_reply ); ?></textarea>
                                    <p class="description"><?php esc_html_e( 'Your reply will be displayed below the entry on the frontend.', 'automaize-guestbook' ); ?></p>
                                </div>
                            </div>
                        </div>

                        <div id="postbox-container-1" class="postbox-container">
                            <div class="postbox">
                                <h2 class="hndle"><span><?php esc_html_e( 'Entry Status', 'automaize-guestbook' ); ?></span></h2>
                                <div class="inside">
                                    <p><strong><?php esc_html_e( 'Status:', 'automaize-guestbook' ); ?></strong></p>
                                    <?php
                                    // Spam/trash are stored as flags (see handle_current_action()), so derive the effective status from them.
                                    if ( (int) $entry->is_trash ) {
                                        $current_status = 'trash';
                                    } elseif ( (int) $entry->is_spam ) {
                                        $current_status = 'spam';
                                    } else {
                                        $current_status = ( $entry->entry_status === 'approved' ) ? 'approved' : 'pending';
                                    }
                                    ?>
                                    <select name="entry_status">
                                        <option value="pending"  <?php selected( $current_status, 'pending' ); ?>><?php esc_html_e( 'Pending', 'automaize-guestbook' ); ?></option>
                                        <option value="approved" <?php selected( $current_status, 'approved' ); ?>><?php esc_html_e( 'Approved', 'automaize-guestbook' ); ?></option>
                                        <option value="spam"     <?php selected( $current_status, 'spam' ); ?>><?php esc_html_e( 'Spam', 'automaize-guestbook' ); ?></option>
                                        <option value="trash"    <?php selected( $current_status, 'trash' ); ?>><?php esc_html_e( 'Trash', 'automaize-guestbook' ); ?></option>
                                    </select>

                                    <p><strong><?php esc_html_e( 'Guestbook ID:', 'automaize-guestbook' ); ?></strong></p>
                                    <input type="number" name="book_id" value="<?php echo absint( $entry->book_id ); ?>" min="1" style="width: 80px;" />
                                    <p class="description"><?php esc_html_e( 'For Multiple Guestbooks.', 'automaize-guestbook' ); ?></p>
                                </div>
                            </div>
                            <div class="submitbox">
                                <?php submit_button( __( 'Update Entry', 'automaize-guestbook' ), 'primary', 'submit', false ); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <?php
    }

    /**
     * Saves changes made on the entry editor page.
     */
    private function handle_editor_save( $entry ) {
        if ( ! isset( $_POST['automaize_gb_editor_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['automaize_gb_editor_nonce'] ) ), 'automaize_gb_save_editor_entry' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'automaize-guestbook' ) );
        }

        $status = isset( $_POST['entry_status'] ) ? sanitize_key( wp_unslash( $_POST['entry_status'] ) ) : 'pending';
        if ( ! in_array( $status, array( 'pending', 'approved', 'spam', 'trash' ), true ) ) {
            $status = 'pending';
        }

        $entry->author_name   = isset( $_POST['author_name'] ) ? sanitize_text_field( wp_unslash( $_POST['author_name'] ) ) : $entry->author_name;
        $entry->entry_content = isset( $_POST['entry_content'] ) ? wp_kses_post( wp_unslash( $_POST['entry_content'] ) ) : $entry->entry_content;
        $entry->admin_reply   = isset( $_POST['admin_reply'] ) ? wp_kses_post( wp_unslash( $_POST['admin_reply'] ) ) : $entry->admin_reply;
        $entry->book_id       = isset( $_POST['book_id'] ) ? max( 1, absint( $_POST['book_id'] ) ) : $entry->book_id;

        // Same storage convention as the bulk actions: spam/trash are flags, entry_status stays pending.
        $entry->entry_status = ( $status === 'approved' ) ? 'approved' : 'pending';
        $entry->is_spam      = ( $status === 'spam' ) ? 1 : 0;
        $entry->is_trash     = ( $status === 'trash' ) ? 1 : 0;

        $entry->save();

        return $entry;
    }

    /**
     * Processes bulk and single-row moderation actions (Approve, Spam, Trash, Delete).
     * Runs inside init_list_table() via the load-{page} hook, before any page output.
     */
    private function handle_current_action() {
        $raw_action = $this->list_table->current_action();
        if ( ! $raw_action ) {
            return;
        }

        $action = str_replace( 'automaize_gb_', '', sanitize_key( $raw_action ) );

        if ( ! in_array( $action, array( 'approve', 'spam', 'unspam', 'trash', 'restore', 'delete' ), true ) ) {
            return;
        }

        check_admin_referer( 'bulk-entries' );

        $entry_ids = isset( $_REQUEST['entry'] ) ? array_map( 'absint', (array) $_REQUEST['entry'] ) : array();
        $fallback  = admin_url( 'admin.php?page=automaize-guestbook' );

        if ( empty( $entry_ids ) ) {
            wp_safe_redirect( wp_get_referer() ?: $fallback );
            exit;
        }

        $processed = 0;

        foreach ( $entry_ids as $entry_id ) {
            if ( $action === 'delete' ) {
                if ( Automaize_Entry_Helper::delete_entry( $entry_id ) ) {
                    $processed++;
                }
                continue;
            }

            $entry = Automaize_Entry_Helper::get_entry( $entry_id );
            if ( ! $entry ) {
                continue;
            }

            switch ( $action ) {
                case 'approve':
                    $entry->entry_status = 'approved';
                    $entry->is_spam      = 0;
                    $entry->is_trash     = 0;
                    break;
                case 'spam':
                    $entry->entry_status = 'pending';
                    $entry->is_spam      = 1;
                    $entry->is_trash     = 0;
                    break;
                case 'unspam':
                    $entry->entry_status = 'pending';
                    $entry->is_spam      = 0;
                    break;
                case 'trash':
                    $entry->entry_status = 'pending';
                    $entry->is_spam      = 0;
                    $entry->is_trash     = 1;
                    break;
                case 'restore':
                    // Back to the moderation queue; approval stays an explicit decision.
                    $entry->entry_status = 'pending';
                    $entry->is_trash     = 0;
                    break;
            }

            if ( $entry->save() ) {
                $processed++;
            }
        }

        $base     = remove_query_arg( array( 'action', 'action2', 'entry', '_wpnonce', '_wp_http_referer', 'automaize_updated', 'count' ), wp_get_referer() ?: $fallback );
        $sendback = add_query_arg( array( 'automaize_updated' => $action, 'count' => $processed ), $base );
        wp_safe_redirect( $sendback );
        exit;
    }
}


/**
 * Extends WP_List_Table to display guestbook entries.
 */
class Automaize_Entries_List_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct( array(
            'singular' => 'entry',
            'plural'   => 'entries',
            'ajax'     => false,
        ) );
    }

    /**
     * Define columns for the table.
     */
    public function get_columns() {
        return array(
            'cb'      => '<input type="checkbox" />',
            'author'  => __( 'Author', 'automaize-guestbook' ),
            'message' => __( 'Message & Reply', 'automaize-guestbook' ),
            'image'   => __( 'Image', 'automaize-guestbook' ),
            'book'    => __( 'Guestbook ID', 'automaize-guestbook' ),
            'status'  => __( 'Status', 'automaize-guestbook' ),
            'date'    => __( 'Date Submitted', 'automaize-guestbook' ),
        );
    }

    /**
     * Define sortable columns.
     */
    public function get_sortable_columns() {
        return array(
            'author' => array( 'author_name', false ),
            'date'   => array( 'entry_date', true ),
        );
    }

    /**
     * Define bulk actions.
     */
    public function get_bulk_actions() {
        switch ( $this->get_current_view() ) {
            case 'trash':
                return array(
                    'automaize_gb_restore' => __( 'Restore', 'automaize-guestbook' ),
                    'automaize_gb_delete'  => __( 'Permanently Delete', 'automaize-guestbook' ),
                );
            case 'spam':
                return array(
                    'automaize_gb_unspam' => __( 'Not Spam', 'automaize-guestbook' ),
                    'automaize_gb_trash'  => __( 'Move to Trash', 'automaize-guestbook' ),
                    'automaize_gb_delete' => __( 'Permanently Delete', 'automaize-guestbook' ),
                );
            default:
                return array(
                    'automaize_gb_approve' => __( 'Approve', 'automaize-guestbook' ),
                    'automaize_gb_spam'    => __( 'Mark as Spam', 'automaize-guestbook' ),
                    'automaize_gb_trash'   => __( 'Move to Trash', 'automaize-guestbook' ),
                    'automaize_gb_delete'  => __( 'Permanently Delete', 'automaize-guestbook' ),
                );
        }
    }

    /**
     * Fetches entries from the database and sets up pagination.
     */
    public function prepare_items() {
        $per_page     = 20;
        $current_page = $this->get_pagenum();
        $current_view = $this->get_current_view();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
        $search       = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';

        $query_args = array(
            'status'   => $current_view,
            'per_page' => $per_page,
            'offset'   => ( $current_page - 1 ) * $per_page,
            'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'entry_date',
            'order'    => isset( $_GET['order'] )   ? sanitize_key( wp_unslash( $_GET['order'] ) )   : 'DESC',
            'search'   => $search,
        );
        // phpcs:enable

        $this->items = Automaize_Entry_Helper::get_entries( $query_args );

        $total_items = Automaize_Entry_Helper::get_entry_count( array(
            'status' => $current_view,
            'search' => $search,
        ) );

        $this->set_pagination_args( array(
            'total_items' => $total_items,
            'per_page'    => $per_page,
            'total_pages' => ceil( $total_items / $per_page ),
        ) );
    }

    /**
     * Defines the available status filter views with real counts.
     */
    public function get_views() {
        $views    = array();
        $base_url = admin_url( 'admin.php?page=automaize-guestbook' );
        $current  = $this->get_current_view();

        $statuses = array(
            'all'      => __( 'All', 'automaize-guestbook' ),
            'pending'  => __( 'Pending', 'automaize-guestbook' ),
            'approved' => __( 'Approved', 'automaize-guestbook' ),
            'spam'     => __( 'Spam', 'automaize-guestbook' ),
            'trash'    => __( 'Trash', 'automaize-guestbook' ),
        );

        foreach ( $statuses as $status => $label ) {
            $count = Automaize_Entry_Helper::get_entry_count( array( 'status' => $status ) );

            // Always show 'all', 'pending', and the currently active view.
            // Hide other empty views to keep the UI clean.
            if ( $count === 0 && ! in_array( $status, array( 'all', 'pending', $current ), true ) ) {
                continue;
            }

            $url = add_query_arg( 'status', $status, $base_url );

            $views[ $status ] = sprintf(
                '<a href="%s"%s>%s <span class="count">(%s)</span></a>',
                esc_url( $url ),
                ( $current === $status ? ' class="current"' : '' ),
                esc_html( $label ),
                number_format_i18n( $count )
            );
        }

        return $views;
    }

    /**
     * Checkbox column.
     */
    public function column_cb( $item ) {
        return sprintf(
            '<input type="checkbox" name="%1$s[]" value="%2$s" />',
            $this->_args['singular'],
            esc_attr( $item->entry_id )
        );
    }

    /**
     * Defines the primary column so row actions (hover links) render correctly.
     */
    protected function get_primary_column_name() {
        return 'author';
    }

    /**
     * Author column with context-aware row actions.
     * The Approve action is always visible (not hover-dependent).
     */
    public function column_author( $item ) {
        $output  = '<strong>' . esc_html( $item->author_name ) . '</strong>';
        $output .= '<br><a href="mailto:' . esc_attr( $item->author_email ) . '">' . esc_html( $item->author_email ) . '</a>';

        $is_spam  = (int) $item->is_spam;
        $is_trash = (int) $item->is_trash;

        // Approve button — always visible, not hover-dependent
        if ( $item->entry_status !== 'approved' && ! $is_spam && ! $is_trash ) {
            $output .= '<br><a href="' . esc_url( $this->get_moderation_link( $item->entry_id, 'approve' ) ) . '" style="display:inline-block;margin-top:4px;padding:1px 8px;background:#00a32a;color:#fff;border-radius:3px;text-decoration:none;font-size:11px;">' . esc_html__( 'Approve', 'automaize-guestbook' ) . '</a>';
        }

        $edit_link = add_query_arg( array(
            'page'     => 'automaize-guestbook',
            'action'   => 'edit',
            'entry_id' => absint( $item->entry_id ),
        ), admin_url( 'admin.php' ) );

        $actions = array(
            'edit' => sprintf( '<a href="%s">%s</a>', esc_url( $edit_link ), esc_html__( 'Edit/Reply', 'automaize-guestbook' ) ),
        );

        if ( $is_trash ) {
            $actions['restore'] = sprintf( '<a href="%s">%s</a>', esc_url( $this->get_moderation_link( $item->entry_id, 'restore' ) ), esc_html__( 'Restore', 'automaize-guestbook' ) );
            $actions['delete']  = sprintf( '<a href="%s" class="submitdelete">%s</a>', esc_url( $this->get_moderation_link( $item->entry_id, 'delete' ) ), esc_html__( 'Delete permanently', 'automaize-guestbook' ) );
        } else {
            if ( $is_spam ) {
                $actions['unspam'] = sprintf( '<a href="%s">%s</a>', esc_url( $this->get_moderation_link( $item->entry_id, 'unspam' ) ), esc_html__( 'Not Spam', 'automaize-guestbook' ) );
            } else {
                $actions['spam'] = sprintf( '<a href="%s" class="spam">%s</a>', esc_url( $this->get_moderation_link( $item->entry_id, 'spam' ) ), esc_html__( 'Spam', 'automaize-guestbook' ) );
            }
            $actions['trash'] = sprintf( '<a href="%s" class="submitdelete">%s</a>', esc_url( $this->get_moderation_link( $item->entry_id, 'trash' ) ), esc_html__( 'Trash', 'automaize-guestbook' ) );
        }

        return $output . $this->row_actions( $actions );
    }

    /**
     * Message column with admin reply preview.
     */
    public function column_message( $item ) {
        $output = '<div>' . wp_trim_words( wp_kses_post( $item->entry_content ), 30 ) . '</div>';

        if ( ! empty( $item->admin_reply ) ) {
            $output .= '<div style="margin-top:5px;padding:5px;border-left:3px solid #007cba;background:#f3f3f3;">';
            $output .= '<strong>' . esc_html__( 'Admin Reply:', 'automaize-guestbook' ) . '</strong> ' . wp_kses_post( $item->admin_reply );
            $output .= '</div>';
        }

        return $output;
    }

    /**
     * Image column — shows thumbnail or "–" so upload status is always visible.
     */
    public function column_image( $item ) {
        if ( ! empty( $item->image_url ) ) {
            return '<a href="' . esc_url( $item->image_url ) . '" target="_blank">'
                 . '<img src="' . esc_url( $item->image_url ) . '" style="max-height:60px;width:auto;border:1px solid #ddd;" />'
                 . '</a>';
        }
        return '<span style="color:#999;">&#8211;</span>';
    }

    /**
     * Default column handler.
     */
    public function column_default( $item, $column_name ) {
        switch ( $column_name ) {
            case 'book':
                return absint( $item->book_id );
            case 'status':
                if ( (int) $item->is_trash ) {
                    return '<span style="color:#999;">' . esc_html__( 'Trash', 'automaize-guestbook' ) . '</span>';
                } elseif ( (int) $item->is_spam ) {
                    return '<span style="color:#d63638;">' . esc_html__( 'Spam', 'automaize-guestbook' ) . '</span>';
                } elseif ( $item->entry_status === 'approved' ) {
                    return '<span style="color:#00a32a;">' . esc_html__( 'Approved', 'automaize-guestbook' ) . '</span>';
                }
                return '<span style="color:#996800;">' . esc_html__( 'Pending', 'automaize-guestbook' ) . '</span>';
            case 'date':
                return esc_html( mysql2date( get_option( 'date_format' ), $item->entry_date ) );
            default:
                return '';
        }
    }

    /**
     * Determines the current status view from the URL.
     * Defaults to 'approved' when no status param is present (e.g. sidebar menu click).
     */
    public function get_current_view() {
        $valid  = array( 'all', 'pending', 'approved', 'spam', 'trash' );
        $status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'approved'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view filter only.
        return in_array( $status, $valid, true ) ? $status : 'approved';
    }

    /**
     * Builds a secure single-entry moderation link.
     */
    private function get_moderation_link( $entry_id, $action ) {
        return wp_nonce_url(
            admin_url( 'admin.php?page=automaize-guestbook&action=automaize_gb_' . $action . '&entry=' . absint( $entry_id ) ),
            'bulk-entries'
        );
    }
}
