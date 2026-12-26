@php
    /**
     * Corpo visibile di un post: testo, embed, allegati, hashtag e citazione.
     * Quando c'e' un avviso sul contenuto, questo blocco sta dentro il soffietto.
     *
     * @var \App\Domain\Posts\Post $post
     * @var int $embedDepth
     * @var bool $truncateBody
     */
@endphp

@include('posts._body', ['body' => $post->body, 'customEmojis' => $post->custom_emojis, 'truncateBody' => $truncateBody])
@include('posts._poll', ['post' => $post, 'embed' => $embed ?? false])
@if ($post->remote_video !== null)
    @include('posts._peertube_video', ['post' => $post])
@else
    @include('posts._video_embed_if_any', ['body' => $post->body])
@endif
@auth
    @if ($embedDepth === 0 && app(\App\Application\Services\ExternalLinkPreviewService::class)->eligibleUrl($post) !== null)
        <div class="ob-post__link-preview" data-link-preview-url="{{ route('posts.link_preview', $post) }}" hidden></div>
    @endif
@endauth

@if ($post->media->isNotEmpty())
    <div class="ob-post__media" data-lightbox-group>
        @if (($showGallery ?? ! $embed) && $post->media->every(fn ($item) => ! $item->isAudio() && ! $item->isVideo()))
            @include('posts._gallery', ['photos' => $post->media])
        @else
            @foreach ($post->media as $media)
                @include('media._attachment', ['media' => $media])
            @endforeach
        @endif
    </div>
@endif

@php
    $hasTags = $post->hashtags->isNotEmpty();
    $showGenerator = ! $embed && isset($generatorLabel);
@endphp
@if ($hasTags || $showGenerator)
    <div class="ob-post__metadata">
        @if ($hasTags)
            <p class="ob-post__hashtags">
                @foreach ($post->hashtags as $hashtag)
                    <a href="{{ route('hashtags.show', $hashtag->name) }}">#{{ $hashtag->name }}</a>
                @endforeach
            </p>
        @endif
        @if ($showGenerator)
            <p class="ob-post__generator">{{ __('openbook.posts.published_via', ['app' => $generatorLabel]) }}</p>
        @endif
    </div>
@endif

@if ($embedDepth < 1 && $post->quotedPost?->isQuotable() && ! \App\Application\Services\ActorBlocks::between(auth()->user()?->actor, $post->quotedPost->actor) && app(\App\Application\Services\PublicWebVisibility::class)->allowsContent($post->quotedPost))
    <div class="ob-post__quote">
        @include('posts._card', [
            'post' => $post->quotedPost,
            'embed' => true,
            'showGallery' => true,
            'embedDepth' => $embedDepth + 1,
            'linkToPost' => true,
            'truncateBody' => $truncateBody,
        ])
    </div>
@endif
