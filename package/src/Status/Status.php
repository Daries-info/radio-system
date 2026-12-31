<?php

/**
 * What is known about a station.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Daries\Radio\Source\SourceError;

final readonly class Status
{
    /**
     * @param bool|null $online null if the server has not answered for a while
     * @param int $checkedAt when the server was asked last, 0 for never
     */
    public function __construct(
        public ?bool $online = null,
        public string $artist = '',
        public string $title = '',
        public ?int $listeners = null,
        public int $checkedAt = 0,
        public int $seenAt = 0,
        public ?SourceError $error = null,
        public ?int $songId = null,
        public string $djId = '',
        public string $djName = '',
    ) {}

    /** "online", "offline" or "unknown". */
    public function state(): string
    {
        return match ($this->online) {
            true => 'online',
            false => 'offline',
            null => 'unknown',
        };
    }

    /** "Artist - Title", or the title alone. */
    public function song(): string
    {
        return $this->artist === '' ? $this->title : \sprintf('%s - %s', $this->artist, $this->title);
    }
}
