@extends('layouts.app')

@section('title', __('openbook.blocks.title'))

@section('content')
    <div class="ob-card">
        <h1>{{ __('openbook.blocks.title') }}</h1>
        @forelse ($actors as $actor)
            <div class="ob-profile-toolbar">
                @if ($actor->isDeleted())
                    {{ __('openbook.messages.deleted_user') }}
                @else
                    <a href="{{ $actor->profileUrl() }}">{{ $actor->displayNameForText() }} · {{ $actor->handle() }}</a>
                @endif
                @include('profile._block', ['actor' => $actor, 'blocking' => true])
            </div>
        @empty
            <p>{{ __('openbook.blocks.empty') }}</p>
        @endforelse
        {{ $actors->links() }}
    </div>
@endsection
