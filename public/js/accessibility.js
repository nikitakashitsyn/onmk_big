(function (window, document) {
    'use strict';

    var FONT_STORAGE_KEY = 'onmk_a11y_font_scale';
    var CONTRAST_STORAGE_KEY = 'onmk_a11y_high_contrast';
    var VALID_SCALES = ['100', '125', '150'];
    var DEFAULT_SCALE = '100';

    function safeGetItem(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (err) {
            return null;
        }
    }

    function safeSetItem(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (err) {
            // Ignore storage errors (e.g. private mode or disabled storage)
        }
    }

    function normalizeScale(scale) {
        var value = String(scale || '');
        return VALID_SCALES.indexOf(value) !== -1 ? value : DEFAULT_SCALE;
    }

    function normalizeContrast(val) {
        return val === '1' || val === true;
    }

    function readStateFromEnvironment() {
        var root = document.documentElement;
        var storedScale = safeGetItem(FONT_STORAGE_KEY);
        var storedContrast = safeGetItem(CONTRAST_STORAGE_KEY);

        var scale = DEFAULT_SCALE;
        if (storedScale !== null) {
            scale = normalizeScale(storedScale);
        } else if (root.classList.contains('a11y-font-150')) {
            scale = '150';
        } else if (root.classList.contains('a11y-font-125')) {
            scale = '125';
        }

        var highContrast = false;
        if (storedContrast !== null) {
            highContrast = normalizeContrast(storedContrast);
        } else {
            highContrast = root.classList.contains('a11y-high-contrast');
        }

        return {
            scale: scale,
            highContrast: highContrast
        };
    }

    function applyClasses(scale, highContrast) {
        var root = document.documentElement;
        var normalizedScale = normalizeScale(scale);
        var isContrast = Boolean(highContrast);

        root.classList.remove('a11y-font-100', 'a11y-font-125', 'a11y-font-150');
        root.classList.add('a11y-font-' + normalizedScale);
        root.classList.toggle('a11y-high-contrast', isContrast);
    }

    function syncControls(toolbar, scale, highContrast) {
        if (!toolbar) {
            return;
        }

        var normalizedScale = normalizeScale(scale);
        var isContrast = Boolean(highContrast);

        var fontButtons = toolbar.querySelectorAll('[data-a11y-font]');
        for (var i = 0; i < fontButtons.length; i++) {
            var btn = fontButtons[i];
            var active = btn.getAttribute('data-a11y-font') === normalizedScale;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.classList.toggle('is-active', active);
        }

        var contrastBtn = toolbar.querySelector('[data-a11y-contrast-toggle]');
        if (contrastBtn) {
            contrastBtn.setAttribute('aria-pressed', isContrast ? 'true' : 'false');
            contrastBtn.classList.toggle('is-active', isContrast);

            var stateLabel = contrastBtn.querySelector('[data-a11y-contrast-state]');
            if (stateLabel) {
                stateLabel.textContent = isContrast ? 'Вкл' : 'Выкл';
            }
        }
    }

    function init() {
        var toolbar = document.querySelector('[data-a11y-toolbar]');
        if (!toolbar || toolbar.getAttribute('data-a11y-initialized') === '1') {
            return;
        }
        toolbar.setAttribute('data-a11y-initialized', '1');

        var toggleBtn = toolbar.querySelector('#a11y-toggle-btn');
        var closeBtn = toolbar.querySelector('#a11y-close-btn');
        var panel = toolbar.querySelector('#a11y-panel');
        var fontButtons = toolbar.querySelectorAll('[data-a11y-font]');
        var contrastBtn = toolbar.querySelector('[data-a11y-contrast-toggle]');
        var resetBtn = toolbar.querySelector('[data-a11y-reset]');

        var state = readStateFromEnvironment();
        applyClasses(state.scale, state.highContrast);
        syncControls(toolbar, state.scale, state.highContrast);

        function isPanelOpen() {
            return Boolean(panel && !panel.hidden);
        }

        function setPanelOpen(open, restoreFocus) {
            if (!panel || !toggleBtn) {
                return;
            }
            var shouldOpen = Boolean(open);
            panel.hidden = !shouldOpen;
            toggleBtn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
            toolbar.classList.toggle('is-open', shouldOpen);

            if (!shouldOpen && restoreFocus) {
                toggleBtn.focus();
            }
        }

        function setFontScale(nextScale) {
            state.scale = normalizeScale(nextScale);
            safeSetItem(FONT_STORAGE_KEY, state.scale);
            applyClasses(state.scale, state.highContrast);
            syncControls(toolbar, state.scale, state.highContrast);
        }

        function setHighContrast(enabled) {
            state.highContrast = Boolean(enabled);
            safeSetItem(CONTRAST_STORAGE_KEY, state.highContrast ? '1' : '0');
            applyClasses(state.scale, state.highContrast);
            syncControls(toolbar, state.scale, state.highContrast);
        }

        function resetSettings() {
            state.scale = DEFAULT_SCALE;
            state.highContrast = false;
            safeSetItem(FONT_STORAGE_KEY, DEFAULT_SCALE);
            safeSetItem(CONTRAST_STORAGE_KEY, '0');
            applyClasses(state.scale, state.highContrast);
            syncControls(toolbar, state.scale, state.highContrast);
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                setPanelOpen(!isPanelOpen(), false);
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                setPanelOpen(false, true);
            });
        }

        for (var i = 0; i < fontButtons.length; i++) {
            fontButtons[i].addEventListener('click', function () {
                setFontScale(this.getAttribute('data-a11y-font'));
            });
        }

        if (contrastBtn) {
            contrastBtn.addEventListener('click', function () {
                setHighContrast(!state.highContrast);
            });
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                resetSettings();
            });
        }

        document.addEventListener('click', function (event) {
            if (!isPanelOpen()) {
                return;
            }
            if (!toolbar.contains(event.target)) {
                setPanelOpen(false, false);
            }
        });

        document.addEventListener('keydown', function (event) {
            if (!isPanelOpen()) {
                return;
            }
            if (event.key === 'Escape' || event.key === 'Esc') {
                setPanelOpen(false, true);
            }
        });

        window.addEventListener('storage', function (event) {
            if (event.key === FONT_STORAGE_KEY || event.key === CONTRAST_STORAGE_KEY) {
                state = readStateFromEnvironment();
                applyClasses(state.scale, state.highContrast);
                syncControls(toolbar, state.scale, state.highContrast);
            }
        });

        window.OnmkAccessibility = {
            setFontScale: setFontScale,
            setHighContrast: setHighContrast,
            reset: resetSettings,
            getState: function () {
                return {
                    scale: state.scale,
                    highContrast: state.highContrast
                };
            }
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
