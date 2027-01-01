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
        <form class="panel narrow" method="post" data-radio-upload="{{ url(sprintf('%s/upload', $path)) }}" data-state="{{ url(sprintf('%s/uploads', $path)) }}"
            data-text-sending="{{ t('radio.upload.sending_to_website') }}" data-text-done="{{ t('radio.upload.received') }}"
            data-text-failed="{{ t('radio.upload.interrupted') }}" data-text-session="{{ t('radio.upload.session') }}">
            {{ csrf() }}
            <p class="muted">{{ t('radio.upload.help') }}</p>
            <div class="field">
                <label for="upload-type">{{ t('radio.library.field.type') }}</label>
                <select id="upload-type" name="type">
                    @foreach($types as $type)
                        <option value="{{ $type }}">{{ t(sprintf('radio.library.type.%s', $type)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="upload-files">{{ t('radio.upload.files') }}</label>
                <input type="file" id="upload-files" name="files" accept="{{ $formats }}" multiple required>
            </div>
            <noscript><p class="note note-warn">{{ t('radio.upload.noscript') }}</p></noscript>
            <button class="btn btn-main">{{ t('radio.upload.start') }}</button>
            <p class="note note-warn" data-upload-alert role="alert" hidden></p>
            <ul data-upload-queue></ul>
        </form>
    @endif
    <div data-upload-list>
        @include('daries.radio-system::admin/upload-list', ['rows' => $rows, 'path' => $path])
    </div>
@endsection
