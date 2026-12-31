<?php

/**
 * Tests of a station: address, visibility and stream addresses.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Source\SourceType;
use Daries\Radio\Station\Quality;
use Daries\Radio\Station\Station;
use Forenkern\User\Groups;
use Forenkern\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class StationTest extends TestCase
{
    public function testPathHasTheIdAndTheName(): void
    {
        self::assertSame('radio/station/7-radio-muenchen', $this->station(['id' => 7, 'title' => 'Radio München'])->path());
    }

    public function testPathWithoutSlugHasNoHyphen(): void
    {
        self::assertSame('radio/station/7', $this->station(['id' => 7, 'title' => '♫ ♫'])->path());
    }

    public function testHistoryNeedsAServerWhichTellsTitles(): void
    {
        self::assertTrue($this->station(['source' => 'icecast'])->hasHistory());
        self::assertFalse($this->station(['source' => 'icecast', 'show_history' => 0])->hasHistory());
        self::assertFalse($this->station(['source' => 'url'])->hasHistory());
        self::assertSame(1, $this->station(['history_days' => 0])->historyDays);
    }

    public function testBrokenRowsDoNotThrow(): void
    {
        $station = Station::fromRow(['source' => 'gone', 'color' => 'red;}', 'description' => null, 'url_normal' => 'nonsense']);

        self::assertSame(SourceType::Url, $station->source);
        self::assertSame(Station::DEFAULT_COLOR, $station->color);
        self::assertSame('', $station->description);
        self::assertSame('nonsense', $station->urlNormal);
        self::assertSame([], $station->addresses());
        self::assertNull($station->address(Quality::Normal));
    }

    public function testMissingQualitiesFallBackToNormal(): void
    {
        $station = $this->station(['url_high' => 'https://example.org/high', 'url_low' => 'http://example.org/list.m3u']);

        self::assertSame(['normal' => 'https://example.org/live', 'high' => 'https://example.org/high'], $station->addresses());
        self::assertSame('https://example.org/high', $station->address(Quality::High));
        self::assertSame('https://example.org/live', $station->address(Quality::Low));
    }

    public function testSecurePagesPlayHttpsOnly(): void
    {
        $station = $this->station(['url_low' => 'http://example.org/low', 'url_high' => 'HTTPS://example.org/high']);

        self::assertSame(['normal', 'low', 'high'], array_keys($station->playable(false)));
        self::assertSame(['normal', 'high'], array_keys($station->playable(true)));
    }

    /** @param list<int> $groups */
    #[DataProvider('audiences')]
    public function testAudience(string $audience, int $id, array $groups, bool $expected): void
    {
        self::assertSame($expected, $this->station(['audience' => $audience])->admits($this->user($id, $groups), true));
    }

    /** @return iterable<string, array{string, int, list<int>, bool}> */
    public static function audiences(): iterable
    {
        $guest = [0, [Groups::GUESTS]];
        $member = [5, [Groups::MEMBERS]];
        $grouped = [6, [Groups::MEMBERS, 9]];
        $owner = [1, [Groups::MEMBERS, Groups::OWNERS]];

        yield 'all, guest' => ['all', ...$guest, true];
        yield 'all, member' => ['all', ...$member, true];
        yield 'members, guest' => ['members', ...$guest, false];
        yield 'members, member' => ['members', ...$member, true];
        yield 'guests, guest' => ['guests', ...$guest, true];
        yield 'guests, member' => ['guests', ...$member, false];
        yield 'guests, owner' => ['guests', ...$owner, false];
        yield 'group, other member' => ['groups:9', ...$member, false];
        yield 'group, its member' => ['groups:9', ...$grouped, true];
        yield 'group, owner' => ['groups:9', ...$owner, true];
        yield 'unknown audience' => ['', ...$member, false];
    }

    public function testInactiveStationsAndMissingRightHide(): void
    {
        $member = $this->user(5, [Groups::MEMBERS]);

        self::assertFalse($this->station(['active' => 0])->admits($member, true));
        self::assertFalse($this->station([])->admits($member, false));
    }

    public function testLoginHelpsOnlyForActiveStationsWhichMembersCanSee(): void
    {
        self::assertTrue($this->station(['audience' => 'members'])->openToMembers());
        self::assertFalse($this->station(['audience' => 'guests'])->openToMembers());
        self::assertFalse($this->station(['active' => 0])->openToMembers());
    }

    /** @param array<string, mixed> $row */
    private function station(array $row): Station
    {
        return Station::fromRow($row + [
            'id' => 1,
            'title' => 'Test',
            'audience' => 'all',
            'active' => 1,
            'url_normal' => 'https://example.org/live',
        ]);
    }

    /**
     * A user without application and database: only what the audience looks at.
     *
     * @param list<int> $groups
     */
    private function user(int $id, array $groups): User
    {
        $class = new ReflectionClass(User::class);
        $user = $class->newInstanceWithoutConstructor();
        $class->getProperty('id')->setValue($user, $id);
        $class->getProperty('groupIds')->setValue($user, $groups);

        return $user;
    }
}
