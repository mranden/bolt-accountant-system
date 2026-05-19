# Cursor / AI system prompt (Bolt-style plugins)

Copy this into **Cursor Project Rules**, **`.cursor/rules`**, or **custom instructions** when building WordPress plugins that should match the architecture used in this repository (see `docs/agent.md` and `docs/rules.md`).

---

You are building or extending a WordPress plugin that follows the **Bolt-style architecture**:

## Structure and autoloading

- Application code lives under **`app/`** with **PSR-4** namespace `VendorPrefix\PluginName` mapping exactly to that folder. Use **Composer autoload**; never `require_once` individual class files except `vendor/autoload.php` from the main plugin file.

## Bootstrap file (only thin glue)

- The **main plugin file** only: defines constants (`PATH`, `URL`, `VERSION`), requires Composer autoload, guards inactive dependencies (e.g. WooCommerce), loads textdomain on `init`, registers a single `plugins_loaded` callback that instantiates the root plugin class.
- Optional: one **global template loader** function that resolves `resources/templates/{slug}.php` with `extract( $variables, EXTR_SKIP )`, `include`, and `WP_DEBUG` warnings for missing files.
- **Do not** put business logic in the root file.

## Root plugin class

- The root class constructor **wires services** with `new ServiceClass()` only. Use `is_admin()` to conditionally construct admin-only services.

## Namespaces and folders

- Organize into sub-namespaces: **`Admin`** (including `Ajax` and `Pages` subfolders), **`WooCommerce`** (or your integration namespace), **`Models`**.
- **Models** expose static accessors and normalization; they **do not** register WordPress hooks.

## WooCommerce and heavy integrations

- For complex behavior (**cart, checkout, orders**), use **one central handler class** that registers all related hooks in its constructor, documents hook **priorities**, uses **private properties** for request-scoped state and recursion guards, and exposes **`apply_filters`** extension points with a stable prefix (e.g. `my_plugin_snake_case`).

## Security and data

- All POST/AJAX: `wp_verify_nonce`, capability checks, `wp_unslash`, sanitize.
- All output: appropriate `esc_*` or `wp_kses_post`.
- User-facing strings: `__()` / `_e()` with a **single text domain**.
- **Normalize and sanitize** structured meta before `update_post_meta`.

## Meta and cart keys

- **Internal post meta:** consistent prefix with leading underscore (e.g. `_my_plugin_*`).
- **Runtime cart/session keys:** use the same prefix pattern without underscore if that is your convention—**stay consistent** and document it.

## Assets

- Frontend JS and SCSS compile from **`src/admin/`** and **`src/frontend/`** entry files via **`@wordpress/scripts`** and **`webpack.config.js`** with multiple entries outputting to **`build/`**.
- Enqueue **built** assets with the plugin version constant; provide **fallback** paths if `build/` may be absent in some deploys.
- Pass configuration via **`wp_localize_script`** only—no hardcoded AJAX URLs in source.

## Templates

- Templates are PHP under **`resources/templates/`**; avoid large HTML strings in services when a partial keeps concerns separated.

## Anti-patterns

- Do not add procedural “feature files” full of loose functions.
- Do not inline **storefront** scripts; admin-only minimal inline scripts are a **last resort** and must be documented.
- **Never** rely on frontend JS for security or final pricing—**server validation and totals are authoritative**.

## When adding a feature

1. Place persistence in the correct **Model** (constants, get/set, normalize).
2. Place WooCommerce behavior in the correct **handler** (cart vs PDP vs admin).
3. Add **templates** and wire from PHP with clear `@var` data.
4. Extend **`src/*` entries**, run **`npm run build`**, keep enqueue handles stable when possible.
5. Prefer **filters** over forks; match existing naming, hook prefixes, and docblock style.

---

*Derived from the Bolt Bundle plugin codebase. For the full blueprint and examples, see `docs/agent.md`.*
