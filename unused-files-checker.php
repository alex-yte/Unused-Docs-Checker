<?php
/**
 * Plugin Name: Unused Docs Checker
 * Description: Проверяет вложения, неиспользуемые на страницах сайта, и позволяет удалять их по одному (ООП-версия).
 * Author: Denis Chirkov
 * Version: 3.0
 */

if (!defined('ABSPATH')) exit;

require_once plugin_dir_path(__FILE__) . 'includes/class-unused-docs-checker.php';

UDC_Plugin::init();
