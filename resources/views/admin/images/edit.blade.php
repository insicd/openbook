@extends('layouts.admin')
@section('title', __('openbook.admin.nav.images').' - '.config('app.name'))
@section('content')
    <h1>{{ __('openbook.admin.nav.images') }}</h1>
    <form method="POST" action="{{ route('admin.images.update') }}" class="ob-card" style="margin-top:1rem">
        @csrf
        @method('PUT')
        <h2 style="margin-top:1.5rem;font-size:1.1rem">{{ __('openbook.admin.settings.vips_title') }}</h2>
        <p class="ob-field__help">{{ __('openbook.admin.settings.vips_help') }}</p>

        <div class="ob-field" style="margin-top:1rem">
            <label style="display:flex;align-items:center;gap:0.5rem;font-weight:500">
                <input type="hidden" name="vips_enabled" value="0">
                <input type="checkbox" name="vips_enabled" value="1" @checked(old('vips_enabled', $vipsEnabled))>
                {{ __('openbook.admin.settings.vips_enabled') }}
            </label>
        </div>

        <div class="ob-field" style="margin-top:1rem">
            <label for="vips_path">{{ __('openbook.admin.settings.vips_path') }}</label>
            <input type="text" id="vips_path" name="vips_path" value="{{ old('vips_path', $vipsPath) }}" required maxlength="1024">
            @error('vips_path')
                <p class="ob-field__error">{{ $message }}</p>
            @enderror
        </div>

        @if ($capability)
            <p class="ob-field__help">
                {{ $capability['error']
                    ? __('openbook.admin.settings.vips_error_'.$capability['error'])
                    : __('openbook.admin.settings.vips_available', ['version' => $capability['version']]) }}
            </p>
        @endif

        <button type="submit" class="ob-btn ob-btn--primary" style="margin-top:1.25rem">{{ __('openbook.admin.settings.save') }}</button>
    </form>
@endsection
