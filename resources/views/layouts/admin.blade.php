<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.timezone')
    @include('partials.site-icons')
    <title>@yield('title', __('openbook.admin.title').' - '.config('app.name'))</title>
    <link rel="stylesheet" href="{{ \App\Support\Assets::url('assets/css/app.css') }}">
</head>
<body class="ob-admin-body">
    <a href="#ob-admin-content" class="ob-skip-link">Vai al contenuto principale</a>

    <header class="ob-header">
        <div class="ob-header__inner">
            <div class="ob-header__start">
                <a href="{{ route('admin.dashboard') }}" class="ob-brand">{{ config('app.name') }}</a>
                <span class="ob-admin-badge">{{ __('openbook.admin.badge') }}</span>
            </div>
            <nav class="ob-nav" aria-label="{{ __('openbook.admin.nav_aria') }}">
                <a href="{{ route('feed.index') }}" class="ob-nav__link">{{ __('openbook.admin.back_to_app') }}</a>
            </nav>
        </div>
    </header>

    <div class="ob-admin-shell">
        <aside class="ob-admin-nav" aria-label="{{ __('openbook.admin.nav_aria') }}">
            <a href="{{ route('admin.dashboard') }}" class="ob-side-nav__link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
                <x-icon name="home" /> {{ __('openbook.admin.nav.dashboard') }}
            </a>
            <hr class="ob-admin-nav__divider">
            @can('administer')
                <a href="{{ route('admin.generators.index') }}" class="ob-side-nav__link {{ request()->routeIs('admin.generators.index') ? 'is-active' : '' }}">
                    <x-icon name="chart" /> {{ __('openbook.admin.generators.nav') }}
                </a>
                <a href="{{ route('admin.settings.edit') }}" class="ob-side-nav__link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}">
                    <x-icon name="settings" /> {{ __('openbook.admin.nav.settings') }}
                </a>
                <a href="{{ route('admin.appearance.edit') }}" class="ob-side-nav__link {{ request()->routeIs('admin.appearance.*') ? 'is-active' : '' }}">
                    <x-icon name="image" /> {{ __('openbook.admin.nav.appearance') }}
                </a>
            @endcan
            <a href="{{ route('admin.users.index') }}" class="ob-side-nav__link {{ request()->routeIs('admin.users.*') ? 'is-active' : '' }}">
                <x-icon name="people" /> {{ __('openbook.admin.nav.users') }}
            </a>
            @can('administer')
                <a href="{{ route('admin.moderation.edit') }}" class="ob-side-nav__link {{ request()->routeIs('admin.moderation.*') ? 'is-active' : '' }}">
                    <x-icon name="shield" /> {{ __('openbook.admin.nav.moderation') }}
                </a>
            @endcan
            <a href="{{ route('admin.reports.index') }}" class="ob-side-nav__link {{ request()->routeIs('admin.reports.*') ? 'is-active' : '' }}">
                <x-icon name="flag" /> {{ __('openbook.admin.nav.reports') }}
            </a>
            @can('administer')
                <hr class="ob-admin-nav__divider">
                <a href="{{ route('admin.images.edit') }}" class="ob-side-nav__link {{ request()->routeIs('admin.images.*') ? 'is-active' : '' }}">
                    <x-icon name="image" /> {{ __('openbook.admin.nav.images') }}
                </a>
                <a href="{{ route('admin.video.edit') }}" class="ob-side-nav__link {{ request()->routeIs('admin.video.*') ? 'is-active' : '' }}">
                    <x-icon name="video" /> {{ __('openbook.admin.nav.video') }}
                </a>
                <a href="{{ route('admin.object_storage.edit') }}" class="ob-side-nav__link {{ request()->routeIs('admin.object_storage.*') ? 'is-active' : '' }}">
                    <x-icon name="cloud" /> {{ __('object_storage.title') }}
                </a>
                <a href="{{ route('admin.database.index') }}" class="ob-side-nav__link {{ request()->routeIs('admin.database.*') ? 'is-active' : '' }}">
                    <x-icon name="trash" /> {{ __('openbook.admin.nav.database') }}
                </a>
                <a href="{{ route('admin.queue.index') }}" class="ob-side-nav__link {{ request()->routeIs('admin.queue.*') ? 'is-active' : '' }}">
                    <x-icon name="list" /> {{ __('openbook.admin.nav.queue') }}
                </a>
                <a href="{{ route('admin.audit.index') }}" class="ob-side-nav__link {{ request()->routeIs('admin.audit.*') ? 'is-active' : '' }}">
                    <x-icon name="info" /> {{ __('openbook.admin.nav.audit') }}
                </a>
                <a href="{{ route('admin.updates.show') }}" class="ob-side-nav__link {{ request()->routeIs('admin.updates.*') ? 'is-active' : '' }}">
                    <x-icon name="warning" /> {{ __('openbook.admin.nav.updates') }}
                </a>
                <hr class="ob-admin-nav__divider">
                <a href="{{ route('admin.relays.index') }}" class="ob-side-nav__link {{ request()->routeIs('admin.relays.*') ? 'is-active' : '' }}">
                    <x-icon name="share" /> {{ __('openbook.admin.nav.relays') }}
                </a>
            @endcan
        </aside>

        <main id="ob-admin-content" class="ob-admin-main">
            @if (session('status'))
                <div class="ob-alert ob-alert--success" role="status">{{ session('status') }}</div>
            @endif

            @if ($errors->any())
                <div class="ob-alert ob-alert--error" role="alert">
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</body>
</html>
