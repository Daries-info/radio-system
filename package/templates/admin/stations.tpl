@extends('admin/layout')
@section('title', t('radio.stations'))
@section('content')
    <div class="head">
        <div>
            <h1>{{ t('radio.stations') }}</h1>
            <p class="muted">{{ t('radio.admin.intro') }}</p>
        </div>
        <div class="row">
            <a class="btn" href="{{ url('radio') }}">{{ icon('external-link') }}{{ t('radio.admin.view') }}</a>
            <a class="btn btn-main" href="{{ url('admin/radio/stations/new') }}">{{ icon('plus') }}{{ t('radio.admin.new') }}</a>
        </div>
    </div>
    @include('admin/grid', ['grid' => $grid])
@endsection
