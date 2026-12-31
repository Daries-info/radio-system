<?php

/**
 * What a stream is doing right now. The title which comes next is not read.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class StreamStatus
{
    public function __construct(
        public bool $running,
        /** offline, silence, dj or autodj */
        public string $program,
        public string $title = '',
        public int $listeners = 0,
        public string $djState = 'none',
        public string $djName = '',
        /** Empty without a title of the AutoDJ, else autodj or insert. */
        public string $trackSource = '',
        public string $trackArtist = '',
        public string $trackTitle = '',
        public bool $restartRequired = false,
        /** Why the stream could not be started, as Tonveil says it. */
        public string $lastError = '',
    ) {}

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        if (!is_bool($answer['running'] ?? null) || !is_string($answer['program'] ?? null)) {
            throw new TonveilException(TonveilError::Answer);
        }
        $dj = is_array($answer['dj'] ?? null) ? $answer['dj'] : [];
        $track = is_array($answer['track'] ?? null) ? $answer['track'] : [];
        $text = static fn(array $data, string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';

        return new self(
            $answer['running'],
            $answer['program'],
            $text($answer, 'title'),
            is_int($answer['listeners'] ?? null) ? max(0, $answer['listeners']) : 0,
            $text($dj, 'state'),
            $text($dj, 'display_name'),
            $text($track, 'source'),
            $text($track, 'artist'),
            $text($track, 'title'),
            ($answer['restart_required'] ?? null) === true,
            $text($answer, 'last_error'),
        );
    }
}
