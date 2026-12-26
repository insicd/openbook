@php
    $isSelf = $viewerActor && $viewerActor->id === $rowActor->id;
    $status = $statusMap[$rowActor->id] ?? null;
@endphp
<div class="ob-suggestion">
    <a href="{{ $rowActor->profileUrl() }}" class="ob-mini-profile__link">
        <x-avatar :actor="$rowActor" style="width:40px;height:40px" />
        <div>
            <div class="ob-post__author">{!! $rowActor->displayNameHtml() !!}</div>
            <div class="ob-post__handle">{{ '@'.$rowActor->handle() }}</div>
        </div>
    </a>

    @auth
        @unless ($isSelf || \App\Application\Services\ActorBlocks::between($viewerActor, $rowActor))
            @if ($status['following'] ?? false)
                <form method="POST" action="{{ route('actors.unfollow', $rowActor) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.follow.unfollow') }}</button>
                </form>
            @elseif ($status['pending'] ?? false)
                <form method="POST" action="{{ route('actors.unfollow', $rowActor) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.follow.cancel_request') }}</button>
                </form>
            @elseif (! $rowActor->isRemotelySuspended())
                <form method="POST" action="{{ route('actors.follow', $rowActor) }}">
                    @csrf
                    <button type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.follow.follow') }}</button>
                </form>
            @endif
        @endunless
    @endauth
</div>
