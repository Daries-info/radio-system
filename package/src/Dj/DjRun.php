<?php

/**
 * One comparison of the accounts of a server with what the website wants.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

use Closure;
use Daries\Radio\Tonveil\Dj;
use Daries\Radio\Tonveil\DjsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilException;

final class DjRun
{
    /**
     * A creation which was not answered is over by then: an account which the list still lacks
     * this long after the attempt was never created.
     */
    private const int SETTLED = 120;

    /** Set when the server fails or the lock is lost, nothing more is sent then. */
    private bool $stopped = false;

    /** @var array<int, string> error by account */
    private array $errors = [];

    /** @var array<string, Dj> accounts of the server by id */
    private array $remote = [];

    private int $listedAt = 0;

    /** @param Closure(): int $clock */
    public function __construct(
        private readonly DjAccounts $accounts,
        private readonly Members $members,
        private readonly Servers $servers,
        private readonly Server $server,
        private readonly DjsApi $api,
        private readonly DjLock $lock,
        private readonly Closure $clock,
    ) {}

    /**
     * Deletions and revocations come first, so that a failure never delays them.
     *
     * @throws TonveilException if the accounts cannot be listed
     */
    public function run(): void
    {
        $this->listedAt = ($this->clock)();
        $this->remote = $this->api->all();

        foreach ($this->meant() as $account) {
            if ($account->userId === null) {
                $this->step($account, fn() => $this->delete($account));
            } elseif ($account->djId === null && $account->claimedAt > 0) {
                $this->adopt($account);
            }
        }
        foreach ($this->linked() as $account) {
            $this->step($account, fn() => $this->revoke($account));
        }
        foreach ($this->linked() as $account) {
            if (!isset($this->errors[$account->id])) {
                $this->step($account, fn() => $this->grant($account));
            }
        }
        if (!$this->stopped) {
            foreach ($this->linked() as $account) {
                $this->accounts->note($account->id, $this->errors[$account->id] ?? '');
            }
        }
    }

    /** @return list<DjAccount> rows for the address of the server, others wait for a confirmation */
    private function meant(): array
    {
        $address = $this->server->address()->label();

        return array_values(array_filter(
            $this->accounts->ofServer($this->server->id),
            static fn(DjAccount $account): bool => $account->address === $address,
        ));
    }

    /** @return list<DjAccount> those of members which exist on the server */
    private function linked(): array
    {
        return array_values(array_filter($this->meant(), static fn(DjAccount $account): bool => $account->userId !== null && $account->djId !== null));
    }

    /** @param Closure(): void $work */
    private function step(DjAccount $account, Closure $work): void
    {
        if ($this->stopped) {
            return;
        }
        try {
            $work();
        } catch (TonveilException $e) {
            if (new ServerFailures($this->servers)->note($this->server, $e, ($this->clock)())) {
                $this->stopped = true;

                return;
            }
            $this->errors[$account->id] = $e->error->value;
            $this->accounts->note($account->id, $e->error->value);
        }
    }

    /** Whether another change may be sent. */
    private function may(): bool
    {
        return !$this->stopped && !($this->stopped = !$this->lock->renew());
    }

    private function delete(DjAccount $account): void
    {
        $id = $account->djId ?? $this->byToken($account)?->id;
        if ($id === null) {
            if ($account->claimedAt <= $this->listedAt - self::SETTLED) {
                $this->accounts->delete($account->id);
            }

            return;
        }
        if (!$this->may()) {
            return;
        }
        $this->gone(fn() => $this->api->delete($id));
        $this->accounts->delete($account->id);
    }

    /** Takes over the account whose creation was not answered. */
    private function adopt(DjAccount $account): void
    {
        $dj = $this->byToken($account);
        if ($dj !== null) {
            $this->accounts->update($account->id, ['dj_id' => $dj->id, 'username' => $dj->username, 'password_set_at' => $account->claimedAt]);
        }
    }

    private function revoke(DjAccount $account): void
    {
        $id = (string)$account->djId;
        if (!isset($this->remote[$id])) {
            // The list may be older than the account.
            try {
                $this->remote[$id] = $this->api->find($id);
            } catch (TonveilException $e) {
                if ($e->apiCode !== 'not_found') {
                    throw $e;
                }
                $this->errors[$account->id] = 'missing';
                $this->accounts->note($account->id, 'missing');

                return;
            }
        }
        foreach (array_diff($this->remote[$id]->streamIds, $this->wanted($account->id)) as $stream) {
            if (!$this->may()) {
                return;
            }
            $this->gone(fn() => $this->api->revoke($stream, $id));
        }
    }

    private function grant(DjAccount $account): void
    {
        $id = (string)$account->djId;
        $dj = $this->remote[$id] ?? null;
        $member = $account->userId === null ? null : $this->members->find($account->userId);
        if ($dj === null || $member === null) {
            return;
        }
        $name = mb_substr($member->name, 0, 100);
        if ($dj->displayName !== $name && $this->may()) {
            $this->api->update($id, ['display_name' => $name]);
        }
        foreach (array_diff($this->wanted($account->id), $dj->streamIds) as $stream) {
            // Read again before and after: the right may be gone meanwhile.
            if (!in_array($stream, $this->wanted($account->id), true) || !$this->may()) {
                continue;
            }
            try {
                $this->api->grant($stream, $id);
            } catch (TonveilException $e) {
                // A stream which is gone must not keep the account off the others.
                if ($e->apiCode !== 'not_found') {
                    throw $e;
                }
                $this->errors[$account->id] = $e->error->value;
                continue;
            }
            if (!in_array($stream, $this->wanted($account->id), true)) {
                $this->gone(fn() => $this->api->revoke($stream, $id));
            }
        }
    }

    /** @return list<string> streams on which the account may send now */
    private function wanted(int $id): array
    {
        $account = $this->accounts->find($id);
        $member = $account?->userId === null ? null : $this->members->find($account->userId);

        return $account !== null && $member !== null && $member->allowed ? $this->accounts->streams($account) : [];
    }

    private function byToken(DjAccount $account): ?Dj
    {
        return array_find($this->remote, static fn(Dj $dj): bool => $dj->displayName === $account->token);
    }

    /**
     * Runs a deletion, for which "not found" means done.
     *
     * @param Closure(): void $delete
     *
     * @throws TonveilException
     */
    private function gone(Closure $delete): void
    {
        try {
            $delete();
        } catch (TonveilException $e) {
            if ($e->apiCode !== 'not_found') {
                throw $e;
            }
        }
    }
}
