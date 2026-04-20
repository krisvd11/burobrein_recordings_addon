<?php
/**
 * Recordings admin page.
 *
 * @package BreinPlugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class Brein_Recordings_Page
{
    private $role_access_manager;
    private $screen_hook;

    public function __construct($role_access_manager)
    {
        if (!is_admin()) {
            return;
        }

        $this->role_access_manager = $role_access_manager;

        add_action('admin_menu', array($this, 'register_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_brein_clear_recordings', array($this, 'ajax_clear_recordings'));
    }

    public function register_menu()
    {
        $this->screen_hook = add_menu_page(
            __('Recordings', 'brein-plugin'),
            __('Recordings', 'brein-plugin'),
            $this->get_required_capability(),
            'brein-recordings',
            array($this, 'render_page'),
            'dashicons-controls-repeat',
            26
        );
    }

    private function get_required_capability()
    {
        if ($this->role_access_manager && $this->role_access_manager->user_can_access_section('technical')) {
            return 'edit_pages';
        }

        return 'manage_options';
    }

    public function enqueue_assets($hook)
    {
        if (!$this->screen_hook || $hook !== $this->screen_hook) {
            return;
        }

        $plugin_file = BREIN_RECORDINGS_PLUGIN_FILE;
        $style_rel_path = 'assets/css/recordings.css';
        $style_path = dirname(__DIR__, 2) . '/' . $style_rel_path;
        $style_version = file_exists($style_path) ? filemtime($style_path) : null;
        $script_rel_path = 'assets/js/recordings.js';
        $script_path = dirname(__DIR__, 2) . '/' . $script_rel_path;
        $script_version = file_exists($script_path) ? filemtime($script_path) : null;

        wp_enqueue_style(
            'brein-recordings-admin',
            plugins_url($style_rel_path, $plugin_file),
            array(),
            $style_version
        );

        wp_enqueue_script(
            'brein-recordings-admin',
            plugins_url($script_rel_path, $plugin_file),
            array('jquery'),
            $script_version,
            true
        );
    }

    public function render_page()
    {
        if (!current_user_can($this->get_required_capability())) {
            wp_die(__('You do not have permission to access this page.', 'brein-plugin'));
        }

        global $wpdb;

        $events_table = $wpdb->prefix . Brein_Visitor_Tracker::EVENTS_TABLE;
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $events_table));
        $selected_session_id = isset($_GET['session_id']) ? sanitize_text_field(wp_unslash($_GET['session_id'])) : '';
        echo '<div class="wrap">';
        echo '<div class="brein-recordings-header">';
        echo '<div>';
        echo '<h1>' . esc_html__('Recordings', 'brein-plugin') . '</h1>';
        echo '<p>' . esc_html__('Automatic session flows based on page views and clicks collected from the frontend.', 'brein-plugin') . '</p>';
        echo '</div>';
        echo '<button type="button" class="button button-secondary" id="brein-recordings-clear" data-nonce="' . esc_attr(wp_create_nonce('brein_recordings_actions')) . '">' . esc_html__('Clear Recordings', 'brein-plugin') . '</button>';
        echo '</div>';

        if ($table_exists !== $events_table) {
            echo '<div class="brein-recordings-empty">' . esc_html__('The recordings table is not initialized yet.', 'brein-plugin') . '</div>';
            echo '</div>';
            return;
        }

        $summary = $wpdb->get_row(
            "SELECT
                COUNT(DISTINCT session_id) AS sessions,
                COUNT(*) AS events,
                SUM(CASE WHEN event_type = 'pageview' THEN 1 ELSE 0 END) AS pageviews,
                SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS clicks
             FROM {$events_table}",
            ARRAY_A
        );

        echo '<div class="brein-recordings-metrics">';
        $this->render_metric(__('Sessions', 'brein-plugin'), isset($summary['sessions']) ? (int) $summary['sessions'] : 0);
        $this->render_metric(__('Events', 'brein-plugin'), isset($summary['events']) ? (int) $summary['events'] : 0);
        $this->render_metric(__('Page Views', 'brein-plugin'), isset($summary['pageviews']) ? (int) $summary['pageviews'] : 0);
        $this->render_metric(__('Clicks', 'brein-plugin'), isset($summary['clicks']) ? (int) $summary['clicks'] : 0);
        echo '</div>';

        if ($selected_session_id !== '') {
            echo '<div class="brein-recordings-nav"><a class="button button-secondary" href="' . esc_url($this->get_recordings_page_url()) . '">' . esc_html__('Back To All Recordings', 'brein-plugin') . '</a></div>';
            $this->render_session_replay($events_table, $selected_session_id);
            echo '</div>';
            return;
        }

        $sessions = $wpdb->get_results(
            "SELECT
                session_id,
                visitor_id,
                MIN(created_at) AS started_at,
                MAX(created_at) AS ended_at,
                COUNT(*) AS event_count,
                SUM(CASE WHEN event_type = 'pageview' THEN 1 ELSE 0 END) AS pageviews,
                SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS clicks
             FROM {$events_table}
             GROUP BY session_id, visitor_id
             ORDER BY ended_at DESC
             LIMIT 25"
        );

        if (empty($sessions)) {
            echo '<div class="brein-recordings-empty">' . esc_html__('No recordings yet. Open the site frontend and navigate through a few pages to start collecting flows.', 'brein-plugin') . '</div>';
            echo '</div>';
            return;
        }

        echo '<div class="brein-recordings-list">';

        foreach ($sessions as $session) {
            $events = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT event_type, path, element_label, element_href
                     FROM {$events_table}
                     WHERE session_id = %s
                     ORDER BY created_at ASC, id ASC
                     LIMIT 12",
                    $session->session_id
                )
            );

            echo '<article class="brein-recordings-session">';
            echo '<a class="brein-recordings-session__summary-link" href="' . esc_url($this->get_recordings_page_url($session->session_id)) . '">';
            echo '<div class="brein-recordings-session__summary">';
            echo '<div>';
            echo '<span class="brein-recordings-session__meta-label">' . esc_html__('Flow', 'brein-plugin') . '</span>';
            echo '<div class="brein-recordings-session__flow">';
            foreach ($events as $event) {
                $chip_class = $event->event_type === 'click' ? 'brein-recordings-chip brein-recordings-chip--click' : 'brein-recordings-chip brein-recordings-chip--page';
                $label = $event->event_type === 'click' ? $this->format_click_label($event) : $this->format_path_label($event->path);
                echo '<span class="' . esc_attr($chip_class) . '">' . esc_html($label) . '</span>';
            }
            echo '</div>';
            echo '</div>';
            $this->render_meta_column(__('Started', 'brein-plugin'), $session->started_at);
            $this->render_meta_column(__('Ended', 'brein-plugin'), $session->ended_at);
            $this->render_meta_column(__('Visitor', 'brein-plugin'), $this->format_visitor_label($session->visitor_id));
            $this->render_meta_column(
                __('Stats', 'brein-plugin'),
                sprintf(
                    __('%1$d events, %2$d pages, %3$d clicks', 'brein-plugin'),
                    (int) $session->event_count,
                    (int) $session->pageviews,
                    (int) $session->clicks
                )
            );
            echo '</div>';
            echo '</a>';
            echo '</article>';
        }

        echo '</div>';
        echo '</div>';
    }

    private function render_session_replay($events_table, $session_id)
    {
        global $wpdb;

        $session = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    session_id,
                    visitor_id,
                    MIN(created_at) AS started_at,
                    MAX(created_at) AS ended_at,
                    COUNT(*) AS event_count,
                    SUM(CASE WHEN event_type = 'pageview' THEN 1 ELSE 0 END) AS pageviews,
                    SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS clicks
                 FROM {$events_table}
                 WHERE session_id = %s
                 GROUP BY session_id, visitor_id
                 LIMIT 1",
                $session_id
            )
        );

        if (!$session) {
            echo '<div class="brein-recordings-empty">' . esc_html__('Recording not found.', 'brein-plugin') . '</div>';
            return;
        }

        $events = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT event_type, path, page_title, element_label, element_href, referrer, payload, created_at
                 FROM {$events_table}
                 WHERE session_id = %s
                 ORDER BY created_at ASC, id ASC
                 LIMIT 100",
                $session_id
            )
        );
        $events = $this->expand_batched_events($events);

        $preview_url = '';
        foreach ($events as $event) {
            if ($event->event_type === 'pageview' && $event->path !== '') {
                $preview_url = $this->build_preview_url($event->path);
                break;
            }
        }
        if ($preview_url === '' && !empty($events)) {
            $preview_url = $this->build_preview_url($events[0]->path);
        }

        $start_timestamp_ms = !empty($events) ? $this->event_timestamp_ms($events[0], $this->parse_payload(isset($events[0]->payload) ? $events[0]->payload : '')) : 0;
        $end_timestamp_ms = !empty($events) ? $this->event_timestamp_ms($events[count($events) - 1], $this->parse_payload(isset($events[count($events) - 1]->payload) ? $events[count($events) - 1]->payload : '')) : 0;
        $duration_ms = max(0, $end_timestamp_ms - $start_timestamp_ms);

        echo '<article class="brein-recordings-session brein-recordings-session--player" data-recording-session>';
        echo '<div class="brein-recordings-player">';
        echo '<aside class="brein-recordings-player__sidebar">';
        echo '<div class="brein-recordings-player__sidebar-head">';
        echo '<h3 class="brein-recordings-player__sidebar-title">' . esc_html__('Session Steps', 'brein-plugin') . '</h3>';
        echo '</div>';
        echo '<div class="brein-recordings-player__sidebar-body">';
        echo '<div class="brein-recordings-timeline">';
        echo '<div class="brein-recordings-timeline__toolbar">';
        echo '<h3 class="brein-recordings-timeline__title">' . esc_html__('Timeline', 'brein-plugin') . '</h3>';
        echo '<span class="brein-recordings-timeline__time">' . esc_html__('Captured timing', 'brein-plugin') . '</span>';
        echo '</div>';
        echo '<div class="brein-recordings-timeline__list" data-recording-steps>';
        foreach ($events as $index => $event) {
            $type = (string) $event->event_type;
            $payload = $this->parse_payload(isset($event->payload) ? $event->payload : '');
            $preview_item_url = $this->build_preview_url($event->path);
            $label = $this->format_event_label($event, $payload);
            $path_label = $this->format_path_label($event->path);
            $meta = $this->format_event_meta($event, $payload, $path_label, $label);
            $timestamp_ms = $this->event_timestamp_ms($event, $payload);
            $offset_ms = max(0, $timestamp_ms - $start_timestamp_ms);

            echo '<article class="brein-recordings-timeline__item' . ($index === 0 ? ' is-active' : '') . '" data-recording-step-index="' . esc_attr((string) $index) . '">';
            echo '<button type="button" class="brein-recordings-timeline__btn" data-preview-url="' . esc_attr($preview_item_url) . '" data-event-type="' . esc_attr($type) . '" data-selector="' . esc_attr(isset($payload['selector']) ? $payload['selector'] : '') . '" data-scroll-y="' . esc_attr(isset($payload['scroll_y']) ? (string) intval($payload['scroll_y']) : '0') . '" data-x="' . esc_attr(isset($payload['x']) ? (string) intval($payload['x']) : '0') . '" data-y="' . esc_attr(isset($payload['y']) ? (string) intval($payload['y']) : '0') . '" data-viewport-width="' . esc_attr(isset($payload['viewport_width']) ? (string) intval($payload['viewport_width']) : '0') . '" data-viewport-height="' . esc_attr(isset($payload['viewport_height']) ? (string) intval($payload['viewport_height']) : '0') . '" data-timestamp-ms="' . esc_attr((string) $timestamp_ms) . '" data-offset-ms="' . esc_attr((string) $offset_ms) . '">';
            echo '<div class="brein-recordings-timeline__head">';
            echo '<div class="brein-recordings-inner_div">';
            echo '<span class="brein-recordings-timeline__type brein-recordings-timeline__type--' . esc_attr($type) . '" aria-label="' . esc_attr(ucfirst($type)) . '" title="' . esc_attr(ucfirst($type)) . '">' . $this->get_event_type_icon($type) . '</span>';
            echo '<p class="brein-recordings-timeline__label">' . esc_html($label) . '</p>';
            echo '</div>';
            echo '<span class="brein-recordings-timeline__time">' . esc_html($this->format_duration_ms($offset_ms)) . '</span>';
            echo '</div>';
            echo '</button>';
            echo '</article>';
        }
        echo '</div>';
        echo '</div>';
        echo '</div>';
        echo '</aside>';
        echo '<div class="brein-recordings-player__main">';
        echo '<div class="brein-recordings-player__topbar">';
        echo '<div class="brein-recordings-player__meta">';
        echo '<span><strong>' . esc_html__('Visitor', 'brein-plugin') . ':</strong> ' . esc_html($this->format_visitor_label($session->visitor_id)) . '</span>';
        echo '<span><strong>' . esc_html__('Started', 'brein-plugin') . ':</strong> ' . esc_html($session->started_at) . '</span>';
        echo '<span><strong>' . esc_html__('Duration', 'brein-plugin') . ':</strong> <span data-recording-duration-label>' . esc_html($this->format_duration_ms($duration_ms)) . '</span></span>';
        echo '<span><strong>' . esc_html__('Events', 'brein-plugin') . ':</strong> ' . esc_html(number_format_i18n((int) count($events))) . '</span>';
        echo '</div>';
        echo '<div class="brein-recordings-player__meta">';
        echo '<span><strong>' . esc_html__('Pages', 'brein-plugin') . ':</strong> ' . esc_html(number_format_i18n((int) $session->pageviews)) . '</span>';
        echo '<span><strong>' . esc_html__('Clicks', 'brein-plugin') . ':</strong> ' . esc_html(number_format_i18n((int) $session->clicks)) . '</span>';
        echo '</div>';
        echo '</div>';
        echo '<div class="brein-recordings-player__stage">';
        echo '<div class="brein-recordings-preview">';
        echo '<div class="brein-recordings-preview__bar">';
        echo '<span class="brein-recordings-preview__dot" aria-hidden="true"></span>';
        echo '<span class="brein-recordings-preview__url" data-recording-url>' . esc_html($preview_url !== '' ? $preview_url : __('No preview available', 'brein-plugin')) . '</span>';
        echo '</div>';
        if ($preview_url !== '') {
            echo '<div class="brein-recordings-preview__frame-wrap">';
            echo '<iframe class="brein-recordings-preview__frame" loading="lazy" src="' . esc_url($preview_url) . '" data-recording-frame></iframe>';
            echo '<span class="brein-recordings-preview__cursor" data-recording-cursor style="background-image:url(\'' . esc_url(plugins_url('assets/img/cursor.png', BREIN_RECORDINGS_PLUGIN_FILE)) . '\')" aria-hidden="true"></span>';
            echo '</div>';
        } else {
            echo '<div class="brein-recordings-preview__empty">' . esc_html__('No page view was stored for this session, so there is nothing to preview.', 'brein-plugin') . '</div>';
        }
        echo '</div>';
        echo '</div>';
        echo '<div class="brein-recordings-player__controls">';
        echo '<div class="brein-recordings-player__scrubber">';
        echo '<div class="brein-recordings-slider_div">';
        echo '<input type="range" min="0" max="' . esc_attr((string) max(0, count($events) - 1)) . '" value="0" class="slider-range" data-recording-progress>';
        echo '</div>';
        echo '<div class="brein-recordings-player__timebar">';
        echo '<span data-recording-current-label>00:00</span>';
        echo '<span data-recording-step-label>' . esc_html__('Step 1 of', 'brein-plugin') . ' ' . esc_html(number_format_i18n((int) max(1, count($events)))) . '</span>';
        echo '<span data-recording-total-label>' . esc_html($this->format_duration_ms($duration_ms)) . '</span>';
        echo '</div>';
        echo '</div>';
        echo '<div class="brein-recordings-player__transport">';
        echo '<div class="brein-recordings-player__buttons">';
        echo '<button type="button" class="brein-recordings-player__control" data-recording-prev aria-label="' . esc_attr__('Previous Step', 'brein-plugin') . '">&#9664;</button>';
        echo '<button type="button" class="brein-recordings-player__control brein-recordings-player__control--primary" data-recording-play><svg width="18px" height="18px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
<path fill-rule="evenodd" clip-rule="evenodd" d="M12 22C17.5228 22 22 17.5228 22 12C22 6.47715 17.5228 2 12 2C6.47715 2 2 6.47715 2 12C2 17.5228 6.47715 22 12 22ZM10.6935 15.8458L15.4137 13.059C16.1954 12.5974 16.1954 11.4026 15.4137 10.941L10.6935 8.15419C9.93371 7.70561 9 8.28947 9 9.21316V14.7868C9 15.7105 9.93371 16.2944 10.6935 15.8458Z" fill="#1C274C"/>
</svg></button>';
        echo '<button type="button" class="brein-recordings-player__control" data-recording-next aria-label="' . esc_attr__('Next Step', 'brein-plugin') . '">&#9654;</button>';
        echo '</div>';
        echo '<div class="brein-recordings-player__meta">';
        echo '<span>' . esc_html__('Autoplay follows captured timing.', 'brein-plugin') . '</span>';
        echo '</div>';
        echo '</div>';
        echo '</div>';
        echo '</div>';
        echo '</div>';
        echo '</article>';
    }

    private function get_recordings_page_url($session_id = '')
    {
        $args = array('page' => 'brein-recordings');
        if ($session_id !== '') {
            $args['session_id'] = $session_id;
        }

        return admin_url('admin.php?' . http_build_query($args, '', '&'));
    }

    private function render_metric($label, $value)
    {
        echo '<section class="brein-recordings-metric">';
        echo '<p class="brein-recordings-metric__label">' . esc_html($label) . '</p>';
        echo '<p class="brein-recordings-metric__value">' . esc_html(number_format_i18n((int) $value)) . '</p>';
        echo '</section>';
    }

    private function render_meta_column($label, $value)
    {
        echo '<div>';
        echo '<span class="brein-recordings-session__meta-label">' . esc_html($label) . '</span>';
        echo '<span class="brein-recordings-session__meta-value">' . esc_html((string) $value) . '</span>';
        echo '</div>';
    }

    private function format_path_label($path)
    {
        $path = (string) $path;

        return $path !== '' ? $path : '/';
    }

    private function format_page_title($title)
    {
        $title = trim((string) $title);

        return $title !== '' ? $title : __('Page view', 'brein-plugin');
    }

    private function format_click_label($event)
    {
        $label = trim((string) $event->element_label);
        if ($label !== '') {
            return $label;
        }

        $href = trim((string) $event->element_href);
        if ($href !== '') {
            return $href;
        }

        return __('Click', 'brein-plugin');
    }

    private function format_referrer_label($referrer)
    {
        $referrer = trim((string) $referrer);
        if ($referrer === '' || $referrer === 'direct') {
            return __('Direct', 'brein-plugin');
        }

        $host = wp_parse_url($referrer, PHP_URL_HOST);

        return $host ? preg_replace('/^www\./i', '', $host) : $referrer;
    }

    private function format_visitor_label($visitor_id)
    {
        $visitor_id = (string) $visitor_id;

        return $visitor_id !== '' ? substr($visitor_id, 0, 8) : __('Unknown', 'brein-plugin');
    }

    private function build_preview_url($path)
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $path)) {
            return add_query_arg('brein_recording_preview', '1', $path);
        }

        return add_query_arg('brein_recording_preview', '1', home_url($path));
    }

    private function format_click_target($href)
    {
        $href = trim((string) $href);
        if ($href === '') {
            return '';
        }

        return sprintf(__('Target: %s', 'brein-plugin'), $href);
    }

    private function parse_payload($payload)
    {
        $payload = is_string($payload) ? json_decode($payload, true) : array();

        return is_array($payload) ? $payload : array();
    }

    private function format_duration_ms($duration_ms)
    {
        $seconds = (int) floor(max(0, (int) $duration_ms) / 1000);
        $minutes = (int) floor($seconds / 60);
        $remaining_seconds = $seconds % 60;

        return sprintf('%02d:%02d', $minutes, $remaining_seconds);
    }

    private function get_event_type_icon($type)
    {
        $type = sanitize_key((string) $type);
        $stroke = 'currentColor';

        switch ($type) {
            case 'click':
                return '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M5 2.5v4M2.5 5h4M9.2 9.2 13.5 13.5M8 8l2.2 5.5 1.5-2 2-.8L8 8Z" fill="none" stroke="' . $stroke . '" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4"/></svg>';
            case 'scroll':
                return '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 2.5v11M5.5 5 8 2.5 10.5 5M5.5 11 8 13.5 10.5 11" fill="none" stroke="' . $stroke . '" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4"/></svg>';
            case 'mousemove':
                return '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3.5c-2.8 0-5 1.8-6 4.5 1 2.7 3.2 4.5 6 4.5s5-1.8 6-4.5c-1-2.7-3.2-4.5-6-4.5Zm0 0v9" fill="none" stroke="' . $stroke . '" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4"/></svg>';
            case 'pageview':
            default:
                return '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3 3.5h10v9H3zM3 6.5h10" fill="none" stroke="' . $stroke . '" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4"/></svg>';
        }
    }

    private function expand_batched_events($events)
    {
        $expanded = array();

        foreach ($events as $event) {
            $payload = $this->parse_payload(isset($event->payload) ? $event->payload : '');
            $samples = isset($payload['samples']) && is_array($payload['samples']) ? $payload['samples'] : array();

            if (in_array($event->event_type, array('scroll', 'mousemove'), true) && !empty($samples)) {
                foreach ($samples as $sample) {
                    $clone = clone $event;
                    $clone->payload = wp_json_encode($sample);
                    $expanded[] = $clone;
                }
                continue;
            }

            $expanded[] = $event;
        }

        usort($expanded, array($this, 'sort_expanded_events'));

        return array_values($expanded);
    }

    private function sort_expanded_events($left, $right)
    {
        $left_payload = $this->parse_payload(isset($left->payload) ? $left->payload : '');
        $right_payload = $this->parse_payload(isset($right->payload) ? $right->payload : '');
        $left_ts = $this->event_timestamp_ms($left, $left_payload);
        $right_ts = $this->event_timestamp_ms($right, $right_payload);

        if ($left_ts === $right_ts) {
            return 0;
        }

        return $left_ts < $right_ts ? -1 : 1;
    }

    private function format_event_label($event, $payload)
    {
        if ($event->event_type === 'click') {
            return $this->format_click_label($event);
        }

        if ($event->event_type === 'scroll') {
            return sprintf(__('Scroll to %spx', 'brein-plugin'), isset($payload['scroll_y']) ? intval($payload['scroll_y']) : 0);
        }

        if ($event->event_type === 'mousemove') {
            return sprintf(__('Move cursor to %1$s,%2$s', 'brein-plugin'), isset($payload['x']) ? intval($payload['x']) : 0, isset($payload['y']) ? intval($payload['y']) : 0);
        }

        return $this->format_page_title($event->page_title);
    }

    private function format_event_meta($event, $payload, $path_label, $label)
    {
        if ($event->event_type === 'click') {
            return sprintf(__('Clicked on %1$s at %2$s', 'brein-plugin'), $label, $path_label);
        }

        if ($event->event_type === 'scroll') {
            return sprintf(__('Scrolled on %1$s', 'brein-plugin'), $path_label);
        }

        if ($event->event_type === 'mousemove') {
            return sprintf(__('Moved cursor on %1$s', 'brein-plugin'), $path_label);
        }

        return sprintf(__('Visited %1$s', 'brein-plugin'), $path_label);
    }

    private function event_timestamp_ms($event, $payload)
    {
        if (isset($payload['timestamp_ms'])) {
            return max(0, intval($payload['timestamp_ms']));
        }

        return max(0, strtotime($event->created_at) * 1000);
    }

    public function ajax_clear_recordings()
    {
        if (!current_user_can($this->get_required_capability())) {
            wp_send_json_error(array('message' => __('Permission denied.', 'brein-plugin')));
        }

        check_ajax_referer('brein_recordings_actions', 'nonce');

        global $wpdb;
        $table = $wpdb->prefix . Brein_Visitor_Tracker::EVENTS_TABLE;
        $wpdb->query("TRUNCATE TABLE {$table}");

        wp_send_json_success();
    }
}
