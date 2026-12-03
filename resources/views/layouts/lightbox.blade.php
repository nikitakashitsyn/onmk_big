<div
    id="onmk-lightbox"
    class="onmk-lightbox"
    role="dialog"
    aria-modal="true"
    aria-label="Просмотр увеличенного изображения"
    hidden
>
    <div class="onmk-lightbox-backdrop" data-lightbox-close></div>

    <button
        type="button"
        id="onmk-lightbox-close"
        class="onmk-lightbox-close"
        aria-label="Закрыть изображение"
        title="Закрыть (Esc)"
    >
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
    </button>

    <div id="onmk-lightbox-stage" class="onmk-lightbox-stage" data-lightbox-close>
        <img
            id="onmk-lightbox-image"
            class="onmk-lightbox-image"
            alt="Увеличенное изображение"
            draggable="false"
        >
    </div>

    <div
        id="onmk-lightbox-controls"
        class="onmk-lightbox-controls"
        role="toolbar"
        aria-label="Управление масштабом изображения"
    >
        <button
            type="button"
            id="onmk-lightbox-zoom-out"
            class="onmk-lightbox-btn onmk-lightbox-btn-step"
            aria-label="Уменьшить масштаб"
            title="Уменьшить (-)"
        >&minus;</button>

        <button
            type="button"
            id="onmk-lightbox-reset"
            class="onmk-lightbox-btn onmk-lightbox-btn-reset"
            aria-label="Сбросить масштаб до 100%"
            title="Сбросить масштаб (0)"
        >
            <span class="onmk-lightbox-reset-label">Сброс</span>
            <span id="onmk-lightbox-zoom-value" class="onmk-lightbox-zoom-value">100%</span>
        </button>

        <button
            type="button"
            id="onmk-lightbox-zoom-in"
            class="onmk-lightbox-btn onmk-lightbox-btn-step"
            aria-label="Увеличить масштаб"
            title="Увеличить (+)"
        >+</button>
    </div>
</div>
