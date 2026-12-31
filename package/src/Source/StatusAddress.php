<?php

/**
 * Checks the settings for the status page of a server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

use Daries\Radio\Station\StreamAddress;

final class StatusAddress
{
    /** Streams of one station, each of them can cost a request. */
    public const int MAX_STREAMS = 5;

    /** An address of a server, a path in front of the status page is allowed for proxies. */
    public static function isServer(string $address): bool
    {
        return !str_contains($address, '?') && StreamAddress::error($address) === null;
    }

    /**
     * Stream numbers, ports or mounts, separated by commas. Null if they cannot be used.
     *
     * @return list<string>|null
     */
    public static function streams(SourceType $type, string $text): ?array
    {
        $streams = array_values(array_unique(array_filter(
            array_map(trim(...), explode(',', $text)),
            static fn(string $stream): bool => $stream !== '',
        )));
        $valid = static fn(string $stream): bool => match ($type) {
            SourceType::Url, SourceType::Tonveil => true,
            SourceType::Shoutcast2 => preg_match('/^[1-9]\d{0,2}\z/', $stream) === 1,
            SourceType::Shoutcast1 => preg_match('/^[1-9]\d{0,4}\z/', $stream) === 1 && (int)$stream <= 65535,
            SourceType::Icecast => preg_match('~^/[^\s\p{C}?#\\\\]{0,100}\z~u', $stream) === 1,
        };

        return count($streams) <= self::MAX_STREAMS && array_all($streams, $valid) ? $streams : null;
    }
}
