@extends('admin/layout')
@section('title', t('radio.library'))
@section('content')
    <div class="head">
        <div>
            <h1>{{ t('radio.library') }}</h1>
            <p class="muted">{{ t('radio.library.intro') }}</p>
        </div>
    </div>
    <section class="panel narrow">
        @if($servers === [])
            <p class="muted">{{ t('radio.library.no_server') }}</p>
        @else
            <ul>
                @foreach($servers as $server)
                    <li><a href="{{ url(sprintf('admin/radio/library/%d', $server->id)) }}">{{ $server->name }}</a></li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
