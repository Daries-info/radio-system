@extends('admin/layout')
@section('title', $stream === null ? t('radio.stream.new') : $stream->name)

@section('content')
    @set($base, sprintf('admin/radio/servers/%d/streams', $server->id))
    <div class="head">
        <div>
            <a class="back" href="{{ url($base) }}">{{ icon('arrow-left', 16) }}{{ t('radio.streams') }}</a>
            <h1>{{ $stream === null ? t('radio.stream.new') : $stream->name }}</h1>
        </div>
        @if($stream !== null)
            <div class="row">
                <a class="btn" href="{{ url(sprintf('%s/%s/history', $base, $stream->id)) }}">{{ icon('download') }}{{ t('radio.stream.export') }}</a>
                @if(!$mayAdopt)
                @elseif($station === null)
                    <form method="post" action="{{ url(sprintf('%s/%s/adopt', $base, $stream->id)) }}">
                        {{ csrf() }}
                        <button class="btn btn-main">{{ icon('plus') }}{{ t('radio.stream.adopt') }}</button>
                    </form>
                @else
                    <a class="btn" href="{{ url(sprintf('admin/radio/stations/%d', $station->id)) }}">{{ icon('external-link') }}{{ t('radio.stream.station') }}</a>
                @endif
            </div>
        @endif
    </div>

    @if($problem !== null)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $problem }}</span></p>
    @endif

    @if($stream !== null && $state !== null)
        <section class="panel narrow">
            <h2>{{ t('radio.stream.state') }}</h2>
            <p>
                <span class="tag tag-{{ $state->running ? 'active' : 'off' }}">{{ t($state->running ? 'radio.stream.running' : 'radio.stream.stopped') }}</span>
                {{ t(sprintf('radio.stream.program.%s', $state->program)) }}
            </p>
            @if($state->title !== '' && $state->running)
                <p>{{ $state->title }}</p>
            @endif
            <p class="muted">{{ t('radio.admin.listeners_now', ['n' => $state->listeners]) }}</p>
            @if($state->restartRequired)
                <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.stream.restart_required') }}</span></p>
            @endif
            @if($state->lastError !== '')
                <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $state->lastError }}</span></p>
            @endif
            @if($server->has('streams:control'))
                <div class="row">
                    @if(!$state->running)
                        <form method="post" action="{{ url(sprintf('%s/%s/start', $base, $stream->id)) }}">
                            {{ csrf() }}
                            <button class="btn btn-main">{{ icon('play') }}{{ t('radio.stream.start') }}</button>
                        </form>
                    @else
                        <form method="post" action="{{ url(sprintf('%s/%s/restart', $base, $stream->id)) }}" data-confirm="{{ t('radio.stream.restart_confirm', ['name' => $stream->name]) }}">
                            {{ csrf() }}
                            <button class="btn">{{ icon('refresh-cw') }}{{ t('radio.stream.restart') }}</button>
                        </form>
                        <form method="post" action="{{ url(sprintf('%s/%s/stop', $base, $stream->id)) }}" data-confirm="{{ t('radio.stream.stop_confirm', ['name' => $stream->name]) }}">
                            {{ csrf() }}
                            <button class="btn btn-danger">{{ t('radio.stream.stop') }}</button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    @endif

    @if($server->has('streams:write'))
        <form method="post" action="{{ url(sprintf('%s/%s', $base, $stream === null ? 'new' : $stream->id)) }}" class="panel narrow">
            {{ csrf() }}
            @include('form', ['form' => $form])
            <button class="btn btn-main">{{ t('save') }}</button>
        </form>
        @if($stream !== null)
            <section class="panel narrow danger-zone">
                <h2>{{ t('delete') }}</h2>
                <form method="post" action="{{ url(sprintf('%s/%s/delete', $base, $stream->id)) }}" data-confirm="{{ $station === null ? t('radio.stream.delete_confirm', ['name' => $stream->name]) : t('radio.stream.delete_confirm_station', ['name' => $stream->name, 'station' => $station->title]) }}">
                    {{ csrf() }}
                    <button class="btn btn-danger">{{ t('delete') }}</button>
                </form>
            </section>
        @endif
    @else
        <p class="muted">{{ t('radio.stream.read_only') }}</p>
    @endif
@endsection
