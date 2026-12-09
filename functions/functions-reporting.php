<?php

/**
 * ----------------------------------------------------------------
 * Functions for staff usage reporting (staff usage dashboard).
 * Ported from lote4kids-child/functions/functions-reporting.php and adapted
 * for EBO:
 *   - the legacy (zxx_) database merge is dropped — EBO has no legacy data
 *   - feature flags dropped (EBO convention)
 *   - "consort" maps to a library's region (library_group_region -> the
 *     region_name column) since EBO has no consortium concept
 *   - book-type buckets reflect EBO book types (flipbook / read_along / …)
 *
 * Alert codes (same as lote4kids): 900 = web login, 1062 = story view,
 * 1060 = activity completed. Mobile events (800/8062/8060) live in
 * wp_mobile_activity, which is currently empty on EBO, so mobile panels stay
 * empty until the app logs there.
 * ----------------------------------------------------------------
 */

function ebo_dash_log($msg) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log($msg);
    }
}

/**
 * Library list used by the reporting scope/filters. Each entry carries the
 * title, its barcode prefixes and its group_name (region on EBO). Cached 24h.
 */
function ebo_reporting_libraries() {

    $cache_key = 'ebo_reporting_libraries';
    if (!isset($_GET['purge-cache'])) {
        $cached = get_transient($cache_key);
        if ($cached !== false) { return $cached; }
    }

    $ids = get_posts([
        'post_type'      => 'library',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'title',
        'order'          => 'ASC',
    ]);

    $libs = [];
    foreach ($ids as $id) {
        $barcodes = [];
        if (have_rows('library_barcodes', $id)) {
            while (have_rows('library_barcodes', $id)) { the_row();
                $barcodes[] = ['barcode_prefix' => get_sub_field('barcode_prefix')];
            }
        }
        $libs[] = [
            'title'      => get_the_title($id),
            'barcode'    => $barcodes,
            'group_name' => get_field('library_group_region', $id), // region acts as the "consort"
        ];
    }

    set_transient($cache_key, $libs, 24 * HOUR_IN_SECONDS);
    return $libs;
}

// Build the SQL LIKE filter for a library (by title) from its barcode prefixes.
function ebo_getLibraryBarcodeFilter($libraryName, $libraries) {
    global $wpdb;

    $prefixes = [];
    foreach ($libraries as $lib) {
        if (strcasecmp(trim($lib['title']), trim($libraryName)) === 0) {
            if (!empty($lib['barcode'])) {
                foreach ($lib['barcode'] as $b) {
                    if (!empty($b['barcode_prefix'])) { $prefixes[] = $b['barcode_prefix']; }
                }
            }
            break;
        }
    }

    if (empty($prefixes)) { return null; }

    $conditions = [];
    $values     = [];
    foreach ($prefixes as $prefix) {
        $conditions[] = "barcode LIKE %s";
        $values[]     = $wpdb->esc_like($prefix) . '%';
    }

    return ['sql' => '(' . implode(' OR ', $conditions) . ')', 'values' => $values];
}

// Consort filter — on EBO the "consort" is the library region, matched against
// the activity table's region_name column.
function ebo_getConsortFilter($consort, $libraries) {

    if (empty($consort) || $consort === 'all') { return null; }

    $validGroups = [];
    foreach ($libraries as $lib) {
        if (!empty($lib['group_name'])) { $validGroups[] = $lib['group_name']; }
    }
    $validGroups = array_unique($validGroups);

    if (!in_array($consort, $validGroups, true)) { return null; }

    return ['sql' => "region_name = %s", 'values' => [$consort]];
}

/**
 * Generate a [start, end] date range (Y-m-d H:i:s) from value/unit/setting.
 * Supports rolling and " (Calendar)" variants. Ported verbatim from lote4kids.
 */
function ebo_generate_date_range($value, $unit, $setting) {

    $now        = new DateTime();
    $isCalendar = str_contains($unit, 'Calendar');

    if ($unit === 'Quarters') { $value = $value * 3; $unit = 'Months'; }

    $unitMap  = ['Days' => 'day', 'Weeks' => 'week', 'Months' => 'month', 'Years' => 'year'];
    $baseUnit = str_replace(' (Calendar)', '', $unit);

    if (!isset($unitMap[$baseUnit])) { throw new Exception('Invalid unit'); }
    $phpUnit = $unitMap[$baseUnit];

    if (!$isCalendar) {
        if ($setting === 'last') {
            $start = (clone $now)->modify("-{$value} {$phpUnit}");
            $end   = $now;
        } elseif ($setting === 'this') {
            $start = (clone $now)->modify("first day of this {$phpUnit}");
            $end   = $now;
        } elseif ($setting === 'next') {
            $start = $now;
            $end   = (clone $now)->modify("+{$value} {$phpUnit}");
        } else {
            throw new Exception('Invalid setting');
        }
    } else {
        if ($setting === 'last') {
            $end   = new DateTime("last day of previous {$phpUnit}");
            $start = (clone $end)->modify("-" . ($value - 1) . " {$phpUnit}")->modify("first day of this {$phpUnit}");
        } elseif ($setting === 'this') {
            $start = new DateTime("first day of this {$phpUnit}");
            $end   = new DateTime("last day of this {$phpUnit}");
        } elseif ($setting === 'next') {
            $start = new DateTime("first day of next {$phpUnit}");
            $end   = (clone $start)->modify("+{$value} {$phpUnit}")->modify("last day of this {$phpUnit}");
        } else {
            throw new Exception('Invalid setting');
        }
    }

    return [$start->format('Y-m-d 00:00:00'), $end->format('Y-m-d 23:59:59')];
}

// Shared scope SQL builder — handles comma-separated multi-values for barcode/library/consort.
// Returns ['sql'=>..., 'values'=>[...]], null (no scope = all data), or false (invalid/no match).
function ebo_reporting_scope_sql($params, $libraries) {

    $barcodes  = $params['barcode'] !== 'all' ? array_values(array_filter(array_map('trim', explode(',', $params['barcode'])))) : [];
    $lib_names = $params['library'] !== 'all' ? array_values(array_filter(array_map('trim', explode(',', $params['library'])))) : [];
    $consorts  = $params['consort'] !== 'all' ? array_values(array_filter(array_map('trim', explode(',', $params['consort'])))) : [];

    if (!empty($barcodes)) {
        $placeholders = implode(',', array_fill(0, count($barcodes), '%s'));
        return ['sql' => "barcode IN ($placeholders)", 'values' => $barcodes];
    }

    if (!empty($lib_names)) {
        $conditions = [];
        $values     = [];
        foreach ($lib_names as $libName) {
            $filter = ebo_getLibraryBarcodeFilter($libName, $libraries);
            if ($filter) { $conditions[] = $filter['sql']; $values = array_merge($values, $filter['values']); }
        }
        if (empty($conditions)) return false;
        return ['sql' => '(' . implode(' OR ', $conditions) . ')', 'values' => $values];
    }

    if (!empty($consorts)) {
        $conditions = [];
        $values     = [];
        foreach ($consorts as $consortName) {
            $filter = ebo_getConsortFilter($consortName, $libraries);
            if ($filter) { $conditions[] = $filter['sql']; $values = array_merge($values, $filter['values']); }
        }
        if (empty($conditions)) return false;
        return ['sql' => '(' . implode(' OR ', $conditions) . ')', 'values' => $values];
    }

    return null;
}

// Build base WHERE filters for date + scope only (no alert_code). Used by
// multi-series queries that specify their own codes.
function ebo_reporting_base_filters($params) {

    static $memo = [];
    $memo_key = md5(serialize($params));
    if (isset($memo[$memo_key])) return $memo[$memo_key];

    $libraries = ebo_reporting_libraries();
    $where     = [];
    $values    = [];

    if (!empty($params['date_from']) && !empty($params['date_to']) &&
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $params['date_from']) &&
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $params['date_to'])) {
        $range = [$params['date_from'] . ' 00:00:00', $params['date_to'] . ' 23:59:59'];
    } else {
        $range = ebo_generate_date_range($params['value'], $params['unit'], $params['setting']);
    }

    if (empty($range) || count($range) < 2) { return false; }

    [$start, $end] = $range;
    $where[]  = 'time BETWEEN %s AND %s';
    $values[] = $start;
    $values[] = $end;

    $scope = ebo_reporting_scope_sql($params, $libraries);
    if ($scope === false) return false;
    if ($scope !== null) {
        $where[] = $scope['sql'];
        $values  = array_merge($values, $scope['values']);
    }

    // Time-based cross-filters (safe for all tables including mobile_activity)
    if (!empty($params['cf_day'])) {
        $where[]  = "DATE_FORMAT(time, '%%Y-%%m-%%d') = %s";
        $values[] = $params['cf_day'];
    }
    if (!empty($params['cf_week'])) {
        $where[]  = "DATE_FORMAT(time, '%%x-%%v') = %s";
        $values[] = $params['cf_week'];
    }
    if (!empty($params['cf_month'])) {
        $where[]  = "DATE_FORMAT(time, '%%Y-%%m') = %s";
        $values[] = $params['cf_month'];
    }
    if (!empty($params['cf_quarter'])) {
        $where[]  = "CONCAT(YEAR(time), '-Q', QUARTER(time)) = %s";
        $values[] = $params['cf_quarter'];
    }
    if (!empty($params['cf_year'])) {
        $where[]  = "DATE_FORMAT(time, '%%Y') = %s";
        $values[] = $params['cf_year'];
    }
    if (!empty($params['cf_weekday'])) {
        $where[]  = 'DAYOFWEEK(time) = %d';
        $values[] = intval($params['cf_weekday']);
    }
    if (isset($params['cf_hour']) && $params['cf_hour'] >= 0) {
        $where[]  = 'HOUR(time) = %d';
        $values[] = intval($params['cf_hour']);
    }

    // JSON attribute cross-filters — keyed by dimension so callers can selectively apply them.
    // Must NOT be used on tables without a `data` JSON column (e.g. mobile_activity).
    // Stories (1062): $.Language, $.Type   Activities (1060): $."Activity Name"
    $lang_cond = ['where' => '', 'values' => []];
    $bt_cond   = ['where' => '', 'values' => []];
    $act_cond  = ['where' => '', 'values' => []];

    // cf_language is the COLLECTION dimension in EBO. A clicked slice carries a
    // collection display title, which is narrowed to the books of every
    // collection using that title (i.e. both regional twins) —
    // see ebo_reporting_collection_filter_sql().
    if (!empty($params['cf_language'])) {
        $lang_cond = ebo_reporting_collection_filter_sql($params['cf_language']);
    }

    // Book type cross-filter — map the clicked bucket label back to EBO's raw
    // book_type stored in $.Type (flipbook, read_along, embedded, link, coming_soon).
    if (!empty($params['cf_book_type'])) {
        $raw = ebo_reporting_book_type_raw($params['cf_book_type']);
        if ($raw !== null) {
            $bt_cond['where']  = "LOWER(JSON_UNQUOTE(JSON_EXTRACT(data, '$.Type'))) = %s";
            $bt_cond['values'] = [$raw];
        }
    }

    if (!empty($params['cf_activity'])) {
        $act_cond['where']  = 'JSON_UNQUOTE(JSON_EXTRACT(data, \'$."Activity Name"\')) = %s';
        $act_cond['values'] = [$params['cf_activity']];
    }

    $memo[$memo_key] = [
        'where_sql'           => implode(' AND ', $where),
        'values'              => $values,
        'json_cond_language'  => $lang_cond,
        'json_cond_book_type' => $bt_cond,
        'json_cond_activity'  => $act_cond,
    ];

    return $memo[$memo_key];
}

// Apply selected JSON conditions (by dimension key) onto a WHERE string and values array.
function ebo_apply_json_conditions($base, array $dims, &$where, &$vals) {
    foreach ($dims as $dim) {
        $cond = $base["json_cond_{$dim}"] ?? ['where' => '', 'values' => []];
        if (!empty($cond['where'])) {
            $where .= ' AND ' . $cond['where'];
            $vals   = array_merge($vals, $cond['values']);
        }
    }
}

// mobile_activity has no JSON `data` column, so a language/book_type/activity
// cross-filter can't be matched against it — exclude mobile counts entirely.
function ebo_reporting_mobile_eligible($params) {
    return empty($params['cf_language']) && empty($params['cf_book_type']) && empty($params['cf_activity']);
}

// web_activity has no device column, so it can only stand for "Desktop".
function ebo_reporting_web_device_eligible($params) {
    return empty($params['cf_device']) || $params['cf_device'] === 'Desktop';
}

// Apply the cf_device cross-filter to a mobile_activity WHERE clause. Returns
// false if the filter excludes mobile entirely (e.g. "Desktop").
function ebo_reporting_mobile_device_where($params, $where, $vals) {
    if (empty($params['cf_device'])) { return ['where' => $where, 'values' => $vals]; }
    if ($params['cf_device'] === 'Desktop') { return false; }
    $parts   = explode(' ', $params['cf_device'], 2);
    $os_type = $parts[0];
    $dev_cat = $parts[1] ?? '';
    $where  .= ' AND os_type = %s';
    $vals[]  = $os_type;
    $where  .= $dev_cat === 'Tablet'
        ? " AND (LOWER(device_type) LIKE '%%ipad%%' OR LOWER(device_type) LIKE '%%tablet%%')"
        : " AND LOWER(device_type) NOT LIKE '%%ipad%%' AND LOWER(device_type) NOT LIKE '%%tablet%%'";
    return ['where' => $where, 'values' => $vals];
}

// Maps a reporting `unit` to a MySQL grouping expression + granularity key.
function ebo_reporting_period_grouping($unit) {
    switch (str_replace(' (Calendar)', '', $unit)) {
        case 'Days':
            return ['granularity' => 'day',     'select' => "DATE_FORMAT(time, '%%Y-%%m-%%d')"];
        case 'Weeks':
            return ['granularity' => 'week',    'select' => "DATE_FORMAT(time, '%%x-%%v')"];
        case 'Quarters':
            return ['granularity' => 'quarter', 'select' => "CONCAT(YEAR(time), '-Q', QUARTER(time))"];
        case 'Years':
            return ['granularity' => 'year',    'select' => "DATE_FORMAT(time, '%%Y')"];
        case 'Months':
        default:
            return ['granularity' => 'month',   'select' => "DATE_FORMAT(time, '%%Y-%%m')"];
    }
}

// Guardrail so a large "value" doesn't produce hundreds of unreadable bars.
function ebo_reporting_clamp_value($value, $unit) {
    $caps = ['Days' => 31, 'Weeks' => 26, 'Months' => 24, 'Quarters' => 12, 'Years' => 10];
    $cap  = $caps[str_replace(' (Calendar)', '', $unit)] ?? null;
    return $cap ? min((int) $value, $cap) : (int) $value;
}

// Build the WHERE clause and values for login queries (alert_code aware).
function ebo_reporting_build_filters($params, $alert_codes = null) {

    $libraries = ebo_reporting_libraries();
    $where  = [];
    $values = [];

    if ($alert_codes !== null) {
        $codes = $alert_codes;
    } elseif (!empty($params['cf_device']) && $params['cf_device'] === 'Desktop') {
        $codes = [900];
    } elseif ($params['platform'] === 'web') {
        $codes = [900];
    } elseif ($params['platform'] === 'mobile') {
        $codes = [800];
    } else {
        $codes = [900, 800];
    }

    $placeholders = implode(',', array_fill(0, count($codes), '%d'));
    $where[] = "alert_code IN ($placeholders)";
    $values  = array_merge($values, $codes);

    if (!empty($params['date_from']) && !empty($params['date_to']) &&
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $params['date_from']) &&
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $params['date_to'])) {
        $range = [$params['date_from'] . ' 00:00:00', $params['date_to'] . ' 23:59:59'];
    } else {
        $range = ebo_generate_date_range($params['value'], $params['unit'], $params['setting']);
    }

    if (empty($range) || count($range) < 2) { return false; }

    [$start, $end] = $range;
    $where[]  = 'time BETWEEN %s AND %s';
    $values[] = $start;
    $values[] = $end;

    $scope = ebo_reporting_scope_sql($params, $libraries);
    if ($scope === false) return false;
    if ($scope !== null) {
        $where[] = $scope['sql'];
        $values  = array_merge($values, $scope['values']);
    }

    if (!empty($params['cf_day'])) {
        $where[]  = "DATE_FORMAT(time, '%%Y-%%m-%%d') = %s";
        $values[] = $params['cf_day'];
    }
    if (!empty($params['cf_week'])) {
        $where[]  = "DATE_FORMAT(time, '%%x-%%v') = %s";
        $values[] = $params['cf_week'];
    }
    if (!empty($params['cf_month'])) {
        $where[]  = "DATE_FORMAT(time, '%%Y-%%m') = %s";
        $values[] = $params['cf_month'];
    }
    if (!empty($params['cf_quarter'])) {
        $where[]  = "CONCAT(YEAR(time), '-Q', QUARTER(time)) = %s";
        $values[] = $params['cf_quarter'];
    }
    if (!empty($params['cf_year'])) {
        $where[]  = "DATE_FORMAT(time, '%%Y') = %s";
        $values[] = $params['cf_year'];
    }
    if (!empty($params['cf_weekday'])) {
        $where[]  = 'DAYOFWEEK(time) = %d';
        $values[] = intval($params['cf_weekday']);
    }
    if (isset($params['cf_hour']) && $params['cf_hour'] >= 0) {
        $where[]  = 'HOUR(time) = %d';
        $values[] = intval($params['cf_hour']);
    }

    return ['where_sql' => implode(' AND ', $where), 'values' => $values];
}

// Logins per period — login-based (alert_code 900 web / 800 mobile).
function ebo_reporting_logins_query($params) {

    global $wpdb;
    $period = ebo_reporting_period_grouping($params['unit'] ?? 'Months');

    if (!empty($params['cf_device']) && $params['cf_device'] !== 'Desktop') {
        $base = ebo_reporting_base_filters($params);
        if (!$base) return [];
        $mob = ebo_reporting_mobile_device_where($params, $base['where_sql'], $base['values']);
        if (!$mob) return [];
        $sql = "SELECT {$period['select']} AS label, COUNT(*) AS total
                FROM {$wpdb->prefix}mobile_activity WHERE {$mob['where']}
                GROUP BY label ORDER BY label ASC";
        return $wpdb->get_results($wpdb->prepare($sql, $mob['values']));
    }

    $filters = ebo_reporting_build_filters($params);
    if (!$filters) { return []; }

    $sql = "SELECT {$period['select']} AS label, COUNT(*) AS total
            FROM {$wpdb->prefix}web_activity WHERE {$filters['where_sql']}
            GROUP BY label ORDER BY label ASC";

    return $wpdb->get_results($wpdb->prepare($sql, $filters['values']));
}

// Aggregate story (1062/8062) + activity (1060/8060) usage — web + mobile — by
// an arbitrary SELECT/GROUP BY, merging the two sources with $merge_fn.
function ebo_reporting_usage_by($params, $select, $group_by, $merge_fn) {

    global $wpdb;
    $base = ebo_reporting_base_filters($params);
    if (!$base) return [];

    $base_where = $base['where_sql'];
    $base_vals  = $base['values'];

    $story_where = $base_where;
    $story_vals  = $base_vals;
    ebo_apply_json_conditions($base, ['language', 'book_type'], $story_where, $story_vals);

    $act_where = $base_where;
    $act_vals  = $base_vals;
    ebo_apply_json_conditions($base, ['activity'], $act_where, $act_vals);

    $rows = [];

    if (ebo_reporting_web_device_eligible($params)) {
        $story_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT {$select} FROM {$wpdb->prefix}web_activity WHERE alert_code = 1062 AND {$story_where} {$group_by}",
            $story_vals
        ));
        $rows = $merge_fn($rows, $story_rows);

        $act_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT {$select} FROM {$wpdb->prefix}web_activity WHERE alert_code = 1060 AND {$act_where} {$group_by}",
            $act_vals
        ));
        $rows = $merge_fn($rows, $act_rows);
    }

    if (ebo_reporting_mobile_eligible($params)) {
        $mob = ebo_reporting_mobile_device_where($params, $base_where, $base_vals);
        if ($mob) {
            $mob_story_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT {$select} FROM {$wpdb->prefix}mobile_activity WHERE alert_code = 8062 AND {$mob['where']} {$group_by}",
                $mob['values']
            ));
            $rows = $merge_fn($rows, $mob_story_rows);

            $mob_act_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT {$select} FROM {$wpdb->prefix}mobile_activity WHERE alert_code = 8060 AND {$mob['where']} {$group_by}",
                $mob['values']
            ));
            $rows = $merge_fn($rows, $mob_act_rows);
        }
    }

    return $rows;
}

// Get and validate reporting endpoint parameters (shared by all reporting endpoints)
function ebo_reporting_get_parameters() {

    $required = ['setting', 'value', 'unit'];
    foreach ($required as $param) {
        if (!isset($_GET[$param])) {
            return new WP_Error('missing_parameters', "{$param} parameter is required", ['status' => 400]);
        }
    }

    $setting  = sanitize_text_field($_GET['setting']);
    $unit     = sanitize_text_field($_GET['unit']);
    $platform = sanitize_text_field($_GET['platform'] ?? 'all');
    $library  = trim(sanitize_text_field($_GET['libname'] ?? 'all'));
    $consort  = sanitize_text_field($_GET['consort'] ?? 'all');
    $barcode  = sanitize_text_field($_GET['barcode'] ?? 'all');
    $value    = absint($_GET['value']);

    if (!in_array($setting, ['last', 'this', 'next'], true)) {
        return new WP_Error('invalid_setting', 'Invalid setting', ['status' => 400]);
    }
    if ($value <= 0) {
        return new WP_Error('invalid_value', 'Invalid value', ['status' => 400]);
    }

    $allowedUnits = ['Days', 'Weeks', 'Weeks (Calendar)', 'Months', 'Months (Calendar)', 'Years', 'Years (Calendar)'];
    if (!in_array($unit, $allowedUnits, true)) {
        return new WP_Error('invalid_unit', 'Invalid unit', ['status' => 400]);
    }
    if (!in_array($platform, ['web', 'mobile', 'all'], true)) {
        return new WP_Error('invalid_platform', 'Invalid platform', ['status' => 400]);
    }
    if ($barcode !== 'all') {
        foreach (array_map('trim', explode(',', $barcode)) as $bc) {
            if ($bc !== '' && !preg_match('/^[a-zA-Z0-9@_-]+$/', $bc)) {
                return new WP_Error('invalid_barcode', 'Invalid barcode format', ['status' => 400]);
            }
        }
    }

    return [
        'setting'  => $setting,
        'value'    => $value,
        'unit'     => $unit,
        'library'  => $library,
        'barcode'  => $barcode,
        'consort'  => $consort,
        'platform' => $platform,
    ];
}

// ----------------------------------------------------------------
// Individual report functions (used by JSON endpoints + dashboard)
// ----------------------------------------------------------------

function ebo_reporting_logins_month($params) {
    return ebo_reporting_logins_query($params);
}

// DAYOFWEEK(): 1=Sun … 7=Sat
function ebo_reporting_weekday($params) {
    $select   = "DAYOFWEEK(time) AS sort_order, DAYNAME(time) AS label, COUNT(*) AS total";
    $group_by = "GROUP BY sort_order, label ORDER BY sort_order ASC";
    return ebo_reporting_usage_by($params, $select, $group_by, 'ebo_merge_weekday_totals');
}

function ebo_reporting_hour($params) {
    // grouped in the selected library's own timezone, so the hours match the
    // abbreviation the dashboard prints beside this chart's title
    $tz_expr  = ebo_reporting_time_sql(ebo_reporting_get_timezone($params));
    $select   = "HOUR({$tz_expr}) AS label, COUNT(*) AS total";
    $group_by = "GROUP BY label ORDER BY label ASC";
    return ebo_reporting_usage_by($params, $select, $group_by, function ($a, $b) {
        return ebo_merge_label_totals($a, $b, true);
    });
}

// Engagement per period: stories watched (1062) + activities completed (1060)
function ebo_reporting_engagement_month($params) {

    global $wpdb;
    $base = ebo_reporting_base_filters($params);
    if (!$base) { return ['stories' => [], 'activities' => []]; }

    $period     = ebo_reporting_period_grouping($params['unit'] ?? 'Months');
    $base_where = $base['where_sql'];
    $base_vals  = $base['values'];

    $story_where = $base_where;
    $story_vals  = $base_vals;
    ebo_apply_json_conditions($base, ['language', 'book_type'], $story_where, $story_vals);

    $act_where = $base_where;
    $act_vals  = $base_vals;
    ebo_apply_json_conditions($base, ['activity'], $act_where, $act_vals);

    $stories    = [];
    $activities = [];

    if (ebo_reporting_web_device_eligible($params)) {
        $stories = $wpdb->get_results($wpdb->prepare(
            "SELECT {$period['select']} AS label, COUNT(*) AS total
             FROM {$wpdb->prefix}web_activity WHERE alert_code = 1062 AND {$story_where}
             GROUP BY label ORDER BY label ASC",
            $story_vals
        ));
        $activities = $wpdb->get_results($wpdb->prepare(
            "SELECT {$period['select']} AS label, COUNT(*) AS total
             FROM {$wpdb->prefix}web_activity WHERE alert_code = 1060 AND {$act_where}
             GROUP BY label ORDER BY label ASC",
            $act_vals
        ));
    }

    if (ebo_reporting_mobile_eligible($params)) {
        $mob = ebo_reporting_mobile_device_where($params, $base_where, $base_vals);
        if ($mob) {
            $mobile_stories = $wpdb->get_results($wpdb->prepare(
                "SELECT {$period['select']} AS label, COUNT(*) AS total
                 FROM {$wpdb->prefix}mobile_activity WHERE alert_code = 8062 AND {$mob['where']}
                 GROUP BY label ORDER BY label ASC",
                $mob['values']
            ));
            $stories = ebo_merge_label_totals($stories, $mobile_stories, true);

            $mobile_activities = $wpdb->get_results($wpdb->prepare(
                "SELECT {$period['select']} AS label, COUNT(*) AS total
                 FROM {$wpdb->prefix}mobile_activity WHERE alert_code = 8060 AND {$mob['where']}
                 GROUP BY label ORDER BY label ASC",
                $mob['values']
            ));
            $activities = ebo_merge_label_totals($activities, $mobile_activities, true);
        }
    }

    return ['stories' => $stories, 'activities' => $activities];
}

// KPI totals: stories watched, activities completed, logins
function ebo_reporting_kpis($params) {

    global $wpdb;
    $base = ebo_reporting_base_filters($params);
    if (!$base) { return ['stories' => 0, 'activities' => 0, 'logins' => 0]; }

    $base_where = $base['where_sql'];
    $base_vals  = $base['values'];

    $story_where = $base_where;
    $story_vals  = $base_vals;
    ebo_apply_json_conditions($base, ['language', 'book_type'], $story_where, $story_vals);

    $act_where = $base_where;
    $act_vals  = $base_vals;
    ebo_apply_json_conditions($base, ['activity'], $act_where, $act_vals);

    $stories    = 0;
    $activities = 0;

    if (ebo_reporting_web_device_eligible($params)) {
        $stories = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}web_activity WHERE alert_code = 1062 AND {$story_where}",
            $story_vals
        ));
        $activities = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}web_activity WHERE alert_code = 1060 AND {$act_where}",
            $act_vals
        ));
    }

    if (ebo_reporting_mobile_eligible($params)) {
        $mob = ebo_reporting_mobile_device_where($params, $base_where, $base_vals);
        if ($mob) {
            $stories += (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}mobile_activity WHERE alert_code = 8062 AND {$mob['where']}",
                $mob['values']
            ));
            $activities += (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}mobile_activity WHERE alert_code = 8060 AND {$mob['where']}",
                $mob['values']
            ));
        }
    }

    if (!empty($params['cf_device']) && $params['cf_device'] !== 'Desktop') {
        $parts     = explode(' ', $params['cf_device'], 2);
        $os_type   = $parts[0];
        $dev_cat   = $parts[1] ?? '';
        $mob_where = $base_where . ' AND os_type = %s';
        $mob_vals  = array_merge($base_vals, [$os_type]);
        if ($dev_cat === 'Tablet') {
            $mob_where .= " AND (LOWER(device_type) LIKE '%%ipad%%' OR LOWER(device_type) LIKE '%%tablet%%')";
        } else {
            $mob_where .= " AND LOWER(device_type) NOT LIKE '%%ipad%%' AND LOWER(device_type) NOT LIKE '%%tablet%%'";
        }
        $logins = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}mobile_activity WHERE {$mob_where}",
            $mob_vals
        ));
    } else {
        $login_codes        = !empty($params['cf_device']) ? [900] : [900, 800];
        $login_placeholders = implode(', ', array_fill(0, count($login_codes), '%d'));
        $logins = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}web_activity WHERE alert_code IN ({$login_placeholders}) AND {$base_where}",
            array_merge($login_codes, $base_vals)
        ));
    }

    return ['stories' => $stories, 'activities' => $activities, 'logins' => $logins];
}

// Device type breakdown: Desktop (web usage) + mobile device types. Never
// self-excludes on cf_device (it IS the device dimension).
function ebo_reporting_device_type($params) {

    global $wpdb;
    $base = ebo_reporting_base_filters($params);
    if (!$base) { return []; }

    $base_where = $base['where_sql'];
    $base_vals  = $base['values'];

    $story_where = $base_where;
    $story_vals  = $base_vals;
    ebo_apply_json_conditions($base, ['language', 'book_type'], $story_where, $story_vals);

    $act_where = $base_where;
    $act_vals  = $base_vals;
    ebo_apply_json_conditions($base, ['activity'], $act_where, $act_vals);

    $desktop_count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}web_activity WHERE alert_code = 1062 AND {$story_where}",
        $story_vals
    ));
    $desktop_count += (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}web_activity WHERE alert_code = 1060 AND {$act_where}",
        $act_vals
    ));

    $mobile_rows = [];

    if (ebo_reporting_mobile_eligible($params)) {
        $device_label = "CONCAT(
                os_type, ' ',
                CASE
                    WHEN LOWER(device_type) LIKE '%%ipad%%'   THEN 'Tablet'
                    WHEN LOWER(device_type) LIKE '%%tablet%%' THEN 'Tablet'
                    ELSE 'Mobile'
                END
            ) AS label, COUNT(*) AS total";

        $mobile_story_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT {$device_label} FROM {$wpdb->prefix}mobile_activity WHERE alert_code = 8062 AND {$base_where} GROUP BY label",
            $base_vals
        ));
        $mobile_activity_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT {$device_label} FROM {$wpdb->prefix}mobile_activity WHERE alert_code = 8060 AND {$base_where} GROUP BY label",
            $base_vals
        ));
        $mobile_rows = ebo_merge_label_totals($mobile_story_rows, $mobile_activity_rows);
    }

    $results = [];
    if ($desktop_count > 0) {
        $results[] = (object) ['label' => 'Desktop', 'total' => $desktop_count];
    }
    foreach ($mobile_rows as $row) {
        if (!empty($row->label) && (int) $row->total > 0) { $results[] = $row; }
    }

    return $results;
}

// Language breakdown from story views (alert_code 1062, JSON data->Language)
function ebo_reporting_language($params) {

    global $wpdb;
    $base = ebo_reporting_base_filters($params);
    if (!$base) { return []; }

    $where = $base['where_sql'];
    $vals  = $base['values'];
    ebo_apply_json_conditions($base, ['book_type'], $where, $vals); // skip cf_language (no self-filter)

    // Counted per story, then folded into collections in PHP via
    // ebo_reporting_story_collection_titles(). Doing the fold here rather than
    // in SQL keeps the twin-collapsing and single-attribution rules in one
    // readable place, and there are only ~2.6k distinct stories to map.
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT
            JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story ID\"')) AS story_id,
            COUNT(*) AS total
         FROM {$wpdb->prefix}web_activity
         WHERE alert_code = 1062
             AND {$where}
             AND JSON_EXTRACT(data, '$.\"Story ID\"') IS NOT NULL
             AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story ID\"')) != ''
         GROUP BY story_id",
        $vals
    ));

    /* Mobile story views (8062) count towards the same collections. The imported
       payload carries the same "Story ID" key, so the rows fold in identically.
       Gated on ebo_reporting_mobile_eligible() because the mobile log has no
       book-type/activity detail to honour those cross-filters with — the same
       rule the KPIs use, and what the dashboard note about excluding mobile
       plays refers to. */
    if (ebo_reporting_mobile_eligible($params)) {
        $mob = ebo_reporting_mobile_device_where($params, $base['where_sql'], $base['values']);
        if ($mob) {
            $mob_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT
                    JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story ID\"')) AS story_id,
                    COUNT(*) AS total
                 FROM {$wpdb->prefix}mobile_activity
                 WHERE alert_code = 8062
                     AND {$mob['where']}
                     AND JSON_EXTRACT(data, '$.\"Story ID\"') IS NOT NULL
                     AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story ID\"')) != ''
                 GROUP BY story_id",
                $mob['values']
            ));
            $rows = array_merge($rows, $mob_rows);
        }
    }

    $titles = ebo_reporting_story_collection_titles();

    $merged = [];
    foreach ($rows as $row) {
        // a story with no book in any collection (deleted, or never featured)
        // has nothing to attribute the read to, so it is left out entirely
        $key = (string) $row->story_id;
        if (!isset($titles[$key])) { continue; }
        $name = $titles[$key];
        $merged[$name] = ($merged[$name] ?? 0) + (int) $row->total;
    }
    arsort($merged);
    $merged = array_slice($merged, 0, 30, true);

    return array_values(array_map(
        fn($name, $total) => (object) ['label' => $name, 'total' => $total],
        array_keys($merged), $merged
    ));
}

// EBO book-type buckets (nice label => the raw book_type values it covers).
function ebo_reporting_book_type_labels() {
    return [
        'flipbook'    => 'Flipbook',
        'read_along'  => 'Read-along',
        'embedded'    => 'Embedded',
        'link'        => 'Link',
        'coming_soon' => 'Coming Soon',
    ];
}

// Reverse a clicked bucket label back to its raw book_type (for cf_book_type).
function ebo_reporting_book_type_raw($label) {
    foreach (ebo_reporting_book_type_labels() as $raw => $nice) {
        if (strcasecmp($nice, $label) === 0 || strcasecmp($raw, $label) === 0) { return $raw; }
    }
    return null;
}

// Book type breakdown for 'Read it Your Way' (alert_code 1062, JSON data->Type)
function ebo_reporting_book_type($params) {

    global $wpdb;
    $base = ebo_reporting_base_filters($params);
    if (!$base) { return []; }

    $where = $base['where_sql'];
    $vals  = $base['values'];
    ebo_apply_json_conditions($base, ['language'], $where, $vals); // skip cf_book_type (no self-filter)

    // Grouped by the three things a format can be recovered from, then resolved
    // per group in PHP — see ebo_reporting_story_formats(). $.Type alone is not
    // enough: it reads "story" on the overwhelming majority of rows.
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT
            JSON_UNQUOTE(JSON_EXTRACT(data, '$.Type'))           AS raw_type,
            JSON_UNQUOTE(JSON_EXTRACT(data, '$.Language'))       AS clicked,
            JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story ID\"'))    AS story_id,
            JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story Title\"')) AS story_title,
            COUNT(*) AS total
         FROM {$wpdb->prefix}web_activity
         WHERE alert_code = 1062
             AND {$where}
         GROUP BY raw_type, clicked, story_id, story_title",
        $vals
    ));

    /* Mobile story views (8062). The imported payload names the title field
       "Story Name" rather than "Story Title" and never carries a Type, so it is
       aliased into the same shape and resolved by the same chain below — the
       format suffix on those titles ("Sit - Flipbook") is what makes them
       resolvable at all. */
    if (ebo_reporting_mobile_eligible($params)) {
        $mob = ebo_reporting_mobile_device_where($params, $base['where_sql'], $base['values']);
        if ($mob) {
            $mob_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT
                    NULL                                                  AS raw_type,
                    JSON_UNQUOTE(JSON_EXTRACT(data, '$.Language'))        AS clicked,
                    JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story ID\"'))   AS story_id,
                    JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story Name\"')) AS story_title,
                    COUNT(*) AS total
                 FROM {$wpdb->prefix}mobile_activity
                 WHERE alert_code = 8062
                     AND {$mob['where']}
                 GROUP BY clicked, story_id, story_title",
                $mob['values']
            ));
            $rows = array_merge($rows, $mob_rows);
        }
    }

    $labels     = ebo_reporting_book_type_labels();
    $formatsMap = ebo_reporting_story_formats();
    $grouped    = [];

    foreach ($rows as $row) {

        $raw = strtolower(trim((string) $row->raw_type));

        // 1. an explicit format in $.Type ("story" is the generic value, not a format)
        $format = isset($labels[$raw]) ? $raw : null;

        // 2. the format named at the end of the logged title
        if ($format === null) { $format = ebo_reporting_format_from_title($row->story_title); }

        /* 3. the button that was clicked, recorded (misleadingly) in $.Language.
              ONLY "Read-along" is usable: across every row carrying both fields it
              agrees with read_along 12,631 times and disagrees never. The others
              are not proxies for the format at all and are deliberately ignored —
              "View" splits ~evenly between flipbook (3,559) and read_along (3,145),
              and "Play" resolves to flipbook (2,534) far more often than to the
              embedded game (28). */
        if ($format === null && preg_match('/^read[\s\x{2013}\x{2014}-]*along$/ui', trim((string) $row->clicked))) {
            $format = 'read_along';
        }

        // 4. the logged id itself — usable only when it resolves to a single format
        $known = array_values(array_intersect($formatsMap[(string) $row->story_id] ?? [], array_keys($labels)));
        if ($format === null && count($known) === 1) { $format = $known[0]; }

        /* 5. Still unresolved. Split by WHY, rather than one opaque bucket: a story
              published in several formats cannot be attributed from a story id (the
              log never says which was opened), which is a different problem from a
              row that simply never captured the format. */
        if ($format !== null)          { $label = $labels[$format]; }
        elseif (count($known) > 1)     { $label = 'Multiple formats available'; }
        else                           { $label = 'Format not recorded'; }

        $grouped[$label] = ($grouped[$label] ?? 0) + (int) $row->total;

    }
    arsort($grouped);

    $results = [];
    foreach ($grouped as $label => $total) {
        if ($total > 0) { $results[] = (object) ['label' => $label, 'total' => $total]; }
    }
    return $results;
}

// Activity name breakdown (alert_code 1060, JSON data->Activity Name; mobile
// app's own Activity Name meta). cf_activity is never applied here (self-exclusion).
function ebo_reporting_activity_breakdown($params) {

    global $wpdb;
    $base = ebo_reporting_base_filters($params);
    if (!$base) { return []; }

    $where = $base['where_sql'];
    $vals  = $base['values'];

    $merged = [];

    if (ebo_reporting_web_device_eligible($params)) {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT
                JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Activity Name\"')) AS label,
                COUNT(*) AS total
             FROM {$wpdb->prefix}web_activity
             WHERE alert_code = 1060
                 AND {$where}
                 AND JSON_EXTRACT(data, '$.\"Activity Name\"') IS NOT NULL
                 AND JSON_EXTRACT(data, '$.\"Activity Name\"') != 'null'
                 AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Activity Name\"')) != ''
             GROUP BY label",
            $vals
        ));
        foreach ($rows as $row) {
            $merged[$row->label] = ($merged[$row->label] ?? 0) + (int) $row->total;
        }
    }

    // Mobile app's own activity events, recovered via mobile_activity_meta's
    // Activity Name key joined on `time` (mobile_activity_id FK is unreliable).
    if (empty($params['cf_language']) && empty($params['cf_book_type'])) {
        $mob = ebo_reporting_mobile_device_where($params, ebo_alias_where($where), $vals);
        if ($mob) {
            $mobile_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT m.value AS label, COUNT(DISTINCT a.id) AS total
                 FROM {$wpdb->prefix}mobile_activity a
                 INNER JOIN {$wpdb->prefix}mobile_activity_meta m ON m.time = a.time AND m.`key` = 'Activity Name'
                 WHERE a.alert_code = 8060 AND {$mob['where']}
                   AND m.value IS NOT NULL AND m.value != ''
                 GROUP BY m.value",
                $mob['values']
            ));
            foreach ($mobile_rows as $row) {
                $merged[$row->label] = ($merged[$row->label] ?? 0) + (int) $row->total;
            }
        }
    }

    arsort($merged);
    $merged = array_slice($merged, 0, 15);

    return array_values(array_map(
        fn($label, $total) => (object) ['label' => $label, 'total' => $total],
        array_keys($merged), $merged
    ));
}

// Distinct barcodes that have activity data — used to populate the barcode filter dropdown.
function ebo_reporting_barcode_options($library_param = 'all') {
    global $wpdb;

    $base = "SELECT DISTINCT TRIM(barcode) AS barcode FROM {$wpdb->prefix}web_activity
             WHERE barcode IS NOT NULL AND TRIM(barcode) != ''";

    if ($library_param !== 'all') {
        $lib_names = array_values(array_filter(array_map('trim', explode(',', $library_param))));
        if (empty($lib_names)) return [];
        $libraries  = ebo_reporting_libraries();
        $conditions = [];
        $values     = [];
        foreach ($lib_names as $libName) {
            $filter = ebo_getLibraryBarcodeFilter($libName, $libraries);
            if ($filter) { $conditions[] = $filter['sql']; $values = array_merge($values, $filter['values']); }
        }
        if (empty($conditions)) return [];
        $combined = '(' . implode(' OR ', $conditions) . ')';
        return $wpdb->get_col($wpdb->prepare("$base AND $combined ORDER BY barcode ASC LIMIT 500", $values));
    }

    return $wpdb->get_col("$base ORDER BY barcode ASC LIMIT 500");
}

// Validate parameters, check permissions, execute callback, return JSON response.
function ebo_reporting_endpoint($callback) {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }

    $parameters = ebo_reporting_get_parameters();
    if (is_wp_error($parameters)) {
        wp_send_json_error(
            ['message' => $parameters->get_error_message()],
            $parameters->get_error_data()['status']
        );
    }

    wp_send_json_success(call_user_func($callback, $parameters));
}

// Get parameters with defaults (used for dashboard data retrieval).
function ebo_reporting_get_parameters_with_defaults() {

    $params = [
        'setting'      => sanitize_text_field($_GET['setting'] ?? 'last'),
        'value'        => absint($_GET['value'] ?? 12),
        'unit'         => sanitize_text_field($_GET['unit'] ?? 'Months'),
        'library'      => trim(sanitize_text_field($_GET['libname'] ?? 'all')),
        'barcode'      => sanitize_text_field($_GET['barcode'] ?? 'all'),
        'consort'      => sanitize_text_field($_GET['consort'] ?? 'all'),
        'platform'     => sanitize_text_field($_GET['platform'] ?? 'all'),
        'date_from'    => sanitize_text_field($_GET['date_from']    ?? ''),
        'date_to'      => sanitize_text_field($_GET['date_to']      ?? ''),
        'cf_day'       => sanitize_text_field($_GET['cf_day']       ?? ''),
        'cf_week'      => sanitize_text_field($_GET['cf_week']      ?? ''),
        'cf_month'     => sanitize_text_field($_GET['cf_month']     ?? ''),
        'cf_quarter'   => sanitize_text_field($_GET['cf_quarter']   ?? ''),
        'cf_year'      => sanitize_text_field($_GET['cf_year']      ?? ''),
        'cf_weekday'   => isset($_GET['cf_weekday']) ? intval($_GET['cf_weekday']) : 0,
        'cf_hour'      => isset($_GET['cf_hour'])    ? intval($_GET['cf_hour'])    : -1,
        'cf_language'  => sanitize_text_field($_GET['cf_language']  ?? ''),
        'cf_book_type' => sanitize_text_field($_GET['cf_book_type'] ?? ''),
        'cf_activity'  => sanitize_text_field($_GET['cf_activity']  ?? ''),
        'cf_device'    => sanitize_text_field($_GET['cf_device']    ?? ''),
    ];

    if (!in_array($params['setting'], ['last', 'this', 'next'], true)) { $params['setting'] = 'last'; }
    if ($params['value'] <= 0) { $params['value'] = 12; }
    $params['value'] = ebo_reporting_clamp_value($params['value'], $params['unit']);
    if (!in_array($params['platform'], ['web', 'mobile', 'all'], true)) { $params['platform'] = 'all'; }

    return $params;
}

// ----------------------------------------------------------------
// Merge helpers — combine story + activity (and web + mobile) result sets
// ----------------------------------------------------------------

// Qualify bare column names with a table alias for JOIN queries.
function ebo_alias_where($where_sql, $alias = 'a') {
    $where_sql = preg_replace('/\btime\b/',    "{$alias}.time",    $where_sql);
    $where_sql = preg_replace('/\bbarcode\b/', "{$alias}.barcode", $where_sql);
    return $where_sql;
}

// Merge two arrays of {label, total} objects by matching label and summing totals.
// Pass $sort_by_label = true for time-series to keep chronological order.
function ebo_merge_label_totals($current, $legacy, $sort_by_label = false) {
    $merged = [];
    foreach ($current as $row) {
        $key = is_object($row) ? $row->label : ($row['label'] ?? '');
        $merged[$key] = (int) (is_object($row) ? $row->total : ($row['total'] ?? 0));
    }
    foreach ($legacy as $row) {
        $key = is_object($row) ? $row->label : ($row['label'] ?? '');
        $val = (int) (is_object($row) ? $row->total : ($row['total'] ?? 0));
        $merged[$key] = ($merged[$key] ?? 0) + $val;
    }
    $sort_by_label ? ksort($merged) : arsort($merged);
    return array_values(array_map(
        fn($label, $total) => (object) ['label' => $label, 'total' => $total],
        array_keys($merged), $merged
    ));
}

// Merge weekday results by sort_order (1=Sun … 7=Sat)
function ebo_merge_weekday_totals($current, $legacy) {
    $merged = [];
    foreach ($current as $row) {
        $key = (int) (is_object($row) ? $row->sort_order : ($row['sort_order'] ?? 0));
        $merged[$key] = [
            'sort_order' => $key,
            'label'      => is_object($row) ? $row->label : ($row['label'] ?? ''),
            'total'      => (int) (is_object($row) ? $row->total : ($row['total'] ?? 0)),
        ];
    }
    foreach ($legacy as $row) {
        $key = (int) (is_object($row) ? $row->sort_order : ($row['sort_order'] ?? 0));
        $val = (int) (is_object($row) ? $row->total : ($row['total'] ?? 0));
        if (isset($merged[$key])) {
            $merged[$key]['total'] += $val;
        } else {
            $merged[$key] = [
                'sort_order' => $key,
                'label'      => is_object($row) ? $row->label : ($row['label'] ?? ''),
                'total'      => $val,
            ];
        }
    }
    ksort($merged);
    return array_values(array_map(fn($r) => (object) $r, $merged));
}

// ----------------------------------------------------------------
// Dashboard assembler
// ----------------------------------------------------------------

// Build the full dashboard data array for the given parameters.
function ebo_build_dashboard_data($rpt_params) {
    return [
        'kpis'         => ebo_reporting_kpis($rpt_params),
        'logins_month' => ebo_reporting_logins_month($rpt_params),
        'engagement'   => ebo_reporting_engagement_month($rpt_params),
        'weekday'      => ebo_reporting_weekday($rpt_params),
        'hour'         => ebo_reporting_hour($rpt_params),
        'device_type'  => ebo_reporting_device_type($rpt_params),
        'language'     => ebo_reporting_language($rpt_params),
        'book_type'    => ebo_reporting_book_type($rpt_params),
        'activity'     => ebo_reporting_activity_breakdown($rpt_params),
    ];
}

// Cached wrapper (5 min) — mirrors l4k_get_dashboard_data. ?purge-cache bypasses.
function ebo_get_dashboard_data($params) {
    $cache_key = 'ebo_dashboard_' . md5(json_encode($params));
    if (!isset($_GET['purge-cache'])) {
        $cached = get_transient($cache_key);
        if ($cached !== false) { return $cached; }
    }
    $data = ebo_build_dashboard_data($params);
    set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
    return $data;
}

/**
 * ================================================================
 * Dashboard labels, timezone and CSV export
 * (ported from the lote4kids reporting dashboard. "language" is EBO's
 * collection dimension throughout, so the labels below say Collection)
 * ================================================================
 */

/**
 * Human label for a raw period key, matching fmtPeriod() in the dashboard's JS
 * so the CSV export reads the same as the chart it came from.
 * Backend keys: day/week "Y-m-d", month "Y-m", quarter "Y-Qn", year "Y".
 */
function ebo_dashboard_fmt_period_label($raw, $granularity) {

    $MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    $raw    = (string) $raw;
    $parts  = explode('-', $raw);

    if ($granularity === 'day' || $granularity === 'week') {
        if (count($parts) !== 3) { return $raw; }
        [$y, $m, $d] = $parts;
        return substr($MONTHS[intval($m) - 1], 0, 3) . ' ' . intval($d);
    }
    if ($granularity === 'quarter') {
        if (count($parts) !== 2) { return $raw; }
        [$y, $q] = $parts;
        return $q . ' ' . $y;
    }
    if ($granularity === 'year') {
        return $raw;
    }
    if (count($parts) !== 2) { return $raw; }
    [$y, $m] = $parts;
    return $MONTHS[intval($m) - 1] . ' ' . substr($y, -2);

}

function ebo_dashboard_hour_label($hour) {

    $hourLabels = ['12am','1am','2am','3am','4am','5am','6am','7am','8am','9am','10am','11am',
                   '12pm','1pm','2pm','3pm','4pm','5pm','6pm','7pm','8pm','9pm','10pm','11pm'];
    $hour = intval($hour);
    return $hourLabels[$hour] ?? (string) $hour;

}

/**
 * Label for the active cross-filter (a clicked chart segment), or null when
 * none is set. Shown in the header and recorded in the CSV export's filters.
 */
function ebo_dashboard_cross_filter_label($params) {

    $periods = ['day' => 'cf_day', 'week' => 'cf_week', 'month' => 'cf_month', 'quarter' => 'cf_quarter', 'year' => 'cf_year'];
    foreach ($periods as $granularity => $key) {
        if (!empty($params[$key])) { return ebo_dashboard_fmt_period_label($params[$key], $granularity); }
    }

    if (!empty($params['cf_weekday'])) {
        $order   = [1 => 'Sun', 2 => 'Mon', 3 => 'Tue', 4 => 'Wed', 5 => 'Thu', 6 => 'Fri', 7 => 'Sat'];
        $weekday = intval($params['cf_weekday']);
        return $order[$weekday] ?? (string) $weekday;
    }
    if (isset($params['cf_hour']) && $params['cf_hour'] >= 0) {
        return ebo_dashboard_hour_label($params['cf_hour']);
    }

    // cf_language carries the collection dimension in EBO
    if (!empty($params['cf_language']))  { return 'Collection: ' . $params['cf_language']; }
    if (!empty($params['cf_book_type'])) { return 'Book Type: '  . $params['cf_book_type']; }
    if (!empty($params['cf_activity']))  { return 'Activity: '   . $params['cf_activity']; }
    if (!empty($params['cf_device']))    { return 'Device: '     . $params['cf_device']; }

    return null;

}

function ebo_dashboard_period_summary($params) {

    if (!empty($params['date_from']) && !empty($params['date_to'])) {
        return $params['date_from'] . ' - ' . $params['date_to'];
    }

    $unit_labels = [
        'Days' => 'Days', 'Weeks' => 'Weeks', 'Months' => 'Months',
        'Months (Calendar)' => 'Calendar Months', 'Quarters' => 'Quarters', 'Years' => 'Years',
    ];
    $unit = $unit_labels[$params['unit'] ?? 'Months'] ?? ($params['unit'] ?? 'Months');

    return 'Last ' . intval($params['value'] ?? 12) . ' ' . $unit;

}

function ebo_dashboard_scope_summary($value, $all_label = 'All') {

    if (empty($value) || $value === 'all') { return $all_label; }
    return implode('; ', array_map('trim', explode(',', $value)));

}

/**
 * Timezone for the selected library, used both to label Usage by Hour of Day
 * and to shift it, so the two always agree.
 *
 * lote4kids reads a per-library `library_timezone` ACF field. EBO has no such
 * field, so the zone is derived from `library_group_region` instead.
 * "All Libraries", a multi-library selection or an unmapped region stays UTC —
 * across mixed zones there is no honest single label.
 *
 * NB: the region map below is the one judgement call in this port. A wrong entry
 * shifts that library's hour chart, so it is worth a review.
 */
function ebo_reporting_get_timezone($params) {

    static $memo = [];

    $library_param = trim($params['library'] ?? 'all');
    if (empty($library_param) || $library_param === 'all') { return 'UTC'; }

    // one library only — a multi-select spans zones, so don't claim one
    $names = array_values(array_filter(array_map('trim', explode(',', $library_param))));
    if (count($names) !== 1) { return 'UTC'; }

    // mb_strtolower(), not strtolower(): byte-wise case folding corrupts
    // multi-byte titles (e.g. "Tilpasset Opplaering") and breaks the memo key
    $memo_key = mb_strtolower($names[0], 'UTF-8');
    if (isset($memo[$memo_key])) { return $memo[$memo_key]; }

    $region_zones = [
        'AU'       => 'Australia/Sydney',
        'NZ_EPIC'  => 'Pacific/Auckland',
        'UK'       => 'Europe/London',
        'UK_DL'    => 'Europe/London',
        'NO'       => 'Europe/Oslo',
        'CA'       => 'America/Toronto',
        'US'       => 'America/New_York',
        'US_NSA'   => 'America/New_York',
        'US_RAILS' => 'America/New_York',
    ];

    // group_name on these rows IS library_group_region (see ebo_reporting_libraries),
    // so the region is already to hand — no per-library meta read needed, which also
    // keeps this working off the cached list rather than re-querying each library.
    $zone = 'UTC';
    foreach (ebo_reporting_libraries() as $lib) {
        if (mb_strtolower(trim($lib['title']), 'UTF-8') !== $memo_key) { continue; }
        $region = strtoupper(trim((string) $lib['group_name']));
        $zone   = isset($region_zones[$region]) ? $region_zones[$region] : 'UTC';
        break;
    }

    return $memo[$memo_key] = $zone;

}

/**
 * Does this server resolve NAMED timezones in CONVERT_TZ? That needs the
 * mysql.time_zone_* tables to be populated (mysql_tzinfo_to_sql), which they
 * often are not — on an unloaded server CONVERT_TZ(.., 'Australia/Sydney')
 * returns NULL instead of erroring. Checked once per request, cached for a day.
 */
function ebo_reporting_named_tz_supported() {

    static $supported = null;
    if ($supported !== null) { return $supported; }

    $cached = get_transient('ebo_named_tz_supported');
    if ($cached !== false && !isset($_GET['purge-cache'])) {
        return $supported = ($cached === 'yes');
    }

    global $wpdb;
    $probe     = $wpdb->get_var("SELECT CONVERT_TZ('2026-01-01 00:00:00', 'UTC', 'Australia/Sydney')");
    $supported = ($probe !== null);

    set_transient('ebo_named_tz_supported', $supported ? 'yes' : 'no', DAY_IN_SECONDS);
    return $supported;

}

/**
 * `time` shifted into the reporting timezone, for HOUR() grouping.
 *
 * Prefers the named zone, which handles DST per row. Where named zones are not
 * available it falls back to a fixed numeric offset computed by PHP for *now* —
 * correct for recent data, and up to an hour out for rows on the far side of a
 * DST boundary. That beats the alternative: CONVERT_TZ would return NULL for
 * every row and the chart would silently stay on UTC while its title claimed
 * otherwise. (Load the tz tables with mysql_tzinfo_to_sql to get the exact path.)
 *
 * The IFNULL is a last-resort guard so a row can never drop out of the chart.
 */
function ebo_reporting_time_sql($timezone) {

    if (empty($timezone) || $timezone === 'UTC') { return 'time'; }

    if (ebo_reporting_named_tz_supported()) {
        return "IFNULL(CONVERT_TZ(time, 'UTC', '" . esc_sql($timezone) . "'), time)";
    }

    try {
        $seconds = (new DateTimeZone($timezone))->getOffset(new DateTime('now', new DateTimeZone('UTC')));
    } catch (Exception $e) {
        return 'time'; // unknown zone name — leave the data (and the label) on UTC
    }

    $abs    = abs($seconds);
    $offset = sprintf('%s%02d:%02d', $seconds < 0 ? '-' : '+', intdiv($abs, 3600), intdiv($abs % 3600, 60));

    return "IFNULL(CONVERT_TZ(time, '+00:00', '" . esc_sql($offset) . "'), time)";

}

/**
 * ----------------------------------------------------------------
 * CSV export — one section per selected chart, prefixed by the filters that
 * produced it. Reuses the dashboard's own cached data, so an export always
 * matches what is on screen.
 * ----------------------------------------------------------------
 */

// Charts whose x-axis is a time period (Engagement / Logins)
function ebo_export_chart_period_series($key, $title, $period_label, $granularity, $series) {

    $maps = [];
    foreach ($series as $name => $rows) {
        $m = [];
        foreach ($rows as $r) { $m[$r->label] = (int) $r->total; }
        $maps[$name] = $m;
    }

    $all_labels = [];
    foreach ($maps as $m) { $all_labels = array_merge($all_labels, array_keys($m)); }
    $all_labels = array_unique($all_labels);
    sort($all_labels);

    $rows = [];
    foreach ($all_labels as $raw) {
        $row = [ebo_dashboard_fmt_period_label($raw, $granularity)];
        foreach ($maps as $m) { $row[] = isset($m[$raw]) ? $m[$raw] : 0; }
        $rows[] = $row;
    }

    return [
        'key'     => $key,
        'title'   => $title,
        'headers' => array_merge([$period_label], array_keys($series)),
        'rows'    => $rows,
    ];

}

// Charts that are a flat label => count list (Collection, Device, Hour, ...)
function ebo_export_chart_label_total($key, $title, $label_header, $rows, $value_formatter = null) {

    $out = [];
    foreach ($rows as $r) {
        $label = is_object($r) ? $r->label : (isset($r['label']) ? $r['label'] : '');
        $total = is_object($r) ? $r->total : (isset($r['total']) ? $r['total'] : 0);
        if ($value_formatter) { $label = call_user_func($value_formatter, $label); }
        $out[] = [$label, (int) $total];
    }

    return ['key' => $key, 'title' => $title, 'headers' => [$label_header, 'Count'], 'rows' => $out];

}

function ebo_get_export_data($selected_charts, $params) {

    $dashboard_data = ebo_get_dashboard_data($params); // reuses its cache

    $period        = ebo_reporting_period_grouping(isset($params['unit']) ? $params['unit'] : 'Months');
    $period_labels = ['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'quarter' => 'Quarter', 'year' => 'Year'];
    $period_label  = isset($period_labels[$period['granularity']]) ? $period_labels[$period['granularity']] : 'Month';

    $filters = [
        'Period'    => ebo_dashboard_period_summary($params),
        'Libraries' => ebo_dashboard_scope_summary(isset($params['library']) ? $params['library'] : 'all', 'All Libraries'),
    ];
    if ((isset($params['barcode']) ? $params['barcode'] : 'all') !== 'all') { $filters['Barcode'] = ebo_dashboard_scope_summary($params['barcode']); }
    if ((isset($params['consort']) ? $params['consort'] : 'all') !== 'all') { $filters['Consort'] = ebo_dashboard_scope_summary($params['consort']); }

    $cf_label = ebo_dashboard_cross_filter_label($params);
    if ($cf_label) { $filters['Cross-filter'] = $cf_label; }

    $granularity = $period['granularity'];

    $available = [
        'engagement' => function () use ($period_label, $granularity, $dashboard_data) {
            return ebo_export_chart_period_series(
                'engagement', "Engagement each {$period_label}", $period_label, $granularity,
                [
                    'Stories'    => isset($dashboard_data['engagement']['stories'])    ? $dashboard_data['engagement']['stories']    : [],
                    'Activities' => isset($dashboard_data['engagement']['activities']) ? $dashboard_data['engagement']['activities'] : [],
                ]
            );
        },
        'logins' => function () use ($period_label, $granularity, $dashboard_data) {
            return ebo_export_chart_period_series(
                'logins', "Logins each {$period_label}", $period_label, $granularity,
                ['Logins' => isset($dashboard_data['logins_month']) ? $dashboard_data['logins_month'] : []]
            );
        },
        // 'language' is the collection dimension in EBO — the key is kept for
        // parity with the chart/cross-filter params, the headings say Collection
        'language'    => function () use ($dashboard_data) { return ebo_export_chart_label_total('language', 'Usage by Collection', 'Collection', isset($dashboard_data['language']) ? $dashboard_data['language'] : []); },
        'book_type'   => function () use ($dashboard_data) { return ebo_export_chart_label_total('book_type', 'Read it Your Way', 'Type', isset($dashboard_data['book_type']) ? $dashboard_data['book_type'] : []); },
        'device_type' => function () use ($dashboard_data) { return ebo_export_chart_label_total('device_type', 'Usage by Device Type', 'Device', isset($dashboard_data['device_type']) ? $dashboard_data['device_type'] : []); },
        'activity'    => function () use ($dashboard_data) { return ebo_export_chart_label_total('activity', 'Activity Breakdown', 'Activity', isset($dashboard_data['activity']) ? $dashboard_data['activity'] : []); },
        'hour'        => function () use ($dashboard_data) { return ebo_export_chart_label_total('hour', 'Usage by Hour of Day', 'Hour', isset($dashboard_data['hour']) ? $dashboard_data['hour'] : [], 'ebo_dashboard_hour_label'); },
        'weekday'     => function () use ($dashboard_data) { return ebo_export_chart_label_total('weekday', 'Usage by Week Day', 'Weekday', isset($dashboard_data['weekday']) ? $dashboard_data['weekday'] : []); },
    ];

    $charts = [];
    foreach ($selected_charts as $key) {
        if (isset($available[$key])) { $charts[] = $available[$key](); }
    }

    return [
        'report' => [
            'version'      => 1,
            'generated_at' => current_time('mysql'),
            'filters'      => $filters,
        ],
        'charts' => $charts,
    ];

}

// fputcsv into a temp stream so quoting/escaping matches a real CSV writer
function ebo_csv_row($fields) {

    $fh = fopen('php://temp', 'r+');
    fputcsv($fh, $fields);
    rewind($fh);
    $line = fgets($fh);
    fclose($fh);

    return rtrim($line, "\r\n");

}

function ebo_export_csv($exportData) {

    $lines   = [];
    $lines[] = 'Report Filters';
    foreach ($exportData['report']['filters'] as $label => $value) {
        $lines[] = ebo_csv_row([$label, $value]);
    }
    $lines[] = '';

    foreach ($exportData['charts'] as $chart) {
        $lines[] = '----------------------------------';
        $lines[] = '';
        $lines[] = $chart['title'];
        $lines[] = '';
        $lines[] = ebo_csv_row($chart['headers']);
        foreach ($chart['rows'] as $row) { $lines[] = ebo_csv_row($row); }
        $lines[] = '';
    }

    $csv      = implode("\r\n", $lines);
    $filename = 'usage-report-' . current_time('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($csv));
    echo $csv;
    exit;

}

/**
 * ----------------------------------------------------------------
 * Filter option lists, re-scoped to a pending Library/Consort selection.
 * Feeds /endpoints/staff-filter-options/ so the three combos narrow each other
 * before the form is submitted.
 * ----------------------------------------------------------------
 */
function ebo_reporting_filter_options($library_param = 'all', $consort_param = 'all') {

    $libraries = ebo_reporting_libraries();

    $library_titles = array_values(array_filter(array_column($libraries, 'title')));
    $consorts       = array_values(array_unique(array_filter(array_column($libraries, 'group_name'))));

    // Consort narrows the library list; Library narrows the consort list. When
    // both are set Library wins, matching the query's own
    // Barcode > Library > Consort precedence.
    $has_library = $library_param !== '' && $library_param !== 'all';
    $has_consort = $consort_param !== '' && $consort_param !== 'all';

    if ($has_library) {
        $selected = array_map('trim', explode(',', $library_param));
        $consorts = array_values(array_unique(array_filter(array_map(function ($lib) use ($selected) {
            return in_array($lib['title'], $selected, true) ? $lib['group_name'] : '';
        }, $libraries))));
    } elseif ($has_consort) {
        $selected       = array_map('trim', explode(',', $consort_param));
        $library_titles = array_values(array_filter(array_map(function ($lib) use ($selected) {
            return in_array($lib['group_name'], $selected, true) ? $lib['title'] : '';
        }, $libraries)));
    }

    sort($library_titles);
    sort($consorts);

    return [
        'libraries' => $library_titles,
        'barcodes'  => ebo_reporting_barcode_options($has_library ? $library_param : 'all'),
        'consorts'  => $consorts,
    ];

}

/**
 * ----------------------------------------------------------------
 * Usage by Collection
 *
 * The activity row for a story view (1062) records only { Story ID, Story
 * Title, Type } — no collection. A story is tied to a collection through the
 * BOOKS that point at it: book.native_story = <story id> and
 * book.book_details_collection = <collection id>.
 *
 * Two wrinkles in the data:
 *
 *  - Regional twins. "Guided Reading" (187) and "Guided Reading US" (3500) are
 *    separate collections holding the same books, so a story resolves to both.
 *    They are folded together by DISPLAY title, which is "Guided Reading" for
 *    both — that is what makes the chart read as Guided Reading vs Phonics vs
 *    Picture Books rather than splitting each one in two.
 *
 *  - Genuine multi-collection books. Some stories sit in two unrelated
 *    collections (e.g. Guided Reading AND Hidden Treasures). Since the log
 *    cannot say which one the reader came through, each story is attributed to
 *    exactly ONE collection — the lowest collection post id, which is stable
 *    across runs and picks the original over its regional twin. That keeps the
 *    chart a true breakdown of total reads; counting such a story under both
 *    would make the slices sum to more than the reads that happened.
 * ----------------------------------------------------------------
 */

// collection post id => display title (falls back to the post title)
function ebo_reporting_collection_names() {

    static $memo = null;
    if ($memo !== null) { return $memo; }

    $cache_key = 'ebo_reporting_collection_names';
    if (!isset($_GET['purge-cache'])) {
        $cached = get_transient($cache_key);
        if ($cached !== false) { return $memo = $cached; }
    }

    $names = [];
    foreach (get_posts([
        'post_type'      => 'collection',
        'post_status'    => ['publish', 'private'],
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ]) as $id) {
        $title = get_field('display_title', $id) ?: get_the_title($id);
        if ($title !== '') { $names[(int) $id] = $title; }
    }

    set_transient($cache_key, $names, 24 * HOUR_IN_SECONDS);
    return $memo = $names;

}

/**
 * Logged id => collection display title.
 *
 * Keyed by the value the activity log actually stores in $."Story ID", which is
 * normally a story post id but can be a book id, so both are resolved. One
 * collection per id (lowest collection post id) — see the note above.
 */
function ebo_reporting_story_collection_titles() {

    static $memo = null;
    if ($memo !== null) { return $memo; }

    $cache_key = 'ebo_reporting_story_collection_titles';
    if (!isset($_GET['purge-cache'])) {
        $cached = get_transient($cache_key);
        if ($cached !== false) { return $memo = $cached; }
    }

    global $wpdb;
    $names = ebo_reporting_collection_names();

    // lowest collection id wins, so the mapping is deterministic
    $chosen = [];
    $consider = function ($key, $collection_id) use (&$chosen) {
        $key = (string) $key;
        $collection_id = (int) $collection_id;
        if (!$collection_id) { return; }
        if (!isset($chosen[$key]) || $collection_id < $chosen[$key]) { $chosen[$key] = $collection_id; }
    };

    // stories, via the books that point at them
    $rows = $wpdb->get_results(
        "SELECT ns.meta_value AS story_id, cm.meta_value AS collection_id
           FROM {$wpdb->postmeta} ns
           JOIN {$wpdb->postmeta} cm
             ON cm.post_id = ns.post_id AND cm.meta_key = 'book_details_collection'
          WHERE ns.meta_key = 'native_story'"
    );
    foreach ($rows as $r) { $consider($r->story_id, $r->collection_id); }

    // and the books themselves, for rows that log a book id directly
    $rows = $wpdb->get_results(
        "SELECT post_id AS book_id, meta_value AS collection_id
           FROM {$wpdb->postmeta}
          WHERE meta_key = 'book_details_collection'"
    );
    foreach ($rows as $r) { $consider($r->book_id, $r->collection_id); }

    // resolve to display titles, which is what folds the regional twins together
    $titles = [];
    foreach ($chosen as $key => $collection_id) {
        if (isset($names[$collection_id])) { $titles[$key] = $names[$collection_id]; }
    }

    set_transient($cache_key, $titles, 24 * HOUR_IN_SECONDS);
    return $memo = $titles;

}

/**
 * SQL fragment restricting story-view rows to one collection display title.
 * Used by the cross-filter: a clicked slice has to narrow every other chart to
 * the books of that collection, and the twins share a display title, so every
 * collection id carrying that title is included.
 */
function ebo_reporting_collection_filter_sql($display_title) {

    global $wpdb;

    $ids = [];
    foreach (ebo_reporting_collection_names() as $id => $title) {
        if (mb_strtolower(trim($title), 'UTF-8') === mb_strtolower(trim($display_title), 'UTF-8')) { $ids[] = (int) $id; }
    }
    if (empty($ids)) { return ['where' => '', 'values' => []]; }

    $in = implode(', ', array_fill(0, count($ids), '%d'));

    // story ids reached through a book in one of those collections, plus book
    // ids sitting in one directly (a row can log either)
    $where =
        "(JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story ID\"')) IN (
              SELECT ns.meta_value
                FROM {$wpdb->postmeta} ns
                JOIN {$wpdb->postmeta} cm
                  ON cm.post_id = ns.post_id AND cm.meta_key = 'book_details_collection'
               WHERE ns.meta_key = 'native_story' AND cm.meta_value IN ({$in})
          )
          OR JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"Story ID\"')) IN (
              SELECT post_id
                FROM {$wpdb->postmeta}
               WHERE meta_key = 'book_details_collection' AND meta_value IN ({$in})
          ))";

    return ['where' => $where, 'values' => array_merge($ids, $ids)];

}

/**
 * ----------------------------------------------------------------
 * Read it Your Way — story views broken down by the FORMAT that was read.
 *
 * There is no single field carrying this. A 1062 payload can be any of:
 *
 *   {"Story ID":1755,"Story Title":"Big","Type":"read_along"}          <- format stated
 *   {"Story ID":13154,"Story Title":"Big - Flipbook","Type":"story"}   <- format only in the title
 *   {"Story ID":"","Story Title":""}                                    <- nothing at all
 *
 * so the format is resolved per row, best signal first:
 *
 *   1. $.Type, when it holds a real format rather than the generic "story"
 *   2. the format name suffixed onto $."Story Title" (how the older rows carry it)
 *   3. the logged id, when it is a book rather than a story — its own book_type
 *   4. the logged story, when all of its books share one format (unambiguous)
 *   5. otherwise "Unspecified" — a story with both a flipbook and a read-along
 *      genuinely cannot be attributed from the story id alone
 *
 * NB there is no learning_guide format: book_type is only flipbook, read_along,
 * embedded, link or coming_soon. Learning Guides is a GROUPING, and a guide is a
 * native_guide_url link on a book, whose clicks are logged under 1060 — so
 * guides cannot appear as a slice here.
 * ----------------------------------------------------------------
 */

// logged id => list of distinct formats of the books behind it
function ebo_reporting_story_formats() {

    static $memo = null;
    if ($memo !== null) { return $memo; }

    $cache_key = 'ebo_reporting_story_formats';
    if (!isset($_GET['purge-cache'])) {
        $cached = get_transient($cache_key);
        if ($cached !== false) { return $memo = $cached; }
    }

    global $wpdb;
    $formats = [];

    // stories, via the books pointing at them
    $rows = $wpdb->get_results(
        "SELECT ns.meta_value AS story_id, bt.meta_value AS book_type
           FROM {$wpdb->postmeta} ns
           JOIN {$wpdb->postmeta} bt
             ON bt.post_id = ns.post_id AND bt.meta_key = 'book_type'
          WHERE ns.meta_key = 'native_story'"
    );
    foreach ($rows as $r) {
        $key = (string) $r->story_id;
        $bt  = strtolower(trim((string) $r->book_type));
        if ($bt === '') { continue; }
        $formats[$key][$bt] = true;
    }

    // and books logged directly by their own id
    $rows = $wpdb->get_results(
        "SELECT post_id, meta_value AS book_type
           FROM {$wpdb->postmeta}
          WHERE meta_key = 'book_type'"
    );
    foreach ($rows as $r) {
        $bt = strtolower(trim((string) $r->book_type));
        if ($bt === '') { continue; }
        $formats[(string) $r->post_id][$bt] = true;
    }

    $out = [];
    foreach ($formats as $key => $set) { $out[$key] = array_keys($set); }

    set_transient($cache_key, $out, 24 * HOUR_IN_SECONDS);
    return $memo = $out;

}

/**
 * Format named at the end of a logged story title, e.g. "Big - Flipbook" or
 * "Just Right – Read-along". Matched against the known format labels only, so a
 * title that merely happens to end in a dashed word (a playlist name, a
 * collection, part of the title itself) is not mistaken for a format.
 */
function ebo_reporting_format_from_title($title) {

    // Titles are stored HTML-encoded — an en dash arrives as "&#8211;", so the
    // separator has to be decoded before it can be matched at all.
    $title = trim(html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($title === '') { return null; }

    foreach (ebo_reporting_book_type_labels() as $raw => $nice) {
        // hyphen, en dash or em dash, then the label, at the very end
        $pattern = '/[-\x{2013}\x{2014}]\s*' . preg_quote($nice, '/') . '\s*$/ui';
        if (preg_match($pattern, $title)) { return $raw; }
    }

    return null;

}
