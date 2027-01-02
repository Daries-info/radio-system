<?php

/**
 * A playlist with its entries in their order.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class PlaylistDetail
{
    /** @param list<PlaylistEntry> $entries */
    public function __construct(public Playlist $playlist, public array $entries) {}

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $items = $answer['items'] ?? null;
        if (!is_array($items)) {
            throw new TonveilException(TonveilError::Answer);
        }

        return new self(
            Playlist::fromAnswer($answer),
            array_values(array_map(static fn(mixed $item): PlaylistEntry => PlaylistEntry::fromAnswer(is_array($item) ? $item : []), $items)),
        );
    }

    /** Of all entries, in milliseconds. */
    public function durationMs(): int
    {
        return array_sum(array_map(static fn(PlaylistEntry $entry): int => $entry->media->durationMs, $this->entries));
    }

    /** @return list<string> ids of the titles, as often as they are in it */
    public function mediaIds(): array
    {
        return array_map(static fn(PlaylistEntry $entry): string => $entry->media->id, $this->entries);
    }
}
