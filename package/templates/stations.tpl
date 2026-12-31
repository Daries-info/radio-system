@extends('layout')
@section('title', t('radio.title'))
@section('content')
    <div class="head">
        <h1>{{ t('radio.title') }}</h1>
    </div>
    @if($stations === [])
        <section class="panel">
            <p class="muted">{{ t('radio.empty') }}</p>
        </section>
    @else
        <ul class="rs-grid">
            @foreach($stations as $station)
                <li>
                    <a class="rs-card" href="{{ url($station->path()) }}" style="--rs-color: {{ $station->color }}">
                        {{ icon('music', 22) }}
                        <span class="rs-text">
                            <strong>{{ $station->title }}</strong>
                            @if($station->description !== '')
                                <span class="rs-excerpt muted">{{ $station->description }}</span>
                            @endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
