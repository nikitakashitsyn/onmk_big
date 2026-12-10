<?php
use App\Models\PatientAssignment;
use Carbon\CarbonInterval;
?>

@extends(auth()->check() && auth()->user()->hasRole('ROLE_ADMIN') && request()->is('admin/*') ? 'layouts.admin' : 'layouts.admin-top-sidebar')

@section('title')
    Карточка пациента: {{ $user->name ?? $user->login }}
@endsection

@section('content')

    @php
        $showAssignModalControls = ($canAssignTasks ?? false) && !empty($user->id);
        $testGroupsList = $testGroups ?? collect();
        $assignmentsList = $patientAssignments ?? collect();
        $assignmentStatusLabels = PatientAssignment::statusLabels();
        $hasAssignmentValidationErrors = $errors->has('test_group_id')
            || $errors->has('repetitions_total')
            || $errors->has('doctor_comment');
    @endphp

    <style>
        .patient-card-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .assign-modal-patient-sub {
            font-size: 0.92rem;
            color: #6c757d;
            margin-top: 2px;
        }
        .assign-rep-presets {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }
        .assign-rep-preset-btn {
            min-width: 44px;
        }
        .assign-rep-preset-btn.is-active {
            background-color: #004085;
            border-color: #004085;
            color: #ffffff;
            font-weight: 600;
        }
        .assign-comment-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            margin-top: 4px;
        }
        .patient-assignment-comment-cell {
            max-width: 280px;
            white-space: normal;
            word-break: break-word;
        }
        html.a11y-high-contrast .assign-modal-patient-sub {
            color: #000000 !important;
        }
        html.a11y-high-contrast .assign-rep-preset-btn.is-active {
            background-color: #000000 !important;
            border: 2px solid #000000 !important;
            color: #ffffff !important;
        }
    </style>

    @if(request()->is('admin/*') && session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    <div class="mb-3 patient-card-toolbar">
        <div>
            @if(auth()->check() && auth()->user()->hasRole('ROLE_ADMIN') && request()->is('admin/*'))
                <a href="{{ route('users.index') }}" class="btn btn-default">
                    <i class="fa fa-arrow-left"></i> Назад к списку пользователей
                </a>
            @else
                <a href="{{ route('patients_list') }}" class="btn btn-default">
                    <i class="fa fa-arrow-left"></i> Назад к списку пациентов
                </a>
            @endif
        </div>

        @if($showAssignModalControls)
            <button type="button"
                    id="open-assign-task-toolbar-btn"
                    class="btn btn-primary"
                    data-toggle="modal"
                    data-target="#assignTaskModal">
                <i class="fas fa-tasks mr-1" aria-hidden="true"></i> Назначить задание
            </button>
        @endif
    </div>

    <div class="row">

        {{-- Основная информация --}}
        <div class="col-md-4">
            <div class="card card-primary card-outline">
                <div class="card-body box-profile">
                    <h3 class="profile-username text-center">
                        {{ $user->name ?? 'Без имени' }}
                    </h3>
                    <p class="text-muted text-center">
                        @foreach($user->roles ?? [] as $role)
                            <span class="badge badge-info">{{ $role }}</span>
                        @endforeach
                    </p>

                    <ul class="list-group list-group-unbordered mb-3">
                        <li class="list-group-item">
                            <b>Логин</b>
                            <span class="float-right">{{ $user->login ?? '—' }}</span>
                        </li>
                        <li class="list-group-item">
                            <b>Email</b>
                            <span class="float-right">{{ $user->email ?? '—' }}</span>
                        </li>
                        <li class="list-group-item">
                            <b>Зарегистрирован</b>
                            <span class="float-right">{{ $user->created_at?->format('d.m.Y') ?? '—' }}</span>
                        </li>
                        <li class="list-group-item">
                            <b>Пол</b>
                            <span class="float-right">
                                @php $sex = $user->jsonData['initial_data']['sex'] ?? null; @endphp
                                {{ $sex == 1 ? 'Мужской' : ($sex == 2 ? 'Женский' : '—') }}
                            </span>
                        </li>
                        <li class="list-group-item">
                            <b>Возраст</b>
                            <span class="float-right">{{ $user->jsonData['initial_data']['age'] ?? '—' }}</span>
                        </li>
                        <li class="list-group-item">
                            <b>Тип инсульта</b>
                            <span class="float-right">{{ $user->jsonData['initial_data']['insult'] ?? '—' }}</span>
                        </li>
                        <li class="list-group-item">
                            <b>Цель</b>
                            <span class="float-right">
                                {{ implode(', ', $user->jsonData['initial_data']['reason'] ?? []) ?: '—' }}
                            </span>
                        </li>
                    </ul>

                    @if($showAssignModalControls)
                        <button type="button"
                                id="open-assign-task-modal-btn"
                                class="btn btn-primary btn-block mb-2"
                                data-toggle="modal"
                                data-target="#assignTaskModal">
                            <i class="fas fa-plus-circle mr-1" aria-hidden="true"></i> Назначить задание
                        </button>
                    @endif

                    @if(!empty($user->id))
                        <a href="{{ route('message.send', ['id' => $user->id]) }}" class="btn btn-warning btn-block">
                            <i class="fa fa-envelope"></i> Написать сообщение
                        </a>
                    @endif
                </div>
            </div>

            @if($canViewCaregiver ?? false)
                <div class="card card-info card-outline">
                    <div class="card-header">
                        <h3 class="card-title">Контакты опекуна / ухаживающего лица</h3>
                    </div>
                    <div class="card-body">
                        @if($hasCaregiver ?? false)
                            <ul class="list-group list-group-unbordered mb-0">
                                <li class="list-group-item d-flex justify-content-between align-items-baseline flex-wrap">
                                    <b class="mr-2">ФИО</b>
                                    <span class="text-right text-break">{{ $caregiver['name'] ?? '—' }}</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between align-items-baseline flex-wrap">
                                    <b class="mr-2">Степень родства</b>
                                    <span class="text-right text-break">{{ $caregiver['relation'] ?? '—' }}</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between align-items-baseline flex-wrap">
                                    <b class="mr-2">Телефон</b>
                                    <span class="text-right text-break">
                                        @if(!empty($caregiver['phone']) && !empty($caregiver['phone_href']))
                                            <a href="tel:{{ $caregiver['phone_href'] }}">{{ $caregiver['phone'] }}</a>
                                        @elseif(!empty($caregiver['phone']))
                                            {{ $caregiver['phone'] }}
                                        @else
                                            —
                                        @endif
                                    </span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between align-items-baseline flex-wrap">
                                    <b class="mr-2">Email</b>
                                    <span class="text-right text-break">
                                        @if(!empty($caregiver['email']))
                                            <a href="mailto:{{ $caregiver['email'] }}">{{ $caregiver['email'] }}</a>
                                        @else
                                            —
                                        @endif
                                    </span>
                                </li>
                            </ul>
                        @else
                            <p class="text-muted mb-0">Контакты опекуна не указаны</p>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- Назначения + когнитивные сферы + история экзаменов --}}
        <div class="col-md-8">

            @if($showAssignModalControls)
                <div class="card card-primary card-outline" id="patient-assignments-card">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                        <h3 class="card-title mb-0">Назначенные задания</h3>
                        <button type="button"
                                class="btn btn-sm btn-outline-primary ml-auto"
                                data-toggle="modal"
                                data-target="#assignTaskModal">
                            <i class="fas fa-plus mr-1" aria-hidden="true"></i> Добавить назначение
                        </button>
                    </div>
                    <div class="card-body table-responsive p-0">
                        <table class="table table-hover table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Упражнение</th>
                                    <th>Повторений</th>
                                    <th>Статус</th>
                                    <th>Комментарий врача</th>
                                    <th>Дата</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($assignmentsList as $assignment)
                                    @php
                                        $statusBadgeClass = match ($assignment->status) {
                                            PatientAssignment::STATUS_COMPLETED => 'success',
                                            PatientAssignment::STATUS_ACTIVE => 'primary',
                                            PatientAssignment::STATUS_CANCELLED => 'secondary',
                                            default => 'warning',
                                        };
                                        $statusLabel = $assignmentStatusLabels[$assignment->status] ?? $assignment->status;
                                    @endphp
                                    <tr>
                                        <td>{{ $assignment->testGroup?->name ?? 'Группа удалена' }}</td>
                                        <td>{{ $assignment->repetitions_total }}</td>
                                        <td>
                                            <span class="badge badge-{{ $statusBadgeClass }}">{{ $statusLabel }}</span>
                                        </td>
                                        <td class="patient-assignment-comment-cell">
                                            {{ $assignment->doctor_comment ?: '—' }}
                                        </td>
                                        <td>{{ $assignment->created_at?->format('d.m.Y H:i') ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-3">
                                            Персональных назначений пока нет
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- Результаты самооценки --}}
            @if(!empty($user->jsonData['results']))
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Самооценка когнитивных сфер</h3>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Сфера</th>
                                    <th>Балл (1–6)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $spheres = ['Восприятие','Внимание','Память','Мышление','Речь','Движения'];
                                @endphp
                                @foreach($spheres as $idx => $sphere)
                                    @php $val = $user->jsonData['results'][$idx] ?? null; @endphp
                                    <tr>
                                        <td>{{ $sphere }}</td>
                                        <td>
                                            @if($val !== null)
                                                <span class="badge badge-{{ $val <= 2 ? 'success' : ($val <= 4 ? 'warning' : 'danger') }}">
                                                    {{ $val }}
                                                </span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- История прохождений --}}
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">История тестирований</h3>
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-hover table-sm">
                        <thead>
                            <tr>
                                <th>Тест / Тренажёр</th>
                                <th>Дата</th>
                                <th>Статус</th>
                                <th>Результат</th>
                                <th>Время</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($user->exams->sortByDesc('created_at') as $exam)
                                <tr>
                                    <td>{{ $exam->pack?->name ?? 'Тренажёр / Без пакета' }}</td>
                                    <td>{{ $exam->created_at?->format('d.m.Y H:i') }}</td>
                                    <td>
                                        <span class="badge badge-{{ $exam->status === 'ended' ? 'success' : 'secondary' }}">
                                            {{ $exam->status === 'ended' ? 'Завершён' : 'В процессе' }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($exam->status === 'ended')
                                            <span class="badge badge-success">{{ $exam->result }} б.</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if($elapsed = $exam->getElapsedTimeAttribute())
                                            {{ CarbonInterval::seconds($elapsed)->cascade()->forHumans() }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted">Тестирований не найдено</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>

    @if($showAssignModalControls)
        {{-- Модальное окно назначения задания пациенту --}}
        <div class="modal fade"
             id="assignTaskModal"
             tabindex="-1"
             role="dialog"
             aria-labelledby="assignTaskModalLabel"
             aria-hidden="true"
             data-auto-open="{{ $hasAssignmentValidationErrors ? '1' : '0' }}">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <form method="POST"
                          action="{{ route('patients.assignments.store', ['id' => $user->id]) }}"
                          id="assign-task-form">
                        @csrf

                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title font-weight-bold" id="assignTaskModalLabel">
                                    Назначить задание
                                </h5>
                                <div class="assign-modal-patient-sub">
                                    Пациент: {{ $user->name ?? $user->login }}
                                </div>
                            </div>
                            <button type="button"
                                    class="close"
                                    data-dismiss="modal"
                                    aria-label="Закрыть модальное окно">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>

                        <div class="modal-body">
                            {{-- 1. Выбор упражнения --}}
                            <div class="form-group">
                                <label for="assignment_test_group_id">
                                    Упражнение <span class="text-danger">*</span>
                                </label>
                                <select id="assignment_test_group_id"
                                        name="test_group_id"
                                        class="form-control @error('test_group_id') is-invalid @enderror"
                                        required>
                                    <option value="">— Выберите упражнение —</option>
                                    @foreach($testGroupsList as $group)
                                        <option value="{{ $group->id }}"
                                                @if((string) old('test_group_id') === (string) $group->id) selected @endif>
                                            {{ $group->name }}@if(isset($group->tests_count)) ({{ $group->tests_count }} {{ Lang::choice('задание|задания|заданий', $group->tests_count, [], 'ru') }})@endif
                                        </option>
                                    @endforeach
                                </select>
                                @error('test_group_id')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                                @enderror
                            </div>

                            {{-- 2. Количество повторений --}}
                            <div class="form-group">
                                <label for="assignment_repetitions_total">
                                    Количество повторений <span class="text-danger">*</span>
                                </label>
                                <input type="number"
                                       id="assignment_repetitions_total"
                                       name="repetitions_total"
                                       min="1"
                                       max="100"
                                       step="1"
                                       value="{{ old('repetitions_total', 1) }}"
                                       class="form-control @error('repetitions_total') is-invalid @enderror"
                                       required>
                                @error('repetitions_total')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                                @enderror
                                <div class="assign-rep-presets" role="group" aria-label="Быстрый выбор количества повторений">
                                    @foreach([1, 3, 5, 10] as $presetVal)
                                        <button type="button"
                                                class="btn btn-xs btn-outline-secondary assign-rep-preset-btn @if((int) old('repetitions_total', 1) === $presetVal) is-active @endif"
                                                data-rep-preset="{{ $presetVal }}">
                                            {{ $presetVal }}
                                        </button>
                                    @endforeach
                                </div>
                                <small class="form-text text-muted">
                                    Сколько раз пациенту рекомендуется выполнить упражнение (от 1 до 100).
                                </small>
                            </div>

                            {{-- 3. Комментарий врача --}}
                            <div class="form-group mb-0">
                                <label for="assignment_doctor_comment">
                                    Комментарий врача <span class="text-muted font-weight-normal">(необязательно)</span>
                                </label>
                                <textarea id="assignment_doctor_comment"
                                          name="doctor_comment"
                                          rows="3"
                                          maxlength="1000"
                                          class="form-control @error('doctor_comment') is-invalid @enderror"
                                          placeholder="Укажите рекомендации для пациента (темп выполнения, время дня, на что обратить внимание)...">{{ old('doctor_comment') }}</textarea>
                                @error('doctor_comment')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                                @enderror
                                <div class="assign-comment-meta">
                                    <small class="text-muted">Комментарий отобразится у пациента в карточке назначения.</small>
                                    <small class="text-muted" id="assignment-comment-counter" aria-live="polite">0 / 1000</small>
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button"
                                    class="btn btn-default"
                                    id="cancel-assign-task-btn"
                                    data-dismiss="modal">
                                Отмена
                            </button>
                            <button type="submit"
                                    class="btn btn-primary"
                                    id="submit-assign-task-btn">
                                <i class="fas fa-check mr-1" aria-hidden="true"></i> Назначить задание
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

@endsection

@push('javascript')
    ;(function (window, document) {
        'use strict';

        function initAssignTaskModal() {
            var modalEl = document.getElementById('assignTaskModal');
            if (!modalEl) {
                return;
            }

            var form = document.getElementById('assign-task-form');
            var repInput = document.getElementById('assignment_repetitions_total');
            var presetBtns = modalEl.querySelectorAll('[data-rep-preset]');
            var commentInput = document.getElementById('assignment_doctor_comment');
            var counterEl = document.getElementById('assignment-comment-counter');
            var submitBtn = document.getElementById('submit-assign-task-btn');

            function syncPresetActive() {
                if (!repInput) {
                    return;
                }
                var currentVal = String(repInput.value || '').trim();
                for (var i = 0; i < presetBtns.length; i++) {
                    var isMatch = presetBtns[i].getAttribute('data-rep-preset') === currentVal;
                    presetBtns[i].classList.toggle('is-active', isMatch);
                }
            }

            function syncCommentCounter() {
                if (!commentInput || !counterEl) {
                    return;
                }
                var len = (commentInput.value || '').length;
                counterEl.textContent = len + ' / 1000';
            }

            for (var i = 0; i < presetBtns.length; i++) {
                presetBtns[i].addEventListener('click', function () {
                    if (!repInput) {
                        return;
                    }
                    repInput.value = this.getAttribute('data-rep-preset') || '1';
                    syncPresetActive();
                });
            }

            if (repInput) {
                repInput.addEventListener('input', syncPresetActive);
                repInput.addEventListener('change', syncPresetActive);
            }

            if (commentInput) {
                commentInput.addEventListener('input', syncCommentCounter);
                syncCommentCounter();
            }

            if (form && submitBtn) {
                form.addEventListener('submit', function () {
                    submitBtn.disabled = true;
                });
            }

            syncPresetActive();

            if (modalEl.getAttribute('data-auto-open') === '1' && window.jQuery && typeof window.jQuery.fn.modal === 'function') {
                window.jQuery(modalEl).modal('show');
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initAssignTaskModal);
        } else {
            initAssignTaskModal();
        }
    })(window, document);
@endpush
