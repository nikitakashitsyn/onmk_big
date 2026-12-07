(function (window, document) {
    'use strict';

    var WIDGET_SELECTOR = '[data-schulte-widget]';
    var CELL_SELECTOR = '.schulte-cell';
    var EXPECTED_MATRIX_CELLS = 36;

    function nowMs() {
        if (window.performance && typeof window.performance.now === 'function') {
            return window.performance.now();
        }
        return Date.now();
    }

    function roundMs(value) {
        if (typeof value !== 'number' || !isFinite(value) || value < 0) {
            return 0;
        }
        return Math.round(value * 100) / 100;
    }

    function formatTimer(ms, highPrecision) {
        var safeMs = typeof ms === 'number' && isFinite(ms) && ms > 0 ? ms : 0;
        var totalSeconds = Math.floor(safeMs / 1000);
        var minutes = Math.floor(totalSeconds / 60);
        var seconds = totalSeconds % 60;
        var mm = (minutes < 10 ? '0' : '') + minutes;
        var ss = (seconds < 10 ? '0' : '') + seconds;

        if (highPrecision) {
            var centis = Math.floor((safeMs % 1000) / 10);
            var cc = (centis < 10 ? '0' : '') + centis;
            return mm + ':' + ss + '.' + cc;
        }

        var tenths = Math.floor((safeMs % 1000) / 100);
        return mm + ':' + ss + '.' + tenths;
    }

    function isElementHidden(el) {
        if (!el) {
            return true;
        }
        var hiddenWrapper = el.closest ? el.closest('.hidden-content.d-none, .d-none') : null;
        if (hiddenWrapper) {
            return true;
        }
        return el.offsetParent === null && window.getComputedStyle(el).position !== 'fixed';
    }

    function initSchulteWidget(widget) {
        if (!widget || widget.getAttribute('data-schulte-initialized') === '1') {
            return;
        }
        widget.setAttribute('data-schulte-initialized', '1');

        var cellNodes = Array.prototype.slice.call(widget.querySelectorAll(CELL_SELECTOR));
        if (!cellNodes.length) {
            return;
        }

        var numericValues = [];
        var seenValues = {};
        for (var i = 0; i < cellNodes.length; i++) {
            var rawVal = cellNodes[i].getAttribute('data-value');
            var parsed = parseInt(rawVal !== null ? rawVal : cellNodes[i].textContent, 10);
            if (!isNaN(parsed) && !seenValues[parsed]) {
                seenValues[parsed] = true;
                numericValues.push(parsed);
            }
        }

        numericValues.sort(function (a, b) {
            return a - b;
        });

        var totalCells = numericValues.length || EXPECTED_MATRIX_CELLS;
        if (!numericValues.length) {
            for (var n = 1; n <= totalCells; n++) {
                numericValues.push(n);
            }
        }

        var form = widget.closest ? widget.closest('form') : document.querySelector('form.test-exam-form');
        var answerInput = document.getElementById('schulte-answer-input')
            || (widget.querySelector('[data-schulte-answer]'));
        var nextEl = widget.querySelector('[data-schulte-next]');
        var progressEl = widget.querySelector('[data-schulte-progress]');
        var timerEl = widget.querySelector('[data-schulte-timer]');
        var errorsEl = widget.querySelector('[data-schulte-errors]') || widget.querySelector('.schulte-errors');
        var statusEl = widget.querySelector('[data-schulte-status]');
        var submitWrap = document.getElementById('test-submit-wrap')
            || document.querySelector('.test-submit-wrap');
        var submitBtn = document.getElementById('test-submit-btn');

        var stepIndex = 0;
        var errorsCount = 0;
        var startedPerfMs = null;
        var lastCorrectPerfMs = null;
        var timerTickerId = null;
        var intervalsMs = [];
        var clicksLog = [];
        var isCompleted = false;
        var isSubmitting = false;
        var finalPayload = null;

        function updateHud() {
            if (nextEl) {
                nextEl.textContent = stepIndex < totalCells
                    ? String(numericValues[stepIndex])
                    : '✓';
            }
            if (progressEl) {
                progressEl.textContent = stepIndex + ' / ' + totalCells;
            }
            if (errorsEl) {
                errorsEl.textContent = String(errorsCount);
            }
        }

        function stopTimerTicker() {
            if (timerTickerId !== null) {
                window.clearInterval(timerTickerId);
                timerTickerId = null;
            }
        }

        function startTimer() {
            if (startedPerfMs !== null || isCompleted) {
                return;
            }
            startedPerfMs = nowMs();
            lastCorrectPerfMs = startedPerfMs;

            if (timerEl) {
                timerEl.textContent = formatTimer(0, false);
                stopTimerTicker();
                timerTickerId = window.setInterval(function () {
                    if (isCompleted || startedPerfMs === null) {
                        stopTimerTicker();
                        return;
                    }
                    timerEl.textContent = formatTimer(nowMs() - startedPerfMs, false);
                }, 100);
            }
        }

        function setStatus(message, type, allowRetry) {
            if (!statusEl) {
                return;
            }
            statusEl.classList.remove('d-none', 'alert-info', 'alert-success', 'alert-danger', 'alert-warning');
            statusEl.classList.add('alert', type || 'alert-info');
            statusEl.innerHTML = '';

            var textSpan = document.createElement('span');
            textSpan.textContent = message;
            statusEl.appendChild(textSpan);

            if (allowRetry && finalPayload) {
                var retryBtn = document.createElement('button');
                retryBtn.type = 'button';
                retryBtn.className = 'btn btn-sm btn-primary ml-3';
                retryBtn.setAttribute('data-schulte-retry', '1');
                retryBtn.textContent = 'Повторить отправку';
                retryBtn.addEventListener('click', function () {
                    submitResultAjax(finalPayload);
                });
                statusEl.appendChild(retryBtn);
            }
        }

        function getCsrfToken() {
            if (form) {
                var tokenInput = form.querySelector('input[name="_token"]');
                if (tokenInput && tokenInput.value) {
                    return tokenInput.value;
                }
            }
            var meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? (meta.getAttribute('content') || '') : '';
        }

        function getHiddenFieldValue(name) {
            if (!form) {
                return null;
            }
            var field = form.querySelector('input[name="' + name + '"]');
            return field ? field.value : null;
        }

        function submitResultAjax(payload) {
            if (isSubmitting) {
                return;
            }

            var isPreview = Boolean(form && form.getAttribute('data-preview-mode') === 'true');
            if (isPreview) {
                setStatus(
                    'Матрица 6×6 пройдена за ' + payload.total_time_sec.toFixed(2) + ' с (ошибок: ' + payload.errors + ').',
                    'alert-info',
                    false
                );
                return;
            }

            var actionUrl = (form && form.getAttribute('action')) || window.location.href;
            if (!actionUrl || actionUrl === '#') {
                actionUrl = window.location.href;
            }

            var csrfToken = getCsrfToken();
            var requestBody = {
                _token: csrfToken,
                question_id: getHiddenFieldValue('question_id'),
                exam_data_id: getHiddenFieldValue('exam_data_id'),
                answer: payload,
                schulte_result: payload
            };

            isSubmitting = true;
            widget.setAttribute('data-schulte-submitting', '1');
            if (submitBtn) {
                submitBtn.disabled = true;
            }
            setStatus('Матрица 6×6 пройдена! Автоматическое сохранение результатов...', 'alert-info', false);

            var headers = {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            };
            if (csrfToken) {
                headers['X-CSRF-TOKEN'] = csrfToken;
            }

            window.fetch(actionUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: headers,
                body: JSON.stringify(requestBody)
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                var contentType = response.headers && response.headers.get
                    ? (response.headers.get('content-type') || '')
                    : '';
                if (contentType.indexOf('application/json') !== -1) {
                    return response.json();
                }
                if (response.redirected && response.url) {
                    return { ok: true, redirect_url: response.url };
                }
                return { ok: true, redirect_url: window.location.href };
            }).then(function (data) {
                isSubmitting = false;
                widget.removeAttribute('data-schulte-submitting');
                widget.setAttribute('data-schulte-submitted', '1');

                if (data && data.preview_mode) {
                    return;
                }

                if (data && data.redirect_url) {
                    setStatus('Результаты сохранены! Переход к следующему шагу...', 'alert-success', false);
                    window.location.assign(data.redirect_url);
                    return;
                }

                setStatus(
                    'Таблица Шульте 6×6 успешно пройдена за ' + payload.total_time_sec.toFixed(2)
                    + ' с (ошибок: ' + payload.errors + ', средний интервал: ' + payload.avg_interval_ms.toFixed(0) + ' мс).',
                    'alert-success',
                    false
                );
            }).catch(function () {
                isSubmitting = false;
                widget.removeAttribute('data-schulte-submitting');
                if (submitWrap) {
                    submitWrap.classList.remove('d-none');
                }
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
                setStatus(
                    'Не удалось автоматически отправить результаты. Проверьте соединение и повторите отправку.',
                    'alert-danger',
                    true
                );
            });
        }

        function completeMatrix(totalTimeMs) {
            isCompleted = true;
            stopTimerTicker();
            widget.classList.add('is-completed');
            widget.setAttribute('data-schulte-completed', '1');

            if (timerEl) {
                timerEl.textContent = formatTimer(totalTimeMs, true);
            }
            updateHud();

            var avgIntervalMs = totalCells > 0 ? roundMs(totalTimeMs / totalCells) : 0;
            var minIntervalMs = intervalsMs.length ? Math.min.apply(null, intervalsMs) : 0;
            var maxIntervalMs = intervalsMs.length ? Math.max.apply(null, intervalsMs) : 0;

            finalPayload = {
                type: 'tables_schulte',
                matrix_size: '6x6',
                total_cells: totalCells,
                completed: true,
                total_time_ms: totalTimeMs,
                total_time_sec: roundMs(totalTimeMs / 1000),
                avg_interval_ms: avgIntervalMs,
                min_interval_ms: minIntervalMs,
                max_interval_ms: maxIntervalMs,
                errors: errorsCount,
                intervals_ms: intervalsMs.slice(),
                clicks: clicksLog.slice()
            };

            widget.__schulteResult = finalPayload;
            window.SchulteTableLastResult = finalPayload;

            if (answerInput) {
                answerInput.disabled = false;
                answerInput.value = JSON.stringify(finalPayload);
            }

            document.dispatchEvent(new CustomEvent('test:schulte-completed', {
                detail: finalPayload
            }));

            submitResultAjax(finalPayload);
        }

        function flashCellError(cell) {
            cell.classList.add('is-error');
            window.setTimeout(function () {
                cell.classList.remove('is-error');
            }, 320);
        }

        widget.addEventListener('click', function (event) {
            var cell = event.target && event.target.closest
                ? event.target.closest(CELL_SELECTOR)
                : null;

            if (!cell || !widget.contains(cell)) {
                return;
            }

            event.preventDefault();

            if (isCompleted || isSubmitting) {
                return;
            }

            var clickPerfMs = nowMs();
            if (startedPerfMs === null) {
                startedPerfMs = clickPerfMs;
                lastCorrectPerfMs = clickPerfMs;
                startTimer();
            }

            var rawValue = cell.getAttribute('data-value');
            var clickedValue = parseInt(rawValue !== null ? rawValue : cell.textContent, 10);
            var expectedValue = numericValues[stepIndex];

            if (isNaN(clickedValue) || clickedValue !== expectedValue) {
                errorsCount += 1;
                updateHud();
                flashCellError(cell);
                return;
            }

            var intervalMs = roundMs(clickPerfMs - lastCorrectPerfMs);
            var elapsedMs = roundMs(clickPerfMs - startedPerfMs);
            lastCorrectPerfMs = clickPerfMs;

            intervalsMs.push(intervalMs);
            clicksLog.push({
                step: stepIndex + 1,
                value: clickedValue,
                interval_ms: intervalMs,
                elapsed_ms: elapsedMs
            });

            cell.classList.remove('is-error');
            cell.classList.add('is-found');
            cell.setAttribute('data-found', '1');
            cell.setAttribute('aria-disabled', 'true');

            var innerDiv = cell.querySelector('div');
            if (innerDiv) {
                innerDiv.style.backgroundColor = '#C9F2B8';
            }

            stepIndex += 1;

            if (stepIndex >= totalCells) {
                completeMatrix(elapsedMs);
            } else {
                updateHud();
            }
        });

        updateHud();

        if (!isElementHidden(widget)) {
            startTimer();
        } else {
            var hiddenParent = widget.closest ? widget.closest('.hidden-content') : null;
            if (hiddenParent && typeof window.MutationObserver === 'function') {
                var observer = new window.MutationObserver(function () {
                    if (!isElementHidden(widget)) {
                        observer.disconnect();
                        startTimer();
                    }
                });
                observer.observe(hiddenParent, {
                    attributes: true,
                    attributeFilter: ['class', 'style', 'hidden']
                });
            }
            var startBtn = document.querySelector('.start-button');
            if (startBtn) {
                startBtn.addEventListener('click', function () {
                    window.setTimeout(function () {
                        if (!isElementHidden(widget)) {
                            startTimer();
                        }
                    }, 0);
                });
            }
        }
    }

    function initAll() {
        var widgets = document.querySelectorAll(WIDGET_SELECTOR);
        for (var i = 0; i < widgets.length; i++) {
            initSchulteWidget(widgets[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})(window, document);
