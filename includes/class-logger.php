<?php
/**
 * Logger class for e-conomic invoices
 */

if (!defined('ABSPATH')) {
    exit;
}

class Economic_Invoices_Logger {
    
    /**
     * Log invoice creation attempt
     */
    public static function log($order_id, $status, $message = '', $request_data = null, $response_data = null, $invoice_number = null) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'economic_invoice_log';
        
        $data = array(
            'order_id' => $order_id,
            'status' => $status,
            'message' => $message,
            'invoice_number' => $invoice_number,
            'request_data' => $request_data ? json_encode($request_data) : null,
            'response_data' => $response_data ? json_encode($response_data) : null,
        );
        
        $format = array('%d', '%s', '%s', '%s', '%s', '%s');
        
        $wpdb->insert($table_name, $data, $format);
        
        // Also log to WordPress debug log if WP_DEBUG is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $log_message = sprintf(
                'E-conomic Invoice - Order #%d: %s - %s',
                $order_id,
                $status,
                $message
            );
            error_log($log_message);
        }
    }
    
    /**
     * Get logs for an order
     */
    public static function get_order_logs($order_id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'economic_invoice_log';
        
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table_name WHERE order_id = %d ORDER BY created_at DESC",
                $order_id
            )
        );
    }
    
    /**
     * Get recent logs
     */
    public static function get_recent_logs($limit = 50) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'economic_invoice_log';
        
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table_name ORDER BY created_at DESC LIMIT %d",
                $limit
            )
        );
    }
    
    /**
     * Check if order has successful invoice
     */
    public static function has_successful_invoice($order_id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'economic_invoice_log';
        
        $result = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $table_name WHERE order_id = %d AND status = 'success'",
                $order_id
            )
        );
        
        return $result > 0;
    }
}
