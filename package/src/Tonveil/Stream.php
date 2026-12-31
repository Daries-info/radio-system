<?php

/**
 * A stream as Tonveil tells it.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Stream
{
    /**
     * @param list<string> $listenerFormats
     * @param list<int> $listenerBitrates
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public string $timezone,
        public int $djPort,
        public int $listenerPort,
        public int $graceSeconds,
        public ?int $maxWaitSeconds,
        public int $crossfadeMs,
        public int $djBufferMs,
        public int $defaultBitrate,
        public array $listenerFormats,
        public array $listenerBitrates,
        public bool $opusTitles,
        public bool $autodjEnabled,
        /** The stream runs with other ports than the stored ones. */
        public bool $restartRequired,
    ) {}

    /** Ids go into paths of the API, nothing else may pass. */
    public static function isId(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id) === 1;
    }

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $id = $answer['id'] ?? null;
        if (!is_string($id) || !self::isId($id) || !is_string($answer['name'] ?? null) || !is_int($answer['listener_port'] ?? null)) {
            throw new TonveilException(TonveilError::Answer);
        }
        $int = static fn(string $key): int => is_int($answer[$key] ?? null) ? $answer[$key] : 0;
        $list = static fn(string $key): array => is_array($answer[$key] ?? null) ? $answer[$key] : [];

        return new self(
            strtolower($id),
            $answer['name'],
            is_string($answer['description'] ?? null) ? $answer['description'] : '',
            is_string($answer['timezone'] ?? null) ? $answer['timezone'] : 'UTC',
            $int('dj_port'),
            $answer['listener_port'],
            $int('grace_seconds'),
            is_int($answer['max_wait_seconds'] ?? null) ? $answer['max_wait_seconds'] : null,
            $int('crossfade_ms'),
            $int('dj_buffer_ms'),
            $int('default_bitrate'),
            array_values(array_filter($list('listener_formats'), is_string(...))),
            array_values(array_filter($list('listener_bitrates'), is_int(...))),
            ($answer['opus_titles'] ?? null) === true,
            ($answer['autodj_enabled'] ?? null) === true,
            ($answer['restart_required'] ?? null) === true,
        );
    }
}
