<ob-gallery data-size="{{ \App\Infrastructure\Media\Media::PREVIEW_SIZE }}">
    <div class="ob-gallery__track">
        @foreach ($photos as $photo)
            <ob-photo class="ob-gallery__slide">
                <button type="button" data-lightbox-trigger data-full-src="{{ $photo->clientUrl() }}"
                    aria-label="{{ __('openbook.lightbox.label') }} · {{ $photo->alt_text ?: __('openbook.lightbox.position', ['number' => $loop->iteration, 'total' => $loop->count]) }}">
                    <img src="{{ $photo->displayUrl() }}" alt="{{ $photo->alt_text }}" loading="lazy"
                        @if ($photo->width > 0 && $photo->height > 0) width="{{ (int) $photo->width }}" height="{{ (int) $photo->height }}" @endif>
                </button>
                @if ($exif = $photo->photoExif())
                    @include('media._exif', ['exif' => $exif])
                @endif
            </ob-photo>
        @endforeach
    </div>
    @if ($photos->count() > 1)
        <div class="ob-gallery__controls" hidden>
            <span class="ob-gallery__count" aria-live="polite" aria-atomic="true"></span>
            <button type="button" class="ob-gallery__prev" aria-label="{{ __('openbook.lightbox.previous') }}">&lsaquo;</button>
            <button type="button" class="ob-gallery__next" aria-label="{{ __('openbook.lightbox.next') }}">&rsaquo;</button>
            <div class="ob-gallery__dots">
                @foreach ($photos as $photo)
                    <button type="button" aria-label="{{ __('openbook.lightbox.position', ['number' => $loop->iteration, 'total' => $loop->count]) }}"></button>
                @endforeach
            </div>
        </div>
    @endif
</ob-gallery>
