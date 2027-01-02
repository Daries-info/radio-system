<?php

/**
 * A number of days with one level, one after the other they make up a plan.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use JsonSerializable;

final readonly class RotationSegment implements JsonSerializable
{
    public function __construct(public int $days, public RotationLevel $level) {}

    /** @return array{days: int, level: string} */
    public function jsonSerialize(): array
    {
        return ['days' => $this->days, 'level' => $this->level->value];
    }
}
