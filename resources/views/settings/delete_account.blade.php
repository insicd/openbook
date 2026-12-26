@extends($admin ? 'layouts.admin' : 'layouts.app')

@section('title', __('deletion.title').' - '.config('app.name'))

@section('content')
    <section class="ob-card">
        <h1>{{ __('deletion.title') }} · {{ '@'.$target->username }}</h1>
        <p>{{ __('deletion.warning') }}</p>
        <p>{{ __('deletion.communities') }}</p>
        <form method="POST" action="{{ $admin ? route('admin.users.destroy', $target) : route('settings.account.destroy') }}">
            @csrf
            @method('DELETE')
            <div class="ob-field">
                <label for="delete-password">{{ __('deletion.password') }}</label>
                <input type="password" id="delete-password" name="password" autocomplete="current-password" required>
            </div>
            <div class="ob-field">
                <label><input type="checkbox" name="confirm" value="1" required>
                    {{ __('deletion.confirm', ['name' => '@'.$target->username]) }}
                </label>
            </div>
            <div class="ob-settings-actions">
                <a class="ob-btn ob-btn--ghost" href="{{ $admin ? route('admin.users.index') : route('settings.edit', ['tab' => 'account']) }}">{{ __('deletion.cancel') }}</a>
                <button class="ob-btn ob-btn--ghost ob-account-delete" type="submit">{{ __('deletion.submit') }}</button>
            </div>
        </form>
    </section>
@endsection
