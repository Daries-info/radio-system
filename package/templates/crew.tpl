@extends('layout')
@section('title', t('radio.crew.live'))
@section('content')
    <div class="head">
        <h1>{{ t('radio.crew') }}</h1>
    </div>
    @include('daries.radio-system::crew-tabs', ['tab' => 'live'])
    @if($note !== '')
        <p class="note" role="status">{{ icon('info') }}<span>{{ $note }}</span></p>
    @endif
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
                <p class="muted" data-part="next" @if($card['next'] === '')hidden@endif><span data-field="next">{{ $card['next'] }}</span></p>
                <p data-part="dj" @if($card['dj'] === '')hidden@endif><span data-field="dj">{{ $card['dj'] }}</span></p>
                @if($control)
                    <div class="rs-actions">
                        <form
                            method="post"
                            action="{{ url(sprintf('radio/crew/%d/skip', $card['id'])) }}"
                            data-part="skip"
                            @if(!$card['skip'])hidden@endif>
                            {{ csrf() }}
                            <input type="hidden" name="playback_id" value="{{ $card['playbackId'] }}" data-value="playbackId">
                            <button class="btn">{{ icon('redo-2', 16) }}{{ t('radio.crew.skip') }}</button>
                        </form>
                        <form
                            method="post"
                            action="{{ url(sprintf('radio/crew/%d/on-air', $card['id'])) }}"
                            data-part="onAir"
                            @if(!$card['onAir'])hidden@endif>
                            {{ csrf() }}
                            <input type="hidden" name="dj_id" value="{{ $card['djId'] }}" data-value="djId">
                            <button class="btn btn-main">{{ icon('play', 16) }}{{ t('radio.crew.on_air') }}</button>
                        </form>
                        <form
                            class="rs-kick"
                            method="post"
                            action="{{ url(sprintf('radio/crew/%d/disconnect', $card['id'])) }}"
                            data-part="disconnect"
                            data-confirm="{{ $card['question'] }}"
                            data-question="{{ $card['confirm'] }}"
                            @if(!$card['disconnect'])hidden@endif>
                            {{ csrf() }}
                            <input type="hidden" name="dj_id" value="{{ $card['djId'] }}" data-value="djId">
                            <input type="hidden" name="dj_state" value="{{ $card['djState'] }}" data-value="djState">
                            <label for="rs-block-{{ $card['id'] }}">{{ t('radio.crew.block') }}</label>
                            <select id="rs-block-{{ $card['id'] }}" name="block">
                                @foreach($blocks as $seconds => $label)
                                    <option value="{{ $seconds }}"@if($seconds === $block) selected@endif>{{ $label }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-danger">{{ icon('ban', 16) }}{{ t('radio.crew.disconnect') }}</button>
                        </form>
                    </div>
                @endif
            </section>
        @endforeach
    </div>
@endsection
