<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Admin_Import_Gwolle
 *
 * Handles direct database import from Gwolle-GB plugin.
 * Reads from wp_gwolle_gb_entries and maps fields to our table format.
 *
 * Gwolle-GB field mapping:
 *   id              → (new autoincrement)
 *   author_name     → author_name
 *   author_email    → author_email
 *   author_origin   → (city, appended to entry_content if present)
 *   author_website  → author_website
 *   author_ip       → author_ip
 *   content         → entry_content
 *   datetime        → entry_date (UNIX timestamp → MySQL datetime)
 *   ischecked       → entry_status: 1='approved', 0='pending'
 *   isspam          → is_spam
 *   istrash         → is_trash
 *   admin_reply     → admin_reply
 *   book_id         → book_id
 */
class Automaize_Admin_Import_Gwolle {

    private static $instance = null;

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_init', array( $this, 'handle_gwolle_import' ) );
    }

    /**
     * Returns the Gwolle-GB entries table name or null if it doesn't exist.
     */
    private function get_gwolle_table_name() {
        global $wpdb;
        $table = $wpdb->prefix . 'gwolle_gb_entries';
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off check for another plugin's table.
        return $exists ? $table : null;
    }

    /**
     * Returns the total number of entries in the Gwolle-GB table.
     */
    private function get_gwolle_entry_count() {
        global $wpdb;
        $table = $this->get_gwolle_table_name();
        if ( ! $table ) {
            return 0;
        }
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(id) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reading another plugin's table.
    }

    /**
     * Renders the Gwolle-GB import section on the import page.
     */
    public function display_gwolle_import_section() {
        $table = $this->get_gwolle_table_name();

        echo '<hr />';
        echo '<h2>' . esc_html__( 'Import from Gwolle-GB', 'automaize-guestbook' ) . '</h2>';

        if ( ! $table ) {
            echo '<div class="notice notice-warning inline"><p>';
            echo esc_html__( 'Gwolle-GB is not installed or its database table was not found. Install and activate Gwolle-GB first, or its data has already been removed.', 'automaize-guestbook' );
            echo '</p></div>';
            return;
        }

        $count = $this->get_gwolle_entry_count();

        echo '<p>' . esc_html( sprintf(
            /* translators: %d: number of Gwolle-GB entries */
            __( 'Found %d entries in the Gwolle-GB database. You can import them directly into this guestbook.', 'automaize-guestbook' ),
            $count
        ) ) . '</p>';

        if ( $count === 0 ) {
            echo '<p class="description">' . esc_html__( 'No entries found in Gwolle-GB.', 'automaize-guestbook' ) . '</p>';
            return;
        }

        echo '<ul class="description" style="list-style: disc; margin-left: 1.5em;">';
        echo '<li>' . esc_html__( 'Approved entries (ischecked=1) will be imported as "approved".', 'automaize-guestbook' ) . '</li>';
        echo '<li>' . esc_html__( 'Pending entries will be imported as "pending".', 'automaize-guestbook' ) . '</li>';
        echo '<li>' . esc_html__( 'Spam and trash entries will be imported with their flags preserved.', 'automaize-guestbook' ) . '</li>';
        echo '<li>' . esc_html__( 'City/origin field (author_origin) will be prepended to the message if not empty.', 'automaize-guestbook' ) . '</li>';
        echo '<li>' . esc_html__( 'Admin replies are imported as well.', 'automaize-guestbook' ) . '</li>';
        echo '</ul>';

        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=automaize-gb-import' ) ); ?>">
            <?php wp_nonce_field( 'automaize_gb_gwolle_import', 'automaize_gb_gwolle_nonce' ); ?>

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="gwolle_target_book_id"><?php esc_html_e( 'Import into Guestbook ID', 'automaize-guestbook' ); ?></label>
                    </th>
                    <td>
                        <input type="number" name="gwolle_target_book_id" id="gwolle_target_book_id" value="1" min="1" style="width: 80px;" />
                        <p class="description"><?php esc_html_e( 'Enter the Guestbook ID you want to import the entries into. Default: 1', 'automaize-guestbook' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Skip duplicates', 'automaize-guestbook' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="gwolle_skip_duplicates" value="1" checked />
                            <?php esc_html_e( 'Skip entries that already exist (matched by author email + entry date).', 'automaize-guestbook' ); ?>
                        </label>
                    </td>
                </tr>
            </table>

            <p class="submit">
                <input type="submit"
                    name="automaize_gb_gwolle_import_submit"
                    class="button button-primary"
                    value="<?php esc_attr_e( 'Start Gwolle-GB Import', 'automaize-guestbook' ); ?>"
                    onclick="return confirm('<?php echo esc_js( __( 'This will import all Gwolle-GB entries. Continue?', 'automaize-guestbook' ) ); ?>');"
                />
            </p>
        </form>
        <?php
    }

    /**
     * Handles the Gwolle-GB import form submission.
     */
    public function handle_gwolle_import() {
        if ( ! isset( $_POST['automaize_gb_gwolle_import_submit'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! isset( $_POST['automaize_gb_gwolle_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['automaize_gb_gwolle_nonce'] ) ), 'automaize_gb_gwolle_import' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'automaize-guestbook' ) );
        }

        $gwolle_table = $this->get_gwolle_table_name();
        if ( ! $gwolle_table ) {
            add_settings_error( 'automaize-gb-import', 'gwolle_not_found', __( 'Gwolle-GB table not found. Import aborted.', 'automaize-guestbook' ), 'error' );
            return;
        }

        $target_book_id  = isset( $_POST['gwolle_target_book_id'] ) ? absint( $_POST['gwolle_target_book_id'] ) : 1;
        $skip_duplicates = ! empty( $_POST['gwolle_skip_duplicates'] );

        if ( $target_book_id < 1 ) {
            $target_book_id = 1;
        }

        $this->run_gwolle_import( $gwolle_table, $target_book_id, $skip_duplicates );
    }

    /**
     * Reads all Gwolle-GB entries and imports them into our table.
     *
     * @param string $gwolle_table    The Gwolle-GB table name.
     * @param int    $target_book_id  The book_id to assign to imported entries.
     * @param bool   $skip_duplicates Whether to skip already-imported entries.
     */
    private function run_gwolle_import( $gwolle_table, $target_book_id, $skip_duplicates ) {
        global $wpdb;

        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', $gwolle_table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reading another plugin's table.

        if ( empty( $rows ) ) {
            add_settings_error( 'automaize-gb-import', 'gwolle_empty', __( 'No entries found in Gwolle-GB table.', 'automaize-guestbook' ), 'warning' );
            return;
        }

        $imported_count  = 0;
        $skipped_count   = 0;
        $failed_count    = 0;

        foreach ( $rows as $row ) {
            // Gwolle-GB columns may be NULL; passing null to the sanitizers is deprecated as of PHP 8.1.
            $row = array_map( function ( $value ) {
                return null === $value ? '' : (string) $value;
            }, $row );

            // Convert UNIX timestamp to MySQL datetime in the site's timezone
            $entry_date = wp_date( 'Y-m-d H:i:s', (int) $row['datetime'] );

            // Skip duplicates check: match on email + date
            if ( $skip_duplicates ) {
                $already_exists = $this->entry_already_imported( $row['author_email'], $entry_date );
                if ( $already_exists ) {
                    $skipped_count++;
                    continue;
                }
            }

            // Map entry_status from ischecked, isspam, istrash
            if ( (int) $row['isspam'] === 1 ) {
                $entry_status = 'pending';
                $is_spam      = 1;
                $is_trash     = 0;
            } elseif ( (int) $row['istrash'] === 1 ) {
                $entry_status = 'pending';
                $is_spam      = 0;
                $is_trash     = 1;
            } elseif ( (int) $row['ischecked'] === 1 ) {
                $entry_status = 'approved';
                $is_spam      = 0;
                $is_trash     = 0;
            } else {
                $entry_status = 'pending';
                $is_spam      = 0;
                $is_trash     = 0;
            }

            // Build entry content — optionally prepend city/origin
            $entry_content = sanitize_textarea_field( $row['content'] );
            $author_origin = sanitize_text_field( $row['author_origin'] );
            if ( ! empty( $author_origin ) ) {
                $entry_content = '[' . $author_origin . '] ' . $entry_content;
            }

            $entry_data = array(
                'book_id'        => $target_book_id,
                'author_name'    => sanitize_text_field( $row['author_name'] ),
                'author_email'   => sanitize_email( $row['author_email'] ),
                'author_website' => esc_url_raw( $row['author_website'] ),
                'author_ip'      => sanitize_text_field( $row['author_ip'] ),
                'entry_content'  => $entry_content,
                'entry_date'     => $entry_date,
                'entry_status'   => $entry_status,
                'admin_reply'    => wp_kses_post( $row['admin_reply'] ),
                'image_url'      => null,
                'is_spam'        => $is_spam,
                'is_trash'       => $is_trash,
            );

            $format = array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d' );

            $our_table = Automaize_DB::get_instance()->get_table_name();
            $result    = $wpdb->insert( $our_table, $entry_data, $format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.

            if ( $result ) {
                $imported_count++;
            } else {
                $failed_count++;
            }
        }

        // Show results
        $message = sprintf(
            /* translators: 1: imported entries, 2: skipped duplicates, 3: failed entries */
            __( 'Gwolle-GB import finished: %1$d imported, %2$d skipped (duplicates), %3$d failed.', 'automaize-guestbook' ),
            $imported_count,
            $skipped_count,
            $failed_count
        );

        $type = ( $imported_count > 0 ) ? 'success' : 'warning';
        add_settings_error( 'automaize-gb-import', 'gwolle_import_result', $message, $type );
    }

    /**
     * Checks whether an entry with the same email and date already exists in our table.
     *
     * @param string $email      The author email to check.
     * @param string $entry_date The entry date (MySQL datetime) to check.
     * @return bool True if entry already exists.
     */
    private function entry_already_imported( $email, $entry_date ) {
        global $wpdb;
        $table = Automaize_DB::get_instance()->get_table_name();
        $count = $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
            'SELECT COUNT(entry_id) FROM %i WHERE author_email = %s AND entry_date = %s',
            $table,
            $email,
            $entry_date
        ) );
        return (int) $count > 0;
    }
}
