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
        @if($playable)
            <p class="rs-action">
                <a
                    class="btn btn-main btn-l"
                    href="{{ url('radio/player', ['window' => 1, 'station' => $station->id, 'play' => 1]) }}"
                    target="radio-player"
                    data-radio-play="{{ $station->id }}">
                    {{ icon('play', 18) }}{{ t('radio.player.play') }}
                </a>
            </p>
        @elseif($externalOnly)
            <p class="muted">{{ t('radio.player.external_only') }}</p>
        @endif
        <h2>{{ t('radio.listen') }}</h2>
        @if($station->addresses() === [])
            <p class="muted">{{ t('radio.no_address') }}</p>
        @else
            <ul class="rs-streams">
                @foreach($station->addresses() as $quality => $address)
                    <li>
                        <label for="rs-{{ $quality }}">{{ t(sprintf('radio.quality.%s', $quality)) }}</label>
                        <div class="rs-stream">
                            <input id="rs-{{ $quality }}" value="{{ $address }}" readonly>
                            <button class="btn" type="button" data-copy="rs-{{ $quality }}" data-done="{{ t('radio.copied') }}">
                                {{ icon('copy', 16) }}<span>{{ t('radio.copy') }}</span>
                            </button>
                            <a
                                class="btn btn-main"
                                href="{{ url(sprintf('radio/station/%d/listen.m3u', $station->id), $quality === 'normal' ? [] : ['quality' => $quality]) }}">
                                {{ icon('play', 16) }}{{ t('radio.m3u') }}
                            </a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
