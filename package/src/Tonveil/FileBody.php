<?php

/**
 * A file which is sent as the body of a request.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use Closure;

final readonly class FileBody
{
    /** @param (Closure(): bool)|null $alive asked every few seconds while sending and waiting, false aborts */
    public function __construct(public string $path, public int $size, public ?Closure $alive = null) {}
}
