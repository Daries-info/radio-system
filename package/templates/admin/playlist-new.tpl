@extends('admin/layout')
@section('title', t($source === null ? sprintf('radio.playlist.new_%s', $kind->value) : 'radio.playlist.copy'))
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url($list) }}">{{ icon('arrow-left', 16) }}{{ t('radio.playlists') }}</a>
            <h1>{{ t($source === null ? sprintf('radio.playlist.new_%s', $kind->value) : 'radio.playlist.copy') }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
    </div>
    <form method="post" action="{{ url(sprintf('%s/new', $list)) }}" class="panel narrow">
        {{ csrf() }}
        <input type="hidden" name="kind" value="{{ $kind->value }}">
        @if($source !== null)
            <input type="hidden" name="copy" value="{{ $source->id }}">
            <p class="muted">{{ t('radio.playlist.copy_help') }}</p>
        @endif
        @include('form', ['form' => $form])
        @if(isset($form->fields['categories']))
            <p class="muted rs-runtime">{{ t('radio.playlist.runtime.selected') }} @include('daries.radio-system::admin/playlist-runtime', ['stored' => null, 'listed' => null, 'query' => []])<br><small>{{ t('radio.playlist.runtime.help') }}</small></p>
        @endif
        <button class="btn btn-main">{{ t('radio.playlist.create') }}</button>
    </form>
@endsection
