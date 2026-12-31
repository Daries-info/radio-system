<?php

/**
 * Tests of the playlist files.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Station\Playlist;
use PHPUnit\Framework\TestCase;

final class PlaylistTest extends TestCase
{
    public function testHasTheNameAndTheAddress(): void
    {
        self::assertSame(
            "#EXTM3U\n#EXTINF:-1,Radio München\nhttps://example.org/live\n",
            Playlist::m3u('Radio München', 'https://example.org/live'),
        );
    }

    public function testLineBreaksInTheNameAreRemoved(): void
    {
        self::assertSame(
            "#EXTM3U\n#EXTINF:-1,Radio http://evil.example.org One\nhttps://example.org/live\n",
            Playlist::m3u("Radio\r\nhttp://evil.example.org\u{2028}One\n", 'https://example.org/live'),
        );
    }
}
