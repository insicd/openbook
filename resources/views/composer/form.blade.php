@if (($editingPost ?? null) !== null || ($editingComment ?? null) !== null || auth()->user()?->can('createContent'))
@once
    <script src="{{ \App\Support\Assets::url('assets/vendor/composer/editor.min.js') }}" defer></script>
@endonce
@php
    /**
     * Composer unificato per post, commenti e risposte.
     *
     * @var string $mode post|comment|reply
     */
    $mode = $mode ?? 'post';
    $isPost = $mode === 'post';
    $isReply = $mode === 'reply';

    $formId = $formId ?? ($isPost ? 'ob-composer' : null);
    $bodyId = $bodyId ?? ($isPost ? 'composer-body' : 'comment-body');
    $prefix = $prefix ?? ($isPost ? 'composer' : str_replace('-', '_', $bodyId));

    $action = $action ?? route('posts.store');
    $method = strtoupper($method ?? 'POST');
    $editingPost = $editingPost ?? null;
    $editingComment = $editingComment ?? null;
    $isEditingComment = ! $isPost && $editingComment !== null;
    $isEditing = $isPost && $editingPost !== null;
    $editingPoll = $isEditing ? $editingPost->poll : null;
    $submitLabel = $submitLabel ?? (($isEditing || $isEditingComment)
        ? __('openbook.composer.save')
        : ($isPost
            ? __('openbook.composer.submit')
            : ($isReply ? __('openbook.actions.reply') : __('openbook.actions.comment_submit'))));
    $placeholder = $placeholder ?? __('openbook.composer.placeholder');
    $bodyLabel = $bodyLabel ?? ($isPost
        ? __('openbook.composer.body_label')
        : ($isReply ? __('openbook.comments.reply_to', ['name' => $replyToName ?? '']) : __('openbook.comments.new_label')));
    $maxLength = $maxLength ?? ($isPost
        ? (int) config('openbook.posts.max_length')
        : (int) config('openbook.comments.max_length', 2000));
    $rows = $rows ?? ($isPost ? 1 : ($isReply ? 2 : 3));
    $showLabel = $showLabel ?? ! $isPost;
    $formHidden = $formHidden ?? false;
    $parentCommentId = $parentCommentId ?? null;
    $autofocus = $autofocus ?? false;

    $maxAttachments = (int) config('openbook.media.max_attachments_per_post');
    $defaultVisibility = auth()->user()->settings?->default_post_visibility ?: 'public';
    $quotedPost = $quotedPost ?? null;
    $composerCommunities = $composerCommunities ?? collect();
    $inModal = (bool) ($inModal ?? false);
    $composerUi = $composerUi ?? null;
    // A failed modal submission must not populate the underlying page (or vice versa).
    $restoreInput = $inModal === (old('composer_ui') === 'modal');
    $previous = static fn ($key, $default = null) => $restoreInput ? old($key, $default) : $default;
    if (! $restoreInput) {
        $errors = new \Illuminate\Support\ViewErrorBag;
    }

    $selectedCommunityId = $previous('community_id', $selectedCommunityId ?? null);
    $addressedGroupActor = $addressedGroupActor ?? null;

    $canCreatePoll = $isPost && ! $isEditing && ! $addressedGroupActor;
    $pollOptions = $previous('poll.options', ['', '']);
    $pollOptions = is_array($pollOptions) ? array_values(array_slice($pollOptions, 0, \App\Domain\Polls\LocalPollDefinition::MAX_OPTIONS)) : ['', ''];
    $pollOptions = array_pad($pollOptions, \App\Domain\Polls\LocalPollDefinition::MIN_OPTIONS, '');
    $pollFilled = collect($pollOptions)->contains(fn ($value) => is_string($value) && trim($value) !== '');
    $pollOpen = $pollFilled || $errors->has('poll') || $errors->has('poll.*') || $previous('poll_expanded', false);

    $titleValue = $previous('title', $isEditing ? $editingPost->title : '');
    $cwValue = $previous('content_warning', $isEditing ? $editingPost->content_warning : '');
    $cwValue = is_string($cwValue) ? $cwValue : '';
    $bodyValue = $previous('body', $isEditing ? $editingPost->body : ($editingComment?->body ?? ($initialBody ?? '')));
    $visibilityValue = $previous('visibility', $isEditing ? $editingPost->visibility : $defaultVisibility);
    $locationIdValue = $previous('location_id', $isEditing ? $editingPost->location?->geo_city_id : null);
    $locationLabelValue = $previous('location_label', $isEditing ? $editingPost->location?->label() : '');
    $existingMediaCount = $isEditing ? $editingPost->media->count() : 0;
    $remainingAttachments = max(0, $maxAttachments - $existingMediaCount);
    $videoUploadsEnabled = $isPost && ! $isEditing && (bool) config('openbook.video.enabled', false);
    $maxMediaBytes = max(0, (int) config('openbook.media.max_size_kb')) * 1024;
    $maxVideoBytes = $videoUploadsEnabled
        ? max(0, (int) config('openbook.video.max_upload_mb')) * 1024 * 1024
        : 0;
    $videoMimeTypes = (array) config('openbook.video.allowed_mime_types');
    $acceptedMedia = array_merge(
        (array) config('openbook.media.allowed_mime_types'),
        $videoUploadsEnabled
            ? array_merge($videoMimeTypes, ['.mp4', '.m4v', '.mov', '.webm', '.ogv'])
            : [],
    );

    $titleOpen = $isPost && (filled($titleValue) || $errors->has('title'));
    $cwFilled = $isPost && (bool) $previous('sensitive', filled($cwValue) || ($isEditing && $editingPost->isSensitive()));
    $cwOpen = $cwFilled || ($isPost && $errors->hasAny(['sensitive', 'content_warning']));
    $mediaOpen = $previous('alt_texts') || $errors->has('images') || $errors->has('images.*') || $errors->has('alt_texts.*')
        || ($isEditing && $existingMediaCount > 0);
    $locationOpen = $isPost && (filled($locationIdValue) || $errors->has('location_id') || $errors->has('location_label'));
    $communityOpen = $isPost && ! $isEditing && $composerCommunities->isNotEmpty() && ($selectedCommunityId || $errors->has('community_id'));

    $titleFilled = $isPost && filled($titleValue);
    $locationFilled = $isPost && filled($locationIdValue);
    $locationsEnabled = $isPost && (bool) config('openbook.locations.catalog_ready', false);
    $communityFilled = $isPost && ! $isEditing && filled($selectedCommunityId);

    $cardClass = ($inModal ? 'ob-composer ob-composer--in-modal' : 'ob-card ob-composer')
        .($isPost && $quotedPost ? ' ob-composer--quoting' : '')
        .($isReply ? ' ob-composer--reply' : '')
        .($mode === 'comment' ? ' ob-composer--comment' : '');
@endphp

<div
    @if ($formId) id="{{ $formId }}" @endif
    class="{{ $cardClass }}"
    data-composer
    data-composer-mode="{{ $mode }}"
    @if ($formHidden) hidden @endif
>
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data"
        data-composer-create-action="{{ route('posts.store') }}"
        @if ($isPost && ! $isEditing)
            data-composer-ajax-upload="1"
            data-upload-failed="{{ __('openbook.composer.upload_failed') }}"
        @endif
        @if ($isEditing) data-composer-editing="1" @endif>
        @csrf
        @if ($method !== 'POST')
            @method($method)
        @endif

        @if (filled($composerUi))
            <input type="hidden" name="composer_ui" value="{{ $composerUi }}">
        @endif

        @if ($parentCommentId)
            <input type="hidden" name="parent_comment_id" value="{{ $parentCommentId }}">
        @endif

        @if ($isPost && $addressedGroupActor)
            <input type="hidden" name="addressed_group_actor_id" value="{{ $addressedGroupActor->id }}">
            <div class="ob-composer__quote-banner">
                <x-icon name="people" />
                <span>{{ __('openbook.composer.addressing_remote', ['handle' => '!'.$addressedGroupActor->handle()]) }}</span>
            </div>
        @endif

        @if ($isPost && $quotedPost && ! $isEditing)
            <input type="hidden" name="quoted_post_id" value="{{ $quotedPost->id }}">
            <div class="ob-composer__quote-banner">
                <x-icon name="quote" />
                <span>{!! \App\Domain\Posts\PostBodyRenderer::renderInlineCustomEmojis(
                    __('openbook.composer.quoting', ['name' => $quotedPost->actor?->displayName() ?: $quotedPost->actor?->handle()]),
                    $quotedPost->actor?->custom_emojis,
                ) !!}</span>
                <a href="{{ route('feed.index') }}" class="ob-composer__quote-cancel">{{ __('openbook.composer.quote_cancel') }}</a>
            </div>
        @endif

        <div class="ob-composer__main">
            <div class="ob-composer__aside">
                <x-avatar :user="auth()->user()" class="ob-composer__avatar" style="width:40px;height:40px" />
            </div>
            <div class="ob-field ob-composer__body-field">
                <div class="ob-composer__top">
                    <div class="ob-composer__format" data-formatting hidden>
                        @foreach (['strong' => 'B', 'em' => 'I', 'strike' => 'S', 'code' => '</>'] as $mark => $symbol)
                            <button type="button" data-mark="{{ $mark }}" aria-pressed="false"
                                aria-label="{{ __('openbook.composer.format_'.$mark) }}"
                                title="{{ __('openbook.composer.format_'.$mark) }}">{{ $symbol }}</button>
                        @endforeach
                    </div>
                    <x-emoji-trigger :target="$bodyId" />
                    @if ($isPost && $editingPoll === null)
                        @php($visibilityLabels = __('openbook.visibility'))
                        @php($visibilityIcons = ['public' => 'globe', 'unlisted' => 'link', 'followers' => 'people', 'direct' => 'message'])
                        <label class="ob-composer__visibility">
                            <span class="sr-only">{{ __('openbook.composer.visibility_label') }}</span>
                            <select id="{{ $prefix }}-visibility" name="visibility" data-default-visibility="{{ $defaultVisibility }}">
                                @foreach ($visibilityIcons as $value => $icon)
                                    <option value="{{ $value }}" @selected($visibilityValue === $value)>{{ $visibilityLabels[$value] }}</option>
                                @endforeach
                            </select>
                            @foreach ($visibilityIcons as $value => $icon)
                                <span class="ob-composer__audience ob-composer__audience--{{ $value }}" aria-hidden="true">
                                    <x-icon :name="$icon" />
                                    {{ $visibilityLabels[$value] }}
                                    <x-icon name="chevron-down" />
                                </span>
                            @endforeach
                        </label>
                    @endif
                </div>
                <label for="{{ $bodyId }}" @class(['sr-only' => ! $showLabel, 'ob-field__help ob-composer__label' => $showLabel])>
                    {{ $bodyLabel }}
                </label>
                <textarea
                    id="{{ $bodyId }}"
                    name="body"
                    rows="{{ $isPost && $quotedPost && ! $isEditing ? 3 : $rows }}"
                    required
                    maxlength="{{ $maxLength }}"
                    placeholder="{{ $isPost && $quotedPost && ! $isEditing ? __('openbook.composer.quote_placeholder') : $placeholder }}"
                    data-mention-autocomplete
                    data-composer-body
                    data-too-long="{{ __('openbook.composer.editor_limit', ['max' => $maxLength]) }}"
                    @if ($autofocus || ($isPost && $quotedPost) || $isEditing) autofocus @endif
                >{{ $bodyValue }}</textarea>
                <div class="ob-field__error" data-editor-error role="alert"></div>
            </div>
        </div>

        @if ($isPost && $quotedPost)
            <div class="ob-composer__quote">
                @include('posts._card', [
                    'post' => $quotedPost,
                    'embed' => true,
                    'embedDepth' => 1,
                    'linkToPost' => true,
                ])
            </div>
        @endif

        <div class="ob-composer__panels">
            @if ($isPost)
                <div class="ob-composer__panel" id="{{ $prefix }}-panel-title" data-composer-panel @unless($titleOpen) hidden @endunless>
                    <div class="ob-field">
                        <label for="{{ $prefix }}-title">{{ __('openbook.composer.title_label') }}</label>
                        <input type="text" id="{{ $prefix }}-title" name="title" maxlength="255" value="{{ $titleValue }}" data-composer-fill="title">
                    </div>
                </div>

                <div class="ob-composer__panel" id="{{ $prefix }}-panel-cw" data-composer-panel @unless($cwOpen) hidden @endunless>
                    <div class="ob-field">
                        <input type="hidden" name="sensitive" value="0">
                        <label class="ob-composer__cw-toggle">
                            <input type="checkbox" name="sensitive" value="1" data-composer-fill="cw"
                                aria-controls="{{ $prefix }}-cw-reason" @checked($cwFilled)>
                            {{ __('openbook.composer.cw_enable') }}
                        </label>
                        <div id="{{ $prefix }}-cw-reason" class="ob-composer__cw-reason" @unless($cwFilled) hidden @endunless>
                            <label for="{{ $prefix }}-cw">{{ __('openbook.composer.cw_reason') }}</label>
                            <input type="text" id="{{ $prefix }}-cw" name="content_warning" maxlength="255" value="{{ $cwValue }}"
                                placeholder="{{ __('openbook.composer.cw_placeholder') }}" @disabled(! $cwFilled)>
                        </div>
                    </div>
                </div>
            @endif

            @unless ($isEditingComment)
            <div class="ob-composer__panel" id="{{ $prefix }}-panel-media" data-composer-panel @unless($mediaOpen) hidden @endunless>
                <div class="ob-field">
                    <div class="ob-attachments__header">
                        <span class="ob-composer__heading">{{ __('openbook.composer.images_label') }}</span>
                        <span data-file-count aria-live="polite"></span>
                    </div>
                    <label class="ob-attachments__picker">
                        <x-icon name="plus" /> {{ __('openbook.composer.choose_files') }}
                        <input type="file" id="{{ $prefix }}-images" name="images[]" accept="{{ implode(',', $acceptedMedia) }}" multiple data-composer-fill="media"
                            data-file-limit="{{ $remainingAttachments }}" data-limit-error="{{ __('openbook.composer.attachment_limit') }}"
                            data-max-media-bytes="{{ $maxMediaBytes }}"
                            data-max-video-bytes="{{ $maxVideoBytes }}"
                            data-video-mime-types="{{ $videoUploadsEnabled ? implode(',', $videoMimeTypes) : '' }}"
                            data-file-too-large="{{ __('openbook.composer.file_too_large') }}">
                    </label>
                    <div data-attachment-list></div>
                    <p class="ob-field__error" data-file-error role="alert"></p>
                    @if ($isEditing && $existingMediaCount > 0)
                        <p class="ob-field__help">{{ __('openbook.composer.existing_media_help', ['count' => $existingMediaCount, 'remaining' => $remainingAttachments]) }}</p>
                    @else
                        <p class="ob-field__help">{{ __($videoUploadsEnabled ? 'openbook.composer.media_help_video' : 'openbook.composer.images_help', ['count' => $maxAttachments]) }}</p>
                    @endif
                </div>
                <template data-attachment-row>
                    <div class="ob-attachment">
                        <div class="ob-attachment__preview" aria-hidden="true"><x-icon name="image" /></div>
                        <label>
                            <span class="ob-attachment__name"></span>
                            <span class="sr-only">{{ __('openbook.composer.alt_label') }}</span>
                            <textarea name="alt_texts[]" rows="2" maxlength="1000" placeholder="{{ __('openbook.composer.alt_help') }}"></textarea>
                        </label>
                        <button type="button" class="ob-composer__remove" aria-label="{{ __('openbook.composer.remove_file') }}">
                            <x-icon name="close" />
                        </button>
                    </div>
                </template>
            </div>

            @endunless
            @if ($isPost)
                @if ($editingPoll !== null)
                    <input type="hidden" name="visibility" value="{{ $editingPost->visibility }}">
                    <div class="ob-composer__poll ob-composer__poll--fixed">
                        <strong>{{ __('openbook.polls.title') }}</strong>
                        <ul>@foreach ($editingPoll->options as $option)<li><bdi>{{ $option->name }}</bdi></li>@endforeach</ul>
                        <p>{{ $editingPoll->multiple ? __('openbook.polls.multiple_choice') : __('openbook.polls.single_choice') }} · {{ __('openbook.polls.ends') }} <time datetime="{{ $editingPoll->ends_at->toIso8601String() }}">@userdate($editingPoll->ends_at)</time></p>
                        <p class="ob-field__help">{{ __('openbook.polls.immutable') }} {{ __('openbook.polls.fixed_visibility') }}</p>
                    </div>
                @endif

                @if ($canCreatePoll)
                    @include('composer._poll')
                @endif

                @if ($locationsEnabled)
                    <div class="ob-composer__panel" id="{{ $prefix }}-panel-location" data-composer-panel @unless($locationOpen) hidden @endunless>
                        <div class="ob-location-picker"
                            data-location-picker
                            data-suggest-url="{{ route('locations.suggest') }}"
                            data-nearest-url="{{ route('locations.nearest') }}"
                            data-empty="{{ __('openbook.composer.location_empty') }}"
                            data-error="{{ __('openbook.composer.location_error') }}"
                            data-geolocation-error="{{ __('openbook.composer.location_geolocation_error') }}"
                            data-selection-required="{{ __('openbook.composer.location_selection_required') }}">
                            <div class="ob-field">
                                <label for="{{ $prefix }}-location-search">{{ __('openbook.composer.location_label') }}</label>
                                <div class="ob-composer__location">
                                    <input type="search" id="{{ $prefix }}-location-search" name="location_label"
                                        maxlength="600" value="{{ $locationLabelValue }}" autocomplete="off"
                                        placeholder="{{ __('openbook.composer.location_placeholder') }}"
                                        data-location-search>
                                    <button type="button" class="ob-composer__action" data-location-current
                                        aria-label="{{ __('openbook.composer.location_current') }}" title="{{ __('openbook.composer.location_current') }}">
                                        <x-icon name="locate" /> <span>{{ __('openbook.composer.location_current') }}</span>
                                    </button>
                                    <button type="button" class="ob-composer__remove" data-location-remove
                                        aria-label="{{ __('openbook.composer.location_remove') }}" title="{{ __('openbook.composer.location_remove') }}"
                                        @unless($locationFilled) hidden @endunless><x-icon name="close" /></button>
                                </div>
                                <input type="hidden" name="location_id" value="{{ $locationIdValue }}"
                                    data-location-id data-composer-fill="location">
                                <div class="ob-location-picker__suggestions" data-location-suggestions hidden></div>
                                @error('location_id') <p class="ob-field__error">{{ $message }}</p> @enderror
                            </div>
                            <p class="ob-field__help" role="status" data-location-status>{{ __('openbook.composer.location_help') }}</p>
                            <p class="ob-field__help">
                                {{ __('openbook.composer.location_attribution') }}
                                <a href="https://www.geonames.org/" target="_blank" rel="noopener noreferrer">GeoNames</a> (CC BY 4.0).
                            </p>
                        </div>
                    </div>
                @endif

                @if (! $isEditing && $composerCommunities->isNotEmpty())
                    <div class="ob-composer__panel" id="{{ $prefix }}-panel-community" data-composer-panel @unless($communityOpen) hidden @endunless>
                        <div class="ob-field">
                            <label for="{{ $prefix }}-community">{{ __('openbook.composer.community_label') }}</label>
                            <select id="{{ $prefix }}-community" name="community_id" data-composer-fill="community">
                                <option value="">{{ __('openbook.composer.community_none') }}</option>
                                @foreach ($composerCommunities as $communityOption)
                                    <option value="{{ $communityOption->id }}" @selected((string) $selectedCommunityId === (string) $communityOption->id)>
                                        {{ $communityOption->actor?->displayNameForText() ?: $communityOption->slug }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="ob-field__help">{{ __('openbook.composer.community_help') }}</p>
                            @error('community_id') <p class="ob-field__error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endif
            @endif
        </div>

        <div class="ob-composer__toolbar">
            <div class="ob-composer__toggles">
                @unless ($isEditingComment)
                    <button type="button" class="ob-icon-btn ob-composer__toggle {{ $mediaOpen ? 'is-active' : '' }}"
                        data-composer-toggle="{{ $prefix }}-panel-media"
                        aria-label="{{ __('openbook.composer.images_label') }}"
                        aria-expanded="{{ $mediaOpen ? 'true' : 'false' }}"
                        title="{{ __('openbook.composer.images_label') }}">
                        <x-icon name="image" />
                    </button>
                @endunless
                @if ($isPost)
                    @if ($canCreatePoll)
                        <button type="button" class="ob-icon-btn ob-composer__toggle {{ $pollOpen ? 'is-active' : '' }} {{ $pollFilled ? 'is-filled' : '' }}"
                            data-composer-toggle="{{ $prefix }}-panel-poll"
                            aria-controls="{{ $prefix }}-panel-poll"
                            aria-label="{{ __('openbook.polls.attach') }}"
                            aria-expanded="{{ $pollOpen ? 'true' : 'false' }}"
                            title="{{ __('openbook.polls.attach') }}">
                            <x-icon name="poll" />
                        </button>
                    @endif
                    @if ($locationsEnabled)
                        <button type="button" class="ob-icon-btn ob-composer__toggle {{ $locationOpen ? 'is-active' : '' }} {{ $locationFilled ? 'is-filled' : '' }}"
                            data-composer-toggle="{{ $prefix }}-panel-location"
                            aria-label="{{ __('openbook.composer.location_toggle') }}"
                            aria-expanded="{{ $locationOpen ? 'true' : 'false' }}"
                            title="{{ __('openbook.composer.location_toggle') }}">
                            <x-icon name="map-pin" />
                        </button>
                    @endif
                    <button type="button" class="ob-icon-btn ob-composer__toggle {{ $titleOpen ? 'is-active' : '' }} {{ $titleFilled ? 'is-filled' : '' }}"
                        data-composer-toggle="{{ $prefix }}-panel-title"
                        aria-label="{{ __('openbook.composer.title_label') }}"
                        aria-expanded="{{ $titleOpen ? 'true' : 'false' }}"
                        title="{{ __('openbook.composer.title_label') }}">
                        <x-icon name="type" />
                    </button>
                    <button type="button" class="ob-icon-btn ob-composer__toggle {{ $cwOpen ? 'is-active' : '' }} {{ $cwFilled ? 'is-filled' : '' }}"
                        data-composer-toggle="{{ $prefix }}-panel-cw"
                        aria-label="{{ __('openbook.composer.cw_label') }}"
                        aria-expanded="{{ $cwOpen ? 'true' : 'false' }}"
                        title="{{ __('openbook.composer.cw_label') }}">
                        <x-icon name="warning" />
                    </button>
                    @if (! $isEditing && $composerCommunities->isNotEmpty())
                        <button type="button" class="ob-icon-btn ob-composer__toggle ob-composer__community {{ $communityOpen ? 'is-active' : '' }} {{ $communityFilled ? 'is-filled' : '' }}"
                            data-composer-toggle="{{ $prefix }}-panel-community"
                            aria-label="{{ __('openbook.composer.community_label') }}"
                            aria-expanded="{{ $communityOpen ? 'true' : 'false' }}"
                            title="{{ __('openbook.composer.community_label') }}">
                            <x-icon name="people" />
                            <span>{{ __('openbook.composer.community_label') }}</span>
                        </button>
                    @endif
                @endif
            </div>

            <button type="submit" class="ob-btn ob-btn--primary ob-composer__submit">{{ $submitLabel }}</button>
            @if ($isPost && ! $isEditing)
                <div class="ob-composer__upload" data-composer-upload hidden aria-live="polite">
                    <div class="ob-composer__upload-label">
                        <span>{{ __('openbook.composer.uploading') }}</span>
                        <span data-composer-upload-percent>0%</span>
                    </div>
                    <progress max="100" value="0" data-composer-upload-progress></progress>
                </div>
            @endif
        </div>
    </form>
</div>

@endif
