<?php
/**
 * ----------------------------------------------------------------
 * Airtable Multi-Form Sync
 * ----------------------------------------------------------------
 * Dependencies: WPForms plugin.
 * ----------------------------------------------------------------
 */


// ----------------------------------------------------------------
// Admin menu: Tools > Airtable Sync
// ----------------------------------------------------------------

add_action('admin_menu', function() {
    add_submenu_page(
        'tools.php',
        'Airtable Sync',
        'Airtable Sync',
        'manage_options',
        'ebo-airtable-settings',
        'ebo_airtable_settings_page'
    );
});

add_action('admin_init', function() {
    register_setting('ebo_airtable_group', 'ebo_airtable_token');
    register_setting('ebo_airtable_group', 'ebo_airtable_fail_email');
    register_setting('ebo_airtable_group', 'ebo_airtable_fail_bcc');
    register_setting('ebo_airtable_group', 'ebo_airtable_mappings');

    // Action: Delete Mapping
    if (isset($_POST['ebo_delete_mapping']) && check_admin_referer('ebo_delete_action', 'ebo_delete_nonce')) {
        $form_to_delete = intval($_POST['ebo_delete_mapping']);
        $all_mappings   = get_option('ebo_airtable_mappings', []);
        if (isset($all_mappings[$form_to_delete])) {
            unset($all_mappings[$form_to_delete]);
            update_option('ebo_airtable_mappings', $all_mappings);
        }
        wp_redirect(admin_url('tools.php?page=ebo-airtable-settings&deleted=1'));
        exit;
    }

    // Action: Save Global Config (Token, Email, BCC)
    if (isset($_POST['ebo_save_global_settings']) && check_admin_referer('ebo_global_action', 'ebo_global_nonce')) {
        update_option('ebo_airtable_token', sanitize_text_field($_POST['ebo_airtable_token']));
        update_option('ebo_airtable_fail_email', sanitize_email($_POST['ebo_airtable_fail_email']));
        update_option('ebo_airtable_fail_bcc', sanitize_text_field($_POST['ebo_airtable_fail_bcc']));
        wp_redirect(admin_url('tools.php?page=ebo-airtable-settings&settings_saved=1'));
        exit;
    }

    // Action: Save Specific Form Mapping
    if (isset($_POST['ebo_save_mapping']) && check_admin_referer('ebo_save_mapping_action', 'ebo_save_mapping_nonce')) {
        $form_id    = intval($_POST['ebo_form_id']);
        $base_id    = sanitize_text_field($_POST['ebo_base_id']);
        $table_id   = sanitize_text_field($_POST['ebo_table_id']);
        $table_name = sanitize_text_field($_POST['ebo_table_name']);
        $fields     = isset($_POST['ebo_fields']) && is_array($_POST['ebo_fields']) ? array_map('sanitize_text_field', $_POST['ebo_fields']) : [];

        if ($form_id && $base_id && $table_id) {
            $all_mappings           = get_option('ebo_airtable_mappings', []);
            $all_mappings[$form_id] = [
                'base_id'    => $base_id,
                'table_id'   => $table_id,
                'table_name' => $table_name,
                'fields'     => $fields,
            ];
            update_option('ebo_airtable_mappings', $all_mappings);
        }
        wp_redirect(admin_url('tools.php?page=ebo-airtable-settings&saved=1'));
        exit;
    }
});


// ----------------------------------------------------------------
// Airtable API helpers
// ----------------------------------------------------------------

function ebo_get_airtable_bases() {
    $token = get_option('ebo_airtable_token');
    if (!$token) return [];
    $response = wp_remote_get('https://api.airtable.com/v0/meta/bases', [
        'headers' => ['Authorization' => 'Bearer ' . $token],
    ]);
    $body = json_decode(wp_remote_retrieve_body($response), true);
    return $body['bases'] ?? [];
}

function ebo_get_airtable_tables($base_id) {
    $token = get_option('ebo_airtable_token');
    if (!$token || !$base_id) return [];
    $response = wp_remote_get("https://api.airtable.com/v0/meta/bases/{$base_id}/tables", [
        'headers' => ['Authorization' => 'Bearer ' . $token],
    ]);
    $body = json_decode(wp_remote_retrieve_body($response), true);
    return $body['tables'] ?? [];
}

function ebo_get_all_wpforms() {
    return get_posts(['post_type' => 'wpforms', 'posts_per_page' => -1]);
}

function ebo_get_table_name_by_id($base_id, $table_id) {
    $tables = ebo_get_airtable_tables($base_id);
    foreach ($tables as $table) {
        if ($table['id'] === $table_id) return $table['name'];
    }
    return $table_id;
}


// ----------------------------------------------------------------
// Push mapped form data to Airtable on WPForms submission
// ----------------------------------------------------------------

function ebo_push_mapped_form_data($form_id, $entry_fields) {
    $api_token    = get_option('ebo_airtable_token');
    $all_mappings = get_option('ebo_airtable_mappings', []);

    $conf = $all_mappings[$form_id] ?? false;
    if (!$conf || empty($conf['base_id']) || empty($conf['table_id']) || !$api_token) return;

    $airtable_data = [];
    foreach ($conf['fields'] ?? [] as $airtable_column => $wpforms_field_id) {
        if (!empty($wpforms_field_id) && isset($entry_fields[$wpforms_field_id]['value'])) {
            $airtable_data[$airtable_column] = $entry_fields[$wpforms_field_id]['value'];
        }
    }

    if (empty($airtable_data)) return;

    $url      = "https://api.airtable.com/v0/{$conf['base_id']}/{$conf['table_id']}";
    $response = wp_remote_post($url, [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_token,
            'Content-Type'  => 'application/json',
        ],
        'body'    => wp_json_encode(['fields' => $airtable_data]),
        'timeout' => 30,
    ]);

    $is_error    = false;
    $error_cause = '';

    if (is_wp_error($response)) {
        $is_error    = true;
        $error_cause = $response->get_error_message();
    } else {
        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            $is_error    = true;
            $body        = json_decode(wp_remote_retrieve_body($response), true);
            $error_cause = $body['error']['message'] ?? 'API Error Code: ' . $code;
        }
    }

    if ($is_error) {
        $to             = get_option('ebo_airtable_fail_email', get_option('admin_email'));
        $subject        = 'FAILED: Airtable Sync - ' . get_the_title($form_id);
        $from_name      = 'Airtable Sync';
        $from_email     = get_option('ebo_airtable_fail_email', get_option('admin_email'));
        $bcc_recipients = get_option('ebo_airtable_fail_bcc');

        $headers = [
            "From: {$from_name} <{$from_email}>",
            'Content-Type: text/html; charset=UTF-8',
        ];
        if (!empty($bcc_recipients)) {
            $headers[] = "Bcc: {$bcc_recipients}";
        }

        $table_display_name = !empty($conf['table_name']) ? $conf['table_name'] : $conf['table_id'];
        $page_url           = wp_get_referer() ?: home_url($_SERVER['REQUEST_URI']);

        $message  = '<h2>Airtable Submission Failed</h2>';
        $message .= "<p><strong>Reason for Failure:</strong> <span style='color:red;'>{$error_cause}</span></p><hr>";
        $message .= '<strong>Form Name:</strong> ' . get_the_title($form_id) . '<br>';
        $message .= '<strong>Airtable Table:</strong> ' . esc_html($table_display_name) . '<br>';
        $message .= '<strong>Submitted from URL:</strong> ' . esc_url($page_url) . '<br>';
        $message .= '<br><strong>SUBMITTED DATA:</strong><br>';
        foreach ($airtable_data as $field_name => $value) {
            $message .= '<strong>' . esc_html($field_name) . ':</strong> ' . esc_html($value) . '<br>';
        }

        wp_mail($to, $subject, $message, $headers);
    }
}

// Hook: fires on every WPForms submission — pushes to Airtable if the form has a mapping.
add_action('wpforms_process_complete', function($fields, $entry, $form_data, $entry_id) {
    ebo_push_mapped_form_data($form_data['id'], $fields);
}, 10, 4);


// ----------------------------------------------------------------
// Admin settings page UI
// ----------------------------------------------------------------

function ebo_airtable_settings_page() {
    $token        = get_option('ebo_airtable_token');
    $fail_email   = get_option('ebo_airtable_fail_email', get_option('admin_email'));
    $fail_bcc     = get_option('ebo_airtable_fail_bcc');
    $all_mappings = get_option('ebo_airtable_mappings', []);

    $form_id  = isset($_GET['edit_form']) ? intval($_GET['edit_form']) : 0;
    $base_id  = isset($_GET['base_id'])   ? sanitize_text_field($_GET['base_id'])  : '';
    $table_id = isset($_GET['table_id'])  ? sanitize_text_field($_GET['table_id']) : '';

    if ($form_id && isset($all_mappings[$form_id])) {
        $saved = $all_mappings[$form_id];
        if (!$base_id)  $base_id  = $saved['base_id']  ?? '';
        if (!$table_id) $table_id = $saved['table_id'] ?? '';
    }

    $page_url = admin_url('tools.php?page=ebo-airtable-settings');
    ?>
    <div class="wrap">
        <h1>Airtable Multi-Form Sync Manager</h1>

        <?php if (isset($_GET['saved']))          echo '<div class="notice notice-success is-dismissible"><p>Mapping saved.</p></div>'; ?>
        <?php if (isset($_GET['settings_saved'])) echo '<div class="notice notice-success is-dismissible"><p>Global settings updated.</p></div>'; ?>
        <?php if (isset($_GET['deleted']))        echo '<div class="notice notice-warning is-dismissible"><p>Mapping deleted.</p></div>'; ?>

        <div class="card" style="max-width:100%;margin-top:20px;">
            <h2>1. Global Notification &amp; Token</h2>
            <form method="post" action="">
                <?php wp_nonce_field('ebo_global_action', 'ebo_global_nonce'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">Airtable Token</th>
                        <td><input type="password" name="ebo_airtable_token" value="<?php echo esc_attr($token); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th scope="row">Fail Notification Email</th>
                        <td><input type="email" name="ebo_airtable_fail_email" value="<?php echo esc_attr($fail_email); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th scope="row">Fail BCC Recipients</th>
                        <td><input type="text" name="ebo_airtable_fail_bcc" value="<?php echo esc_attr($fail_bcc); ?>" class="regular-text" placeholder="dev@example.com, logs@example.com"></td>
                    </tr>
                </table>
                <input type="hidden" name="ebo_save_global_settings" value="1">
                <?php submit_button('Save Configuration', 'secondary'); ?>
            </form>
        </div>

        <h2>Active Connections</h2>
        <table class="wp-list-table widefat fixed striped" style="margin-bottom:30px;">
            <thead>
                <tr>
                    <th>WPForm Name</th>
                    <th>Airtable Table Name</th>
                    <th>Mapped Fields</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($all_mappings)) : ?>
                    <tr><td colspan="4">No mappings found. Create one below.</td></tr>
                <?php else : foreach ($all_mappings as $m_id => $m_data) : ?>
                    <tr>
                        <td><strong><?php echo esc_html(get_the_title($m_id)); ?></strong></td>
                        <td><?php echo esc_html($m_data['table_name'] ?? $m_data['table_id']); ?></td>
                        <td><?php echo count($m_data['fields'] ?? []); ?> fields</td>
                        <td>
                            <a href="<?php echo esc_url(add_query_arg(['edit_form' => $m_id], $page_url)); ?>" class="button button-small">Edit</a>
                            <form method="post" action="" style="display:inline;" onsubmit="return confirm('Delete mapping?');">
                                <?php wp_nonce_field('ebo_delete_action', 'ebo_delete_nonce'); ?>
                                <input type="hidden" name="ebo_delete_mapping" value="<?php echo $m_id; ?>">
                                <button type="submit" class="button button-small" style="color:red;">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>

        <div class="card" style="max-width:100%;padding:20px;background:#fff;border:1px solid #ccd0d4;">
            <h2><?php echo $form_id ? 'Edit Mapping' : 'Create New Mapping'; ?></h2>

            <form method="get" action="admin.php">
                <input type="hidden" name="page" value="ebo-airtable-settings">
                <table class="form-table">
                    <tr>
                        <th scope="row">Select WPForm</th>
                        <td>
                            <select name="edit_form" onchange="this.form.submit()">
                                <option value="">-- Choose a Form --</option>
                                <?php foreach (ebo_get_all_wpforms() as $form) : ?>
                                    <option value="<?php echo $form->ID; ?>" <?php selected($form_id, $form->ID); ?>><?php echo esc_html($form->post_title); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                </table>
            </form>

            <?php if ($form_id && $token) : $bases = ebo_get_airtable_bases(); ?>
                <form method="get" action="admin.php">
                    <input type="hidden" name="page" value="ebo-airtable-settings">
                    <input type="hidden" name="edit_form" value="<?php echo $form_id; ?>">
                    <table class="form-table">
                        <tr>
                            <th scope="row">Select Base</th>
                            <td>
                                <select name="base_id" onchange="this.form.submit()">
                                    <option value="">-- Select Base --</option>
                                    <?php foreach ($bases as $base) : ?>
                                        <option value="<?php echo esc_attr($base['id']); ?>" <?php selected($base_id, $base['id']); ?>><?php echo esc_html($base['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    </table>
                </form>
            <?php endif; ?>

            <?php if ($base_id) : $tables = ebo_get_airtable_tables($base_id); ?>
                <form method="get" action="admin.php">
                    <input type="hidden" name="page" value="ebo-airtable-settings">
                    <input type="hidden" name="edit_form" value="<?php echo $form_id; ?>">
                    <input type="hidden" name="base_id" value="<?php echo esc_attr($base_id); ?>">
                    <table class="form-table">
                        <tr>
                            <th scope="row">Select Table</th>
                            <td>
                                <select id="ebo_table_select" name="table_id" onchange="this.form.submit()">
                                    <option value="">-- Select Table --</option>
                                    <?php foreach ($tables as $table) : ?>
                                        <option value="<?php echo esc_attr($table['id']); ?>"
                                                data-name="<?php echo esc_attr($table['name']); ?>"
                                                <?php selected($table_id, $table['id']); ?>>
                                            <?php echo esc_html($table['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    </table>
                </form>
            <?php endif; ?>

            <?php if ($table_id) :
                $columns = [];
                foreach ($tables as $t) {
                    if ($t['id'] === $table_id) { $columns = $t['fields']; break; }
                }
                $form_data = wpforms()->form->get($form_id);
                $wp_fields = !empty($form_data->post_content) ? json_decode($form_data->post_content, true)['fields'] : [];
                $field_map = $all_mappings[$form_id]['fields'] ?? [];
            ?>
                <form method="post" action="">
                    <?php wp_nonce_field('ebo_save_mapping_action', 'ebo_save_mapping_nonce'); ?>
                    <input type="hidden" name="ebo_save_mapping" value="1">
                    <input type="hidden" name="ebo_form_id"  value="<?php echo $form_id; ?>">
                    <input type="hidden" name="ebo_base_id"  value="<?php echo esc_attr($base_id); ?>">
                    <input type="hidden" name="ebo_table_id" value="<?php echo esc_attr($table_id); ?>">
                    <input type="hidden" id="ebo_table_name_hidden" name="ebo_table_name" value="">

                    <h3>Map Columns</h3>
                    <table class="widefat fixed striped">
                        <thead><tr><th>Airtable Column</th><th>WPForm Field</th></tr></thead>
                        <tbody>
                            <?php foreach ($columns as $col) :
                                $col_name    = $col['name'];
                                $selected_wp = $field_map[$col_name] ?? '';
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html($col_name); ?></strong></td>
                                <td>
                                    <select name="ebo_fields[<?php echo esc_attr($col_name); ?>]">
                                        <option value="">-- Don't Map --</option>
                                        <?php foreach ($wp_fields as $fid => $fval) : ?>
                                            <option value="<?php echo $fid; ?>" <?php selected($selected_wp, $fid); ?>><?php echo esc_html($fval['label']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php submit_button('Save Mapping', 'primary'); ?>
                </form>

                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var sel = document.getElementById('ebo_table_select');
                    var hid = document.getElementById('ebo_table_name_hidden');
                    if (sel && hid) { hid.value = sel.options[sel.selectedIndex].getAttribute('data-name'); }
                });
                </script>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
