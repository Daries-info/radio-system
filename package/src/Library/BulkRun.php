<?php

/**
 * Changes titles one request at a time, for what Tonveil cannot do for many at once.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Closure;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;

final readonly class BulkRun
{
    /** No further title is started after this many seconds. */
    private const int BUDGET = 20;

    /** @var Closure(): int */
    private Closure $clock;

    /** @param (Closure(): int)|null $clock */
    public function __construct(?Closure $clock = null)
    {
        $this->clock = $clock ?? time(...);
    }

    /**
     * Goes on after a clear refusal of a title only: after anything else the server would not
     * answer the next one either.
     *
     * @param list<Media> $titles
     * @param Closure(Media): mixed $change
     */
    public function each(array $titles, Closure $change): BulkResult
    {
        $done = [];
        $refused = 0;
        $end = ($this->clock)() + self::BUDGET;
        foreach ($titles as $index => $title) {
            if (($this->clock)() >= $end) {
                return new BulkResult($done, $refused, 0, count($titles) - $index);
            }
            try {
                $change($title);
                $done[] = $title;
            } catch (TonveilException $e) {
                if ($e->error === TonveilError::Refused && !$e->unknown) {
                    $refused++;
                    continue;
                }
                $unclear = (int)$e->unknown;

                return new BulkResult($done, $refused, $unclear, count($titles) - $index - $unclear, $e);
            }
        }

        return new BulkResult($done, $refused, 0, 0);
    }
}
