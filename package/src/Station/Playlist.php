<?php

/**
 * Playlist files for external players.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Station;

final class Playlist
{
    public const string TYPE = 'audio/x-mpegurl; charset=utf-8';

    /** M3U file with one stream. The address has passed StreamAddress and has no line breaks. */
    public static function m3u(string $title, string $address): string
    {
        // A line break in the name would add an entry of its own.
        $title = trim((string)preg_replace('/[\p{Cc}\x{2028}\x{2029}]+/u', ' ', $title));

        return \sprintf("#EXTM3U\n#EXTINF:-1,%s\n%s\n", $title, $address);
    }
}
