<?php
/**
 * Plugin Name: Buro Brein Recordings
 * Description: Recordings add-on for the Buro Brein plugin.
 * Version: 1.0.0
 * Author: Buro Brein
 *
 * @package BreinRecordings
 */

if (!defined('ABSPATH')) {
    exit;
}

define('BREIN_RECORDINGS_PLUGIN_FILE', __FILE__);

require_once plugin_dir_path(__FILE__) . 'includes/frontend/class-brein-recordings-frontend-assets.php';

function brein_recordings_dependency_notice()
{
    echo '<div class="notice notice-warning"><p>' .
        esc_html__('Buro Brein Recordings requires the Buro Brein Analytics plugin to be active.', 'brein-plugin') .
        '</p></div>';
}

function run_brein_recordings_plugin()
{
    if (!class_exists('Brein_Visitor_Tracker')) {
        if (is_admin()) {
            add_action('admin_notices', 'brein_recordings_dependency_notice');
        }
        return;
    }

    require_once plugin_dir_path(__FILE__) . 'includes/admin/class-brein-recordings-page.php';

    new Brein_Recordings_Frontend_Assets();

    if (!is_admin()) {
        return;
    }

    global $brein_role_access_manager;
    $role_access_manager = isset($brein_role_access_manager) ? $brein_role_access_manager : null;

    new Brein_Recordings_Page($role_access_manager);
}

run_brein_recordings_plugin();
