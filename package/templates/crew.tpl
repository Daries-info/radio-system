@extends('layout')
@section('title', t('radio.crew.live'))
@section('content')
    <div class="head">
        <h1>{{ t('radio.crew') }}</h1>
    </div>
    @include('daries.radio-system::crew-tabs', ['tab' => 'live'])
    <div
        data-radio-crew
        data-url="{{ url('radio/crew/live') }}"
        data-text-lost="{{ t('radio.crew.lost') }}"
        data-text-stale="{{ t('radio.crew.stale') }}"
        data-text-changed="{{ t('radio.crew.changed') }}">
        <p class="note note-warn" data-crew-alert role="alert" hidden><span></span></p>
        @if($cards === [])
            <section class="panel">
                <p class="muted">{{ t('radio.crew.empty') }}</p>
            </section>
        @endif
        @foreach($cards as $card)
            <section class="panel rs-station" style="--rs-color: {{ $card['color'] }}" data-card="{{ $card['id'] }}">
                <h2>{{ $card['title'] }}</h2>
                <p class="note note-warn" data-part="note" @if($card['note'] === '')hidden@endif><span data-field="note">{{ $card['note'] }}</span></p>
                <p class="rs-state">
                    <span class="tag tag-{{ $card['running'] ? 'active' : 'off' }}" data-part="state" data-field="state" @if($card['state'] === '')hidden@endif>{{ $card['state'] }}</span>
                    <span data-field="program">{{ $card['program'] }}</span>
                    <span class="muted" data-field="listeners">{{ $card['listeners'] }}</span>
                </p>
                <p class="rs-onair" data-part="song" @if($card['song'] === '')hidden@endif><strong data-field="song">{{ $card['song'] }}</strong></p>
                <p data-part="dj" @if($card['dj'] === '')hidden@endif><span data-field="dj">{{ $card['dj'] }}</span></p>
            </section>
        @endforeach
    </div>
@endsection
