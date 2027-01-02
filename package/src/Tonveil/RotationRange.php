<?php

/**
 * Days of a title with one level, both ends included.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class RotationRange
{
    /**
     * @param string $from Y-m-d
     * @param string $to Y-m-d
     */
    public function __construct(public string $from, public string $to, public RotationLevel $level) {}
}
