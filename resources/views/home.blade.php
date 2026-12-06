@extends('layouts.admin-top-sidebar')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/test-cards.css') }}">
@endpush

@section("content")


    @if (Auth::guest())
        Добро пожаловать, для прохождения тестирования вам необходимо авторизоваться или зарегистрироваться :<br/>
    @else

        @php
            $doctorAssignmentsCollection = $doctorAssignments ?? collect();
            $hasPendingAssignments = ($hasDoctorAssignments ?? $doctorAssignmentsCollection->isNotEmpty())
                && $doctorAssignmentsCollection->isNotEmpty();
            $assignmentStatusLabels = \App\Models\PatientAssignment::statusLabels();
        @endphp

        @if($hasPendingAssignments)
            <section class="doctor-assignments-section" aria-labelledby="doctor-assignments-heading">
                <div class="doctor-assignments-header">
                    <h2 id="doctor-assignments-heading" class="doctor-assignments-title">Назначения от врача</h2>
                    <span class="doctor-assignments-count">В очереди: {{ $doctorAssignmentsCollection->count() }}</span>
                </div>

                <div class="doctor-assignments-list">
                    @foreach($doctorAssignmentsCollection as $assignment)
                        @php
                            $isNextAssignment = $loop->first;
                            $doctorDisplayName = $assignment->doctor
                                ? ($assignment->doctor->name ?: $assignment->doctor->login)
                                : null;
                            $commentText = trim((string) ($assignment->doctor_comment ?? ''));
                            $statusLabel = $assignmentStatusLabels[$assignment->status] ?? $assignment->status;
                        @endphp
                        <article class="doctor-assignment-card @if($isNextAssignment) doctor-assignment-card--next @endif">
                            <div class="doctor-assignment-card-header">
                                <div class="doctor-assignment-badges">
                                    <span class="doctor-assignment-order">№{{ $loop->iteration }}</span>
                                    @if($isNextAssignment)
                                        <span class="doctor-assignment-next-badge">Следующее по очереди</span>
                                    @endif
                                </div>
                                <span class="doctor-assignment-status">{{ $statusLabel }}</span>
                            </div>

                            <div class="doctor-assignment-card-body">
                                <h3 class="doctor-assignment-group-title">
                                    {{ $assignment->testGroup ? $assignment->testGroup->name : 'Группа упражнений' }}
                                </h3>

                                <div class="doctor-assignment-meta">
                                    <span class="doctor-assignment-meta-item">
                                        <strong>Повторений:</strong> {{ $assignment->repetitions_total }}
                                    </span>
                                    @if($doctorDisplayName !== null && $doctorDisplayName !== '')
                                        <span class="doctor-assignment-meta-item">
                                            <strong>Назначил врач:</strong> {{ $doctorDisplayName }}
                                        </span>
                                    @endif
                                </div>

                                @if($commentText !== '')
                                    <div class="doctor-assignment-comment">
                                        <div class="doctor-assignment-comment-label">Комментарий врача</div>
                                        <p>{{ $commentText }}</p>
                                    </div>
                                @endif
                            </div>

                            <div class="doctor-assignment-footer">
                                <button type="button"
                                        class="doctor-assignment-launch-btn"
                                        disabled
                                        aria-disabled="true">
                                    Запуск группы в разработке
                                </button>
                                <span class="doctor-assignment-launch-note">
                                    Индивидуальный запуск назначенной группы появится на следующем этапе.
                                </span>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        @if(count($exams)>0)

            @foreach($exams as $exam)
                <div class="callout callout-danger">
                    У вас имеется активный тест<br/>
                </div>
                <a href="{{route('runExam',$exam->id)}}" class="btn btn-success test-launch-btn">Продолжить прохождение теста</a>
                @endforeach
                </br>
                @else

                    @if(1==2)
                        <div class="card card-default">
                            <div class="card-header">
                                <h3 class="card-title">
                                    Выберите тест из представленных ниже:
                                </h3>
                            </div>
                            <!-- /.card-header -->

                            <div class="table-responsive">
                                <div class="card-body">
                                    <table class="table table-hover">
                                        <tr>
                                            <th>Название</th>
                                            <th>Описание</th>
                                            <th>Заданий</th>
                                            <th>Попытки</th>
                                            <th></th>
                                        </tr>
                                        @foreach($testpacks as $testpack)
                                            <tr>
                                                <td>{{$testpack->pack->name}}</td>
                                                <td> {{$testpack->pack->description}}</td>
                                                <td>
                                                    <div class="badge badge-info">
                                                        {{count($testpack->pack->tests)}} {{ Lang::choice('вопрос|вопроса|вопросов', $testpack->pack->tests, [], 'ru')  }}
                                                    </div>
                                                </td>
                                                <td>
                                                    @foreach($testpack->pack->attempts as $attempt)
                                                        {{$attempt->created_at}}
                                                        <div class="badge badge-success">
                                                            {{$attempt->result}} {{ Lang::choice('балл|балла|баллов', $attempt->result , [], 'ru')  }}
                                                        </div><br/>
                                                    @endforeach
                                                </td>
                                                <td>
                                                    <a href="{{route('test-pack.run',$testpack->pack->id)}}"
                                                       class="btn btn-xs btn-success">Запустить
                                                        тест</a><br/>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </table>
                                </div>
                            </div>
                            <!-- /.card-body -->
                        </div>
                    @endif


                    @foreach($exercises as $exercise)

                        <div class="card card-default">
                            <div class="card-header">
                                <h3 class="card-title">
                                    {{$exercise->name}}
                                </h3>
                            </div>

                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-bordered">
                                        <tr>
                                            <th>Дата</th>
                                            <th>Баллы</th>
                                            <th>Ошибок</th>
                                            <th>Пройдено за</th>
                                        </tr>

                                        @foreach($exercise->attempts as $attempt)
                                            @if($attempt->user_id === Auth::id())

                                                <tr>
                                                    <td>{{$attempt->created_at}}</td>
                                                    <td>

                                                        {{$attempt->result}} {{ Lang::choice('балл|балла|баллов', $attempt->result , [], 'ru')  }}
                                                        из {{$attempt->total}}
                                                        @if($attempt->total > 0 && $attempt->result > 0 )
                                                            ({{ round($attempt->result/$attempt->total * 100,2) }}
                                                            %)
                                                        @else
                                                            (0%)
                                                        @endif
                                                    </td>
                                                    <td>
                                                        {{ $attempt->penaltyPoints ?? 0 }}
                                                    </td>
                                                    <td>
                                                        @if($elapsed = $attempt->getElapsedTimeAttribute())
                                                            {{Carbon\CarbonInterval::seconds($elapsed)->cascade()->forHumans()}}
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endif

                                        @endforeach
                                    </table>
                                </div>
                            </div>
                            <div class="card-footer">
                                <a href="{{route('exercise.run',$exercise->id)}}"
                                   class="btn btn-success test-launch-btn">
                                    Запустить тренажер
                                </a>
                            </div>
                        </div>
                    @endforeach
                @endif
                @endif
                @endsection
