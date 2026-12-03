<style>
    #acc-panel {
        position: fixed;
        bottom: 20px;
        right: 20px;
        z-index: 9999;
        font-family: Arial, sans-serif;
        font-size: 14px;
        display: flex;
        flex-direction: column-reverse;
        align-items: flex-end;
    }
    #acc-toggle-btn {
        background: #004085;
        color: #fff;
        border: none;
        padding: 10px 15px;
        border-radius: 5px;
        cursor: pointer;
        font-size: 16px;
        line-height: 1.3;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.3);
    }
    #acc-content {
        display: none;
        min-width: 210px;
        background: #fff;
        padding: 15px;
        border: 1px solid #ccc;
        border-radius: 5px;
        margin-bottom: 10px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
    }
    #acc-content.is-open {
        display: block;
    }
    .acc-section-title {
        margin-bottom: 8px;
        font-weight: bold;
        color: #333;
        font-size: 14px;
    }
    .acc-section-title--spaced {
        margin-top: 14px;
    }
    .acc-btn {
        display: block;
        width: 100%;
        margin-bottom: 5px;
        padding: 8px 10px;
        cursor: pointer;
        border: 1px solid #ccc;
        border-radius: 3px;
        background: #f8f9fa;
        color: #333;
        text-align: left;
        font-size: 14px;
        line-height: 1.3;
    }
    .acc-btn:last-child {
        margin-bottom: 0;
    }
    .acc-btn:hover {
        background: #e2e6ea;
    }
    .acc-active {
        border: 2px solid #004085 !important;
        font-weight: bold;
        background: #e7f1ff !important;
    }

    html.acc-high-contrast,
    html.acc-high-contrast body,
    body.high-contrast {
        background-color: #000 !important;
        color: #fff !important;
    }
    html.acc-high-contrast body *,
    body.high-contrast * {
        border-color: #fff !important;
        background-color: #000 !important;
        color: #fff !important;
        box-shadow: none !important;
    }
    html.acc-high-contrast .card,
    html.acc-high-contrast .form-control,
    html.acc-high-contrast table,
    html.acc-high-contrast th,
    html.acc-high-contrast td,
    body.high-contrast .card,
    body.high-contrast .form-control,
    body.high-contrast table,
    body.high-contrast th,
    body.high-contrast td {
        border: 1px solid #fff !important;
    }
    html.acc-high-contrast body a:not(.btn),
    body.high-contrast a:not(.btn) {
        color: #ff0 !important;
        text-decoration: underline !important;
        border: none !important;
    }
    html.acc-high-contrast body button,
    html.acc-high-contrast body .btn,
    body.high-contrast button,
    body.high-contrast .btn {
        color: #ff0 !important;
        border: 1px solid #ff0 !important;
    }
    html.acc-high-contrast body .mejs__time-total,
    html.acc-high-contrast body .mejs__horizontal-volume-total,
    html.acc-high-contrast body .mejs-time-total,
    html.acc-high-contrast body .mejs-horizontal-volume-total,
    body.high-contrast .mejs__time-total,
    body.high-contrast .mejs__horizontal-volume-total,
    body.high-contrast .mejs-time-total,
    body.high-contrast .mejs-horizontal-volume-total {
        background-color: #555 !important;
        border: 1px solid #fff !important;
    }
    html.acc-high-contrast body .mejs__time-buffering,
    html.acc-high-contrast body .mejs__time-hovered,
    body.high-contrast .mejs__time-buffering,
    body.high-contrast .mejs__time-hovered {
        background-color: transparent !important;
    }
    html.acc-high-contrast body .mejs__time-current,
    html.acc-high-contrast body .mejs__horizontal-volume-current,
    html.acc-high-contrast body .mejs__time-handle-content,
    html.acc-high-contrast body .mejs-time-current,
    html.acc-high-contrast body .mejs-horizontal-volume-current,
    body.high-contrast .mejs__time-current,
    body.high-contrast .mejs__horizontal-volume-current,
    body.high-contrast .mejs__time-handle-content,
    body.high-contrast .mejs-time-current,
    body.high-contrast .mejs-horizontal-volume-current {
        background-color: #ff0 !important;
    }
    html.acc-high-contrast body .mejs__time-loaded,
    html.acc-high-contrast body .mejs-time-loaded,
    body.high-contrast .mejs__time-loaded,
    body.high-contrast .mejs-time-loaded {
        background-color: #888 !important;
    }
    html.acc-high-contrast img,
    body.high-contrast img {
        filter: grayscale(100%) contrast(120%);
    }
    html.acc-high-contrast #acc-panel,
    html.acc-high-contrast #acc-panel *,
    body.high-contrast #acc-panel,
    body.high-contrast #acc-panel * {
        box-shadow: none !important;
    }
    html.acc-high-contrast #acc-content,
    body.high-contrast #acc-content {
        background-color: #000 !important;
        border: 2px solid #fff !important;
    }
    html.acc-high-contrast .acc-section-title,
    body.high-contrast .acc-section-title {
        color: #fff !important;
    }
    html.acc-high-contrast #acc-toggle-btn,
    body.high-contrast #acc-toggle-btn {
        background-color: #000 !important;
        color: #ff0 !important;
        border: 2px solid #ff0 !important;
    }
    html.acc-high-contrast .acc-btn,
    body.high-contrast .acc-btn {
        background-color: #000 !important;
        color: #fff !important;
        border: 1px solid #fff !important;
    }
    html.acc-high-contrast .acc-btn.acc-active,
    body.high-contrast .acc-btn.acc-active {
        background-color: #ff0 !important;
        color: #000 !important;
        border: 2px solid #ff0 !important;
    }
    .main-header .nav-link {
        height: auto !important;
    }
    @media (min-width: 768px) {
        .main-header.navbar-expand-md > .container {
            flex-wrap: wrap !important;
        }
        .main-header.navbar-expand-md .navbar-collapse {
            flex: 1 1 320px !important;
            min-width: 0 !important;
            max-width: 100% !important;
        }
        .main-header.navbar-expand-md .navbar-nav {
            flex-wrap: wrap !important;
            max-width: 100%;
        }
        .main-header.navbar-expand-md .navbar-nav .nav-link {
            height: auto !important;
            white-space: nowrap !important;
        }
    }
</style>

<div id="acc-panel">
    <button type="button" id="acc-toggle-btn" aria-expanded="false" aria-controls="acc-content">
        ♿ Доступность
    </button>

    <div id="acc-content" role="region" aria-label="Настройки доступности">
        <div class="acc-section-title">Размер шрифта:</div>
        <button type="button" class="acc-btn font-size-btn" data-size="100%" aria-pressed="true">100%</button>
        <button type="button" class="acc-btn font-size-btn" data-size="125%" aria-pressed="false">125%</button>
        <button type="button" class="acc-btn font-size-btn" data-size="150%" aria-pressed="false">150%</button>

        <div class="acc-section-title acc-section-title--spaced">Режим:</div>
        <button type="button" class="acc-btn" id="contrast-btn" aria-pressed="false">Черно-белый режим</button>
    </div>
</div>

<script>
    (function () {
        var ALLOWED_SIZES = ['100%', '125%', '150%'];
        var DEFAULT_SIZE = '100%';

        function safeGet(key) {
            try {
                return localStorage.getItem(key);
            } catch (e) {
                return null;
            }
        }

        function safeSet(key, value) {
            try {
                localStorage.setItem(key, value);
            } catch (e) {}
        }

        function normalizeSize(value) {
            return ALLOWED_SIZES.indexOf(value) !== -1 ? value : DEFAULT_SIZE;
        }

        function initAccessibilityPanel() {
            var panel = document.getElementById('acc-panel');
            var toggleBtn = document.getElementById('acc-toggle-btn');
            var content = document.getElementById('acc-content');
            var fontBtns = document.querySelectorAll('.font-size-btn');
            var contrastBtn = document.getElementById('contrast-btn');

            if (!panel || !toggleBtn || !content || !contrastBtn) {
                return;
            }

            function setPanelOpen(isOpen) {
                content.classList.toggle('is-open', isOpen);
                toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            }

            function applyFontSize(rawSize, persist) {
                var size = normalizeSize(rawSize);
                document.documentElement.style.fontSize = size;
                if (persist) {
                    safeSet('acc-font-size', size);
                }
                fontBtns.forEach(function (btn) {
                    var isActive = btn.getAttribute('data-size') === size;
                    btn.classList.toggle('acc-active', isActive);
                    btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
                });
            }

            function applyContrast(isHigh, persist) {
                document.documentElement.classList.toggle('acc-high-contrast', isHigh);
                document.body.classList.toggle('high-contrast', isHigh);
                contrastBtn.classList.toggle('acc-active', isHigh);
                contrastBtn.setAttribute('aria-pressed', isHigh ? 'true' : 'false');
                if (persist) {
                    safeSet('acc-contrast', isHigh ? 'true' : 'false');
                }
            }

            toggleBtn.addEventListener('click', function () {
                setPanelOpen(!content.classList.contains('is-open'));
            });

            document.addEventListener('click', function (event) {
                if (content.classList.contains('is-open') && !panel.contains(event.target)) {
                    setPanelOpen(false);
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && content.classList.contains('is-open')) {
                    setPanelOpen(false);
                    toggleBtn.focus();
                }
            });

            fontBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    applyFontSize(this.getAttribute('data-size'), true);
                });
            });

            contrastBtn.addEventListener('click', function () {
                var nextHigh = !document.body.classList.contains('high-contrast');
                applyContrast(nextHigh, true);
            });

            window.addEventListener('storage', function (event) {
                if (event.key === 'acc-font-size') {
                    applyFontSize(event.newValue, false);
                } else if (event.key === 'acc-contrast') {
                    applyContrast(event.newValue === 'true', false);
                }
            });

            applyFontSize(safeGet('acc-font-size'), false);
            applyContrast(safeGet('acc-contrast') === 'true', false);
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initAccessibilityPanel);
        } else {
            initAccessibilityPanel();
        }
    })();
</script>
