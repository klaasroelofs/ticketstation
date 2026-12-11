/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 *
 * Zoom of the seat charts drawn by SeatChart::open(): the zoom buttons and pinching with two fingers
 * scale the chart inside its scroll area and keep the point they zoom around where it was.
 *
 * Seat tooltips: a seat with data-ts-tip (lines separated by newlines, the first one being the
 * seat itself) shows that text next to it on hover or keyboard focus, and for a moment after a
 * tap, since a tap also picks the seat. An ancestor with data-ts-tip-taken/data-ts-tip-mine
 * supplies the line for a taken seat or the customer's own choice.
 */
(function () {
    'use strict';

    var STEPS = [1, 1.5, 2, 3, 4];
    var MAX_ZOOM = STEPS[STEPS.length - 1];

    // Zooms the chart, keeping the point at (x, y) in the viewport (default: the middle of the view)
    // where it was.
    function zoomTo(frame, zoom, x, y) {
        var scroll = frame.querySelector('.ts-chart-scroll');
        var box = scroll.getBoundingClientRect();
        var before = parseFloat(frame.style.getPropertyValue('--ts-zoom')) || 1;
        var ox = x === undefined ? scroll.clientWidth / 2 : x - box.left;
        var oy = y === undefined ? scroll.clientHeight / 2 : y - box.top;
        var cx = (scroll.scrollLeft + ox) / before;
        var cy = (scroll.scrollTop + oy) / before;

        frame.style.setProperty('--ts-zoom', zoom);
        scroll.scrollLeft = cx * zoom - ox;
        scroll.scrollTop = cy * zoom - oy;
    }

    // Turning the chart 180 degrees (only on charts with a data-ts-rotate button). The choice is
    // remembered, so the next seat plan page opens the way the operator left it.
    var ROTATE_KEY = 'ticketstation.seatchart.rotated';

    function storedRotation() {
        try {
            return window.localStorage.getItem(ROTATE_KEY) === '1';
        } catch (e) {
            return false;
        }
    }

    function setRotated(frame, rotated) {
        var chart = frame.querySelector('.ts-chart');
        var button = frame.querySelector('[data-ts-rotate]');

        chart.classList.toggle('ts-chart--rotated', rotated);

        if (button) {
            button.setAttribute('aria-pressed', rotated ? 'true' : 'false');
        }
    }

    function initRotation() {
        if (storedRotation()) {
            Array.prototype.forEach.call(document.querySelectorAll('.ts-chart-frame'), function (frame) {
                if (frame.querySelector('[data-ts-rotate]')) {
                    setRotated(frame, true);
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRotation);
    } else {
        initRotation();
    }

    document.addEventListener('click', function (event) {
        var rotate = event.target.closest('[data-ts-rotate]');

        if (!rotate) {
            return;
        }

        var frame = rotate.closest('.ts-chart-frame');
        var rotated = !frame.querySelector('.ts-chart').classList.contains('ts-chart--rotated');

        hideTip();
        setRotated(frame, rotated);

        try {
            window.localStorage.setItem(ROTATE_KEY, rotated ? '1' : '0');
        } catch (e) {
            // Private mode: the chart still turns, it just is not remembered.
        }
    });

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-ts-zoom]');

        if (!button) {
            return;
        }

        hideTip();

        var frame = button.closest('.ts-chart-frame');
        var current = parseFloat(frame.style.getPropertyValue('--ts-zoom')) || 1;
        var action = button.getAttribute('data-ts-zoom');

        // Pinching can leave the zoom between two steps: go to the next step from there.
        if (action === 'in') {
            zoomTo(frame, STEPS.filter(function (step) { return step > current + 0.001; })[0] || MAX_ZOOM);
        } else if (action === 'out') {
            zoomTo(frame, STEPS.filter(function (step) { return step < current - 0.001; }).pop() || 1);
        } else {
            zoomTo(frame, 1);
        }
    });

    // Pinch to zoom on a touch screen. Two fingers zoom around the point between them; one finger
    // still scrolls the chart. The touch handlers are not passive, since the page's own pinch zoom
    // and scrolling have to be stopped while the chart is being pinched.
    var pinch = null;
    var pinchEnded = 0;

    function touchDistance(touches) {
        return Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY);
    }

    document.addEventListener('touchstart', function (event) {
        var scroll = event.target.closest ? event.target.closest('.ts-chart-scroll') : null;

        if (!scroll || event.touches.length !== 2) {
            return;
        }

        var frame = scroll.closest('.ts-chart-frame');
        var start = touchDistance(event.touches);

        if (!frame || start < 1) {
            return;
        }

        hideTip();
        pinch = {frame: frame, start: start, zoom: parseFloat(frame.style.getPropertyValue('--ts-zoom')) || 1};
    }, {passive: true});

    document.addEventListener('touchmove', function (event) {
        if (!pinch || event.touches.length !== 2) {
            return;
        }

        event.preventDefault();

        var zoom = Math.round(Math.min(MAX_ZOOM, Math.max(1, pinch.zoom * touchDistance(event.touches) / pinch.start)) * 100) / 100;
        var x = (event.touches[0].clientX + event.touches[1].clientX) / 2;
        var y = (event.touches[0].clientY + event.touches[1].clientY) / 2;

        zoomTo(pinch.frame, zoom, x, y);
    }, {passive: false});

    function pinchStop(event) {
        if (pinch && event.touches.length < 2) {
            pinch = null;
            pinchEnded = Date.now();
        }
    }

    document.addEventListener('touchend', pinchStop);
    document.addEventListener('touchcancel', pinchStop);

    // Lifting the fingers after a pinch must not pick the seat under them.
    document.addEventListener('click', function (event) {
        if (pinchEnded && Date.now() - pinchEnded < 500) {
            event.stopPropagation();
            event.preventDefault();
        }
    }, true);
    var TAP_TIME = 2500;
    var tip = null;
    var tipSeat = null;
    var tipTimer = 0;
    // Redraws the tooltip when the seat changes state while it is shown (picked or removed).
    var watcher = window.MutationObserver ? new MutationObserver(function () {
        if (tipSeat) {
            showTip(tipSeat);
        }
    }) : null;

    function seatOf(target) {
        return target && target.closest ? target.closest('.ts-chart [data-ts-tip]') : null;
    }

    function showTip(seat) {
        var frame = seat.closest('.ts-chart-frame');

        if (!frame) {
            return;
        }

        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'ts-chart-tip';
            // No role="tooltip": Joomla templates style (and hide) every element with that role.
            tip.setAttribute('aria-hidden', 'true');
        }

        if (tip.parentNode !== frame) {
            frame.appendChild(tip);
        }

        var lines = seat.getAttribute('data-ts-tip').split('\n');
        var labels = seat.closest('[data-ts-tip-taken]');

        if (labels && seat.classList.contains('seat-element--mine')) {
            lines.push(labels.getAttribute('data-ts-tip-mine'));
        } else if (labels && seat.classList.contains('seat-element--taken') && !seat.classList.contains('seat-element--offsale')) {
            lines.push(labels.getAttribute('data-ts-tip-taken'));
        }

        tip.textContent = '';
        lines.forEach(function (line, i) {
            var el = document.createElement(i === 0 ? 'strong' : 'span');
            el.textContent = line;
            tip.appendChild(el);
        });
        tip.hidden = false;

        if (tipSeat !== seat && watcher) {
            watcher.disconnect();
            watcher.observe(seat, {attributes: true, attributeFilter: ['class']});
        }
        tipSeat = seat;

        // Above the seat, or below it when there is no room; never past the sides of the chart.
        // Measured at the frame's corner, since at its previous place it may be squeezed.
        tip.style.left = '0';
        tip.style.top = '0';

        var f = frame.getBoundingClientRect();
        var s = seat.getBoundingClientRect();
        var gap = 6;
        var left = s.left - f.left + s.width / 2 - tip.offsetWidth / 2;
        var top = s.top - f.top - tip.offsetHeight - gap;

        tip.style.left = Math.max(0, Math.min(left, f.width - tip.offsetWidth)) + 'px';
        tip.style.top = (top < 0 ? s.bottom - f.top + gap : top) + 'px';
    }

    function hideTip() {
        clearTimeout(tipTimer);

        if (tip) {
            tip.hidden = true;
        }

        if (watcher) {
            watcher.disconnect();
        }
        tipSeat = null;
    }

    document.addEventListener('pointerover', function (event) {
        var seat = seatOf(event.target);

        if (seat && event.pointerType !== 'touch' && seat !== tipSeat) {
            showTip(seat);
        }
    });

    document.addEventListener('pointerout', function (event) {
        var seat = seatOf(event.target);

        if (seat && event.pointerType !== 'touch' && seat === tipSeat && !seat.contains(event.relatedTarget)) {
            hideTip();
        }
    });

    // A tap shows the tooltip for a moment; a tap anywhere else closes it.
    document.addEventListener('pointerdown', function (event) {
        if (event.pointerType !== 'touch') {
            return;
        }

        var seat = seatOf(event.target);

        if (!seat) {
            hideTip();
            return;
        }

        showTip(seat);
        clearTimeout(tipTimer);
        tipTimer = setTimeout(hideTip, TAP_TIME);
    });

    document.addEventListener('focusin', function (event) {
        var seat = seatOf(event.target);

        if (seat) {
            showTip(seat);
        }
    });

    document.addEventListener('focusout', function (event) {
        if (seatOf(event.target) === tipSeat) {
            hideTip();
        }
    });

    // Scrolling the chart (or the page) would leave the tooltip behind.
    document.addEventListener('scroll', function () {
        if (tipSeat) {
            hideTip();
        }
    }, true);
})();
