<?php

/**
 * Sends the password of a member to the server, which creates the account at the first time.
 * The password is never stored.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

use Closure;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Dj;
use Daries\Radio\Tonveil\DjsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;

final readonly class DjPassword
{
    public const int MIN_LENGTH = 10;

    public const int MAX_LENGTH = 200;

    /** No second attempt to create the account while one may still run. */
    private const int CLAIM = 30;

    /** @var Closure(): int */
    private Closure $clock;

    /** @param (Closure(): int)|null $clock */
    public function __construct(private DjAccounts $accounts, private Servers $servers, private Clients $clients, ?Closure $clock = null)
    {
        $this->clock = $clock ?? time(...);
    }

    public static function usernameValid(string $username): bool
    {
        return preg_match('/^[A-Za-z0-9_.-]{1,64}\z/', $username) === 1;
    }

    public static function passwordValid(#[\SensitiveParameter] string $password): bool
    {
        // json_encode() would fail for anything else than UTF-8, with the password in the error.
        return mb_check_encoding($password, 'UTF-8')
            && mb_strlen($password) >= self::MIN_LENGTH && mb_strlen($password) <= self::MAX_LENGTH;
    }

    /**
     * @param string $username only counts while there is no account yet
     * @param string $password has to be valid
     */
    public function set(Server $server, DjAccount $account, string $username, #[\SensitiveParameter] string $password): DjResult
    {
        if ($account->userId === null || $account->address !== $server->address()->label() || !DjSync::usable($server, ($this->clock)())) {
            return DjResult::Unavailable;
        }
        try {
            $api = new DjsApi($this->clients->for($server));

            return $account->djId === null ? $this->create($api, $account, $username, $password) : $this->change($api, $account, $password);
        } catch (TonveilException $e) {
            new ServerFailures($this->servers)->note($server, $e, ($this->clock)());

            return match (true) {
                $e->apiCode === 'conflict' => DjResult::NameTaken,
                $e->apiCode === 'validation_failed' => DjResult::Refused,
                $e->unknown || $e->error === TonveilError::Unavailable || $e->error === TonveilError::Answer => DjResult::Unknown,
                default => DjResult::Unavailable,
            };
        }
    }

    /** @throws TonveilException */
    private function change(DjsApi $api, DjAccount $account, #[\SensitiveParameter] string $password): DjResult
    {
        try {
            $api->update((string)$account->djId, ['password' => $password]);
        } catch (TonveilException $e) {
            if ($e->apiCode !== 'not_found') {
                throw $e;
            }
            $this->accounts->note($account->id, DjState::Missing->value);

            return DjResult::Missing;
        }
        $this->accounts->update($account->id, ['password_set_at' => ($this->clock)()]);

        return DjResult::Saved;
    }

    /** @throws TonveilException */
    private function create(DjsApi $api, DjAccount $account, string $username, #[\SensitiveParameter] string $password): DjResult
    {
        if (!$this->accounts->claim($account->id, ($this->clock)(), self::CLAIM)) {
            return DjResult::Busy;
        }
        try {
            // An earlier attempt may have created the account without an answer.
            $lost = $account->claimedAt > 0
                ? array_find($api->all(), static fn(Dj $dj): bool => $dj->displayName === $account->token)
                : null;
            $dj = $lost === null
                ? $api->create($username, $password, $account->token)
                : $api->update($lost->id, ['username' => $username, 'password' => $password]);
        } catch (TonveilException $e) {
            // Clearly refused: the member may try another name at once.
            if ($e->apiCode === 'conflict' || $e->apiCode === 'validation_failed') {
                $this->accounts->update($account->id, ['claimed_at' => $account->claimedAt]);
            }
            throw $e;
        }
        // By the row: it may wait for its deletion by now, which needs the id.
        $this->accounts->update($account->id, ['dj_id' => $dj->id, 'username' => $dj->username, 'password_set_at' => ($this->clock)()]);

        return DjResult::Saved;
    }
}
