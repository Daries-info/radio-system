@extends('admin/layout')
@section('title', $playlist->name)
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url($list) }}">{{ icon('arrow-left', 16) }}{{ t('radio.playlists') }}</a>
            <h1>{{ $playlist->name }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
        @if($creates)
            <div class="row">
                <a class="btn" href="{{ url(sprintf('%s/new', $list), ['copy' => $playlist->id]) }}">{{ icon('copy') }}{{ t('radio.playlist.copy') }}</a>
            </div>
        @endif
    </div>

    @if($playlist->default)
        <p class="note">{{ icon('info') }}<span>{{ t('radio.playlist.default_help') }}</span></p>
    @elseif(!$changes)
        <p class="note">{{ icon('info') }}<span>{{ t('radio.playlist.read_only') }}</span></p>
    @endif

    <section class="panel narrow">
        <dl class="kv">
            <div>
                <dt>{{ t('radio.playlist.kind') }}</dt>
                <dd>{{ t(sprintf('radio.playlist.kind.%s', $playlist->kind->value)) }}</dd>
            </div>
            <div>
                <dt>{{ t('radio.playlist.content') }}</dt>
                <dd>{{ $content }}</dd>
            </div>
            <div>
                <dt>{{ t('radio.playlist.order') }}</dt>
                <dd>{{ t($playlist->shuffle ? 'radio.playlist.order.shuffled' : 'radio.playlist.order.fixed') }}</dd>
            </div>
            <div>
                <dt>{{ t('radio.playlist.stream') }}</dt>
                <dd>{{ $owner }}</dd>
            </div>
        </dl>
    </section>

    @if($changes)
        <form method="post" action="{{ url($path) }}" class="panel narrow">
            {{ csrf() }}
            <h2>{{ t('radio.playlist.settings') }}</h2>
            @if(isset($form->fields['stream']))
                <input type="hidden" name="has_stream" value="1">
            @endif
            @if(isset($form->fields['categories']))
                <input type="hidden" name="has_categories" value="1">
            @endif
            @include('form', ['form' => $form])
            <button class="btn btn-main">{{ t('save') }}</button>
        </form>
        <section class="panel narrow danger-zone">
            <h2>{{ t('radio.playlist.delete') }}</h2>
            <p class="muted">{{ t('radio.playlist.delete_help') }}</p>
            <form method="post" action="{{ url(sprintf('%s/delete', $path)) }}" data-confirm="{{ t('radio.playlist.delete_confirm', ['name' => $playlist->name]) }}">
                {{ csrf() }}
                <button class="btn btn-danger">{{ t('radio.playlist.delete') }}</button>
            </form>
        </section>
    @endif
@endsection
