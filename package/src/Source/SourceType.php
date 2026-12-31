<?php

/**
 * Where the data of a station comes from.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

enum SourceType: string
{
    /** Stream addresses entered by hand. */
    case Url = 'url';
    case Shoutcast2 = 'shoutcast2';
    case Shoutcast1 = 'shoutcast1';
    case Icecast = 'icecast';
    /** A stream of a managed server, asked through its API. */
    case Tonveil = 'tonveil';

    /** Whether the server can tell title and listeners. */
    public function hasStatus(): bool
    {
        return $this !== self::Url;
    }

    /** Null if there is no status page to ask. */
    public function source(): ?StationSource
    {
        return match ($this) {
            self::Url, self::Tonveil => null,
            self::Shoutcast2 => new Shoutcast2Source(),
            self::Shoutcast1 => new Shoutcast1Source(),
            self::Icecast => new IcecastSource(),
        };
    }
}
