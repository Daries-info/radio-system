<?php

/**
 * How often the AutoDJ plays a music title on a day.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

enum RotationLevel: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
