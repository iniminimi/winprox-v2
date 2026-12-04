{{-- Draaiende versie (commit + datum) uit pull-deploy.sh; lokaal leeg. --}}
@php($deployedVersion = \App\Support\Deploy\DeployedVersion::label())
@if ($deployedVersion !== null)
    <p class="wp-deployed-version">{{ $deployedVersion }}</p>
@endif
