<?php
/**
 * E-conomic API client
 */

if (!defined('ABSPATH')) {
    exit;
}

class Economic_Invoices_API {
    
    /**
     * API Base URL
     */
    private $api_base_url = 'https://restapi.e-conomic.com';
    
    /**
     * API credentials
     */
    private $app_secret_token;
    private $grant_token;
    
    /**
     * Settings
     */
    private $settings;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->settings = get_option('economic_invoices_settings', array());
        $this->app_secret_token = isset($this->settings['api_app_secret_token']) ? $this->settings['api_app_secret_token'] : '';
        $this->grant_token = isset($this->settings['api_grant_token']) ? $this->settings['api_grant_token'] : '';
    }
    
    /**
     * Test API connection
     */
    public function test_connection() {
        $response = $this->make_request('GET', '/self');
        return !is_wp_error($response);
    }
    
    /**
     * Create or get customer
     */
    public function get_or_create_customer($order) {
        // First, try to find existing customer by email
        $customer_email = $order->get_billing_email();
        
        $existing_customer = $this->find_customer_by_email($customer_email);
        
        if ($existing_customer) {
            return $existing_customer['customerNumber'];
        }
        
        // If no customer found, create a new one
        return $this->create_customer($order);
    }
    
    /**
     * Find customer by email
     */
    private function find_customer_by_email($email) {
        $response = $this->make_request('GET', '/customers?filter=email$eq:' . urlencode($email));
        
        if (is_wp_error($response)) {
            return false;
        }
        
        if (isset($response['collection']) && !empty($response['collection'])) {
            return $response['collection'][0];
        }
        
        return false;
    }
    
    /**
     * Create customer in e-conomic
     */
    private function create_customer($order) {
        $customer_data = array(
            'currency' => $order->get_currency(),
            'paymentTerms' => array(
                'paymentTermsNumber' => isset($this->settings['payment_terms_number']) ? intval($this->settings['payment_terms_number']) : 1
            ),
            'customerGroup' => array(
                'customerGroupNumber' => 1
            ),
            'vatZone' => array(
                'vatZoneNumber' => 1
            ),
            'name' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
            'email' => $order->get_billing_email(),
            'address' => $order->get_billing_address_1(),
            'zip' => $order->get_billing_postcode(),
            'city' => $order->get_billing_city(),
            'country' => $order->get_billing_country(),
        );
        
        // Add company name if available
        $company = $order->get_billing_company();
        if (!empty($company)) {
            $customer_data['name'] = $company;
            $customer_data['corporateIdentificationNumber'] = $order->get_meta('_billing_cvr', true);
        }
        
        // Add phone if available
        $phone = $order->get_billing_phone();
        if (!empty($phone)) {
            $customer_data['telephoneAndFaxNumber'] = $phone;
        }
        
        $response = $this->make_request('POST', '/customers', $customer_data);
        
        if (is_wp_error($response)) {
            return false;
        }
        
        return isset($response['customerNumber']) ? $response['customerNumber'] : false;
    }
    
    /**
     * Create draft invoice
     */
    public function create_draft_invoice($order, $customer_number) {
        $invoice_data = array(
            'date' => current_time('Y-m-d'),
            'currency' => $order->get_currency(),
            'exchangeRate' => 100,
            'paymentTerms' => array(
                'paymentTermsNumber' => isset($this->settings['payment_terms_number']) ? intval($this->settings['payment_terms_number']) : 1
            ),
            'customer' => array(
                'customerNumber' => $customer_number
            ),
            'recipient' => array(
                'name' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
                'address' => $order->get_billing_address_1(),
                'zip' => $order->get_billing_postcode(),
                'city' => $order->get_billing_city(),
                'country' => $order->get_billing_country(),
                'vatZone' => array(
                    'vatZoneNumber' => 1
                )
            ),
            'layout' => array(
                'layoutNumber' => isset($this->settings['layout_number']) ? intval($this->settings['layout_number']) : 1
            ),
            'lines' => $this->get_invoice_lines($order)
        );
        
        // Add company name if available
        $company = $order->get_billing_company();
        if (!empty($company)) {
            $invoice_data['recipient']['name'] = $company;
        }
        
        // Add notes
        $customer_note = $order->get_customer_note();
        if (!empty($customer_note)) {
            $invoice_data['notes'] = array(
                'textLine1' => $customer_note
            );
        }
        
        // Add reference (order number)
        $invoice_data['references'] = array(
            'other' => 'Order #' . $order->get_order_number()
        );
        
        $response = $this->make_request('POST', '/invoices/drafts', $invoice_data);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return $response;
    }
    
    /**
     * Get invoice lines from order
     */
    private function get_invoice_lines($order) {
        $lines = array();
        $line_number = 1;
        
        // Get default product number
        $default_product_number = isset($this->settings['product_number']) ? $this->settings['product_number'] : '';
        
        // Add order items
        foreach ($order->get_items() as $item_id => $item) {
            $product = $item->get_product();
            $quantity = $item->get_quantity();
            $unit_price = $item->get_subtotal() / $quantity;
            
            // Get product SKU or use default
            $product_number = $product ? $product->get_sku() : $default_product_number;
            if (empty($product_number)) {
                $product_number = $default_product_number;
            }
            
            $line_data = array(
                'lineNumber' => $line_number,
                'description' => $item->get_name(),
                'quantity' => $quantity,
                'unitNetPrice' => round($unit_price, 2)
            );
            
            // Add product if we have a product number
            if (!empty($product_number)) {
                $line_data['product'] = array(
                    'productNumber' => $product_number
                );
            } else {
                // If no product number, we need to specify a unit
                $line_data['unit'] = array(
                    'unitNumber' => 1
                );
            }
            
            $lines[] = $line_data;
            $line_number++;
        }
        
        // Add shipping as a line item
        if ($order->get_shipping_total() > 0) {
            $lines[] = array(
                'lineNumber' => $line_number,
                'description' => __('Shipping', 'e-conomic-invoices'),
                'quantity' => 1,
                'unitNetPrice' => round($order->get_shipping_total(), 2),
                'unit' => array(
                    'unitNumber' => 1
                )
            );
            $line_number++;
        }
        
        // Add fees
        foreach ($order->get_fees() as $fee) {
            $lines[] = array(
                'lineNumber' => $line_number,
                'description' => $fee->get_name(),
                'quantity' => 1,
                'unitNetPrice' => round($fee->get_total(), 2),
                'unit' => array(
                    'unitNumber' => 1
                )
            );
            $line_number++;
        }
        
        return $lines;
    }
    
    /**
     * Book draft invoice
     */
    public function book_invoice($draft_invoice_number) {
        $response = $this->make_request('POST', '/invoices/drafts/' . $draft_invoice_number . '/book');
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return $response;
    }
    
    /**
     * Send invoice via email
     */
    public function send_invoice($booked_invoice_number) {
        $send_data = array(
            'message' => __('Thank you for your order.', 'e-conomic-invoices')
        );
        
        $response = $this->make_request('POST', '/invoices/booked/' . $booked_invoice_number . '/send', $send_data);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return $response;
    }
    
    /**
     * Make API request
     */
    private function make_request($method, $endpoint, $data = null) {
        if (empty($this->app_secret_token) || empty($this->grant_token)) {
            return new WP_Error('missing_credentials', __('E-conomic API credentials are not configured.', 'e-conomic-invoices'));
        }
        
        $url = $this->api_base_url . $endpoint;
        
        $args = array(
            'method' => $method,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-AppSecretToken' => $this->app_secret_token,
                'X-AgreementGrantToken' => $this->grant_token,
            ),
            'timeout' => 30,
        );
        
        if ($data !== null) {
            $args['body'] = json_encode($data);
        }
        
        $response = wp_remote_request($url, $args);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        // Decode JSON response
        $decoded = json_decode($body, true);
        
        // Check for errors
        if ($status_code < 200 || $status_code >= 300) {
            $error_message = isset($decoded['message']) ? $decoded['message'] : 'Unknown API error';
            
            // Log detailed error if available
            if (isset($decoded['errors']) && is_array($decoded['errors'])) {
                $error_details = array();
                foreach ($decoded['errors'] as $error) {
                    if (isset($error['message'])) {
                        $error_details[] = $error['message'];
                    }
                }
                if (!empty($error_details)) {
                    $error_message .= ': ' . implode(', ', $error_details);
                }
            }
            
            return new WP_Error('api_error', $error_message, array('status' => $status_code, 'response' => $decoded));
        }
        
        return $decoded;
    }
    
    /**
     * Get settings
     */
    public function get_settings() {
        return $this->settings;
    }
}
