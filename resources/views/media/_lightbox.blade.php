<template id="ob-photo-status">
    <div class="ob-photo-status" tabindex="-1">
        <x-icon name="image" />
        <strong role="status">{{ __('openbook.lightbox.unavailable') }}</strong>
        <span dir="auto"></span>
        <button type="button">{{ __('openbook.lightbox.retry') }}</button>
    </div>
</template>
<div class="ob-lightbox" id="ob-lightbox" role="dialog" aria-modal="true" aria-label="{{ __('openbook.lightbox.label') }}" hidden>
    <button type="button" class="ob-lightbox__close" id="ob-lightbox-close" aria-label="{{ __('openbook.lightbox.close') }}">
        <x-icon name="close" />
    </button>
    <button type="button" class="ob-lightbox__nav ob-lightbox__nav--prev" id="ob-lightbox-prev" aria-label="{{ __('openbook.lightbox.previous') }}" hidden>&lsaquo;</button>
    <ob-photo>
        <img class="ob-lightbox__img" id="ob-lightbox-img" alt="">
    </ob-photo>
    <button type="button" class="ob-lightbox__nav ob-lightbox__nav--next" id="ob-lightbox-next" aria-label="{{ __('openbook.lightbox.next') }}" hidden>&rsaquo;</button>
</div>
