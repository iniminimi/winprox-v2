{{-- PDF-maandblad teamrooster (dompdf). CSS komt uit resources/pdf/team-sheet.css:
     dompdf laadt geen Vite-bundel, net als e-mails. --}}
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('time.portal.team_schedule.title') }} · {{ $locationName }} · {{ $sheet->monthLabel }}</title>
    <style>{!! $css !!}</style>
</head>
<body>
    <p class="sheet-title">{{ $sheet->monthLabel }} <span>· {{ $locationName }}</span></p>

    @if ($sheet->rows === [])
        <p class="empty">{{ __('time.portal.team_schedule.sheet_empty') }}</p>
    @else
        @php
            // dompdf verdeelt kolommen anders gelijk: breedtes expliciet op de kopcellen.
            $nameWidth = 11;
            $dayWidth = round((100 - $nameWidth) / max(1, count($sheet->dates)), 3);
        @endphp
        <table class="sheet">
            <thead>
                <tr>
                    <th style="width: {{ $nameWidth }}%"></th>
                    @foreach ($sheet->dates as $index => $date)
                        <th style="width: {{ $dayWidth }}%">{{ $sheet->dayNumbers[$index] ?? '' }}<br>{{ $sheet->dayLabels[$index] ?? '' }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($sheet->rows as $row)
                    @if ($row['type'] === 'section')
                        <tr class="section">
                            <td colspan="{{ count($sheet->dates) + 1 }}">{{ $row['label'] }}</td>
                        </tr>
                    @else
                        <tr>
                            <th>{{ $row['name'] }}</th>
                            @foreach ($sheet->dates as $date)
                                @php
                                    $cell = $sheet->cells[$row['worker_id'].':'.$date] ?? null;
                                @endphp
                                <td @class([
                                    'cell',
                                    'multi' => $cell !== null && $cell['multi'],
                                    'absent' => $cell !== null && $cell['absent'],
                                    'color-'.($cell['color'] ?? 'none') => $cell !== null && ($cell['color'] ?? 'none') !== 'none',
                                ])>{{ $cell['display'] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>

        <div class="legend">
            <p class="sheet-title">{{ __('time.portal.team_schedule.legend') }}</p>
            <p class="legend-item"><span class="swatch absent"></span>{{ __('time.portal.team_schedule.absent') }}</p>
            @foreach ($sheet->legend as $type)
                <p class="legend-item">
                    <span @class(['swatch', 'color-'.$type['color'] => $type['color'] !== 'none'])></span><strong>{{ $type['code'] }}</strong>
                    @if ($type['hours'] !== '')
                        {{ $type['hours'] }}
                    @endif
                </p>
            @endforeach
        </div>
    @endif
</body>
</html>
