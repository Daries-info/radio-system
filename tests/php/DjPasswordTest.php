<?php

/**
 * Tests of the DJ password, against SQLite in memory and the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Dj\DjAccount;
use Daries\Radio\Dj\DjAccounts;
use Daries\Radio\Dj\DjPassword;
use Daries\Radio\Dj\DjResult;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class DjPasswordTest extends TonveilTestCase
{
    private const string PASSWORD = 'a long enough password';

    private DjAccounts $accounts;
    private int $id;
    private int $now = 1_800_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->servers->record($this->server, ['permissions' => 'djs:read,djs:write', 'all_streams' => 1]);
        $this->server = $this->servers->find($this->server->id) ?? self::fail('Not stored');
        $this->accounts = new DjAccounts($this->db);
        $this->id = $this->accounts->add($this->server->id, 7, $this->server->address()->label());
    }

    public function testTheFirstPasswordCreatesTheAccountUnderTheToken(): void
    {
        $token = $this->account()->token;

        self::assertSame(DjResult::Saved, $this->set('mia'));

        $dj = $this->djs()[(string)$this->account()->djId];
        self::assertSame(['mia', $token, self::PASSWORD, []], [$dj['username'], $dj['display_name'], $dj['password'], $dj['stream_ids']]);
        self::assertSame(['mia', $this->now], [$this->account()->username, $this->account()->passwordSetAt]);
    }

    public function testALaterPasswordChangesTheSameAccount(): void
    {
        $this->set('mia');

        self::assertSame(DjResult::Saved, $this->set('ignored', 'another long password'));

        self::assertCount(1, $this->djs());
        self::assertSame(['mia', 'another long password'], [$this->djs()[(string)$this->account()->djId]['username'], $this->djs()[(string)$this->account()->djId]['password']]);
    }

    public function testATakenNameAllowsAnotherOneAtOnce(): void
    {
        $this->set('mia');
        $other = $this->accounts->add($this->server->id, 8, $this->server->address()->label());
        $setter = $this->setter();

        self::assertSame(DjResult::NameTaken, $setter->set($this->server, $this->accounts->find($other) ?? self::fail(), 'mia', self::PASSWORD));
        self::assertSame(DjResult::Saved, $setter->set($this->server, $this->accounts->find($other) ?? self::fail(), 'mia2', self::PASSWORD));
    }

    public function testAnUnclearOutcomeNeverMakesASecondAccount(): void
    {
        self::assertSame(DjResult::Unknown, $this->set('lost'));
        self::assertNull($this->account()->djId);
        // Too early: the first attempt may still run.
        self::assertSame(DjResult::Busy, $this->set('mia'));

        $this->now += 31;
        self::assertSame(DjResult::Saved, $this->set('mia', 'the second password'));

        self::assertCount(1, $this->djs());
        $dj = $this->djs()[(string)$this->account()->djId];
        self::assertSame(['mia', 'the second password'], [$dj['username'], $dj['password']]);
    }

    public function testNothingIsSentToAnotherAddress(): void
    {
        $this->accounts->update($this->id, ['address' => 'old.example.org:9443']);
        $before = count($this->fake->requests());

        self::assertSame(DjResult::Unavailable, $this->set('mia'));
        self::assertCount($before, $this->fake->requests());
    }

    public function testTheRulesForNameAndPassword(): void
    {
        self::assertTrue(DjPassword::usernameValid('a.b_c-1'));
        self::assertFalse(DjPassword::usernameValid('jörg'));
        self::assertFalse(DjPassword::usernameValid("mia\n"));
        self::assertTrue(DjPassword::passwordValid(str_repeat('ä', 10)));
        self::assertFalse(DjPassword::passwordValid('too short'));
        self::assertFalse(DjPassword::passwordValid(str_repeat("\xff", 12)));
    }

    private function setter(): DjPassword
    {
        return new DjPassword($this->accounts, $this->servers, $this->clients(), fn(): int => $this->now);
    }

    private function set(string $username, string $password = self::PASSWORD): DjResult
    {
        return $this->setter()->set($this->server, $this->account(), $username, $password);
    }

    private function account(): DjAccount
    {
        return $this->accounts->find($this->id) ?? self::fail('Not stored');
    }

    /** @return array<string, array<string, mixed>> */
    private function djs(): array
    {
        /** @var array<string, array<string, mixed>> */
        return $this->fake->state()['djs'];
    }
}
