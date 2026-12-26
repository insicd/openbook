@if (app(\App\Application\Services\PublicWebVisibility::class)->allowsContent($post))
@php
    /** @var \App\Domain\Posts\Post $post */
    $author = $post->actor;
    $handle = $author ? '@'.$author->handle() : '';
    $isDeleted = $post->status === \App\Domain\Posts\Post::STATUS_DELETED;
    $linkToPost = $linkToPost ?? true;
    $embed = $embed ?? false;
    $embedDepth = $embedDepth ?? 0;
    $sharedBy = $embed ? null : ($post->sharedBy ?? null);
    // Orario: sempre la pagina Openbook del post (anche se remoto). L'originale
    // ActivityPub si apre dalla voce di menu "Apri post originale".
    $timeHref = $linkToPost ? route('posts.show', $post) : null;
    $canOpenOriginal = $post->isRemote() && filled($post->uri);
@endphp

<article @if (! $embed) id="post-{{ $post->id }}" @endif class="ob-card ob-post{{ $embed ? ' ob-post--embed' : '' }}">
    @if ($sharedBy)
        <div class="ob-post__shared-by">
            <x-icon name="share" />
            <a href="{{ $sharedBy->profileUrl() }}">{!! $sharedBy->displayNameHtml() !!}</a>
            {{ __('openbook.actions.shared_this') }}
        </div>
    @endif

    <div class="ob-post__header{{ $linkToPost && ! $embed ? ' ob-post__header--linked' : '' }}">
        @if ($linkToPost && ! $embed)
            <a href="{{ $timeHref }}" class="ob-post__header-link" aria-label="{{ __('openbook.posts.open_post') }}"></a>
        @endif
        <x-avatar :actor="$author" />
        <div class="ob-post__meta">
            @if ($author)
                <a href="{{ $author->profileUrl() }}" class="ob-post__author">{!! $author->displayNameHtml() !!}</a>
                <div class="ob-post__handle">{{ $handle }}</div>
            @endif
            <div class="ob-post__time">
                @if ($timeHref)
                    <a href="{{ $timeHref }}">{{ $post->published_at->diffForHumans() }}</a>
                @else
                    {{ $post->published_at->diffForHumans() }}
                @endif
                @if ($post->wasEdited())
                    &middot; {{ __('openbook.posts.edited') }}
                @endif
                <x-content-language :language="$isDeleted ? null : $post->language" />
            </div>
        </div>

        @if (! $embed)
            @php
                $canUpdatePost = auth()->check() && auth()->user()->can('update', $post);
                $canDeletePost = auth()->check() && auth()->user()->can('delete', $post);
                $canReportPost = auth()->check() && auth()->user()->can('report', $post);
                $canFetchUpdates = auth()->check() && $canOpenOriginal;
                $postPermalink = route('posts.show', $post);
            @endphp
            <details class="ob-post__menu">
                <summary class="ob-icon-btn" aria-label="{{ __('openbook.posts.menu') }}">
                    <x-icon name="more-vertical" />
                </summary>
                <div class="ob-post__menu-panel" role="menu">
                    @if ($canOpenOriginal)
                        <a href="{{ $post->uri }}" class="ob-post__menu-item" role="menuitem" target="_blank" rel="noopener noreferrer">
                            <x-icon name="globe" />
                            {{ __('openbook.posts.open_original') }}
                        </a>
                    @endif
                    @if ($canFetchUpdates)
                        <form method="POST" action="{{ route('posts.fetch_updates', $post) }}">
                            @csrf
                            <button type="submit" class="ob-post__menu-item" role="menuitem">
                                <x-icon name="refresh" />
                                {{ __('openbook.posts.fetch_updates') }}
                            </button>
                        </form>
                    @endif
                    @if ($canReportPost)
                        <a href="{{ route('posts.report.create', $post) }}" class="ob-post__menu-item" role="menuitem">
                            <x-icon name="flag" />
                            {{ __('openbook.actions.report') }}
                        </a>
                    @endif
                    @if ($canUpdatePost)
                        @php
                            $maxAttachments = (int) config('openbook.media.max_attachments_per_post');
                            $existingMedia = $post->relationLoaded('media') ? $post->media->count() : $post->media()->count();
                        @endphp
                        <a
                            href="{{ route('posts.edit', $post) }}"
                            class="ob-post__menu-item"
                            role="menuitem"
                            @if ($post->poll === null)
                            data-edit-post
                            data-edit-action="{{ route('posts.update', $post) }}"
                            data-edit-body="{{ $post->body }}"
                            data-edit-title="{{ $post->title }}"
                            data-edit-sensitive="{{ $post->isSensitive() ? '1' : '0' }}"
                            data-edit-cw="{{ $post->content_warning }}"
                            data-edit-visibility="{{ $post->visibility }}"
                            data-edit-location-id="{{ $post->location?->geo_city_id }}"
                            data-edit-location-label="{{ $post->location?->label() }}"
                            @if ($existingMedia > 0)
                                data-edit-media-remaining="{{ max(0, $maxAttachments - $existingMedia) }}"
                                data-edit-media-help="{{ __('openbook.composer.existing_media_help', ['count' => $existingMedia, 'remaining' => max(0, $maxAttachments - $existingMedia)]) }}"
                            @endif
                            @endif
                        >
                            <x-icon name="edit" />
                            {{ __('openbook.actions.edit') }}
                        </a>
                    @endif
                    @if ($canDeletePost)
                        <form method="POST" action="{{ route('posts.destroy', $post) }}" onsubmit="return confirm('{{ __('openbook.posts.confirm_delete') }}')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="ob-post__menu-item" role="menuitem">
                                <x-icon name="trash" />
                                {{ __('openbook.actions.delete') }}
                            </button>
                        </form>
                    @endif
                </div>
            </details>
        @endif
    </div>

    @if ($isDeleted)
        <p class="ob-post__deleted">{{ __('openbook.posts.deleted') }}</p>
    @else
        @if ($post->community)
            <p class="ob-post__community">
                <x-icon name="people" />
                <a href="{{ route('communities.show', $post->community) }}">{!! $post->community->actor?->displayNameHtml() ?: e($post->community->slug) !!}</a>
            </p>
        @endif
        @if ($post->title)
            <h2 class="ob-post__title">{{ $post->title }}</h2>
        @endif

        @php($contentWarning = $post->effectiveContentWarning())
        @if ($post->sensitive || $contentWarning !== null)
            <details class="ob-post__cw">
                <summary>{{ $contentWarning === null ? __('openbook.posts.forced_content_warning') : __('openbook.posts.content_warning_label').': '.$contentWarning }}</summary>
                @include('posts._revealed', [
                    'post' => $post,
                    'embedDepth' => $embedDepth,
                    'truncateBody' => $truncateBody ?? false,
                ])
            </details>
        @else
            @include('posts._revealed', [
                'post' => $post,
                'embedDepth' => $embedDepth,
                'truncateBody' => $truncateBody ?? false,
            ])
        @endif

        @unless ($embed)
            <div class="ob-post__actions">
                @if (auth()->check() && ! $author?->isRemotelySuspended())
                    <div class="ob-post__action-group">
                        <form
                            method="POST"
                            action="{{ $post->liked_by_viewer ? route('posts.unlike', $post) : route('posts.like', $post) }}"
                            data-like-form
                            data-like-action="{{ route('posts.like', $post) }}"
                            data-unlike-action="{{ route('posts.unlike', $post) }}"
                            data-liked="{{ $post->liked_by_viewer ? '1' : '0' }}"
                            data-label-like="{{ __('openbook.actions.like', ['count' => '__COUNT__']) }}"
                            data-label-liked="{{ __('openbook.actions.liked', ['count' => '__COUNT__']) }}"
                        >
                            @csrf
                            @if ($post->liked_by_viewer)
                                @method('DELETE')
                            @endif
                            <button
                                type="submit"
                                class="ob-post__action{{ $post->liked_by_viewer ? ' ob-post__action--active' : '' }}"
                                aria-label="{{ $post->liked_by_viewer ? __('openbook.actions.liked', ['count' => $post->likes_count]) : __('openbook.actions.like', ['count' => $post->likes_count]) }}"
                            >
                                <x-icon name="heart" />
                            </button>
                        </form>
                        @include('posts._reaction_list', [
                            'url' => route('posts.likes', $post),
                            'count' => $post->likes_count,
                            'ariaLabel' => __('openbook.actions.likes_list', ['count' => $post->likes_count]),
                            'labelTemplate' => __('openbook.actions.likes_list', ['count' => '__COUNT__']),
                        ])
                    </div>

                    <a href="{{ route('posts.show', $post) }}#commenta" class="ob-post__action" aria-label="{{ __('openbook.actions.comment', ['count' => $post->comments_count]) }}">
                        <x-icon name="comment" />
                        <span class="ob-post__action-count">{{ $post->comments_count }}</span>
                    </a>

                    <div class="ob-post__action-group">
                        <details
                            class="ob-post__share-menu"
                            data-announce-menu
                            data-announced="{{ ($post->direct_announced_by_viewer ?? false) ? '1' : '0' }}"
                            data-label-announce="{{ __('openbook.actions.announce', ['count' => '__COUNT__']) }}"
                            data-label-announced="{{ __('openbook.actions.announced', ['count' => '__COUNT__']) }}"
                        >
                            <summary
                                class="ob-post__action{{ ($post->direct_announced_by_viewer ?? false) ? ' ob-post__action--active' : '' }}"
                                data-announce-summary
                                aria-label="{{ ($post->direct_announced_by_viewer ?? false) ? __('openbook.actions.announced', ['count' => $post->announces_count]) : __('openbook.actions.announce', ['count' => $post->announces_count]) }}"
                            >
                                <x-icon name="share" />
                            </summary>
                            <div class="ob-post__menu-panel" role="menu">
                                <form
                                    method="POST"
                                    action="{{ route('posts.announce', $post) }}"
                                    data-announce-form
                                    data-announce-action="{{ route('posts.announce', $post) }}"
                                    @class(['ob-share-form--hidden' => ($post->direct_announced_by_viewer ?? false)])
                                >
                                    @csrf
                                    <button type="submit" class="ob-post__menu-item" role="menuitem">
                                        <x-icon name="share" />
                                        {{ __('openbook.actions.announce_direct') }}
                                    </button>
                                </form>
                                <form
                                    method="POST"
                                    action="{{ route('posts.unannounce', $post) }}"
                                    data-announce-form
                                    data-unannounce-action="{{ route('posts.unannounce', $post) }}"
                                    @class(['ob-share-form--hidden' => ! ($post->direct_announced_by_viewer ?? false)])
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="ob-post__menu-item" role="menuitem">
                                        <x-icon name="share" />
                                        {{ __('openbook.actions.unannounce') }}
                                    </button>
                                </form>
                                @can('createContent')
                                    @if ($post->isQuotable())
                                        <a href="{{ route('posts.quote', $post) }}" class="ob-post__menu-item" role="menuitem">
                                            <x-icon name="quote" />
                                            {{ __('openbook.actions.announce_quote') }}
                                        </a>
                                    @endif
                                    @unless ($post->isDirectMessage())
                                        <a href="{{ route('posts.share_to_user', $post) }}" class="ob-post__menu-item" role="menuitem">
                                            <x-icon name="message" />
                                            {{ __('openbook.actions.announce_share_user') }}
                                        </a>
                                    @endunless
                                @endcan
                                @include('posts._share_link_actions')
                            </div>
                        </details>
                        @include('posts._reaction_list', [
                            'url' => route('posts.announces', $post),
                            'count' => $post->announces_count,
                            'ariaLabel' => __('openbook.actions.announces_list', ['count' => $post->announces_count]),
                            'labelTemplate' => __('openbook.actions.announces_list', ['count' => '__COUNT__']),
                        ])
                    </div>
                @else
                    <div class="ob-post__action-group">
                        <span class="ob-post__action" aria-label="{{ __('openbook.actions.like', ['count' => $post->likes_count]) }}">
                            <x-icon name="heart" />
                        </span>
                        @include('posts._reaction_list', [
                            'url' => route('posts.likes', $post),
                            'count' => $post->likes_count,
                            'ariaLabel' => __('openbook.actions.likes_list', ['count' => $post->likes_count]),
                            'labelTemplate' => __('openbook.actions.likes_list', ['count' => '__COUNT__']),
                        ])
                    </div>
                    <a href="{{ route('posts.show', $post) }}#commenti" class="ob-post__action" aria-label="{{ __('openbook.actions.comment', ['count' => $post->comments_count]) }}">
                        <x-icon name="comment" />
                        <span class="ob-post__action-count">{{ $post->comments_count }}</span>
                    </a>
                    <div class="ob-post__action-group">
                        <details class="ob-post__share-menu">
                            <summary class="ob-post__action" aria-label="{{ __('openbook.actions.announce', ['count' => $post->announces_count]) }}">
                                <x-icon name="share" />
                            </summary>
                            <div class="ob-post__menu-panel" role="menu">
                                @include('posts._share_link_actions')
                            </div>
                        </details>
                        @include('posts._reaction_list', [
                            'url' => route('posts.announces', $post),
                            'count' => $post->announces_count,
                            'ariaLabel' => __('openbook.actions.announces_list', ['count' => $post->announces_count]),
                            'labelTemplate' => __('openbook.actions.announces_list', ['count' => '__COUNT__']),
                        ])
                    </div>
                @endif
                @if (auth()->check() && $post->conversation_id === null)
                    <details class="ob-post__share-menu" data-collection-picker="{{ route('collections.picker', $post) }}">
                        <summary class="ob-post__action{{ ($post->collected_by_viewer ?? false) ? ' ob-post__action--active' : '' }}" aria-label="{{ ($post->collected_by_viewer ?? false) ? __('openbook.collections.saved') : __('openbook.collections.save') }}">
                            <x-icon name="bookmark" />
                        </summary>
                        <div class="ob-post__menu-panel" data-collection-options>
                            <a class="ob-post__menu-item" href="{{ route('collections.picker', $post) }}">{{ __('openbook.collections.save') }}</a>
                        </div>
                    </details>
                @endif
                @if ($post->location)
                    <p class="ob-post__location">
                        <x-icon name="map-pin" />
                        <span>{{ $post->location->label() }}</span>
                    </p>
                @endif
                <x-post-source :via="$post->received_via" />
            </div>
        @endunless
    @endif
</article>

@endif
