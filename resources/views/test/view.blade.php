<?php

use App\Models\Test;

?>
@extends('layouts.admin-top-sidebar')


@section("title")
    @if(!empty($preview_mode))
        Режим ознакомления — {{ $model->name ?? 'Проверка теста' }}
    @else
        Проверка теста
    @endif
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/test-cards.css') }}?v={{ filemtime(public_path('css/test-cards.css')) }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/test-cards.js') }}?v={{ filemtime(public_path('js/test-cards.js')) }}" defer></script>
@endpush

@section("content")

    @php
        $previewMode = !empty($preview_mode);
        if ($previewMode) {
            $previewFallbackRoute = route('home');
            if (Auth::check()) {
                if (Auth::user()->hasRole(\App\Models\User::ROLE_ADMIN)) {
                    $previewFallbackRoute = route('admin');
                } elseif (Auth::user()->hasRole(\App\Models\User::ROLE_DOC)) {
                    $previewFallbackRoute = route('patients_list');
                }
            }
            $previewPreviousUrl = url()->previous();
            $previewBackUrl = ($previewPreviousUrl
                && $previewPreviousUrl !== url()->full()
                && $previewPreviousUrl !== url()->current())
                ? $previewPreviousUrl
                : $previewFallbackRoute;
        }
    @endphp

    @if($previewMode)
        <div class="test-preview-banner" id="test-preview-banner" role="region" aria-label="Режим ознакомления (результаты не сохраняются)">
            <div class="test-preview-banner-content">
                <div class="test-preview-banner-title">
                    <svg class="test-preview-banner-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <span>Режим ознакомления (результаты не сохраняются)</span>
                </div>
                <p class="test-preview-banner-text">
                    Вы просматриваете задание глазами пациента. Выбранные ответы и попытки не записываются в базу данных.
                </p>
            </div>
            <a href="{{ $previewBackUrl }}"
               id="test-preview-back-btn"
               class="btn test-preview-back-btn"
               data-preview-close="true"
               data-fallback-url="{{ $previewBackUrl }}">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                <span>Назад</span>
            </a>
        </div>
    @endif

    @if($result)
        <div
            class="alert alert-info alert-dismissible">
            Вы набрали {{$points}}
            {{ Lang::choice('балл|балла|баллов', $points , [], 'ru')  ?? 0}}
            @if($errors)
                ({{$errors}}  {{ Lang::choice('ошибка|ошибок|ошибок', $errors , [], 'ru')  ?? 0}})
            @endif
        </div>
    @endif


    @if($previewMode)
        <form action="#" method="get" class="test-exam-form js-test-preview-form" data-preview-mode="true" onsubmit="return false;">
    @else
        {{ Form::open(['class' => 'test-exam-form']) }}
    @endif

    {{Form::hidden('question_id',$model->id ?? null)}}
    {{Form::hidden('exam_data_id',$examTest->id ?? null)}}

    @if($timeout = ($model->data['show_timeout']?? null))
        <div class="callout callout-danger timer-block">
            <div class="timer-text">
                Задание имеет ограничение по времени в {{$timeout}} секунд, подготовьтесь и нажмите кнопку "начать". По
                истечению времени задание скроется.
            </div>

            <button class="start-button">
                Начать тест
            </button>
        </div>
    @endif


    @if($timeout)
        <div class="d-none hidden-content" data-timeout="{{$timeout}}">
            @endif


            @php
                $hasTtsSource = !empty($model->data['question']['text']);
                $tts = $hasTtsSource ? $model->updateQuestionTts() : false;
                $questionAudioPath = $hasTtsSource ? $model->getQuestionAudioUrl() : null;
                $questionType = $model->data['question']['type'] ?? null;
                $questionRawText = $model->data['question']['text'] ?? null;
                $hasQuestionText = in_array($questionType, ['text', 'text_with_image', 'video_with_text', 'audio_with_text'])
                    && trim((string) $questionRawText) !== '';
                $hasQuestionImage = in_array($questionType, ['image', 'text_with_image'])
                    && !empty($model->data['question']['image']);
                $hasQuestionMediaAv = in_array($questionType, ['video_with_text', 'audio_with_text']);
            @endphp

            <div class="card test-question-card">
                <div class="test-question-header">
                    <h3 class="test-question-title">Задание</h3>

                    @if($questionAudioPath)
                        <a href="#"
                           class="btn js-audio-toggle test-audio-btn"
                           id="playQuestion"
                           data-path="{{$questionAudioPath}}"
                           data-audio-control="true"
                           data-play-text="Прослушать задание"
                           data-pause-text="Остановить"
                           data-pause-label="Остановить воспроизведение"
                           role="button"
                           aria-pressed="false"
                           aria-label="Прослушать задание"
                           title="Прослушать задание">
                            <i class="fa fa-play" aria-hidden="true"></i>
                            <span class="test-audio-btn-text">Прослушать задание</span>
                        </a>
                    @endif
                </div>

                <div class="card-body test-question-body">
                    @if($hasQuestionText)
                        <div class="test-question-prompt">
                            <p>{{ $questionRawText }}</p>
                        </div>
                    @endif

                    @if($hasQuestionImage)
                        <div class="test-question-media">
                            <img src="{{$model->data['question']['image']}}"
                                 alt=""
                                 class="zoomable-image test-question-image-frame"
                                 data-lightbox="stimulus"
                                 tabindex="0"
                                 role="button"
                                 aria-label="Увеличить изображение">
                            <span class="test-image-hint">
                                <svg class="test-image-hint-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                    <line x1="11" y1="8" x2="11" y2="14"></line>
                                    <line x1="8" y1="11" x2="14" y2="11"></line>
                                </svg>
                                <span>Нажмите на изображение, чтобы увеличить</span>
                            </span>
                        </div>
                    @endif

                    @if($hasQuestionMediaAv)
                        @if(!empty($model->data['question']['image']))
                            <div class="test-question-av">
                                @include('test.audio_video')
                            </div>
                        @else
                            @include('test.audio_video')
                        @endif
                    @endif

                    @if($model->type === Test::TYPE_TABLES_SCHULTE)
                        <div class="test-question-schulte">
                            @include('test.schulte')
                        </div>
                    @endif
                </div>
            </div>
            @if($timeout)
        </div>
    @endif

    @if($timeout)
        <div class="d-none hidden-answers" data-timeout="{{$timeout}}">
            @endif
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        @if($model->type === Test::TYPE_INPUT)
                            Впишите ответ
                        @else
                            Выберите ответ
                        @endif
                    </h3>
                </div>

                <div class="card-body">

                    <div class="form-group">
                        @if($model->type === Test::TYPE_CHOICE)
                            <div class="row test-answers-grid">
                                @if(isset($answers))
                                    @foreach($answers as $i=>$answer)
                                        @if(isset($answer['image']))
                                            @php
                                                $answerText = trim((string) ($answer['text'] ?? ''));
                                                $hasAnswerText = $answerText !== '';
                                            @endphp
                                            <div class="col-12 col-sm-6 col-md-4 test-answer-col">
                                                <div class="card h-100 test-answer-card test-answer-card--image">
                                                    <div class="test-answer-media">
                                                        <img src="{{$answer['image']}}" alt=""
                                                             class="img-thumbnail zoomable-image test-answer-img"
                                                             data-lightbox="stimulus" tabindex="0" role="button"
                                                             aria-label="Увеличить изображение">
                                                    </div>
                                                    @if(isset($model->data['question']['multiple']) && $model->data['question']['multiple'] == "1")
                                                        <input class="test-answer-input" type="checkbox"
                                                               id="customRadio{{$i}}"
                                                               value="{{$answer['text'] ?? $answer['image']}}"
                                                               name="answer[]">
                                                    @else
                                                        <input class="test-answer-input" type="radio"
                                                               id="customRadio{{$i}}"
                                                               value="{{$answer['text'] ?? $answer['image']}}"
                                                               name="answer">
                                                    @endif
                                                    <label for="customRadio{{$i}}"
                                                           class="test-answer-action"
                                                           @if(!$hasAnswerText)
                                                               data-default-label="Выбрать"
                                                               data-selected-label="Выбрано"
                                                           @endif>
                                                        <span class="test-answer-indicator" aria-hidden="true"></span>
                                                        <span class="test-answer-action-text">{{ $hasAnswerText ? $answer['text'] : 'Выбрать' }}</span>
                                                    </label>
                                                </div>
                                            </div>
                                        @else
                                            <div class="col-sm-12 test-answer-col">
                                                <div class="card test-answer-card test-answer-card--text">
                                                    @if(isset($model->data['question']['multiple']) && $model->data['question']['multiple'] == "1")
                                                        <input class="test-answer-input" type="checkbox"
                                                               id="customRadio{{$i}}"
                                                               value="{{$answer['text']}}"
                                                               name="answer[]">
                                                    @else
                                                        <input class="test-answer-input" type="radio"
                                                               id="customRadio{{$i}}"
                                                               value="{{$answer['text']}}"
                                                               name="answer">
                                                    @endif
                                                    <label for="customRadio{{$i}}" class="test-answer-label">
                                                        <span class="test-answer-indicator" aria-hidden="true"></span>
                                                        <span class="test-answer-text">{{$answer['text']}}</span>
                                                    </label>
                                                </div>
                                            </div>
                                        @endif
                                    @endforeach
                                @endif
                            </div>
                        @endif


                        @if($model->type === Test::TYPE_INPUT)
                            <input class="form-control test-text-input" type="text" name="answer">
                        @endif


                    </div>
                </div>
            </div>
            @if($timeout)
        </div>
    @endif
    @if($previewMode)
        <div id="test-preview-notice" class="test-preview-notice d-none" role="status" aria-live="polite" hidden>
            <span class="test-preview-notice-text" data-preview-notice-text>
                Режим ознакомления (результаты не сохраняются)
            </span>
        </div>
    @endif

    <div class="test-submit-wrap">
        @if($previewMode)
            <a href="{{ $previewBackUrl }}"
               id="test-preview-close-btn"
               class="btn test-submit-btn test-preview-close-btn"
               data-preview-close="true"
               data-fallback-url="{{ $previewBackUrl }}">
                <svg class="test-preview-close-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
                <span>Закрыть предпросмотр</span>
            </a>
        @else
            @php
                $hasNextQuestion = array_key_exists('next', get_defined_vars()) ? !empty($next) : true;
            @endphp
            <button type="submit" id="test-submit-btn" class="btn test-submit-btn">
                <span>{{ $hasNextQuestion ? 'Дальше' : 'Завершить' }}</span>
                @if($hasNextQuestion)
                    <svg class="test-submit-arrow" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                        <polyline points="12 5 19 12 12 19"></polyline>
                    </svg>
                @else
                    <svg class="test-submit-check" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                @endif
            </button>
        @endif
    </div>






    @if($previewMode)
        </form>
    @else
        {{ Form::close() }}
    @endif

    @role('ROLE_ADMIN')
    <p class="pt-3 pb-3 mb-0">
        <a href="{{ route('test.edit',$model->id) }}" target="_blank"
           class="btn btn-sm btn-danger">Редактировать</a>
    </p>
    @endrole

@endsection

@push('javascript')
    ;(function (window, document) {
        'use strict';

        if (window.TestAudioController && window.TestAudioController.__initialized) {
            return;
        }

        var DEBOUNCE_MS = 400;
        var BUTTON_SELECTOR = '[data-audio-control], .js-audio-toggle, #playQuestion';

        var controller = {
            __initialized: true,
            __eventsBound: false,
            debounceMs: DEBOUNCE_MS,
            currentAudio: null,
            currentButton: null,
            currentUrl: null,
            lastTriggerTime: 0,
            _hasTriggered: false,
            _cleanupHandlers: null,

            init: function () {
                if (this.__eventsBound) {
                    return this;
                }

                var self = this;

                document.addEventListener('click', function (event) {
                    var button = event.target && event.target.closest
                        ? event.target.closest(BUTTON_SELECTOR)
                        : null;

                    if (!button) {
                        return;
                    }

                    event.preventDefault();
                    self.handleButtonClick(button);
                });

                document.addEventListener('keydown', function (event) {
                    if (event.key !== ' ' && event.key !== 'Spacebar') {
                        return;
                    }
                    var button = event.target && event.target.closest
                        ? event.target.closest(BUTTON_SELECTOR)
                        : null;

                    if (!button || button.tagName !== 'A') {
                        return;
                    }

                    event.preventDefault();
                    self.handleButtonClick(button);
                });

                document.addEventListener('play', function (event) {
                    var target = event.target;
                    if (!target || (target.tagName !== 'AUDIO' && target.tagName !== 'VIDEO')) {
                        return;
                    }

                    // A DOM <audio>/<video> (e.g. mediaelementplayer) started playing.
                    // Stop the TestAudioController's own Audio() if it was active,
                    // but do NOT call _pauseOtherDomMedia here — it would fight with
                    // mediaelementplayer's internal seek→pause→play cycle and prevent
                    // seeking in other DOM players.
                    if (self.currentAudio && target !== self.currentAudio) {
                        self.stop();
                    }
                }, true);

                window.addEventListener('pagehide', function () {
                    self.stop();
                });

                this.__eventsBound = true;
                return this;
            },

            _getAudioUrl: function (button) {
                if (!button) {
                    return '';
                }
                return (
                    button.getAttribute('data-audio-src') ||
                    button.getAttribute('data-path') ||
                    button.getAttribute('data-src') ||
                    ''
                ).trim();
            },

            _setButtonState: function (button, isPlaying) {
                if (!button) {
                    return;
                }

                if (!button.hasAttribute('data-play-title')) {
                    button.setAttribute(
                        'data-play-title',
                        button.getAttribute('title') || 'Воспроизвести'
                    );
                }
                if (!button.hasAttribute('data-play-label') && button.hasAttribute('aria-label')) {
                    button.setAttribute('data-play-label', button.getAttribute('aria-label'));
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
                button.setAttribute(
                    'title',
                    isPlaying ? 'Пауза' : (button.getAttribute('data-play-title') || 'Воспроизвести')
                );

                if (button.hasAttribute('data-play-label')) {
                    button.setAttribute(
                        'aria-label',
                        isPlaying
                            ? (button.getAttribute('data-pause-label') || 'Приостановить воспроизведение')
                            : button.getAttribute('data-play-label')
                    );
                }
            },

            _pauseOtherDomMedia: function (exceptElement) {
                var mediaList = document.querySelectorAll('audio, video');
                for (var i = 0; i < mediaList.length; i++) {
                    var media = mediaList[i];
                    if (media !== exceptElement && !media.paused) {
                        try {
                            media.pause();
                        } catch (e) {
                            // Ignore pause errors on uninitialized media elements
                        }
                    }
                }
            },

            _resetAllButtons: function () {
                var buttons = document.querySelectorAll(BUTTON_SELECTOR);
                for (var i = 0; i < buttons.length; i++) {
                    this._setButtonState(buttons[i], false);
                }
            },

            stop: function () {
                var audio = this.currentAudio;
                var button = this.currentButton;
                var cleanup = this._cleanupHandlers;

                this.currentAudio = null;
                this.currentButton = null;
                this.currentUrl = null;
                this._cleanupHandlers = null;

                if (cleanup) {
                    cleanup();
                }

                if (audio) {
                    try {
                        audio.pause();
                    } catch (e) {
                        // Ignore pause errors
                    }
                    try {
                        if (typeof audio.readyState !== 'number' || audio.readyState > 0) {
                            audio.currentTime = 0;
                        }
                    } catch (e) {
                        // Ignore InvalidStateError when metadata is not loaded yet
                    }
                }

                if (button) {
                    this._setButtonState(button, false);
                }
            },

            handleButtonClick: function (button) {
                if (!button) {
                    return;
                }

                var now = Date.now();
                if (this._hasTriggered && (now - this.lastTriggerTime) < this.debounceMs) {
                    return;
                }
                this._hasTriggered = true;
                this.lastTriggerTime = now;

                var url = this._getAudioUrl(button);
                if (!url) {
                    this.stop();
                    return;
                }

                var isSamePlayingButton =
                    this.currentButton === button &&
                    this.currentAudio !== null &&
                    !this.currentAudio.paused &&
                    !this.currentAudio.ended;

                if (isSamePlayingButton) {
                    this.stop();
                    return;
                }

                this.play(button, url);
            },

            play: function (button, url) {
                var self = this;

                this.stop();
                this._resetAllButtons();
                this._pauseOtherDomMedia(null);

                if (!url) {
                    return;
                }

                var audio = new Audio(url);
                this.currentAudio = audio;
                this.currentButton = button;
                this.currentUrl = url;

                var onEnded = function () {
                    if (self.currentAudio === audio) {
                        self.stop();
                    }
                };

                var onPause = function () {
                    if (self.currentAudio === audio) {
                        self.stop();
                    }
                };

                var onError = function () {
                    if (self.currentAudio === audio) {
                        self.stop();
                    }
                };

                audio.addEventListener('ended', onEnded);
                audio.addEventListener('pause', onPause);
                audio.addEventListener('error', onError);

                this._cleanupHandlers = function () {
                    audio.removeEventListener('ended', onEnded);
                    audio.removeEventListener('pause', onPause);
                    audio.removeEventListener('error', onError);
                };

                this._setButtonState(button, true);

                try {
                    var playPromise = audio.play();
                    if (playPromise && typeof playPromise.catch === 'function') {
                        playPromise.catch(function (err) {
                            if (self.currentAudio === audio) {
                                self.stop();
                            }
                            if (err && err.name !== 'AbortError' && err.name !== 'NotAllowedError') {
                                if (window.console && typeof window.console.warn === 'function') {
                                    window.console.warn('Audio playback error:', err);
                                }
                            }
                        });
                    }
                } catch (err) {
                    if (this.currentAudio === audio) {
                        this.stop();
                    }
                }
            }
        };

        window.TestAudioController = controller.init();
    })(window, document);

    $(".start-button").click(function(event) {
    event.preventDefault();
    $(".hidden-content").removeClass('d-none');
    //

    $(".timer-block").slideUp();


    timeout = $(".hidden-content").data('timeout') * 1000;

    setTimeout(() => {
    console.log("hide");
    $(".hidden-content").addClass('d-none');
    $(".hidden-answers").removeClass('d-none');
    document.dispatchEvent(new CustomEvent('test:timer-completed'));
    }, timeout)
    });
@endpush
