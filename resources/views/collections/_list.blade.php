@forelse ($collections->items as $collection)
    <article class="ob-card ob-collection-list-item">
        <h2><a href="{{ $collection->remote_uri === null ? route('collections.show', $collection) : route('actors.collection', [$collection->actor_id, $collection]) }}">{{ $collection->name }}</a></h2>
        @include('collections._description')
        <p>{{ __('openbook.collections.'.$collection->visibility) }}</p>
    </article>
@empty
    <div class="ob-card"><p>{{ __('openbook.collections.empty') }}</p></div>
@endforelse
@if ($nextUrl = $collections->nextUrl(request()->url()))
    <div class="ob-pagination">
        <a href="{{ $nextUrl }}" rel="next">{{ html_entity_decode(__('pagination.next'), ENT_QUOTES, 'UTF-8') }}</a>
    </div>
@endif
