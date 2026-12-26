@extends('layouts.app')

@php
    $displayName = $profileActor->displayNameForText();
    $handle = '@'.$profileActor->handle();
    $isGroup = $profileActor->isGroup();
    $isFeed = $profileActor->isFeed();
    $feedSource = $isFeed ? $profileActor->feedSource : null;
@endphp

@section('title', $displayName.' ('.$handle.') - '.config('app.name'))

@push('head')
    <script src="{{ \App\Support\Assets::url('assets/js/profile-remote-info.js') }}" defer></script>
@endpush

@section('content')
    @if ($isFeed)
        <div class="ob-alert ob-alert--info" role="note">
            {{ __('openbook.actors.feed_notice') }}
        </div>
    @endif

    <article class="ob-card ob-profile-card">
            <div class="ob-profile-cover" @if ($profileActor->coverUrl()) style="background-image:url('{{ $profileActor->coverUrl() }}');background-size:cover;background-position:center" @endif></div>
        <div class="ob-profile-header">
            <x-profile-avatar :src="$profileActor->avatarUrl()" :name="$displayName" />

            <div class="ob-profile-heading">
                <h1 class="ob-profile-name">{!! $profileActor->displayNameHtml() !!}</h1>
                @unless ($isFeed)
                    <details class="ob-profile-remote" data-profile-remote>
                        <summary class="ob-icon-btn" aria-label="{{ __('openbook.actors.remote_label') }}" aria-describedby="profile-remote-notice">
                            <x-icon name="globe" />
                        </summary>
                        <div id="profile-remote-notice" class="ob-profile-remote__notice ob-alert ob-alert--info" role="note">
                            {{ __($isGroup ? 'openbook.actors.remote_group_notice' : 'openbook.actors.remote_notice') }}
                        </div>
                    </details>
                @endunless
            </div>
            <div class="ob-profile-meta">
                <p class="ob-profile-handle">{{ $isGroup ? '!'.$profileActor->handle() : $handle }}</p>
                @if ($profileActor->published_at)
                    <p class="ob-field__help ob-profile-joined">
                        {{ __('openbook.profile.joined_on', ['date' => app(\App\Support\UserDate::class)->format($profileActor->published_at, 'd F Y')]) }}
                    </p>
                @endif
            </div>

            @if ($profileActor->movedTo !== null)
                <div class="ob-alert ob-alert--info ob-profile-moved" role="note">
                    {{ __('openbook.actors.moved_notice') }}
                    <a href="{{ $profileActor->movedTo->profileUrl() }}">{{ '@'.$profileActor->movedTo->handle() }}</a>
                </div>
            @endif

            @if ($profileActor->memorial)
                <span class="ob-badge">{{ __('openbook.profile.memorial_badge') }}</span>
            @endif

            @if ($isFeed)
                <span class="ob-badge">{{ __('openbook.actors.feed_badge') }}</span>
            @elseif ($isGroup)
                <span class="ob-badge">{{ __('openbook.communities.remote_badge') }}</span>
            @elseif ($profileActor->isApplication())
                <span class="ob-badge">{{ __('openbook.actors.application_badge') }}</span>
            @endif

            @include('profile._account_badges', ['actor' => $profileActor])

            @if (($activeTab ?? 'posts') === 'posts' && $profileActor->summary)
                <div class="ob-profile-bio">{{ \App\Domain\Posts\PostBodyRenderer::render(\App\Federation\Inbox\RemoteContentSanitizer::toPlainText($profileActor->summary), $profileActor->custom_emojis) }}</div>
            @endif

            @if (($activeTab ?? 'posts') === 'posts' && ! empty($profileActor->links))
                <dl class="ob-profile-fields" aria-label="{{ __('openbook.profile.additional_fields') }}">
                    @foreach ($profileActor->links as $field)
                        <div class="ob-profile-fields__row">
                            <dt>{{ \App\Domain\Posts\PostBodyRenderer::renderInlineCustomEmojis($field['label'], $profileActor->custom_emojis) }}</dt>
                            <dd>{{ \App\Domain\Posts\PostBodyRenderer::render($field['value'], $profileActor->custom_emojis) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            @if ($feedSource)
                <p class="ob-field__help">
                    @if ($feedSource->site_url)
                        <a href="{{ $feedSource->site_url }}" rel="noopener noreferrer" target="_blank">{{ __('openbook.actors.feed_website') }}</a>
                        ·
                    @endif
                    <a href="{{ $feedSource->feed_url }}" rel="noopener noreferrer" target="_blank">{{ __('openbook.actors.feed_source') }}</a>
                </p>
            @endif

            @if ($profileActor->isRemotelySuspended())
                <div class="ob-alert" role="status">{{ __('openbook.profile.remote_suspended_notice') }}</div>
            @endif

            <div class="ob-profile-toolbar">
                <div class="ob-profile-stats">
                    <a href="{{ route('actors.followers', $profileActor) }}"><strong>{{ \App\Support\CompactNumber::format((int) $followersCount) }}</strong><span>{{ $isGroup ? __('openbook.communities.members') : __('openbook.profile.followers') }}</span></a>
                    @unless ($isGroup || $isFeed)
                        <a href="{{ route('actors.following', $profileActor) }}"><strong>{{ \App\Support\CompactNumber::format((int) $followingCount) }}</strong><span>{{ __('openbook.profile.following') }}</span></a>
                    @endunless
                </div>

                <div class="ob-profile-toolbar__actions">
                    @if (auth()->check())
                        @unless (\App\Application\Services\ActorBlocks::between(auth()->user()->actor, $profileActor))
                        @if ($isFollowing)
                            <form method="POST" action="{{ route('actors.unfollow', $profileActor) }}" class="ob-profile-toolbar__form">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ $isGroup ? __('openbook.communities.leave') : __('openbook.follow.unfollow') }}</button>
                            </form>
                            @if ($isGroup && ! $profileActor->isRemotelySuspended())
                                @if ($notify ?? false)
                                    <form method="POST" action="{{ route('actors.notify.destroy', $profileActor) }}" class="ob-profile-toolbar__form">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="ob-icon-btn ob-icon-btn--active"
                                            aria-label="{{ __('openbook.follow.notify_disable_aria') }}"
                                            title="{{ __('openbook.follow.notify_disable') }}">
                                            <x-icon name="bell" />
                                        </button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('actors.notify', $profileActor) }}" class="ob-profile-toolbar__form">
                                        @csrf
                                        <button type="submit" class="ob-icon-btn"
                                            aria-label="{{ __('openbook.follow.notify_enable_aria') }}"
                                            title="{{ __('openbook.follow.notify_enable') }}">
                                            <x-icon name="bell" />
                                        </button>
                                    </form>
                                @endif
                            @endif
                        @elseif ($hasPendingRequest)
                            <form method="POST" action="{{ route('actors.unfollow', $profileActor) }}" class="ob-profile-toolbar__form">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ $isGroup ? __('openbook.communities.pending') : __('openbook.follow.cancel_request') }}</button>
                            </form>
                        @elseif (! $profileActor->isRemotelySuspended())
                            <form method="POST" action="{{ route('actors.follow', $profileActor) }}" class="ob-profile-toolbar__form">
                                @csrf
                                <button type="submit" class="ob-btn ob-btn--primary ob-btn--small">{{ $isGroup ? __('openbook.communities.join') : __('openbook.follow.follow') }}</button>
                            </form>
                        @endif
                        @if (! $isGroup && ! $isFeed && ! $profileActor->isRemotelySuspended())
                            <a href="{{ route('messages.open_actor', $profileActor) }}" class="ob-icon-btn ob-profile-toolbar__message"
                                aria-label="{{ __('openbook.messages.message_aria') }}"
                                title="{{ __('openbook.messages.message_aria') }}">
                                <x-icon name="message" />
                            </a>
                        @endif
                        @endunless
                        @include('profile._actions_menu', [
                            'actor' => $profileActor,
                            'autoAnnounce' => $autoAnnounce ?? false,
                            'showAutoAnnounce' => $isFollowing && ! $profileActor->isRemotelySuspended(),
                        ])
                    @elseif (! $profileActor->isRemotelySuspended())
                        <a href="{{ route('login') }}" class="ob-btn ob-btn--primary ob-btn--small">{{ $isGroup ? __('openbook.communities.join') : __('openbook.follow.follow') }}</a>
                    @endif
                </div>
            </div>

            @include('profile._tabs', [
                'activeTab' => $activeTab ?? 'posts',
                'showActivityTab' => ! $isGroup && ! $isFeed,
                'postsUrl' => route('actors.show', $profileActor),
                'activityUrl' => route('actors.activity', $profileActor),
                'hasFeaturedPosts' => $hasFeaturedPosts ?? false,
                'featuredUrl' => route('actors.featured', $profileActor),
                'collectionsUrl' => route('actors.collections', $profileActor),
                'photosUrl' => route('actors.photos', $profileActor),
                'eventsUrl' => route('actors.events', $profileActor),
            ])
        </div>
    </article>

    @auth
        @if ($isGroup && $isFollowing && ($activeTab ?? 'posts') === 'posts')
            @include('posts._composer', [
                'addressedGroupActor' => $profileActor,
            ])
        @endif
    @endauth

    @if (($activeTab ?? 'posts') === 'photos')
        @include('profile._photo_grid', ['media' => $media])
    @elseif (($activeTab ?? 'posts') === 'collections')
        @if ($collection !== null)
            @include('collections._detail', ['collectionsUrl' => route('actors.collections', $profileActor)])
        @else
            @include('collections._list')
        @endif
    @elseif (($activeTab ?? 'posts') === 'events')
        @include('profile._events', [
            'events' => $events,
            'eventsArchive' => $eventsArchive,
            'eventsUrl' => route('actors.events', $profileActor),
        ])
    @elseif (($activeTab ?? 'posts') === 'activity')
        @include('profile._activity', [
            'activity' => $activity ?? null,
            'activityNotice' => __('openbook.profile.activity_remote_notice'),
        ])
    @else
        <div class="ob-profile-posts">
            @include('posts._feed', [
                'posts' => $posts,
                'emptyMessage' => $emptyPostsMessage ?? ($isGroup ? __('openbook.communities.wall_empty') : __('openbook.profile.no_posts_yet')),
            ])
        </div>
    @endif
@endsection
