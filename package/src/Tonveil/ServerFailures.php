<?php

/**
 * Notes at a server why a request failed.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class ServerFailures
{
    /** Pause for all streams of a server which did not answer. */
    private const int PAUSE = 30;

    public function __construct(private Servers $servers) {}

    /** Returns whether it concerns the whole server, so that no further request makes sense. */
    public function note(Server $server, TonveilException $e, int $now): bool
    {
        // Only uploads are refused then, the server itself works.
        if ($e->apiCode === 'busy' || $e->apiCode === 'no_space') {
            return false;
        }
        $failed = ['error' => $e->error->value, 'failures' => $server->failures + 1, 'checked_at' => $now];
        switch ($e->error) {
            case TonveilError::Unauthorized:
                // No further attempts: Tonveil blocks an address after failed logins.
                $this->servers->record($server, $failed);

                return true;
            case TonveilError::RateLimited:
                $this->servers->record($server, $failed + ['next_check_at' => $now + min($e->retryAfter ?? 600, 3600)]);

                return true;
            case TonveilError::Certificate:
                // The next check reads the new one and asks for a confirmation.
                $this->servers->record($server, $failed + ['next_check_at' => 0]);

                return true;
            case TonveilError::Unreachable:
            case TonveilError::Unavailable:
                $this->servers->record($server, ['retry_at' => $now + self::PAUSE]);

                return true;
            default:
                return in_array($e->error, [TonveilError::Key, TonveilError::Unsupported, TonveilError::Version], true);
        }
    }
}
