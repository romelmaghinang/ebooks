(function () {

    var cards = document.querySelectorAll('.collection-card[data-hover]');
    if (!cards.length) { return; }

    // Swap main <-> hover image on hover (the gif plays fresh each time).
    // Each hover gif (~200-340 KB) is fetched the first time its tile is
    // hovered or focused, not all of them on page load (~1.3 MB that most
    // visits never use); until it arrives the still image stays, so there's
    // no blank flash. Touch screens never hover, so they never fetch them.
    cards.forEach(function (card) {
        var img   = card.querySelector('.collection-card__img img');
        var main  = card.getAttribute('data-main');
        var hover = card.getAttribute('data-hover');
        if (!img || !main || !hover) { return; }

        var ready = false;   // the gif has downloaded
        var over  = false;   // pointer / focus on the tile right now

        function enter() {
            over = true;
            if (ready) { img.src = hover; return; }
            var pre = new Image();
            pre.onload = function () { ready = true; if (over) { img.src = hover; } };
            pre.src = hover;
        }
        function leave() { over = false; img.src = main; }

        card.addEventListener('mouseenter', enter);
        card.addEventListener('mouseleave', leave);
        card.addEventListener('focus', enter);
        card.addEventListener('blur', leave);
    });

})();

/* Lazy-load book covers: swap the skeleton for the image once it loads
   (the <img> already has loading="lazy"; this just clears the shimmer). */
(function () {
    var imgs = document.querySelectorAll('.books-wrap .book-item .book img');
    imgs.forEach(function (img) {
        if (img.complete && img.naturalWidth) {
            img.classList.add('is-loaded');
        } else {
            img.addEventListener('load', function () { img.classList.add('is-loaded'); });
            img.addEventListener('error', function () { img.classList.add('is-loaded'); });
        }
    });
})();
