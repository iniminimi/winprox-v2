{{-- Berichten: kies een contact (gsm-portaal en beheer). Parameters: $contacts (workers, users), $openMethod. --}}
<div class="wp-stack" x-data="{ q: '' }">
    <label class="wp-field">
        <span class="wp-label">{{ __('portal.messages.search') }}</span>
        <input type="search" class="wp-input" x-model="q" autocomplete="off">
    </label>
    @foreach (['workers' => 'portal.messages.colleagues', 'users' => 'portal.messages.backoffice'] as $group => $label)
        @if ($contacts[$group]->isNotEmpty())
            <h2 class="wp-subhead">{{ __($label) }}</h2>
            <div class="wp-list">
                @foreach ($contacts[$group] as $person)
                    @php
                        $key = ($group === 'workers' ? 'worker:' : 'user:').$person->id;
                        $name = $group === 'workers' ? $person->displayName() : $person->name;
                    @endphp
                    <button
                        type="button"
                        class="wp-tile"
                        wire:click="{{ $openMethod }}('{{ $key }}')"
                        wire:key="contact-{{ $key }}"
                        data-name="{{ mb_strtolower($name) }}"
                        x-show="q === '' || $el.dataset.name.includes(q.toLowerCase())"
                    >
                        <span class="wp-tile-title">{{ $name }}</span>
                    </button>
                @endforeach
            </div>
        @endif
    @endforeach
    @if ($contacts['workers']->isEmpty() && $contacts['users']->isEmpty())
        <div class="wp-card wp-card-pad"><p class="wp-muted">{{ __('portal.messages.no_contacts') }}</p></div>
    @endif
</div>
