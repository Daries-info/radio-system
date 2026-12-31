<?php

/**
 * Why a Tonveil server cannot be used.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

enum TonveilError: string
{
    case Unreachable = 'unreachable';
    /** The certificate is not the confirmed or not a trusted one. */
    case Certificate = 'certificate';
    case Unauthorized = 'unauthorized';
    case Forbidden = 'forbidden';
    case RateLimited = 'rate_limited';
    case Unavailable = 'unavailable';
    /** The answer is not one of Tonveil. */
    case Answer = 'answer';
    /** The server refuses the request, see the code of Tonveil. */
    case Refused = 'refused';
    /** The curl of this server cannot check the certificate. */
    case Unsupported = 'unsupported';
    /** The stored API key cannot be decrypted. */
    case Key = 'key';
    case Version = 'version';
}
