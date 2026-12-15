{{-- Berichten: kies een contact (gsm-portaal en beheer). Eén alfabetische lijst,
     uitvoerders en backoffice door elkaar. Parameters: $contacts (workers, users), $openMethod. --}}
@php
    $people = $contacts['workers']
        ->map(fn ($w) => ['key' => 'worker:'.$w->id, 'name' => $w->displayName()])
        ->merge($contacts['users']->map(fn ($u) => ['key' => 'user:'.$u->id, 'name' => (string) $u->name]))
        ->sortBy(fn ($p) => mb_strtolower($p['name']))
        ->values();
@endphp
<div class="wp-stack" wire:key="messages-contacts" x-data="{ q: '' }">
    <label class="wp-field">
        <span class="wp-label">{{ __('portal.messages.search') }}</span>
        <input type="search" class="wp-input" x-model="q" autocomplete="off">
    </label>
    @if ($people->isNotEmpty())
        <div class="wp-list">
            @foreach ($people as $person)
                <button
                    type="button"
                    class="wp-tile"
                    wire:click="{{ $openMethod }}('{{ $person['key'] }}')"
                    wire:key="contact-{{ $person['key'] }}"
                    data-name="{{ mb_strtolower($person['name']) }}"
                    x-show="q === '' || $el.dataset.name.includes(q.toLowerCase())"
                >
                    <span class="wp-tile-title">{{ $person['name'] }}</span>
                </button>
            @endforeach
        </div>
    @else
        <div class="wp-card wp-card-pad"><p class="wp-muted">{{ __('portal.messages.no_contacts') }}</p></div>
    @endif
</div>
