@extends('layout')
@section('title', t('radio.history.title', ['station' => $station->title]))
@section('content')
    <div class="head">
        <div class="rs-title">
            <a class="back" href="{{ url($station->path()) }}">{{ icon('arrow-left', 16) }}{{ $station->title }}</a>
            <h1>{{ t('radio.history') }}</h1>
        </div>
    </div>
    @if($preview)
        <p class="note note-warn">{{ icon('eye') }}<span>{{ t('radio.preview') }}</span></p>
    @endif
    <section class="panel rs-station rs-days" style="--rs-color: {{ $station->color }}">
        @if($days === [])
            <p class="muted">{{ t('radio.history.empty') }}</p>
        @endif
        @foreach($days as $day)
            <h2>{{ $day['heading'] }}</h2>
            <ol class="rs-plays">
                @foreach($day['plays'] as $play)
                    <li><span class="rs-time muted">{{ $play['time'] }}</span><span class="rs-played">{{ $play['song'] }}</span></li>
                @endforeach
            </ol>
        @endforeach
        @if($pages > 1)
            <nav class="rs-pages">
                @if($page < $pages)
                    <a class="btn" href="{{ url($station->historyPath(), ['page' => $page + 1]) }}">{{ t('radio.history.earlier') }}</a>
                @endif
                @if($page > 1)
                    <a class="btn" href="{{ url($station->historyPath(), $page === 2 ? [] : ['page' => $page - 1]) }}">{{ t('radio.history.later') }}</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
