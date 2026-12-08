<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Frontend
 *
 * Handles all frontend-facing functionality: shortcodes, form rendering,
 * submission handling, anti-spam validation, and entry display.
 */
class Automaize_Frontend {

    private static $instance = null;
    private $form_options;
    private $general_options;
    private $messages = array();

    /**
     * Field values of a failed submission, restored into the form after the PRG redirect.
     *
     * @var array
     */
    private $old_input = array();

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $settings = Automaize_Admin_Settings::get_instance();

        $this->form_options    = wp_parse_args( (array) get_option( 'automaize_gb_options_form', array() ), $settings->get_default_form_options() );
        $this->general_options = wp_parse_args( (array) get_option( 'automaize_gb_options_general', array() ), $settings->get_default_general_options() );

        add_shortcode( 'automaize_guestbook', array( $this, 'render_guestbook_shortcode' ) );
        add_action( 'template_redirect', array( $this, 'handle_form_submission' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
    }

    /**
     * Registers the frontend scripts and styles, and enqueues them right away
     * when the current post contains the shortcode (so the stylesheet lands in
     * <head>). Other contexts (widgets, Elementor, page builders) are covered by
     * enqueue_frontend_assets() being called from the shortcode itself.
     */
    public function register_frontend_assets() {
        wp_register_style(
            'automaize-gb-frontend-style',
            AUTOMAIZE_GB_ASSETS_URL . 'css/automaize-gb-frontend.css',
            array(),
            AUTOMAIZE_GB_VERSION
        );

        wp_register_script(
            'automaize-gb-frontend-script',
            AUTOMAIZE_GB_ASSETS_URL . 'js/automaize-gb-frontend.js',
            array( 'jquery' ),
            AUTOMAIZE_GB_VERSION,
            true
        );

        $post = get_post();
        if ( is_singular() && $post && has_shortcode( $post->post_content, 'automaize_guestbook' ) ) {
            self::enqueue_frontend_assets();
        }
    }

    /**
     * Enqueues the (previously registered) frontend scripts and styles.
     */
    public static function enqueue_frontend_assets() {
        wp_enqueue_style( 'automaize-gb-frontend-style' );
        wp_enqueue_script( 'automaize-gb-frontend-script' );
    }

    /**
     * Renders the main guestbook output: messages, form, and entries list.
     *
     * @param array $atts Shortcode attributes.
     * @return string The rendered HTML output.
     */
    public function render_guestbook_shortcode( $atts ) {
        $atts = shortcode_atts( array(
            'book_id'  => 1,
            'per_page' => 10,
            'view'     => 'both',
        ), $atts, 'automaize_guestbook' );

        $book_id  = max( 1, absint( $atts['book_id'] ) );
        $per_page = min( 100, max( 1, absint( $atts['per_page'] ) ) );
        $view     = in_array( $atts['view'], array( 'both', 'form', 'list' ), true ) ? $atts['view'] : 'both';

        self::enqueue_frontend_assets();

        ob_start();

        $this->display_messages();

        if ( in_array( $view, array( 'both', 'form' ), true ) ) {
            $this->render_form( $book_id );
        }

        if ( in_array( $view, array( 'both', 'list' ), true ) ) {
            $this->render_entries_list( $book_id, $per_page );
        }

        return ob_get_clean();
    }

    /**
     * Renders the guestbook submission form, or a login prompt if required.
     *
     * @param int $book_id The ID of the guestbook.
     */
    private function render_form( $book_id ) {
        // Require login check
        if ( ! empty( $this->general_options['require_login'] ) && ! is_user_logged_in() ) {
            echo '<div class="automaize-gb-login-required">';
            echo '<p>' . sprintf(
                wp_kses(
                    /* translators: %s: login URL */
                    __( 'You must be <a href="%s">logged in</a> to submit a guestbook entry.', 'automaize-guestbook' ),
                    array( 'a' => array( 'href' => array() ) )
                ),
                esc_url( wp_login_url( get_permalink() ) )
            ) . '</p>';
            echo '</div>';
            return;
        }

        $options          = $this->form_options;
        $antispam_options = $this->get_antispam_options();

        echo '<div class="automaize-gb-form-wrapper">';
        echo '<form method="post" action="" enctype="multipart/form-data" class="automaize-gb-form" id="automaize-gb-form">';

        wp_nonce_field( 'automaize_gb_frontend_submit', 'automaize_gb_nonce_field' );

        if ( $antispam_options['timeout_enabled'] ) {
            echo '<input type="hidden" name="automaize_gb_form_time" value="' . esc_attr( time() ) . '" />';
        }

        if ( $antispam_options['honeypot_enabled'] ) {
            echo '<input type="text" name="automaize_gb_honeypot" value="" style="display:none !important;" tabindex="-1" autocomplete="off" />';
        }

        echo '<input type="hidden" name="automaize_gb_book_id" value="' . esc_attr( $book_id ) . '" />';
        echo '<input type="hidden" name="automaize_gb_action" value="submit_entry" />';

        if ( $options['author_name_enabled'] ) {
            $this->render_form_field( 'author_name', __( 'Your Name', 'automaize-guestbook' ), 'text', $options['author_name_required'] );
        }

        if ( $options['author_email_enabled'] ) {
            $this->render_form_field( 'author_email', __( 'Your Email', 'automaize-guestbook' ), 'email', $options['author_email_required'] );
        }

        if ( $options['author_website_enabled'] ) {
            $this->render_form_field( 'author_website', __( 'Your Website', 'automaize-guestbook' ), 'url', $options['author_website_required'], false );
        }

        if ( $options['entry_content_enabled'] ) {
            $this->render_form_field( 'entry_content', __( 'Your Message', 'automaize-guestbook' ), 'textarea', $options['entry_content_required'] );
        }

        if ( $options['image_upload_enabled'] ) {
            $this->render_image_upload_field( $options['image_upload_required'] );
        }

        if ( ! empty( $antispam_options['quiz_question'] ) ) {
            $this->render_form_field( 'antispam_quiz', $antispam_options['quiz_question'], 'text', true );
        }

        echo '<p class="submit"><input type="submit" name="submit_guestbook_entry" class="button button-primary" value="' . esc_attr__( 'Submit Entry', 'automaize-guestbook' ) . '" /></p>';

        echo '</form>';
        echo '</div>';
    }

    /**
     * Helper to render a generic form field.
     */
    private function render_form_field( $name, $label, $type, $required = true, $placeholder = true ) {
        $id    = 'automaize_gb_' . $name;
        $value = isset( $this->old_input[ $name ] ) ? (string) $this->old_input[ $name ] : '';

        echo '<div class="automaize-gb-field automaize-gb-field-' . esc_attr( $name ) . '">';
        echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label );
        if ( $required ) {
            echo ' <span class="required">*</span>';
        }
        echo '</label>';

        if ( 'textarea' === $type ) {
            printf(
                '<textarea id="%1$s" name="%2$s"%3$s%4$s>%5$s</textarea>',
                esc_attr( $id ),
                esc_attr( $name ),
                $required ? ' required' : '',
                $placeholder ? ' placeholder="' . esc_attr( $label ) . '"' : '',
                esc_textarea( $value )
            );
        } else {
            printf(
                '<input type="%1$s" id="%2$s" name="%3$s" value="%4$s"%5$s%6$s />',
                esc_attr( $type ),
                esc_attr( $id ),
                esc_attr( $name ),
                esc_attr( $value ),
                $required ? ' required' : '',
                $placeholder ? ' placeholder="' . esc_attr( $label ) . '"' : ''
            );
        }

        echo '</div>';
    }

    /**
     * Renders the Image Upload specific field.
     */
    private function render_image_upload_field( $required = false ) {
        echo '<div class="automaize-gb-field automaize-gb-field-image_upload">';
        echo '<label for="automaize_gb_image_file">' . esc_html__( 'Upload Image', 'automaize-guestbook' );
        if ( $required ) {
            echo ' <span class="required">*</span>';
        }
        echo '</label>';
        echo '<input type="file" id="automaize_gb_image_file" name="image_file" accept="image/jpeg,image/png,image/gif,image/webp"' . ( $required ? ' required' : '' ) . ' />';
        echo '<div id="automaize_gb_image_preview" class="image-preview"></div>';
        echo '</div>';
    }

    /**
     * Renders the list of guestbook entries with pagination.
     */
    private function render_entries_list( $book_id, $per_page ) {
        $per_page = max( 1, absint( $per_page ) );

        // Each guestbook paginates via its own query arg instead of WordPress' "paged"
        // query var: that one is not set on a static front page (which uses "page"),
        // and it would be shared by several guestbooks on the same page.
        $page_arg = 'gb_page_' . $book_id;
        $paged    = isset( $_GET[ $page_arg ] ) ? max( 1, absint( $_GET[ $page_arg ] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.

        $total_entries = Automaize_Entry_Helper::get_entry_count( array( 'book_id' => $book_id, 'status' => 'approved' ) );
        $total_pages   = max( 1, (int) ceil( $total_entries / $per_page ) );
        $paged         = min( $paged, $total_pages ); // Out-of-range page numbers show the last page.

        $entries = Automaize_Entry_Helper::get_entries( array(
            'book_id'  => $book_id,
            'status'   => 'approved',
            'per_page' => $per_page,
            'offset'   => ( $paged - 1 ) * $per_page,
        ) );

        echo '<div class="automaize-gb-list-wrapper">';

        if ( ! empty( $entries ) ) {
            echo '<ul>';
            foreach ( $entries as $entry ) {
                $this->render_single_entry( $entry );
            }
            echo '</ul>';
        } else {
            echo '<p>' . esc_html__( 'No entries found yet.', 'automaize-guestbook' ) . '</p>';
        }

        if ( $total_entries > $per_page ) {
            $base_url = remove_query_arg( array( $page_arg, 'automaize_gb_msg' ) );
            echo '<div class="automaize-gb-pagination">';
            echo paginate_links( array( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links() escapes its output.
                'base'      => add_query_arg( $page_arg, '%#%', $base_url ),
                'format'    => '',
                'current'   => $paged,
                'total'     => $total_pages,
                'prev_text' => '&laquo;',
                'next_text' => '&raquo;',
            ) );
            echo '</div>';
        }

        echo '</div>';
    }

    /**
     * Renders a single guestbook entry.
     */
    private function render_single_entry( $entry ) {
        echo '<li class="automaize-gb-entry">';

        echo '<p class="automaize-gb-meta">';
        echo '<strong>' . esc_html( $entry->author_name ) . '</strong> ' . esc_html__( 'wrote on', 'automaize-guestbook' ) . ' ' . esc_html( mysql2date( get_option( 'date_format' ), $entry->entry_date ) );

        if ( ! empty( $entry->author_website ) ) {
            echo ' (<a href="' . esc_url( $entry->author_website ) . '" target="_blank" rel="nofollow noopener">' . esc_html__( 'Website', 'automaize-guestbook' ) . '</a>)';
        }
        echo '</p>';

        echo '<div class="automaize-gb-content">' . wp_kses_post( wpautop( $entry->entry_content ) ) . '</div>';

        if ( ! empty( $entry->image_url ) ) {
            /* translators: %s: author name */
            $alt = sprintf( __( 'Image from %s', 'automaize-guestbook' ), $entry->author_name );
            echo '<div class="automaize-gb-image">';
            echo '<img src="' . esc_url( $entry->image_url ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" />';
            echo '</div>';
        }

        if ( ! empty( $entry->admin_reply ) ) {
            echo '<div class="automaize-gb-admin-reply">';
            echo '<strong>' . esc_html__( 'Admin Reply:', 'automaize-guestbook' ) . '</strong> ' . wp_kses_post( wpautop( $entry->admin_reply ) );
            echo '</div>';
        }

        echo '</li>';
    }

    /**
     * Handles the form submission logic and validation (including Anti-Spam).
     * Uses PRG (Post/Redirect/Get) to avoid redirect issues and double-submit.
     */
    public function handle_form_submission() {
        if ( ! isset( $_POST['automaize_gb_action'] ) || 'submit_entry' !== sanitize_key( wp_unslash( $_POST['automaize_gb_action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified below.
            return;
        }

        $message    = null;
        $entry_data = array();

        // 1. Require login check (server-side)
        if ( ! empty( $this->general_options['require_login'] ) && ! is_user_logged_in() ) {
            $message = array( 'type' => 'error', 'text' => __( 'You must be logged in to submit a guestbook entry.', 'automaize-guestbook' ) );
        }

        // 2. Security Check (Nonce & CSRF)
        if ( ! $message && ( ! isset( $_POST['automaize_gb_nonce_field'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['automaize_gb_nonce_field'] ) ), 'automaize_gb_frontend_submit' ) ) ) {
            $message = array( 'type' => 'error', 'text' => __( 'Security check failed. Please try again.', 'automaize-guestbook' ) );
        }

        // 3. Anti-Spam: Honeypot Check (bot submissions are discarded, not stored)
        if ( ! $message && ! empty( $_POST['automaize_gb_honeypot'] ) ) {
            $message = array( 'type' => 'error', 'text' => __( 'Spam detected.', 'automaize-guestbook' ) );
        }

        $antispam_options = $this->get_antispam_options();

        // 4. Anti-Spam: Form Timeout Check. A missing timestamp counts as too fast,
        // otherwise bots could bypass the check by simply omitting the field.
        if ( ! $message && ! empty( $antispam_options['timeout_enabled'] ) ) {
            $form_time = isset( $_POST['automaize_gb_form_time'] ) ? absint( $_POST['automaize_gb_form_time'] ) : 0;
            if ( time() - $form_time < 5 ) {
                $message = array( 'type' => 'error', 'text' => __( 'Spam detected: Form submitted too fast.', 'automaize-guestbook' ) );
            }
        }

        // 5. Validation and Data Extraction
        if ( ! $message ) {
            $entry_data = $this->extract_and_validate_entry_data();
            if ( is_wp_error( $entry_data ) ) {
                $message = array( 'type' => 'error', 'text' => $entry_data->get_error_message() );
            }
        }

        // 6. Anti-Spam: Quiz Check
        if ( ! $message && ! empty( $antispam_options['quiz_question'] ) ) {
            $quiz_answer     = isset( $_POST['antispam_quiz'] ) ? sanitize_text_field( wp_unslash( $_POST['antispam_quiz'] ) ) : '';
            $expected_answer = sanitize_text_field( $antispam_options['quiz_answer'] );
            if ( mb_strtolower( trim( $quiz_answer ) ) !== mb_strtolower( trim( $expected_answer ) ) ) {
                $this->save_entry_as_spam( $entry_data );
                $message = array( 'type' => 'error', 'text' => __( 'Incorrect answer to the security question.', 'automaize-guestbook' ) );
            }
        }

        // 7. Final Spam/Moderation Check (Akismet, SFS, Blocklist)
        if ( ! $message ) {
            $is_spam = $this->run_external_spam_checks( $entry_data, $antispam_options );
            if ( $is_spam ) {
                $this->save_entry_as_spam( $entry_data );
                $message = array( 'type' => 'error', 'text' => __( 'Your entry has been flagged as spam and was not submitted.', 'automaize-guestbook' ) );
            }
        }

        // 8. Image upload - only after every validation and spam check has passed,
        // so rejected or spam submissions never put files into the Media Library.
        $attachment_id = 0;
        if ( ! $message && $this->has_uploaded_image() ) {
            $upload = $this->handle_image_upload( $entry_data['author_name'] );
            if ( is_wp_error( $upload ) ) {
                $message = array( 'type' => 'error', 'text' => $upload->get_error_message() );
            } else {
                $attachment_id           = $upload['id'];
                $entry_data['image_url'] = $upload['url'];
            }
        }

        // 9. Save Entry
        if ( ! $message ) {
            $auto_approve = ! empty( $this->general_options['auto_approve'] );

            $new_entry               = new Automaize_Entry( $entry_data );
            $new_entry->entry_status = $auto_approve ? 'approved' : 'pending';

            if ( $new_entry->save() ) {
                $message = $auto_approve
                    ? array( 'type' => 'success', 'text' => __( 'Thank you! Your entry has been published.', 'automaize-guestbook' ) )
                    : array( 'type' => 'success', 'text' => __( 'Thank you! Your entry has been submitted and is awaiting moderation.', 'automaize-guestbook' ) );
            } else {
                if ( $attachment_id ) {
                    wp_delete_attachment( $attachment_id, true );
                }
                $message = array( 'type' => 'error', 'text' => __( 'An error occurred while saving your entry.', 'automaize-guestbook' ) );
            }
        }

        // On errors, keep the visitor's input so the form can be refilled after the redirect.
        // The honeypot case is excluded: there is no reason to echo bot input back.
        if ( 'error' === $message['type'] && empty( $_POST['automaize_gb_honeypot'] ) ) {
            $message['input'] = array();
            foreach ( array( 'author_name', 'author_email', 'author_website' ) as $field ) {
                $message['input'][ $field ] = $this->get_posted_field( $field );
            }
            $message['input']['entry_content'] = $this->get_posted_field( 'entry_content', true );
        }

        // PRG: store message in transient and redirect back to the same page
        // Lowercase, because display_messages() reads the token back via sanitize_key(),
        // which lowercases it - mixed-case tokens never matched their transient.
        $token = strtolower( wp_generate_password( 20, false ) );
        set_transient( 'automaize_gb_msg_' . $token, $message, 120 );

        $redirect_url = add_query_arg( 'automaize_gb_msg', $token, remove_query_arg( 'automaize_gb_msg', self::get_return_url() ) );
        wp_safe_redirect( esc_url_raw( $redirect_url ) );
        exit;
    }

    /**
     * Extracts, sanitizes, and validates user input against Form Builder rules.
     * Does not upload the image - that happens in handle_form_submission() once
     * all validation and spam checks have passed.
     *
     * @return array|WP_Error Cleaned entry data or WP_Error object.
     */
    private function extract_and_validate_entry_data() {
        $options = $this->form_options;
        $data    = array();
        $errors  = new WP_Error();

        $data['book_id']   = isset( $_POST['automaize_gb_book_id'] ) ? max( 1, absint( $_POST['automaize_gb_book_id'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_form_submission().
        $data['author_ip'] = self::get_user_ip();

        $data['author_name'] = $options['author_name_enabled'] ? $this->get_posted_field( 'author_name' ) : '';
        if ( $options['author_name_enabled'] && $options['author_name_required'] && '' === $data['author_name'] ) {
            $errors->add( 'name_required', __( 'The Name field is required.', 'automaize-guestbook' ) );
        }

        $data['author_email'] = $options['author_email_enabled'] ? sanitize_email( $this->get_posted_field( 'author_email' ) ) : '';
        if ( $options['author_email_enabled'] && $options['author_email_required'] && ! is_email( $data['author_email'] ) ) {
            $errors->add( 'email_invalid', __( 'A valid Email is required.', 'automaize-guestbook' ) );
        }

        $data['author_website'] = $options['author_website_enabled'] ? esc_url_raw( $this->get_posted_field( 'author_website' ) ) : '';
        if ( $options['author_website_enabled'] && $options['author_website_required'] && '' === $data['author_website'] ) {
            $errors->add( 'website_required', __( 'The Website field is required.', 'automaize-guestbook' ) );
        }

        $data['entry_content'] = $options['entry_content_enabled'] ? $this->get_posted_field( 'entry_content', true ) : '';
        if ( $options['entry_content_enabled'] && $options['entry_content_required'] && '' === $data['entry_content'] ) {
            $errors->add( 'content_required', __( 'The Message field is required.', 'automaize-guestbook' ) );
        }

        if ( ! $this->has_uploaded_image() && $options['image_upload_enabled'] && $options['image_upload_required'] ) {
            $errors->add( 'image_required', __( 'An image upload is required.', 'automaize-guestbook' ) );
        }

        if ( $errors->has_errors() ) {
            return $errors;
        }

        $data['image_url'] = '';

        return $data;
    }

    /**
     * Whether the visitor attached an image (and image uploads are enabled).
     *
     * @return bool
     */
    private function has_uploaded_image() {
        return ! empty( $this->form_options['image_upload_enabled'] )
            && isset( $_FILES['image_file']['error'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_form_submission().
            && UPLOAD_ERR_NO_FILE !== (int) $_FILES['image_file']['error']; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    /**
     * Reads a single text field from $_POST (unslashed and sanitized).
     *
     * @param string $name      The POST key.
     * @param bool   $multiline Whether line breaks should be preserved.
     * @return string
     */
    private function get_posted_field( $name, $multiline = false ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified in handle_form_submission().
        if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
            return '';
        }
        $value = $multiline
            ? sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) )
            : sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
        // phpcs:enable
        return trim( $value );
    }

    /**
     * Validates and stores the uploaded image as a Media Library attachment.
     * Uses wp_handle_upload(), which also verifies the real file content
     * (not just the extension) against the allowed image types.
     *
     * @param string $author_name Used for the attachment title.
     * @return array|WP_Error Array with the attachment 'id' and 'url', or WP_Error on failure.
     */
    private function handle_image_upload( $author_name ) {
        $file = $_FILES['image_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- validated by wp_handle_upload(), nonce verified in handle_form_submission().

        if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
            $php_errors = array(
                UPLOAD_ERR_INI_SIZE  => __( 'The uploaded image exceeds the maximum allowed size.', 'automaize-guestbook' ),
                UPLOAD_ERR_FORM_SIZE => __( 'The uploaded image exceeds the form size limit.', 'automaize-guestbook' ),
                UPLOAD_ERR_PARTIAL   => __( 'The image was only partially uploaded. Please try again.', 'automaize-guestbook' ),
            );
            $code = (int) $file['error'];
            return new WP_Error( 'image_upload', isset( $php_errors[ $code ] ) ? $php_errors[ $code ] : __( 'Image upload failed.', 'automaize-guestbook' ) );
        }

        /**
         * Filters the maximum size (in bytes) of a guestbook image upload.
         *
         * @param int $max_size Default 5 MB.
         */
        $max_size = (int) apply_filters( 'automaize_gb_max_image_size', 5 * MB_IN_BYTES );
        if ( (int) $file['size'] > $max_size ) {
            return new WP_Error( 'image_upload', sprintf(
                /* translators: %s: maximum file size, e.g. "5 MB" */
                __( 'The uploaded image exceeds the maximum allowed size of %s.', 'automaize-guestbook' ),
                size_format( $max_size )
            ) );
        }

        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $mimes = array(
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'gif'          => 'image/gif',
            'webp'         => 'image/webp',
        );

        $upload = wp_handle_upload( $file, array( 'test_form' => false, 'mimes' => $mimes ) );

        if ( ! empty( $upload['error'] ) ) {
            return new WP_Error( 'image_type', __( 'Only JPG, PNG, GIF, and WebP images are allowed.', 'automaize-guestbook' ) );
        }

        $attachment_id = wp_insert_attachment( array(
            'post_mime_type' => $upload['type'],
            /* translators: %s: author name */
            'post_title'     => sprintf( __( 'Guestbook image from %s', 'automaize-guestbook' ), $author_name ),
            'post_content'   => '',
            'post_status'    => 'inherit',
        ), $upload['file'] );

        if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
            wp_delete_file( $upload['file'] );
            return new WP_Error( 'image_upload', __( 'Could not save the uploaded image.', 'automaize-guestbook' ) );
        }

        wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );

        return array(
            'id'  => (int) $attachment_id,
            'url' => wp_get_attachment_url( $attachment_id ),
        );
    }

    /**
     * Saves an entry with the spam flag set.
     */
    private function save_entry_as_spam( $data = array() ) {
        if ( empty( $data ) ) {
            return;
        }

        $entry               = new Automaize_Entry( $data );
        $entry->entry_status = 'pending';
        $entry->is_spam      = 1;
        $entry->save();
    }

    /**
     * Returns the Anti-Spam options merged with their defaults.
     */
    private function get_antispam_options() {
        return wp_parse_args(
            (array) get_option( 'automaize_gb_options_antispam', array() ),
            Automaize_Admin_Settings::get_instance()->get_default_antispam_options()
        );
    }

    /**
     * Runs Akismet, Stop Forum Spam, and Custom Blocklist checks.
     *
     * @param array $entry_data       The validated entry data.
     * @param array $antispam_options The Anti-Spam options.
     * @return bool True if entry is detected as spam.
     */
    private function run_external_spam_checks( $entry_data, $antispam_options ) {
        $blocklist        = explode( "\n", (string) $antispam_options['blocklist_keywords'] );
        $content_to_check = mb_strtolower( implode( ' ', array(
            $entry_data['author_name'],
            $entry_data['author_email'],
            $entry_data['author_website'],
            $entry_data['author_ip'],
            $entry_data['entry_content'],
        ) ) );

        foreach ( $blocklist as $word ) {
            $word = trim( $word );
            if ( '' !== $word && false !== strpos( $content_to_check, mb_strtolower( $word ) ) ) {
                return true;
            }
        }

        if ( ! empty( $antispam_options['akismet_enabled'] ) && $this->is_akismet_spam( $entry_data ) ) {
            return true;
        }

        if ( ! empty( $antispam_options['sfs_enabled'] ) && $this->is_stop_forum_spam( $entry_data ) ) {
            return true;
        }

        return false;
    }

    /**
     * Checks the entry against Akismet (requires the Akismet plugin with a valid API key).
     * Fails open: if Akismet is unavailable, the entry is not treated as spam.
     *
     * @param array $entry_data The validated entry data.
     * @return bool
     */
    private function is_akismet_spam( $entry_data ) {
        if ( ! class_exists( 'Akismet' ) || ! is_callable( array( 'Akismet', 'http_post' ) ) || ! Akismet::get_api_key() ) {
            return false;
        }

        $request = array(
            'blog'                 => home_url(),
            'blog_lang'            => get_locale(),
            'blog_charset'         => get_option( 'blog_charset' ),
            'user_ip'              => $entry_data['author_ip'],
            'user_agent'           => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
            'referrer'             => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '',
            'permalink'            => self::get_return_url(),
            'comment_type'         => 'comment',
            'comment_author'       => $entry_data['author_name'],
            'comment_author_email' => $entry_data['author_email'],
            'comment_author_url'   => $entry_data['author_website'],
            'comment_content'      => $entry_data['entry_content'],
        );

        $response = Akismet::http_post( http_build_query( $request ), 'comment-check' );

        return isset( $response[1] ) && 'true' === trim( $response[1] );
    }

    /**
     * Checks IP and email against the Stop Forum Spam database (api.stopforumspam.org).
     * Fails open: on network errors the entry is not treated as spam.
     *
     * @param array $entry_data The validated entry data.
     * @return bool
     */
    private function is_stop_forum_spam( $entry_data ) {
        $query = array( 'json' => '' );
        if ( ! empty( $entry_data['author_ip'] ) ) {
            $query['ip'] = $entry_data['author_ip'];
        }
        if ( ! empty( $entry_data['author_email'] ) ) {
            $query['email'] = $entry_data['author_email'];
        }
        if ( count( $query ) === 1 ) {
            return false;
        }

        $response = wp_remote_get( add_query_arg( $query, 'https://api.stopforumspam.org/api' ), array( 'timeout' => 5 ) );
        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return false;
        }

        $result = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $result['success'] ) ) {
            return false;
        }

        foreach ( array( 'ip', 'email' ) as $type ) {
            if ( ! empty( $result[ $type ]['appears'] ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The URL of the page the form was submitted from.
     *
     * Not wp_get_referer(): it returns false when the referer equals the current
     * request URI - which is always the case here, since the form posts to the
     * page it is on - so visitors were sent to the home page.
     *
     * @return string
     */
    private static function get_return_url() {
        $url = wp_validate_redirect( wp_get_raw_referer(), '' );

        if ( ! $url && isset( $_SERVER['REQUEST_URI'] ) ) {
            $url = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
        }

        return $url ? $url : home_url( '/' );
    }

    /**
     * Helper to retrieve the user's IP address.
     *
     * Only REMOTE_ADDR is trusted by default, since client-supplied headers such as
     * X-Forwarded-For can be spoofed to bypass the IP blocklist. Sites behind a
     * trusted reverse proxy can use the 'automaize_gb_user_ip' filter.
     */
    public static function get_user_ip() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $ip = (string) apply_filters( 'automaize_gb_user_ip', $ip );
        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
    }

    /**
     * Displays messages stored in a transient after a PRG redirect.
     */
    private function display_messages() {
        if ( ! isset( $_GET['automaize_gb_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- random one-time token, no state change.
            return;
        }

        // Several shortcodes on one page share the message: read it only once per request.
        static $message = null;
        if ( null === $message ) {
            $token   = sanitize_key( wp_unslash( $_GET['automaize_gb_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $message = get_transient( 'automaize_gb_msg_' . $token );
            if ( $message ) {
                delete_transient( 'automaize_gb_msg_' . $token );
            }
        }

        if ( ! is_array( $message ) || empty( $message['text'] ) ) {
            return;
        }

        if ( ! empty( $message['input'] ) && is_array( $message['input'] ) ) {
            $this->old_input = $message['input'];
        }

        static $shown = false;
        if ( $shown ) {
            return;
        }
        $shown = true;

        $class = ( $message['type'] === 'success' ) ? 'notice-success' : 'notice-error';
        echo '<div class="automaize-gb-messages"><div class="notice ' . esc_attr( $class ) . '">';
        echo '<p>' . esc_html( $message['text'] ) . '</p>';
        echo '</div></div>';
    }
}
