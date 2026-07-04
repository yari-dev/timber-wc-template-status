<?php

declare(strict_types=1);

/**
 * Plugin Name:       Timber Template Status for WooCommerce
 * Plugin URI:        https://github.com/yari-dev/timber-wc-template-status
 * Description:       Shows Twig (Timber) WooCommerce template overrides on the WooCommerce status page, including @version checks. The built-in checker only sees PHP overrides.
 * Version:           1.0.0
 * Author:            Yari
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       timber-wc-template-status
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 */

namespace TimberWcTemplateStatus;

if (! defined('ABSPATH')) {
    exit;
}

final class TemplateStatus
{
    private const WC_VIEWS_SUBDIR = 'woocommerce';

    public static function boot(): void
    {
        add_filter('woocommerce_rest_prepare_system_status', [new self(), 'filterSystemStatus']);
    }

    public function filterSystemStatus(mixed $response): mixed
    {
        if (! $response instanceof \WP_REST_Response) {
            return $response;
        }

        $data = $response->get_data();
        if (! is_array($data) || ! is_array($data['theme'] ?? null)) {
            return $response;
        }

        $overrides = $this->twigOverrides();
        if ($overrides === []) {
            return $response;
        }

        $data['theme']['overrides'] = array_merge(
            is_array($data['theme']['overrides'] ?? null) ? $data['theme']['overrides'] : [],
            $overrides,
        );

        foreach ($overrides as $override) {
            if ($override['core_version'] !== ''
                && ($override['version'] === '' || version_compare($override['version'], $override['core_version'], '<'))
            ) {
                $data['theme']['has_outdated_templates'] = true;
                break;
            }
        }

        $response->set_data($data);

        return $response;
    }

    private function twigOverrides(): array
    {
        if (! function_exists('WC')) {
            return [];
        }

        $coreDir = trailingslashit(WC()->plugin_path()) . 'templates/';

        if (! class_exists('WC_Admin_Status')) {
            include_once trailingslashit(WC()->plugin_path()) . 'includes/admin/class-wc-admin-status.php';
        }
        if (! class_exists('WC_Admin_Status')) {
            return [];
        }

        $roots = $this->viewRoots();
        if ($roots === []) {
            return [];
        }

        $themeRoot = trailingslashit(wp_normalize_path(get_theme_root()));
        $overrides = [];

        foreach (\WC_Admin_Status::scan_template_files($coreDir) as $file) {
            $file = wp_normalize_path((string) $file);
            $twig = preg_replace('/\.php$/', '.twig', $file);
            if (! is_string($twig) || $twig === '') {
                continue;
            }

            foreach ($roots as $root) {
                $candidate = trailingslashit($root) . $twig;
                if (! file_exists($candidate)) {
                    continue;
                }

                $overrides[] = [
                    'file'         => str_replace($themeRoot, '', wp_normalize_path($candidate)),
                    'version'      => $this->fileVersion($candidate),
                    'core_version' => (string) \WC_Admin_Status::get_file_version($coreDir . $file),
                ];

                break;
            }
        }

        return $overrides;
    }

    private function viewRoots(): array
    {
        $roots = [];

        if (class_exists('Timber\Timber')) {
            $dirnames = $this->flatten((array) (\Timber\Timber::$dirname ?? 'views'));

            foreach (array_unique([get_stylesheet_directory(), get_template_directory()]) as $theme) {
                foreach ($dirnames as $dirname) {
                    $roots[] = trailingslashit($theme) . trim($dirname, '/\\') . '/' . self::WC_VIEWS_SUBDIR;
                }
            }
        }

        $roots = array_values(array_filter(array_unique($roots), 'is_dir'));
        $roots = apply_filters('timber_wc_template_status_roots', $roots);

        return is_array($roots) ? array_values(array_filter($roots, 'is_string')) : [];
    }

    private function fileVersion(string $path): string
    {
        if (! is_readable($path)) {
            return '';
        }

        $head = file_get_contents($path, false, null, 0, 8 * 1024);
        if (! is_string($head)) {
            return '';
        }

        return preg_match('/@version\s+([0-9]+(?:\.[0-9a-z\-]+)*)/i', $head, $match) === 1
            ? $match[1]
            : '';
    }

    private function flatten(array $values): array
    {
        $out = [];
        array_walk_recursive($values, static function (mixed $value) use (&$out): void {
            if (is_string($value) && $value !== '') {
                $out[] = $value;
            }
        });

        return $out;
    }
}

TemplateStatus::boot();
