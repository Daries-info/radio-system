@extends('admin/layout')
@section('title', $name)
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url('admin/radio/djs') }}">{{ icon('arrow-left', 16) }}{{ t('radio.djs') }}</a>
            <h1>{{ $name }}</h1>
        </div>
    </div>
    <section class="panel narrow">
        <p>
            <span class="tag tag-{{ $state->value === 'active' ? 'active' : 'off' }}">{{ t(sprintf('radio.dj.state.%s', $state->value)) }}</span>
        </p>
        @if($state->value !== 'active')
            <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t(sprintf('radio.dj.hint.%s', $state->value)) }}</span></p>
        @endif
        @if(!$manages)
            <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.dj.key_note', ['names' => $server->name]) }}</span></p>
        @endif
        <dl class="kv">
            <div>
                <dt>{{ t('radio.dj.server') }}</dt>
                <dd>{{ $server->name }}</dd>
            </div>
            <div>
                <dt>{{ t('radio.dj.username') }}</dt>
                <dd>{{ $account->username === '' ? '–' : $account->username }}</dd>
            </div>
        </dl>
        @if($state->value === 'moved')
            <form method="post" action="{{ url(sprintf('admin/radio/djs/%d/accept', $account->id)) }}">
                {{ csrf() }}
                <button class="btn btn-main">{{ t('radio.dj.accept') }}</button>
            </form>
        @endif
        @if($state->value === 'moved' || $state->value === 'missing')
            <form method="post" action="{{ url(sprintf('admin/radio/djs/%d/reset', $account->id)) }}" data-confirm="{{ t('radio.dj.reset_confirm') }}">
                {{ csrf() }}
                <button class="btn">{{ t('radio.dj.reset') }}</button>
            </form>
        @endif
    </section>
    @if($form !== null)
        <form method="post" action="{{ url(sprintf('admin/radio/djs/%d', $account->id)) }}" class="panel narrow">
            {{ csrf() }}
            @include('form', ['form' => $form])
            <button class="btn btn-main">{{ t('save') }}</button>
        </form>
        <section class="panel narrow danger-zone">
            <h2>{{ t('radio.dj.remove') }}</h2>
            <form method="post" action="{{ url(sprintf('admin/radio/djs/%d/delete', $account->id)) }}" data-confirm="{{ t('radio.dj.remove_confirm', ['name' => $name]) }}">
                {{ csrf() }}
                <button class="btn btn-danger">{{ t('radio.dj.remove') }}</button>
            </form>
        </section>
    @endif
@endsection
