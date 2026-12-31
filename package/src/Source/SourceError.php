<?php

/**
 * Why title and listeners could not be fetched.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

/** Only the category is stored, never the answer of the server. */
enum SourceError: string
{
    /** No usable server address. */
    case Address = 'address';
    case Unreachable = 'unreachable';
    /** The answer is not the expected status page. */
    case Answer = 'answer';
    /** The Tonveil server cannot be asked, see its page. */
    case Server = 'server';
    /** Tonveil has no such stream, or the key may not see it. */
    case Stream = 'stream';
}
