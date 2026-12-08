<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Elementor_Widget
 *
 * Registers an Elementor widget that wraps the [automaize_guestbook] shortcode.
 * Requires Elementor 3.5+ (elementor/widgets/register hook).
 */
class Automaize_Elementor_Widget extends \Elementor\Widget_Base {

    /**
     * Frontend stylesheet the widget needs (registered by Automaize_Frontend).
     */
    public function get_style_depends() {
        return array( 'automaize-gb-frontend-style' );
    }

    /**
     * Frontend script the widget needs (registered by Automaize_Frontend).
     */
    public function get_script_depends() {
        return array( 'automaize-gb-frontend-script' );
    }

    /**
     * Unique widget name (slug).
     */
    public function get_name() {
        return 'automaize_guestbook';
    }

    /**
     * Widget title shown in the panel.
     */
    public function get_title() {
        return __( 'Automaize Guestbook', 'automaize-guestbook' );
    }

    /**
     * Widget icon (Elementor eicon or dashicon class).
     */
    public function get_icon() {
        return 'eicon-testimonial';
    }

    /**
     * Panel category.
     */
    public function get_categories() {
        return array( 'general' );
    }

    /**
     * Search keywords.
     */
    public function get_keywords() {
        return array( 'guestbook', 'testimonial', 'review', 'automaize' );
    }

    /**
     * Registers widget controls (settings fields in the Elementor panel).
     */
    protected function register_controls() {

        // --- Content Section ---
        $this->start_controls_section(
            'section_content',
            array(
                'label' => __( 'Guestbook Settings', 'automaize-guestbook' ),
                'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
            )
        );

        $this->add_control(
            'book_id',
            array(
                'label'       => __( 'Guestbook ID', 'automaize-guestbook' ),
                'type'        => \Elementor\Controls_Manager::NUMBER,
                'default'     => 1,
                'min'         => 1,
                'step'        => 1,
                'description' => __( 'Display entries from this Guestbook ID. Use different IDs for multiple guestbooks.', 'automaize-guestbook' ),
            )
        );

        $this->add_control(
            'view',
            array(
                'label'   => __( 'Display', 'automaize-guestbook' ),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => 'both',
                'options' => array(
                    'both' => __( 'Form + Entries List', 'automaize-guestbook' ),
                    'form' => __( 'Form only', 'automaize-guestbook' ),
                    'list' => __( 'Entries list only', 'automaize-guestbook' ),
                ),
            )
        );

        $this->add_control(
            'per_page',
            array(
                'label'      => __( 'Entries per Page', 'automaize-guestbook' ),
                'type'       => \Elementor\Controls_Manager::NUMBER,
                'default'    => 10,
                'min'        => 1,
                'max'        => 100,
                'step'       => 1,
                'condition'  => array(
                    'view' => array( 'both', 'list' ),
                ),
            )
        );

        $this->end_controls_section();
    }

    /**
     * Renders the widget output on the frontend.
     */
    protected function render() {
        $settings = $this->get_settings_for_display();

        $book_id  = absint( $settings['book_id'] );
        $per_page = absint( $settings['per_page'] );
        $view     = sanitize_key( $settings['view'] );

        if ( $book_id < 1 ) {
            $book_id = 1;
        }
        if ( $per_page < 1 ) {
            $per_page = 10;
        }
        if ( ! in_array( $view, array( 'both', 'form', 'list' ), true ) ) {
            $view = 'both';
        }

        echo do_shortcode(
            sprintf(
                '[automaize_guestbook book_id="%d" per_page="%d" view="%s"]',
                $book_id,
                $per_page,
                esc_attr( $view )
            )
        );
    }

    /**
     * Renders the widget output in the Elementor editor (live preview).
     * For a form-based widget, showing a placeholder is cleaner than rendering the full form.
     */
    protected function content_template() {
        ?>
        <# var view = settings.view; #>
        <div style="border: 2px dashed #c2cbce; padding: 20px; text-align: center; color: #888; background: #f9f9f9;">
            <span class="eicon-testimonial" style="font-size: 2em; display: block; margin-bottom: 8px;"></span>
            <strong><?php echo esc_html__( 'Guestbook & Testimonials', 'automaize-guestbook' ); ?></strong><br />
            <small>
                <?php echo esc_html__( 'Book ID:', 'automaize-guestbook' ); ?> {{ settings.book_id }} &mdash;
                <?php echo esc_html__( 'Show:', 'automaize-guestbook' ); ?> {{ settings.view }}
            </small>
        </div>
        <?php
    }
}
