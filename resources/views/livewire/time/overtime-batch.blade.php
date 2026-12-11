<div class="wp-overtime-batch">
    @if ($canManage)
        <button type="button" class="btn btn--surface btn--sm" wire:click="openBatch">{{ __('time.balance.batch.open') }}</button>
    @endif

    @if ($open && $canManage)
        <x-wp-modal closeMethod="closeBatch">
            <form wire:submit.prevent="save" class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 class="wp-h2">{{ __('time.balance.batch.title') }}</h2>
                    <x-wp-modal-close wire:click="closeBatch" />
                </div>
                <p class="wp-muted">{{ __('time.balance.batch.help') }}</p>

                @if ($notice)
                    <p class="wp-flash wp-flash--success">{{ $notice }}</p>
                @endif
                @error('batch') <p class="wp-flash wp-flash--danger">{{ $message }}</p> @enderror

                <div class="wp-form-grid-2">
                    <div class="wp-field">
                        <label class="wp-label" for="batch-location">{{ __('time.balance.batch.location') }}</label>
                        <select id="batch-location" class="wp-select" wire:model.live="location">
                            <option value="">{{ __('time.balance.batch.choose_location') }}</option>
                            @foreach ($locations as $loc)
                                <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                            @endforeach
                            <option value="{{ \App\Livewire\Time\OvertimeBatch::EVERYWHERE }}">{{ __('time.balance.batch.everywhere') }}</option>
                        </select>
                    </div>
                    <div class="wp-field">
                        <label class="wp-label" for="batch-reason">{{ __('time.balance.reason') }}</label>
                        <select id="batch-reason" class="wp-select" wire:model.live="reason">
                            @foreach ($reasons as $option)
                                <option value="{{ $option->value }}">{{ __('time.balance.reasons.'.$option->value) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="wp-form-grid-2">
                    <div class="wp-field">
                        <label class="wp-label" for="batch-date">{{ __('time.balance.date') }}</label>
                        <input id="batch-date" type="date" class="wp-input" wire:model.live="date">
                    </div>
                    <div class="wp-field">
                        <label class="wp-label" for="batch-description">{{ __('time.balance.description') }}</label>
                        <input id="batch-description" type="text" class="wp-input" maxlength="{{ $descriptionMax }}" wire:model="description">
                    </div>
                </div>
                <p class="wp-muted">{{ __('time.balance.date_help') }}</p>

                @if ($location !== '')
                    @if ($candidates === [])
                        <p class="wp-muted">{{ __('time.balance.batch.empty') }}</p>
                    @else
                        <div class="wp-cluster wp-cluster--wrap">
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="selectAll">{{ __('time.balance.batch.select_all') }}</button>
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="setZero">{{ __('time.balance.batch.set_zero') }}</button>
                            <span class="wp-overtime-batch__cap">
                                <label class="wp-filter-inline-label" for="batch-cap">{{ __('time.balance.batch.cap') }}</label>
                                <input id="batch-cap" type="text" class="wp-input wp-input--auto wp-overtime-batch__amount" wire:model="cap" placeholder="30:00">
                                <button type="button" class="btn btn--ghost btn--sm" wire:click="applyCap">{{ __('time.balance.batch.apply_cap') }}</button>
                            </span>
                        </div>
                        @error('cap') <p class="wp-error">{{ $message }}</p> @enderror

                        <div class="wp-overtime-table-wrap">
                            <table class="wp-overtime-table">
                                <thead>
                                    <tr>
                                        <th>{{ __('time.overtime.worker') }}</th>
                                        <th>{{ __('time.balance.batch.current') }}</th>
                                        <th>{{ __('time.balance.batch.new') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($candidates as $row)
                                        @php($workerId = (int) $row['worker']->id)
                                        <tr wire:key="batch-row-{{ $workerId }}">
                                            <td>
                                                <label class="wp-cluster">
                                                    <input type="checkbox" wire:model.live="checked.{{ $workerId }}" @disabled($row['problem'] !== null)>
                                                    <span>{{ $row['worker']->displayName() }}</span>
                                                </label>
                                                @if ($row['problem'])
                                                    <p class="wp-muted">{{ __('time.balance.errors.'.$row['problem']) }}</p>
                                                @endif
                                            </td>
                                            <td @class(['wp-overtime-table__negative' => $row['current'] < 0])>
                                                {{ \App\Support\Time\WorkDurationFormatter::signed($row['current']) }}
                                            </td>
                                            <td>
                                                @if ($row['problem'] === null)
                                                    <input type="text" class="wp-input wp-input--auto wp-overtime-batch__amount" wire:model="amounts.{{ $workerId }}" placeholder="0:00" aria-label="{{ __('time.balance.batch.new') }}">
                                                    @error('amounts.'.$workerId) <p class="wp-error">{{ $message }}</p> @enderror
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="wp-cluster wp-cluster--wrap">
                            <button type="submit" class="btn btn--primary" @disabled($checkedCount === 0)>{{ trans_choice('time.balance.batch.save', $checkedCount, ['count' => $checkedCount]) }}</button>
                            <button type="button" class="btn btn--ghost" wire:click="closeBatch">{{ __('common.button.cancel') }}</button>
                        </div>
                    @endif
                @endif

                @if ($batches !== [])
                    <div class="wp-stack-tight">
                        <h3 class="wp-section-title">{{ __('time.balance.batch.recent') }}</h3>
                        <ul class="wp-list">
                            @foreach ($batches as $batch)
                                <li wire:key="batch-{{ $batch['batch_id'] }}">
                                    <strong>{{ \Carbon\Carbon::parse($batch['date'])->format('d-m-Y') }}</strong>
                                    · {{ __('time.balance.reasons.'.$batch['reason']) }}
                                    · {{ trans_choice('time.balance.batch.people', $batch['count'], ['count' => $batch['count']]) }}
                                    @if ($batch['created_by'])
                                        <span class="wp-muted">· {{ $batch['created_by'] }}</span>
                                    @endif
                                    <button type="button" class="btn btn--ghost btn--sm" wire:click="undo('{{ $batch['batch_id'] }}')" wire:confirm="{{ __('time.balance.batch.undo_confirm', ['count' => $batch['count']]) }}">{{ __('time.balance.batch.undo') }}</button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </form>
        </x-wp-modal>
    @endif
</div>
