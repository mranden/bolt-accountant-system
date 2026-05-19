# Technical Analysis — E-conomic Invoices for WooCommerce

> **Plugin slug:** `bolt-accountant-system` (folder) / `e-conomic-invoices` (text domain & main file)
> **Version analyzed:** 1.0.0
> **Main file:** `e-conomic-invoices.php`
> **Source files reviewed:** `e-conomic-invoices.php`, `includes/class-economic-api.php`, `includes/class-order-handler.php`, `includes/class-logger.php`, `includes/class-settings.php`, `README.md`
> **Architecture style:** Classic single-namespace, manual-`require` WordPress plugin (NOT Bolt-style / non-PSR-4)

---

## 1. Executive summary

This plugin is a **WooCommerce → e-conomic** invoice bridge. When a WooCommerce order transitions to *completed*, the plugin:

1. Looks up (or creates) the customer in e-conomic via the REST API.
2. Builds a draft invoice from the order's items, shipping and fees.
3. Books the draft to produce an official invoice number.
4. Optionally e-mails the booked invoice to the customer.

It exposes a settings screen under **WooCommerce → E-conomic Invoices**, a per-order meta box, a manual AJAX trigger, a WC order action, and a custom `{prefix}_economic_invoice_log` log table.

It is a **functional but architecturally legacy** plugin: four prefixed global classes, `require_once`-loaded, no Composer, no autoloader, no namespaces, no templates folder. It is **not aligned with `.cursor/rules.md`** (the Bolt-style ruleset in this repo). See §10 *Gap analysis vs. Bolt rules*.

---

## 2. File & directory structure

```
bolt-accountant-system/
├── .cursor/
│   └── rules.md                          # Bolt-style architecture rules (aspirational)
├── docs/
│   └── analyze.md                        # ← this document
├── e-conomic-invoices.php                # Bootstrap (158 LOC)
├── includes/
│   ├── class-economic-api.php            # REST client (354 LOC)
│   ├── class-order-handler.php           # WC integration + UI meta box + AJAX (383 LOC)
│   ├── class-logger.php                  # DB log helper (95 LOC)
│   └── class-settings.php                # Settings API screen (396 LOC)
└── README.md
```

**Notable absences** (relative to a modern WP plugin or the Bolt rules):

- No `app/` source root, no PSR-4, no `composer.json`, no `vendor/`.
- No `build/`, `src/`, webpack config, or compiled assets — there is no JS/CSS pipeline at all.
- No `languages/` directory despite `Domain Path: /languages` being declared.
- No `templates/` / `resources/templates/` directory; all HTML is embedded in PHP classes (and some inline `<script>`).
- No tests, no CI config, no `.gitignore` shown.

---

## 3. Bootstrap (`e-conomic-invoices.php`)

### 3.1 Plugin header

Standard WP header, declaring:

| Field | Value |
| --- | --- |
| Plugin Name | E-conomic Invoices for WooCommerce |
| Version | 1.0.0 |
| Requires PHP | 7.4 |
| Requires WP | 5.8 |
| WC requires | 5.0 (tested up to 8.0) |
| Text Domain | `e-conomic-invoices` |
| Domain Path | `/languages` |

### 3.2 Constants

```24:26:e-conomic-invoices.php
define('ECONOMIC_INVOICES_VERSION', '1.0.0');
define('ECONOMIC_INVOICES_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ECONOMIC_INVOICES_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ECONOMIC_INVOICES_PLUGIN_BASENAME', plugin_basename(__FILE__));
```

`ECONOMIC_INVOICES_PLUGIN_URL` is **defined but never used** anywhere in the codebase.

### 3.3 `Economic_Invoices_Plugin` (singleton)

A textbook singleton (`get_instance()` + private constructor). Its constructor registers three hooks: `plugins_loaded → init`, `register_activation_hook → activate`, `register_deactivation_hook → deactivate`. The class is instantiated once at the bottom of the file:

```157:158:e-conomic-invoices.php
// Initialize the plugin
Economic_Invoices_Plugin::get_instance();
```

### 3.4 `init()` lifecycle

```65:87:e-conomic-invoices.php
public function init() {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
        return;
    }

    add_action('before_woocommerce_init', array($this, 'declare_hpos_compatibility'));

    $this->load_dependencies();

    if (is_admin()) {
        new Economic_Invoices_Settings();
    }

    new Economic_Invoices_Order_Handler();

    load_plugin_textdomain('e-conomic-invoices', false, dirname(ECONOMIC_INVOICES_PLUGIN_BASENAME) . '/languages');
}
```

Observations:

- **WooCommerce gating** is correct (`class_exists('WooCommerce')`) and yields an admin notice if missing. ✅ matches Bolt rule §3.
- **HPOS compatibility** is declared via `FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true)`. ✅
- **`before_woocommerce_init` is added inside `plugins_loaded` (priority 10)**. This is timing-sensitive: WooCommerce fires `before_woocommerce_init` early during its own bootstrap. Because `plugins_loaded` priority 10 generally precedes WC's instantiation, this works in practice, but a more defensive pattern is registering `before_woocommerce_init` at file load (outside any `plugins_loaded` callback). 🟡
- **Order handler is instantiated on every request**, including front-end. The handler only adds `wp_ajax_*`, admin-only and WC-internal hooks, so this isn't expensive, but the conditional load matches `is_admin()` only for `Settings`.
- **Text domain is loaded on `plugins_loaded`**. As of WP 6.7 this should be done on `init`; calling `load_plugin_textdomain()` on `plugins_loaded` produces `_load_textdomain_just_in_time` notices. 🟡

### 3.5 Activation: log table

```115:135:e-conomic-invoices.php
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
```

Notes:

- Uses `dbDelta`, which is correct, but combined with `CREATE TABLE IF NOT EXISTS`. `dbDelta` expects plain `CREATE TABLE` (it diffs the schema itself). With `IF NOT EXISTS`, `dbDelta` cannot apply schema upgrades on later versions. 🟡
- No schema version option (`get_option('economic_invoices_db_version')`) — future migrations have nowhere to hook in.
- **`deactivate()` is a no-op**; there is no `register_uninstall_hook` and no opt-in table drop. The log table therefore persists forever after uninstall. 🟡

---

## 4. REST client — `Economic_Invoices_API`

File: `includes/class-economic-api.php` (354 LOC).

### 4.1 Configuration & credentials

Loaded once in the constructor from the `economic_invoices_settings` option:

```31:35:includes/class-economic-api.php
public function __construct() {
    $this->settings = get_option('economic_invoices_settings', array());
    $this->app_secret_token = isset($this->settings['api_app_secret_token']) ? $this->settings['api_app_secret_token'] : '';
    $this->grant_token = isset($this->settings['api_grant_token']) ? $this->settings['api_grant_token'] : '';
}
```

Base URL is hard-coded: `https://restapi.e-conomic.com`. Tokens are sent as `X-AppSecretToken` and `X-AgreementGrantToken` headers (the canonical e-conomic v6 REST authentication).

### 4.2 Public surface

| Method | HTTP | Endpoint | Purpose |
| --- | --- | --- | --- |
| `test_connection()` | GET | `/self` | Smoke-test creds for the settings page |
| `get_or_create_customer($order)` | — | — | High-level orchestrator |
| `find_customer_by_email($email)` *(private)* | GET | `/customers?filter=email$eq:{email}` | Lookup by billing email |
| `create_customer($order)` *(private)* | POST | `/customers` | Create new e-conomic customer |
| `create_draft_invoice($order, $customer_number)` | POST | `/invoices/drafts` | Build & submit draft |
| `get_invoice_lines($order)` *(private)* | — | — | Map WC items/shipping/fees → invoice lines |
| `book_invoice($draftInvoiceNumber)` | POST | `/invoices/drafts/{n}/book` | Convert draft → official invoice |
| `send_invoice($bookedInvoiceNumber)` | POST | `/invoices/booked/{n}/send` | E-mail booked invoice |
| `make_request(...)` *(private)* | * | * | Single transport implementation |
| `get_settings()` | — | — | Expose settings (used by the handler) |

### 4.3 Transport (`make_request`)

```291:345:includes/class-economic-api.php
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
    …
}
```

Strengths:

- Uses `wp_remote_request` (HTTP API) — no curl directly. ✅
- Returns `WP_Error` consistently on failure, with the upstream `errors[].message` flattened into a single string when present.
- 30 s timeout is reasonable for invoice booking.

Weaknesses / risks:

- **No retry logic, no backoff**. A transient 5xx from e-conomic permanently fails the order. 🟡
- **No request logging at the transport layer**. The `enable_logging` setting is read but never used anywhere — there is no code path that gates additional logging on it. So the toggle is a UI-only no-op today. 🔴
- **`json_encode` is unchecked** — if a non-UTF-8 string slips into customer/product data (e.g. from a corrupt meta), the body is `false` and the request silently sends an empty payload. 🟡
- **No idempotency key** — if `handle_order_completed` fires twice (e.g. status flipped back and forth), the duplicate is only guarded by the *log table* check, not by the API itself. See §6.
- The URL composition `urlencode($email)` happens inside `find_customer_by_email`, but the rest of the endpoint string already contains characters (`?filter=email$eq:`) that aren't URL-safe; in practice e-conomic accepts this verbatim. 🟡

### 4.4 Customer model

`create_customer` builds the payload from `WC_Order` getters:

- `currency`, `paymentTerms.paymentTermsNumber` (from settings, default `1`).
- `customerGroup.customerGroupNumber = 1` — **hard-coded**. 🟡
- `vatZone.vatZoneNumber = 1` — **hard-coded** (assumes Danish domestic). 🟡
- `name`: first + last name unless `billing_company` is set, in which case it is overridden by the company.
- `corporateIdentificationNumber`: reads `_billing_cvr` meta — Danish CVR captured by a separate WC field. There is no fallback / sanitization.
- `address`, `zip`, `city`, `country` from billing.
- `telephoneAndFaxNumber` from billing phone, if present.

The README advertises a filter `economic_customer_data`, but **the code never applies it** — there is no `apply_filters('economic_customer_data', …)` call. 🔴 *Documentation/implementation drift.*

### 4.5 Invoice model

`create_draft_invoice`:

- `date`: `current_time('Y-m-d')` (site timezone). Note the WC order's actual date is *not* used — invoice always dated *today*. 🟡
- `currency` mirrors the order currency.
- `exchangeRate`: hard-coded `100`. e-conomic interprets `exchangeRate` as a percentage of the agreement base currency; `100` means 1:1. If a shop sells in a non-base currency, this is incorrect. 🔴
- `paymentTerms.paymentTermsNumber` from settings (default `1`).
- `customer.customerNumber` from `$customer_number`.
- `recipient` block duplicates the billing address with `vatZone.vatZoneNumber = 1` (hard-coded, same caveat).
- `layout.layoutNumber` from settings (default `1`).
- `lines` from `get_invoice_lines($order)`.
- Optional `notes.textLine1` from `$order->get_customer_note()`.
- `references.other` = `"Order #{order_number}"` — useful for cross-referencing in e-conomic.

The README advertises `economic_invoice_data` as a filter — **also not actually applied** in the code. 🔴

### 4.6 Line mapping (`get_invoice_lines`)

```193:255:includes/class-economic-api.php
foreach ($order->get_items() as $item_id => $item) {
    $product = $item->get_product();
    $quantity = $item->get_quantity();
    $unit_price = $item->get_subtotal() / $quantity;
    …
    $line_data = array(
        'lineNumber' => $line_number,
        'description' => $item->get_name(),
        'quantity' => $quantity,
        'unitNetPrice' => round($unit_price, 2)
    );

    if (!empty($product_number)) {
        $line_data['product'] = array('productNumber' => $product_number);
    } else {
        $line_data['unit'] = array('unitNumber' => 1);
    }

    $lines[] = $line_data;
    $line_number++;
}
```

Rules:

- Unit price = **subtotal / quantity** → pre-discount, pre-tax. e-conomic computes VAT itself from the product/customer VAT zone. 🟡 If you rely on per-line discounts, those are lost; only the subtotal-derived unit price is sent.
- Product number = product SKU, falling back to the global default in settings. If both are empty, the line gets `unit.unitNumber = 1` instead. (`unitNumber = 1` is hard-coded; the unit must exist in the e-conomic account.)
- Shipping is appended as a single line at unit price `round($order->get_shipping_total(), 2)`, with description `__('Shipping', …)`.
- Fees are each appended as a separate line.
- **Discounts / coupons are not represented at all**. 🔴 — if a coupon is applied to the order, the resulting invoice will not match the order total.
- **Taxes are not added as lines** because e-conomic computes them server-side. This is intentional but only works correctly if the VAT zone hard-coded in §4.4/§4.5 (`vatZoneNumber = 1`) matches the actual tax treatment of the WC order. 🟡
- Rounding to 2 decimals can introduce ½-cent drift on large quantities. 🟡

---

## 5. Order handler — `Economic_Invoices_Order_Handler`

File: `includes/class-order-handler.php` (383 LOC). This is the only class registered on the front-end side.

### 5.1 Hook registration

```15:28:includes/class-order-handler.php
public function __construct() {
    add_action('woocommerce_order_status_completed', array($this, 'handle_order_completed'), 10, 1);

    add_action('woocommerce_order_actions', array($this, 'add_order_actions'));
    add_action('woocommerce_order_action_economic_create_invoice', array($this, 'create_invoice_for_order'));

    add_action('add_meta_boxes', array($this, 'add_invoice_meta_box'));

    add_action('wp_ajax_economic_create_invoice', array($this, 'ajax_create_invoice'));
}
```

| Hook | Callback | Purpose |
| --- | --- | --- |
| `woocommerce_order_status_completed` (10) | `handle_order_completed` | Primary entrypoint |
| `woocommerce_order_actions` | `add_order_actions` | Inject "Create e-conomic invoice" dropdown action |
| `woocommerce_order_action_economic_create_invoice` | `create_invoice_for_order` | Resolve that dropdown action |
| `add_meta_boxes` | `add_invoice_meta_box` | Add side meta box |
| `wp_ajax_economic_create_invoice` | `ajax_create_invoice` | Manual trigger from the meta box button |

Only `woocommerce_order_status_completed` is registered as a *write*-causing hook; only WC order status flipping to `completed` triggers automatic invoicing. There is no `processing → completed`-aware logic, no `woocommerce_thankyou`, no `woocommerce_payment_complete`.

### 5.2 Idempotency guard

```40:48:includes/class-order-handler.php
if (Economic_Invoices_Logger::has_successful_invoice($order_id)) {
    Economic_Invoices_Logger::log(
        $order_id,
        'skipped',
        'Invoice already exists for this order'
    );
    return;
}
```

The guard checks the **log table** for a row with `status = 'success'`. It does *not* check order meta (`_economic_booked_invoice_number`) or query e-conomic. If the log table is truncated/migrated but the meta survives (or vice versa), duplicates are possible. 🟡

### 5.3 `create_invoice($order)` — main pipeline

The orchestration is wrapped in a `try/catch`:

1. Instantiate `Economic_Invoices_API`, read settings.
2. Log `processing — Starting invoice creation`.
3. `get_or_create_customer` → `customer_number` (or throw).
4. Log customer number.
5. `create_draft_invoice` → throw on `WP_Error` or missing `draftInvoiceNumber`.
6. Save `_economic_draft_invoice_number` and `_economic_customer_number` to order meta.
7. **Always book** the draft, regardless of `enable_auto_send`. 🟡 (See note below.)
8. Save `_economic_booked_invoice_number` to order meta.
9. If `enable_auto_send === '1'`, call `send_invoice`. Failures here are logged as `warning`, not `error`, and the invoice is still considered successful.
10. Add a WC order note with the booked invoice number.
11. On catch: log `error`, add an order note, return `false`.

**Subtlety:** The `enable_auto_send` setting is interpreted as "auto-send the e-mail". The booking step happens unconditionally. The README does not clarify this. 🟡

### 5.4 Meta box & inline JS

The meta box screen ID handles HPOS vs. legacy via:

```217:220:includes/class-order-handler.php
$screen = class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController') 
    && wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled()
    ? wc_get_page_screen_id('shop-order')
    : 'shop_order';
```

This is a known HPOS pattern. ✅

The meta box renders:

- Customer, draft and booked invoice numbers (each conditional).
- A green emphasis on `booked_invoice_number`.
- A **"Create Invoice Now"** button if no booked invoice exists.
- An inline `<script>` block with jQuery handling the AJAX click.
- A log list for the current order, with inline coloring (`green` / `red` / `orange` based on status).

Concerns:

- **The inline `<script>` is embedded directly in the meta box HTML** (`288–324`). This violates Bolt rule §11 ("enqueue compiled assets from build/"), and the script ships with the rendered HTML on every order edit page even when the button isn't shown. 🟡
- The nonce is generated inline via `<?php echo wp_create_nonce("economic_create_invoice"); ?>` — fine, but means the meta box itself must be rendered freshly each time (it is — `do_meta_boxes` runs per request).
- All admin styling is **inline `style` attributes** (`color: green`, `style="float: none; margin: 0 10px;"`, etc.) rather than a stylesheet. 🟡
- JS strings are not localized via `wp_localize_script` — they are `<?php _e(...) ?>` calls embedded into a JS literal. This means translations work, but the strings are server-rendered into JS source. Bolt rule §12 says use `wp_localize_script`. 🟡

### 5.5 AJAX handler

```354:381:includes/class-order-handler.php
public function ajax_create_invoice() {
    check_ajax_referer('economic_create_invoice', 'nonce');

    if (!current_user_can('edit_shop_orders')) {
        wp_send_json_error(__('Permission denied', 'e-conomic-invoices'));
    }

    $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    …
}
```

- ✅ Nonce verified (`check_ajax_referer` calls `wp_die` on failure).
- ✅ Capability check (`edit_shop_orders`).
- ✅ `intval()` on the order id.
- 🟡 `wp_send_json_error` doesn't `exit` automatically inside `wp_die`, but it does — fine. The function still continues only because both branches end with `wp_send_json_*` (which exit). No early `return` needed but a stricter style would `return` after each.

### 5.6 WC order action

`add_order_actions` injects a dropdown item; `create_invoice_for_order` is the resolver. WC handles the nonce/capability for native order actions, so no additional checks are needed.

---

## 6. Logger — `Economic_Invoices_Logger`

File: `includes/class-logger.php` (95 LOC). Static helper, no instantiation.

| Method | Purpose |
| --- | --- |
| `log($order_id, $status, $message='', $request_data=null, $response_data=null, $invoice_number=null)` | Insert one row into `{prefix}_economic_invoice_log` |
| `get_order_logs($order_id)` | All log rows for one order, DESC by `created_at` |
| `get_recent_logs($limit = 50)` | Latest rows, DESC by `created_at`, with `LIMIT %d` placeholder |
| `has_successful_invoice($order_id)` | `COUNT(*) WHERE status = 'success'` — used as idempotency check |

Strengths:

- Uses `$wpdb->insert` with explicit `$format` array (`%d, %s, %s, %s, %s, %s`). ✅
- `get_results` and `get_var` use `$wpdb->prepare` with placeholders. ✅
- `request_data` / `response_data` stored as JSON-encoded `longtext`.

Weaknesses:

- The `enable_logging` setting is *not consulted here* — log rows are always written regardless of the toggle. So either the toggle is meaningless, or it was intended to gate verbose payload logging that was never implemented. 🔴
- No log rotation or pruning. The `longtext` columns will grow unboundedly. 🟡
- Status values are **free-form strings** (`'processing'`, `'success'`, `'error'`, `'warning'`, `'skipped'`) — not normalized through a constant or enum, making them fragile to typos. 🟡

---

## 7. Settings — `Economic_Invoices_Settings`

File: `includes/class-settings.php` (396 LOC). Uses the WordPress Settings API.

### 7.1 Registration

| Identifier | Value |
| --- | --- |
| Option group | `economic_invoices_options` |
| Option name | `economic_invoices_settings` |
| Page slug | `economic-invoices-settings` |
| Parent menu | `woocommerce` |
| Capability | `manage_woocommerce` |

The settings array stored under `economic_invoices_settings` has these keys:

| Key | Type | UI control | Default |
| --- | --- | --- | --- |
| `api_app_secret_token` | string | `text` | "" |
| `api_grant_token` | string | `text` | "" |
| `payment_terms_number` | int | `number` | 1 |
| `customer_number` | int | `number` | "" — *unused at runtime* 🔴 |
| `product_number` | string | `text` | "" |
| `layout_number` | int | `number` | 1 |
| `enable_auto_send` | "1"/"0" | `checkbox` | "0" |
| `enable_logging` | "1"/"0" | `checkbox` | "1" — *unused at runtime* 🔴 |

### 7.2 Sanitization

`sanitize_settings` applies `sanitize_text_field` to strings and `absint` to integers. Auto-send and logging are forced into the literal strings `'1'` / `'0'`. ✅

### 7.3 Settings page UI

The render method:

1. Capability gates with `current_user_can('manage_woocommerce')`.
2. Handles a `test_connection` POST (`check_admin_referer('economic_test_connection')`).
3. Renders the main options form (`settings_fields → do_settings_sections → submit_button`).
4. Renders the "Test API Connection" sub-form.
5. Renders the most recent 20 log rows in a `wp-list-table widefat fixed striped`.

Issues:

- **Token inputs are `type="text"`**, not `type="password"`. App secret and grant tokens are visible to anyone with the screen open. 🟡
- **Field `name` attributes are emitted via `echo $this->option_name`** without `esc_attr()`. `$this->option_name` is a hard-coded literal so there is no XSS risk, but it violates the "always escape on output" convention. 🟡
- The "Recent Logs" table links to `post.php?post={order_id}&action=edit`. **This is the legacy URL and breaks under HPOS**, where the URL is `admin.php?page=wc-orders&action=edit&id={order_id}`. 🔴
- **Settings link on plugins page** is added via `plugin_action_links_{basename}` filter. ✅
- **Add settings link uses `array_unshift`** — places the "Settings" link before the standard "Deactivate" — fine, idiomatic.
- The form-builder pattern emits every field through individual callbacks (8 callbacks for 8 fields). Compared to a data-driven approach this is verbose, but it is canonical Settings API usage.

---

## 8. Data persistence

### 8.1 Options

- `economic_invoices_settings` — single serialized option (see §7.1).

### 8.2 Order meta

Set on `WC_Order` via `update_meta_data`:

| Meta key | Set in | Purpose |
| --- | --- | --- |
| `_economic_draft_invoice_number` | `create_invoice` after `create_draft_invoice` | Draft id |
| `_economic_customer_number` | `create_invoice` after `get_or_create_customer` | Customer id |
| `_economic_booked_invoice_number` | `create_invoice` after `book_invoice` | Final invoice id |
| `_billing_cvr` | **Read only** (Danish CVR) | Used for `corporateIdentificationNumber` |

All keys start with underscore (hidden from the WC custom-fields UI). ✅
The meta prefix uses `_economic_*` rather than `_e_conomic_invoices_*` — partially inconsistent with Bolt rule §10 (prefix internal meta keys with the *plugin* slug).

### 8.3 Custom table

`{prefix}_economic_invoice_log` — schema in §3.5. The plugin reads and writes through `Economic_Invoices_Logger`; there is no model class.

---

## 9. Public extension surface

### 9.1 Hooks consumed (WooCommerce / WordPress)

- `plugins_loaded`
- `before_woocommerce_init`
- `admin_notices`
- `admin_menu`
- `admin_init`
- `add_meta_boxes`
- `woocommerce_order_status_completed`
- `woocommerce_order_actions`
- `woocommerce_order_action_economic_create_invoice`
- `wp_ajax_economic_create_invoice`
- `plugin_action_links_{basename}` (filter)
- `register_activation_hook`, `register_deactivation_hook`

### 9.2 Hooks the plugin *advertises* but **does not actually fire**

The README documents these as part of the plugin's public API:

```php
apply_filters('economic_invoice_data', $invoice_data, $order);     // NOT FIRED
apply_filters('economic_customer_data', $customer_data, $order);   // NOT FIRED
do_action('economic_invoice_created', $order_id, $invoice_number); // NOT FIRED
do_action('economic_invoice_failed', $order_id, $error_message);   // NOT FIRED
```

`grep` over the source confirms **zero callsites** for any of these. This is a documented-but-missing public API. 🔴

### 9.3 Custom WC order action

`economic_create_invoice` — registered as a WC order action and resolvable via the standard WC nonce flow.

---

## 10. Gap analysis vs. `.cursor/rules.md` (Bolt-style ruleset)

The rules file in `.cursor/rules.md` describes the conventions used across Bolt-style plugins. The current plugin **does not yet conform**. Below is a one-to-one mapping.

| Bolt rule | Status | Notes |
| --- | --- | --- |
| 1. Composer PSR-4 autoload under `app/` | ❌ | No `composer.json`, no `vendor/`, no `app/`. Files are loaded via `require_once`. |
| 2. App PHP in `app/` only, single bootstrap file | ❌ | Source lives under `includes/`, four global-namespace classes. |
| 3. Gate dependency construction (WC `class_exists` + admin notice) | ✅ | `Economic_Invoices_Plugin::init()` does this correctly. |
| 4. Register hooks in constructors / `init()` | ✅ | All four classes follow this. |
| 5. Separate concerns into namespaces/folders (Admin/Ajax/Pages, WC, Models) | ❌ | Single flat `includes/` folder; no namespaces; AJAX + meta box + business logic all in `class-order-handler.php`. |
| 6. CartHandler pattern — one handler per major domain | 🟡 | `Order_Handler` is one class but mixes admin UI, AJAX, and business orchestration. |
| 7. Nonces + capabilities for saves/AJAX | ✅ | Both nonce + cap check present in `ajax_create_invoice`; settings save uses Settings API. |
| 8. Normalize and sanitize structured arrays before write | ✅ partial | `sanitize_settings` handles options; CVR meta read isn't sanitized further. |
| 9. Prefix filters/actions with plugin slug (`my_plugin_*`) | 🟡 | Documented but not implemented (see §9.2). |
| 10. Prefix internal meta keys consistently | 🟡 | Uses `_economic_*` not `_e_conomic_invoices_*`. |
| 11. Enqueue compiled assets from `build/` | ❌ | No build pipeline; inline `<script>` blocks instead. |
| 12. Internationalize, pass JS strings via `wp_localize_script` | 🟡 | All PHP strings are internationalized, but JS strings are PHP-templated, not localized. |
| 13. Document non-obvious hook priorities | 🟡 | Only one priority (10) used; not documented. |
| 14. Prefer `apply_filters` for limits/toggles | ❌ | Hard-coded `vatZoneNumber=1`, `customerGroupNumber=1`, `exchangeRate=100`, `unitNumber=1`. |

### Bolt "Must never" violations

- §2 *"Never register the same WooCommerce hook in multiple places"* — ✅ not violated.
- §3 *"Never trust frontend JS"* — ✅ server is authoritative; the AJAX handler re-validates everything.
- §4 *"Never remove or skip the build pipeline"* — no build pipeline exists at all; arguably not violated because there is no compiled feature to bypass, but new JS should be added through a pipeline going forward.
- §6 *"Never output unescaped user- or DB-sourced data"* — log messages are passed through `esc_html` in the meta box. ✅ The settings page emits `name="<?php echo $this->option_name; ?>[…]"` unescaped, but the value is a hard-coded literal. 🟡

---

## 11. Security review

| Surface | Verdict | Detail |
| --- | --- | --- |
| Settings save | ✅ | Settings API + nonce + `manage_woocommerce` capability. |
| Test connection POST | ✅ | `check_admin_referer('economic_test_connection')`. |
| AJAX `economic_create_invoice` | ✅ | Nonce + `edit_shop_orders` + `intval` on input. |
| Meta box rendering | ✅ | All dynamic values pass through `esc_html` / `esc_attr`. |
| Settings page output | 🟡 | `name="..."` attributes use raw `echo $this->option_name` (literal, but bad habit). Token values use `esc_attr`. |
| Token storage | 🟡 | Stored as plain text in `wp_options`; inputs are `type="text"` not `password`. |
| SQL | ✅ | All `$wpdb` calls use `prepare`/`insert` with placeholders. |
| `_billing_cvr` meta | 🟡 | Sent to e-conomic without sanitization beyond what WP applied at write-time. |
| Inline JS | 🟡 | `ajaxurl` global is fine in admin; nonce is generated server-side per render. |

No SQL injection, no obvious XSS, no privilege escalation. Token-at-rest hygiene is the weakest point.

---

## 12. Functional risks & bugs

In rough priority order:

1. **`exchangeRate = 100` hard-coded** — incorrect for multi-currency setups; the booking step will fail or produce wrong amounts when `order_currency` ≠ agreement currency. (`includes/class-economic-api.php:131`) 🔴
2. **VAT zone hard-coded to 1** for both customer creation and invoice recipient — assumes domestic; export/EU/RoW orders will book against the wrong VAT zone. 🔴
3. **Documented filters/actions are not implemented** (`economic_invoice_data`, `economic_customer_data`, `economic_invoice_created`, `economic_invoice_failed`) — third-party integrations that target the README will fail silently. 🔴
4. **`enable_logging` setting does nothing** — toggle is decorative; logs are always written. 🔴
5. **Recent-logs order link uses pre-HPOS URL** (`post.php?post=…`) — broken on HPOS-only stores. 🔴
6. **No coupon/discount handling** — invoice totals can diverge from order totals when coupons are used. 🔴
7. **Invoice `date` is always "today"** rather than the order's completion date — minor accounting drift. 🟡
8. **`dbDelta` paired with `CREATE TABLE IF NOT EXISTS`** breaks future schema migrations. 🟡
9. **Status changes other than `completed` are ignored** — e.g. shops that issue invoices on `processing` (paid-but-not-shipped) won't get an invoice until they manually mark completed. 🟡
10. **`load_plugin_textdomain` on `plugins_loaded`** can trigger `_load_textdomain_just_in_time` notice on WP ≥ 6.7. 🟡
11. **No retry/backoff** on transient e-conomic 5xx — order completion fires once. 🟡
12. **No log pruning** — `longtext` request/response payloads accumulate forever. 🟡
13. **Tokens at rest in plaintext options** + `type="text"` inputs — visible to anyone with screen access. 🟡

---

## 13. Performance & operational notes

- All API calls are **synchronous within `woocommerce_order_status_completed`**. Booking + sending can take several seconds against e-conomic. Under high throughput this should be moved to an async queue (Action Scheduler is already available because WooCommerce is required). 🟡
- The handler is instantiated on every request (admin and front-end). It only adds admin/AJAX hooks, so the cost is negligible.
- `Economic_Invoices_API` is instantiated **per invoice creation**, which re-reads `get_option` each time. Acceptable; option cache handles it.
- The log meta box runs a SELECT on every order edit page render — fine for moderate volume.

---

## 14. Class & data-flow diagram

```
                                    ┌───────────────────────────────────┐
                                    │  WooCommerce: order → completed    │
                                    └───────────────┬───────────────────┘
                                                    │
                                                    ▼
┌─────────────────────────────────────────────────────────────────────────┐
│ Economic_Invoices_Order_Handler::handle_order_completed                  │
│   1. Logger::has_successful_invoice()  ──┐                               │
│   2. ↓ (no)                              │ (yes) → log 'skipped' / exit  │
│   3. ::create_invoice($order)            │                               │
└─────────────┬────────────────────────────┴───────────────────────────────┘
              │
              ▼
┌─────────────────────────────────────────────────────────────────────────┐
│ Economic_Invoices_API                                                    │
│   ├─ get_or_create_customer($order)                                      │
│   │     ├─ GET  /customers?filter=email$eq:{email}                       │
│   │     └─ POST /customers                                               │
│   ├─ create_draft_invoice($order, $customer_number)                      │
│   │     └─ POST /invoices/drafts                                         │
│   ├─ book_invoice($draft)                                                │
│   │     └─ POST /invoices/drafts/{n}/book                                │
│   └─ send_invoice($booked)        (only if enable_auto_send)             │
│         └─ POST /invoices/booked/{n}/send                                │
└─────────────┬────────────────────────────────────────────────────────────┘
              │
              ▼
┌─────────────────────────────────────────────────────────────────────────┐
│ Persistence                                                              │
│   ├─ wp_options['economic_invoices_settings']           (settings)       │
│   ├─ wp_order_meta['_economic_customer_number']                          │
│   ├─ wp_order_meta['_economic_draft_invoice_number']                     │
│   ├─ wp_order_meta['_economic_booked_invoice_number']                    │
│   └─ {prefix}_economic_invoice_log                       (audit trail)   │
└─────────────────────────────────────────────────────────────────────────┘

                 ▲                                       ▲
                 │                                       │
    ┌────────────┴──────────────┐         ┌──────────────┴──────────────┐
    │ Settings page              │         │ Order edit screen           │
    │ (Economic_Invoices_        │         │  - Meta box (Order_Handler) │
    │  Settings)                 │         │  - "Create Invoice Now"     │
    │  - test_connection         │         │     → wp_ajax_economic_     │
    │  - recent logs             │         │       create_invoice        │
    └────────────────────────────┘         │  - WC order action          │
                                           └─────────────────────────────┘
```

---

## 15. Recommended next steps (architectural)

Aligned with `.cursor/rules.md`, in order of impact:

1. **Introduce a build target**: add `composer.json` with PSR-4 (`Bolt\Accountant\\` → `app/`), move classes into namespaced `Admin\\`, `Ajax\\`, `Pages\\`, `WooCommerce\\`, `Integrations\\Economic\\`, `Models\\`. Replace `require_once` chain with Composer autoload + a single bootstrap file.
2. **Actually implement the advertised filters/actions** (`economic_invoice_data`, `economic_customer_data`, `economic_invoice_created`, `economic_invoice_failed`) — and add `apply_filters` for VAT zone, customer group, layout, exchange rate, unit, and supported order statuses.
3. **Replace hard-coded `exchangeRate=100` and `vatZoneNumber=1`** with derivation rules from the order's currency/country, plus a filter override.
4. **Move invoice creation off the synchronous status hook** — schedule via Action Scheduler (`as_enqueue_async_action`) and retry with exponential backoff on transient errors.
5. **Move admin JS into `build/` with webpack**; localize strings via `wp_localize_script`; drop inline `<script>` in the meta box.
6. **Fix the Recent Logs link to use `wc_get_container()->get(OrdersListTable)` URL** or `admin_url('admin.php?page=wc-orders&action=edit&id=' . $order_id)` with an HPOS check.
7. **Honor the `enable_logging` toggle** — gate request/response payload writes on it (always keep status rows).
8. **Add a schema-version option** and migrate the table via `dbDelta` with plain `CREATE TABLE`.
9. **Mask tokens in the UI** (`type="password"`) and add a "reveal" affordance.
10. **Handle coupons/discounts and use the order's `date_completed` for the invoice date.**

---

*Generated by static review of the source tree at HEAD. No runtime behavior was executed against e-conomic during this analysis.*
