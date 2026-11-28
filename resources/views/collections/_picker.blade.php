@php
    $saveRoute = $isActor ? 'collections.actors.save' : 'collections.save';
    $removeRoute = $isActor ? 'collections.actors.remove' : 'collections.remove';
@endphp
@foreach ($collections as $collection)
    <form method="POST" action="{{ route($collection->contains_item ? $removeRoute : $saveRoute, [$collection, $item]) }}">
        @csrf
        @if ($collection->contains_item)
            @method('DELETE')
        @endif
        <button class="ob-post__menu-item ob-collection-option" type="submit" aria-pressed="{{ $collection->contains_item ? 'true' : 'false' }}">
            <span class="ob-collection-option__label">
                <span>{{ $collection->name }}</span>
                @if ($collection->visibility === 'private')
                    <span class="ob-collection-option__privacy" title="{{ __('openbook.collections.private_help') }}">
                        <x-icon name="eye-off" />
                        <span class="sr-only">{{ __('openbook.collections.private_help') }}</span>
                    </span>
                @endif
            </span>
            @if ($collection->contains_item)<x-icon name="check" />@endif
        </button>
    </form>
@endforeach
<details>
    <summary class="ob-post__menu-item">{{ __('openbook.collections.create') }}</summary>
    <form method="POST" action="{{ route('collections.store') }}" class="ob-collection-create">
        @csrf
        <input type="hidden" name="{{ $isActor ? 'actor_id' : 'post_id' }}" value="{{ $item->id }}">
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
