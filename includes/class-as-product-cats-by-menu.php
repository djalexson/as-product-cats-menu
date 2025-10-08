<?php
if (!defined('ABSPATH')) {
    exit;
}

class AS_Product_Cats_By_Menu {
    const OPT_MENU_MAP = 'as_pcm_menu_map';
    const OPT_MENU_STRUCTURE = 'as_pcm_menu_structure';
    const PAGE_SLUG = 'as-pcm';
    const MENU_ITEM_TERM_META = '_as_pcm_term_id';
    const OPT_AUTO_CREATE = 'as_pcm_auto_create_done';
    
    // Шаблон сортировки категорий (микс групп и одиночных элементов)
   
    protected $category_order = [
        'DISPOSABLE VAPES' => [
            'BROOKLYN BALMY GO',
            'DRIPPED BAR',
            'DRIPPED GOFLOW',
            'KILLA SWITCH',
            'MICRO POD',
            'MUSS MARMOL 700',
            'OXBAR',
            'PUFFMI',
            'SKE CRYSTAL',
            'SKE CRYSTAL 600 PRO KIT',
            'SKE CRYSTAL 600 PRO POD',
            'SKE AMARE CRYSTAL ONE',
            'SKE CRYSTAL BAR',
            'VOZOL NEON 1000',
            'ZOVOO DRAGBAR',
        ],

        'VAPE & E-LIQUID' => [
            'E-LIQUID',
            'VAPES',
        ],

        'NICOTINE POUCHES' => [
            'KILLA' => [
							  'KILLA',
                'KILLA XXL',
                'KILLA MINI',
                'KILLA DRY',
                'KILLA FLASH',
                'KILLA EXCLUSIVE',
            ],
            'PABLO' => [
                'PABLO',
                'PABLO MINI',
                'PABLO DRY',
                'PABLO EXCLUSIVE',
            ],
            'BLCK',
            'EXTRIME',
            'ACTIVE GENERATION',
            'HAIZA',
            'PURE ICE',
            'SIBERIA',
            'SKRUF',
            'VELO',
            'WHITE FOX',
            'ALL PRODUCTS...' => [
                'CUBA',
                'KURWA',
                'ACE SUPERWHITE',
                'CHAPO WHITE',
                'GLITCH',
                'LUNDGRENS',
                'LIPS',
                'VOLT',
            ],
        ],
    ];

    public function __construct() {
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);

        add_action('wp_ajax_as_pcm_resync', [$this, 'ajax_resync']);
        add_action('wp_ajax_as_pcm_cleanup_all_menus', [$this, 'ajax_cleanup_all_menus']);
        add_action('wp_ajax_as_pcm_sort_menu', [$this, 'ajax_sort_menu']);

        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);

        add_action('created_product_cat', [$this, 'on_term_created'], 10, 1);
        add_action('edited_product_cat', [$this, 'on_term_edited'], 10, 1);
        add_action('delete_product_cat', [$this, 'on_term_deleted'], 10, 1);

        add_action('widgets_init', [$this, 'override_woocommerce_widgets'], 100);

        add_action('wp_update_nav_menu', [$this, 'on_nav_menu_saved']);
        add_action('wp_nav_menu_item_custom_fields', [$this, 'render_nav_menu_hidden_field'], 10, 4);
        add_action('wp_update_nav_menu_item', [$this, 'on_nav_menu_item_saved'], 10, 3);

        add_action('admin_notices', [$this, 'render_admin_notices']);

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('as-pcm resync', [$this, 'cli_resync']);
        }
    }

    public function add_settings_page() {
        add_submenu_page(
            'themes.php',
            __('AS Product Categories Menu', 'as-pcm'),
            __('AS Product Categories Menu', 'as-pcm'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render_settings_page']
        );
    }

    public function register_settings() {
        register_setting('as_pcm_group', self::OPT_MENU_MAP, [
            'type'              => 'array',
            'sanitize_callback' => [$this, 'sanitize_menu_map'],
            'default'           => [],
        ]);

        register_setting('as_pcm_group', 'as_pcm_override_wc_widget', [
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => false,
        ]);
    }

    public function sanitize_menu_map($input) {
        $output = [];
        if (is_array($input)) {
            foreach ($input as $lang => $menu_id) {
                $output[sanitize_key($lang)] = absint($menu_id);
            }
        }
        return $output;
    }

    public function get_languages() {
        if (function_exists('pll_languages_list')) {
            $slugs = pll_languages_list(['fields' => 'slug']);
            if (!empty($slugs)) {
                return $slugs;
            }
        }
        return ['default'];
    }

    public function current_lang_slug() {
        if (function_exists('pll_current_language')) {
            $slug = pll_current_language('slug');
            if ($slug) {
                return $slug;
            }
        }
        return 'default';
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $menus    = wp_get_nav_menus();
        $menu_map = get_option(self::OPT_MENU_MAP, []);
        $langs    = $this->get_languages();
        $override_enabled = (bool) get_option('as_pcm_override_wc_widget', false);

        $menu_options = ['0' => __('— Not set —', 'as-pcm')];
        foreach ($menus as $menu) {
            $menu_options[(string) $menu->term_id] = $menu->name;
        }

        // Проверяем, все ли языки имеют назначенные меню
        $all_menus_assigned = true;
        foreach ($langs as $lang_slug) {
            if (empty($menu_map[$lang_slug])) {
                $all_menus_assigned = false;
                break;
            }
        }

        $lang_labels = [];
        if (function_exists('pll_languages_list')) {
            $slugs = pll_languages_list(['fields' => 'slug']);
            $names = pll_languages_list(['fields' => 'name']);
            if (is_array($slugs) && is_array($names)) {
                foreach ($slugs as $index => $slug) {
                    if (isset($names[$index])) {
                        $lang_labels[$slug] = sprintf('%s (%s)', $names[$index], $slug);
                    }
                }
            }
        }
        if (empty($lang_labels)) {
            $lang_labels['default'] = __('Default', 'as-pcm');
        }

        ?>
        <div class="wrap as-pcm-wrap">
            <h1><?php esc_html_e('AS Product Categories Menu', 'as-pcm'); ?></h1>
            <p><?php esc_html_e('Map WooCommerce product categories to navigation menus per language. The widget renders the mapped menu structure.', 'as-pcm'); ?></p>

            <?php settings_errors(); ?>

            <form method="post" action="options.php">
                <?php settings_fields('as_pcm_group'); ?>
                <table class="form-table as-pcm-settings-table" role="presentation">
                    <tbody>
                        <?php foreach ($langs as $slug) :
                            $label = isset($lang_labels[$slug]) ? $lang_labels[$slug] : $slug;
                            $assigned = isset($menu_map[$slug]) ? (string) $menu_map[$slug] : '0';
                        ?>
                        <tr>
                            <th scope="row"><label><?php echo esc_html($label); ?></label></th>
                            <td>
                                <select name="<?php echo esc_attr(self::OPT_MENU_MAP . '[' . $slug . ']'); ?>">
                                    <?php foreach ($menu_options as $id => $title) : ?>
                                        <option value="<?php echo esc_attr($id); ?>" <?php selected($assigned, $id); ?>>
                                            <?php echo esc_html($title); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php esc_html_e('Choose the menu that contains product categories for this language.', 'as-pcm'); ?></p>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr>
                            <th scope="row"><?php esc_html_e('Override WooCommerce widget', 'as-pcm'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="as_pcm_override_wc_widget" value="1" <?php checked($override_enabled); ?> />
                                    <?php esc_html_e('Replace the default WooCommerce Product Categories widget.', 'as-pcm'); ?>
                                </label>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button(); ?>
            </form>
            <div class="as-pcm-panel">
                <h2><?php esc_html_e('Manual operations', 'as-pcm'); ?></h2>
                <p><?php esc_html_e('Use these actions to resync product categories or to clear all assigned menus.', 'as-pcm'); ?></p>

                <?php if ($all_menus_assigned && count($langs) > 1) : ?>
                <div class="as-pcm-sort-options">
                    <h3><?php esc_html_e('Select languages for sorting:', 'as-pcm'); ?></h3>
                    <div class="as-pcm-lang-checkboxes">
                        <?php foreach ($langs as $slug) : 
                            $label = isset($lang_labels[$slug]) ? $lang_labels[$slug] : $slug;
                        ?>
                        <label class="as-pcm-lang-label">
                            <input type="checkbox" class="as-pcm-lang-checkbox" name="as_pcm_sort_langs[]" value="<?php echo esc_attr($slug); ?>" checked />
                            <span><?php echo esc_html($label); ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="as-pcm-actions">
                    <button type="button" class="button button-secondary as-pcm-action-btn" data-action="resync">
                        <?php esc_html_e('Run synchronization', 'as-pcm'); ?>
                    </button>
                    <button type="button" class="button button-secondary as-pcm-action-btn" data-action="sort_menu" <?php echo $all_menus_assigned ? '' : 'disabled'; ?>>
                        <?php esc_html_e('Sort menu by template', 'as-pcm'); ?>
                    </button>
                    <button type="button" class="button button-secondary as-pcm-action-btn as-pcm-button-danger" data-action="cleanup_all_menus" <?php echo $all_menus_assigned ? '' : 'disabled'; ?>>
                        <?php esc_html_e('Remove categories from assigned menus', 'as-pcm'); ?>
                    </button>
                </div>

                <p class="description">
                    <?php 
                    if ($all_menus_assigned) {
                        esc_html_e('Sync adds missing categories. Sort arranges by predefined order and removes unlisted items. Cleanup removes all category items from assigned menus.', 'as-pcm');
                    } else {
                        esc_html_e('Assign menus for all languages to enable sorting and cleanup operations.', 'as-pcm');
                    }
                    ?>
                </p>
            </div>

            <div id="as-pcm-ajax-notice" style="display:none;"></div>
        </div>
        <?php
    }

    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'appearance_page_' . self::PAGE_SLUG) {
            return;
        }

        $script_path = AS_PCM_PATH . 'assets/js/admin.js';
        $script_url  = AS_PCM_URL . 'assets/js/admin.js';
        $script_enqueued = false;

        if (file_exists($script_path)) {
            wp_enqueue_script(
                'as-pcm-admin',
                $script_url,
                ['jquery'],
                filemtime($script_path),
                true
            );
            $script_enqueued = true;
        }

        $style_path = AS_PCM_PATH . 'assets/css/admin.css';
        $style_url  = AS_PCM_URL . 'assets/css/admin.css';

        if (file_exists($style_path)) {
            wp_enqueue_style(
                'as-pcm-admin',
                $style_url,
                [],
                filemtime($style_path)
            );
        }

        if ($script_enqueued) {
            wp_localize_script('as-pcm-admin', 'asPcmData', [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('as_pcm_ajax_nonce'),
                'i18n'     => [
                    'resync_success'     => __('Product category menus synced successfully.', 'as-pcm'),
                    'cleanup_success'    => __('Assigned product category menus have been cleared.', 'as-pcm'),
                    'sort_success'       => __('Menu sorted by template successfully.', 'as-pcm'),
                    'settings_saved'     => __('Settings saved.', 'as-pcm'),
                    'error'              => __('An error occurred. Please try again.', 'as-pcm'),
                    'processing'         => __('Processing…', 'as-pcm'),
                    'confirm_cleanup'    => __('This will remove all product categories from the assigned menus. Continue?', 'as-pcm'),
                    'confirm_sort'       => __('This will sort the menu and remove items not in the predefined list. Continue?', 'as-pcm'),
                    'no_langs_selected'  => __('Please select at least one language for sorting.', 'as-pcm'),
                ],
            ]);
        }
    }

    public function render_admin_notices() {
        if (!is_admin() || !function_exists('get_current_screen')) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'appearance_page_' . self::PAGE_SLUG) {
            return;
        }

        if (!empty($_GET['as_pcm_notice'])) {
            $message = sanitize_text_field(urldecode($_GET['as_pcm_notice']));
            if ($message) {
                printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html($message));
            }
        }
    }

    public function ajax_resync() {
        check_ajax_referer('as_pcm_ajax_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'as-pcm')]);
        }

        // 1) Синхронизируем меню с таксономией
        $this->resync_all();
        // 2) Сразу сортируем по шаблону (по всем языкам), чтобы получить целевую структуру
        
        wp_send_json_success(['message' => __('Product category menus synced', 'as-pcm')]);
    }

    public function ajax_cleanup_all_menus() {
        check_ajax_referer('as_pcm_ajax_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'as-pcm')]);
        }

        $this->cleanup_all_menus();
        wp_send_json_success(['message' => __('Assigned product category menus have been cleared.', 'as-pcm')]);
    }

    public function ajax_sort_menu() {
        check_ajax_referer('as_pcm_ajax_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'as-pcm')]);
        }

        $selected_langs = !empty($_POST['langs']) && is_array($_POST['langs']) 
            ? array_map('sanitize_key', $_POST['langs']) 
            : [];

        if (empty($selected_langs)) {
            wp_send_json_error(['message' => __('No languages selected for sorting.', 'as-pcm')]);
        }

        $this->sort_menus_by_template($selected_langs);
        wp_send_json_success(['message' => __('Menu sorted by template successfully.', 'as-pcm')]);
    }

    public function override_woocommerce_widgets() {
        register_widget('AS_PCM_Widget');

        $override_enabled = (bool) get_option('as_pcm_override_wc_widget', false);
        $override_enabled = apply_filters('as_pcm_override_wc_widget_enabled', $override_enabled);
        if (!$override_enabled) {
            return;
        }

        if (!class_exists('WooCommerce', false) || !class_exists('WC_Widget', false) || !class_exists('WC_Widget_Product_Categories', false)) {
            return;
        }

        unregister_widget('WC_Widget_Product_Categories');
        register_widget('AS_PCM_Widget_WC_Override');
    }

    public function render_nav_menu_hidden_field($item_id, $item, $depth, $args) {
        if (!is_admin()) {
            return;
        }

        $term_id = $this->associated_term_id_from_menu_item($item, true);
        $input_id = 'edit-menu-item-as-pcm-term-' . (int) $item_id;

        echo '<p class="field-as-pcm-term-id description description-wide" style="display:none;">';
        echo '<label for="' . esc_attr($input_id) . '">';
        echo '<input type="hidden" id="' . esc_attr($input_id) . '" name="as_pcm_term_id[' . (int) $item_id . ']" value="' . esc_attr($term_id ?: '') . '" />';
        echo '</label>';
        echo '</p>';

        if ($term_id) {
            echo '<p class="description description-wide as-pcm-term-note"><strong>' . esc_html__('AS PCM category ID:', 'as-pcm') . '</strong> ' . esc_html($term_id) . '</p>';
        }
    }

    public function on_nav_menu_item_saved($menu_id, $menu_item_id, $args) {
        if (!is_admin()) {
            return;
        }

        if (empty($_POST['as_pcm_term_id']) || !is_array($_POST['as_pcm_term_id'])) {
            return;
        }

        if (!array_key_exists($menu_item_id, $_POST['as_pcm_term_id'])) {
            return;
        }

        $term_id = absint($_POST['as_pcm_term_id'][$menu_item_id]);
        if ($term_id) {
            $this->ensure_menu_item_term_meta($menu_item_id, $term_id);
        } else {
            delete_post_meta($menu_item_id, self::MENU_ITEM_TERM_META);
        }
    }

    protected function ensure_menu_item_term_meta($menu_item_id, $term_id) {
        $menu_item_id = absint($menu_item_id);
        $term_id      = absint($term_id);

        if (!$menu_item_id || !$term_id) {
            return;
        }

        $current = get_post_meta($menu_item_id, self::MENU_ITEM_TERM_META, true);
        if ((int) $current !== $term_id) {
            update_post_meta($menu_item_id, self::MENU_ITEM_TERM_META, $term_id);
        }
    }

    protected function associated_term_id_from_menu_item($item, $ensure_meta = false) {
        if (!is_object($item)) {
            return 0;
        }

        $term_id = 0;

        if ($item->type === 'taxonomy' && $item->object === 'product_cat') {
            $term_id = (int) $item->object_id;
            if ($ensure_meta && $term_id) {
                $this->ensure_menu_item_term_meta($item->ID, $term_id);
            }
        }

        if (!$term_id) {
            $meta = get_post_meta($item->ID, self::MENU_ITEM_TERM_META, true);
            if ($meta) {
                $term_id = (int) $meta;
            }
        }

        return $term_id > 0 ? $term_id : 0;
    }

    protected function get_menu_item_parent($menu_item_id) {
        $parent = get_post_meta($menu_item_id, '_menu_item_menu_item_parent', true);
        return $parent ? (int) $parent : 0;
    }

    protected function remove_duplicate_menu_items($menu_id) {
        $menu_id = absint($menu_id);
        if (!$menu_id) {
            return;
        }

        $items = wp_get_nav_menu_items($menu_id, [
            'post_status'            => 'any',
            'update_post_term_cache' => false,
            'update_menu_item_cache' => false,
        ]);
        if (!$items) {
            return;
        }

        $seen = [];
        foreach ($items as $item) {
            $term_id = $this->associated_term_id_from_menu_item($item, true);
            if (!$term_id) {
                continue;
            }

            if (!isset($seen[$term_id])) {
                $seen[$term_id] = $item->ID;
                continue;
            }

            wp_delete_post($item->ID, true);
        }

        wp_cache_delete($menu_id, 'nav_menu_items');
        wp_cache_delete('nav_menu_items_' . $menu_id, 'posts');
    }

    protected function remove_duplicate_menu_items_bulk(array $menu_ids) {
        $menu_ids = array_unique(array_map('absint', $menu_ids));
        foreach ($menu_ids as $menu_id) {
            if ($menu_id) {
                $this->remove_duplicate_menu_items($menu_id);
            }
        }
    }

    public function get_menu_id_for_lang($lang_slug) {
        $map = get_option(self::OPT_MENU_MAP, []);
        $menu_id = isset($map[$lang_slug]) ? absint($map[$lang_slug]) : 0;
        if (!$menu_id && $lang_slug !== 'default' && isset($map['default'])) {
            $menu_id = absint($map['default']);
        }
        return $menu_id ?: 0;
    }

    public function all_mapped_menu_ids() {
        $map = get_option(self::OPT_MENU_MAP, []);
        $ids = array_filter(array_map('absint', $map));
        return array_values(array_unique($ids));
    }

    protected function get_menu_structure_option() {
        $structure = get_option(self::OPT_MENU_STRUCTURE, []);
        return is_array($structure) ? $structure : [];
    }

    protected function set_menu_structure_option(array $structure) {
        update_option(self::OPT_MENU_STRUCTURE, $structure, false);
    }

    protected function record_menu_structure($menu_id) {
        $menu_id = absint($menu_id);
        if (!$menu_id) {
            return;
        }

        $items = wp_get_nav_menu_items($menu_id, [
            'post_status'            => 'any',
            'update_post_term_cache' => false,
            'update_menu_item_cache' => false,
        ]);

        $term_by_item = [];
        if ($items) {
            foreach ($items as $item) {
                $term_id = $this->associated_term_id_from_menu_item($item, true);
                if ($term_id) {
                    $term_by_item[(int) $item->ID] = $term_id;
                }
            }
        }

        $structure = $this->get_menu_structure_option();
        $structure[$menu_id] = [];

        if ($items) {
            foreach ($items as $item) {
                $item_id = (int) $item->ID;
                if (!isset($term_by_item[$item_id])) {
                    continue;
                }

                $term_id = $term_by_item[$item_id];
                $parent_term = 0;
                if (!empty($item->menu_item_parent)) {
                    $parent_id = (int) $item->menu_item_parent;
                    if (isset($term_by_item[$parent_id]) && $term_by_item[$parent_id] !== $term_id) {
                        $parent_term = (int) $term_by_item[$parent_id];
                    }
                }

                $structure[$menu_id][$term_id] = $parent_term;
            }
        }

        $this->set_menu_structure_option($structure);
    }

    protected function record_menu_structures(array $menu_ids) {
        $menu_ids = array_unique(array_map('absint', $menu_ids));
        $menu_ids = array_filter($menu_ids);
        if (!$menu_ids) {
            return;
        }

        $this->remove_duplicate_menu_items_bulk($menu_ids);

        foreach ($menu_ids as $menu_id) {
            $this->record_menu_structure($menu_id);
        }
    }

    protected function resolve_menu_parent_term($menu_id, $term_id, $default_parent) {
        $structure = $this->get_menu_structure_option();
        if (isset($structure[$menu_id], $structure[$menu_id][$term_id])) {
            $preferred = (int) $structure[$menu_id][$term_id];
            if ($preferred > 0 && $preferred !== $term_id) {
                if ($this->find_menu_item_id_by_term($menu_id, $preferred) > 0) {
                    return $preferred;
                }
            }
            if ($preferred === 0) {
                return 0;
            }
        }

        return (int) $default_parent;
    }

    public function find_menu_item_id_by_term($menu_id, $term_id) {
        $menu_id = absint($menu_id);
        $term_id = absint($term_id);
        if (!$menu_id || !$term_id) {
            return 0;
        }

        $items = wp_get_nav_menu_items($menu_id, [
            'post_status'            => 'any',
            'update_post_term_cache' => false,
            'update_menu_item_cache' => false,
        ]);

        if (!$items) {
            return 0;
        }

        foreach ($items as $item) {
            $item_term_id = $this->associated_term_id_from_menu_item($item, true);
            if ($item_term_id && $item_term_id === $term_id) {
                return (int) $item->ID;
            }
        }

        return 0;
    }

    public function upsert_menu_item_for_term($menu_id, $term_id, array &$stack = []) {
        $menu_id = absint($menu_id);
        $term_id = absint($term_id);
        if (!$menu_id || !$term_id) {
            return 0;
        }

        if (isset($stack[$term_id])) {
            return 0;
        }
        $stack[$term_id] = true;

        $term = get_term($term_id, 'product_cat');
        if (!$term || is_wp_error($term)) {
            unset($stack[$term_id]);
            return 0;
        }

        $preferred_parent = $this->resolve_menu_parent_term($menu_id, $term_id, (int) $term->parent);
        $parent_menu_item_id = 0;
        if ($preferred_parent > 0 && $preferred_parent !== $term_id) {
            $parent_menu_item_id = $this->upsert_menu_item_for_term($menu_id, $preferred_parent, $stack);
        }

        $menu_item_id = $this->find_menu_item_id_by_term($menu_id, $term_id);

        if ($menu_item_id) {
            $args = [
                'menu-item-title'     => mb_strtoupper($term->name),
                'menu-item-type'      => 'taxonomy',
                'menu-item-object'    => 'product_cat',
                'menu-item-object-id' => $term_id,
                'menu-item-status'    => 'publish',
            ];

            $current_parent = $this->get_menu_item_parent($menu_item_id);
            if ($current_parent !== $parent_menu_item_id) {
                $args['menu-item-parent-id'] = $parent_menu_item_id;
            }

            wp_update_nav_menu_item($menu_id, $menu_item_id, $args);
            $this->ensure_menu_item_term_meta($menu_item_id, $term_id);

            unset($stack[$term_id]);
            return (int) $menu_item_id;
        }

        $created = wp_update_nav_menu_item($menu_id, 0, [
            'menu-item-title'      => mb_strtoupper($term->name),
            'menu-item-type'       => 'taxonomy',
            'menu-item-object'     => 'product_cat',
            'menu-item-object-id'  => $term_id,
            'menu-item-status'     => 'publish',
            'menu-item-parent-id'  => $parent_menu_item_id,
        ]);

        if (!is_wp_error($created)) {
            $this->ensure_menu_item_term_meta($created, $term_id);
            wp_cache_delete($menu_id, 'nav_menu_items');
            wp_cache_delete('nav_menu_items_' . $menu_id, 'posts');
            unset($stack[$term_id]);
            return (int) $created;
        }

        unset($stack[$term_id]);
        return 0;
    }

    public function delete_menu_item_for_term($menu_id, $term_id) {
        $menu_id = absint($menu_id);
        $term_id = absint($term_id);
        if (!$menu_id || !$term_id) {
            return;
        }

        $items = wp_get_nav_menu_items($menu_id, [
            'post_status'            => 'any',
            'update_post_term_cache' => false,
            'update_menu_item_cache' => false,
        ]);
        if (!$items) {
            return;
        }

        foreach ($items as $item) {
            $item_term_id = $this->associated_term_id_from_menu_item($item, true);
            if ($item_term_id && $item_term_id === $term_id) {
                wp_delete_post($item->ID, true);
            }
        }

        wp_cache_delete($menu_id, 'nav_menu_items');
        wp_cache_delete('nav_menu_items_' . $menu_id, 'posts');
    }

    public function on_nav_menu_saved($menu_id) {
        $menu_id = absint($menu_id);
        if (!$menu_id) {
            return;
        }

        if (in_array($menu_id, $this->all_mapped_menu_ids(), true)) {
            $this->record_menu_structure($menu_id);
        }
    }

    public function on_term_created($term_id) {
        $lang = $this->lang_of_term($term_id);
        $touched = [];

        if ($lang) {
            $menu_id = $this->get_menu_id_for_lang($lang);
            if ($menu_id) {
                $this->upsert_menu_item_for_term($menu_id, $term_id);
                $touched[] = $menu_id;
            }
        } else {
            foreach ($this->all_mapped_menu_ids() as $menu_id) {
                $this->upsert_menu_item_for_term($menu_id, $term_id);
                $touched[] = $menu_id;
            }
        }

        if ($touched) {
            $this->record_menu_structures(array_unique($touched));
        }
    }

    public function on_term_edited($term_id) {
        $this->on_term_created($term_id);
    }

    public function on_term_deleted($term_id) {
        $touched = [];
        foreach ($this->all_mapped_menu_ids() as $menu_id) {
            $this->delete_menu_item_for_term($menu_id, $term_id);
            $touched[] = $menu_id;
        }

        if ($touched) {
            $this->record_menu_structures(array_unique($touched));
        }
    }

    public function lang_of_term($term_id) {
        if (function_exists('pll_get_term_language')) {
            $lang = pll_get_term_language($term_id, 'slug');
            if ($lang) {
                return $lang;
            }
        }
        return null;
    }

    public function resync_all() {
        $this->auto_create_menus_if_needed();
        
        $menus = $this->all_mapped_menu_ids();
        if (!$menus) {
            return;
        }

        wp_cache_delete('product_cat', 'terms');
        wp_cache_delete('last_changed', 'terms');

        if (function_exists('pll_get_term_language') && function_exists('pll_languages_list')) {
            $languages = $this->get_languages();
            $touched = [];

            foreach ($languages as $lang) {
                $menu_id = $this->get_menu_id_for_lang($lang);
                if (!$menu_id) {
                    continue;
                }

                $terms = $this->fetch_terms_for_language($lang);
                if (empty($terms)) {
                    continue;
                }

                $sorted = $this->sort_terms_by_hierarchy($terms);
                $this->prepare_menu_structure_from_taxonomy([$menu_id], $sorted);

                foreach ($sorted as $term) {
                    $this->upsert_menu_item_for_term($menu_id, $term->term_id);
                }

                $touched[] = $menu_id;
            }

            if ($touched) {
                $this->record_menu_structures(array_unique($touched));
            }

            return;
        }

        $terms = get_terms([
            'taxonomy'               => 'product_cat',
            'hide_empty'             => false,
            'orderby'                => 'menu_order',
            'order'                  => 'ASC',
            'update_term_meta_cache' => false,
            'pad_counts'             => false,
        ]);

        if (is_wp_error($terms) || empty($terms)) {
            return;
        }

        $sorted = $this->sort_terms_by_hierarchy($terms);
        $this->prepare_menu_structure_from_taxonomy($menus, $sorted);

        foreach ($menus as $menu_id) {
            foreach ($sorted as $term) {
                $this->upsert_menu_item_for_term($menu_id, $term->term_id);
            }
        }

        $this->record_menu_structures($menus);
    }

    protected function fetch_terms_for_language($lang) {
        $args = [
            'taxonomy'               => 'product_cat',
            'hide_empty'             => false,
            'orderby'                => 'menu_order',
            'order'                  => 'ASC',
            'update_term_meta_cache' => false,
            'pad_counts'             => false,
        ];

        $lang_query = $lang;
        if ($lang === 'default' && function_exists('pll_default_language')) {
            $lang_query = pll_default_language('slug');
        }

        if (!empty($lang_query) && $lang_query !== 'default') {
            $args['lang'] = $lang_query;
        }

        $terms = get_terms($args);
        if (is_wp_error($terms)) {
            return [];
        }
        return $terms;
    }

    protected function prepare_menu_structure_from_taxonomy(array $menu_ids, array $terms) {
        $menu_ids = array_values(array_unique(array_map('absint', $menu_ids)));
        if (!$menu_ids || !$terms) {
            return;
        }

        $structure = $this->get_menu_structure_option();
        foreach ($menu_ids as $menu_id) {
            if (!isset($structure[$menu_id])) {
                $structure[$menu_id] = [];
            }
        }

        if (function_exists('pll_get_term_language')) {
            $term_menu = [];
            foreach ($terms as $term) {
                if (!isset($term->term_id)) {
                    continue;
                }

                $term_id = (int) $term->term_id;
                $lang = pll_get_term_language($term_id, 'slug');
                $menu_id = $this->get_menu_id_for_lang($lang ?: 'default');
                if ($menu_id) {
                    $term_menu[$term_id] = $menu_id;
                }
            }

            foreach ($terms as $term) {
                $term_id = isset($term->term_id) ? (int) $term->term_id : 0;
                if (!$term_id || !isset($term_menu[$term_id])) {
                    continue;
                }
                $menu_id = $term_menu[$term_id];
                $parent_id = isset($term->parent) ? (int) $term->parent : 0;
                if ($parent_id > 0) {
                    if (!isset($term_menu[$parent_id]) || $term_menu[$parent_id] !== $menu_id) {
                        $parent_id = 0;
                    }
                }
                $structure[$menu_id][$term_id] = $parent_id;
            }
        } else {
            foreach ($terms as $term) {
                $term_id = isset($term->term_id) ? (int) $term->term_id : 0;
                if (!$term_id) {
                    continue;
                }
                $parent_id = isset($term->parent) ? (int) $term->parent : 0;
                foreach ($menu_ids as $menu_id) {
                    $structure[$menu_id][$term_id] = $parent_id;
                }
            }
        }

        $this->set_menu_structure_option($structure);
    }

    protected function sort_terms_by_hierarchy(array $terms) {
        $by_parent = [];
        foreach ($terms as $term) {
            $parent = isset($term->parent) ? (int) $term->parent : 0;
            if (!isset($by_parent[$parent])) {
                $by_parent[$parent] = [];
            }
            $by_parent[$parent][] = $term;
        }

        $sorted = [];
        $this->add_terms_recursive($sorted, $by_parent, 0);
        return $sorted;
    }

    protected function add_terms_recursive(array &$sorted, array $by_parent, $parent_id) {
        if (!isset($by_parent[$parent_id])) {
            return;
        }

        foreach ($by_parent[$parent_id] as $term) {
            $sorted[] = $term;
            $this->add_terms_recursive($sorted, $by_parent, (int) $term->term_id);
        }
    }

    public function cleanup_all_menus() {
        $menu_ids = $this->all_mapped_menu_ids();
        if (!$menu_ids) {
            return;
        }

        $structure = $this->get_menu_structure_option();

        foreach ($menu_ids as $menu_id) {
            $items = wp_get_nav_menu_items($menu_id, [
                'post_status'            => 'any',
                'update_post_term_cache' => false,
                'update_menu_item_cache' => false,
            ]);

            if ($items) {
                foreach ($items as $item) {
                    // Удаляем ВСЕ элементы меню без исключений
                    wp_delete_post($item->ID, true);
                }
            }

            wp_cache_delete($menu_id, 'nav_menu_items');
            wp_cache_delete('nav_menu_items_' . $menu_id, 'posts');
            $structure[$menu_id] = [];
        }

        $this->set_menu_structure_option($structure);
    }

    public function cli_resync() {
        $this->resync_all();
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::success('AS-PCM: resync complete.');
        }
    }

    protected function auto_create_menus_if_needed() {
        $languages = $this->get_languages();
        $menu_map = get_option(self::OPT_MENU_MAP, []);
        $updated = false;

        foreach ($languages as $lang_slug) {
            if (!empty($menu_map[$lang_slug])) {
                continue;
            }

            // Проверяем, существует ли меню для этого языка
            $lang_name = $this->get_language_name($lang_slug);
            $menu_name = sprintf('Product menu (%s)', $lang_name);
            
            $existing_menu = wp_get_nav_menu_object($menu_name);
            
            if ($existing_menu) {
                // Меню уже существует - просто подставляем его
                $menu_map[$lang_slug] = $existing_menu->term_id;
                $updated = true;
            } else {
                // Создаём новое меню только если его нет
                $menu_id = wp_create_nav_menu($menu_name);
                if (!is_wp_error($menu_id)) {
                    $menu_map[$lang_slug] = $menu_id;
                    $updated = true;
                }
            }
        }

        if ($updated) {
            update_option(self::OPT_MENU_MAP, $menu_map);
        }
    }

    protected function get_language_name($lang_slug) {
        if (function_exists('pll_languages_list')) {
            $slugs = pll_languages_list(['fields' => 'slug']);
            $names = pll_languages_list(['fields' => 'name']);
            if (is_array($slugs) && is_array($names)) {
                $index = array_search($lang_slug, $slugs);
                if ($index !== false && isset($names[$index])) {
                    return $names[$index];
                }
            }
        }
        
        if ($lang_slug === 'default') {
            return 'Default';
        }
        
        return ucfirst($lang_slug);
    }

    protected function sort_menus_by_template($selected_langs = []) {
        // Если языки не указаны - обрабатываем все
        if (empty($selected_langs)) {
            $selected_langs = $this->get_languages();
        }

        $menu_map = get_option(self::OPT_MENU_MAP, []);
        $menu_ids_to_sort = [];

        // Собираем ID меню только для выбранных языков
        foreach ($selected_langs as $lang_slug) {
            if (!empty($menu_map[$lang_slug])) {
                $menu_id = absint($menu_map[$lang_slug]);
                if ($menu_id && !in_array($menu_id, $menu_ids_to_sort, true)) {
                    $menu_ids_to_sort[] = $menu_id;
                }
            }
        }

        if (empty($menu_ids_to_sort)) {
            return;
        }

        foreach ($menu_ids_to_sort as $menu_id) {
            $this->sort_single_menu_by_template($menu_id);
        }
    }

    protected function sort_single_menu_by_template($menu_id) {
        $menu_id = absint($menu_id);
        if (!$menu_id) {
            return;
        }

        // 1) Определяем язык меню
        $menu_lang = null;
        $menu_map = get_option(self::OPT_MENU_MAP, []);
        foreach ($menu_map as $lang => $mapped_id) {
            if (absint($mapped_id) === $menu_id) { $menu_lang = $lang; break; }
        }

        // 2) Загружаем термины языка и строим lookup
        $terms_args = [ 'taxonomy' => 'product_cat', 'hide_empty' => false ];
        if ($menu_lang && function_exists('pll_get_term_language')) {
            $lang_query = $menu_lang;
            if ($menu_lang === 'default' && function_exists('pll_default_language')) { $lang_query = pll_default_language('slug'); }
            if ($lang_query && $lang_query !== 'default') { $terms_args['lang'] = $lang_query; }
        }
        $terms_by_slug = [];
        $all_terms = get_terms($terms_args);
        if (!is_wp_error($all_terms)) {
            foreach ($all_terms as $term) { $terms_by_slug[$term->slug] = $term; }
        }

        // 3) Начинаем с чистого листа: удаляем ВСЕ элементы этого меню,
        // чтобы построить структуру строго по шаблону, без влияния предыдущего состояния
        $items = wp_get_nav_menu_items($menu_id, [ 'post_status' => 'any', 'update_post_term_cache' => false, 'update_menu_item_cache' => false ]);
        if ($items) {
            foreach ($items as $item) { wp_delete_post($item->ID, true); }
            wp_cache_delete($menu_id, 'nav_menu_items');
            wp_cache_delete('nav_menu_items_' . $menu_id, 'posts');
        }

        // 4) Полностью восстанавливаем структуру по шаблону (с иерархией и порядком)
    $menu_order = 1;
    $this->rebuild_menu_by_template($menu_id, $this->category_order, $terms_by_slug, 0, $menu_order, null, $menu_lang);

        // 5) Финальная зачистка битых пунктов
        $check_items = wp_get_nav_menu_items($menu_id, [ 'post_status' => 'any', 'update_post_term_cache' => false, 'update_menu_item_cache' => false ]);
        if ($check_items) {
            foreach ($check_items as $ci) {
                if ($ci->type === 'custom') {
                    $title = is_string($ci->title) ? trim($ci->title) : '';
                    $url   = (string) get_post_meta($ci->ID, '_menu_item_url', true);
                    if ($title === '' || $url === '' || $url === '#') { wp_delete_post($ci->ID, true); }
                }
            }
        }

        wp_cache_delete($menu_id, 'nav_menu_items');
        wp_cache_delete('nav_menu_items_' . $menu_id, 'posts');
        $this->record_menu_structure($menu_id);
    }

    /**
     * Полная реконструкция меню по шаблону: добавляет категории по порядку и вложенности,
     * а если нужной категории нет в языке — создаёт custom link с валидным URL (shop/home)
     */
    protected function rebuild_menu_by_template($menu_id, $structure, $terms_by_slug, $parent_item_id, &$menu_order, $parent_title = null, $menu_lang = null) {
        $parent_title_l = is_string($parent_title) ? mb_strtolower(trim($parent_title)) : null;
        foreach ($structure as $key => $value) {
            if (is_string($key) && is_array($value)) {
                $name = $this->normalize_title_alias($key);
                // Сначала пробуем найти термин в текущем языке
                $term = $this->find_term_by_name_case_insensitive($name, $terms_by_slug);
                // Если не нашли, попробуем через Polylang найти эквивалент на нужном языке
                if (!$term && function_exists('pll_get_term') && $menu_lang) {
                    $src = $this->find_term_by_name_any_language($name);
                    if ($src) {
                        $tr_id = pll_get_term((int)$src->term_id, $menu_lang);
                        if ($tr_id) {
                            $tr = get_term((int)$tr_id, 'product_cat');
                            if ($tr && !is_wp_error($tr)) { $term = $tr; }
                        }
                    }
                }

                if ($term) {
                    // taxonomy пункт
                    $item_id = $this->find_menu_item_id_by_term($menu_id, $term->term_id);
                    if (!$item_id) {
                        $item_id = wp_update_nav_menu_item($menu_id, 0, [
                            'menu-item-title'      => mb_strtoupper($name),
                            'menu-item-type'       => 'taxonomy',
                            'menu-item-object'     => 'product_cat',
                            'menu-item-object-id'  => $term->term_id,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                        if (!is_wp_error($item_id)) { $this->ensure_menu_item_term_meta($item_id, $term->term_id); }
                    } else {
                        wp_update_nav_menu_item($menu_id, $item_id, [ 'menu-item-title' => mb_strtoupper($name), 'menu-item-parent-id' => $parent_item_id, 'menu-item-position' => $menu_order ]);
                    }
                    $menu_order++;
                    $this->rebuild_menu_by_template($menu_id, $value, $terms_by_slug, $item_id, $menu_order, $name, $menu_lang);
                } else {
                    // custom link заглушка
                    $shop_url = '';
                    if (function_exists('wc_get_page_id')) { $shop_id = wc_get_page_id('shop'); if ($shop_id && $shop_id > 0) { $shop_url = get_permalink($shop_id); } }
                    if (!$shop_url) { $shop_url = $this->guess_term_link_any_language($name); }
                    if (!$shop_url) { $shop_url = home_url('/'); }

                    $existing = $this->find_custom_link_by_title($menu_id, $name, $parent_item_id);
                    if ($existing) {
                        wp_update_nav_menu_item($menu_id, $existing, [
                            'menu-item-title'      => mb_strtoupper($name),
                            'menu-item-type'       => 'custom',
                            'menu-item-url'        => $shop_url,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                        $item_id = $existing;
                    } else {
                        $item_id = wp_update_nav_menu_item($menu_id, 0, [
                            'menu-item-title'      => mb_strtoupper($name),
                            'menu-item-type'       => 'custom',
                            'menu-item-url'        => $shop_url,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                    }
                    $menu_order++;
                    if (!is_wp_error($item_id)) { $this->rebuild_menu_by_template($menu_id, $value, $terms_by_slug, $item_id, $menu_order, $name, $menu_lang); }
                }
            } elseif (is_string($value)) {
                $name = $this->normalize_title_alias($value);
                $term = $this->find_term_by_name_case_insensitive($name, $terms_by_slug);
                if (!$term && function_exists('pll_get_term') && $menu_lang) {
                    $src = $this->find_term_by_name_any_language($name);
                    if ($src) {
                        $tr_id = pll_get_term((int)$src->term_id, $menu_lang);
                        if ($tr_id) {
                            $tr = get_term((int)$tr_id, 'product_cat');
                            if ($tr && !is_wp_error($tr)) { $term = $tr; }
                        }
                    }
                }
                if ($term) {
                    // Особый случай: если дочерний элемент совпадает по названию с родительской группой,
                    // создаём отдельный пункт меню (даже если уже есть такой term в качестве родителя),
                    // поэтому намеренно НЕ переиспользуем существующий item_id
                    $is_same_as_parent = ($parent_title_l && mb_strtolower(trim($name)) === $parent_title_l);

                    if ($is_same_as_parent) {
                        $item_id = wp_update_nav_menu_item($menu_id, 0, [
                            'menu-item-title'      => mb_strtoupper($name),
                            'menu-item-type'       => 'taxonomy',
                            'menu-item-object'     => 'product_cat',
                            'menu-item-object-id'  => $term->term_id,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                        if (!is_wp_error($item_id)) { $this->ensure_menu_item_term_meta($item_id, $term->term_id); }
                        $menu_order++;
                    } else {
                        $item_id = $this->find_menu_item_id_by_term($menu_id, $term->term_id);
                        if (!$item_id) {
                            $item_id = wp_update_nav_menu_item($menu_id, 0, [
                                'menu-item-title'      => mb_strtoupper($name),
                                'menu-item-type'       => 'taxonomy',
                                'menu-item-object'     => 'product_cat',
                                'menu-item-object-id'  => $term->term_id,
                                'menu-item-status'     => 'publish',
                                'menu-item-parent-id'  => $parent_item_id,
                                'menu-item-position'   => $menu_order,
                            ]);
                            if (!is_wp_error($item_id)) { $this->ensure_menu_item_term_meta($item_id, $term->term_id); }
                        } else {
                            wp_update_nav_menu_item($menu_id, $item_id, [ 'menu-item-title' => mb_strtoupper($name), 'menu-item-parent-id' => $parent_item_id, 'menu-item-position' => $menu_order ]);
                        }
                        $menu_order++;
                    }
                } else {
                    $shop_url = '';
                    if (function_exists('wc_get_page_id')) { $shop_id = wc_get_page_id('shop'); if ($shop_id && $shop_id > 0) { $shop_url = get_permalink($shop_id); } }
                    if (!$shop_url) { $shop_url = $this->guess_term_link_any_language($name); }
                    if (!$shop_url) { $shop_url = home_url('/'); }

                    $existing = $this->find_custom_link_by_title($menu_id, $name, $parent_item_id);
                    if ($existing) {
                        wp_update_nav_menu_item($menu_id, $existing, [
                            'menu-item-title'      => mb_strtoupper($name),
                            'menu-item-type'       => 'custom',
                            'menu-item-url'        => $shop_url,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                    } else {
                        wp_update_nav_menu_item($menu_id, 0, [
                            'menu-item-title'      => $name,
                            'menu-item-type'       => 'custom',
                            'menu-item-url'        => $shop_url,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                    }
                    $menu_order++;
                }
            }
        }
    }

    protected function collect_allowed_slugs_recursive($structure, &$allowed_slugs) {
        foreach ($structure as $key => $value) {
            if (is_string($key)) {
                $norm = $this->normalize_title_alias($key);
                $allowed_slugs[] = sanitize_title($norm);
            }
            
            if (is_array($value)) {
                $this->collect_allowed_slugs_recursive($value, $allowed_slugs);
            } elseif (is_string($value)) {
                $norm = $this->normalize_title_alias($value);
                $allowed_slugs[] = sanitize_title($norm);
            }
        }
    }

    protected function collect_allowed_titles_recursive($structure, &$allowed_titles) {
        foreach ($structure as $key => $value) {
            if (is_string($key)) {
                $allowed_titles[] = $key;
            }
            
            if (is_array($value)) {
                $this->collect_allowed_titles_recursive($value, $allowed_titles);
            } elseif (is_string($value)) {
                $allowed_titles[] = $value;
            }
        }
    }

    /**
     * Возвращает true, если заголовок эквивалентен "All products" (без учёта регистра и точек/многоточий)
     */
    protected function is_all_products_title($title) {
        $t = mb_strtolower(trim((string) $title));
        // убираем точки в конце и лишние пробелы
        $t = preg_replace('/\.+$/u', '', $t);
        $t = trim($t);
        return $t === 'all products';
    }

    /**
     * Преобразует алиас "All products" в целевой "Other products"; иначе возвращает исходный
     */
    protected function normalize_title_alias($title) {
        if ($this->is_all_products_title($title)) {
            return 'Other products';
        }
        return $title;
    }

    /**
     * Рекурсивно собирает разрешённые term_id на основе шаблона и доступных терминов языка
     */
    protected function collect_allowed_term_ids_recursive($structure, $terms_by_slug, &$ids) {
        foreach ($structure as $key => $value) {
            if (is_string($key)) {
                $name = $this->normalize_title_alias($key);
                $term = $this->find_term_by_name_case_insensitive($name, $terms_by_slug);
                if ($term && isset($term->term_id)) {
                    $ids[(int)$term->term_id] = true;
                }
            }
            if (is_array($value)) {
                $this->collect_allowed_term_ids_recursive($value, $terms_by_slug, $ids);
            } elseif (is_string($value)) {
                $name = $this->normalize_title_alias($value);
                $term = $this->find_term_by_name_case_insensitive($name, $terms_by_slug);
                if ($term && isset($term->term_id)) {
                    $ids[(int)$term->term_id] = true;
                }
            }
        }
    }

    /**
     * Пытается найти термин product_cat по имени/slug без учёта регистра среди всех языков
     * и вернуть его permalink. Возвращает пустую строку, если не найдено.
     */
    protected function guess_term_link_any_language($name) {
        static $cache = [];
        $key = mb_strtolower(trim((string) $name));
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $terms = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
        ]);
        if (is_wp_error($terms) || empty($terms)) {
            return $cache[$key] = '';
        }

        $name_l = mb_strtolower(trim((string) $name));
        $slug_l = mb_strtolower(sanitize_title($name));
        foreach ($terms as $t) {
            $t_name_l = mb_strtolower(trim($t->name));
            $t_slug_l = mb_strtolower(trim($t->slug));
            if ($t_name_l === $name_l || $t_slug_l === $slug_l) {
                $link = get_term_link($t);
                if (!is_wp_error($link)) {
                    return $cache[$key] = (string) $link;
                }
            }
        }

        return $cache[$key] = '';
    }

    protected function find_custom_link_by_title($menu_id, $title, $parent_item_id = 0) {
        $menu_id = absint($menu_id);
        if (!$menu_id || empty($title)) {
            return 0;
        }

        $items = wp_get_nav_menu_items($menu_id, [
            'post_status'            => 'any',
            'update_post_term_cache' => false,
            'update_menu_item_cache' => false,
        ]);

        if (!$items) {
            return 0;
        }

        $needle = mb_strtolower(trim((string) $title));
        foreach ($items as $item) {
            if ($item->type !== 'custom') {
                continue;
            }
            $it = mb_strtolower(trim((string) $item->title));
            if ($it === $needle && (int) $item->menu_item_parent === (int) $parent_item_id) {
                return (int) $item->ID;
            }
        }

        return 0;
    }

    /**
     * Ищет термин по имени/slug без учёта регистра среди всех языков и возвращает объект термина.
     */
    protected function find_term_by_name_any_language($name) {
        static $cache = [];
        $key = mb_strtolower(trim((string)$name));
        if (isset($cache[$key])) { return $cache[$key]; }

        $terms = get_terms([ 'taxonomy' => 'product_cat', 'hide_empty' => false ]);
        if (is_wp_error($terms) || empty($terms)) { return $cache[$key] = null; }

        $name_l = mb_strtolower(trim((string)$name));
        $slug_l = mb_strtolower(sanitize_title($name));
        foreach ($terms as $t) {
            if (mb_strtolower(trim($t->name)) === $name_l || mb_strtolower($t->slug) === $slug_l) {
                return $cache[$key] = $t;
            }
        }
        return $cache[$key] = null;
    }

    protected function find_term_by_name_case_insensitive($name, $terms_by_slug) {
        // Сначала пробуем точное совпадение по slug
        $slug = sanitize_title($name);
        if (isset($terms_by_slug[$slug])) {
            return $terms_by_slug[$slug];
        }
        
        // Ищем по имени без учета регистра
        $name_lower = mb_strtolower(trim($name));
        
        // Перебираем все термы (значения массива, не ключи)
        foreach ($terms_by_slug as $term) {
            // Сравниваем имя терма с искомым именем без учета регистра
            if (mb_strtolower(trim($term->name)) === $name_lower) {
                return $term;
            }
            
            // Также проверяем slug без учета регистра
            if (mb_strtolower($term->slug) === $name_lower) {
                return $term;
            }
        }
        
        return null;
    }

    protected function process_category_level($menu_id, $structure, $terms_by_slug, $parent_item_id, &$menu_order) {
        foreach ($structure as $key => $value) {
            if (is_string($key) && is_array($value)) {
                // Нормализуем алиас названия группы/категории
                $key = $this->normalize_title_alias($key);
                // Ищем термин по имени (case-insensitive)
                $term = $this->find_term_by_name_case_insensitive($key, $terms_by_slug);
                
                if ($term) {
                    $item_id = $this->find_menu_item_id_by_term($menu_id, $term->term_id);
                    
                    if (!$item_id) {
                        $item_id = wp_update_nav_menu_item($menu_id, 0, [
                            'menu-item-title'      => $term->name,
                            'menu-item-type'       => 'taxonomy',
                            'menu-item-object'     => 'product_cat',
                            'menu-item-object-id'  => $term->term_id,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                        
                        if (!is_wp_error($item_id)) {
                            $this->ensure_menu_item_term_meta($item_id, $term->term_id);
                        }
                    } else {
                        wp_update_nav_menu_item($menu_id, $item_id, [
                            'menu-item-parent-id' => $parent_item_id,
                            'menu-item-position'  => $menu_order,
                        ]);
                    }
                    
                    $menu_order++;
                    
                    // Рекурсивно обрабатываем дочерние элементы
                    $this->process_category_level($menu_id, $value, $terms_by_slug, $item_id, $menu_order);
                } else {
                    // Термин не найден в языке — создаём кастомную ссылку-заглушку
                    // Пытаемся сослаться на категорию в любом доступном языке
                    $shop_url = $this->guess_term_link_any_language($key);
                    if (!$shop_url) {
                        if (function_exists('wc_get_page_id')) {
                            $shop_id = wc_get_page_id('shop');
                            if ($shop_id && $shop_id > 0) {
                                $shop_url = get_permalink($shop_id);
                            }
                        }
                    }
                    if (!$shop_url) {
                        $shop_url = home_url('/');
                    }

                    $existing_custom = $this->find_custom_link_by_title($menu_id, $key, $parent_item_id);
                    if ($existing_custom) {
                        wp_update_nav_menu_item($menu_id, $existing_custom, [
                            'menu-item-title'      => $key,
                            'menu-item-type'       => 'custom',
                            'menu-item-url'        => $shop_url,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                        $item_id = $existing_custom;
                    } else {
                        $item_id = wp_update_nav_menu_item($menu_id, 0, [
                            'menu-item-title'      => $key,
                            'menu-item-type'       => 'custom',
                            'menu-item-url'        => $shop_url,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                    }

                    $menu_order++;

                    // Рекурсивно строим вложенность под этой заглушкой
                    if (!is_wp_error($item_id)) {
                        $this->process_category_level($menu_id, $value, $terms_by_slug, $item_id, $menu_order);
                    }
                }
            } elseif (is_string($value)) {
                // Нормализуем алиас одиночного названия
                $value = $this->normalize_title_alias($value);
                // Ищем термин по имени (case-insensitive)
                $term = $this->find_term_by_name_case_insensitive($value, $terms_by_slug);
                
                if ($term) {
                    $item_id = $this->find_menu_item_id_by_term($menu_id, $term->term_id);
                    
                    if (!$item_id) {
                        $item_id = wp_update_nav_menu_item($menu_id, 0, [
                            'menu-item-title'      => $term->name,
                            'menu-item-type'       => 'taxonomy',
                            'menu-item-object'     => 'product_cat',
                            'menu-item-object-id'  => $term->term_id,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                        
                        if (!is_wp_error($item_id)) {
                            $this->ensure_menu_item_term_meta($item_id, $term->term_id);
                        }
                    } else {
                        wp_update_nav_menu_item($menu_id, $item_id, [
                            'menu-item-parent-id' => $parent_item_id,
                            'menu-item-position'  => $menu_order,
                        ]);
                    }
                    
                    $menu_order++;
                } else {
                    // Термин не найден в языке — создаём кастомную ссылку-заглушку
                    $shop_url = $this->guess_term_link_any_language($value);
                    if (!$shop_url) {
                        if (function_exists('wc_get_page_id')) {
                            $shop_id = wc_get_page_id('shop');
                            if ($shop_id && $shop_id > 0) {
                                $shop_url = get_permalink($shop_id);
                            }
                        }
                    }
                    if (!$shop_url) {
                        $shop_url = home_url('/');
                    }

                    $existing_custom = $this->find_custom_link_by_title($menu_id, $value, $parent_item_id);
                    if ($existing_custom) {
                        wp_update_nav_menu_item($menu_id, $existing_custom, [
                            'menu-item-title'      => $value,
                            'menu-item-type'       => 'custom',
                            'menu-item-url'        => $shop_url,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                    } else {
                        wp_update_nav_menu_item($menu_id, 0, [
                            'menu-item-title'      => mb_strtoupper($value),
                            'menu-item-type'       => 'custom',
                            'menu-item-url'        => $shop_url,
                            'menu-item-status'     => 'publish',
                            'menu-item-parent-id'  => $parent_item_id,
                            'menu-item-position'   => $menu_order,
                        ]);
                    }

                    $menu_order++;
                }
            }
        }
    }
}
