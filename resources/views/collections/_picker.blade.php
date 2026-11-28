@foreach ($collections as $collection)
    <form method="POST" action="{{ route($collection->contains_post ? 'collections.remove' : 'collections.save', [$collection, $post]) }}">
        @csrf
        @if ($collection->contains_post)
            @method('DELETE')
        @endif
        <button class="ob-post__menu-item ob-collection-option" type="submit" aria-pressed="{{ $collection->contains_post ? 'true' : 'false' }}">
            <span>{{ $collection->name }}</span>
            @if ($collection->contains_post)<x-icon name="check" />@endif
        </button>
    </form>
@endforeach
<details>
    <summary class="ob-post__menu-item">{{ __('openbook.collections.create') }}</summary>
    <form method="POST" action="{{ route('collections.store') }}" class="ob-collection-create">
        @csrf
        <input type="hidden" name="post_id" value="{{ $post->id }}">
        <input type="hidden" name="visibility" value="private">
        <div class="ob-field">
            <label>
                {{ __('openbook.collections.name') }}
                <input type="text" name="name" required maxlength="100" autocomplete="off">
            </label>
        </div>
        <button class="ob-btn ob-btn--primary" type="submit">{{ __('openbook.collections.create_save') }}</button>
    </form>
</details>
