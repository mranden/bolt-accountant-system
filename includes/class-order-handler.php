<?php
/**
 * Order handler for e-conomic invoices
 */

if (!defined('ABSPATH')) {
    exit;
}

class Economic_Invoices_Order_Handler {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Hook into WooCommerce order status changes
        add_action('woocommerce_order_status_completed', array($this, 'handle_order_completed'), 10, 1);
        
        // Add admin order actions
        add_action('woocommerce_order_actions', array($this, 'add_order_actions'));
        add_action('woocommerce_order_action_economic_create_invoice', array($this, 'create_invoice_for_order'));
        
        // Add meta box to show invoice status
        add_action('add_meta_boxes', array($this, 'add_invoice_meta_box'));
        
        // Add AJAX handler for manual invoice creation
        add_action('wp_ajax_economic_create_invoice', array($this, 'ajax_create_invoice'));
    }
    
    /**
     * Handle order completed
     */
    public function handle_order_completed($order_id) {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            return;
        }
        
        // Check if invoice already created
        if (Economic_Invoices_Logger::has_successful_invoice($order_id)) {
            Economic_Invoices_Logger::log(
                $order_id,
                'skipped',
                'Invoice already exists for this order'
            );
            return;
        }
        
        // Create invoice
        $this->create_invoice($order);
    }
    
    /**
     * Create invoice for order
     */
    public function create_invoice($order) {
        $order_id = $order->get_id();
        
        try {
            $api = new Economic_Invoices_API();
            $settings = $api->get_settings();
            
            // Log start
            Economic_Invoices_Logger::log(
                $order_id,
                'processing',
                'Starting invoice creation'
            );
            
            // Step 1: Get or create customer
            $customer_number = $api->get_or_create_customer($order);
            
            if (!$customer_number) {
                throw new Exception('Failed to get or create customer in e-conomic');
            }
            
            Economic_Invoices_Logger::log(
                $order_id,
                'processing',
                'Customer number obtained: ' . $customer_number
            );
            
            // Step 2: Create draft invoice
            $draft_invoice = $api->create_draft_invoice($order, $customer_number);
            
            if (is_wp_error($draft_invoice)) {
                throw new Exception($draft_invoice->get_error_message());
            }
            
            if (!isset($draft_invoice['draftInvoiceNumber'])) {
                throw new Exception('Failed to create draft invoice - no invoice number returned');
            }
            
            $draft_invoice_number = $draft_invoice['draftInvoiceNumber'];
            
            Economic_Invoices_Logger::log(
                $order_id,
                'processing',
                'Draft invoice created: ' . $draft_invoice_number,
                $draft_invoice
            );
            
            // Save draft invoice number to order meta
            $order->update_meta_data('_economic_draft_invoice_number', $draft_invoice_number);
            $order->update_meta_data('_economic_customer_number', $customer_number);
            $order->save();
            
            // Step 3: Book the invoice (if auto-send is enabled or always book)
            $auto_send = isset($settings['enable_auto_send']) && $settings['enable_auto_send'] === '1';
            
            $booked_invoice = $api->book_invoice($draft_invoice_number);
            
            if (is_wp_error($booked_invoice)) {
                throw new Exception('Failed to book invoice: ' . $booked_invoice->get_error_message());
            }
            
            if (!isset($booked_invoice['bookedInvoiceNumber'])) {
                throw new Exception('Failed to book invoice - no invoice number returned');
            }
            
            $booked_invoice_number = $booked_invoice['bookedInvoiceNumber'];
            
            Economic_Invoices_Logger::log(
                $order_id,
                'processing',
                'Invoice booked: ' . $booked_invoice_number,
                $booked_invoice
            );
            
            // Save booked invoice number to order meta
            $order->update_meta_data('_economic_booked_invoice_number', $booked_invoice_number);
            $order->save();
            
            // Step 4: Send invoice if auto-send is enabled
            if ($auto_send) {
                $send_result = $api->send_invoice($booked_invoice_number);
                
                if (is_wp_error($send_result)) {
                    Economic_Invoices_Logger::log(
                        $order_id,
                        'warning',
                        'Invoice created but failed to send: ' . $send_result->get_error_message(),
                        null,
                        null,
                        $booked_invoice_number
                    );
                } else {
                    Economic_Invoices_Logger::log(
                        $order_id,
                        'success',
                        'Invoice created, booked, and sent successfully',
                        null,
                        $send_result,
                        $booked_invoice_number
                    );
                }
            } else {
                Economic_Invoices_Logger::log(
                    $order_id,
                    'success',
                    'Invoice created and booked successfully (auto-send disabled)',
                    null,
                    $booked_invoice,
                    $booked_invoice_number
                );
            }
            
            // Add order note
            $order->add_order_note(
                sprintf(
                    __('E-conomic invoice created successfully. Invoice number: %s', 'e-conomic-invoices'),
                    $booked_invoice_number
                )
            );
            
            return true;
            
        } catch (Exception $e) {
            Economic_Invoices_Logger::log(
                $order_id,
                'error',
                $e->getMessage()
            );
            
            // Add order note
            $order->add_order_note(
                sprintf(
                    __('Failed to create e-conomic invoice: %s', 'e-conomic-invoices'),
                    $e->getMessage()
                )
            );
            
            return false;
        }
    }
    
    /**
     * Add order actions
     */
    public function add_order_actions($actions) {
        $actions['economic_create_invoice'] = __('Create e-conomic invoice', 'e-conomic-invoices');
        return $actions;
    }
    
    /**
     * Create invoice for order action
     */
    public function create_invoice_for_order($order) {
        $this->create_invoice($order);
    }
    
    /**
     * Add invoice meta box
     */
    public function add_invoice_meta_box() {
        $screen = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController') 
            && wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled()
            ? wc_get_page_screen_id('shop-order')
            : 'shop_order';
        
        add_meta_box(
            'economic_invoice_info',
            __('E-conomic Invoice', 'e-conomic-invoices'),
            array($this, 'render_invoice_meta_box'),
            $screen,
            'side',
            'high'
        );
    }
    
    /**
     * Render invoice meta box
     */
    public function render_invoice_meta_box($post_or_order) {
        // Support both traditional and HPOS orders
        if ($post_or_order instanceof \WP_Post) {
            $order = wc_get_order($post_or_order->ID);
        } elseif (is_int($post_or_order)) {
            $order = wc_get_order($post_or_order);
        } else {
            $order = $post_or_order;
        }
        
        if (!$order || !is_a($order, 'WC_Order')) {
            return;
        }
        
        $order_id = $order->get_id();
        $draft_invoice_number = $order->get_meta('_economic_draft_invoice_number');
        $booked_invoice_number = $order->get_meta('_economic_booked_invoice_number');
        $customer_number = $order->get_meta('_economic_customer_number');
        
        ?>
        <div class="economic-invoice-info">
            <?php if ($customer_number) : ?>
                <p>
                    <strong><?php _e('Customer Number:', 'e-conomic-invoices'); ?></strong><br>
                    <?php echo esc_html($customer_number); ?>
                </p>
            <?php endif; ?>
            
            <?php if ($draft_invoice_number) : ?>
                <p>
                    <strong><?php _e('Draft Invoice Number:', 'e-conomic-invoices'); ?></strong><br>
                    <?php echo esc_html($draft_invoice_number); ?>
                </p>
            <?php endif; ?>
            
            <?php if ($booked_invoice_number) : ?>
                <p>
                    <strong><?php _e('Booked Invoice Number:', 'e-conomic-invoices'); ?></strong><br>
                    <span style="color: green; font-weight: bold;">
                        <?php echo esc_html($booked_invoice_number); ?>
                    </span>
                </p>
            <?php endif; ?>
            
            <?php if (!$booked_invoice_number) : ?>
                <p>
                    <button type="button" class="button button-primary" id="economic-create-invoice-btn" 
                            data-order-id="<?php echo esc_attr($order_id); ?>">
                        <?php _e('Create Invoice Now', 'e-conomic-invoices'); ?>
                    </button>
                    <span class="spinner" style="float: none; margin: 0 10px;"></span>
                </p>
                
                <script type="text/javascript">
                jQuery(document).ready(function($) {
                    $('#economic-create-invoice-btn').on('click', function() {
                        var button = $(this);
                        var spinner = button.next('.spinner');
                        var orderId = button.data('order-id');
                        
                        button.prop('disabled', true);
                        spinner.addClass('is-active');
                        
                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'economic_create_invoice',
                                order_id: orderId,
                                nonce: '<?php echo wp_create_nonce("economic_create_invoice"); ?>'
                            },
                            success: function(response) {
                                spinner.removeClass('is-active');
                                if (response.success) {
                                    alert('<?php _e('Invoice created successfully!', 'e-conomic-invoices'); ?>');
                                    location.reload();
                                } else {
                                    alert('<?php _e('Failed to create invoice: ', 'e-conomic-invoices'); ?>' + response.data);
                                    button.prop('disabled', false);
                                }
                            },
                            error: function() {
                                spinner.removeClass('is-active');
                                alert('<?php _e('An error occurred. Please try again.', 'e-conomic-invoices'); ?>');
                                button.prop('disabled', false);
                            }
                        });
                    });
                });
                </script>
            <?php endif; ?>
            
            <hr>
            
            <h4><?php _e('Invoice Log', 'e-conomic-invoices'); ?></h4>
            <?php
            $logs = Economic_Invoices_Logger::get_order_logs($order_id);
            
            if (empty($logs)) {
                echo '<p>' . __('No logs found.', 'e-conomic-invoices') . '</p>';
            } else {
                echo '<ul style="margin: 0; padding-left: 20px; font-size: 11px;">';
                foreach ($logs as $log) {
                    $status_color = $log->status === 'success' ? 'green' : ($log->status === 'error' ? 'red' : 'orange');
                    echo '<li>';
                    echo '<span style="color: ' . esc_attr($status_color) . ';">' . esc_html(ucfirst($log->status)) . '</span>: ';
                    echo esc_html($log->message);
                    echo '<br><small>' . esc_html($log->created_at) . '</small>';
                    echo '</li>';
                }
                echo '</ul>';
            }
            ?>
        </div>
        <?php
    }
    
    /**
     * AJAX create invoice
     */
    public function ajax_create_invoice() {
        check_ajax_referer('economic_create_invoice', 'nonce');
        
        if (!current_user_can('edit_shop_orders')) {
            wp_send_json_error(__('Permission denied', 'e-conomic-invoices'));
        }
        
        $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
        
        if (!$order_id) {
            wp_send_json_error(__('Invalid order ID', 'e-conomic-invoices'));
        }
        
        $order = wc_get_order($order_id);
        
        if (!$order) {
            wp_send_json_error(__('Order not found', 'e-conomic-invoices'));
        }
        
        $result = $this->create_invoice($order);
        
        if ($result) {
            wp_send_json_success(__('Invoice created successfully', 'e-conomic-invoices'));
        } else {
            wp_send_json_error(__('Failed to create invoice. Check the logs for details.', 'e-conomic-invoices'));
        }
    }
}
