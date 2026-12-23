@if ($message->quotedPost)
    @include('messages._quote', ['quotedPost' => $message->quotedPost])
@elseif ($message->quotedActor)
    @include('messages._profile', ['quotedActor' => $message->quotedActor, 'showFollow' => true])
@elseif ($message->quotedEvent)
    @include('messages._event', ['quotedEvent' => $message->quotedEvent])
@elseif ($message->quotedHashtag)
    <a href="{{ route('hashtags.show', $message->quotedHashtag->name) }}">#{{ $message->quotedHashtag->name }}</a>
@elseif (blank($message->body))
    <span>{{ __('openbook.messages.share_unavailable') }}</span>
@endif
