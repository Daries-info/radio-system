<?php

/**
 * A title which a station has played.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

final readonly class Play
{
    public function __construct(
        public int $songId,
        public string $artist,
        public string $title,
        public int $startedAt,
    ) {}

    /** "Artist - Title", or the title alone. */
    public function song(): string
    {
        return $this->artist === '' ? $this->title : \sprintf('%s - %s', $this->artist, $this->title);
    }
}
