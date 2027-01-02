<?php

/**
 * A title of the library of a server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Media
{
    public const array TYPES = ['music', 'jingle', 'ad', 'other'];

    public const array STATES = ['pending', 'ready', 'needs_info', 'failed', 'missing', 'removed'];

    /** File extensions which Tonveil accepts. */
    public const array FORMATS = ['mp3', 'aac', 'm4a', 'm4b', 'mp4', 'flac', 'wav', 'aif', 'aiff', 'ogg', 'oga', 'opus'];

    public function __construct(
        public string $id,
        public string $path,
        public int $size,
        public string $type,
        public string $state,
        public string $title,
        public string $artist,
        public string $album,
        public string $genre,
        public ?int $year,
        public int $durationMs,
        public ?int $startCutMs,
        public ?int $endCutMs,
        /** First and last audible position which Tonveil found. */
        public ?int $audioStartMs,
        public ?int $audioEndMs,
        /** Why the analysis failed. */
        public string $error,
        public bool $artistMissing,
        public string $originalName,
        /** @var list<string> */
        public array $categoryIds = [],
        /** Level of today (UTC), only music follows it. */
        public RotationLevel $rotationLevel = RotationLevel::Low,
    ) {}

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $id = $answer['id'] ?? null;
        if (!is_string($id) || !Stream::isId($id) || !is_string($answer['title'] ?? null) || !is_string($answer['state'] ?? null)) {
            throw new TonveilException(TonveilError::Answer);
        }
        $text = static fn(string $key): string => is_string($answer[$key] ?? null) ? $answer[$key] : '';
        $number = static fn(string $key): ?int => is_int($answer[$key] ?? null) ? $answer[$key] : null;
        $missing = is_array($answer['missing_fields'] ?? null) ? $answer['missing_fields'] : [];

        return new self(
            strtolower($id),
            $text('path'),
            $number('size') ?? 0,
            $text('type'),
            $answer['state'],
            $answer['title'],
            $text('artist'),
            $text('album'),
            $text('genre'),
            $number('year'),
            $number('duration_ms') ?? 0,
            $number('start_cut_ms'),
            $number('end_cut_ms'),
            $number('audio_start_ms'),
            $number('audio_end_ms'),
            $text('error'),
            in_array('artist', $missing, true),
            $text('original_name'),
            array_values(array_filter(
                array_map(static fn(mixed $category): string => is_string($category) ? strtolower($category) : '', is_array($answer['category_ids'] ?? null) ? $answer['category_ids'] : []),
                Stream::isId(...),
            )),
            RotationLevel::tryFrom($text('rotation_level')) ?? RotationLevel::Low,
        );
    }
}
