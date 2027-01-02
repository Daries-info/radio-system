@extends('admin/layout')
@section('title', t('radio.playlists'))
@section('content')
    <div class="head">
        <div>
            <h1>{{ t('radio.playlists') }}</h1>
            <p class="muted">{{ t('radio.playlist.intro') }}</p>
        </div>
    </div>
    <section class="panel narrow">
        @if($servers === [])
            <p class="muted">{{ t('radio.playlist.no_server') }}</p>
        @else
            <ul>
                @foreach($servers as $server)
                    <li><a href="{{ url(sprintf('admin/radio/playlists/%d', $server->id)) }}">{{ $server->name }}</a></li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
