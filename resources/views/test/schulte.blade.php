@push('javascript')
    var current_element = 1;

    $('.schulte-cell').click(function(event) {
        event.preventDefault();

        if ($(this).hasClass('is-completed')) {
            return;
        }

        var error_element = $('.schulte-errors');
        var total_cells = $('.schulte-cell').filter(function() {
            return $.trim($(this).text()) !== '';
        }).length;

        if ($(this).data('value') != current_element) {
            var nextErrors = parseInt(error_element.text(), 10) + 1;
            error_element.text(nextErrors);
            $('.schulte-errors-input').val(nextErrors);
        } else {
            $(this).addClass('is-completed');
            $(this).find('div').css('background-color', '#C9F2B8');
            current_element++;
            if (total_cells > 0 && current_element > total_cells) {
                $('.schulte-answer-input').val('completed');
                document.dispatchEvent(new CustomEvent('test:schulte-completed'));
            }
        }
    });
@endpush


@php
    $schulteCells = array_values(
        is_array($model->data['schulte'] ?? null) ? $model->data['schulte'] : []
    );
    $totalSchulteCells = count($schulteCells);
    if ($totalSchulteCells === 40) {
        $schulteCols = 8;
    } elseif ($totalSchulteCells > 0 && $totalSchulteCells <= 25 && (int) sqrt($totalSchulteCells) * (int) sqrt($totalSchulteCells) === $totalSchulteCells) {
        $schulteCols = (int) sqrt($totalSchulteCells);
    } elseif ($totalSchulteCells === 36) {
        $schulteCols = 6;
    } else {
        $schulteCols = $totalSchulteCells > 0 ? (int) ceil(sqrt($totalSchulteCells)) : 6;
    }
    $schulteRows = array_chunk($schulteCells, max(1, $schulteCols));
@endphp
<input type="hidden" name="answer" class="schulte-answer-input" value="">
<input type="hidden" name="schulte_errors" class="schulte-errors-input" value="0">
<div class="row">
    <div class="col-12 col-lg-8">
        <div class="table-responsive">
            <table class="table table-bordered schulte-table">
                @foreach($schulteRows as $row)
                    <tr>
                        @foreach($row as $cellValue)
                            <td style="padding:0px;">
                                <a href="#" class="schulte-cell" data-value="{{ $cellValue }}">
                                    <div class="text-center" style="padding:0px;color:black;font-size: 1.875rem;font-weight: bold">
                                        {{ $cellValue }}
                                    </div>
                                </a>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    </div>
</div>

<h1>Ошибок <span class="schulte-errors">0</span></h1>
