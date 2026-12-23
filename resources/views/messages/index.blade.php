@extends('layouts.app')

@php
    $quotedPost = $quotedPost ?? null;
    $quotedActor = $quotedActor ?? null;
    $quotedEvent = $quotedEvent ?? null;
    $isSharing = $quotedPost !== null || $quotedActor !== null || $quotedEvent !== null;
    $shareQuery = $quotedPost !== null
        ? ['quote' => $quotedPost->id]
        : ($quotedActor !== null
            ? ['share' => $quotedActor->id]
            : ($quotedEvent !== null ? ['event' => $quotedEvent->id] : []));
@endphp

@section('title', __('openbook.messages.title').' - '.config('app.name'))

@section('content')
    <div class="ob-card ob-message-new{{ $isSharing ? ' ob-message-new--quoting' : '' }}">
        <h2 class="ob-message-new__title">{{ $isSharing ? __('openbook.messages.share_title') : __('openbook.messages.new_title') }}</h2>
        @if ($quotedPost)
            <p class="ob-message-new__intro">{{ __('openbook.messages.share_intro') }}</p>
            <div class="ob-composer__quote-banner">
                <x-icon name="quote" />
                <span>{!! \App\Domain\Posts\PostBodyRenderer::renderInlineCustomEmojis(
                    __('openbook.composer.quoting', ['name' => $quotedPost->actor?->displayName() ?: $quotedPost->actor?->handle()]),
                    $quotedPost->actor?->custom_emojis,
                ) !!}</span>
                <a href="{{ route('messages.index') }}" class="ob-composer__quote-cancel">{{ __('openbook.composer.quote_cancel') }}</a>
            </div>
            @include('messages._quote', ['quotedPost' => $quotedPost])
        @elseif ($quotedActor)
            <p class="ob-message-new__intro">{{ __('openbook.messages.share_profile_intro') }}</p>
            <div class="ob-composer__quote-banner">
                <x-icon name="share" />
                <span>{!! \App\Domain\Posts\PostBodyRenderer::renderInlineCustomEmojis(
                    __('openbook.messages.sharing_profile', ['name' => $quotedActor->displayName()]),
                    $quotedActor->custom_emojis,
                ) !!}</span>
                <a href="{{ route('messages.index') }}" class="ob-composer__quote-cancel">{{ __('openbook.composer.quote_cancel') }}</a>
            </div>
            @include('messages._profile', ['quotedActor' => $quotedActor, 'showFollow' => false])
        @elseif ($quotedEvent)
            <p class="ob-message-new__intro">{{ __('openbook.messages.share_event_intro') }}</p>
            <div class="ob-composer__quote-banner">
                <x-icon name="calendar" />
                <span>{{ __('openbook.messages.sharing_event', ['name' => $quotedEvent->name]) }}</span>
                <a href="{{ route('messages.index') }}" class="ob-composer__quote-cancel">{{ __('openbook.composer.quote_cancel') }}</a>
            </div>
            @include('messages._event', ['quotedEvent' => $quotedEvent])
        @endif
        <form method="POST" action="{{ route('messages.start') }}" class="ob-message-new__form" id="ob-message-new-form">
            @csrf
            @if ($quotedPost)
                <input type="hidden" name="quote" value="{{ $quotedPost->id }}">
            @elseif ($quotedActor)
                <input type="hidden" name="share" value="{{ $quotedActor->id }}">
            @elseif ($quotedEvent)
                <input type="hidden" name="event" value="{{ $quotedEvent->id }}">
            @endif
            <div class="ob-field ob-message-new__field">
                <label for="ob-message-recipient">{{ __('openbook.messages.recipient_label') }}</label>
                <input type="text" id="ob-message-recipient" name="recipient" maxlength="255" required
                    autocomplete="off"
                    value="{{ old('recipient') }}"
                    placeholder="{{ __('openbook.messages.recipient_placeholder') }}"
                    data-suggest-url="{{ route('messages.suggest_recipients', $shareQuery) }}"
                    data-suggest-label="{{ __('openbook.messages.recipient_suggest_label') }}"
                    data-suggest-empty="{{ __('openbook.messages.recipient_suggest_empty') }}">
                @error('recipient')
                    <p class="ob-field__error">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="ob-btn ob-btn--primary ob-btn--small">{{ __('openbook.messages.open_chat') }}</button>
        </form>
    </div>

    <div class="ob-card">
        <h1>{{ __('openbook.messages.title') }}</h1>

        @forelse ($conversations as $conversation)
            @php
                $other = $conversation->otherParticipant($viewer);
                $deleted = $other->isDeleted();
                $preview = $previews[$conversation->id] ?? null;
                $isUnread = $unreadFlags[$conversation->id] ?? false;
            @endphp
            <a href="{{ route('messages.show', ['conversation' => $conversation] + $shareQuery) }}"
                class="ob-message-row {{ $isUnread ? 'ob-message-row--unread' : '' }}">
                <x-avatar :actor="$deleted ? null : $other" style="width:48px;height:48px" />
                <div class="ob-message-row__body">
                    <div class="ob-message-row__top">
                        <span class="ob-message-row__name">
                            <strong>{{ $deleted ? __('openbook.messages.deleted_user') : $other->displayNameHtml() }}</strong>
                            @if ($isUnread)
                                <span class="ob-message-row__unread">{{ __('openbook.messages.unread') }}</span>
                            @endif
                        </span>
                        @if ($preview)
                            <span class="ob-message-row__time">{{ $preview->created_at->diffForHumans() }}</span>
                        @endif
                    </div>
                    @if ($preview)
                        <div class="ob-message-row__preview">
                            @if ($preview->actor_id === $viewer->id)
                                <span class="ob-message-row__you">{{ __('openbook.messages.you_prefix') }}</span>
                            @endif
                            @if (filled($preview->body))
                                {{ Str::limit(strip_tags((string) \App\Domain\Posts\PostBodyRenderer::render($preview->body, $preview->custom_emojis)), 120) }}
                            @elseif ($preview->quotedPost)
                                {{ __('openbook.messages.shared_post_preview') }}
                            @elseif ($preview->quotedActor)
                                {{ __('openbook.messages.shared_profile_preview') }}
                            @elseif ($preview->quotedEvent)
                                {{ __('openbook.messages.shared_event_preview') }}
                            @elseif ($preview->quotedHashtag)
                                #{{ $preview->quotedHashtag->name }}
                            @else
                                {{ __('openbook.messages.share_unavailable') }}
                            @endif
                        </div>
                    @endif
                </div>
            </a>
        @empty
            <div class="ob-empty-state">
                <p>{{ __('openbook.messages.empty') }}</p>
            </div>
        @endforelse

        @if ($conversations->hasPages())
            <div class="ob-pagination">
                {{ $conversations->onEachSide(1)->links() }}
            </div>
        @endif
    </div>

    <script src="{{ \App\Support\Assets::url('assets/js/message-recipient-suggest.js') }}" defer></script>
@endsection
