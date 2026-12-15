<p>{{ __('mail.measurement_archive.'.$kind.'_intro', ['tenant' => $tenantName, 'from' => $from, 'to' => $to, 'date' => $lastDay]) }}</p>

<p>{{ __('mail.measurement_archive.deleted_after', ['date' => $lastDay]) }}</p>

@if($superuser)
    <p>{{ __('mail.measurement_archive.superuser_note', ['tenant' => $tenantName]) }}</p>
@endif

<p style="text-align: center; margin-top: 24px;">
    <a href="{{ $url }}" style="display: inline-block; background-color: #059669; color: #ffffff; text-decoration: none; padding: 10px 20px; border-radius: 6px; font-weight: 600; font-size: 14px;">
        {{ $superuser ? __('mail.measurement_archive.open_tenants') : __('mail.measurement_archive.open_subscription') }}
    </a>
</p>

<p style="font-size: 13px; color: #64748b; text-align: center; margin-top: 16px;">
    {{ __('mail.measurement_archive.link_fallback') }}<br>
    <a href="{{ $url }}" style="color: #059669; word-break: break-all;">{{ $url }}</a>
</p>
