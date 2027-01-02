<?php

/**
 * How long lists of titles and the titles of categories run.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\PlaylistKind;
use Daries\Radio\Tonveil\PlaylistsApi;
use Daries\Radio\Tonveil\TonveilException;

final class PlaylistRuntime
{
    private const int PAGE = 500;

    /** After that the sum is not worth waiting for. */
    public const int SECONDS = 20;

    /**
     * The duration of each list of titles, as its own page counts it. One request for each.
     *
     * @param array<string, Playlist> $playlists
     *
     * @return array<string, int> milliseconds by playlist, without those which are gone or were not read in time
     *
     * @throws TonveilException
     */
    public static function lists(PlaylistsApi $api, array $playlists, int $seconds = self::SECONDS): array
    {
        $until = hrtime(true) + $seconds * 1_000_000_000;
        $sums = [];
        foreach ($playlists as $playlist) {
            if ($playlist->kind !== PlaylistKind::Tracks) {
                continue;
            }
            if ($playlist->count === 0) {
                $sums[$playlist->id] = 0;
            } elseif (hrtime(true) < $until) {
                try {
                    $sums[$playlist->id] = $api->find($playlist->id)->durationMs();
                } catch (TonveilException $e) {
                    if ($e->unknown || $e->apiCode !== 'not_found') {
                        throw $e;
                    }
                }
            }
        }

        return $sums;
    }

    /**
     * The titles which are ready to play, summed up by the categories they are in together. So each one
     * counts once, however many of its categories are chosen.
     *
     * @return list<array{list<string>, int, int}>|null categories, titles and milliseconds; null if not all were read in time
     *
     * @throws TonveilException
     */
    public static function categories(MediaApi $api, int $page = self::PAGE, int $seconds = self::SECONDS): ?array
    {
        $until = hrtime(true) + $seconds * 1_000_000_000;
        $titles = [];
        $offset = 0;
        do {
            if (hrtime(true) >= $until) {
                return null;
            }
            $answer = $api->page(state: 'ready', limit: $page, offset: $offset);
            foreach ($answer->items as $media) {
                $titles[$media->id] = $media;
            }
            $offset += $page;
        } while ($answer->items !== [] && $offset < $answer->total);

        $groups = [];
        foreach ($titles as $media) {
            $categories = $media->categoryIds;
            sort($categories);
            $key = implode(',', $categories);
            $groups[$key] ??= [$categories, 0, 0];
            $groups[$key][1]++;
            $groups[$key][2] += $media->durationMs;
        }

        return array_values($groups);
    }
}
