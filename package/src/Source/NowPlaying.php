<?php

/**
 * What a station is playing.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

final readonly class NowPlaying
{
    private const int MAX_LISTENERS = 10_000_000;

    public function __construct(
        public bool $online,
        public string $artist = '',
        public string $title = '',
        public ?int $listeners = null,
        /** The DJ on air, only Tonveil tells it. */
        public string $djId = '',
        public string $djName = '',
    ) {}

    /**
     * From the raw values of a server. Without an artist the title is split at the first " - ".
     * The values have to be UTF-8.
     */
    public static function from(bool $online, string $artist, string $title, mixed $listeners): self
    {
        $artist = ForeignText::clean($artist);
        $title = ForeignText::clean($title);
        if ($artist === '' && str_contains($title, ' - ')) {
            [$artist, $title] = array_map(trim(...), explode(' - ', $title, 2));
        }
        if ($title === '') {
            [$artist, $title] = ['', $artist];
        }

        return new self($online, $online ? $artist : '', $online ? $title : '', self::count($listeners));
    }

    /** Null for anything which is not a plausible number of listeners. */
    private static function count(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^\s*\d{1,9}\s*\z/', $value) === 1)) {
            return null;
        }
        $count = (int)$value;

        return $count >= 0 && $count <= self::MAX_LISTENERS ? $count : null;
    }
}
