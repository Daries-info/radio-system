<?php

/**
 * A station and what its stream is doing.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

use Daries\Radio\Station\Station;
use Daries\Radio\Tonveil\StreamStatus;

final readonly class LiveState
{
    public function __construct(
        public Station $station,
        public ?StreamStatus $status = null,
        public ?LiveProblem $problem = null,
        /** Whether the API key may control the stream. */
        public bool $controllable = false,
    ) {}
}
