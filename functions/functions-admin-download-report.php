<?php
/**
 * ----------------------------------------------------------------
 * Register "Download Activity Log" under Reports menu
 * (ported from LOTE4Kids functions-admin-download-report.php — the
 *  web_activity / mobile_activity / user_login_logs schemas match)
 * ----------------------------------------------------------------
 */

add_action( 'admin_menu', function () {
    add_submenu_page(
        'reports',
        'Download Activity Log', 'Download Activity Log',
        'manage_options', 'wda-download-report',
        'wda_render_page'
    );
} );

add_action( 'admin_init', function () {
    if ( ! isset( $_POST['wda_export_nonce'] ) ) return;
    if ( ! current_user_can( 'manage_options' ) ) return;
    if ( ! wp_verify_nonce( $_POST['wda_export_nonce'], 'wda_export_action' ) ) return;

    global $wpdb;
    $type = isset( $_POST['wda_submit_web'] ) ? 'web' : ( isset( $_POST['wda_submit_mobile'] ) ? 'mobile' : null );
    if ( ! $type ) return;

    $from = sanitize_text_field( $_POST["wda_from_{$type}"] ?? '' );
    $to   = sanitize_text_field( $_POST["wda_to_{$type}"]   ?? '' );
    if ( ! $from || ! $to || $from > $to ) return;

    $table   = $type === 'web' ? "{$wpdb->prefix}web_activity" : "{$wpdb->prefix}mobile_activity";
    $results = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM {$table} WHERE DATE(time) BETWEEN %s AND %s ORDER BY time ASC",
            $from, $to
        ),
        ARRAY_A
    );

    // --- Append user_login_logs rows for mobile only ---
    if ( $type === 'mobile' ) {
        $login_logs = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT barcode, alert_code, library_group, region, language, time, os_type, device_type, status
                 FROM {$wpdb->prefix}user_login_logs
                 WHERE DATE(time) BETWEEN %s AND %s
                 AND alert_code = %s
                 ORDER BY time ASC",
                $from, $to, '800'
            ),
            ARRAY_A
        );

        foreach ( $login_logs as $log ) {
            $results[] = [
                'alert_code'   => $log['alert_code'],
                'barcode'      => $log['barcode'],
                'library_name' => $log['library_group'],
                'region_name'  => $log['region'],
                'os_type'      => $log['os_type'],
                'device_type'  => $log['device_type'],
                'time'         => $log['time'],
                'data'         => json_encode( [
                    'Language'      => $log['language'],
                ] ),
                '_source'      => 'login_log', // internal flag, not output
            ];
        }
    }

    if ( empty( $results ) ) return;

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( "Content-Disposition: attachment; filename=\"{$type}-activity-{$from}-to-{$to}.csv\"" );
    header( 'Pragma: no-cache' );

    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, [
        'Alert Code', 'Barcode', 'Library Group', 'Region', 'Post ID',
        'Post Title', 'Language', 'Type', 'Activity Name', 'Activity Title',
        'Activity Type', 'IP', 'OS Type', 'Device Type', 'Time', 'User Agent',
    ] );

    foreach ( $results as $r ) {
        $d = json_decode( stripslashes( $r['data'] ?? '' ) );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            $d = (object) [];
        }

        $activity_name  = $d->{'Activity Name'}  ?? '';
        $activity_title = $d->{'Activity Title'} ?? '';
        $activity_type  = $d->{'Activity Type'}  ?? '';

        // Mobile-only: handle {"Viewed":"<screen>"} shaped data
        if ( $type === 'mobile' && isset( $d->{'Viewed'} ) ) {
            $activity_type = 'Viewed';
            $activity_name = $d->{'Viewed'};
        }

        // Populate User Agent only for alert_code 900
        $user_agent = ( $r['alert_code'] === '900' ) ? ( $d->{'user-agent'} ?? '' ) : '';

        fputcsv( $out, [
            $r['alert_code'],
            '="' . $r['barcode'] . '"',
            $r['library_name'],
            $r['region_name'],
            $d->{'Story ID'}       ?? '',
            html_entity_decode( $d->{'Story Title'} ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
            $d->{'Language'}       ?? '',
            $d->{'Type'}           ?? '',
            $activity_name,
            $activity_title,
            $activity_type,
            $r['ip']               ?? '',
            $type === 'web' ? 'Desktop' : $r['os_type'],
            $type === 'web' ? 'Desktop' : $r['device_type'],
            date( 'F j, Y g:i:s A', strtotime( $r['time'] ) ),
            $user_agent,
        ] );
    }

    fclose( $out );
    exit;
} );

function wda_render_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $web_from    = sanitize_text_field( $_POST['wda_from_web']    ?? '' );
    $web_to      = sanitize_text_field( $_POST['wda_to_web']      ?? '' );
    $mobile_from = sanitize_text_field( $_POST['wda_from_mobile'] ?? '' );
    $mobile_to   = sanitize_text_field( $_POST['wda_to_mobile']   ?? '' );

    $error      = '';
    $no_results = false;

    if ( isset( $_POST['wda_export_nonce'] ) ) {
        if ( ! wp_verify_nonce( $_POST['wda_export_nonce'], 'wda_export_action' ) ) {
            $error = 'Security check failed.';
        } elseif ( isset( $_POST['wda_submit_web'] ) && ( ! $web_from || ! $web_to ) ) {
            $error = 'Please select both a From and a To date for Web Activity.';
        } elseif ( isset( $_POST['wda_submit_web'] ) && $web_from > $web_to ) {
            $error = '"From" date cannot be later than "To" date for Web Activity.';
        } elseif ( isset( $_POST['wda_submit_mobile'] ) && ( ! $mobile_from || ! $mobile_to ) ) {
            $error = 'Please select both a From and a To date for Mobile Activity.';
        } elseif ( isset( $_POST['wda_submit_mobile'] ) && $mobile_from > $mobile_to ) {
            $error = '"From" date cannot be later than "To" date for Mobile Activity.';
        } else {
            $no_results = true;
        }
    }
    ?>
    <div class="wrap">
        <h1>Download Activity Log</h1>
        <p>Select a date range for each activity type and download as a CSV file.</p>

        <?php if ( $error ) : ?>
            <div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
        <?php elseif ( $no_results ) : ?>
            <div class="notice notice-warning"><p>No records found for the selected date range.</p></div>
        <?php endif; ?>

        <form method="post">
            <?php wp_nonce_field( 'wda_export_action', 'wda_export_nonce' ); ?>

            <div style="display:flex; align-items:center; gap:12px; margin-top:16px;">
                <strong style="min-width:110px;">Web Activity</strong>
                <label>From <input type="date" name="wda_from_web" value="<?php echo esc_attr( $web_from ); ?>"></label>
                <label>To <input type="date" name="wda_to_web" value="<?php echo esc_attr( $web_to ); ?>"></label>
                <input type="submit" name="wda_submit_web" class="button button-primary" value="Download Web Activity">
            </div>

            <div style="display:flex; align-items:center; gap:12px; margin-top:12px;">
                <strong style="min-width:110px;">Mobile Activity</strong>
                <label>From <input type="date" name="wda_from_mobile" value="<?php echo esc_attr( $mobile_from ); ?>"></label>
                <label>To <input type="date" name="wda_to_mobile" value="<?php echo esc_attr( $mobile_to ); ?>"></label>
                <input type="submit" name="wda_submit_mobile" class="button button-primary" value="Download Mobile Activity">
            </div>

        </form>
    </div>
    <?php
}
?>
