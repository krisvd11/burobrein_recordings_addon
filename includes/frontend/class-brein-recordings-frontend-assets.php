<?php
/**
 * Frontend recordings capture loader.
 *
 * @package BreinRecordings
 */

if (!defined('ABSPATH')) {
    exit;
}

class Brein_Recordings_Frontend_Assets
{
    public function __construct()
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
    }

    public function enqueue_assets()
    {
        $script_rel_path = 'assets/js/recordings-capture.js';
        $script_path = plugin_dir_path(BREIN_RECORDINGS_PLUGIN_FILE) . $script_rel_path;
        $script_version = file_exists($script_path) ? filemtime($script_path) : null;

        wp_enqueue_script(
            'brein-recordings-capture',
            plugins_url($script_rel_path, BREIN_RECORDINGS_PLUGIN_FILE),
            array(),
            $script_version,
            true
        );

        wp_add_inline_script(
            'brein-recordings-capture',
            'window.breinRecordingsConfig=' . wp_json_encode($this->get_recording_config()) . ';',
            'before'
        );
    }

    private function get_recording_config()
    {
        return array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('brein_track_recording_event'),
            'enabled' => !isset($_GET['brein_recording_preview']) || wp_unslash($_GET['brein_recording_preview']) !== '1',
        );
    }
}
