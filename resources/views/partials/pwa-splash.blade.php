{{--
    Launch splash + page-loading bar.
    - Splash: shown on the first page of a session when CrewHR runs as an installed app,
      or on a phone/tablet browser. It tracks the real page load and fades out when done.
    - Loading bar: a thin bar along the top while the next page loads after a link tap
      or form submit (installed apps have no browser loading indicator of their own).
    Styles are inline so both paint before the main stylesheet arrives.
--}}
<style>
    #app-splash{position:fixed;inset:0;z-index:2147483000;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:28px;background:#0b132b;color:#e2e8f0;transition:opacity .3s ease,visibility .3s ease;padding:env(safe-area-inset-top) 24px env(safe-area-inset-bottom)}
    #app-splash.is-done{opacity:0;visibility:hidden}
    #app-splash img{max-width:180px;max-height:64px;object-fit:contain}
    #app-splash .splash-name{font:700 15px/1.2 -apple-system,BlinkMacSystemFont,"Plus Jakarta Sans",system-ui,sans-serif;letter-spacing:.02em;color:#cbd5e1}
    #app-splash .splash-track{width:min(220px,60vw);height:4px;border-radius:9999px;background:rgba(148,163,184,.25);overflow:hidden}
    #app-splash .splash-fill{height:100%;width:0;border-radius:inherit;background:linear-gradient(90deg,#3b82f6,#22d3ee);transition:width .25s ease-out}
    #app-splash .splash-pct{font:600 11px/1 -apple-system,BlinkMacSystemFont,system-ui,sans-serif;color:#64748b;font-variant-numeric:tabular-nums;margin-top:-16px}
    #nav-progress{position:fixed;top:0;left:0;right:0;z-index:2147483001;height:3px;pointer-events:none;opacity:0;transition:opacity .2s ease}
    #nav-progress.is-active{opacity:1}
    #nav-progress .nav-fill{height:100%;width:0;background:linear-gradient(90deg,#3b82f6,#22d3ee);box-shadow:0 0 8px rgba(59,130,246,.6);transition:width .2s ease-out}
</style>

<div id="app-splash" role="progressbar" aria-label="Loading {{ app_setting('company_name', 'Loops HR') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
    <img src="{{ app_logo('dark') }}" alt="{{ app_setting('company_name', 'Loops HR') }}" onerror="this.remove()">
    <div class="splash-name">{{ app_setting('company_name', 'Loops HR') }}</div>
    <div class="splash-track"><div class="splash-fill"></div></div>
    <div class="splash-pct">0%</div>
</div>
<div id="nav-progress" aria-hidden="true"><div class="nav-fill"></div></div>

<script>
(function () {
    var splash = document.getElementById('app-splash');
    var installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    var touch = window.matchMedia('(pointer: coarse)').matches;
    var seen = false;
    try { seen = sessionStorage.getItem('crewhr-splash') === '1'; sessionStorage.setItem('crewhr-splash', '1'); } catch (e) {}

    // ---- Launch splash -------------------------------------------------------
    if (!(installed || touch) || seen) {
        splash.remove();
    } else {
        var fill = splash.querySelector('.splash-fill');
        var pct = splash.querySelector('.splash-pct');
        var shown = Date.now(), value = 0, finished = false;
        var set = function (v) {
            value = Math.max(value, Math.min(100, v));
            fill.style.width = value + '%';
            pct.textContent = Math.round(value) + '%';
            splash.setAttribute('aria-valuenow', Math.round(value));
        };
        // Creep towards 90% while waiting; real milestones push it further.
        var trickle = setInterval(function () { if (value < 90) set(value + (90 - value) * 0.08); }, 120);
        var finish = function () {
            if (finished) return;
            finished = true;
            clearInterval(trickle);
            set(100);
            // Stay up long enough to read, so it doesn't just flash.
            setTimeout(function () {
                splash.classList.add('is-done');
                setTimeout(function () { splash.remove(); }, 350);
            }, Math.max(250, 700 - (Date.now() - shown)));
        };
        set(15);
        document.addEventListener('DOMContentLoaded', function () { set(70); });
        if (document.readyState === 'complete') finish(); else window.addEventListener('load', finish);
        setTimeout(finish, 8000); // never block the app if something on the page hangs
    }

    // ---- Page-change loading bar --------------------------------------------
    var bar = document.getElementById('nav-progress');
    var barFill = bar.querySelector('.nav-fill');
    var barValue = 0, barTimer = null, barSafety = null;
    var skip = /\/(logout|export|download|print)|\.(pdf|csv|xlsx?|zip)(\?|$)/i;

    function barSet(v) { barValue = v; barFill.style.width = v + '%'; }
    function barStart() {
        clearInterval(barTimer); clearTimeout(barSafety);
        barSet(8);
        bar.classList.add('is-active');
        barTimer = setInterval(function () { if (barValue < 92) barSet(barValue + (92 - barValue) * 0.1); }, 150);
        barSafety = setTimeout(barStop, 15000); // e.g. a file download that never leaves the page
    }
    function barStop() {
        clearInterval(barTimer); clearTimeout(barSafety);
        if (!bar.classList.contains('is-active')) return;
        barSet(100);
        setTimeout(function () { bar.classList.remove('is-active'); setTimeout(function () { barSet(0); }, 200); }, 150);
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.hasAttribute('download') || (a.target && a.target !== '_self')) return;
        var url;
        try { url = new URL(a.href, location.href); } catch (err) { return; }
        if (url.origin !== location.origin || !/^https?:$/.test(url.protocol) || skip.test(url.pathname)) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return; // in-page jump
        barStart();
    });
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || (form.target && form.target !== '_self')) return;
        if (skip.test(form.getAttribute('action') || '')) return;
        barStart();
    });
    // Coming back with the Back button restores the old page from memory: clear the bar.
    window.addEventListener('pageshow', barStop);
})();
</script>
