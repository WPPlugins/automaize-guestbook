<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Admin_Settings
 *
 * Manages the settings page, tabs, options groups, and sanitation/validation.
 */
class Automaize_Admin_Settings {

    private static $instance = null;
    private $settings_tabs = array();
    private $current_tab = 'general';

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Define settings tabs
        $this->settings_tabs = array(
            'general'       => __( 'General & Reading', 'automaize-guestbook' ),
            'form_builder'  => __( 'Form Builder', 'automaize-guestbook' ),
            'anti_spam'     => __( 'Anti-Spam', 'automaize-guestbook' ),
            'import_export' => __( 'Import/Export', 'automaize-guestbook' ),
        );

        // Hook to register settings and sections
        add_action( 'admin_init', array( $this, 'register_settings' ) );
    }

    /**
     * Registers settings groups, sections, and fields for all tabs.
     */
    public function register_settings() {
        // --- General Settings ---
        register_setting( 'automaize_gb_settings_general', 'automaize_gb_options_general', array( 'sanitize_callback' => array( $this, 'sanitize_general_options' ) ) );

        add_settings_section(
            'automaize_gb_section_general',
            __( 'General Settings', 'automaize-guestbook' ),
            null,
            'automaize_gb_general_settings'
        );

        // --- Form Builder Settings ---
        register_setting( 'automaize_gb_settings_form', 'automaize_gb_options_form', array( 'sanitize_callback' => array( $this, 'sanitize_form_options' ) ) );

        add_settings_section(
            'automaize_gb_section_form_fields',
            __( 'Form Fields (Form Builder)', 'automaize-guestbook' ),
            array( $this, 'form_builder_section_callback' ),
            'automaize_gb_form_builder_settings'
        );

        // --- Anti-Spam Settings ---
        register_setting( 'automaize_gb_settings_antispam', 'automaize_gb_options_antispam', array( 'sanitize_callback' => array( $this, 'sanitize_antispam_options' ) ) );

        add_settings_section(
            'automaize_gb_section_antispam_core',
            __( 'Core Anti-Spam Features', 'automaize-guestbook' ),
            array( $this, 'antispam_section_callback' ),
            'automaize_gb_anti_spam_settings'
        );

        // Placeholder field for Form Builder
        add_settings_field(
            'form_fields_settings',
            __( 'Configure Form Fields', 'automaize-guestbook' ),
            array( $this, 'render_form_fields_settings' ),
            'automaize_gb_form_builder_settings',
            'automaize_gb_section_form_fields'
        );

        // Placeholder field for Anti-Spam
        add_settings_field(
            'antispam_settings',
            __( 'Anti-Spam Settings', 'automaize-guestbook' ),
            array( $this, 'render_antispam_settings' ),
            'automaize_gb_anti_spam_settings',
            'automaize_gb_section_antispam_core'
        );
    }

    /**
     * Renders the settings page HTML.
     */
    public function display_settings_page() {
        $this->current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab navigation only.
        if ( ! isset( $this->settings_tabs[ $this->current_tab ] ) ) {
            $this->current_tab = 'general';
        }
        ?>
        <div class="wrap automaize-gb-wrap">
            <h1><?php esc_html_e( 'Automaize Guestbook and Testimonials Settings', 'automaize-guestbook' ); ?></h1>
            <h2 class="nav-tab-wrapper">
                <?php $this->render_tabs(); ?>
            </h2>

            <form method="post" action="options.php">
                <?php
                switch ( $this->current_tab ) {
                    case 'general':
                        settings_fields( 'automaize_gb_settings_general' );
                        do_settings_sections( 'automaize_gb_general_settings' );
                        $this->render_general_tab();
                        break;
                    case 'form_builder':
                        settings_fields( 'automaize_gb_settings_form' );
                        do_settings_sections( 'automaize_gb_form_builder_settings' );
                        break;
                    case 'anti_spam':
                        settings_fields( 'automaize_gb_settings_antispam' );
                        do_settings_sections( 'automaize_gb_anti_spam_settings' );
                        $this->render_antispam_integrations();
                        break;
                    case 'import_export':
                        $this->render_import_export_tab();
                        break;
                }
                if ( 'import_export' !== $this->current_tab ) {
                    submit_button();
                }
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Renders the navigation tabs.
     */
    private function render_tabs() {
        $current_url = admin_url( 'admin.php?page=automaize-gb-settings' );
        foreach ( $this->settings_tabs as $tab_key => $tab_name ) {
            $active_class = ( $this->current_tab === $tab_key ) ? ' nav-tab-active' : '';
            echo '<a href="' . esc_url( $current_url . '&tab=' . $tab_key ) . '" class="nav-tab' . esc_attr( $active_class ) . '">' . esc_html( $tab_name ) . '</a>';
        }
    }

    // --- Render Callback Functions ---

    public function form_builder_section_callback() {
        echo '<p>' . esc_html__( 'Select which fields are visible and required for visitors.', 'automaize-guestbook' ) . '</p>';
    }

    public function antispam_section_callback() {
        echo '<p>' . esc_html__( 'Configure core anti-spam features like Honeypot, Form Timeout and a quiz question. Every submission is additionally protected by a security token (nonce).', 'automaize-guestbook' ) . '</p>';
    }

    public function render_form_fields_settings() {
        $options = wp_parse_args( (array) get_option( 'automaize_gb_options_form', array() ), $this->get_default_form_options() );

        $fields = array(
            'author_name'    => __( 'Name', 'automaize-guestbook' ),
            'author_email'   => __( 'Email', 'automaize-guestbook' ),
            'author_website' => __( 'Website/URL', 'automaize-guestbook' ),
            'image_upload'   => __( 'Image Upload', 'automaize-guestbook' ),
            'entry_content'  => __( 'Message Content', 'automaize-guestbook' ),
        );

        echo '<table class="form-table">';
        echo '<tr><th>' . esc_html__( 'Field', 'automaize-guestbook' ) . '</th><th>' . esc_html__( 'Enabled', 'automaize-guestbook' ) . '</th><th>' . esc_html__( 'Required', 'automaize-guestbook' ) . '</th></tr>';

        foreach ( $fields as $key => $label ) {
            $enabled_key  = $key . '_enabled';
            $required_key = $key . '_required';

            echo '<tr>';
            echo '<td>' . esc_html( $label ) . '</td>';
            /* translators: %s: form field name */
            $enabled_label = sprintf( __( '%s enabled', 'automaize-guestbook' ), $label );
            /* translators: %s: form field name */
            $required_label = sprintf( __( '%s required', 'automaize-guestbook' ), $label );

            echo '<td><input type="checkbox" name="automaize_gb_options_form[' . esc_attr( $enabled_key ) . ']" value="1" aria-label="' . esc_attr( $enabled_label ) . '" ' . checked( 1, $options[ $enabled_key ], false ) . ' /></td>';
            echo '<td><input type="checkbox" name="automaize_gb_options_form[' . esc_attr( $required_key ) . ']" value="1" aria-label="' . esc_attr( $required_label ) . '" ' . checked( 1, $options[ $required_key ], false ) . ' /></td>';
            echo '</tr>';
        }
        echo '</table>';
    }

    public function render_antispam_settings() {
        $options = wp_parse_args( (array) get_option( 'automaize_gb_options_antispam', array() ), $this->get_default_antispam_options() );

        // 1. Honeypot
        echo '<h3>' . esc_html__( 'Honeypot', 'automaize-guestbook' ) . '</h3>';
        echo '<label><input type="checkbox" name="automaize_gb_options_antispam[honeypot_enabled]" value="1" ' . checked( 1, $options['honeypot_enabled'], false ) . ' /> ' . esc_html__( 'Enable Honeypot field (recommended).', 'automaize-guestbook' ) . '</label><p class="description">' . esc_html__( 'Adds a hidden field that only bots will fill.', 'automaize-guestbook' ) . '</p>';

        // 2. Form Timeout
        echo '<h3>' . esc_html__( 'Form Timeout', 'automaize-guestbook' ) . '</h3>';
        echo '<label><input type="checkbox" name="automaize_gb_options_antispam[timeout_enabled]" value="1" ' . checked( 1, $options['timeout_enabled'], false ) . ' /> ' . esc_html__( 'Enable Form Timeout (mark as spam if submitted too quickly).', 'automaize-guestbook' ) . '</label><p class="description">' . esc_html__( 'Prevents submissions by automated scripts.', 'automaize-guestbook' ) . '</p>';

        // 3. Custom Quiz Question
        echo '<h3>' . esc_html__( 'Custom Quiz Question', 'automaize-guestbook' ) . '</h3>';
        echo '<label for="antispam_quiz_question">' . esc_html__( 'Question:', 'automaize-guestbook' ) . '</label>';
        echo '<input type="text" id="antispam_quiz_question" name="automaize_gb_options_antispam[quiz_question]" value="' . esc_attr( $options['quiz_question'] ) . '" class="regular-text" placeholder="' . esc_attr__( 'What is 2 + 2?', 'automaize-guestbook' ) . '" /><br />';

        echo '<label for="antispam_quiz_answer">' . esc_html__( 'Answer:', 'automaize-guestbook' ) . '</label>';
        echo '<input type="text" id="antispam_quiz_answer" name="automaize_gb_options_antispam[quiz_answer]" value="' . esc_attr( $options['quiz_answer'] ) . '" class="regular-text" placeholder="' . esc_attr__( '4', 'automaize-guestbook' ) . '" />';
    }

    public function render_antispam_integrations() {
        $options = wp_parse_args( (array) get_option( 'automaize_gb_options_antispam', array() ), $this->get_default_antispam_options() );

        echo '<h2>' . esc_html__( 'API Integrations & Blocklist', 'automaize-guestbook' ) . '</h2>';

        // 4. Akismet Integration
        echo '<h3>' . esc_html__( 'Akismet', 'automaize-guestbook' ) . '</h3>';
        echo '<label><input type="checkbox" name="automaize_gb_options_antispam[akismet_enabled]" value="1" ' . checked( 1, $options['akismet_enabled'], false ) . ' /> ' . esc_html__( 'Enable Akismet spam checking.', 'automaize-guestbook' ) . '</label><p class="description">' . esc_html__( 'Requires the Akismet plugin to be installed and active.', 'automaize-guestbook' ) . '</p>';

        // 5. Stop Forum Spam Integration
        echo '<h3>' . esc_html__( 'Stop Forum Spam', 'automaize-guestbook' ) . '</h3>';
        echo '<label><input type="checkbox" name="automaize_gb_options_antispam[sfs_enabled]" value="1" ' . checked( 1, $options['sfs_enabled'], false ) . ' /> ' . esc_html__( 'Enable Stop Forum Spam checking.', 'automaize-guestbook' ) . '</label><p class="description">' . esc_html__( 'Checks the IP address and email address against their global database of known spammers.', 'automaize-guestbook' ) . '</p>';

        // 6. Custom Blocklist
        echo '<h3>' . esc_html__( 'Custom Blocklist', 'automaize-guestbook' ) . '</h3>';
        echo '<p class="description">' . esc_html__( 'Enter words, IPs, or email addresses (one per line) to automatically mark entries as spam.', 'automaize-guestbook' ) . '</p>';
        echo '<textarea name="automaize_gb_options_antispam[blocklist_keywords]" rows="10" cols="50" class="large-text code">' . esc_textarea( $options['blocklist_keywords'] ) . '</textarea>';
    }

    /**
     * Renders the General tab content.
     */
    public function render_general_tab() {
        $options = wp_parse_args( (array) get_option( 'automaize_gb_options_general', array() ), $this->get_default_general_options() );
        ?>
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e( 'Require Login', 'automaize-guestbook' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="automaize_gb_options_general[require_login]" value="1" <?php checked( 1, $options['require_login'] ); ?> />
                        <?php esc_html_e( 'Only allow logged-in users to submit guestbook entries.', 'automaize-guestbook' ); ?>
                    </label>
                    <p class="description"><?php esc_html_e( 'When enabled, visitors who are not logged in will see a login prompt instead of the submission form.', 'automaize-guestbook' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Auto-Approve Entries', 'automaize-guestbook' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="automaize_gb_options_general[auto_approve]" value="1" <?php checked( 1, $options['auto_approve'] ); ?> />
                        <?php esc_html_e( 'Automatically approve new entries (skip moderation).', 'automaize-guestbook' ); ?>
                    </label>
                    <p class="description"><?php esc_html_e( 'When enabled, submitted entries are published immediately without admin review. Entries flagged as spam are still held back.', 'automaize-guestbook' ); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Renders the Import/Export tab content.
     */
    public function render_import_export_tab() {
        echo '<h2>' . esc_html__( 'Data Management', 'automaize-guestbook' ) . '</h2>';
        echo '<p>' . esc_html__( 'Import of older guestbook entries (CSV) is handled on a dedicated menu page.', 'automaize-guestbook' ) . '</p>';
        echo '<a href="' . esc_url( admin_url( 'admin.php?page=automaize-gb-import' ) ) . '" class="button button-secondary">' . esc_html__( 'Go to CSV Import Page', 'automaize-guestbook' ) . '</a>';
    }

    /**
     * Get default settings for the General tab.
     */
    public function get_default_general_options() {
        return array(
            'require_login' => 0,
            'auto_approve'  => 0,
        );
    }

    /**
     * Get default settings for the Form Builder.
     */
    public function get_default_form_options() {
        return array(
            'author_name_enabled'     => 1,
            'author_name_required'    => 1,
            'author_email_enabled'    => 1,
            'author_email_required'   => 1,
            'author_website_enabled'  => 0,
            'author_website_required' => 0,
            'image_upload_enabled'    => 1,
            'image_upload_required'   => 0,
            'entry_content_enabled'   => 1,
            'entry_content_required'  => 1,
        );
    }

    /**
     * Get default settings for Anti-Spam.
     */
    public function get_default_antispam_options() {
        return array(
            'honeypot_enabled'   => 1,
            'timeout_enabled'    => 1,
            'quiz_question'      => '',
            'quiz_answer'        => '',
            'akismet_enabled'    => 0,
            'sfs_enabled'        => 0,
            'blocklist_keywords' => '',
        );
    }

    /**
     * Sanitizes and validates settings submitted from the General tab.
     */
    public function sanitize_general_options( $input ) {
        $clean = $this->get_default_general_options();
        $clean['require_login'] = isset( $input['require_login'] ) ? 1 : 0;
        $clean['auto_approve']  = isset( $input['auto_approve'] )  ? 1 : 0;
        return $clean;
    }

    /**
     * Sanitizes and validates settings submitted from the Anti-Spam tab.
     */
    public function sanitize_antispam_options( $input ) {
        $clean = $this->get_default_antispam_options();

        $clean['honeypot_enabled'] = isset( $input['honeypot_enabled'] ) ? 1 : 0;
        $clean['timeout_enabled']  = isset( $input['timeout_enabled'] ) ? 1 : 0;
        $clean['akismet_enabled']  = isset( $input['akismet_enabled'] ) ? 1 : 0;
        $clean['sfs_enabled']      = isset( $input['sfs_enabled'] ) ? 1 : 0;

        $clean['quiz_question']      = isset( $input['quiz_question'] ) ? sanitize_text_field( $input['quiz_question'] ) : '';
        $clean['quiz_answer']        = isset( $input['quiz_answer'] ) ? sanitize_text_field( $input['quiz_answer'] ) : '';
        $clean['blocklist_keywords'] = isset( $input['blocklist_keywords'] ) ? sanitize_textarea_field( $input['blocklist_keywords'] ) : '';

        return $clean;
    }

    /**
     * Sanitizes and validates settings submitted from the Form Builder tab.
     */
    public function sanitize_form_options( $input ) {
        $clean = $this->get_default_form_options();

        foreach ( $clean as $key => $default_value ) {
            $clean[ $key ] = isset( $input[ $key ] ) ? 1 : 0;
        }

        // If a field is required, it must also be enabled.
        foreach ( array( 'author_name', 'author_email', 'author_website', 'image_upload', 'entry_content' ) as $field ) {
            if ( $clean[ $field . '_required' ] ) {
                $clean[ $field . '_enabled' ] = 1;
            }
        }

        return $clean;
    }
}
