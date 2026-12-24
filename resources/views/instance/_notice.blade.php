@if (is_readable($file))
    <details>
        <summary class="ob-credits__license">
            <span class="sr-only">{{ __('openbook.credits.notices') }} · {{ $name }} · </span>
            {{ $license }} <x-icon name="chevron-down" />
        </summary>
        <pre tabindex="0">{{ trim(file_get_contents($file)) }}</pre>
    </details>
@else
    <span class="ob-credits__license">{{ $license }}</span>
@endif
