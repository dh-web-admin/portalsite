/**
 * Dashboard — "scroll past the tiles" easter egg. Requires 50 scroll/swipe/
 * key attempts before the page actually scrolls past the tile grid.
 */
(function(){
    // Require at least 50 scroll attempts before enabling page scroll
    var scrollAttempts = 0;
    var scrollUnlocked = false;
    var requiredScrolls = 50;
    var lastTouchY = null;

    function reallyUnlockScroll() {
        if (scrollUnlocked) return;
        scrollUnlocked = true;
        try { document.body.style.overflowY = ''; } catch (e) {}
        try { window.removeEventListener('wheel', onWheelAttempt, wheelOpts); } catch (e) {}
        try {
            window.removeEventListener('touchmove', onTouchAttempt, touchOpts);
            window.removeEventListener('touchstart', onTouchStart, touchOpts);
        } catch (e) {}
        try { window.removeEventListener('keydown', onKeyAttempt, true); } catch (e) {}
    }

    function registerAttempt(e) {
        if (scrollUnlocked) return true;
        scrollAttempts++;
        if (scrollAttempts >= requiredScrolls) {
            reallyUnlockScroll();
            return true;
        }
        if (e && typeof e.preventDefault === 'function') {
            e.preventDefault();
        }
        return false;
    }

    var wheelOpts = { passive: false };
    var touchOpts = { passive: false };

    function onWheelAttempt(e) {
        if (!e || typeof e.deltaY === 'undefined' || e.deltaY <= 0) return;
        registerAttempt(e);
    }

    function onTouchAttempt(e) {
        if (!e || !e.touches || e.touches.length === 0) return;
        var currentY = e.touches[0].clientY;
        if (lastTouchY === null) {
            lastTouchY = currentY;
            return;
        }
        var isDownwardScroll = currentY < lastTouchY;
        lastTouchY = currentY;
        if (!isDownwardScroll) return;
        registerAttempt(e);
    }

    function onTouchStart(e) {
        if (!e || !e.touches || e.touches.length === 0) return;
        lastTouchY = e.touches[0].clientY;
    }

    function onKeyAttempt(e) {
        var code = e.keyCode || e.which;
        var downKeys = [32,34,35,40];
        if (downKeys.indexOf(code) === -1) return;
        registerAttempt(e);
    }

    // On initial load, lock vertical scroll just for this dashboard page
    try {
        document.body.style.overflowY = 'hidden';
        window.addEventListener('wheel', onWheelAttempt, wheelOpts);
        window.addEventListener('touchmove', onTouchAttempt, touchOpts);
        window.addEventListener('touchstart', onTouchStart, touchOpts);
        window.addEventListener('keydown', onKeyAttempt, true);
    } catch (e) {}
})();
