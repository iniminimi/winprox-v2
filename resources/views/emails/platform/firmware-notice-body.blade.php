@if($kind === 'release')
    <p>{{ __('mail.firmware.release_intro', ['release' => $release]) }}</p>

    @if(filled($changes))
        <p>
            <strong>{{ __('mail.firmware.field_changes') }}</strong><br>
            {!! nl2br(e($changes)) !!}
        </p>
    @endif

    @if(filled($evidence))
        <p>
            <strong>{{ __('mail.firmware.field_evidence') }}</strong><br>
            {{ $evidence }}
        </p>
    @endif

    <p>{{ __('mail.firmware.release_next') }}</p>
@else
    <p>{{ __('mail.firmware.stopped_intro', ['release' => $release]) }}</p>

    @if(filled($reason))
        <p>
            <strong>{{ __('mail.firmware.field_reason') }}</strong><br>
            {{ $reason }}
        </p>
    @endif

    <p>{{ __('mail.firmware.stopped_next') }}</p>
@endif

<p style="text-align: center; margin-top: 24px;">
    <a href="{{ $url }}" style="display: inline-block; background-color: #059669; color: #ffffff; text-decoration: none; padding: 10px 20px; border-radius: 6px; font-weight: 600; font-size: 14px;">
        {{ __('mail.firmware.open_devices') }}
    </a>
</p>

<p style="font-size: 13px; color: #64748b; text-align: center; margin-top: 16px;">
    {{ __('mail.firmware.link_fallback') }}<br>
    <a href="{{ $url }}" style="color: #059669; word-break: break-all;">{{ $url }}</a>
</p>
