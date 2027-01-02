<?php

/**
 * Tests of reading the new order of a playlist.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\PlaylistOrder;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\PlaylistEntry;
use PHPUnit\Framework\TestCase;

final class PlaylistOrderTest extends TestCase
{
    public function testMovedEntriesSetTheListAnew(): void
    {
        $order = PlaylistOrder::read($this->entries(), 'e3,e1,e2', false) ?? self::fail('Not read');

        self::assertTrue($order->moved);
        self::assertFalse($order->onlyRemoves());
        self::assertSame(['m1', 'm1', 'm2'], $order->mediaIds());
    }

    public function testOnlyTakingOutKeepsTheOthers(): void
    {
        $order = PlaylistOrder::read($this->entries(), 'e1,e3', false) ?? self::fail('Not read');

        self::assertTrue($order->onlyRemoves());
        self::assertSame(['e2'], $order->removed);
    }

    public function testTheSameOrderChangesNothing(): void
    {
        self::assertFalse(PlaylistOrder::read($this->entries(), 'e1,e2,e3', false)?->changed());
        self::assertFalse(PlaylistOrder::read([], '', false)?->changed());
    }

    public function testAnEmptyOrderMustSayThatAllWereTakenOut(): void
    {
        self::assertNull(PlaylistOrder::read($this->entries(), '', false));
        $order = PlaylistOrder::read($this->entries(), '', true) ?? self::fail('Not read');
        self::assertFalse($order->onlyRemoves());
        self::assertSame([], $order->mediaIds());
        self::assertNull(PlaylistOrder::read($this->entries(), 'e1', true));
    }

    public function testForeignAndRepeatedIdsDoNotFit(): void
    {
        self::assertNull(PlaylistOrder::read($this->entries(), 'e1,e9', false));
        self::assertNull(PlaylistOrder::read($this->entries(), 'e1,e1', false));
    }

    public function testATitleInTheBinIsLeftOutAndChangesTheFingerprint(): void
    {
        $entries = [$this->entry('e1', 'm1'), $this->entry('e2', 'm2', 'removed')];
        $order = PlaylistOrder::read($entries, 'e2,e1', false) ?? self::fail('Not read');

        self::assertSame(['m1'], $order->mediaIds());
        self::assertNotSame(PlaylistOrder::fingerprint($entries), PlaylistOrder::fingerprint([$entries[0], $this->entry('e2', 'm2')]));
    }

    /** @return list<PlaylistEntry> the first title twice */
    private function entries(): array
    {
        return [$this->entry('e1', 'm1'), $this->entry('e2', 'm2'), $this->entry('e3', 'm1')];
    }

    private function entry(string $id, string $media, string $state = 'ready'): PlaylistEntry
    {
        return new PlaylistEntry($id, new Media($media, '', 0, 'music', $state, 'Blue Hour', 'The Waves', '', '', null, 1000, null, null, null, null, '', false, ''));
    }
}
