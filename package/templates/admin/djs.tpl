@extends('admin/layout')
@section('title', t('radio.djs'))
@section('content')
    <div class="head">
        <div>
            <h1>{{ t('radio.djs') }}</h1>
            <p class="muted">{{ t('radio.dj.intro') }}</p>
        </div>
        <div class="row">
            @foreach($servers as $server)
                <a class="btn btn-main" href="{{ url(sprintf('admin/radio/djs/new/%d', $server->id)) }}">{{ icon('plus') }}{{ t('radio.dj.new_on', ['server' => $server->name]) }}</a>
            @endforeach
        </div>
    </div>
    @if($refused !== [])
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.dj.key_note', ['names' => implode(', ', $refused)]) }}</span></p>
    @endif
    @include('admin/grid', ['grid' => $grid])
@endsection
