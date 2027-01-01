<?php

/**
 * A database with a confirmed server which is answered by the fake.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Station\Stations;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\Transport;
use Forenkern\Database\Connection;
use Forenkern\Database\Migration;
use Forenkern\Database\Schema;
use Forenkern\Security\Crypto;
use PDO;
use PHPUnit\Framework\TestCase;

abstract class TonveilTestCase extends TestCase
{
    protected const string STREAM = 'b129cc62-c984-45a1-950b-e2bbe2edfcf1';

    private static TestCertificate $certificate;

    protected FakeTonveil $fake;
    protected Connection $db;
    protected Stations $stations;
    protected Servers $servers;
    protected Crypto $crypto;
    protected Server $server;

    public static function setUpBeforeClass(): void
    {
        self::$certificate = new TestCertificate();
    }

    public static function tearDownAfterClass(): void
    {
        self::$certificate->remove();
    }

    protected function setUp(): void
    {
        $this->fake = new FakeTonveil(self::$certificate);
        $this->fake->set(['streams' => [self::STREAM => $this->stream()]]);
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->db = new Connection($pdo, 'fk_');
        foreach ($this->migrations() as $migration) {
            $migration->up($this->schema(), $this->db);
        }
        $this->stations = new Stations($this->db);
        $this->servers = new Servers($this->db);
        $this->crypto = new Crypto('secret');
        $id = $this->servers->save(null, [
            'name' => 'Studio server', 'host' => $this->fake->address->host, 'port' => $this->fake->address->port,
            'api_key' => $this->crypto->encrypt('ok'), 'trust' => 'public', 'version' => '0.9.5',
        ]);
        $this->server = $this->servers->find($id) ?? self::fail('Not stored');
    }

    protected function tearDown(): void
    {
        $this->fake->stop();
    }

    protected static function certificate(): string
    {
        return self::$certificate->certificateFile;
    }

    /** For files of the test, removed with the certificates. */
    protected function folder(): string
    {
        return self::$certificate->folder;
    }

    protected function clients(): Clients
    {
        return new Clients($this->crypto, new Transport(self::$certificate->certificateFile, 2));
    }

    /**
     * The stream as the server tells it.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    protected function stream(array $changes = []): array
    {
        return $changes + [
            'id' => self::STREAM, 'name' => 'Studio', 'description' => '', 'timezone' => 'UTC', 'dj_port' => 8000, 'listener_port' => 8001,
            'default_bitrate' => 128, 'listener_formats' => ['mp3'], 'listener_bitrates' => [128, 320], 'restart_required' => false,
        ];
    }

    protected function schema(): Schema
    {
        return new Schema($this->db);
    }

    /** @return list<Migration> */
    protected function migrations(): array
    {
        $files = (array)glob(__DIR__ . '/../../package/migrations/*.php');

        return array_map(static fn(string|false $file): Migration => require (string)$file, $files);
    }
}
