<?php

/**
 * Changes things one request at a time, for what Tonveil cannot do for many at once.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Closure;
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
     * Goes on after a clear refusal of one only: after anything else the server would not
     * answer the next one either.
     *
     * @template T
     *
     * @param list<T> $items
     * @param Closure(T): mixed $change
     * @return BulkResult<T>
     */
    public function each(array $items, Closure $change): BulkResult
    {
        $done = [];
        $refused = 0;
        $end = ($this->clock)() + self::BUDGET;
        foreach ($items as $index => $item) {
            if (($this->clock)() >= $end) {
                return new BulkResult($done, $refused, 0, count($items) - $index);
            }
            try {
                $change($item);
                $done[] = $item;
            } catch (TonveilException $e) {
                if ($e->error === TonveilError::Refused && !$e->unknown) {
                    $refused++;
                    continue;
                }
                $unclear = (int)$e->unknown;

                return new BulkResult($done, $refused, $unclear, count($items) - $index - $unclear, $e);
            }
        }

        return new BulkResult($done, $refused, 0, 0);
    }
}
