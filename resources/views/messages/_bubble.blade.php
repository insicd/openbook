@php
    $isMine = $message->actor_id === $viewer->id;
@endphp
<article class="ob-message-bubble {{ $isMine ? 'ob-message-bubble--mine' : 'ob-message-bubble--theirs' }}"
    data-message-id="{{ $message->id }}">
    <div class="ob-message-bubble__meta">
        <span>{!! $message->actor->displayNameHtml() !!}</span>
        <time datetime="{{ $message->published_at->toIso8601String() }}">
            @userdate($message->published_at, 'd/m/Y H:i')
        </time>
    </div>
    @if (filled($message->body))
        <div class="ob-message-bubble__body">
            {!! \App\Domain\Posts\PostBodyRenderer::render($message->body, $message->custom_emojis) !!}
        </div>
    @endif
    @include('messages._share')
</article>
