<?php
/**
 * Plugin Name: Unused Docs Checker
 * Description: Проверяет вложения, неиспользуемые на страницах сайта, и позволяет удалять их по одному.
 * Author: Denis Chirkov
 * Version: 4.0
 */

if (!defined('ABSPATH')) exit;

require_once plugin_dir_path(__FILE__) . 'includes/class-unused-docs-checker.php';

UDC_Plugin::init();

// add_action('init', function() {
//     register_post_status('udc-deleted', [
//         'label'                     => 'Удалён (UDC)',
//         'public'                    => false,
//         'internal'                  => true,
//         'exclude_from_search'       => true,
//         'show_in_admin_status_list' => true,
//         'label_count'               => _n_noop('Удалён (UDC) <span class="count">(%s)</span>', 'Удалён (UDC) <span class="count">(%s)</span>'),
//     ]);
// });
