@extends('admin/layout')
@section('title', t('radio.upload'))
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url($list) }}">{{ icon('arrow-left', 16) }}{{ t('radio.library') }}</a>
            <h1>{{ t('radio.upload') }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
    </div>
    @if(!$available)
        <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.upload.no_cron') }}</span></p>
    @else
        @include('daries.radio-system::admin/upload-form', ['media' => ''])
    @endif
    <div class="rs-uploads" data-upload-list>
        @include('daries.radio-system::admin/upload-list', ['rows' => $rows, 'path' => $path, 'media' => ''])
    </div>
@endsection
