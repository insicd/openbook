<div class="ob-footer-links">
    <div>
        <a href="{{ route('home') }}">{{ config('app.name') }}</a> &middot;
        <a href="{{ route('instance.rules') }}">{{ __('openbook.footer.rules') }}</a> &middot;
        <a href="{{ route('instance.privacy') }}">{{ __('openbook.footer.privacy') }}</a>
        @auth
            &middot; <a href="{{ route('stats.index') }}">{{ __('stats.title') }}</a>
        @endauth
    </div>
    <div>
        <a href="{{ config('openbook.homepage') }}" target="_blank" rel="noopener">Openbook</a> v{{ config('openbook.release_label') }}
        &middot; <a href="{{ route('instance.credits') }}">{{ __('openbook.footer.credits') }}</a>
        @if ($showLicense)
            &middot; {{ __('openbook.footer.license') }}
        @endif
    </div>
</div>
