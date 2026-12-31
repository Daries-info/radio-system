<?php

/**
 * The members of the website.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

interface Members
{
    /** Null if the member does not exist any more. */
    public function find(int $id): ?Member;
}
