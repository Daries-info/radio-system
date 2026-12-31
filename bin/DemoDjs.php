<?php

/**
 * Adds demo members as DJs, in all the states of the list. Missing ones are added again.
 * Development only, not part of the package.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

use Daries\Radio\Dj\DjAccount;
use Daries\Radio\Dj\DjAccounts;
use Daries\Radio\Dj\DjSync;
use Daries\Radio\Station\Stations;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Dj;
use Daries\Radio\Tonveil\DjsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;
use Forenkern\User\Permission;

final class DemoDjs
{
    /** Account on the test Tonveil which was "made by command line", to be linked. */
    private const string EXISTING = 'sam';

    private int $added = 0;

    public function __construct(private readonly App $app) {}

    /**
     * @param int $group whose members become DJs
     * @return int number of added DJs
     */
    public function run(int $group): int
    {
        $this->app->permissions->save($group, [DjAccount::RIGHT => 1]);
        $this->app->permissions->flush();
        foreach (new Servers($this->app->db)->all() as $server) {
            match ($server->name) {
                'Test-Tonveil' => $this->real($server, $group),
                // Never reached: a deletion keeps waiting, a member has no password yet.
                'Mountain Relay' => $this->waiting($server, $group),
                // The account was set up for the address before a move.
                'Harbour Studio' => $this->moved($server, $group),
                default => null,
            };
        }

        return $this->added;
    }

    private function real(Server $server, int $group): void
    {
        $stations = array_column(new Stations($this->app->db)->ofServer($server->id), 'id');
        // Has to choose a password.
        $this->add($server, 'Lena Vogt', [$group], $stations);
        // Lacks the right, so the account stays locked.
        $this->add($server, 'Mara Köhler', [], $stations);
        if (!DjSync::usable($server, time())) {
            return;
        }
        try {
            $api = new DjsApi(new Clients($this->app->crypto, new Transport())->for($server));
            $dj = array_find($api->all(), static fn(Dj $dj): bool => $dj->username === self::EXISTING)
                ?? $api->create(self::EXISTING, bin2hex(random_bytes(20)), 'Sam');
            $this->add($server, 'Jonas Brandt', [$group], $stations, $dj);
        } catch (TonveilException) {
            return;
        }
        DjSync::of($this->app)->server($server);
    }

    private function waiting(Server $server, int $group): void
    {
        $this->add($server, 'Emil Sommer', [$group], []);
        $accounts = new DjAccounts($this->app->db);
        if (array_any($accounts->ofServer($server->id), static fn(DjAccount $account): bool => $account->userId === null)) {
            return;
        }
        $this->app->db->insert('radio_djs', [
            'server_id' => $server->id, 'dj_id' => '7d3c1a52-9f04-4a8e-b6d1-2c5e8f90a417', 'username' => 'nightowl',
            'token' => DjAccount::newToken(), 'address' => $server->address()->label(),
            'created_at' => time() - 90_000, 'updated_at' => time() - 7200,
        ]);
    }

    private function moved(Server $server, int $group): void
    {
        $id = $this->add($server, 'Nele Hartmann', [$group], []);
        if ($id !== null) {
            new DjAccounts($this->app->db)->update($id, [
                'address' => 'harbour-old.example.invalid:9443', 'dj_id' => '1b9e4f60-3a2d-4c71-8b55-0f6ad9c2e318',
                'username' => 'nele', 'password_set_at' => time() - 500_000,
            ]);
        }
    }

    /**
     * @param list<int> $groups
     * @param list<int> $stations
     * @return int|null id of the new account, null if the member is a DJ there already
     */
    private function add(Server $server, string $name, array $groups, array $stations, ?Dj $dj = null): ?int
    {
        $users = $this->app->users;
        $user = $users->byName($name)->id ?? $users->create(
            $name,
            \sprintf('%s@example.org', strtolower(str_replace([' ', 'ö'], ['.', 'oe'], $name))),
            bin2hex(random_bytes(20)),
            groups: $groups,
        );
        $accounts = new DjAccounts($this->app->db);
        if ($accounts->ofMember($server->id, $user) !== null || ($dj !== null && $accounts->ofDj($server->id, $dj->id) !== null)) {
            return null;
        }
        $id = $accounts->add($server->id, $user, $server->address()->label(), $dj?->id, $dj->username ?? '');
        $accounts->setStations($id, $stations);
        $this->added++;

        return $id;
    }
}
