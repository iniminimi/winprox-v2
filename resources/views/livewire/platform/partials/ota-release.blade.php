{{-- Eén versie in Updates op afstand (bovenaan of onder Oude flashes). Goedkeuren of afwijzen alleen bij wacht op goedkeuring. --}}
<div class="wp-list-row" wire:key="ota-release-{{ $release->id }}">
    <div class="wp-grow wp-stack-tight">
        <p class="wp-text-body"><strong>{{ $release->variant->label() }} {{ $release->version }}</strong>
            <span class="wp-pill {{ $release->status->pillClass() }}">{{ __('ops.ota.release_status.'.$release->status->value) }}</span></p>
        <p class="wp-muted wp-text-sm">{{ __('ops.ota.release_meta', ['size' => number_format($release->size / 1024, 0, ',', '.'), 'date' => $release->created_at?->timezone($tz)->format('d/m/Y H:i'), 'by' => $release->creator?->name ?? '—']) }}</p>
        <p class="wp-text-sm"><strong>{{ __('ops.ota.changes') }}</strong><br>{!! nl2br(e($release->description ?: '—')) !!}</p>
        <p class="wp-muted wp-text-sm">{{ __('ops.ota.release_evidence', ['evidence' => $release->test_evidence ?: '—']) }}</p>
        @if ($release->reviewed_at)
            <p class="wp-muted wp-text-sm">{{ __('ops.ota.reviewed_'.$release->status->value, ['date' => $release->reviewed_at->timezone($tz)->format('d/m/Y H:i'), 'by' => $release->reviewer?->name ?? '—']) }}</p>
        @endif
        @if ($release->rejected_reason)
            <p class="wp-muted wp-text-sm">{{ __('ops.ota.rejected_reason', ['reason' => $release->rejected_reason]) }}</p>
        @endif

        @if ($reviewId === $release->id)
            <div class="wp-card wp-card-pad wp-stack">
                <fieldset class="wp-stack-tight">
                    <legend class="wp-label">{{ __('ops.ota.approve_when') }}</legend>
                    @foreach (\App\Enums\FirmwareRolloutMode::approvalModes() as $option)
                        <label class="wp-check">
                            <input type="radio" name="ota-mode" value="{{ $option->value }}" wire:model.live="mode">
                            <span>{{ __('ops.ota.mode.'.$option->value, ['from' => config('ota.window.from'), 'until' => config('ota.window.until')]) }}</span>
                        </label>
                    @endforeach
                    @error('mode') <p class="wp-error">{{ $message }}</p> @enderror
                </fieldset>
                @if ($mode === \App\Enums\FirmwareRolloutMode::Scheduled->value)
                    <div class="wp-cluster wp-cluster--wrap">
                        <div>
                            <label class="wp-label" for="ota-date">{{ __('ops.ota.approve_date') }}</label>
                            <input id="ota-date" type="date" class="wp-input wp-input--auto" wire:model="date">
                            @error('date') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="wp-label" for="ota-time">{{ __('ops.ota.approve_time') }}</label>
                            <input id="ota-time" type="time" class="wp-input wp-input--auto" wire:model="time">
                            @error('time') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endif
                <p class="wp-muted wp-text-sm">{{ __('ops.ota.approve_phases', ['size' => $batchSize]) }}</p>
                <div class="wp-cluster wp-cluster--wrap">
                    <button type="button" class="btn btn--primary btn--sm" wire:click="approve">{{ __('ops.ota.approve') }}</button>
                    <button type="button" class="btn btn--ghost btn--sm" wire:click="closeReview">{{ __('common.button.cancel') }}</button>
                </div>
                <div class="wp-stack-tight">
                    <label class="wp-label" for="ota-reason">{{ __('ops.ota.reject_reason') }}</label>
                    <textarea id="ota-reason" rows="2" class="wp-input wp-textarea" wire:model="reason" maxlength="500"></textarea>
                    @error('reason') <p class="wp-error">{{ $message }}</p> @enderror
                    <div>
                        <button type="button" class="btn btn--danger btn--sm" wire:click="reject">{{ __('ops.ota.reject') }}</button>
                    </div>
                </div>
            </div>
        @endif
    </div>
    @if ($release->isPending() && $reviewId !== $release->id)
        <button type="button" class="btn btn--primary btn--sm" wire:click="openReview({{ $release->id }})">{{ __('ops.ota.review') }}</button>
    @endif
</div>
