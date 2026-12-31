<?php

/**
 * Where the data of a station comes from.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

enum SourceType: string
{
    /** Stream addresses entered by hand. */
    case Url = 'url';
}
