{{-- Eén regel van een overurenopbouw (dag of maand): gewerkt, gepland, recup, verschil en lopend saldo. --}}
<tr wire:key="{{ $key }}">
    <td>
        {{ $label }}
        @if (! empty($note))
            <span class="wp-overtime-table__since">{{ $note }}</span>
        @endif
    </td>
    <td>{{ $line['worked'] !== 0 ? \App\Support\Time\WorkDurationFormatter::signed($line['worked']) : '' }}</td>
    <td>{{ $line['planned'] !== 0 ? \App\Support\Time\WorkDurationFormatter::signed($line['planned']) : '' }}</td>
    <td>{{ $line['recup'] !== 0 ? \App\Support\Time\WorkDurationFormatter::signed($line['recup']) : '' }}</td>
    <td @class(['wp-overtime-table__negative' => $line['net'] < 0])>{{ \App\Support\Time\WorkDurationFormatter::signed($line['net']) }}</td>
    <td @class(['wp-overtime-table__total', 'wp-overtime-table__negative' => $line['balance'] < 0])>{{ \App\Support\Time\WorkDurationFormatter::signed($line['balance']) }}</td>
</tr>
