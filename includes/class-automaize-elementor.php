<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Automaize_Elementor
 *
 * Handles the Elementor integration for the Automaize Guestbook plugin.
 * This class is always loaded, but it only hooks into elementor/widgets/register,
 * so the widget class (which extends \Elementor\Widget_Base) is only loaded when
 * Elementor (3.5+) is active.
 */
class Automaize_Elementor {

    private static $instance = null;

    public static function get_instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
    }

    /**
     * Registers our widget with Elementor's widget manager.
     *
     * @param \Elementor\Widgets_Manager $widgets_manager
     */
    public function register_widgets( $widgets_manager ) {
        require_once AUTOMAIZE_GB_PLUGIN_DIR . 'widgets/class-automaize-elementor-widget.php';
        $widgets_manager->register( new Automaize_Elementor_Widget() );
    }
}
