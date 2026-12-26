<details class="ob-photo-exif">
    <summary aria-label="{{ __('openbook.lightbox.exif') }}" title="{{ __('openbook.lightbox.exif') }}">
        <x-icon name="info" />
    </summary>
    <dl>
        @foreach (__('openbook.lightbox.settings') as $field => $label)
            @isset($exif[$field])
                <dt>{{ $label }}</dt>
                @php
                    $value = $exif[$field];
                    if ($field === 'flash' && ctype_digit($value)) {
                        // EXIF Flash bit 0 records whether the flash fired.
                        $value = __(((int) $value & 1) ? 'openbook.lightbox.flash_fired' : 'openbook.lightbox.flash_not_fired');
                    }
                    $unit = match ($field) {
                        'focalLength', 'focalLengthIn35mmFilm' => is_numeric($value) ? ' mm' : '',
                        'exposureTime' => preg_match('~^\d+(?:[./]\d+)?$~', $value) ? ' s' : '',
                        'exposureBiasValue' => is_numeric($value) ? ' EV' : '',
                        default => '',
                    };
                @endphp
                <dd>{{ $value.$unit }}</dd>
            @endisset
        @endforeach
    </dl>
</details>
