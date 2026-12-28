@extends('layouts.app', ['profilePage' => true])

@php
    $displayName = $profileUser->profile?->display_name ?: $profileUser->username;
    $handle = '@'.$profileUser->username.'@'.config('openbook.domain');
    $isOwnProfile = auth()->check() && auth()->id() === $profileUser->id;
@endphp

@section('title', (isset($collection) ? $collection->name.' - ' : '').$displayName.' ('.$handle.') - '.config('app.name'))

@section('content')
    <article class="ob-card ob-profile-card">
        <div class="ob-profile-cover" @if ($profileUser->profile?->coverUrl()) style="background-image:url('{{ $profileUser->profile->coverUrl() }}');background-size:cover;background-position:center" @endif></div>
        <div class="ob-profile-header">
            <x-profile-avatar :src="$profileUser->profile?->avatarUrl()" :name="$displayName" />

            <h1 class="ob-profile-name">{{ $displayName }}</h1>
            <div class="ob-profile-meta">
                <p class="ob-profile-handle">{{ $handle }}</p>
                @unless ($profileSuspended ?? false)
                    <p class="ob-field__help ob-profile-joined">
                        {{ __('openbook.profile.joined_on', ['date' => app(\App\Support\UserDate::class)->format($profileUser->created_at, 'd F Y')]) }}
                    </p>
                @endunless
            </div>

            @if ($profileSuspended ?? false)
                <div class="ob-alert ob-alert--error" style="margin-top:1rem" role="status">
                    {{ __('openbook.profile.suspended_notice') }}
                </div>
            @else
            @if ($profileUser->actor?->movedTo !== null)
                <div class="ob-alert ob-alert--info ob-profile-moved" role="note">
                    {{ __('openbook.settings.migration_notice') }}
                    <a href="{{ $profileUser->actor->movedTo->uri }}" rel="nofollow noopener noreferrer">{{ $profileUser->actor->movedTo->uri }}</a>
                </div>
            @endif
            @include('profile._account_badges', ['actor' => $profileUser->actor])

            @if (($activeTab ?? 'posts') === 'posts' && $profileUser->profile?->bio)
                <div class="ob-profile-bio">{{ \App\Domain\Posts\PostBodyRenderer::render($profileUser->profile->bio) }}</div>
            @endif

            @if (($activeTab ?? 'posts') === 'posts' && ! empty($profileUser->profile?->links))
                <dl class="ob-profile-fields" aria-label="{{ __('openbook.profile.additional_fields') }}">
                    @foreach ($profileUser->profile->links as $field)
                        @php $value = \App\Domain\Profiles\ProfileFields::value($field); @endphp
                        <div class="ob-profile-fields__row">
                            <dt>{{ $field['label'] }}</dt>
                            <dd>
                                @if (\App\Domain\Profiles\ProfileFields::isLink($value))
                                    <a href="{{ $value }}" rel="me nofollow ugc">{{ $value }}</a>
                                @else
                                    <span class="ob-profile-field-text">{{ $value }}</span>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            <div class="ob-profile-toolbar">
                <div class="ob-profile-stats">
                    <a href="{{ route('profile.followers', $profileUser->username) }}"><strong>{{ $followersCount }}</strong><span>{{ __('openbook.profile.followers') }}</span></a>
                    <a href="{{ route('profile.following', $profileUser->username) }}"><strong>{{ $followingCount }}</strong><span>{{ __('openbook.profile.following') }}</span></a>
                    <div><strong>{{ $communitiesCount ?? 0 }}</strong><span>{{ __('openbook.profile.communities') }}</span></div>
                </div>

                @unless ($isOwnProfile)
                    <div class="ob-profile-toolbar__actions">
                        @auth
                            @unless (\App\Application\Services\ActorBlocks::between(auth()->user()->actor, $profileUser->actor))
                            @if ($isFollowing)
                                <form method="POST" action="{{ route('follow.destroy', $profileUser) }}" class="ob-profile-toolbar__form">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.follow.unfollow') }}</button>
                                </form>
                            @elseif ($hasPendingRequest)
                                <form method="POST" action="{{ route('follow.destroy', $profileUser) }}" class="ob-profile-toolbar__form">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.follow.cancel_request') }}</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('follow.store', $profileUser) }}" class="ob-profile-toolbar__form">
                                    @csrf
                                    <button type="submit" class="ob-btn ob-btn--primary ob-btn--small">{{ __('openbook.follow.follow') }}</button>
                                </form>
                            @endif
                            <a href="{{ route('messages.open', $profileUser->username) }}" class="ob-icon-btn ob-profile-toolbar__message"
                                aria-label="{{ __('openbook.messages.message_aria') }}"
                                title="{{ __('openbook.messages.message_aria') }}">
                                <x-icon name="message" />
                            </a>
                            @endunless
                            @include('profile._actions_menu', [
                                'actor' => $profileUser->actor,
                                'autoAnnounce' => $autoAnnounce ?? false,
                                'showAutoAnnounce' => $isFollowing,
                            ])
                        @else
                            <a href="{{ route('login') }}" class="ob-btn ob-btn--primary ob-btn--small">{{ __('openbook.follow.follow') }}</a>
                        @endauth
                    </div>
                @else
                    @auth
                        <div class="ob-profile-toolbar__actions">
                            <a href="{{ route('settings.edit') }}" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.settings.edit_profile') }}</a>
                            @include('profile._actions_menu', [
                                'actor' => $profileUser->actor,
                                'autoAnnounce' => false,
                                'showAutoAnnounce' => false,
                            ])
                        </div>
                    @endauth
                @endunless
            </div>

            @include('profile._tabs', [
                'activeTab' => $activeTab ?? 'posts',
                'postsUrl' => route('profile.show', $profileUser->username),
                'activityUrl' => route('profile.activity', $profileUser->username),
                'collectionsUrl' => route('profile.collections', $profileUser->username),
                'photosUrl' => route('profile.photos', $profileUser->username),
                'eventsUrl' => route('profile.events', $profileUser->username),
            ])
            @endif
        </div>
    </article>

    @if (! ($profileSuspended ?? false))
    @if ($isOwnProfile && ($activeTab ?? 'posts') === 'posts' && $pendingFollowRequests->isNotEmpty())
        <div class="ob-card">
            <h2>{{ __('openbook.follow.pending_requests') }}</h2>
            @foreach ($pendingFollowRequests as $request)
                @continue($request->follower === null)
                <div class="ob-suggestion">
                    <a href="{{ $request->follower->profileUrl() }}" class="ob-mini-profile__link">
                        <x-avatar :actor="$request->follower" style="width:36px;height:36px" />
                        <div>
                            <div class="ob-post__author">{!! $request->follower->displayNameHtml() !!}</div>
                            <div class="ob-post__handle">{{ '@'.$request->follower->handle() }}</div>
                        </div>
                    </a>
                    <div style="display:flex;gap:0.35rem">
                        <form method="POST" action="{{ route('follow.accept', $request) }}">
                            @csrf
                            <button type="submit" class="ob-btn ob-btn--primary ob-btn--small">{{ __('openbook.follow.accept') }}</button>
                        </form>
                        <form method="POST" action="{{ route('follow.reject', $request) }}">
                            @csrf
                            <button type="submit" class="ob-btn ob-btn--ghost ob-btn--small">{{ __('openbook.follow.reject') }}</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if (($activeTab ?? 'posts') === 'photos')
        @include('profile._photo_grid', ['media' => $media])
    @elseif (($activeTab ?? 'posts') === 'collections')
        @if (isset($collection))
            @include('collections._detail')
        @else
            @include('collections._list')
        @endif
    @elseif (($activeTab ?? 'posts') === 'events')
        @include('profile._events', [
            'events' => $events,
            'eventsArchive' => $eventsArchive,
            'eventsUrl' => route('profile.events', $profileUser->username),
        ])
    @elseif (($activeTab ?? 'posts') === 'activity')
        @include('profile._activity', ['activity' => $activity ?? null])
    @else
        <div class="ob-profile-posts">
            @include('posts._feed', ['posts' => $posts, 'emptyMessage' => __('openbook.profile.no_posts_yet')])
        </div>
    @endif
    @endif
@endsection
