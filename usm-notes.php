<?php
/*
Plugin Name: USM Notes
Plugin URI: http://localhost/wp_lab2
Description: Учебный плагин для создания заметок с приоритетом и датой напоминания.
Version: 1.0
Author: Nikita Pyslar
Author URI: http://localhost/wp_lab2
License: GPL2
*/

if (!defined('ABSPATH')) {
    exit;
}

function usm_notes_register_post_type() {
    $labels = array(
        'name' => 'Заметки',
        'singular_name' => 'Заметка',
        'add_new' => 'Добавить заметку',
        'add_new_item' => 'Добавить новую заметку',
        'edit_item' => 'Редактировать заметку',
        'new_item' => 'Новая заметка',
        'view_item' => 'Просмотреть заметку',
        'search_items' => 'Поиск заметок',
        'not_found' => 'Заметки не найдены',
        'not_found_in_trash' => 'В корзине заметок нет',
        'menu_name' => 'Заметки',
    );

    $args = array(
        'labels' => $labels,
        'public' => true,
        'has_archive' => true,
        'menu_icon' => 'dashicons-edit-page',
        'supports' => array('title', 'editor', 'author', 'thumbnail'),
        'show_in_rest' => true,
    );

    register_post_type('usm_note', $args);
}
add_action('init', 'usm_notes_register_post_type');

function usm_notes_register_taxonomy() {
    $labels = array(
        'name' => 'Приоритеты',
        'singular_name' => 'Приоритет',
        'search_items' => 'Поиск приоритетов',
        'all_items' => 'Все приоритеты',
        'edit_item' => 'Редактировать приоритет',
        'update_item' => 'Обновить приоритет',
        'add_new_item' => 'Добавить новый приоритет',
        'new_item_name' => 'Название нового приоритета',
        'menu_name' => 'Приоритет',
    );

    $args = array(
        'hierarchical' => true,
        'labels' => $labels,
        'public' => true,
        'show_in_rest' => true,
    );

    register_taxonomy('usm_priority', 'usm_note', $args);
}
add_action('init', 'usm_notes_register_taxonomy');

function usm_notes_add_meta_box() {
    add_meta_box(
        'usm_notes_due_date',
        'Due Date',
        'usm_notes_due_date_callback',
        'usm_note',
        'side',
        'default'
    );
}
add_action('add_meta_boxes', 'usm_notes_add_meta_box');

function usm_notes_due_date_callback($post) {
    wp_nonce_field('usm_notes_save_due_date', 'usm_notes_due_date_nonce');

    $value = get_post_meta($post->ID, '_usm_due_date', true);

    echo '<label for="usm_due_date_field">Выберите дату:</label>';
    echo '<input type="date" id="usm_due_date_field" name="usm_due_date_field" value="' . esc_attr($value) . '" required style="width:100%;">';
}

function usm_notes_save_due_date($post_id) {
    if (!isset($_POST['usm_notes_due_date_nonce'])) {
        return;
    }

    if (!wp_verify_nonce($_POST['usm_notes_due_date_nonce'], 'usm_notes_save_due_date')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (isset($_POST['post_type']) && $_POST['post_type'] === 'usm_note') {
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
    }

    if (!isset($_POST['usm_due_date_field']) || empty($_POST['usm_due_date_field'])) {
        return;
    }

    $due_date = sanitize_text_field($_POST['usm_due_date_field']);
    $today = date('Y-m-d');

    if ($due_date < $today) {
        add_filter('redirect_post_location', function($location) {
            return add_query_arg('usm_due_date_error', '1', $location);
        });
        return;
    }

    update_post_meta($post_id, '_usm_due_date', $due_date);
}
add_action('save_post', 'usm_notes_save_due_date');

function usm_notes_due_date_admin_notice() {
    if (isset($_GET['usm_due_date_error'])) {
        echo '<div class="notice notice-error is-dismissible"><p>Ошибка: дата напоминания не может быть в прошлом.</p></div>';
    }
}
add_action('admin_notices', 'usm_notes_due_date_admin_notice');

function usm_notes_add_due_date_column($columns) {
    $columns['usm_due_date'] = 'Due Date';
    return $columns;
}
add_filter('manage_usm_note_posts_columns', 'usm_notes_add_due_date_column');


function usm_notes_show_due_date_column($column, $post_id) {
    if ($column === 'usm_due_date') {
        $due_date = get_post_meta($post_id, '_usm_due_date', true);
        echo $due_date ? esc_html($due_date) : '—';
    }
}
add_action('manage_usm_note_posts_custom_column', 'usm_notes_show_due_date_column', 10, 2);

function usm_notes_shortcode($atts) {
    $atts = shortcode_atts(array(
        'priority' => '',
        'before_date' => '',
    ), $atts, 'usm_notes');

    $tax_query = array();
    $meta_query = array();

    if (!empty($atts['priority'])) {
        $tax_query[] = array(
            'taxonomy' => 'usm_priority',
            'field' => 'slug',
            'terms' => sanitize_text_field($atts['priority']),
        );
    }

    if (!empty($atts['before_date'])) {
        $meta_query[] = array(
            'key' => '_usm_due_date',
            'value' => sanitize_text_field($atts['before_date']),
            'compare' => '<=',
            'type' => 'DATE',
        );
    }

    $args = array(
        'post_type' => 'usm_note',
        'posts_per_page' => -1,
        'tax_query' => $tax_query,
        'meta_query' => $meta_query,
    );

    $query = new WP_Query($args);

    ob_start();

    echo '<div class="usm-notes-list">';

    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();

            $due_date = get_post_meta(get_the_ID(), '_usm_due_date', true);
            $terms = get_the_terms(get_the_ID(), 'usm_priority');
            $priority_name = 'Без приоритета';

            if ($terms && !is_wp_error($terms)) {
                $priority_name = $terms[0]->name;
            }

            echo '<div class="usm-note-item">';
            echo '<h3>' . get_the_title() . '</h3>';
            echo '<p>' . get_the_content() . '</p>';
            echo '<p><strong>Приоритет:</strong> ' . esc_html($priority_name) . '</p>';
            echo '<p><strong>Due Date:</strong> ' . esc_html($due_date) . '</p>';
            echo '</div>';
        }
        wp_reset_postdata();
    } else {
        echo '<p>Нет заметок с заданными параметрами</p>';
    }

    echo '</div>';

    return ob_get_clean();
}
add_shortcode('usm_notes', 'usm_notes_shortcode');

function usm_notes_enqueue_styles() {
    wp_register_style('usm-notes-inline-style', false);
    wp_enqueue_style('usm-notes-inline-style');

    $custom_css = "
        .usm-notes-list {
            display: flex;
            flex-direction: column;
            gap: 20px;
            margin: 20px 0;
        }
        .usm-note-item {
            background: #f9f9f9;
            border: 1px solid #ddd;
            padding: 15px;
            border-radius: 8px;
        }
        .usm-note-item h3 {
            margin-top: 0;
            color: #1e3a5f;
        }
    ";

    wp_add_inline_style('usm-notes-inline-style', $custom_css);
}
add_action('wp_enqueue_scripts', 'usm_notes_enqueue_styles');

