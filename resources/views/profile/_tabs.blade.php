@php
    $activeTab = $activeTab ?? 'posts';
    $showActivityTab = auth()->check() && ($showActivityTab ?? true);
@endphp

<nav class="ob-profile-tabs" role="tablist" aria-label="{{ __('openbook.profile.tabs_aria') }}">
    <a href="{{ $postsUrl }}"
       class="ob-profile-tabs__tab {{ $activeTab === 'posts' ? 'is-active' : '' }}"
       role="tab"
       aria-selected="{{ $activeTab === 'posts' ? 'true' : 'false' }}">{{ __('openbook.profile.tab_posts') }}</a>
    @if ($hasFeaturedPosts ?? false)
        <a href="{{ $featuredUrl }}"
           class="ob-profile-tabs__tab {{ $activeTab === 'featured' ? 'is-active' : '' }}"
           role="tab"
           aria-selected="{{ $activeTab === 'featured' ? 'true' : 'false' }}">{{ __('openbook.profile.pinned_posts') }}</a>
    @endif
    <a href="{{ $photosUrl }}"
       class="ob-profile-tabs__tab {{ $activeTab === 'photos' ? 'is-active' : '' }}"
       role="tab"
       aria-selected="{{ $activeTab === 'photos' ? 'true' : 'false' }}">{{ __('openbook.profile.tab_photos') }}</a>
    <a href="{{ $collectionsUrl }}"
       class="ob-profile-tabs__tab {{ $activeTab === 'collections' ? 'is-active' : '' }}"
       role="tab" aria-selected="{{ $activeTab === 'collections' ? 'true' : 'false' }}">{{ __('openbook.collections.title') }}</a>
    <a href="{{ $eventsUrl }}"
       class="ob-profile-tabs__tab {{ $activeTab === 'events' ? 'is-active' : '' }}"
       role="tab"
       aria-selected="{{ $activeTab === 'events' ? 'true' : 'false' }}">{{ __('openbook.profile.tab_events') }}</a>
    @if ($showActivityTab)
        <a href="{{ $activityUrl }}"
           class="ob-profile-tabs__tab {{ $activeTab === 'activity' ? 'is-active' : '' }}"
           role="tab"
           aria-selected="{{ $activeTab === 'activity' ? 'true' : 'false' }}">{{ __('openbook.profile.tab_activity') }}</a>
    @endif
</nav>
