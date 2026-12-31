@extends('layout')
@section('title', $station->title)
@section('content')
    <div class="head">
        <div class="rs-title">
            @if($overview)
                <a class="back" href="{{ url('radio') }}">{{ icon('arrow-left', 16) }}{{ t('radio.all') }}</a>
            @endif
            <h1>{{ $station->title }}</h1>
        </div>
    </div>
    @if($preview)
        <p class="note note-warn">{{ icon('eye') }}<span>{{ t('radio.preview') }}</span></p>
    @endif
    <section class="panel rs-station" style="--rs-color: {{ $station->color }}">
        @if($station->description !== '')
            <p class="rs-description">{{ $station->description }}</p>
        @endif
    </section>
@endsection
