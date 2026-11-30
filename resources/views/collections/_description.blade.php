@if (filled($collection->description))
    <div class="ob-profile-bio ob-collection-description">
        {{ \App\Domain\Posts\PostBodyRenderer::render($collection->description) }}
    </div>
@endif
