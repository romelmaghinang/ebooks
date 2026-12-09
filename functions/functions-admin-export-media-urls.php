<?php
/**
 * ----------------------------------------------------------------
 * Media > Export Media URLs — CSV of every attachment's file URL
 * (ported from LOTE4Kids functions-admin.php's l4k_emu* block; same
 *  screen, same filters, same CSV shape, `ebo_` prefix)
 *
 * Optionally filtered by upload date range and/or uploading admin, so the
 * export can be narrowed to a single batch of uploads rather than the whole
 * library.
 * ----------------------------------------------------------------
 */

// 1. Register the submenu page under Media
add_action( 'admin_menu', 'ebo_emuRegisterMenuPage' );

function ebo_emuRegisterMenuPage() {
    add_media_page(
        'Export Media URLs',
        'Export Media URLs',
        'upload_files',
        'export-media-urls',
        'ebo_emuRenderPage'
    );
}

// 2. Handle the CSV export (runs before any output)
add_action( 'admin_init', 'ebo_emuHandleExport' );

function ebo_emuHandleExport() {
    if (
        ! isset( $_POST['emu_export_nonce'] ) ||
        ! wp_verify_nonce( $_POST['emu_export_nonce'], 'emu_export_action' )
    ) {
        return;
    }

    if ( empty( $_POST['emu_do_export'] ) ) {
        return;
    }

    if ( ! current_user_can( 'upload_files' ) ) {
        wp_die( 'You do not have permission to export media.' );
    }

    $date_from = sanitize_text_field( $_POST['emu_date_from'] ?? '' );
    $date_to   = sanitize_text_field( $_POST['emu_date_to']   ?? '' );
    $author_id = intval( $_POST['emu_author'] ?? 0 );

    $args = [
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'ASC',
    ];

    if ( $author_id > 0 ) {
        $args['author'] = $author_id;
    }

    if ( $date_from || $date_to ) {
        $date_query = [ 'inclusive' => true ];
        if ( $date_from ) $date_query['after']  = $date_from . ' 00:00:00';
        if ( $date_to )   $date_query['before'] = $date_to   . ' 23:59:59';
        $args['date_query'] = [ $date_query ];
    }

    $attachments = ( new WP_Query( $args ) )->posts;

    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="media-urls-' . date( 'Y-m-d' ) . '.csv"' );
    header( 'Pragma: no-cache' );

    $out = fopen( 'php://output', 'w' );
    fputcsv( $out, [ 'File URL', 'Upload Date' ] );

    foreach ( $attachments as $att ) {
        fputcsv( $out, [
            wp_get_attachment_url( $att->ID ),
            get_the_date( 'Y-m-d H:i:s', $att->ID ),
        ] );
    }

    fclose( $out );
    exit;
}

// 3. Render the admin page UI
function ebo_emuRenderPage() {
    $date_from = sanitize_text_field( $_POST['emu_date_from'] ?? '' );
    $date_to   = sanitize_text_field( $_POST['emu_date_to']   ?? '' );
    $author_id = intval( $_POST['emu_author'] ?? 0 );

    $admins = get_users( [ 'role' => 'administrator' ] );
    ?>
    <div class="wrap">
        <h1>Export Media URLs</h1>
        <p>Select a date range and/or an administrator, then click <strong>Export CSV</strong>. Leave fields empty to export all media.</p>
        <form method="post">
            <?php wp_nonce_field( 'emu_export_action', 'emu_export_nonce' ); ?>
            <input type="hidden" name="emu_do_export" value="1">
            <table class="form-table">
                <tr>
                    <th><label for="emu_date_from">Date From</label></th>
                    <td><input type="date" id="emu_date_from" name="emu_date_from" value="<?php echo esc_attr( $date_from ); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th><label for="emu_date_to">Date To</label></th>
                    <td><input type="date" id="emu_date_to" name="emu_date_to" value="<?php echo esc_attr( $date_to ); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th><label for="emu_author">Administrator</label></th>
                    <td>
                        <select id="emu_author" name="emu_author" class="regular-text">
                            <option value="0">— All Administrators —</option>
                            <?php foreach ( $admins as $admin ) : ?>
                                <option value="<?php echo esc_attr( $admin->ID ); ?>" <?php selected( $author_id, $admin->ID ); ?>>
                                    <?php echo esc_html( $admin->display_name . ' (' . $admin->user_login . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
            </table>
            <?php submit_button( 'Export CSV', 'primary', 'submit', false ); ?>
        </form>
    </div>
    <?php
}
