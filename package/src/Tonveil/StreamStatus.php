<?php

/**
 * What a stream is doing right now. Visitors never get the title which comes next.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class StreamStatus
{
    /** States of a DJ who holds the place of the stream. */
    public const array DJ_STATES = ['live', 'waiting', 'stalled', 'grace'];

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
        public string $djId = '',
        /** When a waiting DJ is expected on air, 0 if unknown. */
        public int $onAirAt = 0,
        /** This start of the title of the AutoDJ. */
        public string $playbackId = '',
        /** Empty unless asked for. */
        public string $nextArtist = '',
        public string $nextTitle = '',
    ) {}

    /**
     * @param array<mixed> $answer
     * @param bool $withNext the title which comes next is for the crew only, never for visitors
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer, bool $withNext = false): self
    {
        if (!is_bool($answer['running'] ?? null) || !is_string($answer['program'] ?? null)) {
            throw new TonveilException(TonveilError::Answer);
        }
        $dj = is_array($answer['dj'] ?? null) ? $answer['dj'] : [];
        $track = is_array($answer['track'] ?? null) ? $answer['track'] : [];
        $next = $withNext && is_array($answer['next'] ?? null) ? $answer['next'] : [];
        $text = static fn(array $data, string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
        $onAirAt = strtotime($text($dj, 'on_air_at'));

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
            $text($dj, 'id'),
            $onAirAt === false ? 0 : $onAirAt,
            $text($track, 'playback_id'),
            $text($next, 'artist'),
            $text($next, 'title'),
        );
    }
}
