<?php

/**
 * Adds Tonveil servers to a test installation: the local test Tonveil if given, and made-up
 * ones in all states. Development only, not part of the package.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

use Daries\Radio\Station\Stations;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerAddress;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;

final class DemoServers
{
    /** Far enough in the future: the task leaves the made-up servers alone. */
    private const int NEVER = 4_102_444_800;

    public function __construct(private readonly App $app) {}

    /** Number of added servers. */
    public function run(?TestTonveil $test): int
    {
        $servers = new Servers($this->app->db);
        $known = array_map(static fn(Server $server): string => $server->address()->label(), $servers->all());
        $added = 0;
        foreach ($this->invented() as $server) {
            if (in_array(\sprintf('%s:%d', $server['host'], $server['port']), $known, true)) {
                continue;
            }
            $servers->save(null, $server + [
                // A made-up key, these hosts do not exist.
                'api_key' => $this->app->crypto->encrypt('tv_demo_key_without_a_server'),
                'next_check_at' => self::NEVER,
            ]);
            $added++;
        }

        $address = $test === null ? null : ServerAddress::parse($test->url);
        if ($test !== null && $address !== null) {
            $id = array_find($servers->all(), static fn(Server $server): bool => $server->address()->label() === $address->label())?->id;
            if ($id === null) {
                $id = $servers->save(null, [
                    'name' => 'Test-Tonveil',
                    'host' => $address->host,
                    'port' => $address->port,
                    'api_key' => $this->app->crypto->encrypt($test->key),
                ]);
                $added++;
            }
            // Also for a known one: the test server may have a new certificate.
            $this->connect($servers, $id);
            if ($test->stream !== null) {
                $this->station($servers, $id, $test->stream);
            }
        }

        return $added;
    }

    /** Confirms the certificate of the local test Tonveil and asks it. */
    private function connect(Servers $servers, int $id): void
    {
        $check = new ServerCheck($servers, $this->app->crypto, new Transport());
        $server = $servers->find($id);
        if ($server !== null) {
            $check->run($server, time());
        }
        $server = $servers->find($id);
        if ($server === null || $server->pendingCertificate === '') {
            return;
        }
        $pending = openssl_x509_fingerprint($server->pendingCertificate, 'sha256');
        if ($pending !== false) {
            $check->confirm($server, $pending, time());
        }
    }

    /** The test stream as a station of the website, shown at once. */
    private function station(Servers $servers, int $id, string $stream): void
    {
        $stations = new Stations($this->app->db);
        $server = $servers->find($id);
        if ($server === null || !$server->mayBeAsked(time()) || $stations->ofStream($id, $stream) !== null) {
            return;
        }
        $clients = new Clients($this->app->crypto, new Transport());
        try {
            $found = new StreamsApi($clients->for($server))->find($stream);
        } catch (TonveilException) {
            return;
        }
        $station = new StreamSync($stations, $servers, $clients)->adopt($server, $found);
        $stations->save($station, [
            'title' => 'Lantern FM',
            'description' => 'Independent music from the AutoDJ of the local test Tonveil, with live shows now and then.',
            'color' => '#c2185b',
            'active' => 1,
            'show_listeners' => 1,
            'history_days' => 3,
        ]);
    }

    /** @return list<array<string, int|string|null> & array{host: string, port: int}> */
    private function invented(): array
    {
        $now = time();
        $connected = [
            'trust' => 'public', 'version' => '0.9.5', 'role' => 'manager', 'all_streams' => 1,
            'permissions' => 'streams:read,streams:write,streams:control,djs:read,djs:write,media:read,media:write,playlists:read,playlists:write',
            'checked_at' => $now - 240, 'ok_at' => $now - 240,
        ];

        return [
            ['name' => 'Harbour Studio', 'host' => 'harbour.example.invalid', 'port' => 9443] + $connected,
            // A restricted key from the configuration, on a confirmed certificate.
            ['name' => 'Campus Stage', 'host' => 'campus.example.invalid', 'port' => 9443, 'trust' => 'pinned',
                'certificate' => $this->certificate('campus.example.invalid'), 'role' => 'operator', 'all_streams' => 0,
                'stream_ids' => 'f30ec67b-9ac4-493e-af59-a88d2f3b4e51,4724fdba-d23c-4cee-be7f-e88a5e89ad85',
                'permissions' => 'streams:read,streams:control,djs:read,media:read,playlists:read', 'env_key' => 1] + $connected,
            ['name' => 'City Radio Cellar', 'host' => 'cellar.example.invalid', 'port' => 9443,
                'pending_certificate' => $this->certificate('Tonveil (self-signed)'), 'checked_at' => $now - 90],
            ['name' => 'Night Shift', 'host' => 'nightshift.example.invalid', 'port' => 9543, 'trust' => 'pinned',
                'certificate' => $this->certificate('Tonveil (self-signed)'), 'pending_certificate' => $this->certificate('Tonveil (self-signed)'),
                'error' => 'certificate', 'failures' => 3, 'checked_at' => $now - 300, 'ok_at' => $now - 90_000] + $connected,
            ['name' => 'Old Mill', 'host' => 'oldmill.example.invalid', 'port' => 9443, 'version' => '0.9.2', 'error' => 'version'] + $connected,
            ['name' => 'Valley FM', 'host' => 'valley.example.invalid', 'port' => 9443, 'error' => 'unauthorized', 'failures' => 1,
                'checked_at' => $now - 3600, 'ok_at' => $now - 200_000] + $connected,
            ['name' => 'Mountain Relay', 'host' => 'mountain.example.invalid', 'port' => 9443, 'error' => 'unreachable', 'failures' => 12,
                'checked_at' => $now - 120, 'ok_at' => $now - 7200] + $connected,
        ];
    }

    /** A throwaway certificate to show fingerprints and dates. */
    private function certificate(string $name): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $request = $key === false ? false : openssl_csr_new(['commonName' => $name], $key);
        $certificate = $request === false || $request === true ? false : openssl_csr_sign($request, null, $key, 1800);
        if ($certificate === false || !openssl_x509_export($certificate, $pem)) {
            throw new RuntimeException('No demo certificate can be made.');
        }

        return $pem;
    }
}
