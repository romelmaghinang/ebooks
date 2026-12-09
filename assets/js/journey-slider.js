/**
 * ----------------------------------------------------------------
 * Learning Journey slider — public home and member home
 * Draws the member trail map's real zone art and journey books as one long
 * track, then slides through it a "page" at a time. A narrow screen pages a
 * third of a zone at a time (a whole zone scaled to a phone makes the books
 * too small to read); wider ones page `pageZones` of a zone. One dot per
 * zone either way.
 *
 * Two modes, set by what ebo_journey_slider carries:
 *  - public home: every book in colour, no progress, and it moves on to the
 *    next dot (zone) every 5 seconds while the visitor is idle, back to the
 *    first after the last (arrows, dots, swipe and the keyboard restart
 *    that wait)
 *  - member home: each book shows the member's state (done / open / locked)
 *    and stars, opens on the Learning Journey page, and the slider starts on
 *    the member's current book with no autoplay
 * ----------------------------------------------------------------
 */
(function () {

    if (typeof ebo_journey_slider === 'undefined') return;

    var cfg  = ebo_journey_slider;
    var root = document.querySelector('.journey-slider');
    if (!root) return;

    var nodes = cfg.nodes || [];
    var zones = cfg.zoneImages || [];
    if (!nodes.length || !zones.length) { root.hidden = true; return; }

    // Native size of one zone image's band (see learning-journey-map.js:
    // each zone-N.png is a 2x export of a 1120x392 band holding 5 books)
    var ZONE_W   = 1120;
    var MAP_H    = 392;
    var PER_ZONE = 5;
    var IDLE_MS  = 5000;

    // Where each book sits on the road, in track coordinates. These are the
    // positions learning-journey-map.js ends up with for a 30-book journey
    // (its sine layout snapped onto the traced road, plus its hand-placed
    // overrides), computed once and copied here so these pages don't need
    // the member map's whole road-tracing code. A journey with more books
    // than this only shows its first 30.
    var POSITIONS = [
        [187.9, 258.7], [423.6, 252.2], [644.9, 306.5], [867.8, 305.9], [1055.6, 309.8],
        [1262.8, 301.4], [1474, 207], [1709.1, 153], [1934.7, 152.8], [2164, 145],
        [2385.2, 144.8], [2628, 310], [2800.7, 312], [3028, 280], [3284, 321],
        [3475.2, 310], [3716.9, 298.6], [3930.9, 326.2], [4165.8, 237], [4407.6, 136.5],
        [4591, 124.5], [4840, 270], [5051.5, 143.2], [5302.3, 197], [5491.9, 131.7],
        [5712.8, 153], [5946.4, 234.4], [6210.5, 137], [6403.3, 190], [6661, 180]
    ];

    // ---- the road (member home's walk) ----------------------------------
    // learning-journey-map.js's road centreline per zone (ZONE_PATHS, in each
    // 1120x392 band's own space), copied as POSITIONS is. Stitched into one
    // curve and measured the same way there (buildTrail / computeNodeDist),
    // so the character walks the road the Learning Journey page's does, not
    // straight from book to book.
    var ZONE_PATHS = [
        [[0.0,260.0], [70.0,258.0], [140.0,250.0], [172.0,205.0], [178.0,175.0], [178.0,133.0], [186.5,110.5], [201.0,91.5], [221.5,77.0], [244.5,65.5], [268.5,56.5], [292.5,49.5], [316.5,43.5], [340.5,37.5], [364.5,32.5], [388.5,29.5], [412.5,26.5], [436.5,24.5], [460.5,24.0], [484.5,24.0], [508.5,25.5], [532.0,31.0], [552.0,42.0], [560.0,60.0], [551.5,79.5], [533.5,95.5], [512.5,109.0], [493.0,123.5], [473.5,138.0], [454.5,154.5], [437.5,173.5], [424.5,194.5], [417.0,217.5], [417.0,241.5], [425.5,264.0], [441.0,282.5], [461.5,296.5], [484.5,308.5], [508.5,317.0], [532.5,321.5], [556.5,322.5], [580.5,322.0], [604.5,318.5], [628.5,311.0], [652.0,299.5], [671.5,284.5], [686.5,265.0], [698.5,241.5], [707.5,217.5], [714.0,193.5], [721.5,169.5], [732.0,145.5], [745.0,123.0], [762.0,105.0], [783.5,92.0], [807.0,82.5], [831.0,77.5], [855.0,74.5], [879.0,73.0], [903.0,72.0], [927.0,73.0], [951.0,77.0], [975.0,82.5], [997.0,91.0], [1012.0,107.0], [1015.0,128.5], [1006.0,149.5], [990.0,168.0], [971.5,185.0], [953.0,200.5], [934.5,217.5], [916.5,235.5], [898.5,253.5], [880.5,271.5], [869.0,291.0], [874.0,309.5], [894.0,319.5], [918.0,322.0], [942.0,322.5], [966.0,322.0], [990.0,319.5], [1014.0,316.5], [1038.0,313.0], [1062.0,309.0], [1086.0,306.0], [1105.5,303.0], [1116.0,301.5]], // meadow
        [[0.0,301.5], [24.0,303.5], [48.0,305.5], [72.0,306.0], [96.0,306.0], [120.0,306.0], [140.5,301.0], [149.5,285.5], [148.0,262.5], [143.5,238.5], [140.5,214.5], [138.0,190.5], [136.5,166.5], [136.0,142.5], [137.5,118.5], [143.5,95.5], [154.5,75.5], [173.5,61.0], [196.5,53.0], [220.5,50.5], [244.5,53.5], [268.0,60.0], [289.0,72.0], [306.0,89.5], [319.5,111.5], [331.0,135.0], [341.0,159.0], [348.0,183.0], [354.0,207.0], [360.0,231.0], [367.5,255.0], [379.0,277.5], [396.0,295.0], [417.5,305.0], [441.0,309.5], [465.0,309.0], [489.0,304.5], [513.0,298.0], [535.5,289.5], [555.0,276.5], [571.5,258.5], [584.5,236.5], [592.0,213.0], [594.0,189.0], [591.0,165.0], [587.5,141.0], [587.0,117.0], [590.0,93.0], [598.0,70.0], [613.0,50.5], [633.5,37.0], [657.0,29.5], [681.0,27.0], [705.0,28.5], [729.0,34.0], [752.0,44.5], [772.0,59.5], [788.0,78.0], [800.5,100.5], [810.5,124.5], [816.5,148.5], [820.0,172.5], [824.0,196.5], [830.5,220.5], [840.0,243.0], [854.5,262.0], [874.0,275.5], [897.0,284.0], [921.0,287.5], [945.0,286.5], [968.5,281.0], [989.5,270.0], [1006.5,253.5], [1019.5,232.0], [1029.5,208.5], [1035.5,184.5], [1039.0,160.5], [1043.0,136.5], [1049.5,113.5], [1061.5,93.0], [1079.5,79.0], [1100.5,72.5], [1119.0,72.0]], // desert
        [[0.0,69.0], [24.0,69.5], [48.0,71.5], [72.0,74.5], [96.0,80.5], [118.0,91.0], [134.5,108.5], [142.5,130.5], [146.5,154.5], [149.5,178.5], [152.5,202.5], [158.0,226.5], [166.0,250.0], [178.0,271.5], [195.5,288.5], [217.5,301.0], [241.5,308.5], [265.5,313.0], [289.5,315.5], [313.5,316.5], [337.5,316.5], [361.5,316.5], [385.5,316.0], [409.5,314.0], [433.5,312.5], [457.5,312.0], [481.5,312.0], [505.5,312.0], [529.5,312.0], [553.5,312.0], [577.5,312.0], [601.5,313.0], [625.5,314.5], [649.5,314.5], [673.5,313.0], [697.5,311.0], [721.5,308.0], [745.5,302.5], [769.0,293.0], [791.0,279.5], [809.0,262.0], [822.0,241.0], [830.0,217.5], [833.5,193.5], [835.5,169.5], [841.0,145.5], [850.0,121.5], [861.5,98.5], [876.0,78.0], [895.0,64.0], [918.0,58.0], [942.0,61.5], [964.5,72.5], [982.5,89.5], [995.5,111.5], [1005.5,135.0], [1011.5,159.0], [1014.0,183.0], [1016.0,207.0], [1018.0,231.0], [1021.0,255.0], [1027.5,278.5], [1040.5,298.0], [1060.0,311.5], [1083.0,318.0], [1104.0,319.5], [1119.0,319.5]], // lava
        [[0.0,319.5], [24.0,319.5], [48.0,318.5], [72.0,316.0], [96.0,313.5], [120.0,309.0], [144.0,303.0], [167.5,296.5], [189.0,286.0], [206.0,268.5], [218.5,246.0], [227.5,222.0], [234.0,198.0], [241.0,174.0], [250.0,150.5], [262.0,128.5], [278.5,110.5], [299.5,96.5], [322.5,85.5], [346.5,79.0], [370.5,76.0], [394.5,74.0], [418.5,72.0], [442.5,72.5], [466.5,74.5], [490.5,77.5], [514.0,83.5], [535.5,94.0], [550.0,111.0], [553.0,133.5], [545.0,156.0], [529.5,174.0], [510.0,187.5], [489.0,199.5], [467.5,211.5], [444.0,223.5], [420.5,235.5], [398.5,247.5], [378.5,260.5], [362.0,276.0], [356.0,295.0], [367.0,312.0], [388.5,323.5], [412.5,329.5], [436.5,332.5], [460.5,334.0], [484.5,334.5], [508.5,334.5], [532.5,333.5], [556.5,329.5], [580.5,323.5], [604.5,314.5], [627.0,301.5], [646.5,285.0], [663.0,266.0], [676.5,244.0], [688.5,220.5], [700.5,196.5], [713.5,175.0], [731.0,159.0], [752.5,153.0], [773.5,160.0], [788.5,178.0], [798.0,201.0], [803.5,225.0], [808.0,249.0], [813.0,273.0], [821.0,296.5], [834.5,316.0], [854.5,329.0], [877.5,332.5], [901.5,327.0], [924.0,316.0], [943.5,301.0], [960.0,282.5], [972.5,260.5], [979.0,237.0], [982.5,213.0], [987.5,189.5], [997.0,168.0], [1014.0,152.0], [1036.5,142.0], [1060.5,135.0], [1084.5,130.5], [1105.0,128.5], [1119.0,127.5]], // frost
        [[3.0,124.5], [27.0,124.5], [51.0,124.5], [75.0,124.5], [99.0,124.5], [123.0,124.5], [147.0,125.0], [170.5,128.5], [192.0,138.5], [209.0,155.5], [222.0,176.5], [234.0,198.0], [247.0,218.5], [262.0,236.5], [280.5,252.5], [303.0,264.0], [327.0,270.0], [351.0,269.5], [375.0,263.0], [398.0,252.0], [418.0,239.0], [437.5,224.5], [457.0,209.5], [476.0,195.0], [495.0,181.0], [515.0,168.0], [536.5,156.0], [559.5,146.0], [583.5,142.5], [606.5,149.5], [625.0,165.0], [639.0,186.5], [649.5,210.0], [658.0,234.0], [666.0,258.0], [675.5,282.0], [687.0,304.5], [703.0,322.0], [723.5,331.0], [745.0,327.5], [764.0,314.0], [779.5,294.5], [792.0,271.5], [803.5,247.5], [813.5,223.5], [820.5,199.5], [826.5,175.5], [832.5,151.5], [839.5,128.0], [850.0,107.0], [867.0,92.0], [889.5,85.0], [913.5,87.0], [937.5,95.5], [961.5,106.5], [985.5,118.5], [1009.5,130.5], [1033.5,142.0], [1057.5,149.5], [1081.5,152.5], [1102.5,153.0], [1117.5,153.0]], // tropical
        [[0.0,153.0], [24.0,153.0], [48.0,153.0], [72.0,153.0], [96.0,153.0], [120.0,153.0], [144.0,153.0], [168.0,153.0], [192.0,153.0], [216.0,153.0], [240.0,154.0], [264.0,158.0], [287.0,165.5], [306.5,178.5], [322.0,197.5], [335.5,219.0], [351.5,240.5], [370.0,257.5], [392.0,267.5], [415.5,268.5], [439.5,262.5], [463.0,251.0], [485.0,235.0], [504.5,218.5], [523.0,203.0], [541.5,186.0], [560.5,169.5], [580.0,155.0], [600.0,140.5], [622.5,128.5], [646.5,119.5], [670.5,115.0], [694.5,115.0], [718.5,119.0], [742.0,126.0], [764.0,137.5], [783.0,152.5], [799.5,170.5], [813.0,192.0], [825.5,213.5], [839.5,232.5], [857.5,249.5], [878.5,262.0], [901.5,268.0], [925.5,267.5], [949.0,262.0], [971.5,253.0], [992.5,241.0], [1013.0,226.0], [1032.0,208.5], [1047.5,191.5], [1057.5,175.5], [1120.0,175.5]], // autumn village (last point extended to 1120 — the prototype's own array ends a little short at 1057.5)
    ];

    function crPoint(p0, p1, p2, p3, t) {
        var t2 = t * t, t3 = t2 * t;
        function c(a, b, cc, d) { return 0.5 * ((2 * b) + (-a + cc) * t + (2 * a - 5 * b + 4 * cc - d) * t2 + (-a + 3 * b - 3 * cc + d) * t3); }
        return { x: c(p0.x, p1.x, p2.x, p3.x), y: c(p0.y, p1.y, p2.y, p3.y) };
    }

    // the zones laid end to end (a 30-book journey's bands are each exactly
    // one 1120px zone), through Catmull-Rom, measured along its length
    function buildTrail() {
        var ctrl = [];
        ZONE_PATHS.forEach(function (tmpl, zi) {
            tmpl.forEach(function (pt, k) {
                if (zi > 0 && k === 0) return;   // shares the last zone's end point
                ctrl.push({ x: zi * ZONE_W + pt[0], y: pt[1] });
            });
        });
        var pts = [];
        for (var i = 0; i < ctrl.length - 1; i++) {
            var p0 = ctrl[Math.max(0, i - 1)], p1 = ctrl[i], p2 = ctrl[i + 1], p3 = ctrl[Math.min(ctrl.length - 1, i + 2)];
            for (var s = 0; s < 10; s++) { pts.push(crPoint(p0, p1, p2, p3, s / 10)); }
        }
        pts.push({ x: ctrl[ctrl.length - 1].x, y: ctrl[ctrl.length - 1].y });
        pts[0].d = 0;
        for (var j = 1; j < pts.length; j++) { pts[j].d = pts[j - 1].d + Math.hypot(pts[j].x - pts[j - 1].x, pts[j].y - pts[j - 1].y); }
        return pts;
    }

    function trailPointAt(trail, d) {
        if (d <= 0) { return trail[0]; }
        var last = trail[trail.length - 1];
        if (d >= last.d) { return last; }
        var lo = 0, hi = trail.length - 1;
        while (hi - lo > 1) { var mid = (lo + hi) >> 1; if (trail[mid].d <= d) { lo = mid; } else { hi = mid; } }
        var a = trail[lo], b = trail[hi], t = (d - a.d) / (b.d - a.d || 1);
        return { x: a.x + (b.x - a.x) * t, y: a.y + (b.y - a.y) * t };
    }

    // each book's distance along the road: learning-journey-map.js's nearest
    // point to its sine layout (224px apart from 112px, 196 +/- 110), only
    // ever forward of the book before, so a walk never doubles back
    function nodeDistances(trail, count) {
        var total = trail[trail.length - 1].d, out = [], cursor = 0;
        for (var i = 0; i < count; i++) {
            var px = 112 + i * 224, py = 196 + 110 * Math.sin(i * 0.5);
            var ceiling = total - (count - i - 1) * 10, best = Infinity, bestD = cursor;
            for (var k = 0; k < trail.length; k++) {
                var t = trail[k];
                if (t.d < cursor || t.d > ceiling) { continue; }
                var dd = (t.x - px) * (t.x - px) + (t.y - py) * (t.y - py);
                if (dd < best) { best = dd; bestD = t.d; }
            }
            out.push(bestD);
            cursor = bestD;
        }
        return out;
    }

    var TRAIL     = null;   // built on the first walk
    var NODE_DIST = null;

    nodes = nodes.slice(0, Math.min(POSITIONS.length, zones.length * PER_ZONE));
    var zoneCount = Math.ceil(nodes.length / PER_ZONE);
    var trackW    = zoneCount * ZONE_W;

    var member    = nodes.some(function (n) { return !!n.state; });
    // wp_localize_script() hands numbers over as strings
    var current   = member && cfg.current !== undefined && cfg.current !== '' ? Math.min(parseInt(cfg.current, 10), nodes.length - 1) : -1;
    var autoplay  = !member;
    var pageZones = parseFloat(cfg.pageZones) || 1;   // desktop page width, in zones

    var viewport = root.querySelector('.journey-slider__viewport');
    var track    = root.querySelector('.journey-slider__track');
    var dotsWrap = root.querySelector('.journey-slider__dots');
    var prevBtn  = root.querySelector('.journey-slider__arrow--prev');
    var nextBtn  = root.querySelector('.journey-slider__arrow--next');

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var STAR = '<svg viewBox="0 0 24 24" aria-hidden="true"><polygon points="12,2 15,9 22,9.5 16.5,14 18.5,21 12,17 5.5,21 7.5,14 2,9.5 9,9"/></svg>';
    var LOCK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 9h-1V7a4 4 0 0 0-8 0v2H7a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2zm-7-2a2 2 0 0 1 4 0v2h-4V7z" fill="currentColor"/></svg>';
    var TICK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9.5 16.2 5.3 12l-1.4 1.4 5.6 5.6 11-11-1.4-1.4z" fill="currentColor"/></svg>';

    // ---- build the track ------------------------------------------------

    track.style.width  = trackW + 'px';
    track.style.height = MAP_H + 'px';

    for (var z = 0; z < zoneCount; z++) {
        var zone = document.createElement('div');
        zone.className = 'journey-slider__zone';
        zone.style.left = (z * ZONE_W) + 'px';
        zone.style.backgroundImage = "url('" + zones[z] + "')";
        track.appendChild(zone);
    }

    nodes.forEach(function (n, i) {
        var tag  = n.url ? 'a' : 'div';
        var node = document.createElement(tag);
        node.className = 'journey-slider__node' +
            (n.state ? ' is-' + n.state : '') +
            (i === current ? ' is-current' : '');
        node.style.left = POSITIONS[i][0] + 'px';
        node.style.top  = POSITIONS[i][1] + 'px';
        node.setAttribute('data-index', i);

        if (n.url) {
            node.href = n.url;
            var said = n.state === 'completed' ? ', completed' : n.state === 'locked' ? ', locked' : '';
            node.setAttribute('aria-label', n.title + (i === current ? ', you are here' : said));
        }

        var html = '<span class="journey-slider__cover">' +
                    (n.image_url ? '<img src="' + escapeHtml(n.image_url) + '" alt="" loading="lazy" />' : '');
        if (n.state === 'completed')   { html += '<span class="journey-slider__badge is-done">' + TICK + '</span>'; }
        else if (n.state === 'locked') { html += '<span class="journey-slider__badge is-locked">' + LOCK + '</span>'; }
        html += '</span>';
        if (member && n.state !== 'locked') {
            html += '<span class="journey-slider__stars">';
            for (var s = 0; s < 5; s++) { html += '<span class="' + (s < (n.stars || 0) ? 'is-on' : '') + '">' + STAR + '</span>'; }
            html += '</span>';
        }
        html += '<span class="journey-slider__title">' + escapeHtml(n.title) + '</span>';
        node.innerHTML = html;
        track.appendChild(node);

        // "Level N" over a level's first book: on the map beside the book, not
        // in it, so it can sit in front of the character as the Learning
        // Journey page's tag does (.ljm-node__level-tag) -- a book's own
        // children can't rise above the character, the book being a layer of
        // its own (its transform)
        if (n.level_label) {
            var lvTag = document.createElement('span');
            lvTag.className = 'journey-slider__level';
            lvTag.setAttribute('aria-hidden', 'true');
            lvTag.textContent = n.level_label;
            lvTag.style.left = POSITIONS[i][0] + 'px';
            lvTag.style.top  = POSITIONS[i][1] + 'px';
            track.appendChild(lvTag);
        }
    });

    // the member's character, standing just above their current book: it
    // bobs gently while it waits and hops when it walks, as on the Learning
    // Journey page's map (learning-journey-map.css .ljm-player). The wrapper
    // is placed (left/top); .journey-slider__player-body turns it to face the
    // way it walks; the img bobs or hops; the shadow stays on the ground.
    var playerEl  = null;
    var playerIdx = current;
    if (current >= 0 && cfg.playerImg) {
        playerEl = document.createElement('div');
        playerEl.className = 'journey-slider__player';
        playerEl.setAttribute('aria-hidden', 'true');
        playerEl.innerHTML = '<span class="journey-slider__player-shadow"></span>' +
            '<span class="journey-slider__player-body"><img src="' + escapeHtml(cfg.playerImg) + '" alt="" /></span>';
        playerEl.style.left = POSITIONS[current][0] + 'px';
        playerEl.style.top  = POSITIONS[current][1] + 'px';
        track.appendChild(playerEl);
        root.classList.add('has-player');
    }

    // ---- level buttons (member home) -------------------------------------
    // The Learning Journey page's "Level 1 ... Level 18-20" strip under the
    // map, same look (journey-slider.css mirrors learning-journey-map.css):
    // green once every book in the level is done, yellow for the level on
    // screen. Each level starts at the book carrying its level_label.

    var levelsWrap = root.querySelector('.journey-slider__levels');
    var levels     = [];   // [{ label, start, end, btn }]

    if (levelsWrap && member) {
        nodes.forEach(function (n, i) {
            if (n.level_label || !levels.length) { levels.push({ label: n.level_label || 'Level 1', start: i }); }
            levels[levels.length - 1].end = i;
        });
        levels.forEach(function (lv, li) {
            var done = true;
            for (var k = lv.start; k <= lv.end; k++) { if (nodes[k].state !== 'completed') { done = false; } }
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'journey-slider__level-btn' + (done ? ' is-done' : '');
            btn.setAttribute('aria-label', 'Jump to ' + lv.label + (done ? ', completed' : ''));
            // full "Level N-M" on wider screens, a plain position number on phones (CSS swaps them)
            btn.innerHTML = '<span class="journey-slider__level-full">' + escapeHtml(lv.label) + '</span>' +
                            '<span class="journey-slider__level-short" aria-hidden="true">' + (li + 1) + '</span>';
            // centre the level's first book (a page-sized step could leave it
            // at the edge, with a neighbouring level's book in the middle)
            btn.addEventListener('click', function () { go(POSITIONS[lv.start][0] - pageW / 2, li); });
            lv.btn = btn;
            levelsWrap.appendChild(btn);
        });
        levelsWrap.hidden = false;
    }

    // highlight level `pick` (the button just clicked), or else the level
    // whose book sits nearest the middle of what's on screen -- a clicked
    // level near the track's end can't be centred, so its neighbour may be nearer
    function markLevel(centreX, pick) {
        if (!levels.length) return;
        var best = 0;
        for (var i = 1; i < nodes.length; i++) {
            if (Math.abs(POSITIONS[i][0] - centreX) < Math.abs(POSITIONS[best][0] - centreX)) { best = i; }
        }
        levels.forEach(function (lv, li) {
            var on = pick !== undefined ? li === pick : best >= lv.start && best <= lv.end;
            lv.btn.classList.toggle('is-active', on);
            if (on) { lv.btn.setAttribute('aria-current', 'true'); } else { lv.btn.removeAttribute('aria-current'); }
        });
    }

    // ---- pages ------------------------------------------------------------

    // The map can sit at any offset (a level button centres its book); the
    // arrows, swipes, keys and autoplay step a page (pageW) from wherever it
    // is, wrapping from one end to the other.
    var pageW  = 0;   // track px on screen at once
    var offset = 0;   // track x at the viewport's left edge

    function maxOffset() { return Math.max(0, trackW - pageW); }
    function clampOff(o) { return Math.max(0, Math.min(maxOffset(), o)); }

    function stepOffset(dir) {
        if (dir > 0) { return offset >= maxOffset() - 1 ? 0 : offset + pageW; }
        return offset <= 1 ? maxOffset() : offset - pageW;
    }

    // the page's CSS can ask the map to fill the viewport's height instead of
    // keeping its own shape (--js-fit: 1 -- member home, so the map matches
    // the collections rail beside it); the page width then follows the height
    function fitsHeight() {
        return window.getComputedStyle(viewport).getPropertyValue('--js-fit').trim() === '1';
    }

    function layout() {
        var fit      = fitsHeight() && viewport.clientHeight > 0;
        var narrow   = viewport.clientWidth < 700;
        var newPageW = fit ? viewport.clientWidth * MAP_H / viewport.clientHeight
                     : narrow ? ZONE_W / 3 : ZONE_W * pageZones;
        newPageW = Math.min(newPageW, trackW);
        if (Math.abs(newPageW - pageW) > 0.5) {
            // keep roughly the same spot on the map when the page size changes
            // (first time: centred on the member's current book)
            var x = pageW ? offset + pageW / 2 : (current >= 0 ? POSITIONS[current][0] : 0);
            pageW  = newPageW;
            offset = x - pageW / 2;
            if (!dotsWrap.children.length) { buildDots(); }
        }
        viewport.style.aspectRatio = fit ? '' : pageW + ' / ' + MAP_H;
        var scale = viewport.clientWidth / pageW;
        track.style.setProperty('--js-scale', scale);
        // books never shrink below 80% of their size, or phone labels get
        // unreadable, and never grow past 130% when a fitted map zooms in
        track.style.setProperty('--js-node', Math.max(0.8 / scale, Math.min(1, 1.3 / scale)));
        show(offset, false);
    }

    function buildDots() {
        dotsWrap.innerHTML = '';
        // one dot per zone, opening on that zone
        for (var zi = 0; zi < zoneCount; zi++) {
            var dot = document.createElement('button');
            dot.type = 'button';
            dot.className = 'journey-slider__dot';
            dot.setAttribute('aria-label', 'Show part ' + (zi + 1) + ' of ' + zoneCount);
            dot.addEventListener('click', (function (target) {
                return function () { go(target * ZONE_W); };
            })(zi));
            dotsWrap.appendChild(dot);
        }
    }

    function show(o, animate, pickLevel) {
        offset = clampOff(o);
        var scale = parseFloat(track.style.getPropertyValue('--js-scale')) || 1;
        track.style.transition = (animate && !reduceMotion) ? '' : 'none';
        track.style.transform = 'translateX(' + (-offset * scale) + 'px) scale(' + scale + ')';
        var activeZone = Math.min(zoneCount - 1, Math.floor((offset + pageW / 2) / ZONE_W));
        Array.prototype.forEach.call(dotsWrap.children, function (d, i) {
            if (i === activeZone) { d.setAttribute('aria-current', 'true'); } else { d.removeAttribute('aria-current'); }
        });
        markLevel(offset + pageW / 2, pickLevel);

        // tell the page when the map moves into a different zone (the home
        // pages tint their background from that zone's art -- journey-background.js). The
        // first one fires before other scripts listen, so data-zone keeps it.
        if (String(activeZone) !== root.getAttribute('data-zone')) {
            root.setAttribute('data-zone', activeZone);
            root.setAttribute('data-zone-image', zones[activeZone]);
            root.dispatchEvent(new CustomEvent('journeyzone', { bubbles: true, detail: { zone: activeZone, image: zones[activeZone] } }));
        }
    }

    // ---- autoplay (public home): the next dot every 5s while idle -------

    // where the next dot opens (as a click on it would), or the first dot's
    // once the last is showing -- or once the next can't move the map any
    // further, as the last zones can sit inside one wide page
    function nextDotOffset() {
        var activeZone = parseInt(root.getAttribute('data-zone'), 10) || 0;
        if (activeZone >= zoneCount - 1) { return 0; }
        var o = clampOff((activeZone + 1) * ZONE_W);
        return Math.abs(o - offset) < 1 ? 0 : o;
    }

    var timer  = null;
    var paused = false; // pointer over / focus inside the slider

    function schedule() {
        clearTimeout(timer);
        if (!autoplay || reduceMotion || paused || document.hidden) return;
        timer = setTimeout(function () { show(nextDotOffset(), true); schedule(); }, IDLE_MS);
    }

    // a manual move counts as activity: the 5s idle wait starts again from it
    function go(o, pickLevel) { show(o, true, pickLevel); schedule(); }
    function step(dir) { go(stepOffset(dir)); }

    prevBtn.addEventListener('click', function () { step(-1); });
    nextBtn.addEventListener('click', function () { step(1); });

    root.addEventListener('mouseenter', function () { paused = true; schedule(); });
    root.addEventListener('mouseleave', function () { paused = false; schedule(); });
    root.addEventListener('focusin',    function (e) {
        paused = true;
        // tabbing to a book off-screen brings its page into view
        var n = e.target.closest && e.target.closest('.journey-slider__node');
        if (n) {
            var x = parseFloat(n.style.left);
            if (x < offset || x > offset + pageW) { show(x - pageW / 2, true); viewport.scrollLeft = 0; }
        }
        schedule();
    });
    root.addEventListener('focusout',   function (e) { if (!root.contains(e.relatedTarget)) { paused = false; schedule(); } });
    document.addEventListener('visibilitychange', schedule);

    root.addEventListener('keydown', function (e) {
        if (e.target.closest && e.target.closest('.lj-modal')) return;   // the lock popup sits inside the map: its keys aren't the map's
        if (e.key === 'ArrowLeft')  { e.preventDefault(); step(-1); }
        if (e.key === 'ArrowRight') { e.preventDefault(); step(1); }
    });

    // ---- drag (mouse and touch) -------------------------------------------
    // The map follows the pointer while it's held down and dragged sideways,
    // and a quick flick carries it on a little when let go. It only becomes a
    // drag after DRAG_START px, so a plain click / tap on a book still opens
    // it; the click that ends a real drag is swallowed. Up-and-down on a touch
    // screen is still the page's scroll (touch-action: pan-y in the CSS).
    var DRAG_START = 6;      // px before a press becomes a drag
    var FLICK_MS   = 260;    // how far a flick carries: its speed x this
    var drag = null;         // { id, x, off, moved, lastX, lastT, v }
    var justDragged = false;

    function dragScale() { return parseFloat(track.style.getPropertyValue('--js-scale')) || 1; }

    viewport.addEventListener('pointerdown', function (e) {
        if (walking || (e.pointerType === 'mouse' && e.button !== 0)) return;
        if (e.target.closest && e.target.closest('.lj-modal')) return;
        drag = { id: e.pointerId, x: e.clientX, off: offset, moved: false, lastX: e.clientX, lastT: e.timeStamp, v: 0 };
    });

    viewport.addEventListener('pointermove', function (e) {
        if (!drag || e.pointerId !== drag.id) return;
        var dx = e.clientX - drag.x;
        if (!drag.moved) {
            if (Math.abs(dx) < DRAG_START) return;
            drag.moved = true;
            paused = true;
            clearTimeout(timer);
            root.classList.add('is-dragging');
            track.style.transition = 'none';
            try { viewport.setPointerCapture(e.pointerId); } catch (err) {}
        }
        // px per ms, smoothed, for the flick on release
        var dt = e.timeStamp - drag.lastT;
        if (dt > 0) { drag.v = 0.8 * ((e.clientX - drag.lastX) / dt) + 0.2 * drag.v; }
        drag.lastX = e.clientX;
        drag.lastT = e.timeStamp;
        show(drag.off - dx / dragScale(), false);
    });

    function endDrag(e) {
        if (!drag || e.pointerId !== drag.id) return;
        var d = drag;
        drag = null;
        if (!d.moved) return;
        root.classList.remove('is-dragging');
        justDragged = true;
        setTimeout(function () { justDragged = false; }, 0);
        // a pause before letting go means no flick
        var v = e.timeStamp - d.lastT > 80 ? 0 : d.v;
        if (Math.abs(v) > 0.2 && !reduceMotion) { show(offset - (v * FLICK_MS) / dragScale(), true); }
        paused = root.matches(':hover') || root.contains(document.activeElement);
        schedule();
    }
    viewport.addEventListener('pointerup', endDrag);
    viewport.addEventListener('pointercancel', endDrag);

    // the click at the end of a drag isn't a click on whatever was under it
    viewport.addEventListener('click', function (e) {
        if (!justDragged) return;
        e.preventDefault();
        e.stopPropagation();
    }, true);
    // the browser's own image / link dragging would steal the gesture
    viewport.addEventListener('dragstart', function (e) { e.preventDefault(); });

    var resizeTimer = null;
    function relayout() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(layout, 120);
    }
    window.addEventListener('resize', relayout);
    // a fitted map changes size with whatever sets its height (the rail's
    // images loading, fonts), not only with the window
    if (window.ResizeObserver) { new ResizeObserver(relayout).observe(viewport); }

    layout();
    schedule();

    // ---- the walk (member home) -------------------------------------------
    // As on the Learning Journey page: click a book (one that isn't locked)
    // and the character walks there along the road, the map following it,
    // pauses a beat on arrival, then the book opens. The Learning Journey
    // map walks its traced road between neighbouring books only; this one
    // walks the same road (ZONE_PATHS above) past each book in between --
    // 2 s for the next book, as there, a little longer for each one
    // further, never past 4 s. Reduced motion,
    // a click on the book it's already at, or a ctrl / cmd / middle click
    // just open the book as before.

    var ARRIVE_PAUSE_MS = 900;   // learning-journey-map.js's beat on arrival
    var walking = false;

    function walkTo(toIdx, done) {
        var fromIdx = playerIdx;
        if (!TRAIL) { TRAIL = buildTrail(); NODE_DIST = nodeDistances(TRAIL, POSITIONS.length); }
        var d0 = NODE_DIST[fromIdx], d1 = NODE_DIST[toIdx];
        var origin = { x: POSITIONS[fromIdx][0], y: POSITIONS[fromIdx][1] };
        var target = { x: POSITIONS[toIdx][0],   y: POSITIONS[toIdx][1] };
        var books    = Math.abs(toIdx - fromIdx);
        var duration = Math.min(4000, 2000 + 600 * (books - 1));
        var scale    = parseFloat(track.style.getPropertyValue('--js-scale')) || 1;
        var start    = null;

        walking = true;
        playerEl.classList.add('is-walking');
        track.style.transition = 'none';

        function frame(now) {
            if (start === null) { start = now; }
            var raw   = Math.min(1, (now - start) / duration);
            var eased = raw < 0.5 ? 2 * raw * raw : 1 - Math.pow(-2 * raw + 2, 2) / 2;   // the LJ map's ease-in-out
            var d     = d0 + (d1 - d0) * eased;
            var road  = trailPointAt(TRAIL, d);
            // as learning-journey-map.js: ease off the book it leaves over the
            // first 28%, follow the road, then settle onto the book it reaches
            // over the last 28% (a book can sit a little off the road's middle)
            var release = raw > 0.28 ? 0 : 1 - raw / 0.28;
            var snap    = raw < 0.72 ? 0 : (raw - 0.72) / 0.28;
            var x = road.x + (target.x - road.x) * snap, y = road.y + (target.y - road.y) * snap;
            x += (origin.x - x) * release;
            y += (origin.y - y) * release;
            playerEl.style.left = x + 'px';
            playerEl.style.top  = y + 'px';
            // faces the way the road goes just ahead (it winds back on itself)
            var ahead = trailPointAt(TRAIL, d + (d1 >= d0 ? 8 : -8));
            if (ahead.x < road.x - 0.5) { playerEl.classList.add('is-facing-left'); }
            else if (ahead.x > road.x + 0.5) { playerEl.classList.remove('is-facing-left'); }
            // the map follows, keeping the character in the middle
            offset = clampOff(x - pageW / 2);
            track.style.transform = 'translateX(' + (-offset * scale) + 'px) scale(' + scale + ')';

            if (raw < 1) { requestAnimationFrame(frame); return; }
            playerEl.classList.remove('is-walking');
            playerEl.style.left = target.x + 'px';
            playerEl.style.top  = target.y + 'px';
            playerIdx = toIdx;
            show(offset, false);   // settle the dots, level buttons and page colour on where it ended
            walking = false;
            if (done) { done(); }
        }
        requestAnimationFrame(frame);
    }

    if (member && playerEl) {
        track.addEventListener('click', function (e) {
            var el = e.target.closest && e.target.closest('a.journey-slider__node');
            if (!el || el.classList.contains('is-locked')) return;   // locked: the lock popup below
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;   // new tab etc.: as before
            var idx = parseInt(el.getAttribute('data-index'), 10);
            if (isNaN(idx) || idx === playerIdx || reduceMotion) return;   // already there / no motion: open it
            e.preventDefault();
            if (walking) return;
            var href = el.getAttribute('href');
            walkTo(idx, function () { setTimeout(function () { window.location.href = href; }, ARRIVE_PAUSE_MS); });
        });
    }

    // ---- locked books (member home) -------------------------------------
    // The Learning Journey page's own lock popup (#lj-lock-modal, same markup
    // and lj-lock-modal.css), driven the way learning-journey.js drives it: a
    // locked book opens it instead of its page; "Unlock Anyway" shows
    // hCaptcha when the site has a key (its script loads on the first request
    // only), then ebo_lj_unlock_recaptcha unlocks the book and the member goes
    // straight to it on the Learning Journey page, where the trail map walks
    // the player there (the ebo_lj_justUnlocked hand-off the page uses after
    // its own reload). A failed unlock just resets the button, as there.
    // Added here only: Escape closes it, and focus moves in and back out.

    var lockBox = document.getElementById('lj-lock-modal');
    if (member && cfg.unlock && lockBox) {
        var lockBtn  = document.getElementById('lj-unlock-btn');
        var lockCap  = document.getElementById('lj-captcha-container');
        var lockBook = null;   // the book clicked
        var lockFrom = null;   // where focus was, to give it back

        var resetLock = function () {
            lockCap.innerHTML = '';
            lockCap.style.display = 'none';
            lockBtn.style.display = '';
            lockBtn.disabled = false;
            lockBtn.textContent = 'Unlock Anyway';
        };
        var showLock = function () {
            resetLock();
            lockBox.style.display = '';   // back to the stylesheet's display: flex
            lockBox.querySelector('.lj-modal__close-x').focus();
        };
        var hideLock = function () {
            lockBox.style.display = 'none';
            resetLock();
            lockBook = null;
            if (lockFrom && lockFrom.focus) { lockFrom.focus(); }
        };

        track.addEventListener('click', function (e) {
            var el = e.target.closest && e.target.closest('.journey-slider__node.is-locked');
            if (!el) return;
            e.preventDefault();
            lockBook = nodes[parseInt(el.getAttribute('data-index'), 10)];
            if (!lockBook) return;
            lockFrom = el;
            showLock();
        });

        lockBox.addEventListener('click', function (e) {
            if (e.target.closest && (e.target.closest('.lj-modal__close') || e.target.id === 'lj-modal-overlay')) { hideLock(); }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && lockBox.style.display !== 'none') { hideLock(); }
        });

        var doUnlock = function (token) {
            if (!lockBook) return;
            lockBtn.disabled = true;
            lockBtn.textContent = 'Unlocking\u2026';
            var body = new URLSearchParams({ action: 'ebo_lj_unlock_recaptcha', nonce: cfg.unlock.nonce, post_id: String(lockBook.book_id) });
            if (token) { body.append('h-captcha-response', token); }
            fetch(cfg.unlock.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res || !res.success) { resetLock(); return; }
                    try { sessionStorage.setItem('ebo_lj_justUnlocked', String(lockBook.book_id)); } catch (err) {}
                    window.location.href = lockBook.url || window.location.href;
                })
                .catch(resetLock);
        };

        // the hCaptcha widget, loading its script the first time it's needed
        var withHcaptcha = function (done) {
            if (window.hcaptcha) { done(); return; }
            var sc = document.createElement('script');
            sc.src = 'https://hcaptcha.com/1/api.js?render=explicit';
            sc.async = true;
            sc.onload = done;
            sc.onerror = resetLock;
            document.head.appendChild(sc);
        };

        lockBtn.addEventListener('click', function () {
            if (!lockBook) return;
            if (!cfg.unlock.hcaptchaKey) { doUnlock(null); return; }   // no hCaptcha on this site: unlock directly
            withHcaptcha(function () {
                lockBtn.style.display = 'none';
                lockCap.innerHTML = '';
                lockCap.style.display = '';
                window.hcaptcha.render(lockCap, {
                    sitekey: cfg.unlock.hcaptchaKey,
                    callback: function (token) { doUnlock(token); },
                    'expired-callback': resetLock
                });
            });
        });
    }

    // ---- helpers ----------------------------------------------------------

    function escapeHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

})();
