<?php

/**
 * The rotation of a title from today on, days in UTC.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Rotation
{
    /** @param list<RotationRange> $ranges days which are not low, in their order */
    public function __construct(public RotationLevel $level, public array $ranges) {}

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $level = is_string($answer['level'] ?? null) ? RotationLevel::tryFrom($answer['level']) : null;
        if ($level === null || !is_array($answer['ranges'] ?? null)) {
            throw new TonveilException(TonveilError::Answer);
        }
        $ranges = [];
        foreach ($answer['ranges'] as $range) {
            $from = is_array($range) && is_string($range['from'] ?? null) ? $range['from'] : '';
            $to = is_array($range) && is_string($range['to'] ?? null) ? $range['to'] : '';
            $of = is_array($range) && is_string($range['level'] ?? null) ? RotationLevel::tryFrom($range['level']) : null;
            if (preg_match('/^\d{4}-\d\d-\d\d\z/', $from) !== 1 || preg_match('/^\d{4}-\d\d-\d\d\z/', $to) !== 1 || $of === null) {
                throw new TonveilException(TonveilError::Answer);
            }
            $ranges[] = new RotationRange($from, $to, $of);
        }

        return new self($level, $ranges);
    }
}
