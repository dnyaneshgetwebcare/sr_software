/**
 * Navbar packing code: masked display, 2-minute reveal, manual refresh, countdown.
 */
(function ($) {
    'use strict';

    $(function () {
        var $box = $('#packing-code-box');
        if (!$box.length) {
            return;
        }

        var $code = $('#packing-code-value');
        var $timer = $('#packing-code-timer');
        var $toggle = $('#packing-code-toggle');
        var $toggleIcon = $toggle.find('i');
        var $refresh = $('#packing-code-refresh');
        var $refreshIcon = $refresh.find('i');

        var expiresAt = parseInt($box.attr('data-expires-at'), 10);
        // Offset between this browser's clock and the server's, in seconds.
        var skew = parseInt($box.attr('data-server-now'), 10) - Math.floor(Date.now() / 1000);
        var refreshing = false;
        var SHOW_MS = 2 * 60 * 1000;
        var visible = false;
        var hideTimer = null;

        function render() {
            $code.text(visible ? $code.attr('data-code') : '****');
            $toggleIcon.attr('class', visible ? 'fas fa-eye-slash' : 'fas fa-eye');
            $toggle.attr('title', visible ? 'Hide code' : 'Show code for 2 minutes');
        }

        function hideCode() {
            visible = false;
            clearTimeout(hideTimer);
            hideTimer = null;
            render();
        }

        function showCode() {
            visible = true;
            clearTimeout(hideTimer);
            hideTimer = setTimeout(hideCode, SHOW_MS);
            render();
        }

        function apply(data) {
            $code.attr('data-code', data.code);
            expiresAt = data.expires_at;
            skew = data.now - Math.floor(Date.now() / 1000);
            render();
        }

        function refresh() {
            if (refreshing) {
                return;
            }
            refreshing = true;
            $.getJSON('index.php?r=packing/app-code')
                .done(apply)
                .always(function () {
                    refreshing = false;
                });
        }

        $toggle.on('click', function () {
            if (visible) {
                hideCode();
            } else {
                showCode();
            }
        });

        $refresh.on('click', function () {
            if (refreshing) {
                return;
            }
            if (!confirm('Generate a new code? The old code will stop working.')) {
                return;
            }
            refreshing = true;
            $refreshIcon.addClass('fa-spin');
            var payload = {};
            payload[$('meta[name="csrf-param"]').attr('content')] = $('meta[name="csrf-token"]').attr('content');
            $.post('index.php?r=packing/app-code-refresh', payload, null, 'json')
                .done(function (data) {
                    apply(data);
                    showCode();
                })
                .fail(function () {
                    alert('Could not generate a new code. Please try again.');
                })
                .always(function () {
                    refreshing = false;
                    $refreshIcon.removeClass('fa-spin');
                });
        });

        function pad(n) {
            return (n < 10 ? '0' : '') + n;
        }

        function tick() {
            var left = expiresAt - (Math.floor(Date.now() / 1000) + skew);
            if (left <= 0) {
                $timer.text('00:00:00');
                refresh();
                return;
            }
            var d = Math.floor(left / 86400);
            var h = Math.floor((left % 86400) / 3600);
            if (d > 0) {
                $timer.text(d + 'd ' + h + 'h');
                return;
            }
            var m = Math.floor((left % 3600) / 60);
            var s = left % 60;
            $timer.text(pad(h) + ':' + pad(m) + ':' + pad(s));
        }

        render();
        tick();
        setInterval(tick, 1000);
    });
})(jQuery);
