@extends('admin/layout')
@section('title', t('radio.servers'))
@section('content')
    <div class="head">
        <div>
            <h1>{{ t('radio.servers') }}</h1>
            <p class="muted">{{ t('radio.server.intro') }}</p>
        </div>
        <div class="row">
            <a class="btn btn-main" href="{{ url('admin/radio/servers/new') }}">{{ icon('plus') }}{{ t('radio.server.new') }}</a>
        </div>
    </div>
    @include('admin/grid', ['grid' => $grid])
@endsection
