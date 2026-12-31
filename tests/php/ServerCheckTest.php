<?php

/**
 * Tests of checking and confirming servers, against SQLite in memory and the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\Transport;
use Daries\Radio\Tonveil\Trust;
use Forenkern\Database\Connection;
use Forenkern\Database\Migration;
use Forenkern\Database\Schema;
use Forenkern\Security\Crypto;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
final class ServerCheckTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    private static TestCertificate $certificate;
    private static TestCertificate $other;
    private static FakeTonveil $fake;

    private Servers $servers;
    private Crypto $crypto;

    public static function setUpBeforeClass(): void
    {
        self::$certificate = new TestCertificate();
        self::$other = new TestCertificate();
        self::$fake = new FakeTonveil(self::$certificate);
    }

    public static function tearDownAfterClass(): void
    {
        self::$fake->stop();
        self::$certificate->remove();
        self::$other->remove();
    }

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db = new Connection($pdo, 'fk_');
        foreach ((array)glob(__DIR__ . '/../../package/migrations/*.php') as $file) {
            /** @var Migration $migration */
            $migration = require (string)$file;
            $migration->up(new Schema($db), $db);
        }
        $this->servers = new Servers($db);
        $this->crypto = new Crypto('test');
    }

    public function testASelfSignedCertificateWaitsForConfirmation(): void
    {
        $fake = new FakeTonveil(self::$certificate);
        try {
            $server = $this->ask($this->add('ok', $fake));

            self::assertSame('unconfirmed', $server->state());
            self::assertTrue($server->needsAttention());
            self::assertFalse($fake->keySent());
            self::assertSame([], $this->servers->due(self::NOW));
        } finally {
            $fake->stop();
        }
    }

    public function testAfterConfirmationItIsAsked(): void
    {
        $server = $this->ask($this->add('ok', self::$fake));

        self::assertTrue($this->check()->confirm($server, $this->fingerprint(self::$certificate), self::NOW));
        $server = $this->reload($server);

        self::assertSame('connected', $server->state());
        self::assertSame(Trust::Pinned, $server->trust);
        self::assertSame('0.9.5', $server->version);
        self::assertSame('manager', $server->role);
        self::assertContains('djs:write', $server->permissions);
        self::assertTrue($server->allStreams);
        self::assertFalse($server->envKey);
        self::assertSame(self::NOW, $server->okAt);
    }

    public function testATrustedCertificateNeedsNoConfirmation(): void
    {
        $server = $this->add('envkey', self::$fake);
        new ServerCheck($this->servers, $this->crypto, new Transport(self::$certificate->certificateFile))->run($server, self::NOW);
        $server = $this->reload($server);

        self::assertSame('connected', $server->state());
        self::assertSame(Trust::Public, $server->trust);
        self::assertTrue($server->envKey);
    }

    public function testARestrictedKey(): void
    {
        $server = $this->confirmed('restricted');

        self::assertSame('connected', $server->state());
        self::assertFalse($server->allStreams);
        self::assertSame(['f30ec67b-9ac4-493e-af59-a88d2f3b4e51'], $server->streamIds);
    }

    /** A trusted certificate which is replaced by a self-signed one is never pinned by itself. */
    public function testNoSilentChangeFromTrustedToPinned(): void
    {
        $fake = new FakeTonveil(self::$certificate);
        try {
            $server = $this->add('ok', $fake);
            new ServerCheck($this->servers, $this->crypto, new Transport(self::$certificate->certificateFile))->run($server, self::NOW);
            $asked = count($fake->requests());

            $server = $this->ask($this->reload($server));

            self::assertSame('certificate', $server->state());
            self::assertSame(Trust::Public, $server->trust);
            self::assertNotSame('', $server->pendingCertificate);
            self::assertFalse(array_any(array_slice($fake->requests(), $asked), static fn(array $request): bool => $request['authorization']));

            self::assertTrue($this->check()->confirm($server, $this->fingerprint(self::$certificate), self::NOW));
            self::assertSame(Trust::Pinned, $this->reload($server)->trust);
            self::assertSame('connected', $this->reload($server)->state());
        } finally {
            $fake->stop();
        }
    }

    public function testAnotherFingerprintIsNotTrusted(): void
    {
        $server = $this->ask($this->add('ok', self::$fake));

        self::assertFalse($this->check()->confirm($server, $this->fingerprint(self::$other), self::NOW));
        self::assertSame('unconfirmed', $this->reload($server)->state());
    }

    public function testAChangedCertificateGetsNoKey(): void
    {
        $fake = new FakeTonveil(self::$certificate);
        try {
            $server = $this->add('ok', $fake);
            $this->servers->save($server->id, ['trust' => 'pinned', 'certificate' => self::$other->pem]);
            $server = $this->ask($this->reload($server));

            self::assertSame('certificate', $server->state());
            self::assertSame(self::$other->pem, $server->certificate);
            self::assertStringContainsString('BEGIN CERTIFICATE', $server->pendingCertificate);
            self::assertFalse($fake->keySent());
        } finally {
            $fake->stop();
        }
    }

    /** A pause of the server which is asked for is kept, a refused key is not tried again. */
    public function testWhatIsNotAskedAgain(): void
    {
        $rate = $this->confirmed('rate');
        $wrong = $this->confirmed('wrong');

        self::assertSame(self::NOW + 120, $rate->nextCheckAt);
        self::assertSame(TonveilError::Unauthorized, $wrong->error);
        self::assertSame([], $this->servers->due(self::NOW));
        self::assertCount(1, $this->servers->due(self::NOW + 120));
    }

    public function testOneOutageNeedsNoAttention(): void
    {
        $server = $this->confirmed('unavailable');

        self::assertSame('unavailable', $server->state());
        self::assertFalse($server->needsAttention());
        self::assertTrue($this->ask($server)->needsAttention());
    }

    #[DataProvider('versions')]
    public function testVersions(string $key, string $state): void
    {
        self::assertSame($state, $this->confirmed($key)->state());
    }

    /** @return iterable<array{string, string}> */
    public static function versions(): iterable
    {
        yield ['ok', 'connected'];
        yield ['dev', 'connected'];
        yield ['old', 'version'];
        yield ['noversion', 'version'];
        yield ['norole', 'answer'];
    }

    public function testAKeyWhichCannotBeDecrypted(): void
    {
        $server = $this->add('ok', self::$fake);
        new ServerCheck($this->servers, new Crypto('another'), new Transport())->run($server, self::NOW);

        self::assertSame('key', $this->reload($server)->state());
    }

    public function testALateResultIsDropped(): void
    {
        $old = $this->confirmed('ok');
        $this->servers->save($old->id, ['api_key' => $this->crypto->encrypt('wrong')]);

        $this->check()->run($old, self::NOW + 60);

        self::assertSame(self::NOW, $this->reload($old)->okAt);
        self::assertSame(self::NOW, $this->reload($old)->checkedAt);
    }

    private function add(string $key, FakeTonveil $fake): Server
    {
        $id = $this->servers->save(null, [
            'name' => 'Studio',
            'host' => $fake->address->host,
            'port' => $fake->address->port,
            'api_key' => $this->crypto->encrypt($key),
        ]);

        return $this->servers->find($id) ?? self::fail('Not stored');
    }

    private function confirmed(string $key): Server
    {
        $server = $this->ask($this->add($key, self::$fake));
        $this->check()->confirm($server, $this->fingerprint(self::$certificate), self::NOW);

        return $this->reload($server);
    }

    private function ask(Server $server): Server
    {
        $this->check()->run($server, self::NOW);

        return $this->reload($server);
    }

    private function reload(Server $server): Server
    {
        return $this->servers->find($server->id) ?? self::fail('Gone');
    }

    private function check(): ServerCheck
    {
        return new ServerCheck($this->servers, $this->crypto, new Transport());
    }

    private function fingerprint(TestCertificate $certificate): string
    {
        return (string)openssl_x509_fingerprint($certificate->pem, 'sha256');
    }
}
