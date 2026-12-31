@extends('admin/layout')
@section('title', t('radio.stream.export'))

@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url(sprintf('admin/radio/servers/%d/streams/%s', $server->id, $stream->id)) }}">{{ icon('arrow-left', 16) }}{{ $stream->name }}</a>
            <h1>{{ t('radio.stream.export') }}</h1>
        </div>
    </div>

    @if($problem !== null)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $problem }}</span></p>
    @endif

    <form method="post" action="{{ url(sprintf('admin/radio/servers/%d/streams/%s/history', $server->id, $stream->id)) }}" class="panel narrow">
        {{ csrf() }}
        <p class="muted">{{ t('radio.stream.export.help', ['zone' => $stream->timezone]) }}</p>
        @include('form', ['form' => $form])
        <button class="btn btn-main">{{ icon('download') }}{{ t('radio.stream.export.download') }}</button>
    </form>
@endsection
