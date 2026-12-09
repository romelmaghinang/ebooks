/**
 * Learning Journey — trail map (NEW_LJ) browse/overview view. Fetches
 * /endpoints/learning-journey-mobile/ and renders a scrollable node trail;
 * nodes are real .lj-card elements, so learning-journey.js's existing
 * click/lock/progress-sync logic needs zero changes — this file only
 * reads its state back (via jQuery's ajaxSuccess) to stay in sync.
 */
(function () {

    if (typeof ebo_ljm_vars === 'undefined') return;

    var ROOT_ID    = 'ljm-root';
    var ZONE_COUNT = (ebo_ljm_vars.zoneImages || []).length || 6;

    // Ported from the prototype, kept independent of book count. SPACING_X/
    // MAP_HEIGHT can't shrink: each zone-N.png is a 2x export of a 1120x392
    // band (5 nodes) — any other size crops the art and shows a seam.
    var SPACING_X  = 224;
    var PAD_X      = 112;
    var CENTER_Y   = 196;
    var AMP        = 110;
    var MAP_HEIGHT = 392;

    // How long the player stands at the next node before its Stage 1 opens.
    var ARRIVE_PAUSE_MS = 900;

    var mapScaleResizeTimer = null;

    var $root = document.getElementById(ROOT_ID);
    if (!$root) return;

    // The node curve as a function of a (possibly fractional) index, not a
    // fixed array — used for node PLACEMENT only
    function pointAt(i) {
        return { x: PAD_X + i * SPACING_X, y: CENTER_Y + AMP * Math.sin(i * 0.5) };
    }

    // Road centreline per zone image, in that image's native 1120x392 design
    // space taken directly from the ORIGINAL "Scrollable Forest Trail Map"
    // prototype's own ZONES[].path
    var ZONE_PATHS = [       
        [[0.0,260.0], [70.0,258.0], [140.0,250.0], [172.0,205.0], [178.0,175.0], [178.0,133.0], [186.5,110.5], [201.0,91.5], [221.5,77.0], [244.5,65.5], [268.5,56.5], [292.5,49.5], [316.5,43.5], [340.5,37.5], [364.5,32.5], [388.5,29.5], [412.5,26.5], [436.5,24.5], [460.5,24.0], [484.5,24.0], [508.5,25.5], [532.0,31.0], [552.0,42.0], [560.0,60.0], [551.5,79.5], [533.5,95.5], [512.5,109.0], [493.0,123.5], [473.5,138.0], [454.5,154.5], [437.5,173.5], [424.5,194.5], [417.0,217.5], [417.0,241.5], [425.5,264.0], [441.0,282.5], [461.5,296.5], [484.5,308.5], [508.5,317.0], [532.5,321.5], [556.5,322.5], [580.5,322.0], [604.5,318.5], [628.5,311.0], [652.0,299.5], [671.5,284.5], [686.5,265.0], [698.5,241.5], [707.5,217.5], [714.0,193.5], [721.5,169.5], [732.0,145.5], [745.0,123.0], [762.0,105.0], [783.5,92.0], [807.0,82.5], [831.0,77.5], [855.0,74.5], [879.0,73.0], [903.0,72.0], [927.0,73.0], [951.0,77.0], [975.0,82.5], [997.0,91.0], [1012.0,107.0], [1015.0,128.5], [1006.0,149.5], [990.0,168.0], [971.5,185.0], [953.0,200.5], [934.5,217.5], [916.5,235.5], [898.5,253.5], [880.5,271.5], [869.0,291.0], [874.0,309.5], [894.0,319.5], [918.0,322.0], [942.0,322.5], [966.0,322.0], [990.0,319.5], [1014.0,316.5], [1038.0,313.0], [1062.0,309.0], [1086.0,306.0], [1105.5,303.0], [1116.0,301.5]], // meadow
        [[0.0,301.5], [24.0,303.5], [48.0,305.5], [72.0,306.0], [96.0,306.0], [120.0,306.0], [140.5,301.0], [149.5,285.5], [148.0,262.5], [143.5,238.5], [140.5,214.5], [138.0,190.5], [136.5,166.5], [136.0,142.5], [137.5,118.5], [143.5,95.5], [154.5,75.5], [173.5,61.0], [196.5,53.0], [220.5,50.5], [244.5,53.5], [268.0,60.0], [289.0,72.0], [306.0,89.5], [319.5,111.5], [331.0,135.0], [341.0,159.0], [348.0,183.0], [354.0,207.0], [360.0,231.0], [367.5,255.0], [379.0,277.5], [396.0,295.0], [417.5,305.0], [441.0,309.5], [465.0,309.0], [489.0,304.5], [513.0,298.0], [535.5,289.5], [555.0,276.5], [571.5,258.5], [584.5,236.5], [592.0,213.0], [594.0,189.0], [591.0,165.0], [587.5,141.0], [587.0,117.0], [590.0,93.0], [598.0,70.0], [613.0,50.5], [633.5,37.0], [657.0,29.5], [681.0,27.0], [705.0,28.5], [729.0,34.0], [752.0,44.5], [772.0,59.5], [788.0,78.0], [800.5,100.5], [810.5,124.5], [816.5,148.5], [820.0,172.5], [824.0,196.5], [830.5,220.5], [840.0,243.0], [854.5,262.0], [874.0,275.5], [897.0,284.0], [921.0,287.5], [945.0,286.5], [968.5,281.0], [989.5,270.0], [1006.5,253.5], [1019.5,232.0], [1029.5,208.5], [1035.5,184.5], [1039.0,160.5], [1043.0,136.5], [1049.5,113.5], [1061.5,93.0], [1079.5,79.0], [1100.5,72.5], [1119.0,72.0]], // desert
        [[0.0,69.0], [24.0,69.5], [48.0,71.5], [72.0,74.5], [96.0,80.5], [118.0,91.0], [134.5,108.5], [142.5,130.5], [146.5,154.5], [149.5,178.5], [152.5,202.5], [158.0,226.5], [166.0,250.0], [178.0,271.5], [195.5,288.5], [217.5,301.0], [241.5,308.5], [265.5,313.0], [289.5,315.5], [313.5,316.5], [337.5,316.5], [361.5,316.5], [385.5,316.0], [409.5,314.0], [433.5,312.5], [457.5,312.0], [481.5,312.0], [505.5,312.0], [529.5,312.0], [553.5,312.0], [577.5,312.0], [601.5,313.0], [625.5,314.5], [649.5,314.5], [673.5,313.0], [697.5,311.0], [721.5,308.0], [745.5,302.5], [769.0,293.0], [791.0,279.5], [809.0,262.0], [822.0,241.0], [830.0,217.5], [833.5,193.5], [835.5,169.5], [841.0,145.5], [850.0,121.5], [861.5,98.5], [876.0,78.0], [895.0,64.0], [918.0,58.0], [942.0,61.5], [964.5,72.5], [982.5,89.5], [995.5,111.5], [1005.5,135.0], [1011.5,159.0], [1014.0,183.0], [1016.0,207.0], [1018.0,231.0], [1021.0,255.0], [1027.5,278.5], [1040.5,298.0], [1060.0,311.5], [1083.0,318.0], [1104.0,319.5], [1119.0,319.5]], // lava
        [[0.0,319.5], [24.0,319.5], [48.0,318.5], [72.0,316.0], [96.0,313.5], [120.0,309.0], [144.0,303.0], [167.5,296.5], [189.0,286.0], [206.0,268.5], [218.5,246.0], [227.5,222.0], [234.0,198.0], [241.0,174.0], [250.0,150.5], [262.0,128.5], [278.5,110.5], [299.5,96.5], [322.5,85.5], [346.5,79.0], [370.5,76.0], [394.5,74.0], [418.5,72.0], [442.5,72.5], [466.5,74.5], [490.5,77.5], [514.0,83.5], [535.5,94.0], [550.0,111.0], [553.0,133.5], [545.0,156.0], [529.5,174.0], [510.0,187.5], [489.0,199.5], [467.5,211.5], [444.0,223.5], [420.5,235.5], [398.5,247.5], [378.5,260.5], [362.0,276.0], [356.0,295.0], [367.0,312.0], [388.5,323.5], [412.5,329.5], [436.5,332.5], [460.5,334.0], [484.5,334.5], [508.5,334.5], [532.5,333.5], [556.5,329.5], [580.5,323.5], [604.5,314.5], [627.0,301.5], [646.5,285.0], [663.0,266.0], [676.5,244.0], [688.5,220.5], [700.5,196.5], [713.5,175.0], [731.0,159.0], [752.5,153.0], [773.5,160.0], [788.5,178.0], [798.0,201.0], [803.5,225.0], [808.0,249.0], [813.0,273.0], [821.0,296.5], [834.5,316.0], [854.5,329.0], [877.5,332.5], [901.5,327.0], [924.0,316.0], [943.5,301.0], [960.0,282.5], [972.5,260.5], [979.0,237.0], [982.5,213.0], [987.5,189.5], [997.0,168.0], [1014.0,152.0], [1036.5,142.0], [1060.5,135.0], [1084.5,130.5], [1105.0,128.5], [1119.0,127.5]], // frost
        [[3.0,124.5], [27.0,124.5], [51.0,124.5], [75.0,124.5], [99.0,124.5], [123.0,124.5], [147.0,125.0], [170.5,128.5], [192.0,138.5], [209.0,155.5], [222.0,176.5], [234.0,198.0], [247.0,218.5], [262.0,236.5], [280.5,252.5], [303.0,264.0], [327.0,270.0], [351.0,269.5], [375.0,263.0], [398.0,252.0], [418.0,239.0], [437.5,224.5], [457.0,209.5], [476.0,195.0], [495.0,181.0], [515.0,168.0], [536.5,156.0], [559.5,146.0], [583.5,142.5], [606.5,149.5], [625.0,165.0], [639.0,186.5], [649.5,210.0], [658.0,234.0], [666.0,258.0], [675.5,282.0], [687.0,304.5], [703.0,322.0], [723.5,331.0], [745.0,327.5], [764.0,314.0], [779.5,294.5], [792.0,271.5], [803.5,247.5], [813.5,223.5], [820.5,199.5], [826.5,175.5], [832.5,151.5], [839.5,128.0], [850.0,107.0], [867.0,92.0], [889.5,85.0], [913.5,87.0], [937.5,95.5], [961.5,106.5], [985.5,118.5], [1009.5,130.5], [1033.5,142.0], [1057.5,149.5], [1081.5,152.5], [1102.5,153.0], [1117.5,153.0]], // tropical
        [[0.0,153.0], [24.0,153.0], [48.0,153.0], [72.0,153.0], [96.0,153.0], [120.0,153.0], [144.0,153.0], [168.0,153.0], [192.0,153.0], [216.0,153.0], [240.0,154.0], [264.0,158.0], [287.0,165.5], [306.5,178.5], [322.0,197.5], [335.5,219.0], [351.5,240.5], [370.0,257.5], [392.0,267.5], [415.5,268.5], [439.5,262.5], [463.0,251.0], [485.0,235.0], [504.5,218.5], [523.0,203.0], [541.5,186.0], [560.5,169.5], [580.0,155.0], [600.0,140.5], [622.5,128.5], [646.5,119.5], [670.5,115.0], [694.5,115.0], [718.5,119.0], [742.0,126.0], [764.0,137.5], [783.0,152.5], [799.5,170.5], [813.0,192.0], [825.5,213.5], [839.5,232.5], [857.5,249.5], [878.5,262.0], [901.5,268.0], [925.5,267.5], [949.0,262.0], [971.5,253.0], [992.5,241.0], [1013.0,226.0], [1032.0,208.5], [1047.5,191.5], [1057.5,175.5], [1120.0,175.5]], // autumn village (last point extended to 1120 — the prototype's own array ends a little short at 1057.5)
    ];

    // Hand-verified corrections for specific nodes
    var NODE_POSITION_OVERRIDES = {
        0: { x: 187.9, y: 258.7 }, // The Bird Feeder
        1: { x: 423.6, y: 252.2 }, // The Band
        2: { x: 644.9, y: 306.5 }, // Fruit Salad
        3: { x: 867.8, y: 305.9 }, // Happy Hippo
        4: { x: 1055.6, y: 309.8 }, // Up and Down
        5: { x: 1262.8, y: 301.4 }, // The Park (desert zone, bandLeft=1120 baked into the x above)
        8: { x: 1934.7, y: 152.8 }, // What Shape is This — nudged to align height-wise with Sleepy Zoo/Two White Dogs
        9: { x: 2164.0, y: 145.0 }, // Two White Dogs — moved a bit lower per follow-up feedback, still on the road
        10: { x: 2385.16, y: 144.804 }, // Sleepy Zoo — swapped into Wheels' old spot, lava zone
        11: { x: 2628.0, y: 310.0 }, // Wheels — moved to sit beside Pet Day; this stretch of road is only ~18-20px wide (same inherent limit as Fruit Salad), so this is the best available spot, not a perfect fit
        13: { x: 3028.0, y: 280.0 }, // Oh, Henry! — moved below the lava pool
        14: { x: 3284.0, y: 321.0 }, // Crabs on a Rock — moved onto the real road intersection just below it
        19: { x: 4407.62, y: 136.5 }, // Just in Time — nudged onto a widening of the river, frost zone
        21: { x: 4840.0, y: 270.0 }, // The Shape Game — moved to sit at the base of the dock/pier, tropical zone (no distinct road color through the water here, positioned against the landmark instead)
        23: { x: 5302.27, y: 197.0 }, // Fruit Fun — moved lower, onto the path curve by the rocks, tropical zone
        27: { x: 6210.5, y: 137.0 }, // The Queen's Breakfast — moved onto the stone path near the treehouse, autumn zone
        28: { x: 6403.27, y: 190.0 }, // Bones — moved up onto the stone path near the mossy house
        29: { x: 6661.03, y: 180.0 }, // The Best Pet — moved up onto the stone patio under the checkered finish flag
    };

    var TRAIL       = []; // arc-length-indexed points across the whole map, built once per render
    var NODE_DIST   = []; // each node's own distance-along-TRAIL, same indexing as points[]
    // Each node's ACTUAL rendered position — snapped onto TRAIL at NODE_DIST[i]
    var NODE_POINTS = [];

    function nodePointAt(i) {
        return NODE_POINTS[i] || pointAt(i);
    }

    function crPoint(p0, p1, p2, p3, t) {
        var t2 = t * t, t3 = t2 * t;
        function c(a, b, cc, d) { return 0.5 * ((2 * b) + (-a + cc) * t + (2 * a - 5 * b + 4 * cc - d) * t2 + (-a + 3 * b - 3 * cc + d) * t3); }
        return { x: c(p0.x, p1.x, p2.x, p3.x), y: c(p0.y, p1.y, p2.y, p3.y) };
    }

    /**
     * Stitches each rendered zone band's traced path into one continuous,
     * arc-length-indexed curve (Catmull-Rom through the hand-traced
     * points). 
     */
    function buildTrail(bands) {
        var ctrl = [];
        bands.forEach(function (band, zi) {
            var tmpl     = ZONE_PATHS[zi % ZONE_PATHS.length];
            var bandLeft = Math.max(0, PAD_X + band.from * SPACING_X - SPACING_X / 2);
            var bandRight = PAD_X + band.to * SPACING_X + SPACING_X / 2;
            var scaleX   = (bandRight - bandLeft) / 1120;
            // Every zone's own first template point shares its EXACT x with
            // the previous zone's last point 
            tmpl.forEach(function (pt, k) {
                if (zi > 0 && k === 0) return;
                ctrl.push({ x: bandLeft + pt[0] * scaleX, y: pt[1] });
            });
        });

        var pts = [];
        for (var i = 0; i < ctrl.length - 1; i++) {
            var p0 = ctrl[Math.max(0, i - 1)], p1 = ctrl[i], p2 = ctrl[i + 1], p3 = ctrl[Math.min(ctrl.length - 1, i + 2)];
            for (var s = 0; s < 10; s++) { pts.push(crPoint(p0, p1, p2, p3, s / 10)); }
        }
        var last = ctrl[ctrl.length - 1];
        if (last) { pts.push({ x: last.x, y: last.y }); }

        var acc = 0;
        if (pts.length) { pts[0].d = 0; }
        for (var j = 1; j < pts.length; j++) {
            acc += Math.hypot(pts[j].x - pts[j - 1].x, pts[j].y - pts[j - 1].y);
            pts[j].d = acc;
        }
        return pts;
    }

    function trailPointAt(trail, d) {
        if (!trail.length) { return { x: 0, y: 0 }; }
        if (d <= 0) { return { x: trail[0].x, y: trail[0].y }; }
        var last = trail[trail.length - 1];
        if (d >= last.d) { return { x: last.x, y: last.y }; }
        var lo = 0, hi = trail.length - 1;
        while (hi - lo > 1) { var mid = (lo + hi) >> 1; if (trail[mid].d <= d) { lo = mid; } else { hi = mid; } }
        var a = trail[lo], b = trail[hi];
        var t = (d - a.d) / (b.d - a.d || 1);
        return { x: a.x + (b.x - a.x) * t, y: a.y + (b.y - a.y) * t };
    }

    /**
     * Each node's nearest point on TRAIL, searched only forward of the
     * previous node so distances stay monotonic (walking always makes
     * forward progress along the road, never backtracks mid-walk).
     */
    function computeNodeDist(trail, points) {
        var total = trail.length ? trail[trail.length - 1].d : 0;
        var nodeDist = new Array(points.length).fill(0);
        var cursor = 0;
        for (var i = 0; i < points.length; i++) {
            var p = points[i];
            var remaining = points.length - i;
            var ceiling = total - (remaining - 1) * 10; // leaves the later nodes some trail to claim too
            var bestD = Infinity, bestDist = cursor;
            for (var k = 0; k < trail.length; k++) {
                var t = trail[k];
                if (t.d < cursor || t.d > ceiling) { continue; }
                var dx = t.x - p.x, dy = t.y - p.y, dd = dx * dx + dy * dy;
                if (dd < bestD) { bestD = dd; bestDist = t.d; }
            }
            nodeDist[i] = bestDist;
            cursor = bestDist;
        }
        return nodeDist;
    }

    var walkRaf = null;

  /**
 * Walks the player between adjacent nodes along the traced road at a fixed 2s pace.
 * Keeps Bungie horizontally centered and clamped within the viewport during the walk.
 */
    function centerViewportOn(viewport, x, scale) {
        if (!viewport) return;
        // x uses native track coordinates, while scrollWidth/scrollLeft use scaled coordinates.
        // Apply the same scale factor so the scroll target aligns with the player's screen position.
        var scaledX = x * scale;
        // Override CSS smooth scrolling so per-frame scroll updates happen instantly.
        viewport.scrollTo({ left: Math.max(0, scaledX - viewport.clientWidth / 2), behavior: 'auto' });
    }

    function walkPlayerTo(player, fromIdx, toIdx, onDone) {
        cancelAnimationFrame(walkRaf);

        var viewport = player.closest('.ljm-viewport');
        var track    = player.closest('.ljm-track');
        // Read the actual rendered-to-native width ratio so scaling remains accurate after changes.
        var scale = (track && track.offsetWidth) ? (track.getBoundingClientRect().width / track.offsetWidth) : 1;

        // CSS scroll-behavior:smooth beats scrollTo()'s behavior:'auto' (confirmed
        // live); the inline override below is what actually makes it instant.
        var prevScrollBehavior = viewport ? viewport.style.scrollBehavior : null;
        if (viewport) { viewport.style.scrollBehavior = 'auto'; }

        if (isNaN(fromIdx) || Math.abs(toIdx - fromIdx) !== 1) {
            player.classList.remove('is-walking');
            var jumpTarget = nodePointAt(toIdx);
            positionPlayer(player, jumpTarget);
            centerViewportOn(viewport, jumpTarget.x, scale);
            if (viewport) { viewport.style.scrollBehavior = prevScrollBehavior || ''; }
            if (onDone) { onDone(); }
            return;
        }

        var origin = nodePointAt(fromIdx), target = nodePointAt(toIdx);
        var d0 = NODE_DIST[fromIdx], d1 = NODE_DIST[toIdx];
        var haveTrail = TRAIL.length && d0 !== undefined && d1 !== undefined;

        var duration = 2000; // fixed: 2s to walk from one circle to the very next one
        var start    = null;

        player.classList.toggle('is-facing-left', toIdx < fromIdx);
        player.classList.add('is-walking');

        function step(now) {
            if (start === null) { start = now; }
            var raw = Math.min(1, (now - start) / duration);
            // Ease-in-out, same curve the original prototype used.
            var eased = raw < 0.5 ? 2 * raw * raw : 1 - Math.pow(-2 * raw + 2, 2) / 2;

            var p;
            if (haveTrail) {
                var d = d0 + (d1 - d0) * eased;
                var onTrail = trailPointAt(TRAIL, d);
                // Ease off the origin for the first 28%, follow the road in the middle,
                // then snap onto the target for the final 28%.
                var release = raw > 0.28 ? 0 : 1 - raw / 0.28;
                var snap    = raw < 0.72 ? 0 : (raw - 0.72) / 0.28;
                p = { x: onTrail.x + (target.x - onTrail.x) * snap, y: onTrail.y + (target.y - onTrail.y) * snap };
                p = { x: p.x + (origin.x - p.x) * release, y: p.y + (origin.y - p.y) * release };
                positionPlayer(player, p);

                var ahead = trailPointAt(TRAIL, d + (d1 >= d0 ? 8 : -8));
                if (ahead.x < p.x - 0.5) { player.classList.add('is-facing-left'); }
                else if (ahead.x > p.x + 0.5) { player.classList.remove('is-facing-left'); }
            } else {
                p = pointAt(fromIdx + (toIdx - fromIdx) * eased);
                positionPlayer(player, p);
            }
            centerViewportOn(viewport, p.x, scale);

            if (raw < 1) {
                walkRaf = requestAnimationFrame(step);
            } else {
                player.classList.remove('is-walking');
                positionPlayer(player, target); // snap exactly, avoids float drift
                centerViewportOn(viewport, target.x, scale);
                if (viewport) { viewport.style.scrollBehavior = prevScrollBehavior || ''; }
                if (onDone) { onDone(); }
            }
        }
        walkRaf = requestAnimationFrame(step);
    }

    fetch(ebo_ljm_vars.endpointUrl, { credentials: 'same-origin' })
        .then(function (r) {
            if (!r.ok) { throw new Error('HTTP ' + r.status); }
            return r.json();
        })
        .then(renderMap)
        .catch(function (err) {
            console.error('[Learning Journey Map] failed to load:', err);
            $root.innerHTML = '<p class="no-books-msg">Failed to load your Learning Journey. Please refresh the page.</p>';
        });

    function renderMap(data) {
        var levels = (data && data.levels) || [];

        // Flatten to one ordered list (level order, book_order within
        // level — the order the endpoint/PHP already sorts in).
        var flat = [];
        levels.forEach(function (lv) {
            (lv.books || []).forEach(function (b) {
                flat.push({ book: b, levelKey: lv.level_key });
            });
        });

        if (!flat.length) {
            $root.innerHTML = '<p class="no-books-msg">No Learning Journey books found for your library yet.</p>';
            return;
        }

        var nodeCount = flat.length;
        var mapWidth  = PAD_X * 2 + Math.max(0, nodeCount - 1) * SPACING_X;

        // Sine-wave layout, parametric to nodeCount. pointAt() also takes a fractional
        // index — walkPlayerTo() walks smoothly along this same curve.
        var points = [];
        for (var i = 0; i < nodeCount; i++) {
            points.push(pointAt(i));
        }

        // Tracks current_book from ebo_lj_getMobileJourneyData(), updated only when a book is actually opened.
        var currentIndex = flat.findIndex(function (f) { return f.book.book_id === data.current_book; });
        if (currentIndex === -1) { currentIndex = 0; } // no current_book yet — park at the start

        // boss = last book of each level's own run; final = last book overall
        var bossIndexes = {};
        for (var li = 0; li < flat.length; li++) {
            var isLastOfRun = (li === flat.length - 1) || (flat[li + 1].levelKey !== flat[li].levelKey);
            if (isLastOfRun) { bossIndexes[li] = true; }
        }
        var finalIndex = nodeCount - 1;

        // Zone bands — split into up to ZONE_COUNT contiguous bands (art is
        // fixed at 6 images; band width follows the real nodeCount).
        var perBand = Math.ceil(nodeCount / ZONE_COUNT);
        var bands   = [];
        for (var z = 0; z < ZONE_COUNT && z * perBand < nodeCount; z++) {
            var from = z * perBand;
            var to   = Math.min(nodeCount, from + perBand) - 1;
            bands.push({ from: from, to: to, img: (ebo_ljm_vars.zoneImages || [])[z] });
        }

        // Build the walk-along-the-road trail now that both bands (its
        // shape) and points (what it needs to reach) are ready.
        TRAIL     = buildTrail(bands);
        NODE_DIST = computeNodeDist(TRAIL, points);

        // Snap each node's actual rendered position onto the road too (not
        // just the walk) — see nodePointAt()'s comment.
        NODE_POINTS = points.map(function (p, i) {
            var override = NODE_POSITION_OVERRIDES[i];
            if (override) { return { x: override.x, y: override.y }; }
            return TRAIL.length ? trailPointAt(TRAIL, NODE_DIST[i]) : p;
        });

        $root.innerHTML = '';

        var frame = el('div', 'ljm-frame');
        var hud = el('div', 'ljm-hud');
        hud.innerHTML =
            '<div class="ljm-hud__title">Learning Journey</div>' +
            '<div class="ljm-hud__sub">Activity ' + (currentIndex + 1) + ' / ' + nodeCount + '</div>';
        frame.appendChild(hud);

        var backBtn = el('button', 'ljm-back-btn');
        backBtn.type = 'button';
        backBtn.innerHTML = '&#10226;<span class="ljm-back-btn__label"> Back to current</span>';
        backBtn.addEventListener('click', function () { scrollToIndex(currentIndex, true); });
        frame.appendChild(backBtn);

        var viewport = el('div', 'ljm-viewport');
        var track    = el('div', 'ljm-track');
        track.style.width  = mapWidth + 'px';
        track.style.height = MAP_HEIGHT + 'px';

        // zones (background bands)
        bands.forEach(function (band) {
            var left  = Math.max(0, PAD_X + band.from * SPACING_X - SPACING_X / 2);
            var right = PAD_X + band.to * SPACING_X + SPACING_X / 2;
            var zone  = el('div', 'ljm-zone');
            zone.style.left  = left + 'px';
            zone.style.width = (right - left) + 'px';
            if (band.img) { zone.style.backgroundImage = "url('" + band.img + "')"; }
            track.appendChild(zone);
        });

        // Maps each level to its first book's flat index, used to scroll the level strip to it.
        var levelStartIndex = {};

        // Level tags sit outside .lj-card, so their higher z-index keeps them visible above the player.
        var levelTags = [];

        levels.forEach(function (lv) {
            var group = el('div', 'lj-level-group');
            group.setAttribute('data-level', lv.level_key);

            (lv.books || []).forEach(function (book, bookPos) {
                var idx    = flat.findIndex(function (f) { return f.book.book_id === book.book_id; });
                var isBoss = !!bossIndexes[idx];
                var isFin  = idx === finalIndex;
                group.appendChild(buildNode(book, lv.level_key, nodePointAt(idx), idx, idx === currentIndex, isBoss, isFin));

                // Adds a "Level N" tag to each level's first book using the endpoint's level_label.
                if (bookPos === 0) {
                    levelStartIndex[lv.level_key] = idx;
                    levelTags.push(buildLevelTag(nodePointAt(idx), lv.level_label));
                }
            });

            track.appendChild(group);
        });

        levelTags.forEach(function (t) { track.appendChild(t); });

        // player marker
        var player = el('div', 'ljm-player');
        var shadow = el('div', 'ljm-player__shadow');
        var img    = document.createElement('img');
        img.src = ebo_ljm_vars.playerImg || '';
        img.alt = 'Player';
        player.appendChild(shadow);
        player.appendChild(img);
        positionPlayer(player, nodePointAt(currentIndex));
        // Read by walkPlayerTo() as the "from" index on the next move.
        player.dataset.idx = String(currentIndex);
        track.appendChild(player);

        viewport.appendChild(track);
        frame.appendChild(viewport);
        $root.appendChild(frame);

        // Measure the actual frame height so the scaled track always fills the viewport without clipping or dead space.
        applyMapScale(viewport, track);
        window.addEventListener('resize', function () {
            clearTimeout(mapScaleResizeTimer);
            mapScaleResizeTimer = setTimeout(function () { applyMapScale(viewport, track); }, 150);
        });
        // ...and when the frame changes height without the window resizing: beside
        // the collections rail it stretches to the rail's height, which grows as
        // the rail's tile images load in (learning-journey-map.css .ljm-split)
        if (window.ResizeObserver) {
            new ResizeObserver(function () { applyMapScale(viewport, track); }).observe(viewport);
        }

        enableDragPan(viewport);
        followZone(viewport, track, bands, mapWidth);

        // Reuses .lj-levels-row/__item so learning-journey.js's own click
        // handler still fires
        var strip = el('div', 'lj-levels-row');
        levels.forEach(function (lv, levelIdx) {
            var done = (lv.books || []).length > 0 && lv.books.every(function (b) { return b.is_completed; });
            var item = el('div', 'lj-levels-row__item' + (done ? ' is-done' : ''));
            item.setAttribute('data-level', lv.level_key);
            item.setAttribute('role', 'button');
            item.setAttribute('tabindex', '0');
            item.title = lv.level_label; // full "Level N-M" always available on hover/a11y
            // Full label on wider screens; a plain 1-10 position number on
            // mobile (CSS-swapped) — "Level 4-5" 
            item.innerHTML =
                '<span class="lj-levels-row__item-full">' + lv.level_label + '</span>' +
                '<span class="lj-levels-row__item-short">' + (levelIdx + 1) + '</span>';
            item.addEventListener('click', function () {
                var startIdx = levelStartIndex[lv.level_key];
                if (startIdx === undefined) return;
                // walkPlayerToBrowse() centers the viewport itself now — a
                // separate scrollToIndex() call here raced it (confirmed live).
                walkPlayerToBrowse(track, startIdx); // escort the sprite — see that function's comment
                // Moves the highlight here; a later real progress update
                // (moveCurrentTo) moves it back to the true current level.
                highlightActiveLevel(lv.level_key);
            });
            strip.appendChild(item);
        });
        $root.appendChild(strip);

        highlightActiveLevel(flat[currentIndex] ? flat[currentIndex].levelKey : null);

        // scroll to the current node on first paint
        setTimeout(function () { scrollToIndex(currentIndex, false); }, 50);

        // Mirrors the auto-open logic; cards load after DOM-ready, so a real click lets the existing handler take over.
        var bookSlug = (window.ebo_lj_vars && ebo_lj_vars.lj_book_slug) || '';
        if (bookSlug) {
            var $deepLink = track.querySelector('.lj-card[data-slug="' + cssEscape(bookSlug) + '"]');
            if ($deepLink) { $deepLink.click(); }
        }

        // doUnlock() stores the newly unlocked book ID before reload so the player can walk to it after re-render.
        if (!bookSlug) {
            var justUnlockedIdx = -1;
            try {
                var justUnlockedId = parseInt(sessionStorage.getItem('ebo_lj_justUnlocked'), 10);
                sessionStorage.removeItem('ebo_lj_justUnlocked');
                if (!isNaN(justUnlockedId)) {
                    justUnlockedIdx = flat.findIndex(function (f) { return f.book.book_id === justUnlockedId; });
                }
            } catch (err) { /* sessionStorage unavailable — just skip the flourish */ }

            if (justUnlockedIdx !== -1) {
                setTimeout(function () {
                    // walkPlayerToBrowse() below now centers the viewport
                    // itself — see the level-strip click handler's comment.
                    var justUnlockedCard = track.querySelector(
                        '.lj-card[data-post-id="' + flat[justUnlockedIdx].book.book_id + '"]'
                    );
                    walkPlayerToBrowse(track, justUnlockedIdx, function () {
                        if (justUnlockedCard) { setTimeout(function () { justUnlockedCard.click(); }, ARRIVE_PAUSE_MS); }
                    });
                }, 700);
            }
        }

        var hudSub = hud.querySelector('.ljm-hud__sub');
        watchBookOpens(track, points, flat, hudSub);
        watchAdvanceRequests(track, points, flat, hudSub);
        watchOpenRequests(track, flat);
    }

    function buildNode(book, levelKey, point, idx, isCurrent, isBoss, isFinal) {
        var stateClass = book.is_locked ? 'is-locked' : (book.is_completed ? 'is-completed' : 'is-open');
        var extra = (isCurrent ? ' ljm-current' : '') + (isBoss ? ' ljm-boss' : '') + (isFinal ? ' ljm-final' : '');
        // Decode HTML entities in titles so entities like &#8217; render correctly.
        var title = decodeEntities(book.title || '');

        var card = el('div', 'lj-card ' + stateClass + extra);
        card.setAttribute('data-post-id', book.book_id);
        card.setAttribute('data-slug', book.slug || '');
        card.setAttribute('data-level', levelKey);
        card.setAttribute('data-title', title);
        card.setAttribute('data-locked', book.is_locked ? 'true' : 'false');
        card.style.left = point.x + 'px';
        card.style.top  = point.y + 'px';

        var cover = el('div', 'lj-card__cover');

        // Same image_url the grid's .lj-card__cover > img uses, so the
        // existing is-locked grayscale rule applies here for free.
        if (book.image_url) {
            var thumb = document.createElement('img');
            thumb.src = book.image_url;
            thumb.alt = title;
            thumb.loading = 'lazy';
            cover.appendChild(thumb);
        }

        if (book.is_locked) {
            var lock = el('div', 'lj-card__lock');
            lock.innerHTML = '<img src="' + (ebo_ljm_vars.lockIcon || '') + '" alt="Locked" loading="lazy" decoding="async" />';
            cover.appendChild(lock);
        } else if (book.is_completed) {
            var badge = el('div', 'lj-card__complete-badge');
            badge.innerHTML = '&#10003;';
            cover.appendChild(badge);
        } else if (isFinal) {
            cover.appendChild(starIcon());
        } else if (!book.image_url) {
            // no cover art — fall back to a plain numbered bubble
            var num = el('div', 'ljm-node__number');
            num.textContent = String(idx + 1);
            cover.appendChild(num);
        }

        card.appendChild(cover);

        var label = el('div', 'ljm-node__label');
        label.textContent = title;
        card.appendChild(label);

        // Uses the grid's progress-dot slot for stars plus a 5th completion bonus star.
        var stars = buildStarsRow(book);
        if (stars) { card.appendChild(stars); }

        return card;
    }

    function buildStarsRow(book) {
        if (book.is_locked) return null; // no stage progress to show yet

        // Stage 4 completion marks the book completed, so is_completed triggers the 5th bonus star.
        var filled = book.is_completed ? 5 : Math.max(0, Math.min(4, (book.current_stage || 1) - 1));

        var row  = el('div', 'ljm-node__stars');
        var html = '';
        for (var s = 0; s < 5; s++) {
            html += s < filled
                ? '<svg viewBox="0 0 24 24"><polygon points="12,2 15,9 22,9.5 16.5,14 18.5,21 12,17 5.5,21 7.5,14 2,9.5 9,9" fill="#ffd166" stroke="#e0a800" stroke-width="1"></polygon></svg>'
                : '<svg viewBox="0 0 24 24"><polygon points="12,2 15,9 22,9.5 16.5,14 18.5,21 12,17 5.5,21 7.5,14 2,9.5 9,9" fill="none" stroke="rgba(255,255,255,0.7)" stroke-width="1.5"></polygon></svg>';
        }
        row.innerHTML = html;
        return row;
    }

    function buildLevelTag(point, levelLabel) {
        var tag = el('div', 'ljm-node__level-tag');
        tag.textContent = levelLabel;
        tag.style.left = point.x + 'px';
        tag.style.top  = point.y + 'px';
        return tag;
    }

    function starIcon() {
        var wrap = el('div', 'ljm-node__star');
        wrap.innerHTML = '<svg viewBox="0 0 24 24"><polygon points="12,2 15,9 22,9.5 16.5,14 18.5,21 12,17 5.5,21 7.5,14 2,9.5 9,9" fill="#fff"></polygon></svg>';
        return wrap;
    }

    function positionPlayer(playerEl, point) {
        playerEl.style.left = point.x + 'px';
        playerEl.style.top  = point.y + 'px';
    }

    /**
     * The page background follows the zone in the middle of the map, like the
     * journey slider on the home pages: whenever a different zone's art is
     * centred (scrolling, dragging, a level button, the walk to a new book),
     * #ljm-root gets data-zone-image and a 'journeyzone' event -- the same
     * signal journey-slider.js sends -- which journey-background.js turns into
     * the page gradient (--jz-bg-1/2/3, learning-journey-map.css).
     */
    function followZone(viewport, track, bands, mapWidth) {
        var current = null, queued = false;

        function check() {
            queued = false;
            var scale = track.getBoundingClientRect().width / mapWidth;
            if (!scale) { return; }   // hidden (a stage is open): keep the last zone
            var x = (viewport.scrollLeft + viewport.clientWidth / 2) / scale;   // the centre, in the track's own px
            var img = null;
            bands.forEach(function (band) {
                var left = Math.max(0, PAD_X + band.from * SPACING_X - SPACING_X / 2);
                if (x >= left && band.img) { img = band.img; }   // bands run left to right: the last one started
            });
            if (!img || img === current) { return; }
            current = img;
            $root.setAttribute('data-zone-image', img);
            if (window.CustomEvent) { $root.dispatchEvent(new CustomEvent('journeyzone', { bubbles: true, detail: { image: img } })); }
        }
        function queue() { if (!queued) { queued = true; requestAnimationFrame(check); } }

        viewport.addEventListener('scroll', queue, { passive: true });
        window.addEventListener('resize', queue);
        check();
    }

    /**
     * Drag the map sideways with the mouse (touch screens already swipe the
     * scrolling viewport natively, so only the mouse is handled). A press that
     * moves less than DRAG_SLOP px stays a normal click on a node; once it has
     * dragged, the click that follows the release is swallowed (capture phase,
     * before learning-journey.js's own .lj-card handler) so letting go over a
     * book doesn't open it.
     */
    function enableDragPan(viewport) {
        var DRAG_SLOP = 6;
        var pointerId = null, startX = 0, startLeft = 0, moved = false, swallowClick = false;

        viewport.addEventListener('pointerdown', function (e) {
            if (e.pointerType !== 'mouse' || e.button !== 0) return;
            pointerId = e.pointerId;
            startX    = e.clientX;
            startLeft = viewport.scrollLeft;
            moved     = false;
        });
        viewport.addEventListener('pointermove', function (e) {
            if (e.pointerId !== pointerId) return;
            var dx = e.clientX - startX;
            if (!moved && Math.abs(dx) < DRAG_SLOP) return;
            if (!moved) {
                moved = true;
                viewport.setPointerCapture(pointerId);
                viewport.classList.add('is-dragging'); // also turns off smooth scrolling, which would lag behind the mouse
            }
            viewport.scrollLeft = startLeft - dx;
        });
        function end(e) {
            if (e.pointerId !== pointerId) return;
            pointerId = null;
            if (!moved) return;
            viewport.classList.remove('is-dragging');
            swallowClick = true;
            setTimeout(function () { swallowClick = false; }, 0); // no click follows if the release was off the map
        }
        viewport.addEventListener('pointerup', end);
        viewport.addEventListener('pointercancel', end);
        viewport.addEventListener('click', function (e) {
            if (!swallowClick) return;
            swallowClick = false;
            e.preventDefault();
            e.stopPropagation();
        }, true);
        // the browser's own image drag (a ghost of the cover) would steal the gesture
        viewport.addEventListener('dragstart', function (e) { e.preventDefault(); });
    }

    /**
     * Scales .ljm-track to fill .ljm-viewport's real height, replacing the
     * CSS's hardcoded --ljm-scale guess which only matched by coincidence.
     */
    function applyMapScale(viewport, track) {
        var h = viewport.clientHeight;
        if (!h) return; // not laid out yet (e.g. display:none ancestor) — leave the CSS default
        var scale = h / MAP_HEIGHT;
        track.style.setProperty('--ljm-scale', scale);
    }

    function highlightActiveLevel(levelKey) {
        var items = document.querySelectorAll('#' + ROOT_ID + ' .lj-levels-row__item');
        items.forEach(function (item) {
            item.classList.toggle('is-active', levelKey !== null && String(item.getAttribute('data-level')) === String(levelKey));
        });
    }

    function scrollToIndex(idx, smooth) {
        var viewport = $root.querySelector('.ljm-viewport');
        var track    = $root.querySelector('.ljm-track');
        if (!viewport || !track) return;
        // Same scale fix as centerViewportOn(), and now uses the node's real
        // snapped position (nodePointAt) instead of the idealized sine formula.
        var scale = track.offsetWidth ? (track.getBoundingClientRect().width / track.offsetWidth) : 1;
        var x = nodePointAt(idx).x * scale;
        viewport.scrollTo({ left: Math.max(0, x - viewport.clientWidth / 2), behavior: smooth ? 'smooth' : 'auto' });
    }

    /**
     * Cosmetic "let's go look" walk for a level-strip click — deliberately
     * NOT moveCurrentTo(): never touches .ljm-current/HUD/is-active, which
     * must stay tied to real progress, or browsing would misrepresent
     * where the reader actually left off.
     */
    function walkPlayerToBrowse(track, idx, onDone) {
        var player = track.querySelector('.ljm-player');
        if (!player) return;
        var fromIdx = parseInt(player.dataset.idx, 10);
        player.dataset.idx = String(idx);
        walkPlayerTo(player, fromIdx, idx, onDone);
    }

    /**
     * Moves the "current" marker (pulse ring, player, HUD label, active
     * strip level) to a flat index. opts.forceWalk always animates (see
     * watchAdvanceRequests); opts.onArrive fires once settled.
     */
    function moveCurrentTo(track, points, flat, idx, hudSub, opts) {
        opts = opts || {};

        track.querySelectorAll('.lj-card.ljm-current').forEach(function (c) { c.classList.remove('ljm-current'); });
        var card = track.querySelector('.lj-card[data-post-id="' + flat[idx].book.book_id + '"]');
        if (card) { card.classList.add('ljm-current'); }

        var player = track.querySelector('.ljm-player');
        if (player) {
            var fromIdx = parseInt(player.dataset.idx, 10);
            player.dataset.idx = String(idx); // set up-front so an interrupting call reads the right "from"

            // Walk only on level changes; same-level moves reposition instantly.
            // forceWalk overrides this for explicit "next journey" transitions.
            var sameLevel = !opts.forceWalk && !isNaN(fromIdx) && flat[fromIdx] && flat[fromIdx].levelKey === flat[idx].levelKey;
            if (sameLevel) {
                positionPlayer(player, nodePointAt(idx));
                if (opts.onArrive) { opts.onArrive(); }
                // walkPlayerTo() isn't called in this branch, so nothing
                // else scrolls the viewport — still needed here.
                scrollToIndex(idx, true);
            } else {
                // walkPlayerTo() centers the viewport itself now — a second
                // scrollToIndex() here raced it (confirmed live).
                walkPlayerTo(player, fromIdx, idx, opts.onArrive);
            }
        } else if (opts.onArrive) {
            opts.onArrive();
        }

        highlightActiveLevel(flat[idx] ? flat[idx].levelKey : null);
        if (hudSub) { hudSub.textContent = 'Activity ' + (idx + 1) + ' / ' + flat.length; }
    }

    /**
     * Keeps the "current" marker tracking current_book live. Uses jQuery's
     * ajaxSuccess (not a click listener) because "Start next Journey now"
     * calls handleCardClick() as a plain function, not a real click —
     * hooking the request/response is what catches every path that opens a book.
     */
    function watchBookOpens(track, points, flat, hudSub) {
        if (typeof jQuery === 'undefined') return; // depends on jquery — just defensive

        // openJourney() hides the grid before AJAX completes, so walking immediately would animate off-screen.
        var pendingIndex = null;
        var gridView = document.getElementById('lj-grid-view');

        jQuery(document).on('ajaxSuccess', function (event, xhr, settings) {
            var body = (settings && settings.data) ? String(settings.data) : '';
            if (body.indexOf('action=ebo_lj_init_journey') === -1) return;

            var resp = xhr.responseJSON;
            if (!resp || !resp.success || resp.data.is_completed) return; // server only moves current_book on a not-yet-completed open

            var match = body.match(/(?:^|&)post_id=(\d+)/);
            if (!match) return;

            var idx = flat.findIndex(function (f) { return f.book.book_id === parseInt(match[1], 10); });
            if (idx === -1) return;

            if (gridView && getComputedStyle(gridView).display !== 'none') {
                moveCurrentTo(track, points, flat, idx, hudSub); // already visible — no reason to wait
            } else {
                pendingIndex = idx;
            }
        });

        if (gridView) {
            var observer = new MutationObserver(function () {
                if (pendingIndex === null || getComputedStyle(gridView).display === 'none') return;
                var idx = pendingIndex;
                pendingIndex = null;
                moveCurrentTo(track, points, flat, idx, hudSub);
            });
            observer.observe(gridView, { attributes: true, attributeFilter: ['style'] });
        }
    }

    /**
     * Intercepts "Start next Journey now"/"Restart" (autoAdvanceTo() in
     * learning-journey.js) so the player visibly walks to the next book
     * before it opens. Always forces the walk — this IS the transition
     * meant to be shown, regardless of level.
     */
    function watchAdvanceRequests(track, points, flat, hudSub) {
        window.addEventListener('ebo_lj_advance', function (e) {
            var card = e.detail && e.detail.card;
            if (!card) return;

            e.preventDefault(); // tells learning-journey.js we're handling this transition

            var postId = parseInt(card.getAttribute('data-post-id'), 10);
            var idx    = flat.findIndex(function (f) { return f.book.book_id === postId; });
            if (idx === -1) { card.click(); return; } // not one of our nodes — open it directly

            moveCurrentTo(track, points, flat, idx, hudSub, {
                forceWalk: true,
                // A short beat once arrived, before diving into Stage 1.
                onArrive: function () { setTimeout(function () { card.click(); }, ARRIVE_PAUSE_MS); },
            });
        });
    }

    /**
     * Intercepts a real click on any unlocked node (openCard() in
     * learning-journey.js) so the player visibly travels there first.
     * Purely cosmetic, like walkPlayerToBrowse()'s level-strip walk
     */
    function watchOpenRequests(track, flat) {
        window.addEventListener('ebo_lj_open', function (e) {
            var card = e.detail && e.detail.card;
            if (!card) return;

            var postId = parseInt(card.getAttribute('data-post-id'), 10);
            var idx    = flat.findIndex(function (f) { return f.book.book_id === postId; });
            if (idx === -1) return;

            var player  = track.querySelector('.ljm-player');
            var fromIdx = player ? parseInt(player.dataset.idx, 10) : idx;
            if (!player || fromIdx === idx) return;

            e.preventDefault();
            walkPlayerToBrowse(track, idx, function () {
                setTimeout(function () { card.click(); }, ARRIVE_PAUSE_MS);
            });
        });
    }

    function el(tag, className) {
        var e = document.createElement(tag);
        if (className) { e.className = className; }
        return e;
    }

    function cssEscape(str) {
        return String(str).replace(/[^a-zA-Z0-9_-]/g, function (c) { return '\\' + c; });
    }

    var _entityDecoder = null;
    function decodeEntities(str) {
        if (!str) return '';
        _entityDecoder = _entityDecoder || document.createElement('textarea');
        _entityDecoder.innerHTML = str;
        return _entityDecoder.textContent || _entityDecoder.value || '';
    }

})();
