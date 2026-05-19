# AI agent handbook — Bolt-style plugin architecture

Use this document as **context for AI agents** (and developers) when scaffolding or extending WordPress plugins that should match the patterns in **Bolt Bundle**.

| File | Purpose |
|------|---------|
| **`docs/prompt.md`** | Pasteable **system prompt** for Cursor |
| **`docs/rules.md`** | **Strict do / don’t** checklist |
| **`docs/analyze.md`** | Deep dive into **this** plugin’s behavior (Bolt Bundle) |
| **`docs/agent.md`** (this file) | Architecture, principles, scaffold, workflows, examples |

---

## 1. Architecture analysis summary

### Folder structure

| Area | Path | Role |
|------|------|------|
| Bootstrap | Main `*.php` | Constants, Composer, dependency guard, `plugins_loaded` → root class, textdomain, optional template loader |
| Application | `app/` | PSR-4 root for `VendorPrefix\PluginName` |
| Admin | `app/Admin/` | Orchestrator + `Ajax/` + `Pages/` |
| WooCommerce | `app/WooCommerce/` | Product type, admin product UI, save handlers, storefront, **central cart handler** |
| Domain model | `app/Models/` | Meta/constants, `get_*` / `set_*`, normalization (no hooks) |
| Templates | `resources/templates/{admin,frontend}/` | PHP views via loader |
| Build output | `build/` | Webpack (`admin.js`, `frontend.js`, matching CSS) |
| Source assets | `src/admin/`, `src/frontend/` | Entry JS imports SCSS; `@wordpress/scripts` |
| Fallbacks | `resources/assets/` | Optional when `build/` missing |
| i18n | `languages/` | `.pot` via WP-CLI / npm script |

### PHP architecture

- **Root namespace** maps to `app/` (e.g. `BoltBundle\` → `app/`).
- **Sub-namespaces** by concern: `Admin\`, `Admin\Ajax\`, `Admin\Pages\`, `WooCommerce\`, `Models\`.
- **Orchestrator class** only `new`s services in `__construct()`; no DI container in the Bolt pattern.
- **`is_admin()`** gates admin-only services (e.g. product editor UI + save).
- **Boot after dependencies** on `plugins_loaded` at a priority that ensures WooCommerce (or similar) is available.

### Composer

```json
"autoload": {
  "psr-4": {
    "VendorPrefix\\PluginName\\": "app/"
  }
}
```

### Services and hooks

- Each service registers **`add_action` / `add_filter`** in the constructor with `[ $this, 'method' ]`.
- **Large domains** (e.g. cart): one class owns **all** related WooCommerce hooks; constructor is the hook manifest.

### Data handling

- Read meta → type-check → **normalize**.
- Write → sanitize rows → normalize → `update_post_meta` / `delete_post_meta`.
- POST: `wp_unslash`, sanitize, **`wp_verify_nonce`**, **`current_user_can`**.

### Template system

- Global loader: `slug` → `resources/templates/{slug}.php`, `extract( $vars, EXTR_SKIP )`, `include`.
- Missing template + `WP_DEBUG` → `trigger_error( E_USER_WARNING )`.

### Asset pipeline

- **`@wordpress/scripts`**: `wp-scripts build` / `start`.
- **`webpack.config.js`**: extend default config; **multiple entries**; output to `build/`; plugins such as **remove-empty-scripts** when SCSS-only chunks would create empty JS files.
- **Enqueue** `build/*` with version constant; **fallback URL** to `resources/assets/` if needed.
- **Config to JS**: `wp_localize_script` objects (e.g. `boltBundleAdmin`, `boltBundleFrontend`).

### Naming conventions

- **Classes:** `PascalCase`, one class per file, path mirrors namespace.
- **Hooks/filters:** `{plugin_slug}_feature_action` (snake_case).
- **Internal meta:** `_plugin_slug_*`.
- **Cart item data (Bolt):** `bolt_bundle_*` without leading underscore—**pick one convention and keep it consistent**.
- **CSS:** prefixed classes (e.g. `bolt-bundle-*`) to avoid theme clashes.

### Security baseline

- Nonces for save and AJAX; capabilities per action.
- Escaping on output (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post` where HTML is intended).
- Server-side validation for anything affecting cart, checkout, or persistence.

### Honest exceptions (from Bolt Bundle)

- **Procedural functions** in the main file for bootstrap only.
- **Small inline `<script>`** in admin for Woo product screen class tweaks—**not** a pattern for the storefront.

---

## 2. Extracted principles

### Architecture

1. Composer + PSR-4 for everything under `app/`.
2. One **root orchestrator** that only constructs services.
3. **Bounded contexts**: Admin vs WooCommerce vs Models; **one cart handler** for cart/checkout/order complexity.
4. **Models** own persistence shape; **handlers** own WordPress/Woo integration.
5. **Dumb templates**; arrays prepared in PHP before include.
6. **Build pipeline** for maintained JS/CSS; optional committed fallbacks.
7. **Extension** via `apply_filters` / `do_action` at documented points.

### Why this scales

- **Discoverability:** “Where is cart logic?” → `WooCommerce/CartHandler.php`.
- **Hook order:** Documented priorities and filterable priority where pricing competes with other plugins.
- **Performance:** Conditional enqueue; late pricing hooks when needed.
- **WordPress norms:** WC hooks, product data panels, standard i18n and enqueue.

---

## 3. Plugin scaffold blueprint

```
my-plugin/
├── my-plugin.php
├── composer.json
├── package.json
├── webpack.config.js
├── app/
│   ├── MyPlugin.php
│   ├── Admin/
│   │   ├── Admin.php
│   │   ├── Ajax/
│   │   └── Pages/
│   ├── WooCommerce/
│   │   ├── CartHandler.php          # or CheckoutHandler.php, etc.
│   │   ├── FrontendHooks.php
│   │   └── …
│   └── Models/
│       └── …
├── resources/
│   └── templates/
│       ├── admin/
│       └── frontend/
├── src/
│   ├── admin/
│   │   ├── admin.js                 # import "./admin.scss";
│   │   └── admin.scss
│   └── frontend/
│       ├── frontend.js
│       └── frontend.scss
├── build/                           # generated
└── languages/
```

**Root class (conceptual):**

```php
public function __construct() {
    if ( is_admin() ) {
        new Admin();
    }
    new CoreIntegrationHandler();
    new FrontendHooks();
    if ( is_admin() ) {
        new ProductAdminUi();
        new ProductSaveHandler();
    }
}
```

---

## 4. Development guidelines

### New feature

1. **Persistence** → Model (constants, get/set, normalize).
2. **Runtime behavior** → correct handler (cart vs PDP vs admin).
3. **Markup** → template + loader call with explicit variables.
4. **Interactivity** → extend `src/*` entry, `npm run build`.

### New WooCommerce integration

1. Registrar-style class for product types or settings if needed.
2. Keep **cart/checkout** effects in **one** handler class.
3. Expose **filterable hook priority** when order relative to other plugins matters.

### New frontend JS

1. Root element **`data-*`** attributes for mode and JSON config.
2. JS mirrors server rules for **UX only**; server validates again.

### New admin UI / AJAX

1. Dedicated class under `Admin\Ajax` for `wp_ajax_*`.
2. Nonce + capability; return safe JSON (empty array on failure is a common pattern).

---

## 5. Example: how the agent should respond

**User:** “Create a WooCommerce plugin that adds a checkout note when cart total exceeds 500.”

**Expected approach:**

1. Scaffold `app/`, `composer.json`, main file with **WC guard** and `plugins_loaded` → root class.
2. Add **`WooCommerce\CheckoutNoteHandler`** (name as you prefer) whose constructor registers **one** appropriate hook (e.g. order meta or checkout field)—not scattered hooks.
3. Threshold via **`apply_filters( 'my_plugin_note_threshold', 500 )`**.
4. No business logic in the main plugin file.
5. Strings translated; if any UI in JS, localize.

---

## 6. Quick links

- **System prompt:** [`docs/prompt.md`](prompt.md)
- **Strict rules:** [`docs/rules.md`](rules.md)
- **This plugin’s behavior:** [`docs/analyze.md`](analyze.md)

---

*Derived from the Bolt Bundle codebase; reuse verbatim or adapt namespaces/prefixes for other plugins.*
