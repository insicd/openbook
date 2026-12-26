<div class="ob-suggestion">
    <a href="{{ $rowActor->profileUrl() }}" class="ob-mini-profile__link">
        <x-avatar :actor="$rowActor" style="width:40px;height:40px" />
        <div>
            <div class="ob-post__author">{!! $rowActor->displayNameHtml() !!}</div>
            <div class="ob-post__handle">{{ '@'.$rowActor->handle() }}</div>
        </div>
    </a>
    @if (($followStatus ?? null) === \App\Domain\SocialGraph\Follow::STATUS_ACCEPTED)
        <button type="button" class="ob-btn ob-btn--ghost ob-btn--small" disabled>{{ __('openbook.follow.already_following') }}</button>
    @elseif (($followStatus ?? null) === \App\Domain\SocialGraph\Follow::STATUS_PENDING)
        <button type="button" class="ob-btn ob-btn--ghost ob-btn--small" disabled>{{ __('openbook.follow.requested') }}</button>
    @elseif (auth()->guest())
        <a href="{{ route('login') }}" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.follow.follow') }}</a>
    @elseif (auth()->user()->actor?->id !== $rowActor->id && ! \App\Application\Services\ActorBlocks::between(auth()->user()->actor, $rowActor))
        <form method="POST" action="{{ route('actors.follow', $rowActor) }}">
            @csrf
            <button @disabled($rowActor->isRemotelySuspended()) type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.follow.follow') }}</button>
        </form>
    @endif
</div>
