<?php

/**
 * One title or DJ program which was on air.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use DateTimeImmutable;
use Exception;

final readonly class HistoryEntry
{
    public function __construct(
        public int $id,
        /** autodj, insert or dj */
        public string $source,
        /** music, jingle, ad or other, empty for DJ programs */
        public string $mediaType,
        public string $artist,
        public string $title,
        public string $djName,
        public DateTimeImmutable $startedAt,
        public int $playedMs,
    ) {}

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $text = static fn(string $key): string => is_string($answer[$key] ?? null) ? $answer[$key] : '';
        if (!is_int($answer['id'] ?? null) || $text('started_at') === '') {
            throw new TonveilException(TonveilError::Answer);
        }
        try {
            $started = new DateTimeImmutable($text('started_at'));
        } catch (Exception) {
            throw new TonveilException(TonveilError::Answer);
        }

        return new self(
            $answer['id'],
            $text('source'),
            $text('media_type'),
            $text('artist'),
            $text('title'),
            $text('dj_name'),
            $started,
            is_int($answer['played_ms'] ?? null) ? $answer['played_ms'] : 0,
        );
    }
}
