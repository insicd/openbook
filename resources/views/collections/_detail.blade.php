@php
    $hasDescription = filled($collection->description);
    $isOwner = $collection->isOwnedBy(auth()->user()?->actor);
@endphp

<article class="ob-card">
    <a href="{{ $collectionsUrl ?? route('profile.collections', $collection->actor->preferred_username) }}" class="ob-collection-back">
        <x-icon name="arrow-left" />
        {{ __('openbook.collections.all') }}
    </a>

    <div class="ob-collection-header">
        <h2>{{ $collection->name }}</h2>
        <div class="ob-collection-about">
            @include('collections._description')
            @if ($isOwner)
                @php $descriptionDraft = old('description', $collection->description); @endphp
                <details class="ob-collection-description-editor" @if ($errors->has('description')) open @endif>
                    <summary>
                        <x-icon name="edit" />
                        {{ __($hasDescription ? 'openbook.collections.edit_description' : 'openbook.collections.add_description') }}
                    </summary>
                    <form method="POST" action="{{ route('collections.update', $collection) }}">
                        @csrf
                        @method('PATCH')
                        <div class="ob-field">
                            <label for="collection-description" class="sr-only">{{ __('openbook.collections.description') }}</label>
                            <textarea id="collection-description" name="description" rows="3" maxlength="2000" @error('description') aria-invalid="true" aria-describedby="collection-description-error" @enderror>{{ is_string($descriptionDraft) ? $descriptionDraft : $collection->description }}</textarea>
                            @error('description')
                                <p class="ob-field__error" id="collection-description-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="ob-collection-description-actions">
                            <button class="ob-btn ob-btn--primary ob-btn--small" type="submit">{{ __('openbook.collections.save_description') }}</button>
                            <a href="{{ request()->fullUrl() }}" class="ob-btn ob-btn--ghost ob-btn--small" @unless ($errors->has('description')) data-collection-description-cancel @endunless>{{ __('openbook.collections.cancel_description') }}</a>
                        </div>
                    </form>
                </details>
            @endif
        </div>
        @if ($isOwner)
            <form method="POST" action="{{ route('collections.update', $collection) }}" class="ob-collection-visibility">
                @csrf
                @method('PATCH')
                <div class="ob-collection-visibility-controls">
                    <div class="ob-field">
                        <label for="collection-visibility" class="sr-only">{{ __('openbook.collections.visibility') }}</label>
                        <select id="collection-visibility" name="visibility" aria-describedby="collection-visibility-help">
                            <option value="private" @selected($collection->visibility === 'private')>{{ __('openbook.collections.private') }}</option>
                            <option value="public" @selected($collection->visibility === 'public')>{{ __('openbook.collections.public') }}</option>
                        </select>
                    </div>
                    <noscript>
                        <button class="ob-btn ob-btn--secondary" type="submit">{{ __('openbook.collections.apply') }}</button>
                    </noscript>
                </div>
                <p id="collection-visibility-help" class="ob-field__help ob-collection-visibility-help">
                    {{ __($collection->visibility === 'private' ? 'openbook.collections.private_help' : 'openbook.collections.public_help') }}
                </p>
            </form>
        @endif
    </div>
</article>
@if ($collectedActors->isNotEmpty())
    <section class="ob-card ob-collection-actors" aria-labelledby="collection-actors-title">
        <h2 id="collection-actors-title" class="ob-side-widget__title">{{ __('openbook.collections.actors') }}</h2>
        @foreach ($collectedActors as $rowActor)
            @include('profile._suggestion', [
                'rowActor' => $rowActor,
                'followStatus' => $rowActor->relationLoaded('followerRelations') ? $rowActor->followerRelations->first()?->status : null,
            ])
        @endforeach
    </section>
@endif
@if ($collection->remote_uri === null || $posts?->getCollection()->isNotEmpty())
    @include('posts._feed', ['posts' => $posts, 'emptyMessage' => __('openbook.collections.no_posts')])
@elseif ($collectedActors->isEmpty())
    <div class="ob-card"><p>{{ __('openbook.collections.no_actors') }}</p></div>
@endif
