# Timber Template Status for WooCommerce Plugin

Shows your Twig (Timber) WooCommerce template overrides on the WooCommerce status page (WooCommerce > Status > Templates), with the same `@version` checks that WooCommerce runs on classic PHP overrides.

## The problem

Timber themes usually render WooCommerce by intercepting `wc_get_template` and dispatching to Twig templates in a folder like `resources/views/woocommerce/`. The template checker on the WooCommerce status page only scans your theme for PHP files, so it never sees those Twig overrides. When a WooCommerce update changes a template you mirrored (new checkout fields, hooks, nonces, and so on), nothing warns you.

## What it does

This plugin adds your Twig overrides to that same status report:

- It reads the template list from WooCommerce itself (`WC_Admin_Status::scan_template_files`), so it always matches the WooCommerce version you have installed.
- For every core template `path/name.php` it looks for `path/name.twig` in your theme's Timber view directories. The child theme is checked before the parent, the same order Timber resolves templates at runtime.
- Matches are appended to the report through the `woocommerce_rest_prepare_system_status` filter, which feeds both the wp-admin status page and the `/wc/v3/system_status` REST endpoint. The outdated-templates warning banner is triggered when needed.
- It never touches `wc_get_template`. It only filters report data, so it cannot interfere with rendering.

## Versioning your Twig templates

Tell the checker which core template version a Twig file mirrors by adding an `@version` tag, for example as the first line:

```twig
{# @version 9.7.0 #}
```

Copy the version from the `@version` header of the WooCommerce core template you mirrored. The status page then behaves exactly as it does for PHP overrides:

- No tag: a "version header missing" warning.
- Tag older than the installed core template: an "out of date" warning, plus the warning banner at the top of the section.
- Tag equal to or newer than core: listed clean.

When you port upstream changes after a WooCommerce update, bump the tag to the new core version.

## Requirements and assumptions

You need WooCommerce and a theme that uses [Timber](https://timber.github.io/docs/) (v1, or v2 with `Timber::$dirname`).

The plugin assumes your WooCommerce Twig templates live in `<view dir>/woocommerce/`, which is the convention from Timber's WooCommerce guide. If your theme uses a different layout, replace the scanned directories:

```php
add_filter('timber_wc_template_status_roots', fn () => [
    get_stylesheet_directory() . '/templates/shop',
]);
```

Paths are absolute, and the array order is the resolution order (first match wins).

## Install

Drop the plugin directory into `wp-content/plugins/` (or `web/app/plugins/` on Bedrock) and activate it. There is no UI or configuration; just open WooCommerce > Status > Templates.

Note that WooCommerce caches the native part of the theme section (the PHP override scan) for an hour in the `wc_system_status_theme_info` transient, so changes to PHP override version headers can lag behind. Run `wp transient delete wc_system_status_theme_info` to force a rescan. The Twig rows added by this plugin are computed fresh on every request and are never cached.

## License

GPL-2.0-or-later.
