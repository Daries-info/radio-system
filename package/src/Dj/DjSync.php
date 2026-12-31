<?php

/**
 * Keeps the accounts on the Tonveil servers in line with the website.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

use Closure;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\DjsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;
use Forenkern\Database\Connection;

final readonly class DjSync
{
    /** Name of the job which compares all servers. */
    public const string JOB = 'daries.radio-system.djs';

    private DjAccounts $accounts;

    private Servers $servers;

    /** @var Closure(): int */
    private Closure $clock;

    /** @param (Closure(): int)|null $clock */
    public function __construct(private Connection $db, private Clients $clients, private Members $members, ?Closure $clock = null)
    {
        $this->accounts = new DjAccounts($db);
        $this->servers = new Servers($db);
        $this->clock = $clock ?? time(...);
    }

    public static function of(App $app): self
    {
        return new self($app->db, new Clients($app->crypto, new Transport()), new ForumMembers($app));
    }

    /** Whether accounts of the server can be managed now. */
    public static function usable(Server $server, int $now): bool
    {
        return Transport::available() && $server->mayBeAsked($now) && $server->retryAt <= $now
            && ServerCheck::supports($server->version) && $server->managesDjs();
    }

    /** False if a server was held by another run. */
    public function all(): bool
    {
        $done = true;
        foreach ($this->servers->all() as $server) {
            $done = $this->server($server) && $done;
        }

        return $done;
    }

    /** False if another run holds the server. What cannot be sent now stays for the next run. */
    public function server(Server $server): bool
    {
        foreach ($this->accounts->ofServer($server->id) as $account) {
            if ($account->userId !== null && $this->members->find($account->userId) === null) {
                $this->accounts->remove($account->id);
            }
        }
        if ($this->accounts->ofServer($server->id) === [] || !self::usable($server, ($this->clock)())) {
            return true;
        }
        $lock = DjLock::acquire($this->db, $server->id, $this->clock);
        if ($lock === null) {
            return false;
        }
        try {
            // Read again: address and key may have changed while waiting.
            $server = $this->servers->find($server->id);
            if ($server === null || !self::usable($server, ($this->clock)())) {
                return true;
            }
            $api = new DjsApi($this->clients->for($server));
            new DjRun($this->accounts, $this->members, $this->servers, $server, $api, $lock, $this->clock)->run();
        } catch (TonveilException $e) {
            new ServerFailures($this->servers)->note($server, $e, ($this->clock)());
        } finally {
            $lock->release();
        }

        return true;
    }
}
