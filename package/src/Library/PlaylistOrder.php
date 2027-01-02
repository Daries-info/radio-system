<?php

/**
 * The new order of a playlist, as the page sent it, against its entries.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Daries\Radio\Tonveil\PlaylistEntry;

final readonly class PlaylistOrder
{
    /**
     * @param list<PlaylistEntry> $kept in the new order
     * @param list<string> $removed ids of the entries which were taken out
     * @param bool $moved whether those kept are in another order
     */
    private function __construct(public array $kept, public array $removed, public bool $moved) {}

    /**
     * Stands for what the page showed: the entries in their order, and which are in the bin.
     *
     * @param list<PlaylistEntry> $entries
     */
    public static function fingerprint(array $entries): string
    {
        $parts = array_map(
            static fn(PlaylistEntry $entry): string => \sprintf('%s:%d', $entry->id, (int)($entry->media->state === 'removed')),
            $entries,
        );

        return hash('sha256', implode(' ', $parts));
    }

    /**
     * @param list<PlaylistEntry> $entries as they are now
     * @param string $order ids of entries, separated by commas
     * @param bool $emptied all were taken out. An empty order alone does not say so, it may just be missing.
     * @return self|null null if the order does not fit the entries
     */
    public static function read(array $entries, string $order, bool $emptied): ?self
    {
        $ids = $order === '' ? [] : explode(',', $order);
        if ($ids === [] ? !$emptied && $entries !== [] : $emptied) {
            return null;
        }
        $left = array_column($entries, null, 'id');
        $kept = [];
        foreach ($ids as $id) {
            if (!isset($left[$id])) {
                return null;
            }
            $kept[] = $left[$id];
            unset($left[$id]);
        }
        $removed = array_map(strval(...), array_keys($left));
        $before = array_values(array_filter(array_column($entries, 'id'), static fn(string $id): bool => !isset($left[$id])));

        return new self($kept, $removed, array_column($kept, 'id') !== $before);
    }

    public function changed(): bool
    {
        return $this->moved || $this->removed !== [];
    }

    /** Whether taking single entries out is enough, which keeps the ids of the others. */
    public function onlyRemoves(): bool
    {
        return !$this->moved && $this->removed !== [] && $this->kept !== [];
    }

    /** @return list<string> titles which set the list anew. Tonveil takes none from the bin. */
    public function mediaIds(): array
    {
        $playable = array_filter($this->kept, static fn(PlaylistEntry $entry): bool => $entry->media->state !== 'removed');

        return array_values(array_map(static fn(PlaylistEntry $entry): string => $entry->media->id, $playable));
    }
}
