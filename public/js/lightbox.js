(function (window, document) {
    'use strict';

    var MIN_ZOOM = 1.0;
    var MAX_ZOOM = 3.0;
    var ZOOM_STEP = 0.25;
    var TRIGGER_SELECTOR = 'img.zoomable-image';

    function isValidStimulusImage(el) {
        if (!el || el.tagName !== 'IMG' || !el.classList.contains('zoomable-image')) {
            return false;
        }

        var rawSrc = (el.getAttribute('src') || '').trim();
        if (!rawSrc || rawSrc === '#') {
            return false;
        }

        if (el.complete && el.naturalWidth === 0) {
            return false;
        }

        return true;
    }

    function clamp(value, min, max) {
        return Math.min(Math.max(value, min), max);
    }

    function init() {
        var lightbox = document.getElementById('onmk-lightbox');
        if (!lightbox || lightbox.getAttribute('data-lightbox-initialized') === '1') {
            return;
        }
        lightbox.setAttribute('data-lightbox-initialized', '1');

        var stage = document.getElementById('onmk-lightbox-stage');
        var image = document.getElementById('onmk-lightbox-image');
        var closeBtn = document.getElementById('onmk-lightbox-close');
        var zoomOutBtn = document.getElementById('onmk-lightbox-zoom-out');
        var zoomInBtn = document.getElementById('onmk-lightbox-zoom-in');
        var resetBtn = document.getElementById('onmk-lightbox-reset');
        var zoomValueEl = document.getElementById('onmk-lightbox-zoom-value');

        var currentZoom = MIN_ZOOM;
        var panX = 0;
        var panY = 0;
        var lastTrigger = null;

        var isPointerDown = false;
        var activePointerId = null;
        var dragStartX = 0;
        var dragStartY = 0;
        var panStartX = 0;
        var panStartY = 0;
        var movedDuringDrag = false;
        var suppressCloseClick = false;

        function isOpen() {
            return !lightbox.hidden;
        }

        function clampPan() {
            if (currentZoom <= MIN_ZOOM) {
                panX = 0;
                panY = 0;
                return;
            }

            var baseWidth = image.offsetWidth || 0;
            var baseHeight = image.offsetHeight || 0;
            var maxPanX = Math.max(0, (baseWidth * currentZoom) / 2);
            var maxPanY = Math.max(0, (baseHeight * currentZoom) / 2);

            panX = clamp(panX, -maxPanX, maxPanX);
            panY = clamp(panY, -maxPanY, maxPanY);
        }

        function renderTransform() {
            clampPan();

            image.style.transform =
                'translate3d(' + panX.toFixed(1) + 'px, ' + panY.toFixed(1) + 'px, 0) scale(' + currentZoom + ')';

            image.classList.toggle('is-zoomed', currentZoom > MIN_ZOOM);

            if (zoomValueEl) {
                zoomValueEl.textContent = Math.round(currentZoom * 100) + '%';
            }
            if (zoomOutBtn) {
                zoomOutBtn.disabled = currentZoom <= MIN_ZOOM;
            }
            if (zoomInBtn) {
                zoomInBtn.disabled = currentZoom >= MAX_ZOOM;
            }
        }

        function setZoom(nextZoom) {
            var stepped = Math.round(nextZoom / ZOOM_STEP) * ZOOM_STEP;
            currentZoom = clamp(stepped, MIN_ZOOM, MAX_ZOOM);
            renderTransform();
        }

        function zoomIn() {
            setZoom(currentZoom + ZOOM_STEP);
        }

        function zoomOut() {
            setZoom(currentZoom - ZOOM_STEP);
        }

        function resetZoom() {
            currentZoom = MIN_ZOOM;
            panX = 0;
            panY = 0;
            renderTransform();
        }

        function endDrag() {
            if (!isPointerDown) {
                return;
            }

            isPointerDown = false;
            activePointerId = null;
            image.classList.remove('is-dragging');

            if (movedDuringDrag) {
                suppressCloseClick = true;
                window.setTimeout(function () {
                    suppressCloseClick = false;
                }, 0);
            }
            movedDuringDrag = false;
        }

        function openLightbox(triggerEl) {
            if (!isValidStimulusImage(triggerEl)) {
                return;
            }

            var src = triggerEl.currentSrc || triggerEl.getAttribute('src');
            if (!src) {
                return;
            }

            lastTrigger = triggerEl;
            currentZoom = MIN_ZOOM;
            panX = 0;
            panY = 0;
            suppressCloseClick = false;
            endDrag();

            image.setAttribute('src', src);
            image.setAttribute('alt', triggerEl.getAttribute('alt') || 'Увеличенное изображение');

            lightbox.hidden = false;
            document.body.classList.add('onmk-lightbox-open');
            renderTransform();

            if (closeBtn) {
                try {
                    closeBtn.focus({ preventScroll: true });
                } catch (err) {
                    closeBtn.focus();
                }
            }
        }

        function closeLightbox() {
            if (!isOpen()) {
                return;
            }

            endDrag();
            lightbox.hidden = true;
            document.body.classList.remove('onmk-lightbox-open');

            currentZoom = MIN_ZOOM;
            panX = 0;
            panY = 0;
            image.style.transform = '';
            image.classList.remove('is-zoomed', 'is-dragging');
            image.removeAttribute('src');

            if (lastTrigger && document.contains(lastTrigger)) {
                try {
                    lastTrigger.focus({ preventScroll: true });
                } catch (err) {
                    lastTrigger.focus();
                }
            }
            lastTrigger = null;
        }

        function getFocusableButtons() {
            var nodes = lightbox.querySelectorAll('button:not([disabled])');
            var list = [];
            for (var i = 0; i < nodes.length; i++) {
                if (!nodes[i].hidden && nodes[i].offsetParent !== null) {
                    list.push(nodes[i]);
                }
            }
            return list;
        }

        // Delegate clicks on stimulus images (safe inside labels / near radio/checkbox)
        document.addEventListener('click', function (event) {
            var target = event.target && event.target.closest
                ? event.target.closest(TRIGGER_SELECTOR)
                : null;

            if (!target || target === image) {
                return;
            }

            if (!isValidStimulusImage(target)) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            openLightbox(target);
        });

        // Keyboard open via Enter / Space on focused .zoomable-image
        document.addEventListener('keydown', function (event) {
            if (isOpen()) {
                return;
            }

            if (event.key !== 'Enter' && event.key !== ' ' && event.key !== 'Spacebar') {
                return;
            }

            var target = event.target && event.target.closest
                ? event.target.closest(TRIGGER_SELECTOR)
                : null;

            if (!target || target === image || !isValidStimulusImage(target)) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            openLightbox(target);
        });

        // Keyboard shortcuts & focus containment while Lightbox is open
        document.addEventListener('keydown', function (event) {
            if (!isOpen()) {
                return;
            }

            if (event.key === 'Escape' || event.key === 'Esc') {
                event.preventDefault();
                event.stopImmediatePropagation();
                closeLightbox();
                return;
            }

            if (event.key === '+' || event.key === '=' || event.code === 'NumpadAdd') {
                event.preventDefault();
                zoomIn();
                return;
            }

            if (event.key === '-' || event.key === '_' || event.code === 'NumpadSubtract') {
                event.preventDefault();
                zoomOut();
                return;
            }

            if (event.key === '0' || event.code === 'Numpad0') {
                event.preventDefault();
                resetZoom();
                return;
            }

            if (event.key === 'Tab') {
                var focusables = getFocusableButtons();
                if (focusables.length === 0) {
                    event.preventDefault();
                    return;
                }

                var first = focusables[0];
                var last = focusables[focusables.length - 1];
                var activeIndex = focusables.indexOf(document.activeElement);

                if (event.shiftKey) {
                    if (activeIndex <= 0) {
                        event.preventDefault();
                        last.focus();
                    }
                } else {
                    if (activeIndex === -1 || activeIndex >= focusables.length - 1) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            }
        }, true);

        // Close on close button or backdrop click outside image and controls
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                closeLightbox();
            });
        }

        lightbox.addEventListener('click', function (event) {
            if (!isOpen() || suppressCloseClick) {
                return;
            }

            if (event.target && event.target.hasAttribute('data-lightbox-close')) {
                closeLightbox();
            }
        });

        if (zoomInBtn) {
            zoomInBtn.addEventListener('click', function () {
                zoomIn();
            });
        }

        if (zoomOutBtn) {
            zoomOutBtn.addEventListener('click', function () {
                zoomOut();
            });
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                resetZoom();
            });
        }

        // Mouse wheel zoom on stage
        if (stage) {
            stage.addEventListener('wheel', function (event) {
                if (!isOpen()) {
                    return;
                }

                event.preventDefault();
                if (event.deltaY < 0) {
                    zoomIn();
                } else if (event.deltaY > 0) {
                    zoomOut();
                }
            }, { passive: false });
        }

        // Drag / Pan via Pointer Events when zoomed (> 100%)
        image.addEventListener('pointerdown', function (event) {
            if (!isOpen() || currentZoom <= MIN_ZOOM) {
                return;
            }

            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            event.preventDefault();
            isPointerDown = true;
            activePointerId = event.pointerId;
            dragStartX = event.clientX;
            dragStartY = event.clientY;
            panStartX = panX;
            panStartY = panY;
            movedDuringDrag = false;
            image.classList.add('is-dragging');

            if (image.setPointerCapture) {
                try {
                    image.setPointerCapture(event.pointerId);
                } catch (err) {
                    // Ignore capture failures
                }
            }
        });

        window.addEventListener('pointermove', function (event) {
            if (!isPointerDown || event.pointerId !== activePointerId) {
                return;
            }

            var dx = event.clientX - dragStartX;
            var dy = event.clientY - dragStartY;
            if (Math.abs(dx) > 4 || Math.abs(dy) > 4) {
                movedDuringDrag = true;
            }

            panX = panStartX + dx;
            panY = panStartY + dy;
            renderTransform();
        });

        window.addEventListener('pointerup', function (event) {
            if (isPointerDown && event.pointerId === activePointerId) {
                endDrag();
            }
        });

        window.addEventListener('pointercancel', function (event) {
            if (isPointerDown && event.pointerId === activePointerId) {
                endDrag();
            }
        });

        window.addEventListener('resize', function () {
            if (isOpen()) {
                renderTransform();
            }
        });

        window.OnmkLightbox = {
            open: openLightbox,
            close: closeLightbox,
            zoomIn: zoomIn,
            zoomOut: zoomOut,
            reset: resetZoom
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
