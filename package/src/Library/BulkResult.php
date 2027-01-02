<?php

/**
 * How a change of several titles, one after the other, went.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\TonveilException;

final readonly class BulkResult
{
    /**
     * @param list<Media> $done
     * @param int $refused by the server, the others went on
     * @param int $unclear sent, but not answered
     * @param int $skipped not carried out, as the run stopped
     * @param TonveilException|null $failure why it stopped
     */
    public function __construct(
        public array $done,
        public int $refused,
        public int $unclear,
        public int $skipped,
        public ?TonveilException $failure = null,
    ) {}
}
