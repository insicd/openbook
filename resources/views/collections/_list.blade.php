@forelse ($collections as $collection)
    <article class="ob-card">
        <h2><a href="{{ route('collections.show', $collection) }}">{{ $collection->name }}</a></h2>
        @if ($collection->isOwnedBy(auth()->user()?->actor))
            <p>{{ __('openbook.collections.'.$collection->visibility) }}</p>
        @endif
    </article>
@empty
    <div class="ob-card"><p>{{ __('openbook.collections.empty') }}</p></div>
@endforelse
{{ $collections->links() }}
