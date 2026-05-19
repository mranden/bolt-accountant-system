# E-conomic Invoices for WooCommerce

Automatically send invoices from WooCommerce to e-conomic when orders are completed.

## Features

- ✅ Automatically creates invoices in e-conomic when WooCommerce orders are completed
- ✅ Creates or finds customers in e-conomic automatically
- ✅ Maps WooCommerce order items to e-conomic invoice lines
- ✅ Optional auto-booking and sending of invoices
- ✅ Manual invoice creation from order page
- ✅ Comprehensive logging system
- ✅ Support for shipping, fees, and taxes
- ✅ Order meta box showing invoice status
- ✅ Admin settings page with test connection feature
- ✅ Compatible with WooCommerce High-Performance Order Storage (HPOS)

## Installation

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to WooCommerce → E-conomic Invoices to configure settings

## Configuration

### Required Settings

1. **App Secret Token**: Your e-conomic API app secret token
2. **Grant Token**: Your e-conomic API grant token

### How to Get API Credentials

1. Log in to your e-conomic account
2. Go to Settings → Integrations → API
3. Create a new app or use an existing one
4. Copy the App Secret Token and Grant Token

### Optional Settings

- **Payment Terms Number**: Default payment terms (default: 1)
- **Default Customer Number**: Fallback customer number
- **Default Product Number**: Product number for invoice lines (can use SKU from products)
- **Layout Number**: Invoice layout to use (default: 1)
- **Auto-send Invoices**: Automatically book and send invoices to customers
- **Enable Detailed Logging**: Log API requests and responses for debugging

## Usage

### Automatic Invoice Creation

Once configured, invoices are automatically created when:
- A WooCommerce order status changes to "Completed"

### Manual Invoice Creation

You can manually create an invoice from:
1. Order edit page → E-conomic Invoice meta box → "Create Invoice Now" button
2. Order edit page → Order Actions dropdown → "Create e-conomic invoice"

### Viewing Logs

- **Per Order**: Check the "E-conomic Invoice" meta box on the order edit page
- **All Logs**: Go to WooCommerce → E-conomic Invoices → Recent Logs section

## How It Works

1. **Customer Creation**: The plugin first checks if a customer exists in e-conomic by email
   - If found, uses existing customer number
   - If not found, creates a new customer with billing details from the order

2. **Draft Invoice**: Creates a draft invoice with:
   - All order items as invoice lines
   - Shipping as a separate line (if applicable)
   - Fees as separate lines (if applicable)
   - Customer billing information

3. **Booking**: Books the draft invoice to make it official

4. **Sending** (optional): If auto-send is enabled, sends the invoice to the customer via email

## Product Mapping

The plugin uses the following logic for product mapping:
- If a WooCommerce product has a SKU, it uses the SKU as the product number
- Otherwise, it uses the default product number from settings
- If no product number is available, it creates the line without a product reference

## Troubleshooting

### Invoice Not Created

1. Check the logs in the E-conomic Invoice meta box on the order page
2. Verify API credentials are correct (use "Test Connection" button)
3. Ensure WooCommerce order is in "Completed" status
4. Check WordPress debug log if WP_DEBUG is enabled

### API Connection Failed

1. Verify your API credentials are correct
2. Check that your e-conomic account is active
3. Ensure the API tokens have necessary permissions
4. Try using the "Test Connection" button on the settings page

### Missing Product Numbers

If you see errors about missing products:
1. Add SKUs to your WooCommerce products
2. OR set a default product number in settings
3. Ensure the product exists in e-conomic with the same number

## Database

The plugin creates a table `{prefix}_economic_invoice_log` to store:
- Invoice creation attempts
- Success/failure status
- Error messages
- API request/response data
- Timestamps

## Filters and Actions

### Filters

```php
// Modify invoice data before sending to e-conomic
apply_filters('economic_invoice_data', $invoice_data, $order);

// Modify customer data before creating in e-conomic
apply_filters('economic_customer_data', $customer_data, $order);
```

### Actions

```php
// After successful invoice creation
do_action('economic_invoice_created', $order_id, $invoice_number);

// After invoice creation failure
do_action('economic_invoice_failed', $order_id, $error_message);
```

## Requirements

- WordPress 5.8 or higher
- WooCommerce 5.0 or higher (compatible with HPOS)
- PHP 7.4 or higher
- Active e-conomic account with API access

## Support

For issues, questions, or feature requests, please contact the site administrator.

## Changelog

### 1.0.0
- Initial release
- Automatic invoice creation on order completion
- Customer creation/lookup
- Manual invoice creation
- Comprehensive logging system
- Settings page with API configuration
- Test connection feature
- Full compatibility with WooCommerce HPOS (High-Performance Order Storage)
