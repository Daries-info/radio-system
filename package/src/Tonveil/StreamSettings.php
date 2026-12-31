<?php

/**
 * The settings of a stream, between the form of the website and the API.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final class StreamSettings
{
    public const array BITRATES = [128, 192, 256, 320];
    public const array FORMATS = ['mp3', 'aac', 'opus'];

    /** Ports are left out when empty: Tonveil then chooses or keeps them. */
    private const array PORTS = ['dj_port', 'listener_port'];

    /**
     * @param array<string, mixed> $values of the form, by the field names of the API
     * @return array<string, mixed>
     */
    public static function fromForm(array $values): array
    {
        $data = [
            'name' => (string)$values['name'],
            'description' => (string)$values['description'],
            'timezone' => (string)$values['timezone'],
            'autodj_enabled' => (bool)$values['autodj_enabled'],
            'default_bitrate' => (int)$values['default_bitrate'],
            'listener_formats' => array_values(array_intersect(self::FORMATS, (array)$values['listener_formats'])),
            'listener_bitrates' => array_values(array_intersect(self::BITRATES, array_map(intval(...), (array)$values['listener_bitrates']))),
            'opus_titles' => (bool)$values['opus_titles'],
            'crossfade_ms' => (int)$values['crossfade_ms'],
            'grace_seconds' => (int)$values['grace_seconds'],
            'max_wait_seconds' => (string)$values['max_wait_seconds'] === '' ? null : (int)$values['max_wait_seconds'],
            'dj_buffer_ms' => (int)$values['dj_buffer_ms'],
        ];
        foreach (self::PORTS as $port) {
            if ((string)$values[$port] !== '') {
                $data[$port] = (int)$values[$port];
            }
        }

        return $data;
    }

    /**
     * What a form shows, the defaults of Tonveil for a new stream.
     *
     * @return array<string, mixed>
     */
    public static function values(?Stream $stream): array
    {
        return [
            'name' => $stream->name ?? '',
            'description' => $stream->description ?? '',
            'timezone' => $stream->timezone ?? 'UTC',
            'listener_port' => $stream->listenerPort ?? '',
            'dj_port' => $stream->djPort ?? '',
            'autodj_enabled' => $stream->autodjEnabled ?? true,
            'default_bitrate' => $stream->defaultBitrate ?? 128,
            'listener_formats' => $stream->listenerFormats ?? self::FORMATS,
            'listener_bitrates' => array_map(strval(...), $stream->listenerBitrates ?? self::BITRATES),
            'opus_titles' => $stream->opusTitles ?? false,
            'crossfade_ms' => $stream->crossfadeMs ?? 0,
            'grace_seconds' => $stream->graceSeconds ?? 60,
            'max_wait_seconds' => $stream === null ? '' : ($stream->maxWaitSeconds ?? ''),
            'dj_buffer_ms' => $stream->djBufferMs ?? 2000,
        ];
    }

    /**
     * Only what differs, so that nothing else is overwritten.
     *
     * @param array<string, mixed> $data of fromForm()
     * @return array<string, mixed>
     */
    public static function changes(Stream $stream, array $data): array
    {
        $current = self::fromForm(self::values($stream));

        return array_filter($data, static fn(mixed $value, string $key): bool => $current[$key] !== $value, ARRAY_FILTER_USE_BOTH);
    }
}
