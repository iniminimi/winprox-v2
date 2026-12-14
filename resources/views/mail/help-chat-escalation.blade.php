@if ($user)
{{ __('help.mail.escalation_body', [
    'user' => $user->name,
    'email' => $user->email,
    'tenant' => $tenantName ?? $user->tenant?->name ?? '—',
    'question' => $question,
    'reply' => $assistantReply ?? '—',
]) }}
@else
{{ __('help.mail.escalation_body_portal', [
    'clock_point' => $clockPointName ?? '—',
    'tenant' => $tenantName ?? '—',
    'question' => $question,
    'reply' => $assistantReply ?? '—',
]) }}
@endif
