@extends('admin/layout')
@section('title', t('radio.dj.new_on', ['server' => $server->name]))
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url('admin/radio/djs') }}">{{ icon('arrow-left', 16) }}{{ t('radio.djs') }}</a>
            <h1>{{ t('radio.dj.new_on', ['server' => $server->name]) }}</h1>
        </div>
    </div>
    @if(!$asked)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.dj.not_asked') }}</span></p>
    @endif
    <form method="post" action="{{ url(sprintf('admin/radio/djs/new/%d', $server->id)) }}" class="panel narrow">
        {{ csrf() }}
        @include('form', ['form' => $form])
        <button class="btn btn-main">{{ t('save') }}</button>
    </form>
@endsection
