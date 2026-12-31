<?php

/**
 * A status page which cannot be read.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

use RuntimeException;

final class SourceException extends RuntimeException
{
    public function __construct(public readonly SourceError $error)
    {
        parent::__construct($error->value);
    }
}
