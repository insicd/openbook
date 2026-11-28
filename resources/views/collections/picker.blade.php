@extends('layouts.app')
@section('title', __($isActor ? 'openbook.collections.add_actor' : 'openbook.collections.save'))
@section('content')
    <div class="ob-card">
        <h1>{{ __($isActor ? 'openbook.collections.add_actor' : 'openbook.collections.save') }}</h1>
        @include('collections._picker')
    </div>
@endsection
