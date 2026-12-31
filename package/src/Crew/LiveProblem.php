<?php

/**
 * Why the crew cannot see a stream.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;

/** Without details of the server, those are for the admin panel. */
enum LiveProblem: string
{
    case Unreachable = 'unreachable';
    /** Someone who manages the servers has to look at it. */
    case Server = 'server';
    case Stream = 'stream';

    public static function of(TonveilException $e): self
    {
        return match (true) {
            $e->error === TonveilError::Refused && $e->apiCode === 'not_found' => self::Stream,
            in_array($e->error, [TonveilError::Unreachable, TonveilError::Unavailable, TonveilError::RateLimited], true) => self::Unreachable,
            default => self::Server,
        };
    }
}
