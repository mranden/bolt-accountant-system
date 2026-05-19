<?php
/**
 * Settings page for e-conomic invoices
 */

if (!defined('ABSPATH')) {
    exit;
}

class Economic_Invoices_Settings {
    
    /**
     * Settings page slug
     */
    private $page_slug = 'economic-invoices-settings';
    
    /**
     * Options group
     */
    private $option_group = 'economic_invoices_options';
    
    /**
     * Option name
     */
    private $option_name = 'economic_invoices_settings';
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_menu_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_filter('plugin_action_links_' . ECONOMIC_INVOICES_PLUGIN_BASENAME, array($this, 'add_settings_link'));
    }
    
    /**
     * Add settings link on plugins page
     */
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=' . $this->page_slug) . '">' . __('Settings', 'e-conomic-invoices') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
    
    /**
     * Add menu page
     */
    public function add_menu_page() {
        add_submenu_page(
            'woocommerce',
            __('E-conomic Invoices', 'e-conomic-invoices'),
            __('E-conomic Invoices', 'e-conomic-invoices'),
            'manage_woocommerce',
            $this->page_slug,
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting(
            $this->option_group,
            $this->option_name,
            array($this, 'sanitize_settings')
        );
        
        // API Settings Section
        add_settings_section(
            'economic_api_section',
            __('E-conomic API Settings', 'e-conomic-invoices'),
            array($this, 'api_section_callback'),
            $this->page_slug
        );
        
        add_settings_field(
            'api_app_secret_token',
            __('App Secret Token', 'e-conomic-invoices'),
            array($this, 'api_token_callback'),
            $this->page_slug,
            'economic_api_section'
        );
        
        add_settings_field(
            'api_grant_token',
            __('Grant Token', 'e-conomic-invoices'),
            array($this, 'grant_token_callback'),
            $this->page_slug,
            'economic_api_section'
        );
        
        // Invoice Settings Section
        add_settings_section(
            'economic_invoice_section',
            __('Invoice Settings', 'e-conomic-invoices'),
            array($this, 'invoice_section_callback'),
            $this->page_slug
        );
        
        add_settings_field(
            'payment_terms_number',
            __('Payment Terms Number', 'e-conomic-invoices'),
            array($this, 'payment_terms_callback'),
            $this->page_slug,
            'economic_invoice_section'
        );
        
        add_settings_field(
            'customer_number',
            __('Default Customer Number', 'e-conomic-invoices'),
            array($this, 'customer_number_callback'),
            $this->page_slug,
            'economic_invoice_section'
        );
        
        add_settings_field(
            'product_number',
            __('Default Product Number', 'e-conomic-invoices'),
            array($this, 'product_number_callback'),
            $this->page_slug,
            'economic_invoice_section'
        );
        
        add_settings_field(
            'layout_number',
            __('Layout Number', 'e-conomic-invoices'),
            array($this, 'layout_number_callback'),
            $this->page_slug,
            'economic_invoice_section'
        );
        
        add_settings_field(
            'enable_auto_send',
            __('Auto-send Invoices', 'e-conomic-invoices'),
            array($this, 'auto_send_callback'),
            $this->page_slug,
            'economic_invoice_section'
        );
        
        add_settings_field(
            'enable_logging',
            __('Enable Detailed Logging', 'e-conomic-invoices'),
            array($this, 'enable_logging_callback'),
            $this->page_slug,
            'economic_invoice_section'
        );
    }
    
    /**
     * Section callbacks
     */
    public function api_section_callback() {
        echo '<p>' . __('Enter your e-conomic API credentials. You can get these from your e-conomic account settings.', 'e-conomic-invoices') . '</p>';
    }
    
    public function invoice_section_callback() {
        echo '<p>' . __('Configure how invoices should be created in e-conomic.', 'e-conomic-invoices') . '</p>';
    }
    
    /**
     * Field callbacks
     */
    public function api_token_callback() {
        $options = get_option($this->option_name);
        $value = isset($options['api_app_secret_token']) ? $options['api_app_secret_token'] : '';
        ?>
        <input type="text" name="<?php echo $this->option_name; ?>[api_app_secret_token]" 
               value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php _e('Your e-conomic App Secret Token', 'e-conomic-invoices'); ?></p>
        <?php
    }
    
    public function grant_token_callback() {
        $options = get_option($this->option_name);
        $value = isset($options['api_grant_token']) ? $options['api_grant_token'] : '';
        ?>
        <input type="text" name="<?php echo $this->option_name; ?>[api_grant_token]" 
               value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php _e('Your e-conomic Grant Token', 'e-conomic-invoices'); ?></p>
        <?php
    }
    
    public function payment_terms_callback() {
        $options = get_option($this->option_name);
        $value = isset($options['payment_terms_number']) ? $options['payment_terms_number'] : '1';
        ?>
        <input type="number" name="<?php echo $this->option_name; ?>[payment_terms_number]" 
               value="<?php echo esc_attr($value); ?>" class="small-text" min="1" />
        <p class="description"><?php _e('Payment terms number from e-conomic (default: 1)', 'e-conomic-invoices'); ?></p>
        <?php
    }
    
    public function customer_number_callback() {
        $options = get_option($this->option_name);
        $value = isset($options['customer_number']) ? $options['customer_number'] : '';
        ?>
        <input type="number" name="<?php echo $this->option_name; ?>[customer_number]" 
               value="<?php echo esc_attr($value); ?>" class="small-text" min="1" />
        <p class="description"><?php _e('Default customer number if not mapped from order', 'e-conomic-invoices'); ?></p>
        <?php
    }
    
    public function product_number_callback() {
        $options = get_option($this->option_name);
        $value = isset($options['product_number']) ? $options['product_number'] : '';
        ?>
        <input type="text" name="<?php echo $this->option_name; ?>[product_number]" 
               value="<?php echo esc_attr($value); ?>" class="regular-text" />
        <p class="description"><?php _e('Default product number for invoice lines', 'e-conomic-invoices'); ?></p>
        <?php
    }
    
    public function layout_number_callback() {
        $options = get_option($this->option_name);
        $value = isset($options['layout_number']) ? $options['layout_number'] : '1';
        ?>
        <input type="number" name="<?php echo $this->option_name; ?>[layout_number]" 
               value="<?php echo esc_attr($value); ?>" class="small-text" min="1" />
        <p class="description"><?php _e('Invoice layout number from e-conomic (default: 1)', 'e-conomic-invoices'); ?></p>
        <?php
    }
    
    public function auto_send_callback() {
        $options = get_option($this->option_name);
        $value = isset($options['enable_auto_send']) ? $options['enable_auto_send'] : '0';
        ?>
        <label>
            <input type="checkbox" name="<?php echo $this->option_name; ?>[enable_auto_send]" 
                   value="1" <?php checked($value, '1'); ?> />
            <?php _e('Automatically book and send invoices to customers', 'e-conomic-invoices'); ?>
        </label>
        <?php
    }
    
    public function enable_logging_callback() {
        $options = get_option($this->option_name);
        $value = isset($options['enable_logging']) ? $options['enable_logging'] : '1';
        ?>
        <label>
            <input type="checkbox" name="<?php echo $this->option_name; ?>[enable_logging]" 
                   value="1" <?php checked($value, '1'); ?> />
            <?php _e('Enable detailed logging of API requests and responses', 'e-conomic-invoices'); ?>
        </label>
        <?php
    }
    
    /**
     * Sanitize settings
     */
    public function sanitize_settings($input) {
        $sanitized = array();
        
        if (isset($input['api_app_secret_token'])) {
            $sanitized['api_app_secret_token'] = sanitize_text_field($input['api_app_secret_token']);
        }
        
        if (isset($input['api_grant_token'])) {
            $sanitized['api_grant_token'] = sanitize_text_field($input['api_grant_token']);
        }
        
        if (isset($input['payment_terms_number'])) {
            $sanitized['payment_terms_number'] = absint($input['payment_terms_number']);
        }
        
        if (isset($input['customer_number'])) {
            $sanitized['customer_number'] = absint($input['customer_number']);
        }
        
        if (isset($input['product_number'])) {
            $sanitized['product_number'] = sanitize_text_field($input['product_number']);
        }
        
        if (isset($input['layout_number'])) {
            $sanitized['layout_number'] = absint($input['layout_number']);
        }
        
        $sanitized['enable_auto_send'] = isset($input['enable_auto_send']) ? '1' : '0';
        $sanitized['enable_logging'] = isset($input['enable_logging']) ? '1' : '0';
        
        return $sanitized;
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        
        // Handle test connection
        if (isset($_POST['test_connection']) && check_admin_referer('economic_test_connection')) {
            $this->test_api_connection();
        }
        
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <?php settings_errors(); ?>
            
            <form method="post" action="options.php">
                <?php
                settings_fields($this->option_group);
                do_settings_sections($this->page_slug);
                submit_button();
                ?>
            </form>
            
            <hr>
            
            <h2><?php _e('Test API Connection', 'e-conomic-invoices'); ?></h2>
            <form method="post">
                <?php wp_nonce_field('economic_test_connection'); ?>
                <input type="hidden" name="test_connection" value="1">
                <?php submit_button(__('Test Connection', 'e-conomic-invoices'), 'secondary'); ?>
            </form>
            
            <hr>
            
            <h2><?php _e('Recent Logs', 'e-conomic-invoices'); ?></h2>
            <?php $this->render_recent_logs(); ?>
        </div>
        <?php
    }
    
    /**
     * Test API connection
     */
    private function test_api_connection() {
        $api = new Economic_Invoices_API();
        
        if ($api->test_connection()) {
            add_settings_error(
                $this->option_name,
                'test_success',
                __('Successfully connected to e-conomic API!', 'e-conomic-invoices'),
                'success'
            );
        } else {
            add_settings_error(
                $this->option_name,
                'test_error',
                __('Failed to connect to e-conomic API. Please check your credentials.', 'e-conomic-invoices'),
                'error'
            );
        }
    }
    
    /**
     * Render recent logs
     */
    private function render_recent_logs() {
        $logs = Economic_Invoices_Logger::get_recent_logs(20);
        
        if (empty($logs)) {
            echo '<p>' . __('No logs found.', 'e-conomic-invoices') . '</p>';
            return;
        }
        
        ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php _e('Date', 'e-conomic-invoices'); ?></th>
                    <th><?php _e('Order ID', 'e-conomic-invoices'); ?></th>
                    <th><?php _e('Status', 'e-conomic-invoices'); ?></th>
                    <th><?php _e('Invoice Number', 'e-conomic-invoices'); ?></th>
                    <th><?php _e('Message', 'e-conomic-invoices'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log) : ?>
                    <tr>
                        <td><?php echo esc_html($log->created_at); ?></td>
                        <td>
                            <a href="<?php echo admin_url('post.php?post=' . $log->order_id . '&action=edit'); ?>">
                                #<?php echo esc_html($log->order_id); ?>
                            </a>
                        </td>
                        <td>
                            <span class="status-<?php echo esc_attr($log->status); ?>">
                                <?php echo esc_html(ucfirst($log->status)); ?>
                            </span>
                        </td>
                        <td><?php echo esc_html($log->invoice_number ?: '-'); ?></td>
                        <td><?php echo esc_html($log->message); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }
}
