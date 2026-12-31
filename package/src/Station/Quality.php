<?php

/**
 * Qualities in which a station can be offered.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Station;

enum Quality: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
}
