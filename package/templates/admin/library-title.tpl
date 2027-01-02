@extends('admin/layout')
@section('title', $media->title)
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url($list) }}">{{ icon('arrow-left', 16) }}{{ t('radio.library') }}</a>
            <h1>{{ $media->title }}</h1>
            <p class="muted">{{ $server->name }}</p>
        </div>
    </div>
    @if($note !== '')
        <p class="note note-warn" role="alert">{{ icon('triangle-alert') }}<span>{{ $note }}</span></p>
    @endif
    <section class="panel narrow">
        <p><span class="tag tag-{{ $media->state === 'ready' ? 'active' : 'off' }}">{{ t(sprintf('radio.library.state.%s', $media->state)) }}</span></p>
        @if($media->artistMissing)
            <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.library.needs_artist') }}</span></p>
        @endif
        @if($media->error !== '')
            <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $media->error }}</span></p>
        @endif
        <dl class="kv">
            <div>
                <dt>{{ t('radio.library.duration') }}</dt>
                <dd>{{ $duration }}</dd>
            </div>
            <div>
                <dt>{{ t('radio.library.size') }}</dt>
                <dd>{{ $size }}</dd>
            </div>
            <div>
                <dt>{{ t('radio.library.file_name') }}</dt>
                <dd>{{ $media->originalName }}</dd>
            </div>
            <div>
                <dt>{{ t('radio.library.categories') }}</dt>
                <dd>{{ $categories === [] ? '–' : implode(', ', $categories) }}</dd>
            </div>
        </dl>
    </section>
    @if($media->type === 'music')
        <section class="panel narrow">
            <h2>{{ t('radio.library.rotation') }}</h2>
            @if($rotationProblem !== '')
                <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ $rotationProblem }}</span></p>
            @else
                <p>{{ t('radio.rotation.today') }}: {{ t(sprintf('radio.rotation.level.%s', $media->rotationLevel->value)) }}</p>
                @if($rotation === [])
                    <p class="muted">{{ t('radio.rotation.none') }}</p>
                @else
                    <div class="grid-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('radio.rotation.days') }}</th>
                                    <th scope="col">{{ t('radio.rotation.level') }}</th>
                                    @if($writes && $media->state !== 'removed')
                                        <th><span class="sr">{{ t('grid.actions') }}</span></th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rotation as $range)
                                    <tr>
                                        <td data-label="{{ t('radio.rotation.days') }}"><span class="cell">{{ $range['shown'] }}</span></td>
                                        <td data-label="{{ t('radio.rotation.level') }}"><span class="cell">{{ t(sprintf('radio.rotation.level.%s', $range['level'])) }}</span></td>
                                        @if($writes && $media->state !== 'removed')
                                            <td class="grid-actions">
                                                <form method="post" action="{{ url(sprintf('%s/rotation/delete', $path)) }}">
                                                    {{ csrf() }}
                                                    <input type="hidden" name="from" value="{{ $range['from'] }}">
                                                    <input type="hidden" name="to" value="{{ $range['to'] }}">
                                                    <button class="btn">{{ t('radio.rotation.remove') }}</button>
                                                </form>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if($writes && $media->state !== 'removed')
                    <form method="post" action="{{ url(sprintf('%s/rotation', $path)) }}">
                        {{ csrf() }}
                        @include('form', ['form' => $rotationForm])
                        <button class="btn btn-main">{{ t('radio.rotation.add') }}</button>
                    </form>
                @endif
                <p class="muted">{{ t('radio.rotation.help') }}</p>
            @endif
        </section>
    @endif
    @if(!$writes)
        <p class="note">{{ icon('info') }}<span>{{ t('radio.library.read_only') }}</span></p>
    @elseif($media->state !== 'removed')
        <form method="post" action="{{ url($path) }}" class="panel narrow">
            {{ csrf() }}
            <input type="hidden" name="base" value="{{ $base }}">
            @include('form', ['form' => $form])
            @if(isset($form->fields['categories']))
                <input type="hidden" name="has_categories" value="1">
            @endif
            <button class="btn btn-main">{{ t('save') }}</button>
        </form>
        @if($available)
            @include('daries.radio-system::admin/upload-form', ['path' => $list, 'media' => $media->id])
        @else
            <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.upload.no_cron') }}</span></p>
        @endif
        <div class="rs-uploads narrow" data-upload-list></div>
        <section class="panel narrow danger-zone">
            <h2>{{ t('radio.library.remove') }}</h2>
            <p class="muted">{{ t('radio.library.remove_help') }}</p>
            <form method="post" action="{{ url(sprintf('%s/remove', $path)) }}" data-confirm="{{ t('radio.library.remove_confirm', ['name' => $media->title]) }}">
                {{ csrf() }}
                <button class="btn btn-danger">{{ t('radio.library.remove') }}</button>
            </form>
        </section>
    @else
        <section class="panel narrow">
            <form method="post" action="{{ url(sprintf('%s/restore', $path)) }}">
                {{ csrf() }}
                <button class="btn btn-main">{{ t('radio.library.restore') }}</button>
            </form>
        </section>
        <section class="panel narrow danger-zone">
            <h2>{{ t('radio.library.delete') }}</h2>
            <p class="muted">{{ t('radio.library.delete_help') }}</p>
            <form method="post" action="{{ url(sprintf('%s/delete', $path)) }}" data-confirm="{{ t('radio.library.delete_confirm', ['name' => $media->title]) }}">
                {{ csrf() }}
                <button class="btn btn-danger">{{ t('radio.library.delete') }}</button>
            </form>
        </section>
    @endif
@endsection
