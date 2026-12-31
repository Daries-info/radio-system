@extends('admin/layout')
@section('title', $server === null ? t('radio.server.new') : $server->name)
@section('content')
    <div class="head">
        <div>
            <a class="back" href="{{ url('admin/radio/servers') }}">{{ icon('arrow-left', 16) }}{{ t('radio.servers') }}</a>
            <h1>{{ $server === null ? t('radio.server.new') : $server->name }}</h1>
        </div>
        @if($server !== null)
            <div class="row">
                @if($server->mayBeAsked(time()) && $server->has('streams:read'))
                    <a class="btn" href="{{ url(sprintf('admin/radio/servers/%d/streams', $server->id)) }}">{{ icon('music') }}{{ t('radio.streams') }}</a>
                @endif
                <form method="post" action="{{ url(sprintf('admin/radio/servers/%d/check', $server->id)) }}">
                    {{ csrf() }}
                    <button class="btn">{{ icon('refresh-cw') }}{{ t('radio.server.check') }}</button>
                </form>
            </div>
        @endif
    </div>
    @if($server !== null)
        <section class="panel narrow">
            <h2>{{ t('radio.server.connection') }}</h2>
            <p>
                <span class="tag tag-{{ $server->state() === 'connected' ? 'active' : 'off' }}">{{ t(sprintf('radio.server.state.%s', $server->state())) }}</span>
            </p>
            @if($server->state() !== 'connected')
                <p class="note note-warn">
                    {{ icon('triangle-alert') }}<span>{{ t(sprintf('radio.server.hint.%s', $server->state()), ['version' => $minimum]) }}</span>
                </p>
            @endif
            @if($pending === null && $certificate !== null && $certificate->expired(time()))
                <p class="note note-warn">{{ icon('triangle-alert') }}<span>{{ t('radio.server.expired', ['date' => datetime($certificate->validTo)]) }}</span></p>
            @endif
            @if($server->envKey)
                <p class="note">{{ icon('info') }}<span>{{ t('radio.server.env_key') }}</span></p>
            @endif
            <dl class="kv">
                <div>
                    <dt>{{ t('radio.server.checked') }}</dt>
                    <dd>{{ datetime($server->checkedAt) }}</dd>
                </div>
                <div>
                    <dt>{{ t('radio.server.answered') }}</dt>
                    <dd>{{ datetime($server->okAt) }}</dd>
                </div>
                @if($server->role !== '')
                    <div>
                        <dt>{{ t('radio.server.version') }}</dt>
                        <dd>{{ $server->version === '' ? '–' : $server->version }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('radio.server.role') }}</dt>
                        <dd>{{ $server->role }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('radio.server.streams') }}</dt>
                        <dd>{{ $server->allStreams ? t('radio.server.streams_all') : t('radio.server.streams_some', ['n' => count($server->streamIds)]) }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('radio.server.permissions') }}</dt>
                        <dd>{{ implode(', ', $server->permissions) }}</dd>
                    </div>
                @endif
                @if($certificate !== null)
                    <div>
                        <dt>{{ t(sprintf('radio.server.trust.%s', $server->trust->value)) }}</dt>
                        <dd><code>{{ $certificate->fingerprint }}</code></dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif
    @if($pending !== null)
        <section class="panel narrow">
            <h2>{{ t($certificate === null ? 'radio.server.certificate_new' : 'radio.server.certificate_changed') }}</h2>
            <p>{{ t('radio.server.compare') }}</p>
            <p><code>docker compose logs app | grep fingerprint_sha256</code></p>
            <dl class="kv">
                <div>
                    <dt>{{ t('radio.server.fingerprint') }}</dt>
                    <dd><code>{{ $pending->fingerprint }}</code></dd>
                </div>
                @if($certificate !== null)
                    <div>
                        <dt>{{ t('radio.server.fingerprint_old') }}</dt>
                        <dd><code>{{ $certificate->fingerprint }}</code></dd>
                    </div>
                @endif
                <div>
                    <dt>{{ t('radio.server.subject') }}</dt>
                    <dd>{{ $pending->subject }}</dd>
                </div>
                <div>
                    <dt>{{ t('radio.server.valid') }}</dt>
                    <dd>{{ datetime($pending->validFrom) }} – {{ datetime($pending->validTo) }}</dd>
                </div>
            </dl>
            <form method="post" action="{{ url(sprintf('admin/radio/servers/%d/trust', $server->id)) }}">
                {{ csrf() }}
                <input type="hidden" name="fingerprint" value="{{ $pending->fingerprint }}">
                <button class="btn btn-main">{{ icon('shield-check') }}{{ t('radio.server.trust_this') }}</button>
            </form>
        </section>
    @endif
    <form method="post" action="{{ url(sprintf('admin/radio/servers/%s', $server === null ? 'new' : $server->id)) }}" class="panel narrow">
        {{ csrf() }}
        @include('form', ['form' => $form])
        <button class="btn btn-main">{{ t('save') }}</button>
    </form>
    @if($server !== null)
        <section class="panel narrow danger-zone">
            <h2>{{ t('delete') }}</h2>
            <form method="post" action="{{ url(sprintf('admin/radio/servers/%d/delete', $server->id)) }}" data-confirm="{{ $stations === [] ? t('radio.server.delete_confirm', ['name' => $server->name]) : t('radio.server.delete_confirm_stations', ['name' => $server->name, 'stations' => implode(', ', $stations)]) }}{{ $djs === 0 ? '' : ' ' . t('radio.server.delete_confirm_djs') }}">
                {{ csrf() }}
                <button class="btn btn-danger">{{ t('delete') }}</button>
            </form>
        </section>
    @endif
@endsection
