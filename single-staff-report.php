<?php
/**
 * Staff Usage Report — standalone HTML dashboard
 *
 * Included from single-endpoint.php (slug: staff-usage-report).
 * All $rpt_* variables are set by the endpoint before this file is required.
 */


header('Content-Type: text/html; charset=utf-8');

// Short display abbreviation (e.g. "AEST", "EST") for the selected library's timezone, shown
// next to Usage by Hour of Day. Reflects the current DST offset, matching what a visitor in
// that zone would call it right now, rather than a fixed non-DST-aware label.
$rpt_tz_abbr = 'UTC';
try {
    $rpt_tz_abbr = (new DateTime('now', new DateTimeZone(ebo_reporting_get_timezone($rpt_params))))->format('T');
} catch (Exception $e) {
    // Unknown/invalid zone name -- fall back to UTC rather than breaking the page.
}

// Computed early so the print zoom below can factor in whether this line will render.
$rpt_cf_label = ebo_dashboard_cross_filter_label($rpt_params);

// Print zoom: a static value baked server-side into the @media print rule -- must never be set
// via JS (document.documentElement.style.zoom), which distorts Chart.js pie/doughnut aspect
// ratio. Scales up slightly less when more optional header lines are active, clamped defensively.
$rpt_print_extra_lines = 0;
if (!empty($rpt_params['date_from']) && !empty($rpt_params['date_to'])) $rpt_print_extra_lines++;
if (($rpt_params['barcode'] ?? 'all') !== 'all' || ($rpt_params['consort'] ?? 'all') !== 'all') $rpt_print_extra_lines++;
if (!empty($rpt_cf_label)) $rpt_print_extra_lines++;
$rpt_print_zoom = max(0.9, min(1.3, 1.15 - ($rpt_print_extra_lines * 0.03)));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporting Dashboard (Interactive)</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        html { background: #c8dcdb; }
        body {
            overflow-x: hidden;
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            background: #c8dcdb;
            font-size: 12px;
            color: #333;
        }
        .dash-wrapper {
            width: 100%;
            padding: 10px;
            box-sizing: border-box;
        }

        /* ---- Header ---- */
        .dash-header {
            display: grid;
            grid-template-columns: 160px 1fr 190px;
            align-items: center;
            background: rgba(255,255,255,0.75);
            border-radius: 6px;
            padding: 10px 8px;
            margin-bottom: 10px;
            box-shadow: 0 1px 3px rgba(0,0,0,.08);
        }
        .dash-logo img { height: 44px; }
        .dash-lib-logo { text-align: right; }
        .dash-lib-logo img { height: 72px; max-width: 180px; object-fit: contain; }
        .dash-title-wrap { text-align: center; }
        .dash-title { font-size: 20px; font-weight: 700; color: #E07840; }
        .dash-library-name { font-size: 13px; font-weight: 600; color: #555; margin-top: 2px; }
        .dash-refreshed { font-size: 11px; color: #666; margin-top: 3px; }
        .dash-refreshed b { color: #E07840; }
        .dash-date-range { font-size: 11px; color: #666; margin-top: 2px; }
        .dash-scope-filters { font-size: 11px; color: #666; margin-top: 2px; }
        .dash-cross-filter { font-size: 11px; font-weight: 600; color: #E07840; margin-top: 2px; }

        /* ---- Main grid: 3×3 equal-width columns ---- */
        .dash-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
        }

        /* ---- Panels ---- */
        .panel {
            background: rgba(255,255,255,0.75);
            border-radius: 6px;
            padding: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,.08);
            display: flex;
            flex-direction: column;
        }
        .panel-title {
            font-size: 12px;
            font-weight: 700;
            text-align: center;
            color: #222;
            margin-bottom: 10px;
            flex-shrink: 0;
        }
        .panel-cf-note {
            display: none;
            font-size: 9px;
            font-weight: 400;
            font-style: italic;
            color: #999;
            margin-left: 4px;
        }
        .panel.cf-na { opacity: 0.55; }
        .panel.cf-na .panel-cf-note { display: inline; }
        #kpi-mobile-note { display: none; text-align: left; margin-top: 4px; }
        .panel-static-note {
            font-size: 9px;
            font-style: italic;
            color: #999;
            text-align: center;
            margin: -6px 0 8px;
        }
        /* Fixed (not flexible) so every chart renders at the same height regardless of how
           much other content its panel has above it. */
        .chart-wrap {
            position: relative;
            height: 220px;
            flex: none;
        }
        /* Row 1's Engagement/Device Type charts only: the Filters/KPI panel they share a grid
           row with varies in height (barcode/consort filters add a row for sales/admin access --
           see single-endpoint.php), and grid stretches every panel in a row to match the tallest.
           Growing the chart to fill that stretch avoids dead white space below a fixed-height
           chart -- print keeps the fixed height regardless, via @media print's !important below. */
        .chart-wrap.chart-wrap-fill { height: auto; flex: 1 1 auto; min-height: 220px; }
        .chart-wrap canvas {
            position: absolute !important;
            top: 0; left: 0;
            width: 100% !important;
            height: 100% !important;
        }

        /* ---- Filters ---- */
        .f-label {
            font-size: 11px;
            font-weight: 600;
            color: #333;
            display: block;
            margin-bottom: 3px;
        }
        .f-row {
            display: flex;
            gap: 5px;
            align-items: center;
            margin-bottom: 7px;
            flex-wrap: wrap;
        }
        .f-row select,
        .f-row input:not([type="checkbox"]) {
            border: 1px solid #ccc;
            border-radius: 3px;
            padding: 4px 6px;
            font-size: 11px;
            background: #fff;
            color: #333;
            height: 26px;
        }
        .f-row select { cursor: pointer; }
        .f-row input[type="number"] { width: 50px; }
        .f-row input[type="text"]:not(.f-combo-search) { width: 88px; }
        .f-date-input { height: 26px; padding: 0 4px; border: 1px solid #adb5bd; border-radius: 3px; font-size: 11px; color: #333; background: #fff; flex: 1; min-width: 0; box-sizing: border-box; }
        .f-date-sep { font-size: 11px; color: #666; flex-shrink: 0; }
        .f-go-btn { height: 26px; padding: 0 8px; background: #E07840; color: #fff; border: none; border-radius: 3px; font-size: 11px; font-weight: 600; cursor: pointer; flex-shrink: 0; }
        .f-go-btn:hover { background: #c96430; }
        .f-go-btn:disabled { background: #ccc; color: #888; cursor: not-allowed; }
        .f-go-btn:disabled:hover { background: #ccc; }

        .f-export-row { display: flex; gap: 6px; margin: 4px 0; }
        .f-export-row .f-go-btn { flex: 1; min-width: 0; margin: 0; }

        /* Export to CSV modal */
        #csv-export-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,.4); z-index: 1000; align-items: center; justify-content: center; }
        #csv-export-overlay.open { display: flex; }
        #csv-export-modal { background: #fff; border-radius: 6px; width: 280px; max-width: 90vw; max-height: 80vh; display: flex; flex-direction: column; box-shadow: 0 8px 24px rgba(0,0,0,.25); }
        .csv-modal-header { display: flex; align-items: center; justify-content: space-between; padding: 10px 12px; border-bottom: 1px solid #eee; font-size: 13px; font-weight: 700; color: #333; }
        .csv-modal-close { background: none; border: none; font-size: 18px; line-height: 1; cursor: pointer; color: #888; padding: 0; }
        .csv-modal-close:hover { color: #333; }
        .csv-modal-body { padding: 8px 12px; overflow-y: auto; }
        .csv-chart-option { display: flex; align-items: center; gap: 6px; font-size: 11px; color: #333; padding: 4px 0; cursor: pointer; -webkit-user-select: none; user-select: none; }
        .csv-select-all { border-bottom: 1px solid #eee; margin-bottom: 4px; padding-bottom: 6px; }
        .csv-chart-list { list-style: none; margin: 0; padding: 0; }
        .csv-modal-footer { display: flex; justify-content: flex-end; gap: 6px; padding: 10px 12px; border-top: 1px solid #eee; }
        .f-range-section { border-radius: 3px; padding: 2px 4px; }
        #cf-badge { display: none; align-items: center; gap: 6px; padding: 4px 10px 4px 8px; background: #E07840; color: #fff; border-radius: 12px; font-size: 10px; font-weight: 600; margin: 6px 0; align-self: flex-start; }
        #cf-badge button { background: none; border: none; color: #fff; cursor: pointer; font-size: 13px; line-height: 1; padding: 0; margin-left: 2px; }
        #cf-badge button:hover { opacity: 0.8; }
        .f-range-section.f-range-inactive { display: none; }
        .f-range-section.f-range-active .f-label { color: #E07840; font-weight: 700; }
        .f-select-full { flex: 1; min-width: 0; }
        /* Fixed/Custom date range toggle */
        .f-range-toggle { display: flex; gap: 6px; margin-bottom: 6px; }
        .f-toggle-btn {
            flex: 1;
            padding: 5px 0;
            font-size: 11px;
            font-weight: 600;
            border: 1px solid #adb5bd;
            border-radius: 3px;
            background: #fff;
            color: #666;
            cursor: pointer;
        }
        .f-toggle-btn:hover { background: #f4f4f4; }
        .f-toggle-btn.f-toggle-active { background: #E07840; border-color: #E07840; color: #fff; }
        .f-range-group { display: flex; flex-direction: column; gap: 6px; }
        .f-fixed-label { font-size: 11px; font-weight: 600; color: #333; flex-shrink: 0; }
        /* Combo dropdown */
        .f-combo { position: relative; flex: 1; min-width: 0; }
        .f-combo-btn { display: flex; align-items: center; justify-content: space-between; width: 100%; height: 26px; padding: 0 6px; background: #fff; border: 1px solid #adb5bd; border-radius: 3px; font-size: 11px; color: #333; cursor: pointer; text-align: left; box-sizing: border-box; }
        .f-combo-disabled .f-combo-btn { opacity: 0.6; cursor: not-allowed; pointer-events: none; background: rgba(0,0,0,0.04); }
        .f-combo-disabled .f-combo-panel { display: none !important; }
        .f-combo-btn:focus { outline: none; border-color: #E07840; }
        .f-combo-btn .f-combo-arrow { font-size: 9px; color: #888; margin-left: 4px; flex-shrink: 0; }
        .f-combo-btn .f-combo-label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .f-combo-panel { display: none; position: absolute; top: 100%; left: 0; right: 0; background: #fff; border: 1px solid #adb5bd; border-top: none; z-index: 300; box-shadow: 0 4px 10px rgba(0,0,0,.15); border-radius: 0 0 3px 3px; }
        .f-combo-panel.open { display: block; }
        .f-combo-search-wrap { padding: 5px 6px; border-bottom: 1px solid #eee; }
        .f-combo-search { width: 100%; box-sizing: border-box; border: 1px solid #ccc; border-radius: 2px; padding: 3px 6px; font-size: 11px; outline: none; }
        .f-combo-hint { padding: 4px 6px; font-size: 10px; color: #888; border-bottom: 1px solid #eee; }
        .f-combo-list { max-height: 190px; overflow-y: auto; margin: 0; padding: 0; list-style: none; }
        .f-combo-list li { padding: 3px 6px; font-size: 11px; cursor: pointer; }
        .f-combo-list li:hover { background: #f0f4ff; }
        .f-combo-option { display: flex; align-items: center; gap: 4px; cursor: pointer; width: 100%; padding: 2px 0; -webkit-user-select: none; user-select: none; }
        .f-combo-cb { cursor: pointer; flex-shrink: 0; accent-color: #E07840; margin: 0; }
        .f-locked {
            flex: 1;
            font-size: 11px;
            font-weight: 600;
            color: #555;
            background: #f0f0f0;
            border: 1px solid #ddd;
            border-radius: 3px;
            padding: 4px 8px;
            height: 26px;
            display: flex;
            align-items: center;
        }
        .date-display {
            font-size: 10px;
            color: #555;
            padding: 3px 7px;
            background: #f5f5f5;
            border-radius: 3px;
            display: inline-block;
            white-space: nowrap;
        }
        .f-two { display: flex; gap: 10px; }
        .f-two > div { flex: 1; min-width: 0; }
        .f-two select, .f-two input:not([type="checkbox"]) { width: 100%; max-width: 100%; }

        /* ---- KPI table ---- */
        .kpi-table {
            width: 100%;
            border-collapse: collapse;
            border-radius: 5px;
            overflow: hidden;
        }
        .kpi-table th {
            background: #5BAD6F;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            padding: 7px 4px;
            text-align: center;
        }
        .kpi-table td {
            text-align: center;
            padding: 8px 4px;
            font-size: 15px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
        }
        .kpi-stories  { color: #4CAF60; }
        .kpi-activity { color: #9966CC; }
        .kpi-logins   { color: #5BAD6F; }

        /* ---- Loading overlay ---- */
        #dash-overlay {
            display: none;
            position: fixed;
            top: 0; right: 0; bottom: 0; left: 0;
            background: rgba(255,255,255,0.20);
            z-index: 999;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 14px;
            font-size: 13px;
            color: #666;
        }
        .dash-spinner {
            width: 38px;
            height: 38px;
            border: 4px solid #e0e0e0;
            border-top-color: #E07840;
            border-radius: 50%;
            animation: dash-spin 0.8s linear infinite;
        }
        @keyframes dash-spin { to { transform: rotate(360deg); } }

        /* ---- 2-column layout (< 900px) ---- */
        @media screen and (max-width: 899px) {
            .dash-wrapper  { width: 100%; }
            .dash-header   { grid-template-columns: 100px 1fr 120px; }
            .dash-logo img { height: 34px; }
            .dash-lib-logo img { height: 50px; max-width: 110px; }
            .dash-title    { font-size: 16px; }
            .dash-grid     { grid-template-columns: repeat(2, 1fr); }
            .dash-grid > .panel:first-child { grid-column: 1 / -1; }
            .panel         { overflow: hidden; }
        }

        /* ---- 1-column layout (< 500px) ---- */
        @media screen and (max-width: 499px) {
            .dash-wrapper  { padding: 10px; }
            .dash-header   { grid-template-columns: 60px 1fr; }
            .dash-header > div:last-child { display: none; }
            .dash-logo img { height: 26px; }
            .dash-title    { font-size: 13px; }
            .dash-grid     { grid-template-columns: 1fr; }
            .dash-grid > .panel:first-child { grid-column: auto; }
            .chart-wrap        { height: 160px; }
            .dash-footer { flex-direction: column; gap: 4px; text-align: center; }
        }

        /* ---- Footer ---- */
        .dash-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 8px;
            padding: 4px 2px;
            font-size: 10px;
            color: #888;
        }

        /* Hide any injected debug plugin panels (Query Monitor, etc.) */
        #qm, #qm-container, [id^="qm-"], .qm-panel, .qm-toolbar { display: none !important; height: 0 !important; }

        /* ---- Print layout ---- */
        @media print {
            @page { size: landscape; margin: 6mm; }

            <?php /* $rpt_print_zoom computed near the top of this file -- see comment there */ ?>
            html { zoom: <?= esc_attr($rpt_print_zoom) ?>; }

            html, body {
                background: white !important;
                width: 100%;
                overflow: hidden;
            }

            #dash-overlay  { display: none !important; }
            #dash-filters  { display: none !important; }
            #cf-badge      { display: none !important; }
            .f-export-row  { display: none !important; }

            .dash-wrapper { padding: 2px; width: 100%; max-width: 100%; overflow: hidden; }

            .dash-header {
                box-shadow: none;
                border: 1px solid #ddd;
                padding: 5px 12px;
                margin-bottom: 4px;
            }
            .dash-logo img  { height: 30px; }
            .dash-lib-logo img { height: 48px; max-width: 120px; }
            .dash-title     { font-size: 15px; }
            .dash-refreshed { font-size: 9px; }
            .dash-date-range { font-size: 9px; }
            .dash-scope-filters { font-size: 9px; }
            .dash-cross-filter { font-size: 9px; }

            .dash-grid { gap: 4px; width: 100%; overflow: hidden; }

            .panel {
                box-shadow: none;
                border: 1px solid #ddd;
                break-inside: avoid;
                page-break-inside: avoid;
                min-width: 0;
                overflow: hidden;
                padding: 5px;
            }
            .panel-title { margin-bottom: 4px; font-size: 11px; }

            /* Reduce chart heights so all 3 rows fit on one landscape page */
            .chart-wrap { height: 120px !important; flex: none; }

            canvas { background: white; }

            .kpi-table th { padding: 3px 2px; font-size: 10px; }
            .kpi-table td { padding: 4px 2px; font-size: 12px; }

            .dash-footer { margin-top: 4px; font-size: 9px; }
        }

    </style>
</head>
<body>
<div class="dash-wrapper">

    <!-- Loading overlay (shown on filter change) -->
    <div id="dash-overlay">
        <div class="dash-spinner"></div>
        <p>Loading&hellip;</p>
    </div>

    <!-- Header -->
    <div class="dash-header">
        <div class="dash-logo">
            <img src="<?= esc_url(get_stylesheet_directory_uri()) ?>/assets/img/era-books-online.svg" alt="Era Books Online">
        </div>
        <div class="dash-title-wrap">
            <div class="dash-title">Reporting Dashboard (Interactive)</div>
            <div class="dash-refreshed">Last refreshed: <b><?= date('d-M-y') ?></b></div>
            <div class="dash-library-name">Library: <?= esc_html(empty($rpt_library) || $rpt_library === 'all' ? 'All Libraries' : $rpt_library) ?></div>
            <?php if ($rpt_date_from && $rpt_date_to) : ?>
                <div class="dash-date-range">Reporting Period: <?= esc_html($rpt_date_from) ?> &ndash; <?= esc_html($rpt_date_to) ?></div>
            <?php endif; ?>
            <?php if ($rpt_barcode !== 'all' || $rpt_consort !== 'all') : ?>
                <div class="dash-scope-filters">
                    <?php
                    $scope_parts = [];
                    if ($rpt_barcode !== 'all') $scope_parts[] = 'Barcode: ' . $rpt_barcode;
                    if ($rpt_consort !== 'all') $scope_parts[] = 'Consort: ' . $rpt_consort;
                    echo esc_html(implode(' | ', $scope_parts));
                    ?>
                </div>
            <?php endif; ?>
            <?php // $rpt_cf_label set near the top of this file ?>
            <?php if ($rpt_cf_label) : ?>
                <div class="dash-cross-filter">Filtered by: <?= esc_html($rpt_cf_label) ?></div>
            <?php endif; ?>
        </div>
        <div class="dash-lib-logo">
            <?php
            $lib_logo_url = !empty($rpt_user_library_id) ? get_field('logo_dashboard', $rpt_user_library_id) : null;
            if ($lib_logo_url) :
            ?>
                <img src="<?= esc_url($lib_logo_url) ?>" alt="<?= esc_attr($rpt_library) ?>">
            <?php endif; ?>
        </div>
    </div>

    <!-- Main 3×3 grid — panels in row-major order -->
    <div class="dash-grid">

        <!-- ── Row 1, Col 1: Filters + KPI ── -->
        <div class="panel">
            <form id="dash-filters" method="get" action="">

                <?php if ($rpt_is_sales_access) : ?>
                    <!-- Preserve the sales-token session across filter changes — the form only
                         submits its own named fields, so lib_id/auth_token would otherwise be
                         dropped on every date-range/library/barcode/consort change. -->
                    <input type="hidden" name="lib_id" value="<?= esc_attr($rpt_sales_library_id) ?>">
                    <input type="hidden" name="auth_token" value="<?= esc_attr($rpt_sales_token) ?>">
                <?php endif; ?>

                <div class="f-range-toggle">
                    <button type="button" class="f-toggle-btn" id="f-toggle-fixed" data-mode="fixed">Fixed</button>
                    <button type="button" class="f-toggle-btn" id="f-toggle-custom" data-mode="custom">Custom</button>
                    <button type="button" class="f-go-btn" id="f-go" disabled>Apply</button>
                </div>

                <div class="f-range-group">
                    <div id="f-rel-section" class="f-range-section">
                        <span class="f-label">Fixed Date Range:</span>
                        <div class="f-row">
                            <span class="f-fixed-label">Last</span>
                            <input type="hidden" name="setting" id="f-setting" value="last">
                            <input type="number" name="value" id="f-value" value="<?= esc_attr($rpt_value) ?>" min="1" max="999">
                            <select name="unit" id="f-unit">
                                <?php
                                $rpt_unit_options = [
                                    'Days'              => 'Days',
                                    'Weeks'             => 'Weeks',
                                    'Months'            => 'Months',
                                    'Months (Calendar)' => 'Calendar Months',
                                    'Quarters'          => 'Quarters',
                                    'Years'             => 'Years',
                                ];
                                foreach ($rpt_unit_options as $u => $label) : ?>
                                    <option value="<?= esc_attr($u) ?>" <?= selected($rpt_unit, $u, false) ?>><?= esc_html($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($rpt_date_from && $rpt_date_to) : ?>
                                <div class="date-display">&#128197; <?= esc_html($rpt_date_from) ?> &ndash; <?= esc_html($rpt_date_to) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div id="f-custom-section" class="f-range-section">
                        <span class="f-label">Custom Date Range:</span>
                        <div class="f-row">
                            <input type="date" class="f-date-input" name="date_from" id="f-date-from" value="<?= esc_attr($rpt_custom_from) ?>">
                            <span class="f-date-sep">–</span>
                            <input type="date" class="f-date-input" name="date_to" id="f-date-to" value="<?= esc_attr($rpt_custom_to) ?>">
                        </div>
                    </div>
                </div>

                <span class="f-label">Filter by All, Individual or Multiple Libraries:</span>
                <div class="f-row">
                    <?php
                    $sel_libs  = $rpt_library === 'all' ? [] : array_map('trim', explode(',', $rpt_library));
                    $lib_label = empty($sel_libs) ? 'All libraries…' : (count($sel_libs) === 1 ? $sel_libs[0] : count($sel_libs) . ' selected');
                    ?>
                    <div class="f-combo <?= $rpt_locked ? 'f-combo-disabled' : '' ?>" id="combo-library">
                        <button type="button" class="f-combo-btn" data-placeholder="All libraries…">
                            <span class="f-combo-label"><?= esc_html($lib_label) ?></span>
                            <?php if (!$rpt_locked) : ?>
                                <span class="f-combo-arrow">&#9660;</span>
                            <?php endif; ?>
                        </button>
                        <input type="hidden" name="libname" value="<?= esc_attr($rpt_library) ?>">
                        <?php if (!$rpt_locked) : ?>
                        <div class="f-combo-panel">
                            <div class="f-combo-search-wrap"><input type="text" class="f-combo-search" placeholder="Search…"></div>
<div class="f-combo-hint">Check multiple boxes to select more than one</div>
                            <ul class="f-combo-list">
                                <li><label class="f-combo-option"><input type="checkbox" class="f-combo-cb" value="all" <?= empty($sel_libs) ? 'checked' : '' ?>> All libraries</label></li>
                                <?php foreach ($rpt_library_options as $lib_title) : ?>
                                    <li><label class="f-combo-option"><input type="checkbox" class="f-combo-cb" value="<?= esc_attr($lib_title) ?>" <?= in_array($lib_title, $sel_libs) ? 'checked' : '' ?>><?= esc_html($lib_title) ?></label></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($rpt_show_barcode_filter || $rpt_show_consort_filter) : ?>
                    <div class="f-two">
                        <?php if ($rpt_show_barcode_filter) : ?>
                        <div>
                            <span class="f-label">Filter by Barcode:</span>
                            <div class="f-row">
                                <?php
                                $sel_barcodes = $rpt_barcode === 'all' ? [] : array_map('trim', explode(',', $rpt_barcode));
                                $bc_label = empty($sel_barcodes) ? 'All' : (count($sel_barcodes) === 1 ? $sel_barcodes[0] : count($sel_barcodes) . ' selected');
                                ?>
                                <div class="f-combo" id="combo-barcode">
                                    <button type="button" class="f-combo-btn" data-placeholder="All">
                                        <span class="f-combo-label"><?= esc_html($bc_label) ?></span>
                                        <span class="f-combo-arrow">&#9660;</span>
                                    </button>
                                    <input type="hidden" name="barcode" value="<?= esc_attr($rpt_barcode) ?>">
                                    <div class="f-combo-panel">
                                        <div class="f-combo-search-wrap"><input type="text" class="f-combo-search" placeholder="Search…"></div>
<div class="f-combo-hint">Check multiple boxes to select more than one</div>
                                        <ul class="f-combo-list">
                                            <li><label class="f-combo-option"><input type="checkbox" class="f-combo-cb" value="all" <?= empty($sel_barcodes) ? 'checked' : '' ?>> All</label></li>
                                            <?php foreach ($rpt_barcode_options as $bc) : ?>
                                                <li><label class="f-combo-option"><input type="checkbox" class="f-combo-cb" value="<?= esc_attr($bc) ?>" <?= in_array($bc, $sel_barcodes) ? 'checked' : '' ?>><?= esc_html($bc) ?></label></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($rpt_show_consort_filter) : ?>
                        <div>
                            <span class="f-label">Filter by Consort:</span>
                            <div class="f-row">
                                <?php
                                $sel_consorts = $rpt_consort === 'all' ? [] : array_map('trim', explode(',', $rpt_consort));
                                $cs_label = empty($sel_consorts) ? 'All' : (count($sel_consorts) === 1 ? $sel_consorts[0] : count($sel_consorts) . ' selected');
                                ?>
                                <div class="f-combo" id="combo-consort">
                                    <button type="button" class="f-combo-btn" data-placeholder="All">
                                        <span class="f-combo-label"><?= esc_html($cs_label) ?></span>
                                        <span class="f-combo-arrow">&#9660;</span>
                                    </button>
                                    <input type="hidden" name="consort" value="<?= esc_attr($rpt_consort) ?>">
                                    <div class="f-combo-panel">
                                        <div class="f-combo-search-wrap"><input type="text" class="f-combo-search" placeholder="Search…"></div>
<div class="f-combo-hint">Check multiple boxes to select more than one</div>
                                        <ul class="f-combo-list">
                                            <li><label class="f-combo-option"><input type="checkbox" class="f-combo-cb" value="all" <?= empty($sel_consorts) ? 'checked' : '' ?>> All</label></li>
                                            <?php foreach ($rpt_consort_options as $c) : ?>
                                                <li><label class="f-combo-option"><input type="checkbox" class="f-combo-cb" value="<?= esc_attr($c) ?>" <?= in_array($c, $sel_consorts) ? 'checked' : '' ?>><?= esc_html($c) ?></label></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            </form>

            <div class="f-export-row">
                <button type="button" class="f-go-btn" id="csv-export-open">Export to CSV</button>
                <button type="button" class="f-go-btn" id="pdf-export-open">Export to PDF</button>
            </div>

            <div id="csv-export-overlay">
                <div id="csv-export-modal">
                    <div class="csv-modal-header">
                        <span>Export to CSV</span>
                        <button type="button" class="csv-modal-close" id="csv-export-cancel-x">&times;</button>
                    </div>
                    <div class="csv-modal-body">
                        <label class="csv-chart-option csv-select-all">
                            <input type="checkbox" id="csv-select-all" checked> <strong>Select All</strong>
                        </label>
                        <ul class="csv-chart-list">
                            <li><label class="csv-chart-option"><input type="checkbox" class="csv-chart-cb" value="engagement" checked> Engagement each <span id="csv-engagement-period-label">Month</span></label></li>
                            <li><label class="csv-chart-option"><input type="checkbox" class="csv-chart-cb" value="logins" checked> Logins each <span id="csv-logins-period-label">Month</span></label></li>
                            <li><label class="csv-chart-option"><input type="checkbox" class="csv-chart-cb" value="language" checked> Usage by Collection</label></li>
                            <li><label class="csv-chart-option"><input type="checkbox" class="csv-chart-cb" value="book_type" checked> Read it Your Way</label></li>
                            <li><label class="csv-chart-option"><input type="checkbox" class="csv-chart-cb" value="device_type" checked> Usage by Device Type</label></li>
                            <li><label class="csv-chart-option"><input type="checkbox" class="csv-chart-cb" value="activity" checked> Activity Breakdown</label></li>
                            <li><label class="csv-chart-option"><input type="checkbox" class="csv-chart-cb" value="hour" checked> Usage by Hour of Day</label></li>
                            <li><label class="csv-chart-option"><input type="checkbox" class="csv-chart-cb" value="weekday" checked> Usage by Week Day</label></li>
                        </ul>
                    </div>
                    <div class="csv-modal-footer">
                        <button type="button" class="f-toggle-btn" id="csv-export-cancel">Cancel</button>
                        <button type="button" class="f-go-btn" id="csv-export-confirm">Export</button>
                    </div>
                </div>
            </div>

            <div id="cf-badge">
                <span>Filtered by: </span><span id="cf-badge-label"></span>
                <button onclick="clearFilter()" title="Clear filter">&#x2715;</button>
            </div>

            <table class="kpi-table">
                <thead>
                    <tr>
                        <th>Stories Watched</th>
                        <th>Activities</th>
                        <th>Logins</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="kpi-stories"><?= number_format($rpt_kpis['stories']) ?></td>
                        <td class="kpi-activity"><?= number_format($rpt_kpis['activities']) ?></td>
                        <td class="kpi-logins"><?= number_format($rpt_kpis['logins']) ?></td>
                    </tr>
                </tbody>
            </table>
            <div id="kpi-mobile-note" class="panel-cf-note"></div>
        </div>

        <!-- ── Row 1, Col 2: Engagement ── -->
        <div class="panel">
            <div class="panel-title">Engagement each <span id="engagement-period-label">Month</span></div>
            <div class="chart-wrap chart-wrap-fill"><canvas id="chart-engagement"></canvas></div>
        </div>

        <!-- ── Row 1, Col 3: Device Type ── -->
        <div class="panel">
            <div class="panel-title">Usage by Device Type</div>
            <div class="chart-wrap chart-wrap-fill"><canvas id="chart-device-type"></canvas></div>
        </div>

        <!-- ── Row 2, Col 1: Logins ── -->
        <div class="panel" data-cf-exempt="language,book_type,activity">
            <div class="panel-title">Logins each <span id="logins-period-label">Month</span><span class="panel-cf-note"></span></div>
            <div class="chart-wrap"><canvas id="chart-logins-month"></canvas></div>
        </div>

        <!-- ── Row 2, Col 2: Language ── -->
        <div class="panel">
            <div class="panel-title">Usage by Collection<span class="panel-cf-note"></span></div>
            <div class="chart-wrap"><canvas id="chart-language"></canvas></div>
        </div>

        <!-- ── Row 2, Col 3: Hour ── -->
        <div class="panel">
            <div class="panel-title">Usage by Hour of Day (<?= esc_html($rpt_tz_abbr) ?>)</div>
            <div class="chart-wrap"><canvas id="chart-hour"></canvas></div>
        </div>

        <!-- ── Row 3, Col 1: Weekday ── -->
        <div class="panel">
            <div class="panel-title">Usage by Week Day</div>
            <div class="chart-wrap"><canvas id="chart-weekday"></canvas></div>
        </div>

        <!-- ── Row 3, Col 2: Read it Your Way ── -->
        <div class="panel">
            <div class="panel-title">Read it Your Way<span class="panel-cf-note"></span></div>
            <div class="chart-wrap"><canvas id="chart-book-type"></canvas></div>
        </div>

        <!-- ── Row 3, Col 3: Activity Breakdown ── -->
        <div class="panel">
            <div class="panel-title">Activity Breakdown</div>
            <div class="chart-wrap"><canvas id="chart-activity"></canvas></div>
        </div>

    </div><!-- /dash-grid -->

    <!-- Footer -->
    <div class="dash-footer">
        <span><strong>Usage Report</strong> (Confidential)</span>
        <span>Page 1 of 1</span>
        <span>Copyright &copy; Storytime PODs Pty Ltd</span>
    </div>

</div><!-- /dash-wrapper -->

    <script>
    const DASH = <?= wp_json_encode($dashboard_data) ?>;

    // Export/print mode: skip Chart.js's entrance animations so every chart is fully drawn the
    // instant it's constructed, instead of transitioning in over ~1s. Must run before any
    // `new Chart(...)` call below. This is what lets the print flow's wait be a couple hundred
    // ms instead of the several seconds it needed to safely outlast default animations.
    if (new URLSearchParams(location.search).get('print') === '1' && window.Chart) {
        Chart.defaults.animation = false;
    }

    const DashboardState = {
        filters: {
            setting    : "<?= esc_js($rpt_setting) ?>",
            value      : "<?= esc_js($rpt_value) ?>",
            unit       : "<?= esc_js($rpt_unit) ?>",
            library    : "<?= esc_js($rpt_library) ?>",
            barcode    : "<?= esc_js($rpt_barcode) ?>",
            consort    : "<?= esc_js($rpt_consort) ?>",
            platform   : "<?= esc_js($rpt_params['platform'] ?? 'all') ?>",
            date_from  : "<?= esc_js($rpt_custom_from) ?>",
            date_to    : "<?= esc_js($rpt_custom_to) ?>",
            // Sales-token session — must ride along on every AJAX refresh + export URL too,
            // not just the full-page form submit (see hidden fields on #dash-filters above).
            lib_id     : "<?= $rpt_is_sales_access ? esc_js($rpt_sales_library_id) : '' ?>",
            auth_token : "<?= $rpt_is_sales_access ? esc_js($rpt_sales_token) : '' ?>"
        },
        crossFilters: {}
    };

    const CHARTS = {};
    // Endpoint base — EBO may be installed in a subdirectory, so build absolute
    // URLs from home_url() rather than hardcoding "/endpoints/".
    const EBO_ENDPOINTS = <?= wp_json_encode( trailingslashit( home_url('/endpoints') ) ) ?>;
    updatePeriodTitles();

    // Initial export URL from PHP (no cross-filters on first load); updated dynamically by
    // updateExportUrl(). Kept locally too (not just on window.parent) so the Export to PDF
    // button here works whether this page is embedded in the library iframe or opened standalone.
    let localExportUrl = <?= wp_json_encode(
        home_url('/endpoints/staff-usage-report/?' . http_build_query(array_merge($_GET, ['print' => '1'])))
    ) ?>;
    if (window.parent !== window) {
        try { window.parent.__dashboardExportUrl = localExportUrl; } catch(e) {}
    }

    const fmtK = v => v >= 1000 ? (v / 1000).toFixed(1).replace(/\.0$/, '') + 'K' : v;
    const MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    const fmtMonth = ym => { const [y, m] = ym.split('-'); return MONTHS[+m - 1] + ' ' + y.slice(2); };

    // Engagement/Logins bars group by whatever period the date-range "unit" selects
    // (Days/Weeks/Months/Quarters/Years), not always monthly. Backend labels: day
    // "YYYY-MM-DD", week ISO "YYYY-WW", month "YYYY-MM", quarter "YYYY-Qn", year "YYYY"
    // (returned as a number by PHP, hence String() below).
    function periodGranularity(unit) {
        switch ((unit || 'Months').replace(' (Calendar)', '')) {
            case 'Days':     return 'day';
            case 'Weeks':    return 'week';
            case 'Quarters': return 'quarter';
            case 'Years':    return 'year';
            default:         return 'month';
        }
    }
    function fmtPeriod(rawLabel, granularity) {
        const label = String(rawLabel);
        if (granularity === 'day' || granularity === 'week') {
            const [, m, d] = label.split('-');
            return MONTHS[+m - 1].slice(0, 3) + ' ' + (+d);
        }
        if (granularity === 'quarter') {
            const [y, q] = label.split('-');
            return q + ' ' + y;
        }
        if (granularity === 'year') {
            return label;
        }
        return fmtMonth(label);
    }
    function updatePeriodTitles() {
        const LABELS = { day: 'Day', week: 'Week', month: 'Month', quarter: 'Quarter', year: 'Year' };
        const text = LABELS[periodGranularity(DashboardState.filters.unit)] || 'Month';
        const engagementLabel = document.getElementById('engagement-period-label');
        const loginsLabel     = document.getElementById('logins-period-label');
        if (engagementLabel) engagementLabel.textContent = text;
        if (loginsLabel)     loginsLabel.textContent     = text;
        const csvEngagementLabel = document.getElementById('csv-engagement-period-label');
        const csvLoginsLabel     = document.getElementById('csv-logins-period-label');
        if (csvEngagementLabel) csvEngagementLabel.textContent = text;
        if (csvLoginsLabel)     csvLoginsLabel.textContent     = text;
    }

    const PIE_COLORS = [
        '#4CAF70','#9966CC','#E05B4B','#2196A8','#F4C542',
        '#8BC4A8','#E07840','#5B8DC4','#A67BB5','#7DC47A',
        '#D4534A','#F49542','#4AB5CC','#8B6FC4','#60B84C',
    ];

    const pieOutlabelPlugin = {
        id: 'pieOutlabel',
        afterDatasetsDraw(chart) {
            if (chart.config.type !== 'pie') return;
            const cfg = (chart.options.plugins && chart.options.plugins.pieOutlabel) || {};
            const minPct = cfg.minPct || 3;
            const { ctx, data } = chart;
            const meta = chart.getDatasetMeta(0);
            if (!meta || !meta.data.length) return;
            const dataset = data.datasets[0];
            const total = dataset.data.reduce((a, b) => a + b, 0);
            if (!total) return;

            ctx.save();
            ctx.font = '9px Arial, sans-serif';

            // Track last drawn label Y per side to avoid overlap
            const lastY = { left: -999, right: -999 };
            const MIN_GAP = 10;

            meta.data.forEach((arc, i) => {
                const value = dataset.data[i];
                const pct = Math.round(value / total * 100);
                if (pct < minPct) return;

                const label = (data.labels[i] || '').toString();
                const angle = (arc.startAngle + arc.endAngle) / 2;
                const cosA = Math.cos(angle);
                const sinA = Math.sin(angle);
                const cx = arc.x;
                const cy = arc.y;
                const outerR = arc.outerRadius;
                const isRight = cosA >= 0;
                const sideKey = isRight ? 'right' : 'left';

                const p1x = cx + cosA * (outerR + 2);
                const p1y = cy + sinA * (outerR + 2);
                const p2x = cx + cosA * (outerR + 18);
                const p2y = cy + sinA * (outerR + 18);
                const elbowLen = 8;
                const p3x = p2x + (isRight ? elbowLen : -elbowLen);
                const p3y = p2y; // use natural position — no clamping

                // Skip if label falls outside the canvas
                if (p3y < 5 || p3y > chart.height - 5) return;

                // Skip if too close to previous label on same side
                if (Math.abs(p3y - lastY[sideKey]) < MIN_GAP) return;

                const textX = p3x + (isRight ? 4 : -4);

                // Compute available horizontal space and truncate label to fit
                const availW = isRight
                    ? Math.max(0, chart.width - textX - 3)
                    : Math.max(0, textX - 3);
                if (availW < 20) return;

                const suffix = ' ' + pct + '%';
                let displayLabel = label;
                while (displayLabel.length > 2 && ctx.measureText(displayLabel + suffix).width > availW) {
                    displayLabel = displayLabel.slice(0, -1);
                }
                if (displayLabel.length < label.length) displayLabel = displayLabel.slice(0, -1) + '…';
                const fullText = displayLabel + suffix;

                // Connector line
                ctx.beginPath();
                ctx.moveTo(p1x, p1y);
                ctx.lineTo(p2x, p2y);
                ctx.lineTo(p3x, p3y);
                ctx.strokeStyle = '#999';
                ctx.lineWidth = 0.8;
                ctx.stroke();

                // Single-line label
                ctx.fillStyle = '#333';
                ctx.textAlign = isRight ? 'left' : 'right';
                ctx.textBaseline = 'middle';
                ctx.fillText(fullText, textX, p3y);

                lastY[sideKey] = p3y;
            });
            ctx.restore();
        }
    };

    function pieChart(id, rows, _unused, minPct) {
        if (!rows || !rows.length) return null;
        const canvas = document.getElementById(id);
        if (!canvas) return null;
        const labels = rows.map(r => r.label);
        const data   = rows.map(r => +r.total);
        const total  = data.reduce((a, b) => a + b, 0);
        return new Chart(canvas, {
            type: 'pie',
            plugins: [pieOutlabelPlugin],
            data: {
                labels,
                datasets: [{ data, backgroundColor: PIE_COLORS.slice(0, rows.length), borderWidth: 1 }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { top: 35, right: 90, bottom: 25, left: 90 } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: ctx => {
                                const pct = total > 0 ? ((ctx.raw / total) * 100).toFixed(0) : 0;
                                return ' ' + ctx.label + ': ' + pct + '%';
                            }
                        }
                    },
                    pieOutlabel: { minPct: minPct || 1 }
                }
            }
        });
    }

    // Apply a cross-filter and refresh all charts via AJAX
    function applyFilter(dimension, value, label) {
        DashboardState.crossFilters = { dimension, value, label: label || String(value) };
        refreshDashboard();
    }

    function clearFilter() {
        DashboardState.crossFilters = {};
        refreshDashboard();
    }

    function updateFilterBadge() {
        const badge = document.getElementById('cf-badge');
        const lbl   = document.getElementById('cf-badge-label');
        if (!badge || !lbl) return;
        const cf = DashboardState.crossFilters;
        if (cf.dimension) {
            lbl.textContent = cf.label || cf.value;
            badge.style.display = 'inline-flex';
        } else {
            badge.style.display = 'none';
        }

        // Some charts are built from a data source that doesn't carry every dimension
        // (e.g. login events have no story language/type, story events have no device column).
        // Mark them so a cross-filter click that can't reach them doesn't look like a bug.
        const DIM_LABELS = { device: 'device', language: 'language', book_type: 'book type', activity: 'activity' };
        document.querySelectorAll('[data-cf-exempt]').forEach(panel => {
            const exempt = panel.dataset.cfExempt.split(',');
            // Web-sourced data (e.g. Language/Read it Your Way) already IS Desktop data by
            // definition elsewhere in this dashboard — clicking "Desktop" specifically doesn't
            // exclude anything from it. Only an actual mobile device value does.
            const isExempt = exempt.includes(cf.dimension)
                && !(cf.dimension === 'device' && cf.value === 'Desktop');
            panel.classList.toggle('cf-na', isExempt);
            const note = panel.querySelector('.panel-cf-note');
            if (note) note.textContent = isExempt ? `(not affected by ${DIM_LABELS[cf.dimension] || cf.dimension} filter)` : '';
        });

        // Stories Watched / Activities include mobile app plays, but the mobile app has no
        // language/book-type/activity detail to filter on — so those two KPIs quietly drop
        // back to web-only while such a filter is active. Say so, rather than looking short.
        // Stories only drops mobile for Activity filters; Activities drops it for all three
        const kpiNote = document.getElementById('kpi-mobile-note');
        if (kpiNote) {
            if (cf.dimension === 'activity') {
                kpiNote.style.display = 'block';
                kpiNote.textContent = `Stories Watched / Activities exclude mobile app plays while filtered by ${DIM_LABELS[cf.dimension]}`;
            } else if (cf.dimension === 'language' || cf.dimension === 'book_type') {
                kpiNote.style.display = 'block';
                kpiNote.textContent = `Activities exclude mobile app plays while filtered by ${DIM_LABELS[cf.dimension]}`;
            } else {
                kpiNote.style.display = 'none';
            }
        }
    }

    // Stories Watched is hidden entirely (not zeroed) when filtered by a specific activity
    function isActivityFiltered() {
        return DashboardState.crossFilters.dimension === 'activity';
    }

    // Refresh all charts via AJAX with current filters + cross-filter
    let _refreshTimer;
    function refreshDashboard() {
        clearTimeout(_refreshTimer);
        _refreshTimer = setTimeout(_doRefreshDashboard, 250);
    }

    // Build URLSearchParams from current DashboardState (filters + cross-filter)
    function buildDashParams() {
        const f  = DashboardState.filters;
        const cf = DashboardState.crossFilters;
        const p  = new URLSearchParams();

        p.set('setting', f.setting || 'last');
        p.set('value',   f.value   || 12);
        p.set('unit',    f.unit    || 'Months');
        if (f.library  && f.library  !== 'all') p.set('libname',  f.library);
        if (f.barcode  && f.barcode  !== 'all') p.set('barcode',  f.barcode);
        if (f.consort  && f.consort  !== 'all') p.set('consort',  f.consort);
        if (f.platform && f.platform !== 'all') p.set('platform', f.platform);
        if (f.date_from) p.set('date_from', f.date_from);
        if (f.date_to)   p.set('date_to',   f.date_to);
        // Sales-token session — carry it through to the AJAX endpoint and export URL too.
        if (f.lib_id && f.auth_token) {
            p.set('lib_id',     f.lib_id);
            p.set('auth_token', f.auth_token);
        }

        const dim = cf.dimension;
        if (dim === 'day')       p.set('cf_day',       cf.value);
        if (dim === 'week')      p.set('cf_week',      cf.value);
        if (dim === 'month')     p.set('cf_month',     cf.value);
        if (dim === 'quarter')   p.set('cf_quarter',   cf.value);
        if (dim === 'year')      p.set('cf_year',      cf.value);
        if (dim === 'weekday')   p.set('cf_weekday',   cf.value);
        if (dim === 'hour')      p.set('cf_hour',      cf.value);
        if (dim === 'language')  p.set('cf_language',  cf.value);
        if (dim === 'book_type') p.set('cf_book_type', cf.value);
        if (dim === 'activity')  p.set('cf_activity',  cf.value);
        if (dim === 'device')    p.set('cf_device',    cf.value);

        return p;
    }

    // Keep the parent frame's export URL in sync with current state
    function updateExportUrl() {
        const p = buildDashParams();
        p.set('print', '1');
        const url = EBO_ENDPOINTS + 'staff-usage-report/?' + p.toString();
        localExportUrl = url;
        if (window.parent !== window) {
            try { window.parent.__dashboardExportUrl = url; } catch(e) {}
        }
    }

    async function _doRefreshDashboard() {
        const overlay = document.getElementById('dash-overlay');
        if (overlay) overlay.style.display = 'flex';

        try {
            const r    = await fetch(EBO_ENDPOINTS + 'staff-dashboard-data/?' + buildDashParams().toString());
            const json = await r.json();
            if (json.success) {
                updateDashboard(json.data);
                updateFilterBadge();
                updateExportUrl();
            }
        } catch(e) {
            console.error('[Dashboard] AJAX refresh failed:', e);
        } finally {
            if (overlay) overlay.style.display = 'none';
        }
    }

    function updatePieChart(chart, rows) {
        if (!chart || !rows) return;
        chart.data.labels                         = rows.map(r => r.label);
        chart.data.datasets[0].data               = rows.map(r => +r.total);
        chart.data.datasets[0].backgroundColor    = PIE_COLORS.slice(0, rows.length);
        chart.update();
    }

    function updateDashboard(data) {
        // KPIs
        const kpis = data.kpis || {};
        const qs = s => document.querySelector(s);
        if (qs('.kpi-stories'))  qs('.kpi-stories').textContent  = (kpis.stories    || 0).toLocaleString();
        if (qs('.kpi-activity')) qs('.kpi-activity').textContent = (kpis.activities || 0).toLocaleString();
        if (qs('.kpi-logins'))   qs('.kpi-logins').textContent   = (kpis.logins     || 0).toLocaleString();

        // Logins chart
        if (CHARTS.logins) {
            const gran = periodGranularity(DashboardState.filters.unit);
            const rows = data.logins_month || [];
            CHARTS.logins._rawLabels         = rows.map(r => r.label);
            CHARTS.logins.data.labels        = CHARTS.logins._rawLabels.map(l => fmtPeriod(l, gran));
            CHARTS.logins.data.datasets[0].data = rows.map(r => +r.total);
            CHARTS.logins.update();
        }

        // Engagement chart
        if (CHARTS.engagement) {
            const gran    = periodGranularity(DashboardState.filters.unit);
            const stories = data.engagement?.stories    || [];
            const acts    = data.engagement?.activities || [];
            const allLbls = [...new Set([...stories.map(r=>r.label), ...acts.map(r=>r.label)])].sort();
            const stMap   = Object.fromEntries(stories.map(r => [r.label, +r.total]));
            const acMap   = Object.fromEntries(acts.map(r => [r.label, +r.total]));
            CHARTS.engagement._rawLabels            = allLbls;
            CHARTS.engagement.data.labels           = allLbls.map(l => fmtPeriod(l, gran));
            CHARTS.engagement.data.datasets[0].data = allLbls.map(l => stMap[l] || 0);
            CHARTS.engagement.data.datasets[1].data = allLbls.map(l => acMap[l] || 0);
            CHARTS.engagement.setDatasetVisibility(0, !isActivityFiltered());
            CHARTS.engagement.update();
        }

        // Weekday chart
        if (CHARTS.weekday) {
            const SEQ    = [2,3,4,5,6,7,1];
            const dayMap = Object.fromEntries((data.weekday||[]).map(r => [+r.sort_order, +r.total]));
            CHARTS.weekday.data.datasets[0].data = SEQ.map(n => dayMap[n] || 0);
            CHARTS.weekday.update();
        }

        // Hour chart
        if (CHARTS.hour) {
            const hourMap = Object.fromEntries((data.hour||[]).map(r => [+r.label, +r.total]));
            CHARTS.hour.data.datasets[0].data = Array.from({length: 24}, (_, h) => hourMap[h] || 0);
            CHARTS.hour.update();
        }

        // Pie charts
        updatePieChart(CHARTS.deviceType, data.device_type);
        updatePieChart(CHARTS.language,   data.language);
        updatePieChart(CHARTS.bookType,   data.book_type);
        updatePieChart(CHARTS.activity,   data.activity);
    }

    // Logins each Month
    (function() {
        const barTopLabels = {
            id: 'barTopLabels',
            afterDatasetsDraw(chart) {
                const { ctx, data } = chart;
                const meta = chart.getDatasetMeta(0);
                ctx.save();
                ctx.font = '8px Arial, sans-serif';
                ctx.fillStyle = '#555';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'bottom';
                meta.data.forEach((bar, i) => {
                    const val = data.datasets[0].data[i];
                    if (!val) return;
                    ctx.fillText(fmtK(val), bar.x, bar.y - 2);
                });
                ctx.restore();
            }
        };

        const loginsGran = periodGranularity(DashboardState.filters.unit);

        CHARTS.logins = new Chart(document.getElementById('chart-logins-month'), {
            type: 'bar',
            plugins: [barTopLabels],
            data: {
                labels: DASH.logins_month.map(r => fmtPeriod(r.label, loginsGran)),
                datasets: [{
                    data: DASH.logins_month.map(r => +r.total),
                    backgroundColor: '#8B5CF6',
                    borderRadius: 2,
                    barPercentage: 0.7,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { top: 14 } },
                interaction: { mode: 'index', intersect: false },
                onClick(evt, elements) {
                    if (!elements.length) return;
                    const raw = CHARTS.logins._rawLabels?.[elements[0].index];
                    if (raw == null) return;
                    const gran = periodGranularity(DashboardState.filters.unit);
                    applyFilter(gran, raw, fmtPeriod(raw, gran));
                },
                onHover(evt, elements) { evt.native.target.style.cursor = elements.length ? 'pointer' : 'default'; },
                plugins: { legend: { display: false }, datalabels: { display: false } },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { size: 9 }, maxRotation: 45 } },
                    y: { grid: { display: false }, ticks: { font: { size: 9 }, callback: fmtK } }
                }
            }
        });
        CHARTS.logins._rawLabels = DASH.logins_month.map(r => r.label);
    })();

    // Engagement each Month
    (function() {
        const allLabels = [...new Set([
            ...DASH.engagement.stories.map(r => r.label),
            ...DASH.engagement.activities.map(r => r.label)
        ])].sort();
        const storyMap = Object.fromEntries(DASH.engagement.stories.map(r => [r.label, +r.total]));
        const actMap   = Object.fromEntries(DASH.engagement.activities.map(r => [r.label, +r.total]));

        const fmtKR = v => v >= 1000 ? Math.round(v / 1000) + 'K' : v; // rounded, no decimals
        const stackedLabelsPlugin = {
            id: 'stackedLabels',
            afterDatasetsDraw(chart) {
                const { ctx } = chart;
                ctx.save();
                ctx.font = 'bold 8px Arial, sans-serif';
                ctx.fillStyle = '#fff';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                chart.data.datasets.forEach((dataset, di) => {
                    const meta = chart.getDatasetMeta(di);
                    if (meta.hidden) return;
                    meta.data.forEach((bar, i) => {
                        const value = dataset.data[i];
                        if (!value) return;
                        const segH = Math.abs(bar.base - bar.y);
                        if (segH < 20) return;
                        ctx.fillText(fmtKR(value), bar.x, (bar.y + bar.base) / 2);
                    });
                });
                ctx.restore();
            }
        };

        const engagementGran = periodGranularity(DashboardState.filters.unit);

        CHARTS.engagement = new Chart(document.getElementById('chart-engagement'), {
            type: 'bar',
            plugins: [stackedLabelsPlugin],
            data: {
                labels: allLabels.map(l => fmtPeriod(l, engagementGran)),
                datasets: [
                    {
                        label: 'Stories Watched',
                        data: allLabels.map(l => storyMap[l] || 0),
                        backgroundColor: '#4CAF70',
                        barPercentage: 0.8,
                    },
                    {
                        label: 'Activities',
                        data: allLabels.map(l => actMap[l] || 0),
                        backgroundColor: '#9966CC',
                        borderRadius: 2, barPercentage: 0.8,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                onClick(evt, elements) {
                    if (!elements.length) return;
                    const raw = CHARTS.engagement._rawLabels?.[elements[0].index];
                    if (raw == null) return;
                    const gran = periodGranularity(DashboardState.filters.unit);
                    applyFilter(gran, raw, fmtPeriod(raw, gran));
                },
                onHover(evt, elements) { evt.native.target.style.cursor = elements.length ? 'pointer' : 'default'; },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            font: { size: 10 }, boxWidth: 12,
                            // Drop the "Stories Watched" legend entry entirely while activity-filtered
                            filter: legendItem => !(legendItem.datasetIndex === 0 && isActivityFiltered())
                        }
                    },
                    datalabels: { display: false }
                },
                scales: {
                    x: { stacked: true, grid: { display: false }, ticks: { font: { size: 9 }, maxRotation: 45 } },
                    y: { stacked: true, grid: { display: false }, ticks: { font: { size: 9 }, callback: fmtK } }
                }
            }
        });
        CHARTS.engagement._rawLabels = [...allLabels];
        CHARTS.engagement.setDatasetVisibility(0, !isActivityFiltered());
        CHARTS.engagement.update();
    })();

    // Usage by Week Day
    // DAYOFWEEK(): 1=Sun, 2=Mon, 3=Tue, 4=Wed, 5=Thu, 6=Fri, 7=Sat
    (function() {
        const ORDER  = {1:'Sun',2:'Mon',3:'Tue',4:'Wed',5:'Thu',6:'Fri',7:'Sat'};
        const SEQ    = [2,3,4,5,6,7,1]; // Mon → Sun
        const dayMap = Object.fromEntries((DASH.weekday || []).map(r => [+r.sort_order, +r.total]));
        const weekdayBarLabels = {
            id: 'weekdayBarLabels',
            afterDatasetsDraw(chart) {
                const { ctx, data } = chart;
                const meta = chart.getDatasetMeta(0);
                ctx.save();
                ctx.font = '9px Arial, sans-serif';
                ctx.fillStyle = '#444';
                ctx.textBaseline = 'middle';
                ctx.textAlign = 'left';
                meta.data.forEach((bar, i) => {
                    const val = data.datasets[0].data[i];
                    ctx.fillText(fmtK(val), bar.x + 4, bar.y);
                });
                ctx.restore();
            }
        };

        CHARTS.weekday = new Chart(document.getElementById('chart-weekday'), {
            type: 'bar',
            plugins: [weekdayBarLabels],
            data: {
                labels: SEQ.map(n => ORDER[n]),
                datasets: [{
                    data: SEQ.map(n => dayMap[n] || 0),
                    backgroundColor: '#E05B4B',
                    borderRadius: 2, barPercentage: 0.7,
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { right: 32 } },
                interaction: { mode: 'index', intersect: false },
                onClick(evt, elements) {
                    if (!elements.length) return;
                    const dayNum = CHARTS.weekday._seq?.[elements[0].index];
                    if (dayNum) applyFilter('weekday', dayNum, ORDER[dayNum]);
                },
                onHover(evt, elements) { evt.native.target.style.cursor = elements.length ? 'pointer' : 'default'; },
                plugins: { legend: { display: false }, datalabels: { display: false } },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { size: 9 }, callback: fmtK } },
                    y: { grid: { display: false }, ticks: { font: { size: 10 } } }
                }
            }
        });
        CHARTS.weekday._seq = [...SEQ];
    })();

    // Usage by Hour of Day
    (function() {
        const hourMap = Object.fromEntries(DASH.hour.map(r => [+r.label, +r.total]));
        const hourTot = Object.values(hourMap).reduce((a, b) => a + b, 0);
        const hLabels = ['12am','1am','2am','3am','4am','5am','6am','7am','8am','9am','10am','11am',
                         '12pm','1pm','2pm','3pm','4pm','5pm','6pm','7pm','8pm','9pm','10pm','11pm'];

        const crosshairPlugin = {
            id: 'hourCrosshair',
            afterDraw(chart) {
                const values = chart.data.datasets[0].data;
                const total  = values.reduce((a, b) => a + b, 0);
                if (!total) return;
                const { ctx, chartArea } = chart;
                const meta = chart.getDatasetMeta(0);
                const maxVal = Math.max(...values);

                // Draw static percentage labels at local peaks, valleys, first, last
                const toLabel = new Set([0, values.length - 1]);
                for (let i = 1; i < values.length - 1; i++) {
                    if (values[i] >= values[i-1] && values[i] >= values[i+1]) toLabel.add(i);
                    if (values[i] <= values[i-1] && values[i] <= values[i+1]) toLabel.add(i);
                }
                ctx.save();
                ctx.font = '9px Arial, sans-serif';
                ctx.fillStyle = '#555';
                ctx.textAlign = 'center';
                toLabel.forEach(i => {
                    const pct = Math.round(values[i] / total * 100);
                    if (pct === 0) return;
                    const el = meta.data[i];
                    // Low points: label above; high points: label below (inside the fill)
                    const isHigh = values[i] > maxVal * 0.35;
                    ctx.textBaseline = isHigh ? 'top' : 'bottom';
                    ctx.fillText(pct + '%', el.x, el.y + (isHigh ? 4 : -4));
                });
                ctx.restore();

                // Draw crosshair on hover
                if (!chart.tooltip._active || !chart.tooltip._active.length) return;
                const x = chart.tooltip._active[0].element.x;
                ctx.save();
                ctx.beginPath();
                ctx.moveTo(x, chartArea.top);
                ctx.lineTo(x, chartArea.bottom);
                ctx.lineWidth = 1;
                ctx.strokeStyle = 'rgba(91, 173, 111, 0.8)';
                ctx.setLineDash([4, 4]);
                ctx.stroke();
                ctx.restore();
            }
        };

        CHARTS.hour = new Chart(document.getElementById('chart-hour'), {
            type: 'line',
            plugins: [crosshairPlugin],
            data: {
                labels: hLabels,
                datasets: [{
                    data: Array.from({length: 24}, (_, h) => hourMap[h] || 0),
                    backgroundColor: 'rgba(91, 185, 130, 0.3)',
                    borderColor: '#5BAD6F',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 0,
                    pointHoverRadius: 5,
                    pointHoverBackgroundColor: '#5BAD6F',
                    pointHoverBorderColor: '#fff',
                    pointHoverBorderWidth: 2,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                onClick(evt, elements) {
                    if (!elements.length) return;
                    const h = elements[0].index;
                    applyFilter('hour', h, hLabels[h]);
                },
                onHover(evt, elements) { evt.native.target.style.cursor = elements.length ? 'pointer' : 'default'; },
                plugins: {
                    legend: { display: false },
                    datalabels: { display: false },
                    tooltip: {
                        callbacks: {
                            title: ctx => ctx[0].label,
                            label: ctx => {
                                const pct = hourTot > 0 ? ((ctx.raw / hourTot) * 100).toFixed(1) : 0;
                                return '  ' + fmtK(ctx.raw) + ' sessions (' + pct + '%)';
                            }
                        }
                    }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { size: 8 }, maxRotation: 0, maxTicksLimit: 8 } },
                    y: { display: false }
                }
            }
        });
    })();

    // Pie charts
    CHARTS.deviceType = pieChart('chart-device-type', DASH.device_type, 'right');
    if (CHARTS.deviceType) {
        CHARTS.deviceType.options.onClick = (evt, active) => {
            if (!active.length) return;
            const label = CHARTS.deviceType.data.labels[active[0].index];
            applyFilter('device', label, 'Device: ' + label);
        };
        CHARTS.deviceType.options.onHover = (evt, active) => { evt.native.target.style.cursor = active.length ? 'pointer' : 'default'; };
        CHARTS.deviceType.update();
    }

    (function() {
        if (!DASH.language || !DASH.language.length) return;
        const labels = DASH.language.map(r => r.label);
        const data   = DASH.language.map(r => +r.total);
        const total  = data.reduce((a, b) => a + b, 0);
        CHARTS.language = new Chart(document.getElementById('chart-language'), {
            type: 'pie',
            plugins: [pieOutlabelPlugin],
            data: {
                labels,
                datasets: [{ data, backgroundColor: PIE_COLORS.slice(0, labels.length), borderWidth: 1 }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { top: 35, right: 90, bottom: 25, left: 90 } },
                onClick(evt, active) {
                    if (!active.length) return;
                    const label = CHARTS.language.data.labels[active[0].index];
                    applyFilter('language', label, 'Language: ' + label);
                },
                onHover(evt, active) { evt.native.target.style.cursor = active.length ? 'pointer' : 'default'; },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: ctx => {
                                const pct = total > 0 ? ((ctx.raw / total) * 100).toFixed(0) : 0;
                                return ' ' + ctx.label + ': ' + pct + '%';
                            }
                        }
                    },
                    pieOutlabel: { minPct: 1 }
                }
            }
        });
    })();

    CHARTS.bookType = pieChart('chart-book-type', DASH.book_type, 'right');
    if (CHARTS.bookType) {
        CHARTS.bookType.options.onClick = (evt, active) => {
            if (!active.length) return;
            const label = CHARTS.bookType.data.labels[active[0].index];
            applyFilter('book_type', label, 'Book Type: ' + label);
        };
        CHARTS.bookType.options.onHover = (evt, active) => { evt.native.target.style.cursor = active.length ? 'pointer' : 'default'; };
        CHARTS.bookType.update();
    }

    CHARTS.activity = pieChart('chart-activity', DASH.activity, 'right');
    if (CHARTS.activity) {
        CHARTS.activity.options.onClick = (evt, active) => {
            if (!active.length) return;
            const label = CHARTS.activity.data.labels[active[0].index];
            applyFilter('activity', label, 'Activity: ' + label);
        };
        CHARTS.activity.options.onHover = (evt, active) => { evt.native.target.style.cursor = active.length ? 'pointer' : 'default'; };
        CHARTS.activity.update();
    }

    // Show overlay then submit
    function submitWithLoading() {
        document.getElementById('dash-overlay').style.display = 'flex';
        document.getElementById('dash-filters').submit();
    }

    // Visual state: show whichever range section is active, hide the other
    function updateRangeState(forceCustom) {
        const hasCustom = forceCustom ?? !!(document.getElementById('f-date-from').value && document.getElementById('f-date-to').value);
        document.getElementById('f-rel-section').classList.toggle('f-range-active',   !hasCustom);
        document.getElementById('f-rel-section').classList.toggle('f-range-inactive',  hasCustom);
        document.getElementById('f-custom-section').classList.toggle('f-range-active',   hasCustom);
        document.getElementById('f-custom-section').classList.toggle('f-range-inactive', !hasCustom);
        document.getElementById('f-toggle-fixed').classList.toggle('f-toggle-active',  !hasCustom);
        document.getElementById('f-toggle-custom').classList.toggle('f-toggle-active', hasCustom);
    }
    updateRangeState();

    // Explicit Fixed/Custom toggle so both modes are visibly discoverable, not just implied
    // by whether the custom date fields happen to be filled in.
    document.getElementById('f-toggle-fixed').addEventListener('click', () => {
        if (document.getElementById('f-date-from').value || document.getElementById('f-date-to').value) {
            // Deliberate mode switch — submits right away rather than waiting on the Apply button
            clearCustomDates();
            submitWithLoading();
        } else {
            updateRangeState(false); // already empty, just make the visual state explicit
        }
    });
    document.getElementById('f-toggle-custom').addEventListener('click', () => {
        updateRangeState(true);
        document.getElementById('f-date-from').focus();
    });

    // Guardrail so a large "value" doesn't produce hundreds of unreadable bars — mirrors
    // ebo_reporting_clamp_value() server-side; this just gives instant feedback before submit.
    const PERIOD_CAPS = { Days: 31, Weeks: 26, Months: 24, Quarters: 12, Years: 10 };
    function clampValueForUnit() {
        const unitEl  = document.getElementById('f-unit');
        const valueEl = document.getElementById('f-value');
        if (!unitEl || !valueEl) return;
        const cap = PERIOD_CAPS[unitEl.value.replace(' (Calendar)', '')];
        if (cap && +valueEl.value > cap) valueEl.value = cap;
    }

    // Changing a relative dropdown/value clears custom dates; batched into the Apply button
    function clearCustomDates() {
        clampValueForUnit();
        document.getElementById('f-date-from').value = '';
        document.getElementById('f-date-to').value   = '';
    }
    document.querySelectorAll('#dash-filters select').forEach(el => {
        el.addEventListener('change', clearCustomDates);
    });
    const fValue = document.getElementById('f-value');
    if (fValue) fValue.addEventListener('change', clearCustomDates);

    // Shared multi-select combo component
    document.querySelectorAll('.f-combo').forEach(function (combo) {
        const btn    = combo.querySelector('.f-combo-btn');
        const panel  = combo.querySelector('.f-combo-panel');
        // A locked combo (e.g. the library selector for a staff/sales-token session) renders
        // without a panel at all — skip it rather than let a null-reference error here abort
        // the whole forEach and leave every later combo (barcode, consort) unwired.
        if (!panel) return;
        const search = combo.querySelector('.f-combo-search');
        const list   = combo.querySelector('.f-combo-list');
        const hidden = combo.querySelector('input[type="hidden"]');
        const label  = combo.querySelector('.f-combo-label');
        const placeholder = btn.dataset.placeholder || 'All';

        function getChecked() {
            return Array.from(list.querySelectorAll('.f-combo-cb:checked'))
                .map(cb => cb.value).filter(v => v !== 'all');
        }

        function syncHiddenAndLabel() {
            const checked = getChecked();
            hidden.value = checked.length ? checked.join(',') : 'all';
            label.textContent = checked.length === 0 ? placeholder
                : checked.length === 1 ? checked[0]
                : checked.length + ' selected';
            // Programmatic .value assignment fires no native event — dispatch one for Apply
            hidden.dispatchEvent(new Event('change'));
        }

        function filterList(q) {
            list.querySelectorAll('li').forEach(function (li) {
                li.style.display = (!q || li.textContent.toLowerCase().includes(q.toLowerCase())) ? '' : 'none';
            });
        }

        // Rebuilds the option list (used when Library/Barcode/Consort get rescoped to each
        // other selection), keeping any still-valid checked options and falling back to All
        function refreshOptions(options) {
            const previouslyChecked = new Set(getChecked());
            Array.from(list.querySelectorAll('li')).forEach(function (li) {
                const cb = li.querySelector('.f-combo-cb');
                if (cb && cb.value !== 'all') li.remove();
            });
            options.forEach(function (opt) {
                const li = document.createElement('li');
                const optLabel = document.createElement('label');
                optLabel.className = 'f-combo-option';
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.className = 'f-combo-cb';
                cb.value = opt;
                cb.checked = previouslyChecked.has(opt);
                optLabel.appendChild(cb);
                optLabel.appendChild(document.createTextNode(opt));
                li.appendChild(optLabel);
                list.appendChild(li);
            });
            if (getChecked().length === 0) {
                const allCb = list.querySelector('.f-combo-cb[value="all"]');
                if (allCb) allCb.checked = true;
            }
            syncHiddenAndLabel();
        }
        combo._refreshOptions = refreshOptions;

        // All stays first; everything else re-sorts checked-first on reopen
        function reorderSelectedToTop() {
            const items = Array.from(list.querySelectorAll('li')).filter(function (li) {
                const cb = li.querySelector('.f-combo-cb');
                return cb && cb.value !== 'all';
            });
            items.sort(function (a, b) {
                const aChecked = a.querySelector('.f-combo-cb').checked;
                const bChecked = b.querySelector('.f-combo-cb').checked;
                return (bChecked ? 1 : 0) - (aChecked ? 1 : 0);
            });
            items.forEach(function (li) { list.appendChild(li); });
        }

        function openPanel() {
            // Route through each other open combo own closeCombo, not just stripping the class
            document.querySelectorAll('.f-combo-panel.open').forEach(function (p) {
                if (p === panel) return;
                const otherCombo = p.closest('.f-combo');
                if (otherCombo && otherCombo._closeCombo) otherCombo._closeCombo();
                else p.classList.remove('open');
            });
            reorderSelectedToTop();
            panel.classList.add('open');
            search.value = '';
            filterList('');
            search.focus();
        }

        // Closing no longer submits immediately — the Apply button batches everything on click
        function closeCombo() {
            const wasOpen = panel.classList.contains('open');
            panel.classList.remove('open');
            // A pending Library value rescopes Barcode/Consort; a pending Consort value
            // rescopes Library/Barcode the other way (see rescopeFilterOptions).
            if (wasOpen && (combo.id === 'combo-library' || combo.id === 'combo-consort')) rescopeFilterOptions();
        }
        combo._closeCombo = closeCombo;

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            panel.classList.contains('open') ? closeCombo() : openPanel();
        });

        search.addEventListener('input', function () { filterList(this.value); });
        search.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeCombo(); });

        list.addEventListener('change', function (e) {
            const cb = e.target;
            if (!cb.classList.contains('f-combo-cb')) return;
            if (cb.value === 'all') {
                list.querySelectorAll('.f-combo-cb').forEach(c => { c.checked = c.value === 'all'; });
            } else {
                const allCb = list.querySelector('.f-combo-cb[value="all"]');
                if (allCb) allCb.checked = false;
            }
            syncHiddenAndLabel();
        });

        document.addEventListener('click', function (e) {
            if (!combo.contains(e.target) && panel.classList.contains('open')) closeCombo();
        });
    });

    // Re-scopes Library/Barcode/Consort options to whichever of Library or Consort has a
    // pending (not-yet-submitted) selection — Library takes precedence when both are set,
    // matching the actual filter priority (Barcode > Library > Consort).
    function rescopeFilterOptions() {
        const libCombo     = document.getElementById('combo-library');
        const consortCombo = document.getElementById('combo-consort');
        const libHidden     = libCombo ? libCombo.querySelector('input[type="hidden"]') : null;
        const consortHidden = consortCombo ? consortCombo.querySelector('input[type="hidden"]') : null;
        const params = new URLSearchParams();
        params.set('libname', libHidden ? libHidden.value : 'all');
        params.set('consort', consortHidden ? consortHidden.value : 'all');
        const libIdEl = document.querySelector('#dash-filters [name="lib_id"]');
        const tokenEl = document.querySelector('#dash-filters [name="auth_token"]');
        if (libIdEl) params.set('lib_id', libIdEl.value);
        if (tokenEl) params.set('auth_token', tokenEl.value);

        fetch(EBO_ENDPOINTS + 'staff-filter-options/?' + params.toString())
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) return;
                const barcodeCombo = document.getElementById('combo-barcode');
                if (libCombo && libCombo._refreshOptions) libCombo._refreshOptions(res.data.libraries || []);
                if (barcodeCombo && barcodeCombo._refreshOptions) barcodeCombo._refreshOptions(res.data.barcodes || []);
                if (consortCombo && consortCombo._refreshOptions) consortCombo._refreshOptions(res.data.consorts || []);
            })
            .catch(function () { /* leave existing options as-is if the request fails */ });
    }

    // One shared Apply button colors in once anything relevant differs from page-load values,
    // batching it into a single submit. Relevant depends on Fixed vs Custom mode.
    (function () {
        const goBtn = document.getElementById('f-go');
        if (!goBtn) return;

        const allFields = ['unit', 'value', 'date_from', 'date_to', 'libname', 'barcode', 'consort']
            .map(name => document.querySelector('#dash-filters [name="' + name + '"]'))
            .filter(Boolean);
        const loadedValues = new Map(allFields.map(el => [el, el.value]));

        function currentMode() {
            return document.getElementById('f-toggle-custom').classList.contains('f-toggle-active') ? 'custom' : 'fixed';
        }
        function relevantFields() {
            const names = (currentMode() === 'custom' ? ['date_from', 'date_to'] : ['unit', 'value'])
                .concat(['libname', 'barcode', 'consort']);
            return allFields.filter(el => names.includes(el.name));
        }
        function updateGoState() {
            goBtn.disabled = !relevantFields().some(el => el.value !== loadedValues.get(el));
        }

        allFields.forEach(el => el.addEventListener('change', updateGoState));
        document.getElementById('f-toggle-fixed').addEventListener('click', updateGoState);
        document.getElementById('f-toggle-custom').addEventListener('click', updateGoState);
        goBtn.addEventListener('click', submitWithLoading);
    })();

    // Export to CSV — reuses buildDashParams() so it reflects current filters; the endpoint
    // returns the file directly, no CSV building in JS.
    (function () {
        const openBtn    = document.getElementById('csv-export-open');
        const overlay    = document.getElementById('csv-export-overlay');
        const selectAll  = document.getElementById('csv-select-all');
        const chartCbs   = document.querySelectorAll('.csv-chart-cb');
        const confirmBtn = document.getElementById('csv-export-confirm');
        if (!openBtn || !overlay) return;

        function closeCsvModal() { overlay.classList.remove('open'); }

        openBtn.addEventListener('click', () => overlay.classList.add('open'));
        document.getElementById('csv-export-cancel').addEventListener('click', closeCsvModal);
        document.getElementById('csv-export-cancel-x').addEventListener('click', closeCsvModal);
        overlay.addEventListener('click', function (e) { if (e.target === overlay) closeCsvModal(); });

        selectAll.addEventListener('change', function () {
            chartCbs.forEach(cb => { cb.checked = selectAll.checked; });
        });
        chartCbs.forEach(cb => {
            cb.addEventListener('change', function () {
                selectAll.checked = Array.from(chartCbs).every(c => c.checked);
            });
        });

        confirmBtn.addEventListener('click', function () {
            const selected = Array.from(chartCbs).filter(cb => cb.checked).map(cb => cb.value);
            if (!selected.length) return;
            const p = buildDashParams();
            p.set('charts', selected.join(','));
            window.location.href = EBO_ENDPOINTS + 'staff-export-csv/?' + p.toString();
            closeCsvModal();
        });
    })();

    // Export to PDF — opens the same print-mode URL the sidebar Export to PDF link opens
    // (kept in sync by updateExportUrl), but self-contained so it works whether this page is
    // embedded in the library iframe or loaded standalone.
    (function () {
        const btn = document.getElementById('pdf-export-open');
        if (!btn) return;
        btn.addEventListener('click', () => window.open(localExportUrl, '_blank'));
    })();

    // Push current URL to parent frame so the export button always gets the live filtered URL
    if (window.parent !== window) {
        try { window.parent.__dashboardCurrentUrl = window.location.href; } catch (e) {}
    }

    </script>

    <?php /* Separate script block so chart-init errors can't prevent auto-print from running */ ?>
    <script>
    (function () {
        if (new URLSearchParams(location.search).get('print') !== '1') return;

        var overlay = document.getElementById('dash-overlay');
        if (overlay) {
            var msg = overlay.querySelector('p');
            if (msg) msg.textContent = 'Preparing PDF…';
            overlay.style.display = 'flex';
        }

        function fillCanvasBackgrounds() {
            document.querySelectorAll('canvas').forEach(function (canvas) {
                var ctx = canvas.getContext('2d');
                if (!ctx) return;
                ctx.save();
                ctx.globalCompositeOperation = 'destination-over';
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.restore();
            });
        }

        window.addEventListener('beforeprint', fillCanvasBackgrounds);

        // Charts are built synchronously earlier in the page (with animations disabled above),
        // so by the time this runs they're already drawn — this just waits a couple of paint
        // cycles for the browser to actually composite the canvases, plus a small safety
        // margin. Was a flat 3.5s wait; that's most of the "up to 10 seconds" load-time
        // complaint, on top of however long the data query itself took.
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                setTimeout(function () {
                    if (overlay) overlay.style.display = 'none';
                    fillCanvasBackgrounds();
                    window.print();
                    setTimeout(function () { window.close(); }, 2000);
                }, 300);
            });
        });
    })();
    </script>
</body>
</html>
