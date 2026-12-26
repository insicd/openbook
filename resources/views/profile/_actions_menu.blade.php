@php
    $actor = $actor ?? null;
    $autoAnnounce = $autoAnnounce ?? false;
    $showAutoAnnounce = (bool) ($showAutoAnnounce ?? false);
    $shareUrl = null;
    $viewerActor = auth()->user()?->actor;
    $collectionManager = app(\App\Application\Services\CollectionManager::class);
    $canBlock = $viewerActor && $actor?->supportsPersonalBlocks() && ! $actor->isDeleted() && ! $viewerActor->is($actor);
    $relation = $canBlock ? app(\App\Application\Services\ActorBlocks::class)->state($viewerActor, $actor) : null;
    $profileAvailable = ! \App\Application\Services\ActorBlocks::between($viewerActor, $actor) && $viewerActor !== null && $actor?->hasShareableProfile();
    $showShareToUser = $profileAvailable && auth()->user()->can('createContent');
    $savedInCollection = $profileAvailable && $collectionManager->hasSavedActor($viewerActor, $actor);

    if ($showShareToUser) {
        $shareUrl = $actor->isLocal() && $actor->user
            ? route('profiles.share_to_user', $actor->user)
            : route('actors.share_to_user', $actor);
    }
@endphp

@if ($actor && ($showAutoAnnounce || $profileAvailable || $canBlock))
    <details class="ob-post__menu ob-profile-toolbar__menu">
        <summary
            class="ob-icon-btn{{ $autoAnnounce ? ' ob-icon-btn--active' : '' }}"
            aria-label="{{ __('openbook.profile.actions_menu') }}"
            title="{{ __('openbook.profile.actions_menu') }}"
        >
            <x-icon name="more-vertical" />
        </summary>
        <div class="ob-post__menu-panel">
            <div role="menu" data-profile-actions>
                @if ($canBlock)
                    @include('profile._block', ['blocking' => $relation['blocking'], 'menu' => true])
                @endif
                @if ($showAutoAnnounce)
                    @if ($autoAnnounce)
                        <form method="POST" action="{{ route('actors.auto_announce.destroy', $actor) }}">
                            @csrf
                            @method('DELETE')
                            <button
                                type="submit"
                                class="ob-post__menu-item"
                                role="menuitem"
                                data-confirm-title="{{ __('openbook.follow.auto_announce_disable') }}"
                                data-confirm-body="{{ __('openbook.follow.auto_announce_disable_help') }}"
                                data-confirm-submit="{{ __('openbook.follow.auto_announce_disable_confirm') }}"
                            >
                                <x-icon name="check" />
                                {{ __('openbook.follow.auto_announce_disable') }}
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('actors.auto_announce', $actor) }}">
                            @csrf
                            <button
                                type="submit"
                                class="ob-post__menu-item"
                                role="menuitem"
                                data-confirm-title="{{ __('openbook.follow.auto_announce_enable') }}"
                                data-confirm-body="{{ __('openbook.follow.auto_announce_help') }}"
                                data-confirm-submit="{{ __('openbook.follow.auto_announce_enable_confirm') }}"
                            >
                                <x-icon name="share" />
                                {{ __('openbook.follow.auto_announce_enable') }}
                            </button>
                        </form>
                    @endif
                @endif
                @if ($showShareToUser)
                    <a
                        href="{{ $shareUrl }}"
                        class="ob-post__menu-item"
                        role="menuitem"
                        aria-label="{{ __('openbook.messages.share_profile_aria') }}"
                        data-confirm-title="{{ __('openbook.messages.share_title') }}"
                        data-confirm-body="{{ __('openbook.messages.share_profile_intro') }}"
                        data-confirm-submit="{{ __('openbook.profile.actions_continue') }}"
                    >
                        <x-icon name="forward" />
                        {{ __('openbook.actions.announce_share_user') }}
                    </a>
                @endif
                @if ($profileAvailable)
                    <a href="{{ route('collections.actors.picker', $actor) }}" class="ob-post__menu-item" role="menuitem" data-profile-collection-link>
                        <x-icon name="bookmark" :class="$savedInCollection ? 'ob-profile-collection-icon ob-post__action--active' : ''" />
                        {{ __('openbook.collections.add_actor') }}
                        @if ($savedInCollection)
                            <span class="sr-only">{{ __('openbook.collections.actor_bookmarked') }}</span>
                        @endif
                    </a>
                @endif
            </div>
            @if ($profileAvailable)
                <div data-profile-collection-picker hidden>
                    <button type="button" class="ob-post__menu-item" data-profile-collection-back>
                        <x-icon name="arrow-left" />
                        {{ __('openbook.collections.back_to_actions') }}
                    </button>
                    <div data-collection-options></div>
                </div>
            @endif
        </div>
    </details>
@endif
