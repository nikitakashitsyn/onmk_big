<div id="a11y-toolbar" class="a11y-toolbar" data-a11y-toolbar>
    <button
        type="button"
        id="a11y-toggle-btn"
        class="a11y-toggle-btn"
        aria-expanded="false"
        aria-controls="a11y-panel"
        aria-label="Открыть панель специальных возможностей"
    >
        <svg class="a11y-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <circle cx="12" cy="4.5" r="2"></circle>
            <path d="M5 9h14"></path>
            <path d="M12 9v6"></path>
            <path d="M9.5 21L12 15l2.5 6"></path>
        </svg>
        <span class="a11y-toggle-label">Доступность</span>
    </button>

    <div
        id="a11y-panel"
        class="a11y-panel"
        role="region"
        aria-labelledby="a11y-panel-title"
        hidden
    >
        <div class="a11y-panel-header">
            <span id="a11y-panel-title" class="a11y-panel-title">Специальные возможности</span>
            <button
                type="button"
                id="a11y-close-btn"
                class="a11y-close-btn"
                aria-label="Закрыть панель доступности"
                title="Закрыть (Esc)"
            >&times;</button>
        </div>

        <div class="a11y-section">
            <div id="a11y-font-label" class="a11y-section-label">Размер шрифта</div>
            <div class="a11y-font-group" role="group" aria-labelledby="a11y-font-label">
                <button
                    type="button"
                    class="a11y-btn a11y-font-btn is-active"
                    data-a11y-font="100"
                    aria-pressed="true"
                    aria-label="Размер шрифта 100%"
                >100%</button>
                <button
                    type="button"
                    class="a11y-btn a11y-font-btn"
                    data-a11y-font="125"
                    aria-pressed="false"
                    aria-label="Размер шрифта 125%"
                >125%</button>
                <button
                    type="button"
                    class="a11y-btn a11y-font-btn"
                    data-a11y-font="150"
                    aria-pressed="false"
                    aria-label="Размер шрифта 150%"
                >150%</button>
            </div>
        </div>

        <div class="a11y-section">
            <button
                type="button"
                id="a11y-contrast-btn"
                class="a11y-btn a11y-contrast-btn"
                data-a11y-contrast-toggle="true"
                aria-pressed="false"
            >
                <span class="a11y-contrast-label">Высокий контраст</span>
                <span class="a11y-contrast-state" data-a11y-contrast-state>Выкл</span>
            </button>
        </div>

        <div class="a11y-section a11y-section-footer">
            <button
                type="button"
                id="a11y-reset-btn"
                class="a11y-btn a11y-reset-btn"
                data-a11y-reset="true"
            >Сбросить настройки</button>
        </div>
    </div>
</div>
