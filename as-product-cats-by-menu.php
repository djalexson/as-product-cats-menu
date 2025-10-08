<?php
/**
 * Plugin Name: AS Product Categories Menu
 * Description: Автосинхронизация категорий WooCommerce с меню плюс виджет, подруженный с Polylang.
 * Author: Alex
 * Version: 1.3.1
 * Text Domain: as-pcm
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('AS_PCM_VERSION')) {
    define('AS_PCM_VERSION', '1.3.1');
}

if (!defined('AS_PCM_MAIN_FILE')) {
    define('AS_PCM_MAIN_FILE', __FILE__);
}

if (!defined('AS_PCM_PATH')) {
    define('AS_PCM_PATH', plugin_dir_path(__FILE__));
}

if (!defined('AS_PCM_URL')) {
    define('AS_PCM_URL', plugin_dir_url(__FILE__));
}

if (function_exists('opcache_invalidate')) {
    $as_pcm_opcache_files = [
        __FILE__,
        AS_PCM_PATH . 'includes/class-as-product-cats-by-menu.php',
        AS_PCM_PATH . 'includes/class-as-pcm-walker.php',
        AS_PCM_PATH . 'includes/class-as-pcm-widget.php',
    ];

    foreach ($as_pcm_opcache_files as $as_pcm_file) {
        if (file_exists($as_pcm_file)) {
            @opcache_invalidate($as_pcm_file, true);
        }
    }
}

require_once AS_PCM_PATH . 'includes/class-as-pcm-walker.php';
require_once AS_PCM_PATH . 'includes/class-as-pcm-widget.php';
require_once AS_PCM_PATH . 'includes/class-as-product-cats-by-menu.php';

function as_pcm_bootstrap() {
    global $as_pcm_core;

    if (!isset($as_pcm_core) || !($as_pcm_core instanceof AS_Product_Cats_By_Menu)) {
        $as_pcm_core = new AS_Product_Cats_By_Menu();
    }
}
add_action('plugins_loaded', 'as_pcm_bootstrap', 5);

register_deactivation_hook(__FILE__, 'as_pcm_deactivate');
register_uninstall_hook(__FILE__, 'as_pcm_uninstall');

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'as_pcm_plugin_action_links');

function as_pcm_plugin_action_links($links) {
    $url = admin_url('themes.php?page=' . AS_Product_Cats_By_Menu::PAGE_SLUG);
    array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'as-pcm') . '</a>');
    return $links;
}

function as_pcm_deactivate() {
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
}

function as_pcm_uninstall() {
    global $wpdb;

    // 1) Полная очистка созданных пунктов меню
    if (isset($GLOBALS['as_pcm_core']) && $GLOBALS['as_pcm_core'] instanceof AS_Product_Cats_By_Menu) {
        $GLOBALS['as_pcm_core']->cleanup_all_menus();
    }

    // 2) Удаление опций
    delete_option(AS_Product_Cats_By_Menu::OPT_MENU_MAP);
    delete_option(AS_Product_Cats_By_Menu::OPT_MENU_STRUCTURE);
    delete_option(AS_Product_Cats_By_Menu::OPT_AUTO_CREATE);
    delete_option('as_pcm_override_wc_widget');

    if (is_multisite()) {
        delete_site_option(AS_Product_Cats_By_Menu::OPT_MENU_MAP);
        delete_site_option(AS_Product_Cats_By_Menu::OPT_MENU_STRUCTURE);
        delete_site_option(AS_Product_Cats_By_Menu::OPT_AUTO_CREATE);
        delete_site_option('as_pcm_override_wc_widget');
    }

    // 3) Транзиенты
    if (isset($wpdb->options)) {
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_as_pcm_%' OR option_name LIKE '_transient_timeout_as_pcm_%'");
    }
    if (is_multisite() && isset($wpdb->sitemeta)) {
        $wpdb->query("DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE '_site_transient_as_pcm_%' OR meta_key LIKE '_site_transient_timeout_as_pcm_%'");
    }

    // 4) Мета-данные пользователей и пунктов меню
    if (isset($wpdb->usermeta)) {
        $wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'as_pcm_%'");
    }
    if (isset($wpdb->postmeta)) {
        $meta_key = AS_Product_Cats_By_Menu::MENU_ITEM_TERM_META;
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", $meta_key));
    }

    // 5) Кеши
    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }

    if (class_exists('Redis')) {
        try {
            $redis = new Redis();
            if ($redis->connect('/run/redis/redis.sock')) {
                $redis->flushAll();
                $redis->close();
            }
        } catch (Exception $e) {
            // ignore
        }
    }
}
