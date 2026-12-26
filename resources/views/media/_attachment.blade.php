@if ($media->isVideo())
    <video
        class="ob-post__media-video"
        src="{{ $media->url() }}"
        autoplay
        controls
        loop
        muted
        playsinline
        preload="metadata"
        @if ($media->thumbnail) poster="{{ $media->thumbnailUrl() }}" @endif
        @if ($media->alt_text) aria-label="{{ $media->alt_text }}" @endif
    ></video>
@elseif ($media->isAudio())
    <audio
        class="ob-post__media-audio"
        src="{{ $media->url() }}"
        controls
        preload="metadata"
        @if ($media->alt_text) aria-label="{{ $media->alt_text }}" @endif
    ></audio>
@else
    <ob-photo>
        <img
            src="{{ $media->displayUrl() }}"
            data-full-src="{{ $media->clientUrl() }}"
            alt="{{ $media->alt_text ?: ($altFallback ?? '') }}"
            loading="lazy"
            tabindex="-1"
            data-lightbox-trigger
        >
        @if ($exif = $media->photoExif())
            @include('media._exif', ['exif' => $exif])
        @endif
    </ob-photo>
@endif
