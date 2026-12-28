{{--
    Pull down to refresh, for the installed app on phones and tablets.
    An installed app has no browser reload button, and the page itself never scrolls
    (only <main> does), so the phone's own pull-to-refresh can't happen. Pulling <main>
    down from the very top past the line reloads the page.
--}}
<style>
    #ptr{position:fixed;left:50%;top:calc(env(safe-area-inset-top) + 6px);z-index:2147482000;width:40px;height:40px;margin-left:-20px;border-radius:9999px;display:flex;align-items:center;justify-content:center;background:#fff;color:#2563eb;box-shadow:0 4px 14px rgba(15,23,42,.18);transform:translateY(-70px);opacity:0;pointer-events:none}
    .dark #ptr{background:#111827;color:#60a5fa}
    #ptr.is-settling{transition:transform .25s ease,opacity .25s ease}
    #ptr svg{width:20px;height:20px;transition:transform .15s ease}
    #ptr.is-ready svg{transform:rotate(180deg)}
    #ptr.is-loading svg{animation:ptr-spin .8s linear infinite}
    @keyframes ptr-spin{to{transform:rotate(360deg)}}
</style>
<div id="ptr" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
</div>
<script>
(function () {
    var installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    var touch = window.matchMedia('(pointer: coarse)').matches;
    var ptr = document.getElementById('ptr');
    var main = document.querySelector('main');
    if (!installed || !touch || !main) { ptr.remove(); return; }

    var THRESHOLD = 80, MAX = 130;
    var startY = 0, startX = 0, pull = 0, tracking = false, pulling = false, loading = false;

    function show(distance) {
        ptr.style.transform = 'translateY(' + (distance - 50) + 'px) rotate(' + (distance * 2) + 'deg)';
        ptr.style.opacity = Math.min(1, distance / 50);
        ptr.classList.toggle('is-ready', distance >= THRESHOLD);
    }
    function reset() {
        ptr.classList.add('is-settling');
        ptr.style.transform = 'translateY(-70px)';
        ptr.style.opacity = 0;
        ptr.classList.remove('is-ready');
        setTimeout(function () { ptr.classList.remove('is-settling'); }, 260);
    }
    // Ignore the gesture if it starts in something scrolled down (a normal scroll) or in a
    // popup, bottom sheet or drawer (fixed on screen, even when it sits inside <main>).
    function scrolledInside(el) {
        for (; el && el !== main; el = el.parentElement) {
            if (el.scrollTop > 0 || getComputedStyle(el).position === 'fixed') return true;
        }
        return main.scrollTop > 0;
    }

    main.addEventListener('touchstart', function (e) {
        if (loading || e.touches.length !== 1 || scrolledInside(e.target)) { tracking = false; return; }
        tracking = true; pulling = false; pull = 0;
        startY = e.touches[0].clientY; startX = e.touches[0].clientX;
    }, { passive: true });

    main.addEventListener('touchmove', function (e) {
        if (!tracking) return;
        var dy = e.touches[0].clientY - startY, dx = e.touches[0].clientX - startX;
        if (!pulling) {
            if (Math.abs(dx) > Math.abs(dy) || dy <= 6) { if (dy < 0 || Math.abs(dx) > 10) tracking = false; return; }
            pulling = true;
        }
        e.preventDefault(); // stop the rubber-band so the gesture belongs to the refresh
        pull = Math.min(MAX, dy * 0.5);
        show(pull);
    }, { passive: false });

    function end() {
        if (!tracking) return;
        tracking = false;
        if (!pulling) return;
        if (pull >= THRESHOLD) {
            loading = true;
            ptr.classList.add('is-settling', 'is-loading');
            ptr.classList.remove('is-ready');
            ptr.style.transform = 'translateY(' + (THRESHOLD - 50) + 'px)';
            ptr.style.opacity = 1;
            setTimeout(function () { window.location.reload(); }, 150);
        } else {
            reset();
        }
    }
    main.addEventListener('touchend', end);
    main.addEventListener('touchcancel', function () { tracking = false; if (!loading) reset(); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { loading = false; ptr.classList.remove('is-loading'); reset(); } });
})();
</script>
