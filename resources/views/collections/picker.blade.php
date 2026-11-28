@extends('layouts.app')
@section('title', __('openbook.collections.save'))
@section('content')
    <div class="ob-card">
        <h1>{{ __('openbook.collections.save') }}</h1>
        @include('collections._picker')
    </div>
@endsection
