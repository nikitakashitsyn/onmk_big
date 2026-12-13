(function (window, document) {
    'use strict';

    var CARD_SELECTOR = '.test-answer-card';
    var IMAGE_CARD_SELECTOR = '.test-answer-card--image';
    var INPUT_SELECTOR = '.test-answer-input';
    var AUDIO_BUTTON_SELECTOR = '.test-audio-btn[data-play-text]';
    var AUDIO_PLAYER_SELECTOR = '[data-test-audio-player]';
    var currentSpeechButton = null;
    var activeUtterance = null;

    function normalizeTtsText(text) {
        var raw = String(text || '').trim();
        if (!raw) {
            return '';
        }

        // Разделяем переводы строк паузами, чтобы слова диктовались отчётливо
        var withPauses = raw.replace(/\r\n|\r|\n/g, function (_match, offset, full) {
            var prev = offset > 0 ? full.charAt(offset - 1) : '';
            if (prev === '.' || prev === '!' || prev === '?' || prev === ',' || prev === ';' || prev === ':') {
                return ' ';
            }
            return '. ';
        });

        return withPauses.replace(/\s+/g, ' ').trim();
    }

    function applyButtonPlayingUi(button, isPlaying) {
        if (!button) {
            return;
        }

        var icon = button.querySelector('i');
        if (icon) {
            if (!icon.classList.contains('fa') && !icon.classList.contains('fas')) {
                icon.classList.add('fa');
            }
            icon.classList.remove('fa-music');
            icon.classList.toggle('fa-play', !isPlaying);
            icon.classList.toggle('fa-pause', isPlaying);
        }

        button.classList.toggle('is-playing', isPlaying);
        button.setAttribute('aria-pressed', isPlaying ? 'true' : 'false');

        if (!button.hasAttribute('data-play-title')) {
            button.setAttribute('data-play-title', button.getAttribute('title') || 'Воспроизвести');
        }
        button.setAttribute('title', isPlaying ? 'Пауза' : (button.getAttribute('data-play-title') || 'Воспроизвести'));

        if (!button.hasAttribute('data-play-label') && button.hasAttribute('aria-label')) {
            button.setAttribute('data-play-label', button.getAttribute('aria-label'));
        }
        if (button.hasAttribute('data-play-label')) {
            button.setAttribute(
                'aria-label',
                isPlaying
                    ? (button.getAttribute('data-pause-label') || 'Остановить воспроизведение')
                    : button.getAttribute('data-play-label')
            );
        }

        syncAudioButtonText(button);
    }

    function pickRussianVoice(synth, lang) {
        if (!synth || typeof synth.getVoices !== 'function') {
            return null;
        }
        var voices = synth.getVoices() || [];
        var normalizedLang = String(lang || 'ru-RU').toLowerCase();
        var fallbackVoice = null;

        for (var i = 0; i < voices.length; i++) {
            var v = voices[i];
            var vLang = String((v && v.lang) || '').toLowerCase();
            if (vLang === normalizedLang) {
                return v;
            }
            if (!fallbackVoice && vLang.indexOf('ru') === 0) {
                fallbackVoice = v;
            }
        }

        return fallbackVoice;
    }

    var speechFallback = {
        isSupported: function () {
            return typeof window.speechSynthesis === 'object'
                && window.speechSynthesis !== null
                && typeof window.speechSynthesis.speak === 'function'
                && typeof window.SpeechSynthesisUtterance === 'function';
        },

        isSpeaking: function (button) {
            if (!this.isSupported()) {
                return false;
            }
            var synth = window.speechSynthesis;
            var active = Boolean(currentSpeechButton) && (synth.speaking || synth.pending);
            return button ? (active && currentSpeechButton === button) : active;
        },

        stop: function (onStopCallback) {
            var prevButton = currentSpeechButton;
            currentSpeechButton = null;
            activeUtterance = null;

            if (this.isSupported()) {
                try {
                    window.speechSynthesis.cancel();
                } catch (err) {
                    // Ignore speechSynthesis cancel errors
                }
            }

            if (prevButton) {
                if (typeof onStopCallback === 'function') {
                    onStopCallback(prevButton);
                } else {
                    applyButtonPlayingUi(prevButton, false);
                }
            }
        },

        speak: function (button, text, options) {
            if (!this.isSupported()) {
                return false;
            }

            var spokenText = normalizeTtsText(text);
            if (!spokenText) {
                return false;
            }

            var opts = options || {};
            var synth = window.speechSynthesis;
            var lang = opts.lang || (button && button.getAttribute('data-tts-lang')) || 'ru-RU';

            pauseOtherDomMedia(null);
            this.stop(opts.onStop);

            var utterance = new window.SpeechSynthesisUtterance(spokenText);
            utterance.lang = lang;
            utterance.rate = 0.92;

            var voice = pickRussianVoice(synth, lang);
            if (voice) {
                utterance.voice = voice;
            }

            currentSpeechButton = button || null;
            activeUtterance = utterance;

            var finalize = function () {
                if (activeUtterance !== utterance) {
                    return;
                }
                var finishedBtn = currentSpeechButton;
                currentSpeechButton = null;
                activeUtterance = null;
                if (finishedBtn) {
                    if (typeof opts.onStop === 'function') {
                        opts.onStop(finishedBtn);
                    } else {
                        applyButtonPlayingUi(finishedBtn, false);
                    }
                }
            };

            utterance.onend = finalize;
            utterance.onerror = finalize;

            if (button) {
                if (typeof opts.onStart === 'function') {
                    opts.onStart(button);
                } else {
                    applyButtonPlayingUi(button, true);
                }
            }

            try {
                synth.speak(utterance);
                return true;
            } catch (err) {
                finalize();
                return false;
            }
        }
    };

    window.TestAudioSpeechFallback = speechFallback;

    function formatAudioTime(seconds) {
        if (typeof seconds !== 'number' || !isFinite(seconds) || seconds < 0) {
            return '00:00';
        }
        var total = Math.floor(seconds);
        var hours = Math.floor(total / 3600);
        var mins = Math.floor((total % 3600) / 60);
        var secs = total % 60;
        var mm = (mins < 10 ? '0' : '') + mins;
        var ss = (secs < 10 ? '0' : '') + secs;
        if (hours > 0) {
            return hours + ':' + mm + ':' + ss;
        }
        return mm + ':' + ss;
    }

    function pauseOtherDomMedia(exceptElement) {
        var mediaList = document.querySelectorAll('audio, video');
        for (var i = 0; i < mediaList.length; i++) {
            var media = mediaList[i];
            if (media !== exceptElement && !media.paused) {
                try {
                    media.pause();
                } catch (err) {
                    // Ignore pause errors on uninitialized media elements
                }
            }
        }
    }

    function bindCustomAudioPlayer(player) {
        if (!player || player.getAttribute('data-audio-player-initialized') === '1') {
            return;
        }

        var audio = player.querySelector('audio.test-audio-native');
        var playBtn = player.querySelector('[data-audio-play]');
        var progressInput = player.querySelector('[data-audio-progress]');
        var timeEl = player.querySelector('[data-audio-time]');
        var muteBtn = player.querySelector('[data-audio-mute]');
        var volumeInput = player.querySelector('[data-audio-volume]');

        if (!audio || !playBtn || !progressInput || !timeEl) {
            return;
        }

        player.setAttribute('data-audio-player-initialized', '1');
        audio.removeAttribute('controls');

        var isSeeking = false;
        var lastVolume = audio.volume > 0 ? audio.volume : 1;

        function syncPlayState(forcePlaying) {
            var isPlaying = typeof forcePlaying === 'boolean'
                ? forcePlaying
                : (!audio.paused && !audio.ended);
            player.classList.toggle('is-playing', isPlaying);
            playBtn.classList.toggle('is-playing', isPlaying);
            playBtn.setAttribute('aria-pressed', isPlaying ? 'true' : 'false');
            playBtn.setAttribute('aria-label', isPlaying ? 'Пауза' : 'Воспроизвести аудио');
            playBtn.setAttribute('title', isPlaying ? 'Пауза' : 'Воспроизвести');
        }

        function syncProgress(overrideRatio) {
            var duration = isFinite(audio.duration) && audio.duration > 0 ? audio.duration : 0;
            var ratio;
            var current;

            if (typeof overrideRatio === 'number') {
                ratio = Math.min(1, Math.max(0, overrideRatio));
                current = duration > 0 ? ratio * duration : 0;
            } else {
                current = isFinite(audio.currentTime) && audio.currentTime >= 0 ? audio.currentTime : 0;
                if (duration > 0 && current > duration) {
                    current = duration;
                }
                ratio = duration > 0 ? Math.min(1, Math.max(0, current / duration)) : 0;
                progressInput.value = String(Math.round(ratio * 1000));
            }

            progressInput.style.setProperty('--audio-progress', (ratio * 100).toFixed(2) + '%');
            var formattedCurrent = formatAudioTime(current);
            var formattedDuration = formatAudioTime(duration);
            timeEl.textContent = formattedCurrent + ' / ' + formattedDuration;
            progressInput.setAttribute('aria-valuetext', formattedCurrent + ' из ' + formattedDuration);
        }

        function syncVolumeState() {
            var effectiveVol = audio.muted ? 0 : (isFinite(audio.volume) ? audio.volume : 1);
            var isMuted = Boolean(audio.muted) || effectiveVol === 0;

            player.classList.toggle('is-muted', isMuted);
            if (volumeInput) {
                volumeInput.value = String(effectiveVol);
                volumeInput.style.setProperty('--audio-volume', (effectiveVol * 100).toFixed(0) + '%');
            }
            if (muteBtn) {
                muteBtn.classList.toggle('is-muted', isMuted);
                muteBtn.setAttribute('aria-pressed', isMuted ? 'true' : 'false');
                muteBtn.setAttribute('aria-label', isMuted ? 'Включить звук' : 'Выключить звук');
                muteBtn.setAttribute('title', isMuted ? 'Включить звук' : 'Выключить звук');
            }
        }

        playBtn.addEventListener('click', function () {
            if (audio.paused || audio.ended) {
                pauseOtherDomMedia(audio);
                try {
                    var playPromise = audio.play();
                    syncPlayState();
                    if (playPromise && typeof playPromise.then === 'function') {
                        playPromise.then(function () {
                            syncPlayState();
                        }, function () {
                            syncPlayState(false);
                        });
                    }
                } catch (err) {
                    syncPlayState(false);
                }
            } else {
                audio.pause();
                syncPlayState(false);
            }
        });

        var stopSeeking = function () {
            if (!isSeeking) {
                return;
            }
            isSeeking = false;
            syncProgress();
        };

        progressInput.addEventListener('pointerdown', function () {
            isSeeking = true;
        });
        progressInput.addEventListener('mousedown', function () {
            isSeeking = true;
        });
        progressInput.addEventListener('touchstart', function () {
            isSeeking = true;
        }, { passive: true });

        progressInput.addEventListener('input', function () {
            var ratio = Math.min(1, Math.max(0, Number(progressInput.value) / 1000));
            syncProgress(ratio);
            if (isFinite(audio.duration) && audio.duration > 0) {
                try {
                    audio.currentTime = ratio * audio.duration;
                } catch (err) {
                    // Ignore seek errors before metadata is ready
                }
            }
        });

        progressInput.addEventListener('change', stopSeeking);
        progressInput.addEventListener('pointerup', stopSeeking);
        progressInput.addEventListener('mouseup', stopSeeking);
        progressInput.addEventListener('touchend', stopSeeking);
        progressInput.addEventListener('blur', stopSeeking);

        if (muteBtn) {
            muteBtn.addEventListener('click', function () {
                if (audio.muted || audio.volume === 0) {
                    audio.muted = false;
                    if (audio.volume === 0) {
                        audio.volume = lastVolume > 0 ? lastVolume : 1;
                    }
                } else {
                    if (audio.volume > 0) {
                        lastVolume = audio.volume;
                    }
                    audio.muted = true;
                }
                syncVolumeState();
            });
        }

        if (volumeInput) {
            volumeInput.addEventListener('input', function () {
                var vol = Math.min(1, Math.max(0, Number(volumeInput.value)));
                audio.volume = vol;
                if (vol > 0) {
                    lastVolume = vol;
                    audio.muted = false;
                } else {
                    audio.muted = true;
                }
                syncVolumeState();
            });
        }

        audio.addEventListener('play', function () {
            syncPlayState();
        });
        audio.addEventListener('playing', function () {
            syncPlayState();
        });
        audio.addEventListener('pause', function () {
            syncPlayState(false);
        });
        audio.addEventListener('ended', function () {
            syncPlayState(false);
            syncProgress();
        });
        audio.addEventListener('abort', function () {
            syncPlayState(false);
        });
        audio.addEventListener('emptied', function () {
            syncPlayState(false);
        });
        audio.addEventListener('error', function () {
            syncPlayState(false);
        });
        audio.addEventListener('loadedmetadata', function () {
            syncProgress();
        });
        audio.addEventListener('durationchange', function () {
            syncProgress();
        });
        audio.addEventListener('timeupdate', function () {
            if (!isSeeking) {
                syncProgress();
            }
        });
        audio.addEventListener('seeked', function () {
            if (!isSeeking) {
                syncProgress();
            }
        });
        audio.addEventListener('volumechange', syncVolumeState);

        syncPlayState();
        syncProgress();
        syncVolumeState();
    }

    function initCustomAudioPlayers() {
        var players = document.querySelectorAll(AUDIO_PLAYER_SELECTOR);
        for (var i = 0; i < players.length; i++) {
            bindCustomAudioPlayer(players[i]);
        }
    }

    function syncAudioButtonText(button) {
        if (!button) {
            return;
        }

        var textEl = button.querySelector('.test-audio-btn-text');
        if (!textEl) {
            return;
        }

        var isPlaying = button.getAttribute('aria-pressed') === 'true'
            || button.classList.contains('is-playing');
        var playText = button.getAttribute('data-play-text') || 'Прослушать задание';
        var pauseText = button.getAttribute('data-pause-text') || 'Остановить';

        textEl.textContent = isPlaying ? pauseText : playText;
    }

    function initAudioButtons() {
        var buttons = document.querySelectorAll(AUDIO_BUTTON_SELECTOR);
        for (var i = 0; i < buttons.length; i++) {
            syncAudioButtonText(buttons[i]);
            if (typeof window.MutationObserver === 'function'
                && buttons[i].getAttribute('data-audio-text-observed') !== '1') {
                buttons[i].setAttribute('data-audio-text-observed', '1');
                (function (btn) {
                    var observer = new window.MutationObserver(function () {
                        syncAudioButtonText(btn);
                    });
                    observer.observe(btn, {
                        attributes: true,
                        attributeFilter: ['aria-pressed', 'class']
                    });
                })(buttons[i]);
            }
        }
    }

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

    function initPreviewMode() {
        var previewForm = document.querySelector('form[data-preview-mode="true"]');
        if (!previewForm) {
            return;
        }

        function showPreviewNotice(message) {
            var noticeEl = document.getElementById('test-preview-notice');
            if (!noticeEl) {
                return;
            }

            var noticeTextEl = noticeEl.querySelector('[data-preview-notice-text]');
            var text = message || 'Режим предпросмотра: ответ не сохраняется в базу данных';
            if (noticeTextEl) {
                noticeTextEl.textContent = text;
            } else {
                noticeEl.textContent = text;
            }

            noticeEl.classList.remove('d-none');
            noticeEl.hidden = false;

            if (typeof noticeEl.scrollIntoView === 'function') {
                var rect = noticeEl.getBoundingClientRect();
                if (rect.top < 0 || rect.bottom > window.innerHeight) {
                    noticeEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        }

        previewForm.setAttribute('action', '#');

        if (previewForm.getAttribute('data-preview-bound') !== '1') {
            previewForm.setAttribute('data-preview-bound', '1');

            previewForm.addEventListener('submit', function (event) {
                event.preventDefault();
                event.stopPropagation();
                showPreviewNotice('Режим предпросмотра: ответ не сохраняется в базу данных');
                return false;
            }, true);

            previewForm.submit = function () {
                showPreviewNotice('Режим предпросмотра: ответ не сохраняется в базу данных');
            };

            if (typeof previewForm.requestSubmit === 'function') {
                previewForm.requestSubmit = function () {
                    showPreviewNotice('Режим предпросмотра: ответ не сохраняется в базу данных');
                };
            }

            var submitBtn = previewForm.querySelector('#test-submit-btn');
            if (submitBtn) {
                submitBtn.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    showPreviewNotice('Режим предпросмотра: ответ не сохраняется в базу данных');
                });
            }
        }

        if (document.documentElement.getAttribute('data-test-preview-listeners') !== '1') {
            document.documentElement.setAttribute('data-test-preview-listeners', '1');

            document.addEventListener('test:timer-completed', function () {
                if (document.querySelector('form[data-preview-mode="true"]')) {
                    showPreviewNotice('Режим предпросмотра: время вышло, результат не сохраняется в базу данных');
                }
            });

            document.addEventListener('test:schulte-completed', function () {
                if (document.querySelector('form[data-preview-mode="true"]')) {
                    showPreviewNotice('Режим предпросмотра: таблица Шульте пройдена, результат не сохраняется в базу данных');
                }
            });

            if (typeof window.fetch === 'function') {
                var nativeFetch = window.fetch;
                window.fetch = function (input, init) {
                    var method = 'GET';
                    if (init && init.method) {
                        method = String(init.method).toUpperCase();
                    } else if (input && typeof input === 'object' && input.method) {
                        method = String(input.method).toUpperCase();
                    }

                    if (method !== 'GET' && method !== 'HEAD' && document.querySelector('form[data-preview-mode="true"]')) {
                        showPreviewNotice('Режим предпросмотра: отправка данных в базу отключена');
                        if (typeof window.Response === 'function') {
                            return Promise.resolve(new window.Response(JSON.stringify({ preview_mode: true }), {
                                status: 200,
                                headers: { 'Content-Type': 'application/json' }
                            }));
                        }
                        return Promise.resolve({ ok: true, status: 200, json: function () { return Promise.resolve({ preview_mode: true }); } });
                    }

                    return nativeFetch.apply(this, arguments);
                };
            }

            if (window.jQuery && typeof window.jQuery.ajaxPrefilter === 'function') {
                window.jQuery.ajaxPrefilter(function (options, originalOptions, jqXHR) {
                    var method = String((options && (options.type || options.method)) || 'GET').toUpperCase();
                    if (method !== 'GET' && method !== 'HEAD' && document.querySelector('form[data-preview-mode="true"]')) {
                        showPreviewNotice('Режим предпросмотра: отправка данных в базу отключена');
                        jqXHR.abort();
                    }
                });
            }
        }
    }

    function init() {
        if (document.documentElement.getAttribute('data-test-cards-initialized') === '1') {
            syncAll();
            initAudioButtons();
            initCustomAudioPlayers();
            initPreviewMode();
            return;
        }
        document.documentElement.setAttribute('data-test-cards-initialized', '1');

        syncAll();
        initAudioButtons();
        initCustomAudioPlayers();
        initPreviewMode();

        window.addEventListener('pagehide', function () {
            speechFallback.stop();
        });

        document.addEventListener('click', function (event) {
            if (window.TestAudioController && window.TestAudioController.__eventsBound) {
                return;
            }
            var audioBtn = event.target && event.target.closest
                ? event.target.closest('[data-audio-control], .js-audio-toggle, #playQuestion')
                : null;
            if (!audioBtn) {
                return;
            }
            var fallbackText = (audioBtn.getAttribute('data-tts-text') || '').trim();
            if (!fallbackText) {
                return;
            }
            event.preventDefault();
            if (speechFallback.isSpeaking(audioBtn)) {
                speechFallback.stop();
            } else {
                speechFallback.speak(audioBtn, fallbackText);
            }
        });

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
