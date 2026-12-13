@push('styles')
    <style>
        .schulte-widget {
            max-width: 540px;
            margin: 0 auto;
        }
        .schulte-hud {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px 16px;
            padding: 12px 16px;
            margin-bottom: 14px;
            border: 1px solid #dee2e6;
            border-radius: 10px;
            background-color: #f8f9fa;
        }
        .schulte-hud-item {
            font-size: 1.05rem;
            color: #212529;
            white-space: nowrap;
        }
        .schulte-hud-item strong {
            font-weight: 700;
        }
        .schulte-next-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.1rem;
            padding: 2px 8px;
            border-radius: 6px;
            background-color: #0056b3;
            color: #ffffff;
            font-weight: 700;
        }
        .schulte-table {
            table-layout: fixed;
            margin-bottom: 0;
            user-select: none;
        }
        .schulte-table td {
            padding: 0 !important;
            vertical-align: middle;
        }
        .schulte-cell-inner {
            padding: 0;
            color: #000000;
            font-size: 1.875rem;
            font-weight: 700;
            transition: background-color 0.14s ease, color 0.14s ease;
        }
        .schulte-cell.is-found > .schulte-cell-inner {
            background-color: #C9F2B8 !important;
            color: #155724 !important;
        }
        .schulte-cell.is-error > .schulte-cell-inner {
            background-color: #f8d7da !important;
            color: #721c24 !important;
        }
        .schulte-status {
            margin-top: 14px;
            margin-bottom: 0;
        }
        html.a11y-high-contrast .schulte-hud {
            background-color: #ffffff !important;
            border: 2px solid #000000 !important;
            color: #000000 !important;
        }
        html.a11y-high-contrast .schulte-next-badge {
            background-color: #000000 !important;
            color: #ffffff !important;
            border: 2px solid #000000 !important;
        }
        html.a11y-high-contrast a.schulte-cell.is-found div {
            background-color: #000000 !important;
            color: #ffffff !important;
            text-decoration: line-through !important;
        }
        html.a11y-high-contrast a.schulte-cell.is-error div {
            outline: 3px dashed #000000 !important;
            outline-offset: -4px;
        }
    </style>
@endpush

@push('scripts')
    <script src="{{ asset('js/schulte.js') }}?v={{ filemtime(public_path('js/schulte.js')) }}" defer></script>
@endpush

@php
    $rawSchulte = is_array($model->data['schulte'] ?? null) ? $model->data['schulte'] : [];
    $schulteCells = [];
    $seenNumbers = [];

    foreach ($rawSchulte as $val) {
        if (is_numeric($val)) {
            $num = (int) $val;
            if ($num >= 1 && $num <= 36 && !isset($seenNumbers[$num])) {
                $seenNumbers[$num] = true;
                $schulteCells[] = $num;
            }
        }
    }

    if (count($schulteCells) < 36) {
        $missingNumbers = [];
        for ($n = 1; $n <= 36; $n++) {
            if (!isset($seenNumbers[$n])) {
                $missingNumbers[] = $n;
            }
        }
        shuffle($missingNumbers);
        $schulteCells = array_merge($schulteCells, $missingNumbers);
    }

    $cellIdx = 0;
@endphp

<div class="schulte-widget" data-schulte-widget data-matrix-size="36">
    <input type="hidden" name="answer" id="schulte-answer-input" data-schulte-answer value="" disabled>

    <div class="schulte-hud" aria-label="Статус прохождения таблицы Шульте">
        <div class="schulte-hud-item">
            Ищите: <span class="schulte-next-badge" data-schulte-next>1</span>
        </div>
        <div class="schulte-hud-item">
            Найдено: <strong data-schulte-progress>0 / 36</strong>
        </div>
        <div class="schulte-hud-item">
            Время: <strong data-schulte-timer>00:00.0</strong>
        </div>
        <div class="schulte-hud-item">
            Ошибок: <strong class="schulte-errors" data-schulte-errors>0</strong>
        </div>
    </div>

    <table class="table table-bordered schulte-table" role="grid" aria-label="Таблица Шульте 6 на 6">
        @for($row = 0; $row < 6; $row++)
            <tr>
                @for($col = 0; $col < 6; $col++)
                    @php
                        $cellValue = $schulteCells[$cellIdx] ?? ($cellIdx + 1);
                        $cellIdx++;
                    @endphp
                    <td>
                        <a href="#"
                           class="schulte-cell"
                           data-value="{{ $cellValue }}"
                           aria-label="Число {{ $cellValue }}">
                            <div class="text-center schulte-cell-inner">{{ $cellValue }}</div>
                        </a>
                    </td>
                @endfor
            </tr>
        @endfor
    </table>

    <div class="schulte-status d-none" data-schulte-status role="status" aria-live="polite"></div>
</div>
