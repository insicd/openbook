@if ($actor?->manually_approves_followers)
    <span class="ob-badge">{{ __('openbook.profile.protected') }}</span>
@endif
@php
    $viewerActor = auth()->user()?->actor;
@endphp
@if ($viewerActor && $actor && app(\App\Application\Services\ActorBlocks::class)->state($viewerActor, $actor)['blocking'])
    <span class="ob-badge">{{ __('openbook.blocks.badge') }}</span>
@endif
