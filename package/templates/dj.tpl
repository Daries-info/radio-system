@extends('layout')
@section('title', t('radio.dj.access'))
@section('content')
    <div class="head">
        <h1>{{ t('radio.dj.access') }}</h1>
    </div>
    <p class="note">{{ icon('info') }}<span>{{ t('radio.dj.programs') }}</span></p>
    @if($cards === [])
        <section class="panel">
            <p class="muted">{{ t('radio.dj.none') }}</p>
        </section>
    @endif
    @foreach($cards as $card)
        <section class="panel">
            <h2>{{ $card['name'] }}</h2>
            @if(!$card['available'])
                <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.dj.error.unavailable') }}</span></p>
            @endif
            @if($card['stations'] === [])
                <p class="muted">{{ t('radio.dj.no_access') }}</p>
            @else
                <ul class="rs-streams">
                    @foreach($card['stations'] as $station)
                        <li>
                            <label for="rs-dj-{{ $station['id'] }}">{{ $station['title'] }}</label>
                            @if($station['address'] === '')
                                <p class="muted">{{ t('radio.dj.no_port') }}</p>
                            @else
                                <div class="rs-stream">
                                    <input id="rs-dj-{{ $station['id'] }}" value="{{ $station['address'] }}" readonly>
                                    <button class="btn" type="button" data-copy="rs-dj-{{ $station['id'] }}" data-done="{{ t('radio.copied') }}">
                                        {{ icon('copy', 16) }}<span>{{ t('radio.copy') }}</span>
                                    </button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if($card['fingerprint'] !== '')
                <div class="field rs-fingerprint">
                    <label for="rs-fp-{{ $card['server'] }}">{{ t('radio.dj.fingerprint') }}</label>
                    <div class="rs-stream">
                        <input id="rs-fp-{{ $card['server'] }}" value="{{ $card['fingerprint'] }}" readonly>
                        <button class="btn" type="button" data-copy="rs-fp-{{ $card['server'] }}" data-done="{{ t('radio.copied') }}">
                            {{ icon('copy', 16) }}<span>{{ t('radio.dj.copy_fingerprint') }}</span>
                        </button>
                    </div>
                </div>
            @endif
            <form method="post" action="{{ url(sprintf('radio/dj/%d', $card['server'])) }}">
                {{ csrf() }}
                <div class="field">
                    <label for="rs-user-{{ $card['server'] }}">{{ t('radio.dj.your_username') }}</label>
                    @if($card['exists'])
                        <input id="rs-user-{{ $card['server'] }}" value="{{ $card['username'] }}" readonly autocomplete="off">
                    @else
                        <input id="rs-user-{{ $card['server'] }}" name="username" maxlength="64" pattern="[A-Za-z0-9_.\-]{1,64}" required autocomplete="off" autocapitalize="off">
                        <p class="help">{{ t('radio.dj.username_help') }}</p>
                    @endif
                </div>
                <div class="field">
                    <label for="rs-pass-{{ $card['server'] }}">{{ t($card['exists'] ? 'radio.dj.new_password' : 'radio.dj.password') }}</label>
                    <input id="rs-pass-{{ $card['server'] }}" type="password" name="password" minlength="{{ $min }}" maxlength="{{ $max }}" required autocomplete="new-password">
                    <p class="help">{{ t($card['exists'] ? 'radio.dj.change_help' : 'radio.dj.password_help', ['min' => $min]) }}</p>
                </div>
                <button class="btn btn-main">{{ t('save') }}</button>
            </form>
        </section>
    @endforeach
@endsection
