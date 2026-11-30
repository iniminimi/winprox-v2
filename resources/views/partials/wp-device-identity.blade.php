<p class="wp-issue-card-meta">
    {{ __('screen.linked.serial') }}:
    <strong>{{ ($serial ?? null) ?: '—' }}</strong>
</p>
<p class="wp-issue-card-meta">
    {{ __('screen.linked.mac') }}:
    <strong>{{ isset($mac) && $mac !== null && $mac !== '' ? \App\Support\Ops\HardwareMac::formatForDisplay($mac) : '—' }}</strong>
</p>
