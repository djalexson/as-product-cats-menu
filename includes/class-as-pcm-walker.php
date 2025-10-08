<?php
if (!defined('ABSPATH')) {
    exit;
}

class AS_PCM_Walker extends Walker_Nav_Menu {
    public $show_count = false;
    public $current_cat = 0;
    public $current_parent = 0;
    public $current_ancestors = [];

    protected $taxonomy_branch = [];

    public function start_lvl( &$output, $depth = 0, $args = [] ) {
        if (!empty($this->taxonomy_branch[$depth])) {
            $output .= "\n<ul class=\"children\">\n";
            return;
        }

        parent::start_lvl($output, $depth, $args);
    }

    public function end_lvl( &$output, $depth = 0, $args = [] ) {
        if (!empty($this->taxonomy_branch[$depth])) {
            $output .= "</ul>\n";
            return;
        }

        parent::end_lvl($output, $depth, $args);
    }

    public function start_el( &$output, $item, $depth = 0, $args = [], $id = 0 ) {
        $is_cat_item = ($item->type === 'taxonomy' && $item->object === 'product_cat');

        if (!$is_cat_item) {
            $this->taxonomy_branch[$depth] = false;
            parent::start_el($output, $item, $depth, $args, $id);
            return;
        }

        $this->taxonomy_branch[$depth] = true;

        $term = get_term((int) $item->object_id, 'product_cat');
        if (!$term || is_wp_error($term)) {
            return;
        }

        $ancestors = array_map('intval', (array) $this->current_ancestors);
        $has_children = !empty($args->has_children) || in_array('menu-item-has-children', (array) $item->classes, true);

        $classes = ['cat-item', 'cat-item-' . (int) $term->term_id];

        if ($has_children) {
            $classes[] = 'cat-parent';
        }

        if ($this->current_cat && (int) $this->current_cat === (int) $term->term_id) {
            $classes[] = 'current-cat';
            $classes[] = 'current';
        } else {
            if ($this->current_parent && (int) $this->current_parent === (int) $term->term_id) {
                $classes[] = 'current-cat-parent';
            }
            if ($ancestors && in_array((int) $term->term_id, $ancestors, true)) {
                $classes[] = 'current-cat-ancestor';
            }
        }

        $classes = array_unique(array_filter($classes));
        $term_link = get_term_link($term);
        if (is_wp_error($term_link)) {
            $term_link = '';
        }

        $display_title = $term->name;
        if (!empty($item->title)) {
            $display_title = $item->title;
        }

        $display_title = apply_filters('as_pcm_menu_item_title', $display_title, $item, $term, $args, $depth);

        $output .= '<li class="' . esc_attr(implode(' ', $classes)) . '">';
        $output .= '<a href="' . esc_url($term_link) . '">' . esc_html($display_title) . '</a>';

        if ($this->show_count) {
            $output .= ' <span class="count">(' . intval($term->count) . ')</span>';
        }
    }

    public function end_el( &$output, $item, $depth = 0, $args = [] ) {
        if ($item->type === 'taxonomy' && $item->object === 'product_cat') {
            $output .= "</li>\n";
        } else {
            parent::end_el($output, $item, $depth, $args);
        }

        if (isset($this->taxonomy_branch[$depth])) {
            unset($this->taxonomy_branch[$depth]);
        }
    }
}
