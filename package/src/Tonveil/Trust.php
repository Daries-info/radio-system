<?php

/**
 * How the certificate of a server is checked.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

enum Trust: string
{
    /** Not decided yet, no key is sent. */
    case None = '';
    /** As browsers do. */
    case Public = 'public';
    /** By the public key of the confirmed certificate. */
    case Pinned = 'pinned';
}
