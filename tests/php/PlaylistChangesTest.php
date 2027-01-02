<?php

/**
 * Tests of what the settings form of a playlist changes.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\PlaylistChanges;
use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\PlaylistKind;
use PHPUnit\Framework\TestCase;

final class PlaylistChangesTest extends TestCase
{
    private const string STREAM = 'b129cc62-c984-45a1-950b-e2bbe2edfcf1';

    public function testOnlyWhatDiffersIsSent(): void
    {
        $playlist = new Playlist(self::STREAM, 'Night', self::STREAM, PlaylistKind::Tracks, true, [], 3, false);

        self::assertSame([], PlaylistChanges::read($playlist, ['name' => 'Night', 'stream' => self::STREAM, 'shuffle' => true]));
        self::assertSame(
            ['stream_id' => null, 'shuffle' => false],
            PlaylistChanges::read($playlist, ['name' => 'Night', 'stream' => '', 'shuffle' => false]),
        );
        self::assertSame(['name' => 'Late'], PlaylistChanges::read($playlist, ['name' => 'Late']));
    }

    public function testTheOrderOfTheCategoriesDoesNotMatter(): void
    {
        $playlist = new Playlist(self::STREAM, 'Mix', null, PlaylistKind::Categories, true, ['a', 'b'], 0, false);

        self::assertSame([], PlaylistChanges::read($playlist, ['name' => 'Mix', 'categories' => ['b', 'a']]));
        self::assertSame(['category_ids' => ['a']], PlaylistChanges::read($playlist, ['name' => 'Mix', 'categories' => ['a']]));
    }
}
