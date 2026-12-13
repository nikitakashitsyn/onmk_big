@if($model->data['question']['type'] === 'video_with_text')
    @if(!empty($model->data['question']['image']))
        <video controls preload="metadata" playsinline style="max-width: 100%; height: auto;" src="{{$model->data['question']['image']}}"></video>
    @endif
@endif

@if($model->data['question']['type'] === 'audio_with_text')
    @if(!empty($model->data['question']['image']))
        <div class="test-audio-player" data-test-audio-player>
            <audio class="test-audio-native" preload="metadata" src="{{$model->data['question']['image']}}"></audio>
            <div class="test-audio-controls">
                <button type="button"
                        class="test-audio-play-btn"
                        data-audio-play
                        aria-label="Воспроизвести аудио"
                        aria-pressed="false"
                        title="Воспроизвести">
                    <svg class="test-audio-icon-play" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">
                        <polygon points="7 4 20 12 7 20 7 4"></polygon>
                    </svg>
                    <svg class="test-audio-icon-pause" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">
                        <rect x="6" y="4" width="4" height="16" rx="1"></rect>
                        <rect x="14" y="4" width="4" height="16" rx="1"></rect>
                    </svg>
                </button>

                <div class="test-audio-progress-wrap">
                    <input type="range"
                           class="test-audio-progress"
                           data-audio-progress
                           min="0"
                           max="1000"
                           step="1"
                           value="0"
                           aria-label="Позиция воспроизведения"
                           aria-valuetext="00:00 из 00:00">
                </div>

                <div class="test-audio-time" data-audio-time>00:00 / 00:00</div>

                <div class="test-audio-volume-group">
                    <button type="button"
                            class="test-audio-mute-btn"
                            data-audio-mute
                            aria-label="Выключить звук"
                            aria-pressed="false"
                            title="Выключить звук">
                        <svg class="test-audio-icon-vol-on" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon>
                            <path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path>
                            <path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path>
                        </svg>
                        <svg class="test-audio-icon-vol-off" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon>
                            <line x1="23" y1="9" x2="17" y2="15"></line>
                            <line x1="17" y1="9" x2="23" y2="15"></line>
                        </svg>
                    </button>
                    <input type="range"
                           class="test-audio-volume"
                           data-audio-volume
                           min="0"
                           max="1"
                           step="0.05"
                           value="1"
                           aria-label="Громкость">
                </div>
            </div>
        </div>
    @endif
@endif

@push('javascript')
    if (window.jQuery && $.fn.mediaelementplayer) {
        $('video').mediaelementplayer();
    }
@endpush
