<?php

/**
 * A playlist of a server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Playlist
{
    /** @param list<string> $categoryIds */
    public function __construct(
        public string $id,
        public string $name,
        /** Null if all streams may use it. */
        public ?string $streamId,
        public PlaylistKind $kind,
        public bool $shuffle,
        public array $categoryIds,
        /** Entries of a list of titles, 0 for one of categories. */
        public int $count,
        /** Plays on streams without a plan. */
        public bool $default,
    ) {}

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $id = $answer['id'] ?? null;
        $kind = PlaylistKind::tryFrom(is_string($answer['kind'] ?? null) ? $answer['kind'] : '');
        $stream = $answer['stream_id'] ?? null;
        if (!is_string($id) || !Stream::isId($id) || !is_string($answer['name'] ?? null) || $kind === null
            || ($stream !== null && (!is_string($stream) || !Stream::isId($stream)))
        ) {
            throw new TonveilException(TonveilError::Answer);
        }
        $categories = is_array($answer['category_ids'] ?? null) ? $answer['category_ids'] : [];

        return new self(
            strtolower($id),
            $answer['name'],
            $stream === null ? null : strtolower($stream),
            $kind,
            ($answer['shuffle'] ?? null) === true,
            array_values(array_filter(
                array_map(static fn(mixed $category): string => is_string($category) ? strtolower($category) : '', $categories),
                Stream::isId(...),
            )),
            is_int($answer['item_count'] ?? null) ? $answer['item_count'] : 0,
            ($answer['is_default'] ?? null) === true,
        );
    }
}
