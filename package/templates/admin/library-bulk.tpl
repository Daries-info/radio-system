@extends('admin/layout')
@section('title', t(sprintf('radio.bulk.action.%s', $action->value)))
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url($back) }}">{{ icon('arrow-left', 16) }}{{ t('radio.library') }}</a>
            <h1>{{ t(sprintf('radio.bulk.action.%s', $action->value)) }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
    </div>
    @if($missing > 0)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.bulk.missing', ['n' => $missing]) }}</span></p>
    @endif
    @if($other > 0)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.bulk.not_music', ['n' => $other]) }}</span></p>
    @endif
    <section class="panel narrow">
        <h2>{{ t('radio.bulk.titles', ['n' => count($titles)]) }}</h2>
        <ul>
            @foreach($titles as $title)
                <li>{{ $title->artist === '' ? $title->title : sprintf('%s – %s', $title->artist, $title->title) }}</li>
            @endforeach
        </ul>
    </section>
    <form method="post" action="{{ url(sprintf('%s/bulk/run', $path)) }}" class="panel narrow">
        {{ csrf() }}
        <input type="hidden" name="action" value="{{ $action->value }}">
        @foreach($titles as $title)
            <input type="hidden" name="ids[]" value="{{ $title->id }}">
        @endforeach
        @foreach($hidden as $key => $value)
            <input type="hidden" name="{{ sprintf('filter_%s', $key) }}" value="{{ $value }}">
        @endforeach
        @if($action->value === 'rotation')
            <p class="muted">{{ t('radio.bulk.rotation_help') }}</p>
        @endif
        @include('form', ['form' => $form])
        <button class="btn btn-main">{{ t('radio.bulk.run') }}</button>
    </form>
@endsection
