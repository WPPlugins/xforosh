jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var sdkNonce = xcrmPage.sdkNonce;
    var pollInterval = null;
    var pollDelay = 10000;          // starts at 10s, backs off on errors
    var maxPollDelay = 60000;       // hard ceiling
    var consecutiveErrors = 0;
    var inFlight = false;           // no duplicate readiness requests
    var readyShown = false;

    function init() {
        checkReadiness();
        initToggle();
        initSdkInstall();
        initConsent();
        initRefresh();
        initIndustryKpis();
        initCategoryBanner();
        initDashboard();
        schedulePoll();

        // Pause polling while the tab is hidden; resume (if still pending).
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                stopPoll();
            } else if (!readyShown) {
                schedulePoll();
                checkReadiness();
            }
        });
    }

    /* ── Industry KPI strip (one cached stats call) ───────────── */
    function initIndustryKpis() {
        var $grid = $('#xcrm-industry-kpis');
        if (!$grid.length) return;

        $.get(ajaxurl, { action: 'xcrm_get_dashboard_kpis', nonce: nonce })
            .done(function (response) {
                var data = (response && response.data) || {};
                if (response && response.success && data.state === 'ok' && data.kpis && data.kpis.length) {
                    A.renderKPIs($grid, data.kpis.map(function (k) {
                        return { label: k.label, value: k.value, unit: '', context: '' };
                    }));
                    $('#xcrm-industry-kpis-msg').addClass('xcrm-hidden');
                } else {
                    var msg = 'هنوز داده کافی برای نمایش شاخص‌های این حوزه ثبت نشده است.';
                    if (data.state === 'unavailable') {
                        msg = 'دریافت شاخص‌ها ممکن نشد؛ چند لحظه دیگر دوباره بررسی کنید.';
                    }
                    $grid.addClass('xcrm-hidden');
                    $('#xcrm-industry-kpis-msg')
                        .html(A.insight('info', null, msg))
                        .removeClass('xcrm-hidden');
                }
            })
            .fail(function () {
                $grid.addClass('xcrm-hidden');
                $('#xcrm-industry-kpis-msg')
                    .html(A.insight('danger', null, 'خطا در دریافت شاخص‌های کسب‌وکار'))
                    .removeClass('xcrm-hidden');
            });
    }

    /* ── Category completion banner ───────────────────────────── */
    function initCategoryBanner() {
        var $banner = $('#xcrm-category-banner');
        if (!$banner.length) return;

        var picker = A.initCategoryPicker({
            nonce: nonce,
            onSelect: function (sel) {
                $('#xcrm-banner-save-category').prop('disabled', !sel);
                bannerSelection = sel;
            }
        });

        $('#xcrm-banner-save-category').on('click', function () {
            if (!bannerSelection) return;
            var $btn = $(this);
            $btn.addClass('is-loading').prop('disabled', true).text('در حال ذخیره...');
            $('#xcrm-banner-save-error').addClass('xcrm-hidden');
            A.saveCompanyCategory(bannerSelection.subId, nonce)
                .done(function (res) {
                    if (res && res.success) {
                        A.toast('success', 'دسته‌بندی کسب‌وکار ذخیره شد — داشبورد به‌روز می‌شود');
                        setTimeout(function () { location.reload(); }, 900);
                    } else {
                        $btn.removeClass('is-loading').prop('disabled', false).text('ذخیره دسته‌بندی');
                        $('#xcrm-banner-save-error')
                            .html(A.insight('danger', null, (res && res.data && res.data.message) || 'خطا در ذخیره'))
                            .removeClass('xcrm-hidden');
                    }
                })
                .fail(function () {
                    $btn.removeClass('is-loading').prop('disabled', false).text('ذخیره دسته‌بندی');
                    $('#xcrm-banner-save-error')
                        .html(A.insight('danger', null, 'خطا در ارتباط با سرور'))
                        .removeClass('xcrm-hidden');
                });
        });

        $('#xcrm-banner-dismiss').on('click', function () {
            $banner.addClass('xcrm-hidden');
        });
    }

    var bannerSelection = null;

    /* ── Dashboard wiring: global filters + quick retry ─────────────────
     * The dashboard's snapshot widget grid, widget picker, prev-period
     * delta loads and on-screen CSV export are gone with the widget
     * section — everything below stays null-guarded and inert where the
     * elements are absent. The KPI overview, status strip, consent,
     * SDK install, category banner and readiness flows are untouched. */

    function initDashboard() {
        // Global filter bar: URL-synced (XCRMAdmin.filters.init) — the
        // state mirrors into the query string and carries to every page.
        A.filters.init({
            $bar: $('#xcrm-filter-bar'),
            params: []
        });

        // Quick retry re-runs the KPI overview loader behind the error card.
        A.bindRetry('#xcrm-dashboard-retry', function () {
            A.showContent();
            initIndustryKpis();
        });
    }

    function schedulePoll() {
        stopPoll();
        if (readyShown) return;
        pollInterval = setInterval(function () {
            if (document.hidden || readyShown) return;
            checkReadiness();
        }, pollDelay);
    }

    function stopPoll() {
        if (pollInterval) {
            clearInterval(pollInterval);
            pollInterval = null;
        }
    }

    function checkReadiness() {
        if (inFlight || readyShown) return;      // single in-flight request
        inFlight = true;
        var $refresh = $('#xcrm-readiness-refresh');
        $refresh.addClass('is-loading').prop('disabled', true);
        $.get(ajaxurl, { action: 'xcrm_get_data_readiness', nonce: nonce })
            .done(function (response) {
                if (response && response.success && response.data) {
                    consecutiveErrors = 0;
                    pollDelay = 10000;
                    updateProgress(response.data);
                } else {
                    // Server rejected the poll (nonce/capability/proxy) —
                    // back off exactly like a transport failure instead of
                    // resetting to the fast cadence. No toast: the onboarding
                    // card keeps the last known state (poll must not spam).
                    consecutiveErrors++;
                    pollDelay = Math.min(maxPollDelay, 10000 * Math.pow(2, Math.min(consecutiveErrors, 3)));
                    schedulePoll();
                }
            })
            .fail(function () {
                consecutiveErrors++;
                // Back off after consecutive errors (max 60s). Background
                // poll: no toast here — the onboarding card already shows
                // the live state and a toast per poll would spam the screen.
                pollDelay = Math.min(maxPollDelay, 10000 * Math.pow(2, Math.min(consecutiveErrors, 3)));
                schedulePoll();
            })
            .always(function () {
                inFlight = false;
                $refresh.removeClass('is-loading').prop('disabled', false);
            });
    }

    function initRefresh() {
        $('#xcrm-readiness-refresh').on('click', function () {
            checkReadiness();
        });
    }

    function updateProgress(data) {
        var percentage = Math.min(data.percentage || 0, 100);
        var eventCount = data.event_count || 0;
        var threshold = data.threshold || 1000;
        var isReady = data.is_ready;

        if (isReady) {
            showCelebration();
            return;
        }

        $('#xcrm-onboarding-section').removeClass('xcrm-hidden');
        $('#xcrm-celebration').addClass('xcrm-hidden');

        $('#xcrm-progress-fill').css('width', percentage + '%');
        $('#xcrm-progress-text').text(A.toPersianNumber(eventCount) + ' از ' + A.toPersianNumber(threshold) + ' رویداد');
        $('#xcrm-progress-percent').text(A.toPersianNumber(Math.round(percentage)) + '٪');
    }

    function showCelebration() {
        var $celebration = $('#xcrm-celebration');
        if (!$celebration.length) {
            // Screen without the celebration card: still retire the poll —
            // otherwise checkReadiness() would loop forever.
            readyShown = true;
            stopPoll();
            return;
        }
        if (!$celebration.hasClass('xcrm-hidden')) return;
        readyShown = true;
        stopPoll(); // stop all background polling once complete

        $('#xcrm-onboarding-section').addClass('xcrm-hidden');
        $celebration.removeClass('xcrm-hidden');

        startConfetti();

        setTimeout(function () {
            $celebration.find('.xcrm-celebration-check').addClass('xcrm-celebration-check--animated');
        }, 100);
    }

    function startConfetti() {
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        var canvas = document.getElementById('xcrm-confetti-canvas');
        if (!canvas || !canvas.parentElement) return;
        var ctx = canvas.getContext('2d');
        if (!ctx) return;
        canvas.width = canvas.parentElement.offsetWidth;
        canvas.height = canvas.parentElement.offsetHeight;

        var particles = [];
        var colors = ['#6366F1', '#10B981', '#F59E0B', '#F04438', '#0EA5E9', '#EC4899'];

        for (var i = 0; i < 80; i++) {
            particles.push({
                x: Math.random() * canvas.width,
                y: Math.random() * canvas.height - canvas.height,
                vx: (Math.random() - 0.5) * 4,
                vy: Math.random() * 3 + 2,
                color: colors[Math.floor(Math.random() * colors.length)],
                size: Math.random() * 6 + 3,
                rotation: Math.random() * 360,
                rotationSpeed: (Math.random() - 0.5) * 10,
                opacity: 1
            });
        }

        var frame = 0;
        var maxFrames = 180;

        function animate() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);

            particles.forEach(function (p) {
                ctx.save();
                ctx.translate(p.x, p.y);
                ctx.rotate(p.rotation * Math.PI / 180);
                ctx.globalAlpha = p.opacity;
                ctx.fillStyle = p.color;
                ctx.fillRect(-p.size / 2, -p.size / 2, p.size, p.size);
                ctx.restore();

                p.x += p.vx;
                p.y += p.vy;
                p.vy += 0.05;
                p.rotation += p.rotationSpeed;

                if (frame > maxFrames * 0.6) {
                    p.opacity -= 0.02;
                }
            });

            frame++;
            if (frame < maxFrames) {
                requestAnimationFrame(animate);
            }
        }

        animate();
    }

    function initToggle() {
        A.bindDemoToggle(nonce);
    }

    function initSdkInstall() {
        $('#xcrm-install-sdk-inline').on('click', function () {
            var $btn = $(this);
            $btn.addClass('is-loading').prop('disabled', true).text('در حال نصب...');
            $.post(ajaxurl, { action: 'xcrm_install_sdk', nonce: sdkNonce }, function (response) {
                if (response.success) {
                    $('#xcrm-sdk-message')
                        .html(A.insight('success', null, response.data.message))
                        .removeClass('xcrm-hidden');
                    setTimeout(function () { location.reload(); }, 1500);
                } else {
                    $('#xcrm-sdk-message')
                        .html(A.insight('danger', null, response.data.message || 'خطا در نصب SDK'))
                        .removeClass('xcrm-hidden');
                    $btn.removeClass('is-loading').prop('disabled', false).text('نصب SDK');
                }
            }).fail(function () {
                $('#xcrm-sdk-message')
                    .html(A.insight('danger', null, 'خطا در ارتباط با سرور'))
                    .removeClass('xcrm-hidden');
                $btn.removeClass('is-loading').prop('disabled', false).text('نصب SDK');
            });
        });
    }

    function initConsent() {
        $('#xcrm-accept-consent').on('click', function () {
            var $btn = $(this);
            var originalLabel = $btn.html();
            $btn.addClass('is-loading').prop('disabled', true).text('در حال ثبت...');
            $.post(ajaxurl, { action: 'xcrm_accept_consent', nonce: nonce }, function (response) {
                if (response.success) {
                    location.reload();
                } else {
                    A.toast('error', response.data.message || 'خطا');
                    $btn.removeClass('is-loading').prop('disabled', false).html(originalLabel);
                }
            }).fail(function () {
                A.toast('error', 'خطا در ارتباط با سرور');
                $btn.removeClass('is-loading').prop('disabled', false).html(originalLabel);
            });
        });
    }

    init();
});
