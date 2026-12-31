<?php

/**
 * Where listeners reach a stream, by quality.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final class StreamAddresses
{
    /**
     * Normal is the stream as it is. High and low are the highest and lowest MP3 bitrate
     * above and below it, empty if the stream offers none.
     *
     * @return array{url_normal: string, url_low: string, url_high: string}
     */
    public static function of(Server $server, Stream $stream, ?int $port = null): array
    {
        $address = \sprintf(
            '%s://%s:%d/stream',
            $server->streamHttps ? 'https' : 'http',
            $server->streamHost(),
            $port ?? $stream->listenerPort,
        );
        $bitrates = in_array('mp3', $stream->listenerFormats, true) ? $stream->listenerBitrates : [];
        $variant = static fn(array $offered, callable $pick): string => $offered === []
            ? ''
            : \sprintf('%s?format=mp3&bitrate=%d', $address, $pick($offered));
        $default = $stream->defaultBitrate;

        return [
            'url_normal' => $address,
            'url_low' => $variant(array_filter($bitrates, static fn(int $bitrate): bool => $bitrate < $default), min(...)),
            'url_high' => $variant(array_filter($bitrates, static fn(int $bitrate): bool => $bitrate > $default), max(...)),
        ];
    }
}
