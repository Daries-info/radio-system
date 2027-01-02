<?php

/**
 * What the settings form of a playlist changes.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Daries\Radio\Tonveil\Playlist;

final class PlaylistChanges
{
    /**
     * Only what differs. A field which the form did not have is left as it is.
     *
     * @param array{name: string, stream?: string, shuffle?: bool, categories?: list<string>} $input "" as stream means all
     * @return array<string, mixed> fields of PlaylistUpdate
     */
    public static function read(Playlist $playlist, array $input): array
    {
        $changes = [];
        if ($input['name'] !== $playlist->name) {
            $changes['name'] = $input['name'];
        }
        if (isset($input['stream'])) {
            $stream = $input['stream'] === '' ? null : $input['stream'];
            if ($stream !== $playlist->streamId) {
                $changes['stream_id'] = $stream;
            }
        }
        if (isset($input['shuffle']) && $input['shuffle'] !== $playlist->shuffle) {
            $changes['shuffle'] = $input['shuffle'];
        }
        if (isset($input['categories'])) {
            $chosen = $input['categories'];
            $current = $playlist->categoryIds;
            sort($chosen);
            sort($current);
            if ($chosen !== $current) {
                $changes['category_ids'] = $chosen;
            }
        }

        return $changes;
    }
}
