jQuery(document).ready(function($) {
    var nonce = xcrmPage.statsNonce;
    var sdkNonce = xcrmPage.sdkNonce;
    var pollInterval = null;
    var currentPercentage = 0;

    function init() {
        checkReadiness();
        initToggle();
        initSdkInstall();
        initConsent();
        pollInterval = setInterval(checkReadiness, 10000);
    }

    function checkReadiness() {
        $.get(ajaxurl, { action: 'xcrm_get_data_readiness', nonce: nonce })
            .done(function(response) {
                if (response.success && response.data) {
                    updateProgress(response.data);
                }
            });
    }

    function updateProgress(data) {
        var percentage = Math.min(data.percentage || 0, 100);
        var eventCount = data.event_count || 0;
        var threshold = data.threshold || 1000;
        var isReady = data.is_ready;

        currentPercentage = percentage;

        if (isReady) {
            showCelebration();
            return;
        }

        $('#xcrm-onboarding-section').removeClass('xcrm-hidden');
        $('#xcrm-celebration').addClass('xcrm-hidden');

        var persianCount = toPersianNumber(eventCount);
        var persianThreshold = toPersianNumber(threshold);
        var persianPercent = toPersianNumber(Math.round(percentage));

        $('#xcrm-progress-fill').css('width', percentage + '%');
        $('#xcrm-progress-text').text(persianCount + ' از ' + persianThreshold + ' رویداد');
        $('#xcrm-progress-percent').text(persianPercent + '٪');
    }

    function showCelebration() {
        if ($('#xcrm-celebration').hasClass('xcrm-hidden') === false) return;

        $('#xcrm-onboarding-section').addClass('xcrm-hidden');
        $('#xcrm-celebration').removeClass('xcrm-hidden');

        startConfetti();

        setTimeout(function() {
            $('#xcrm-celebration').find('.xcrm-celebration-check').addClass('xcrm-celebration-check--animated');
        }, 100);
    }

    function startConfetti() {
        var canvas = document.getElementById('xcrm-confetti-canvas');
        if (!canvas) return;
        var ctx = canvas.getContext('2d');
        canvas.width = canvas.parentElement.offsetWidth;
        canvas.height = canvas.parentElement.offsetHeight;

        var particles = [];
        var colors = ['#7C3AED', '#16A34A', '#D97706', '#DC2626', '#2563EB', '#F59E0B', '#EC4899'];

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

            particles.forEach(function(p) {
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
        $('#xcrm-fake-data-toggle').on('change', function() {
            $.post(ajaxurl, { action: 'xcrm_toggle_demo_mode', nonce: nonce }, function(response) {
                if (response.success) {
                    location.reload();
                }
            });
        });
    }

    function initSdkInstall() {
        $('#xcrm-install-sdk-inline').on('click', function() {
            var $btn = $(this);
            $btn.prop('disabled', true).text('در حال نصب...');
            $.post(ajaxurl, { action: 'xcrm_install_sdk', nonce: sdkNonce }, function(response) {
                if (response.success) {
                    $('#xcrm-sdk-message').html('<div class="xcrm-insight xcrm-insight--success"><div class="xcrm-insight-body">' + response.data.message + '</div></div>').removeClass('xcrm-hidden');
                    setTimeout(function() { location.reload(); }, 1500);
                } else {
                    $('#xcrm-sdk-message').html('<div class="xcrm-insight xcrm-insight--danger"><div class="xcrm-insight-body">' + (response.data.message || 'خطا در نصب SDK') + '</div></div>').removeClass('xcrm-hidden');
                    $btn.prop('disabled', false).text('نصب SDK');
                }
            }).fail(function() {
                $('#xcrm-sdk-message').html('<div class="xcrm-insight xcrm-insight--danger"><div class="xcrm-insight-body">خطا در ارتباط با سرور</div></div>').removeClass('xcrm-hidden');
                $btn.prop('disabled', false).text('نصب SDK');
            });
        });
    }

    function initConsent() {
        $('#xcrm-accept-consent').on('click', function() {
            var $btn = $(this);
            $btn.prop('disabled', true).text('در حال ثبت...');
            $.post(ajaxurl, { action: 'xcrm_accept_consent', nonce: nonce }, function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data.message || 'خطا');
                    $btn.prop('disabled', false).text('موافقم، فعال‌سازی کن');
                }
            }).fail(function() {
                alert('خطا در ارتباط با سرور');
                $btn.prop('disabled', false).text('موافقم، فعال‌سازی کن');
            });
        });
    }

    function toPersianNumber(num) {
        var persianDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return num.toString().replace(/\d/g, function(d) { return persianDigits[d]; });
    }

    init();
});
