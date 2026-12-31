@extends('admin/layout')
@section('title', t('radio.streams'))

@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url(sprintf('admin/radio/servers/%d', $server->id)) }}">{{ icon('arrow-left', 16) }}{{ $server->name }}</a>
            <h1>{{ t('radio.streams') }}</h1>
        </div>
        @if($canCreate)
            <div class="row">
                <a class="btn btn-main" href="{{ url(sprintf('admin/radio/servers/%d/streams/new', $server->id)) }}">{{ icon('plus') }}{{ t('radio.stream.new') }}</a>
            </div>
        @endif
    </div>

    @if($problem !== null)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $problem }}</span></p>
    @else
        <section class="grid panel">
            @if($streams === [])
                <p class="empty">{{ t('radio.stream.none') }}</p>
            @else
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ t('radio.stream.field.name') }}</th>
                            <th scope="col">{{ t('radio.stream.state') }}</th>
                            <th scope="col">{{ t('radio.stream.program') }}</th>
                            <th scope="col">{{ t('radio.admin.listeners') }}</th>
                            <th scope="col">{{ t('radio.stream.field.listener_port') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($streams as $row)
                            <tr>
                                <td data-label="{{ t('radio.stream.field.name') }}"><span class="cell"><a href="{{ url(sprintf('admin/radio/servers/%d/streams/%s', $server->id, $row['stream']->id)) }}">{{ $row['stream']->name }}</a></span></td>
                                <td data-label="{{ t('radio.stream.state') }}"><span class="cell"><span class="tag tag-{{ $row['status']->running ? 'active' : 'off' }}">{{ t($row['status']->running ? 'radio.stream.running' : 'radio.stream.stopped') }}</span></span></td>
                                <td data-label="{{ t('radio.stream.program') }}"><span class="cell">{{ t(sprintf('radio.stream.program.%s', $row['status']->program)) }}</span></td>
                                <td data-label="{{ t('radio.admin.listeners') }}"><span class="cell">{{ $row['status']->listeners }}</span></td>
                                <td data-label="{{ t('radio.stream.field.listener_port') }}"><span class="cell">{{ $row['stream']->listenerPort }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif
@endsection
