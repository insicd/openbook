<form id="settings-account-form" class="ob-settings-section ob-account" method="POST" action="{{ route('settings.account.update') }}">
    @csrf
    @method('PUT')

    <section class="ob-card" aria-labelledby="settings-account-title">
        <h2 id="settings-account-title">{{ __('openbook.settings.account_section_title') }}</h2>

        <div class="ob-field">
            <div>
                <label for="settings-locale">{{ __('openbook.settings.locale_label') }}</label>
            </div>
            <select id="settings-locale" name="locale">
                @foreach (config('openbook.locales') as $code => $label)
                    <option value="{{ $code }}" @selected(old('locale', $viewer->settings?->locale) === $code)>{{ $label }}</option>
                @endforeach
            </select>
            @error('locale')
                <p class="ob-field__error">{{ $message }}</p>
            @enderror
        </div>

        <div class="ob-field">
            <div>
                <label for="settings-timezone">{{ __('openbook.settings.timezone_label') }}</label>
                <p class="ob-field__help" id="settings-timezone-help">{{ __('openbook.settings.timezone_help') }}</p>
            </div>
            @php $selectedTimezone = old('timezone', $viewer->settings?->timezone); @endphp
            <select id="settings-timezone" name="timezone" aria-describedby="settings-timezone-help">
                <option value="" @selected($selectedTimezone === null || $selectedTimezone === '')>{{ __('openbook.settings.timezone_automatic') }}</option>
                @foreach (\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC) as $timezone)
                    <option value="{{ $timezone }}" @selected($selectedTimezone === $timezone)>{{ str_replace('_', ' ', $timezone) }}</option>
                @endforeach
            </select>
            @error('timezone')
                <p class="ob-field__error">{{ $message }}</p>
            @enderror
        </div>

        <div class="ob-account__choice">
            <div>
                <strong id="settings-delete-title">{{ __('deletion.title') }}</strong>
                <p class="ob-field__help" id="settings-delete-help">{{ __('deletion.help') }}</p>
            </div>
            <a class="ob-btn ob-btn--ghost ob-account-delete" href="{{ route('settings.account.delete') }}"
               id="settings-delete" aria-labelledby="settings-delete settings-delete-title" aria-describedby="settings-delete-help">{{ __('deletion.continue') }}</a>
        </div>
    </section>

    <section class="ob-card" aria-labelledby="settings-privacy-title">
        <h2 id="settings-privacy-title">{{ __('openbook.settings.privacy_section_title') }}</h2>

        <div class="ob-field">
            <div>
                <label for="settings-visibility">{{ __('openbook.settings.default_visibility_label') }}</label>
                <p class="ob-field__help" id="settings-visibility-help">{{ __('openbook.settings.default_visibility_help') }}</p>
            </div>
            @php $defaultVisibility = old('default_post_visibility', $viewer->settings?->default_post_visibility ?: 'public'); @endphp
            <select id="settings-visibility" name="default_post_visibility" aria-describedby="settings-visibility-help">
                <option value="public" @selected($defaultVisibility === 'public')>{{ __('openbook.visibility.public') }}</option>
                <option value="unlisted" @selected($defaultVisibility === 'unlisted')>{{ __('openbook.visibility.unlisted') }}</option>
                <option value="followers" @selected($defaultVisibility === 'followers')>{{ __('openbook.visibility.followers') }}</option>
                <option value="direct" @selected($defaultVisibility === 'direct')>{{ __('openbook.visibility.direct') }}</option>
            </select>
            @error('default_post_visibility')
                <p class="ob-field__error">{{ $message }}</p>
            @enderror
        </div>

        <div class="ob-field">
            <label for="settings-dm-policy">{{ __('openbook.settings.direct_message_policy_label') }}</label>
            @php $dmPolicy = old('direct_message_policy', $viewer->settings?->direct_message_policy ?: 'everyone'); @endphp
            <select id="settings-dm-policy" name="direct_message_policy">
                <option value="everyone" @selected($dmPolicy === 'everyone')>{{ __('openbook.settings.direct_message_policy_everyone') }}</option>
                <option value="followers" @selected($dmPolicy === 'followers')>{{ __('openbook.settings.direct_message_policy_followers') }}</option>
                <option value="nobody" @selected($dmPolicy === 'nobody')>{{ __('openbook.settings.direct_message_policy_nobody') }}</option>
            </select>
            @error('direct_message_policy')
                <p class="ob-field__error">{{ $message }}</p>
            @enderror
        </div>

        @foreach ([
            'manually_approves_followers' => 'protected_account',
            'discoverable' => 'discoverable',
            'indexable' => 'indexable',
            'share_photo_exif' => 'share_photo_exif',
        ] as $field => $key)
            @php $current = $field === 'manually_approves_followers' ? $viewer->actor?->$field : $viewer->settings?->$field; @endphp
            <div class="ob-account__choice">
                <input type="hidden" name="{{ $field }}" value="0">
                <label for="settings-{{ $field }}">{{ __("openbook.settings.{$key}_label") }}</label>
                @if ($field === 'share_photo_exif')
                    <p class="ob-field__help" id="settings-exif-help">{{ __('openbook.settings.share_photo_exif_help') }}</p>
                @endif
                <input type="checkbox" id="settings-{{ $field }}" name="{{ $field }}" value="1"
                    @if ($field === 'share_photo_exif') aria-describedby="settings-exif-help" @endif
                    @checked(in_array(old($field, $current), [true, 1, '1'], true))>
            </div>
        @endforeach

        <div class="ob-account__choice">
            <div>
                <strong id="settings-blocks-title">{{ __('openbook.blocks.title') }}</strong>
                <p class="ob-field__help" id="settings-blocks-help">{{ __('openbook.blocks.help') }}</p>
            </div>
            <a class="ob-btn ob-btn--ghost" href="{{ route('blocks.index') }}"
               id="settings-blocks" aria-labelledby="settings-blocks settings-blocks-title" aria-describedby="settings-blocks-help">{{ __('openbook.blocks.manage') }}</a>
        </div>
    </section>

    <div class="ob-settings-actions">
        <button type="submit" class="ob-btn ob-btn--primary">{{ __('openbook.settings.save') }}</button>
    </div>
</form>
