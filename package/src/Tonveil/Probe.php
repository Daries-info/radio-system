<?php

/**
 * What a server presents on first contact.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Probe
{
    public function __construct(
        public Certificate $certificate,
        /** Whether it is trusted as it is, like by a browser. */
        public bool $public,
    ) {}
}
