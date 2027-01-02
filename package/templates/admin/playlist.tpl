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
            @if($runtime)
                <div>
                    <dt>{{ t('radio.playlist.runtime') }}</dt>
                    <dd>@include('daries.radio-system::admin/playlist-runtime', ['stored' => $playlist->categoryIds, 'listed' => null, 'query' => []])</dd>
                </div>
            @endif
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

    @if($entries !== null)
        <section class="panel">
            <div class="rs-head">
                <div>
                    <h2>{{ t('radio.playlist.titles', ['n' => count($entries)]) }}</h2>
                    <p class="muted">{{ t('radio.playlist.total', ['time' => $total]) }}</p>
                </div>
                @if($adds)
                    <a class="btn btn-main" href="{{ url(sprintf('%s/add', $path)) }}">{{ icon('plus') }}{{ t('radio.playlist.add') }}</a>
                @endif
            </div>
            @if($entries === [])
                <p class="muted">{{ t('radio.playlist.no_titles') }}</p>
            @else
                @if($tooLong)
                    <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.playlist.error.too_long', ['n' => $max]) }}</span></p>
                @endif
                @if($sortable)
                    <form method="post" action="{{ url(sprintf('%s/titles', $path)) }}" data-guard data-radio-order>
                        {{ csrf() }}
                        <input type="hidden" name="base" value="{{ $base }}">
                        <input type="hidden" name="order" value="{{ $order }}">
                        <input type="hidden" name="emptied" value="">
                        <noscript><p class="note note-warn">{{ t('radio.playlist.noscript') }}</p></noscript>
                        @if($binned)
                            <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.playlist.binned') }}</span></p>
                        @endif
                @endif
                <ol class="sort">
                    @foreach($entries as $entry)
                        <li data-entry="{{ $entry['id'] }}">
                            @if($sortable)
                                @include('admin/grip', ['name' => $entry['name']])
                            @endif
                            <div class="sort-main">
                                @if($entry['url'] !== null)
                                    <a href="{{ url($entry['url']) }}">{{ $entry['name'] }}</a>
                                @else
                                    <span>{{ $entry['name'] }}</span>
                                @endif
                                <small class="box-where">{{ $entry['duration'] }}</small>
                                @if($entry['state'] !== 'ready')
                                    <span class="tag tag-off">{{ t(sprintf('radio.library.state.%s', $entry['state'])) }}</span>
                                @endif
                            </div>
                            @if($sortable)
                                <button type="button" class="btn rs-remove" data-remove hidden aria-label="{{ t('radio.playlist.remove_title', ['name' => $entry['name']]) }}" title="{{ t('radio.playlist.remove') }}">{{ icon('x') }}</button>
                            @endif
                        </li>
                    @endforeach
                </ol>
                @if($sortable)
                        <button class="btn btn-main">{{ t('radio.playlist.save_order') }}</button>
                    </form>
                @endif
            @endif
        </section>
    @endif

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
            @if(isset($form->fields['categories']))
                <p class="muted rs-runtime">{{ t('radio.playlist.runtime.selected') }} @include('daries.radio-system::admin/playlist-runtime', ['stored' => null, 'listed' => null, 'query' => []])<br><small>{{ t('radio.playlist.runtime.help') }}</small></p>
            @endif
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
