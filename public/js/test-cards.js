(function (window, document) {
    'use strict';

    var CARD_SELECTOR = '.test-answer-card';
    var IMAGE_CARD_SELECTOR = '.test-answer-card--image';
    var INPUT_SELECTOR = '.test-answer-input';

    function syncCardState(input) {
        if (!input) {
            return;
        }

        var card = input.closest(CARD_SELECTOR);
        if (!card) {
            return;
        }

        var isChecked = Boolean(input.checked);
        card.classList.toggle('is-selected', isChecked);

        var actionEl = card.querySelector('.test-answer-action[data-default-label][data-selected-label]');
        if (actionEl) {
            var textEl = actionEl.querySelector('.test-answer-action-text');
            if (textEl) {
                textEl.textContent = isChecked
                    ? actionEl.getAttribute('data-selected-label')
                    : actionEl.getAttribute('data-default-label');
            }
        }
    }

    function syncGroup(input) {
        if (!input) {
            return;
        }

        if (input.type === 'radio' && input.name) {
            var scope = input.form || document;
            var groupInputs = scope.querySelectorAll(INPUT_SELECTOR + '[type="radio"]');
            for (var i = 0; i < groupInputs.length; i++) {
                if (groupInputs[i].name === input.name) {
                    syncCardState(groupInputs[i]);
                }
            }
            return;
        }

        syncCardState(input);
    }

    function syncAll() {
        var inputs = document.querySelectorAll(INPUT_SELECTOR);
        for (var i = 0; i < inputs.length; i++) {
            syncCardState(inputs[i]);
        }
    }

    function init() {
        if (document.documentElement.getAttribute('data-test-cards-initialized') === '1') {
            syncAll();
            return;
        }
        document.documentElement.setAttribute('data-test-cards-initialized', '1');

        syncAll();

        document.addEventListener('change', function (event) {
            var target = event.target;
            if (target && target.matches && target.matches(INPUT_SELECTOR)) {
                syncGroup(target);
            }
        });

        document.addEventListener('focusin', function (event) {
            var target = event.target;
            if (!target || !target.matches || !target.matches(INPUT_SELECTOR)) {
                return;
            }

            var card = target.closest(CARD_SELECTOR);
            if (!card) {
                return;
            }

            var isFocusVisible = false;
            try {
                isFocusVisible = target.matches(':focus-visible');
            } catch (err) {
                isFocusVisible = false;
            }
            card.classList.toggle('is-focus-visible', isFocusVisible);
        });

        document.addEventListener('focusout', function (event) {
            var target = event.target;
            if (!target || !target.matches || !target.matches(INPUT_SELECTOR)) {
                return;
            }

            var card = target.closest(CARD_SELECTOR);
            if (card) {
                card.classList.remove('is-focus-visible');
            }
        });

        // Allow clicking free space around image cards without affecting zoomable images or double-toggling labels
        document.addEventListener('click', function (event) {
            var imageCard = event.target && event.target.closest
                ? event.target.closest(IMAGE_CARD_SELECTOR)
                : null;

            if (!imageCard) {
                return;
            }

            if (event.target.closest('img.zoomable-image')) {
                return;
            }

            if (event.target.closest('label.test-answer-action') || event.target.matches(INPUT_SELECTOR)) {
                return;
            }

            var input = imageCard.querySelector(INPUT_SELECTOR);
            if (!input || input.disabled) {
                return;
            }

            if (input.type === 'radio') {
                if (!input.checked) {
                    input.click();
                }
            } else {
                input.click();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
