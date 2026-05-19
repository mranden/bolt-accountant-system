# Agent rules — Bolt-style WordPress plugins

Strict rules for AI and human developers when building plugins that follow this architecture. Pair with **`docs/prompt.md`** (system prompt) and **`docs/agent.md`** (full context).

---

## Must always

1. **Use Composer PSR-4 autoload** for all application code under `app/`; fail fast if `vendor/autoload.php` is missing (or document dev setup clearly).

2. **Keep application PHP** in `app/` only, except the **single main bootstrap** plugin file.

3. **Gate dependency construction**: e.g. if WooCommerce is required, use `class_exists( 'WooCommerce' )` before loading integration classes; show an **admin notice** when the dependency is inactive.

4. **Register hooks in class constructors** (or a dedicated `init()` called from the constructor)—not at arbitrary file load in scattered files.

5. **Separate concerns** into namespaces/folders: **Admin** (including `Ajax`, `Pages`), **WooCommerce** (or integration layer), **Models**.

6. **Centralize cart/checkout/order** mutation in **one handler class** per major domain (the “CartHandler pattern”)—avoid splitting the same lifecycle across many unrelated classes.

7. **Use nonces + capabilities** for saves, AJAX, and any privileged action.

8. **Normalize and sanitize** structured arrays before writing meta or options.

9. **Prefix filters and actions** with the plugin slug: `my_plugin_*` (snake_case).

10. **Prefix internal meta keys** consistently, e.g. `_my_plugin_*`.

11. **Enqueue compiled assets** from `build/` when present; document fallbacks if the repo supports deploys without a build step.

12. **Internationalize** user-facing strings with one text domain; pass strings to JS via **`wp_localize_script`**.

13. **Document non-obvious hook priorities** (especially `woocommerce_before_calculate_totals` and anything that affects pricing).

14. **Prefer `apply_filters`** for limits, toggles, and behavior third parties may need to override.

## Must never

1. **Never** put business logic in the main plugin bootstrap file beyond wiring and guards.

2. **Never** register the same WooCommerce hook in multiple places without an explicit, documented reason.

3. **Never** trust frontend JS for **authorization, validation, or final prices**—server is authoritative.

4. **Never** remove or skip the **build pipeline** for maintained JS/CSS features; add webpack entries when adding new bundles.

5. **Never** scatter `$_POST` / `$_GET` handling without nonce and capability checks.

6. **Never** output unescaped user- or DB-sourced data in HTML attributes or HTML content.

## Should prefer

1. **Templates** (`resources/templates/`) over huge inline HTML in PHP classes.

2. **Typed properties and return types** in PHP 8+ where practical.

3. **Strict comparisons** and `in_array( ..., true )` for enums and allowed lists.

4. **Private state** on handler instances instead of globals for recursion guards and request context.

5. **Conditional asset loading** (enqueue only on relevant screens / cart states) with an escape-hatch filter.

## Documented exceptions (Bolt reference)

- A **thin procedural layer** in the main file (textdomain, `plugins_loaded` callback, global template helper) is acceptable.
- **Minimal inline admin scripts** for WooCommerce screen quirks are a last resort only; avoid on the storefront.

---

*These rules mirror the conventions used in the Bolt Bundle plugin. For implementation analysis of this repo specifically, see `docs/analyze.md`.*
