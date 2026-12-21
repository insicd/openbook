@extends('layouts.admin')

@section('title', __('openbook.admin.generators.title').' - '.config('app.name'))

@section('content')
    <h1>{{ __('openbook.admin.generators.title') }}</h1>
    <p class="ob-field__help">{{ __('openbook.admin.generators.intro') }}</p>

    <section class="ob-card ob-generators">
        <form method="GET" action="{{ route('admin.generators.index') }}" class="ob-admin-filters">
            <div class="ob-field">
                <label for="days">{{ __('openbook.admin.generators.period') }}</label>
                <select id="days" name="days">
                    @foreach ($periods as $period)
                        <option value="{{ $period }}" @selected($days === $period)>{{ __('openbook.admin.generators.days', ['days' => $period]) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ob-field">
                <label for="group">{{ __('openbook.admin.generators.group') }}</label>
                <select id="group" name="group">
                    @foreach ($groups as $option)
                        <option value="{{ $option }}" @selected($group === $option)>{{ __('openbook.admin.generators.'.$option) }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="ob-btn ob-btn--primary">{{ __('openbook.admin.generators.apply') }}</button>
        </form>

        @if ($rows->isEmpty())
            <p class="ob-field__help">{{ __('openbook.admin.generators.empty') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ __('openbook.admin.generators.'.$primaryField) }}</th>
                        <th scope="col">{{ __('openbook.admin.generators.local') }}</th>
                        <th scope="col">{{ __('openbook.admin.generators.remote') }}</th>
                        <th scope="col">{{ __('openbook.admin.generators.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <th scope="row">
                                <bdi>{{ $row->{$primaryField} ?? __('openbook.admin.generators.missing') }}</bdi>
                                @if ($group === 'version')
                                    <span class="ob-field__help">
                                        <span class="sr-only">{{ __('openbook.admin.generators.platform') }}:</span> <bdi>{{ $row->platform ?? '—' }}</bdi>
                                        · <span class="sr-only">{{ __('openbook.admin.generators.version') }}:</span> <bdi>{{ $row->version ?? '—' }}</bdi>
                                    </span>
                                @endif
                            </th>
                            <td>{{ $row->local_count }}</td>
                            <td>{{ $row->total - $row->local_count }}</td>
                            <td><strong>{{ $row->total }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($rows->hasPages())
            <div class="ob-pagination">{{ $rows->links() }}</div>
        @endif
    </section>
    <p class="ob-field__help">{{ __('openbook.admin.generators.note') }}</p>
@endsection
