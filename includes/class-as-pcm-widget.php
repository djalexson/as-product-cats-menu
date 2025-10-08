<?php
if (!defined('ABSPATH')) {
    exit;
}

class AS_PCM_Widget extends WP_Widget {
    public function __construct() {
        parent::__construct(
            'as_pcm_widget',
            __('AS Menu (Polylang)', 'as-pcm'),
            ['description' => __('Render any navigation menu (Polylang-aware selection).', 'as-pcm')]
        );
    }

    public function form($instance) {
        $title     = isset($instance['title']) ? $instance['title'] : __('Categories','as-pcm');
        $menu_id   = isset($instance['menu_id']) ? (int)$instance['menu_id'] : 0;
        $max_depth = isset($instance['max_depth']) ? absint($instance['max_depth']) : 0;

        $menus = wp_get_nav_menus();
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php _e('Title','as-pcm'); ?></label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                   name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text"
                   value="<?php echo esc_attr($title); ?>" />
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('menu_id')); ?>"><?php _e('Menu to render','as-pcm'); ?></label>
            <select class="widefat" id="<?php echo esc_attr($this->get_field_id('menu_id')); ?>"
                    name="<?php echo esc_attr($this->get_field_name('menu_id')); ?>">
                <option value="0"><?php _e('— Use mapped menu (Settings) —','as-pcm'); ?></option>
                <?php foreach ($menus as $m): ?>
                    <option value="<?php echo esc_attr($m->term_id); ?>" <?php selected($menu_id, $m->term_id); ?>>
                        <?php echo esc_html($m->name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('max_depth')); ?>"><?php _e('Maximum depth (0 = full menu)','as-pcm'); ?></label>
            <input class="small-text" id="<?php echo esc_attr($this->get_field_id('max_depth')); ?>"
                   name="<?php echo esc_attr($this->get_field_name('max_depth')); ?>" type="number" min="0"
                   value="<?php echo esc_attr($max_depth); ?>" />
        </p>
        <?php
    }

    public function update($new_instance, $old_instance) {
        $instance = [];
        $instance['title']      = sanitize_text_field($new_instance['title'] ?? '');
        $instance['menu_id']    = absint($new_instance['menu_id'] ?? 0);
        $instance['max_depth']  = absint($new_instance['max_depth'] ?? 0);
        return $instance;
    }

    public function widget($args, $instance) {
        /** @var AS_Product_Cats_By_Menu $core */
        $core = isset($GLOBALS['as_pcm_core']) ? $GLOBALS['as_pcm_core'] : null;

        $title     = isset($instance['title']) ? $instance['title'] : __('Categories', 'as-pcm');
        $override  = !empty($instance['menu_id']) ? (int) $instance['menu_id'] : 0;
        $max_depth = isset($instance['max_depth']) ? absint($instance['max_depth']) : 0;

        $menu_id = $override;
        if (!$menu_id && $core instanceof AS_Product_Cats_By_Menu) {
            $menu_id = $core->get_menu_id_for_lang($core->current_lang_slug());
        }
        if (!$menu_id) {
            return;
        }

        $current_cat = 0;
        $current_parent = 0;
        $current_ancestors = [];

        if (function_exists('is_tax') && is_tax('product_cat')) {
            $current_cat = (int) get_queried_object_id();
        } elseif (function_exists('is_singular') && is_singular('product')) {
            $product_id = get_the_ID();
            if ($product_id) {
                if (function_exists('wc_get_product_term_ids')) {
                    $terms = wc_get_product_term_ids($product_id, 'product_cat');
                } else {
                    $terms = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
                }
                if (!empty($terms)) {
                    $current_cat = (int) array_shift($terms);
                }
            }
        }

        if ($current_cat) {
            $current_ancestors = array_map('intval', get_ancestors($current_cat, 'product_cat'));
            if (!empty($current_ancestors)) {
                $current_parent = (int) $current_ancestors[0];
            }
        }

        $walker = new AS_PCM_Walker();
        $walker->current_cat = $current_cat;
        $walker->current_parent = $current_parent;
        $walker->current_ancestors = $current_ancestors;

        $menu_html = wp_nav_menu([
            'menu'        => $menu_id,
            'echo'        => false,
            'container'   => false,
            'fallback_cb' => '__return_empty_string',
            'depth'       => $max_depth > 0 ? $max_depth : 0,
            'items_wrap'  => '<ul class="product-categories">%3$s</ul>',
            'walker'      => $walker,
        ]);

        if (!$menu_html) {
            return;
        }

        $before_widget = $args['before_widget'] ?? '';
        if ($before_widget) {
            $before_widget = preg_replace_callback('/class="([^\"]+)"/', function ($matches) {
                $classes = preg_split('/\s+/', trim($matches[1]));
                $classes = array_filter($classes, function ($class) {
                    return $class !== 'widget_woocommerce_product_categories';
                });

                $classes[] = 'woocommerce';
                $classes[] = 'widget_product_categories';

                $classes = array_unique($classes);

                return 'class="' . esc_attr(trim(implode(' ', $classes))) . '"';
            }, $before_widget, 1);
        }

        echo $before_widget;

        if (!empty($title)) {
            echo ($args['before_title'] ?? '<h2 class="widgettitle">') . esc_html($title) . ($args['after_title'] ?? '</h2>');
        }

        echo $menu_html;

        echo $args['after_widget'] ?? '';
    }
}

class AS_PCM_Widget_WC_Override extends AS_PCM_Widget {
    public function __construct() {
        WP_Widget::__construct(
            'woocommerce_product_categories',
            __('Product Categories (Enhanced)', 'as-pcm'),
            ['description' => __('Enhanced version of WooCommerce Product Categories widget with menu support and Polylang compatibility.', 'as-pcm')]
        );
    }
}
