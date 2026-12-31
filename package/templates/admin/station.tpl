@extends('admin/layout')
@section('title', $station === null ? t('radio.admin.new') : $station->title)
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url('admin/radio/stations') }}">{{ icon('arrow-left', 16) }}{{ t('radio.stations') }}</a>
            <h1>{{ $station === null ? t('radio.admin.new') : $station->title }}</h1>
        </div>
        @if($station !== null)
            <div class="row">
                <a class="btn" href="{{ url($station->path()) }}">{{ icon('external-link') }}{{ t('radio.admin.view') }}</a>
            </div>
        @endif
    </div>
    <p class="note">{{ icon('shield') }}<span>{{ t('radio.admin.audience_note') }}</span></p>
    <form method="post" action="{{ url(sprintf('admin/radio/stations/%s', $station === null ? 'new' : $station->id)) }}" class="panel narrow">
        {{ csrf() }}
        @include('form', ['form' => $form])
        <button class="btn btn-main">{{ t('save') }}</button>
    </form>
    @if($station !== null)
        <section class="panel narrow danger-zone">
            <h2>{{ t('delete') }}</h2>
            <form method="post" action="{{ url(sprintf('admin/radio/stations/%d/delete', $station->id)) }}" data-confirm="{{ t('radio.admin.delete_confirm', ['name' => $station->title]) }}">
                {{ csrf() }}
                <button class="btn btn-danger">{{ t('delete') }}</button>
            </form>
        </section>
    @endif
@endsection
