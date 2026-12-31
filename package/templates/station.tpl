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
    <section
        class="panel rs-station"
        style="--rs-color: {{ $station->color }}"
        @if($live)
            data-radio-live="{{ $station->id }}"
            data-url="{{ url(sprintf('radio/now/%d/recent', $station->id)) }}"
            data-base="{{ $app->request->base }}"
            data-poll="{{ setting('daries.radio-system.poll') }}"
            data-text-offline="{{ t('radio.player.offline') }}"
            data-text-unknown="{{ t('radio.now.unknown') }}"
            data-text-listeners="{{ t('radio.player.listeners') }}"
        @endif>
        @if($station->description !== '')
            <p class="rs-description">{{ $station->description }}</p>
        @endif
        @if($status !== null)
            <h2>{{ t('radio.now') }}</h2>
            <p class="rs-onair">
                <strong class="rs-song">
                    @if($status->online === false)
                        {{ t('radio.player.offline') }}
                    @elseif($status->title === '')
                        {{ t('radio.now.unknown') }}
                    @else
                        {{ $status->song() }}
                    @endif
                </strong>
                @if($station->showListeners)
                    <span class="rs-count muted">
                        @if($status->listeners !== null)
                            {{ t('radio.player.listeners', ['n' => $status->listeners]) }}
                        @endif
                    </span>
                @endif
            </p>
            <p class="rs-dj" @if($dj === null)hidden@endif>
                <span class="muted">{{ t('radio.dj.on_air') }}</span>
                <span class="rs-dj-avatar">
                    @if($dj !== null)
                        {{ new \Forenkern\View\Html($dj['avatar']) }}
                    @endif
                </span>
                <a class="rs-dj-name" @if($dj !== null && $dj['url'] !== '')href="{{ $dj['url'] }}"@endif>{{ $dj === null ? '' : $dj['name'] }}</a>
            </p>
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
    </section>
    @if($station->hasHistory())
        <section class="panel">
            <h2>{{ t('radio.recent') }}</h2>
            <ol class="rs-plays">
                @foreach($plays as $play)
                    <li><span class="rs-time muted">{{ $play['time'] }}</span><span class="rs-played">{{ $play['song'] }}</span></li>
                @endforeach
            </ol>
            <p class="rs-none muted" @if($plays !== [])hidden@endif>{{ t('radio.recent.empty') }}</p>
            <p class="rs-more"><a class="btn" href="{{ url($station->historyPath()) }}">{{ icon('clock', 16) }}{{ t('radio.history') }}</a></p>
        </section>
    @endif
    <section class="panel">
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
