@extends('admin/layout')
@section('title', $station === null ? t('radio.admin.new') : $station->title)
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url('admin/radio/stations') }}">{{ icon('arrow-left', 16) }}{{ t('radio.stations') }}</a>
            <h1>{{ $station === null ? t('radio.admin.new') : $station->title }}</h1>
        </div>
        @if($station !== null)
            <div class="row">
                <a class="btn" href="{{ url($station->path()) }}">{{ icon('external-link') }}{{ t('radio.admin.view') }}</a>
            </div>
        @endif
    </div>
    <p class="note">{{ icon('shield') }}<span>{{ t('radio.admin.audience_note') }}</span></p>
    @if($station !== null && $station->streamId !== null)
        <section class="panel narrow">
            <h2>{{ t('radio.admin.stream') }}</h2>
            <p>{{ t('radio.admin.stream_note', ['name' => $station->streamName]) }}</p>
            <ul>
                @foreach($station->addresses() as $quality => $address)
                    <li>{{ t(sprintf('radio.quality.%s', $quality)) }}: <code>{{ $address }}</code></li>
                @endforeach
            </ul>
            @if(can('daries.radio-system.server'))
                <p><a class="btn" href="{{ url(sprintf('admin/radio/servers/%d/streams/%s', $station->serverId, $station->streamId)) }}">{{ icon('music') }}{{ t('radio.admin.stream_manage') }}</a></p>
            @endif
        </section>
    @endif
    <form method="post" action="{{ url(sprintf('admin/radio/stations/%s', $station === null ? 'new' : $station->id)) }}" class="panel narrow">
        {{ csrf() }}
        @include('form', ['form' => $form])
        <button class="btn btn-main">{{ t('save') }}</button>
    </form>
    @if($playing !== null)
        <section class="panel narrow">
            <h2>{{ t('radio.admin.status') }}</h2>
            <p>
                <span class="tag tag-{{ $playing->online ? 'active' : 'off' }}">
                    {{ t(sprintf('radio.status.%s', $playing->state())) }}
                </span>
            </p>
            @if($playing->title !== '')
                <p>{{ $playing->song() }}</p>
            @endif
            @if($playing->listeners !== null)
                <p class="muted">{{ t('radio.admin.listeners_now', ['n' => $playing->listeners]) }}</p>
            @endif
            @if($playing->checkedAt > 0)
                <p class="muted">{{ t('radio.admin.checked', ['time' => datetime($playing->checkedAt)]) }}</p>
            @endif
            @if($playing->error !== null)
                <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t(sprintf('radio.status.error.%s', $playing->error->value)) }}</span></p>
            @endif
        </section>
    @endif
    @if($station !== null)
        <section class="panel narrow danger-zone">
            <h2>{{ t('delete') }}</h2>
            <form method="post" action="{{ url(sprintf('admin/radio/stations/%d/delete', $station->id)) }}" data-confirm="{{ t('radio.admin.delete_confirm', ['name' => $station->title]) }}">
                {{ csrf() }}
                <button class="btn btn-danger">{{ t('delete') }}</button>
            </form>
        </section>
    @endif
@endsection
