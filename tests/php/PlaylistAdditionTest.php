<?php

/**
 * Tests of adding chosen titles to a playlist.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\PlaylistAddition;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\PlaylistDetail;
use Daries\Radio\Tonveil\PlaylistEntry;
use Daries\Radio\Tonveil\PlaylistKind;
use Daries\Radio\Tonveil\PlaylistsApi;
use PHPUnit\Framework\TestCase;

final class PlaylistAdditionTest extends TestCase
{
    public function testTitlesWhichAreInItAreSkipped(): void
    {
        $addition = PlaylistAddition::of($this->playlist(['a', 'b']), ['b', 'c']);

        self::assertSame(['c'], $addition->media);
        self::assertSame(1, $addition->contained);
        self::assertFalse($addition->tooMany);
        self::assertSame([], PlaylistAddition::of($this->playlist(['a']), ['a'])->media);
    }

    public function testAPlaylistDoesNotGetLongerThanAllowed(): void
    {
        $full = $this->playlist(array_map(strval(...), range(1, PlaylistsApi::MAX_ITEMS)));

        self::assertTrue(PlaylistAddition::of($full, ['new'])->tooMany);
        self::assertFalse(PlaylistAddition::of($full, ['1'])->tooMany);
    }

    /** @param list<string> $media */
    private function playlist(array $media): PlaylistDetail
    {
        return new PlaylistDetail(
            new Playlist('p', 'Night', null, PlaylistKind::Tracks, false, [], count($media), false),
            array_map(
                static fn(string $id): PlaylistEntry => new PlaylistEntry($id, new Media($id, '', 0, 'music', 'ready', 'Blue Hour', 'The Waves', '', '', null, 1000, null, null, null, null, '', false, '')),
                $media,
            ),
        );
    }
}
