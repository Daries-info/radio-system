<form method="post" class="panel narrow" data-radio-upload="{{ url(sprintf('%s/upload', $path)) }}"
    data-state="{{ url(sprintf('%s/uploads', $path), $media === '' ? [] : ['media' => $media]) }}" data-media="{{ $media }}"
    @if($media !== '') data-text-confirm="{{ t('radio.upload.replace_confirm') }}" @endif
    data-text-sending="{{ t('radio.upload.sending_to_website') }}" data-text-done="{{ t('radio.upload.received') }}"
    data-text-failed="{{ t('radio.upload.interrupted') }}" data-text-session="{{ t('radio.upload.session') }}">
    {{ csrf() }}
    @if($media === '')
        <p class="muted">{{ t('radio.upload.help') }}</p>
        <div class="field">
            <label for="upload-type">{{ t('radio.library.field.type') }}</label>
            <select id="upload-type" name="type">
                @foreach($types as $type)
                    <option value="{{ $type }}">{{ t(sprintf('radio.library.type.%s', $type)) }}</option>
                @endforeach
            </select>
        </div>
    @else
        <h2>{{ t('radio.upload.replace') }}</h2>
        <p class="muted">{{ t('radio.upload.replace_help') }}</p>
    @endif
    <div class="field">
        <label for="upload-files">{{ $media === '' ? t('radio.upload.files') : t('radio.upload.file') }}</label>
        <input type="file" id="upload-files" name="files" accept="{{ $formats }}" @if($media === '') multiple @endif required>
    </div>
    <noscript><p class="note note-warn">{{ t('radio.upload.noscript') }}</p></noscript>
    <button class="btn btn-main">{{ $media === '' ? t('radio.upload.start') : t('radio.upload.replace') }}</button>
    <p class="note note-warn" data-upload-alert role="alert" hidden></p>
    <ul data-upload-queue></ul>
</form>
