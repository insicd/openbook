@extends('layouts.app')

@section('title', __('openbook.footer.credits').' - '.config('app.name'))

@section('content')
    <article class="ob-credits">
        <header class="ob-card">
            <h1>{{ __('openbook.footer.credits') }}</h1>
            @include('instance._notice', [
                'file' => base_path('LICENSE'),
                'name' => 'OpenBook',
                'license' => __('openbook.credits.license'),
            ])
            <p>{{ __('openbook.credits.intro') }}</p>
            <p><x-icon name="heart" /> {{ __('openbook.credits.thanks') }}</p>
        </header>

        <section class="ob-card">
            <h2><x-icon name="edit" /> {{ __('openbook.credits.interface') }}</h2>
            <ul>
                <li>
                    <div class="ob-credits__project">
                        <a href="https://prosemirror.net/">ProseMirror</a> ·
                        <a href="https://github.com/markdown-it/markdown-it">markdown-it</a>
                        <p>{{ __('openbook.credits.editor') }}</p>
                    </div>
                    @include('instance._notice', ['file' => public_path('assets/vendor/composer/LICENSES.txt'), 'license' => 'MIT', 'name' => 'ProseMirror, markdown-it'])
                </li>
                <li>
                    <div class="ob-credits__project">
                        <a href="https://www.chartjs.org/">Chart.js</a>
                        <p>{{ __('openbook.credits.charts') }}</p>
                    </div>
                    @include('instance._notice', ['file' => public_path('assets/vendor/chartjs/LICENSE.md'), 'license' => 'MIT', 'name' => 'Chart.js'])
                </li>
            </ul>
        </section>

        <section class="ob-card">
            <h2><x-icon name="globe" /> {{ __('openbook.credits.data') }}</h2>
            <ul>
                <li>
                    <div class="ob-credits__project">
                        <a href="https://www.unicode.org/Public/emoji/15.1/emoji-test.txt">Unicode Emoji 15.1</a>
                        <p>{{ __('openbook.credits.emoji') }} · © 2023 Unicode, Inc.</p>
                    </div>
                    @include('instance._notice', ['file' => public_path('assets/vendor/unicode/LICENSE.txt'), 'license' => 'Unicode v3', 'name' => 'Unicode Emoji'])
                </li>
                <li>
                    <div class="ob-credits__project">
                        <a href="https://www.geonames.org/">GeoNames</a>
                        <p>{{ __('openbook.credits.cities') }}</p>
                    </div>
                    <a class="ob-credits__license" href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0 <x-icon name="link" /></a>
                </li>
                <li>
                    <div class="ob-credits__project">
                        <a href="https://feathericons.com/">Feather Icons</a>
                        <p>{{ __('openbook.credits.icons') }}</p>
                    </div>
                    <a class="ob-credits__license" href="https://github.com/feathericons/feather/blob/main/LICENSE">MIT <x-icon name="link" /></a>
                </li>
                <li>
                    <div class="ob-credits__project">
                        <a href="https://www.w3.org/ns/activitystreams">ActivityStreams</a>
                        <p>{{ __('openbook.credits.contexts') }} · © 2018 W3C</p>
                    </div>
                    <a class="ob-credits__license" href="https://www.w3.org/copyright/software-license-2015/" aria-label="W3C Software and Document License">W3C <x-icon name="link" /></a>
                </li>
                <li>
                    <div class="ob-credits__project">
                        <a href="https://w3id.org/identity/v1">Identity v1</a> ·
                        <a href="https://w3id.org/security/v1">Security v1</a> ·
                        <a href="https://joinmastodon.org/ns">Mastodon</a>
                        <p>{{ __('openbook.credits.contexts') }}</p>
                    </div>
                </li>
            </ul>
        </section>

        <section class="ob-card">
            <h2><x-icon name="settings" /> {{ __('openbook.credits.server') }}</h2>
            @php
                $libraries = [
                    ['JSON-LD (Friendica)', 'https://git.friendi.ca/friendica/php-json-ld', 'friendica/json-ld/LICENSE', 'BSD-3-Clause', 'jsonld'],
                    ['Laravel', 'https://laravel.com/', 'laravel/framework/LICENSE.md', 'MIT', 'framework'],
                    ['Laravel Passport', 'https://github.com/laravel/passport', 'laravel/passport/LICENSE.md', 'MIT', 'passport'],
                    ['Laravel Tinker', 'https://github.com/laravel/tinker', 'laravel/tinker/LICENSE.md', 'MIT', 'tinker'],
                    ['Flysystem AWS S3', 'https://github.com/thephpleague/flysystem-aws-s3-v3', 'league/flysystem-aws-s3-v3/LICENSE', 'MIT', 'storage'],
                    ['Web Push PHP', 'https://github.com/web-push-libs/web-push-php', 'minishlink/web-push/LICENSE', 'MIT', 'push'],
                    ['Symfony Intl', 'https://symfony.com/components/Intl', 'symfony/intl/LICENSE', 'MIT', 'intl'],
                ];
            @endphp
            <ul>
                @foreach ($libraries as [$name, $url, $notice, $license, $role])
                    <li>
                        <div class="ob-credits__project">
                            <a href="{{ $url }}">{{ $name }}</a>
                            <p>{{ __('openbook.credits.'.$role) }}</p>
                        </div>
                        @include('instance._notice', ['file' => base_path('vendor/'.$notice)])
                    </li>
                @endforeach
            </ul>
        </section>
    </article>
@endsection
