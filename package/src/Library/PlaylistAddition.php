<?php

/**
 * Which of the chosen titles a playlist gets from the library. Those already in it are skipped.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Daries\Radio\Tonveil\PlaylistDetail;
use Daries\Radio\Tonveil\PlaylistsApi;

final readonly class PlaylistAddition
{
    /** @param list<string> $media */
    private function __construct(
        public array $media,
        public int $contained,
        /** With them the playlist would get longer than it may be. */
        public bool $tooMany,
    ) {}

    /** @param list<string> $chosen ids of titles */
    public static function of(PlaylistDetail $playlist, array $chosen): self
    {
        $media = array_values(array_diff($chosen, $playlist->mediaIds()));

        return new self(
            $media,
            count($chosen) - count($media),
            $media !== [] && count($playlist->entries) + count($media) > PlaylistsApi::MAX_ITEMS,
        );
    }
}
