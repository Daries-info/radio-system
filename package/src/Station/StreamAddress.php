<?php

/**
 * Checks stream addresses.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Station;

use Daries\Radio\HostName;

/**
 * Accepts http and https with a host name or an IPv4 address, without credentials
 * and fragment. Path and query are free, Shoutcast uses addresses like "/;".
 */
final class StreamAddress
{
    public const int MAX_LENGTH = 250;

    private const array PLAYLISTS = ['.m3u', '.m3u8', '.pls', '.asx', '.xspf'];

    /** Null if the address can be used. */
    public static function error(string $address): ?AddressError
    {
        // Spaces and control characters would add lines to a playlist file.
        if (mb_strlen($address) > self::MAX_LENGTH
            || preg_match('~[\s\p{C}\\\\]~u', $address) !== 0
            || preg_match('~^https?://(?<host>[^/?#:@\[\]]+)(?::(?<port>\d{1,5}))?(?<path>/[^?#]*)?(?:\?[^#]*)?\z~i', $address, $parts) !== 1
        ) {
            return AddressError::Invalid;
        }

        $port = $parts['port'] ?? '';
        if (!HostName::isValid($parts['host']) || ($port !== '' && ((int)$port < 1 || (int)$port > 65535))) {
            return AddressError::Invalid;
        }

        $path = strtolower($parts['path'] ?? '');

        return array_any(self::PLAYLISTS, static fn(string $end): bool => str_ends_with($path, $end)) ? AddressError::Playlist : null;
    }
}
