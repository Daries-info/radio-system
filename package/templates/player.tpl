<!doctype html>
<html lang="{{ $app->language->code }}" data-scheme="{{ $app->styles->scheme($user) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>
        {{ t('radio.player.title') }} · {{ setting('site.name') }}
    </title>
    <link rel="icon" href="{{ $app->styles->image('icon') ?? asset('favicon.svg') }}">
    <link rel="stylesheet" href="{{ $app->styles->url('colors') }}">
    <link rel="stylesheet" href="{{ asset('css/base.css') }}">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
    <link rel="stylesheet" href="{{ $app->styles->url('site') }}">
    <link rel="stylesheet" href="{{ asset('packages/daries.radio-system/player.css') }}">
    <script src="{{ asset('packages/daries.radio-system/js/player.js') }}" defer></script>
</head>
<body
    class="rs-player @if($window)is-window @endif"
    data-base="{{ $app->request->base }}"
    data-window="{{ url('radio/player', ['window' => 1]) }}"
    data-requested="{{ $requested ? 1 : 0 }}"
    data-autoplay="{{ $autoplay ? 1 : 0 }}"
    data-text-play="{{ t('radio.player.play') }}"
    data-text-stop="{{ t('radio.player.stop') }}"
    data-text-resume="{{ t('radio.player.resume') }}"
    data-text-connecting="{{ t('radio.player.connecting') }}"
    data-text-playing="{{ t('radio.player.playing') }}"
    data-text-failed="{{ t('radio.player.failed') }}"
    data-text-offline="{{ t('radio.player.offline') }}"
    data-text-listeners="{{ t('radio.player.listeners') }}"
    data-poll="{{ setting('daries.radio-system.poll') }}">
    <main class="rs-deck">
        <button class="rs-play" type="button" aria-label="{{ t('radio.player.play') }}">
            <svg class="rs-icon-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg>
            <svg class="rs-icon-stop" viewBox="0 0 24 24" aria-hidden="true"><rect x="6.5" y="6.5" width="11" height="11" rx="1.5"/></svg>
        </button>
        <div class="rs-now">
            <a
                class="rs-name"
                href="{{ url($selected->path()) }}"
                target="{{ $window ? '_blank' : '_top' }}">{{ $selected->title }}</a>
            <p class="rs-track"><span class="rs-song"></span><span class="rs-count"></span></p>
            <p class="rs-state" role="status"></p>
            <a
                class="rs-details"
                href="{{ url($selected->path()) }}"
                target="{{ $window ? '_blank' : '_top' }}">{{ t('radio.player.details') }}</a>
        </div>
        <label class="rs-pick rs-station-pick">
            <span class="sr">{{ t('radio.player.station') }}</span>
            <select class="rs-stations">
                @foreach($stations as $station)
                    <option
                        value="{{ $station->id }}"
                        data-title="{{ $station->title }}"
                        data-color="{{ $station->color }}"
                        data-page="{{ url($station->path()) }}"
                        @if($station->source->hasStatus())data-status="{{ url(sprintf('radio/now/%d', $station->id)) }}"@endif
                        @foreach($station->playable($app->request->secure) as $quality => $address)data-{{ $quality }}="{{ $address }}" @endforeach
                        @if($station->id === $selected->id)selected@endif>{{ $station->title }}</option>
                @endforeach
            </select>
        </label>
        <label class="rs-pick rs-quality-pick">
            <span class="sr">{{ t('radio.player.quality') }}</span>
            <select
                class="rs-qualities"
                data-normal="{{ t('radio.quality.normal') }}"
                data-low="{{ t('radio.quality.low') }}"
                data-high="{{ t('radio.quality.high') }}"></select>
        </label>
        <label class="rs-volume">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h4l5-4v14l-5-4H4zM16 8.5a5 5 0 0 1 0 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>
            <span class="sr">{{ t('radio.player.volume') }}</span>
            <input class="rs-level" type="range" min="0" max="100" step="1" value="80">
        </label>
        @if(!$window)
            <button class="rs-tool rs-popout" type="button" title="{{ t('radio.player.window') }}" aria-label="{{ t('radio.player.window') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M18 14v5H5V6h5" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>
            </button>
            <button class="rs-tool rs-minimize" type="button" title="{{ t('radio.player.minimize') }}" aria-label="{{ t('radio.player.minimize') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 10l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>
            </button>
        @endif
    </main>
    @if(!$window)
        <button class="rs-expand" type="button" title="{{ t('radio.player.expand') }}" aria-label="{{ t('radio.player.expand') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18V5l11-2v13" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/></svg>
        </button>
    @endif
    <noscript>
        <audio controls preload="none" src="{{ $selected->playable($app->request->secure)['normal'] ?? '' }}"></audio>
    </noscript>
</body>
</html>
