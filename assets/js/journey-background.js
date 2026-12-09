/**
 * ----------------------------------------------------------------
 * The page background follows the Learning Journey map, on the public
 * home, member home and the Learning Journey page (moved here from
 * member-home.js so they all share it). Whenever the journey slider -- or,
 * on the Learning Journey page, the trail map (#ljm-root,
 * learning-journey-map.js) -- moves into a different zone (its
 * 'journeyzone' event), read that zone's art, take
 * the average colour of its top, middle and bottom thirds, and make those
 * the page gradient (--jz-bg-1/2/3 on <body>: registered in
 * journey-slider.css and learning-journey-map.css so they fade between
 * zones; used by home.css, member-home.css and learning-journey-map.css). On the public home the slider moves on by itself
 * every 5s, so the background changes with it.
 * Each colour is mixed with white until the page's dark text (#2c2a27)
 * is at least 4.5:1 on it -- the lava and forest art average out far
 * too dark to put text on otherwise.
 * ----------------------------------------------------------------
 */
(function () {

    var slider = document.querySelector('.journey-slider, #ljm-root');
    if (!slider || !window.CustomEvent) { return; }

    var INK   = [44, 42, 39];   // #2c2a27
    var cache = {};             // image url => [c1, c2, c3]
    var want  = null;           // the latest zone asked for; earlier loads that finish late are ignored

    function luminance(c) {
        var v = c.map(function (x) {
            x /= 255;
            return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
    }

    function contrast(a, b) {
        var la = luminance(a), lb = luminance(b);
        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    }

    function mixWhite(c, t) {
        return c.map(function (x) { return Math.round(x + (255 - x) * t); });
    }

    // an average of a whole picture comes out greyer than the picture looks:
    // push its saturation back up (in HSL) before lightening it
    function vivid(c) {
        var r = c[0] / 255, g = c[1] / 255, b = c[2] / 255;
        var max = Math.max(r, g, b), min = Math.min(r, g, b);
        var l = (max + min) / 2, d = max - min;
        if (!d) { return c; }
        var sat = d / (1 - Math.abs(2 * l - 1));
        var h = max === r ? ((g - b) / d) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
        sat = Math.min(1, sat * 1.8);
        var C = (1 - Math.abs(2 * l - 1)) * sat, X = C * (1 - Math.abs(h % 2 - 1)), m = l - C / 2;
        var hh = (h + 6) % 6;
        var rgb = hh < 1 ? [C, X, 0] : hh < 2 ? [X, C, 0] : hh < 3 ? [0, C, X] : hh < 4 ? [0, X, C] : hh < 5 ? [X, 0, C] : [C, 0, X];
        return rgb.map(function (v) { return Math.round((v + m) * 255); });
    }

    // a soft version of the colour that dark text still reads on
    function soften(c, base) {
        c = vivid(c);
        var t = base;
        var out = mixWhite(c, t);
        while (contrast(out, INK) < 4.5 && t < 1) { t += 0.05; out = mixWhite(c, t); }
        return 'rgb(' + out.join(',') + ')';
    }

    function sample(url, done) {
        if (cache[url]) { done(cache[url]); return; }
        var img = new Image();
        img.onload = function () {
            try {
                var W = 32, H = 12;   // a thumbnail is plenty for an average
                var canvas = document.createElement('canvas');
                canvas.width = W; canvas.height = H;
                var ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, W, H);
                var px = ctx.getImageData(0, 0, W, H).data;
                var bands = [[0, 0, 0, 0], [0, 0, 0, 0], [0, 0, 0, 0]];
                for (var y = 0; y < H; y++) {
                    var b = bands[Math.min(2, Math.floor(y / (H / 3)))];
                    for (var x = 0; x < W; x++) {
                        var i = (y * W + x) * 4;
                        if (px[i + 3] < 128) { continue; }   // see-through edges of the art
                        b[0] += px[i]; b[1] += px[i + 1]; b[2] += px[i + 2]; b[3]++;
                    }
                }
                var avg = bands.map(function (b) { return b[3] ? [b[0] / b[3], b[1] / b[3], b[2] / b[3]] : [255, 255, 255]; });
                // top lightest (sky-like), deepening towards the bottom like the agreed blue/green
                cache[url] = [soften(avg[0], 0.55), soften(avg[1], 0.4), soften(avg[2], 0.25)];
                done(cache[url]);
            } catch (e) {
                // a cross-origin image taints the canvas: keep the CSS band colours
            }
        };
        img.src = url;
    }

    function apply(url) {
        if (!url) { return; }
        want = url;
        sample(url, function (cols) {
            if (want !== url) { return; }
            var s = document.body.style;
            s.setProperty('--jz-bg-1', cols[0]);
            s.setProperty('--jz-bg-2', cols[1]);
            s.setProperty('--jz-bg-3', cols[2]);
        });
    }

    slider.addEventListener('journeyzone', function (e) { apply(e.detail && e.detail.image); });
    apply(slider.getAttribute('data-zone-image'));   // the zone it opened on (the map sets it later, with an event)

})();
