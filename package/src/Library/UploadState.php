<?php

/**
 * How far an upload is.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

enum UploadState: string
{
    /** Parts are still coming from the browser. */
    case Receiving = 'receiving';
    /** Complete, waits to be sent to Tonveil. */
    case Queued = 'queued';
    case Sending = 'sending';
    case Done = 'done';
    case Failed = 'failed';
}
