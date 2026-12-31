<?php

/**
 * What the DJ accounts need to know about a member.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

final readonly class Member
{
    public function __construct(
        public string $name,
        /** Whether the member may be a DJ right now. */
        public bool $allowed,
    ) {}
}
