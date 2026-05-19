<?php
/**
 * Plugin Name: E-conomic Invoices for WooCommerce
 * Plugin URI: https://jesmadsen.com
 * Description: Automatically sends invoices to e-conomic when WooCommerce orders are completed
 * Version: 1.0.0
 * Author: Jes Madsen
 * Author URI: https://jesmadsen.com
 * Text Domain: e-conomic-invoices
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('ECONOMIC_INVOICES_VERSION', '1.0.0');
define('ECONOMIC_INVOICES_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ECONOMIC_INVOICES_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ECONOMIC_INVOICES_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
class Economic_Invoices_Plugin {
    
    /**
     * Single instance of the class
     */
    private static $instance = null;
    
    /**
     * Get instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        // Check if WooCommerce is active
        add_action('plugins_loaded', array($this, 'init'));
        
        // Activation hook
        register_activation_hook(__FILE__, array($this, 'activate'));
        
        // Deactivation hook
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
            return;
        }
        
        // Declare HPOS compatibility
        add_action('before_woocommerce_init', array($this, 'declare_hpos_compatibility'));
        
        // Load classes
        $this->load_dependencies();
        
        // Initialize classes
        if (is_admin()) {
            new Economic_Invoices_Settings();
        }
        
        new Economic_Invoices_Order_Handler();
        
        // Load text domain
        load_plugin_textdomain('e-conomic-invoices', false, dirname(ECONOMIC_INVOICES_PLUGIN_BASENAME) . '/languages');
    }
    
    /**
     * Declare HPOS compatibility
     */
    public function declare_hpos_compatibility() {
        if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }
    
    /**
     * Load dependencies
     */
    private function load_dependencies() {
        require_once ECONOMIC_INVOICES_PLUGIN_DIR . 'includes/class-economic-api.php';
        require_once ECONOMIC_INVOICES_PLUGIN_DIR . 'includes/class-order-handler.php';
        require_once ECONOMIC_INVOICES_PLUGIN_DIR . 'includes/class-logger.php';
        
        if (is_admin()) {
            require_once ECONOMIC_INVOICES_PLUGIN_DIR . 'includes/class-settings.php';
        }
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Create log table if needed
        global $wpdb;
        $table_name = $wpdb->prefix . 'economic_invoice_log';
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            order_id bigint(20) NOT NULL,
            invoice_number varchar(100) DEFAULT NULL,
            status varchar(50) NOT NULL,
            message text,
            request_data longtext,
            response_data longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY order_id (order_id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clean up if needed
    }
    
    /**
     * WooCommerce missing notice
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php _e('E-conomic Invoices requires WooCommerce to be installed and active.', 'e-conomic-invoices'); ?></p>
        </div>
        <?php
    }
}

// Initialize the plugin
Economic_Invoices_Plugin::get_instance();
