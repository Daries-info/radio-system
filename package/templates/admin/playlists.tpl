@extends('admin/layout')
@section('title', t('radio.playlists'))
@section('content')
    <div class="head">
        <div>
            @if($others)
                <a class="back" href="{{ url('admin/radio/playlists') }}">{{ icon('arrow-left', 16) }}{{ t('radio.servers') }}</a>
            @endif
            <h1>{{ t('radio.playlists') }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
        @if($problem === null && $creates)
            <div class="row">
                <a class="btn btn-main" href="{{ url(sprintf('%s/new', $path), ['kind' => 'tracks']) }}">{{ icon('plus') }}{{ t('radio.playlist.new_tracks') }}</a>
                <a class="btn" href="{{ url(sprintf('%s/new', $path), ['kind' => 'categories']) }}">{{ icon('folder') }}{{ t('radio.playlist.new_categories') }}</a>
            </div>
        @endif
    </div>

    @if($problem !== null)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $problem }}</span></p>
    @else
        <section class="grid panel">
            @if($rows === [])
                <p class="empty">{{ t('radio.playlist.none') }}</p>
            @else
                <div class="grid-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('radio.playlist.name') }}</th>
                                <th scope="col">{{ t('radio.playlist.kind') }}</th>
                                <th scope="col">{{ t('radio.playlist.content') }}</th>
                                <th scope="col">{{ t('radio.playlist.runtime') }}</th>
                                <th scope="col">{{ t('radio.playlist.order') }}</th>
                                <th scope="col">{{ t('radio.playlist.stream') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    <td data-label="{{ t('radio.playlist.name') }}"><span class="cell">
                                        <a href="{{ url($row['url']) }}">{{ $row['playlist']->name }}</a>
                                        @if($row['playlist']->default)
                                            <span class="tag tag-active">{{ t('radio.playlist.default') }}</span>
                                        @endif
                                        @if($row['empty'])
                                            <span class="tag tag-off">{{ t('radio.playlist.empty') }}</span>
                                        @endif
                                    </span></td>
                                    <td data-label="{{ t('radio.playlist.kind') }}"><span class="cell">{{ t(sprintf('radio.playlist.kind.%s', $row['playlist']->kind->value)) }}</span></td>
                                    <td data-label="{{ t('radio.playlist.content') }}"><span class="cell">{{ $row['content'] }}</span></td>
                                    <td data-label="{{ t('radio.playlist.runtime') }}"><span class="cell rs-nowrap">
                                        @if($row['playlist']->kind->value === 'tracks')
                                            @include('daries.radio-system::admin/playlist-runtime', ['list' => $path, 'stored' => null, 'listed' => $row['playlist']->id, 'query' => ['lists' => 1]])
                                        @else
                                            @include('daries.radio-system::admin/playlist-runtime', ['list' => $path, 'stored' => $row['playlist']->categoryIds, 'listed' => null, 'query' => ['lists' => 1]])
                                        @endif
                                    </span></td>
                                    <td data-label="{{ t('radio.playlist.order') }}"><span class="cell rs-nowrap">{{ t($row['playlist']->shuffle ? 'radio.playlist.order.shuffled' : 'radio.playlist.order.fixed') }}</span></td>
                                    <td data-label="{{ t('radio.playlist.stream') }}"><span class="cell rs-nowrap">{{ $row['owner'] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
@endsection
