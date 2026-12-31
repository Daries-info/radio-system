<?php

/**
 * Tests of the comparison of the DJ accounts, against SQLite in memory and the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Dj\DjAccount;
use Daries\Radio\Dj\DjAccounts;
use Daries\Radio\Dj\DjLock;
use Daries\Radio\Dj\DjSync;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Tonveil\Stream;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class DjSyncTest extends TonveilTestCase
{
    private const string DJ = 'bbbbbbbb-0000-4000-8000-000000000001';
    private const string FOREIGN = 'cccccccc-0000-4000-8000-000000000001';
    private const string OTHER_STREAM = 'dddddddd-0000-4000-8000-000000000001';

    private DjAccounts $accounts;
    private FakeMembers $members;
    private int $station;
    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->servers->record($this->server, ['permissions' => 'djs:read,djs:write', 'all_streams' => 1]);
        $this->reload();
        $this->station = new StreamSync($this->stations, $this->servers, $this->clients())->adopt($this->server, Stream::fromAnswer($this->stream()));
        $this->accounts = new DjAccounts($this->db);
        $this->members = new FakeMembers();
        $this->members->add(7, 'Mia');
        $this->remote([self::DJ => $this->dj()]);
    }

    public function testALinkedAccountGetsTheNameAndTheStationsOfTheWebsite(): void
    {
        $this->remote([self::DJ => $this->dj(['stream_ids' => [self::OTHER_STREAM]]), self::FOREIGN => $this->dj(['id' => self::FOREIGN, 'stream_ids' => [self::OTHER_STREAM]])]);
        $id = $this->linked();

        self::assertTrue($this->sync()->server($this->server));

        self::assertSame(['Mia', [self::STREAM]], [$this->account(self::DJ)['display_name'], $this->account(self::DJ)['stream_ids']]);
        // Accounts which the website does not manage stay as they are.
        self::assertSame([self::OTHER_STREAM], $this->account(self::FOREIGN)['stream_ids']);
        self::assertSame('', $this->accounts->find($id)?->syncError);
    }

    public function testWithoutTheRightEveryStreamIsRevoked(): void
    {
        $this->linked();
        $this->sync()->server($this->server);

        $this->members->add(7, 'Mia', allowed: false);
        $this->sync()->server($this->server);

        self::assertSame([], $this->account(self::DJ)['stream_ids']);
        self::assertTrue($this->account(self::DJ)['enabled']);
    }

    public function testARightWhichIsLostBeforeTheGrantGivesNothing(): void
    {
        $this->linked();
        $this->members->loseAfter(7, 2);

        $this->sync()->server($this->server);

        self::assertSame([], $this->account(self::DJ)['stream_ids']);
    }

    public function testARemovedAccountIsDeletedOnTheServer(): void
    {
        $id = $this->linked();

        $this->accounts->remove($id);
        $this->sync()->server($this->server);

        self::assertArrayNotHasKey(self::DJ, $this->fake->state()['djs']);
        self::assertNull($this->accounts->find($id));
    }

    public function testADeletionWaitsUntilTheServerAnswers(): void
    {
        $id = $this->linked();
        $this->accounts->remove($id);
        $this->servers->record($this->server, ['retry_at' => $this->now + 30]);
        $this->reload();

        $this->sync()->server($this->server);
        self::assertNotNull($this->accounts->find($id));

        $this->now += 7200;
        $this->sync()->server($this->server);
        self::assertNull($this->accounts->find($id));
        self::assertArrayNotHasKey(self::DJ, $this->fake->state()['djs']);
    }

    public function testAnAccountWhichIsAlreadyGoneCountsAsDeleted(): void
    {
        $id = $this->linked();
        $this->accounts->remove($id);
        $this->remote([]);

        $this->sync()->server($this->server);

        self::assertNull($this->accounts->find($id));
    }

    public function testADeletedMemberCountsAsRemoved(): void
    {
        $id = $this->linked();
        $this->members->remove(7);

        $this->sync()->server($this->server);

        self::assertNull($this->accounts->find($id));
        self::assertArrayNotHasKey(self::DJ, $this->fake->state()['djs']);
    }

    public function testAMissingAccountIsKeptAndMarked(): void
    {
        $id = $this->linked();
        $this->remote([]);

        $this->sync()->server($this->server);

        $account = $this->accounts->find($id);
        self::assertSame([self::DJ, 'missing'], [$account?->djId, $account?->syncError]);
    }

    public function testRowsOfAnotherAddressAreLeftAlone(): void
    {
        $id = $this->linked(address: 'old.example.org:9443');
        $this->accounts->remove($id);
        $before = count($this->fake->requests());

        $this->sync()->server($this->server);

        self::assertNotNull($this->accounts->find($id));
        self::assertSame(['/api/v1/djs'], array_column(array_slice($this->fake->requests(), $before), 'path'));
    }

    public function testAnAccountWhoseCreationWasNotAnsweredIsFoundByItsToken(): void
    {
        $id = $this->accounts->add($this->server->id, 7, $this->server->address()->label());
        $this->accounts->setStations($id, [$this->station]);
        $this->accounts->claim($id, $this->now, 30);
        $token = (string)$this->accounts->find($id)?->token;
        $this->remote([self::DJ => $this->dj(['display_name' => $token, 'username' => 'mia'])]);

        $this->sync()->server($this->server);

        $account = $this->accounts->find($id);
        self::assertSame([self::DJ, 'mia', $this->now], [$account?->djId, $account?->username, $account?->passwordSetAt]);
        self::assertSame(['Mia', [self::STREAM]], [$this->account(self::DJ)['display_name'], $this->account(self::DJ)['stream_ids']]);
    }

    public function testARemovalDuringTheCreationWaitsForTheAccount(): void
    {
        $id = $this->accounts->add($this->server->id, 7, $this->server->address()->label());
        $this->accounts->claim($id, $this->now, 30);
        $this->accounts->remove($id);

        $this->sync()->server($this->server);
        self::assertNotNull($this->accounts->find($id));

        $this->now += 121;
        $this->sync()->server($this->server);
        self::assertNull($this->accounts->find($id));
    }

    public function testAKeyRestrictedToStreamsSendsNothing(): void
    {
        $this->linked();
        $this->servers->record($this->server, ['all_streams' => 0]);
        $this->reload();
        $before = count($this->fake->requests());

        $this->sync()->server($this->server);

        self::assertCount($before, $this->fake->requests());
    }

    public function testOnlyOneRunAtATime(): void
    {
        $this->linked();
        $clock = fn(): int => $this->now;
        $lock = DjLock::acquire($this->db, $this->server->id, $clock);

        self::assertNotNull($lock);
        self::assertFalse($this->sync()->server($this->server));
        $this->now += 61;
        self::assertFalse($lock->renew());
        self::assertTrue($this->sync()->server($this->server));
    }

    private function sync(): DjSync
    {
        return new DjSync($this->db, $this->clients(), $this->members, fn(): int => $this->now);
    }

    private function reload(): void
    {
        $this->server = $this->servers->find($this->server->id) ?? self::fail('Not stored');
    }

    private function linked(?string $address = null): int
    {
        $id = $this->accounts->add($this->server->id, 7, $address ?? $this->server->address()->label(), self::DJ, 'mia');
        $this->accounts->setStations($id, [$this->station]);

        return $id;
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function dj(array $changes = []): array
    {
        return $changes + ['id' => self::DJ, 'username' => 'mia', 'display_name' => 'mia', 'enabled' => true, 'stream_ids' => [], 'password' => 'x'];
    }

    /** @param array<string, array<string, mixed>> $djs */
    private function remote(array $djs): void
    {
        $this->fake->set(['streams' => [self::STREAM => $this->stream(), self::OTHER_STREAM => $this->stream(['id' => self::OTHER_STREAM])], 'djs' => (object)$djs]);
    }

    /** @return array<string, mixed> */
    private function account(string $id): array
    {
        /** @var array<string, array<string, mixed>> $djs */
        $djs = $this->fake->state()['djs'];

        return $djs[$id];
    }
}
