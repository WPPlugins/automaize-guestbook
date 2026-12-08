<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Admin_Import
 *
 * Handles the CSV Import functionality for older guestbook entries.
 */
class Automaize_Admin_Import {

    private static $instance = null;

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Hook to handle the file upload and import processing
        add_action( 'admin_init', array( $this, 'handle_csv_upload' ) );
    }

    /**
     * Renders the Import page interface.
     */
    public function display_import_page() {
        ?>
        <div class="wrap automaize-gb-wrap">
            <h1><?php esc_html_e( 'Import Guestbook Entries (CSV)', 'automaize-guestbook' ); ?></h1>
            <p><?php esc_html_e( 'Use this tool to import entries from an older guestbook using a CSV file.', 'automaize-guestbook' ); ?></p>
            
            <?php 
            // Display messages (e.g., success or error)
            settings_errors( 'automaize-gb-import' );
            ?>

            <h2><?php esc_html_e( 'Required CSV Format', 'automaize-guestbook' ); ?></h2>
            <p><?php esc_html_e( 'Your CSV file must include the following column headers in the first row:', 'automaize-guestbook' ); ?></p>
            <pre>book_id, author_name, author_email, entry_content, entry_date, entry_status, image_url, admin_reply</pre>
            <p class="description">
                <?php esc_html_e( 'Note:', 'automaize-guestbook' ); ?>
                <ul>
                    <li><?php esc_html_e( 'The CSV must be UTF-8 encoded.', 'automaize-guestbook' ); ?></li>
                    <li><?php esc_html_e( 'If image_url is provided, the plugin will attempt to download and import the image into the Media Library.', 'automaize-guestbook' ); ?></li>
                    <li><?php esc_html_e( 'entry_date should be in a standard format (e.g., YYYY-MM-DD HH:MM:SS) or a UNIX timestamp.', 'automaize-guestbook' ); ?></li>
                </ul>
            </p>

            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin.php?page=automaize-gb-import' ) ); ?>">
                <?php wp_nonce_field( 'automaize_gb_csv_import', 'automaize_gb_csv_nonce' ); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="csv_file"><?php esc_html_e( 'CSV File', 'automaize-guestbook' ); ?></label></th>
                        <td>
                            <input type="file" name="csv_file" id="csv_file" accept=".csv" required />
                            <p class="description"><?php esc_html_e( 'Select the CSV file containing your guestbook entries.', 'automaize-guestbook' ); ?></p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <input type="submit" name="automaize_gb_import_submit" id="automaize_gb_import_submit" class="button button-primary" value="<?php esc_attr_e( 'Start Import', 'automaize-guestbook' ); ?>" />
                </p>
            </form>

            <?php Automaize_Admin_Import_Gwolle::get_instance()->display_gwolle_import_section(); ?>
        </div>
        <?php
    }

    /**
     * Handles the uploaded CSV file and initiates the import process.
     */
    public function handle_csv_upload() {
        if ( ! isset( $_POST['automaize_gb_import_submit'] ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! isset( $_POST['automaize_gb_csv_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['automaize_gb_csv_nonce'] ) ), 'automaize_gb_csv_import' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'automaize-guestbook' ) );
        }

        if (
            ! isset( $_FILES['csv_file']['tmp_name'], $_FILES['csv_file']['error'], $_FILES['csv_file']['name'] )
            || UPLOAD_ERR_OK !== (int) $_FILES['csv_file']['error']
        ) {
            add_settings_error( 'automaize-gb-import', 'file_error', __( 'Error uploading file.', 'automaize-guestbook' ), 'error' );
            return;
        }

        $file_path = $_FILES['csv_file']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- temporary upload path, verified by is_uploaded_file() below.
        if ( ! is_string( $file_path ) || ! is_uploaded_file( $file_path ) ) {
            add_settings_error( 'automaize-gb-import', 'file_error', __( 'Error uploading file.', 'automaize-guestbook' ), 'error' );
            return;
        }

        // The temporary upload path has no extension, so the type must be checked on the original file name.
        $file_type = wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['csv_file']['name'] ) ), array( 'csv' => 'text/csv', 'txt' => 'text/plain' ) );

        if ( ! in_array( $file_type['ext'], array( 'csv', 'txt' ), true ) ) {
            add_settings_error( 'automaize-gb-import', 'mime_error', __( 'Invalid file type. Please upload a CSV file.', 'automaize-guestbook' ), 'error' );
            return;
        }

        $this->process_csv_import( $file_path );
    }

    /**
     * Reads the CSV file and imports entries one by one.
     *
     * @param string $file_path The temporary path to the uploaded CSV file.
     */
    private function process_csv_import( $file_path ) {
        $imported_count = 0;
        $failed_count = 0;
        try {
            $file = new SplFileObject( $file_path, 'r' );
        } catch ( RuntimeException $e ) {
            add_settings_error( 'automaize-gb-import', 'file_open_error', __( 'Could not open the uploaded CSV file.', 'automaize-guestbook' ), 'error' );
            return;
        }

        // Escape character passed explicitly: relying on the default is deprecated as of PHP 8.4.
        $file->setCsvControl( ',', '"', '\\' );

        // Get and validate headers (first row)
        $headers = $file->fgetcsv();
        if ( is_array( $headers ) ) {
            // Strip a UTF-8 BOM (Excel exports) and surrounding whitespace from the header names.
            $headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $headers[0] );
            $headers    = array_map( 'trim', $headers );
        }
        $required_headers = array( 'book_id', 'author_name', 'author_email', 'entry_content', 'entry_date', 'entry_status', 'image_url', 'admin_reply' );

        if ( empty( $headers ) || count( array_intersect( $required_headers, $headers ) ) !== count( $required_headers ) ) {
            add_settings_error( 'automaize-gb-import', 'header_error', __( 'CSV headers are missing or incorrect. Please ensure all required columns are present.', 'automaize-guestbook' ), 'error' );
            return;
        }
        
        $header_map = array_flip( $headers );

        // Loop through the rest of the rows
        while ( ! $file->eof() ) {
            $row = $file->fgetcsv();

            // Skip blank lines (including the trailing newline at the end of the file).
            if ( ! is_array( $row ) || array( null ) === $row ) {
                continue;
            }

            if ( count( $row ) !== count( $headers ) ) {
                $failed_count++;
                continue; // Skip malformed rows
            }
            
            // Map row data to entry fields
            $data = array();
            foreach( $header_map as $field_name => $index ) {
                $data[ $field_name ] = isset( $row[ $index ] ) ? $row[ $index ] : '';
            }

            // Basic validation for core fields
            if ( empty( $data['author_name'] ) || empty( $data['entry_content'] ) ) {
                $failed_count++;
                continue;
            }

            // 1. Image URL Processing (Key Feature!)
            $image_url = $data['image_url'];
            if ( ! empty( $image_url ) ) {
                // Attempt to download and import the image from the external URL
                $data['image_url'] = $this->sideload_image_to_media_library( $image_url, $data['author_name'] );
                if ( is_wp_error( $data['image_url'] ) ) {
                    // Log error, but proceed with entry import
                    $data['image_url'] = ''; 
                }
            }

            // 2. Normalize date and status
            $data['entry_date']   = $this->normalize_date( $data['entry_date'] );
            $data['entry_status'] = ( sanitize_key( $data['entry_status'] ) === 'approved' ) ? 'approved' : 'pending';

            // 3. Create and Save Entry
            $new_entry = new Automaize_Entry( $data );
            $new_entry->book_id = max( 1, absint( $data['book_id'] ) );
            
            if ( $new_entry->save() ) {
                $imported_count++;
            } else {
                $failed_count++;
            }
        }

        $file = null; // Close the file.

        // Final feedback message
        if ( $imported_count > 0 ) {
            add_settings_error( 'automaize-gb-import', 'import_success', sprintf(
                /* translators: 1: number of imported entries, 2: number of failed entries */
                __( 'Import finished: %1$d entries imported successfully, %2$d failed.', 'automaize-guestbook' ),
                $imported_count,
                $failed_count
            ), 'success' );
        } else {
            add_settings_error( 'automaize-gb-import', 'import_failed', __( 'Import failed. No entries were successfully imported.', 'automaize-guestbook' ), 'error' );
        }
    }

    /**
     * Converts a CSV date (MySQL datetime, any strtotime() format, or UNIX timestamp)
     * into a MySQL datetime in the site's timezone. Falls back to the current time.
     *
     * @param string $value The raw date value from the CSV.
     * @return string MySQL datetime.
     */
    private function normalize_date( $value ) {
        $value = trim( (string) $value );

        if ( $value !== '' && ctype_digit( $value ) ) {
            return wp_date( 'Y-m-d H:i:s', (int) $value );
        }

        if ( $value !== '' ) {
            $date = date_create( $value, wp_timezone() );
            if ( $date ) {
                return $date->format( 'Y-m-d H:i:s' );
            }
        }

        return current_time( 'mysql' );
    }

    /**
     * Downloads an image from an external URL and imports it into the Media Library.
     *
     * @param string $file_url The external URL of the image.
     * @param string $author_name Used for the image alt/title.
     * @return string|WP_Error The URL of the imported image, or WP_Error on failure.
     */
    private function sideload_image_to_media_library( $file_url, $author_name ) {
        // Ensure necessary files are included for media handling
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        
        $temp_file = download_url( $file_url );
        
        if ( is_wp_error( $temp_file ) ) {
            return $temp_file;
        }

        $file_array = array();
        $file_array['name'] = sanitize_file_name( wp_basename( (string) wp_parse_url( $file_url, PHP_URL_PATH ) ) );
        $file_array['tmp_name'] = $temp_file;

        /* translators: %s: author name */
        $id = media_handle_sideload( $file_array, 0, sprintf( __( 'Guestbook image from %s', 'automaize-guestbook' ), $author_name ) );

        if ( is_wp_error( $id ) ) {
            // Clean up the temporary file
            wp_delete_file( $temp_file );
            return $id;
        }

        // Return the final URL of the imported image
        return wp_get_attachment_url( $id );
    }
}