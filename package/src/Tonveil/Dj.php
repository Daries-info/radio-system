<?php

/**
 * A DJ account as Tonveil tells it.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Dj
{
    /** @param list<string> $streamIds streams on which the account may send */
    public function __construct(
        public string $id,
        public string $username,
        public string $displayName,
        public bool $enabled,
        public array $streamIds,
    ) {}

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $id = $answer['id'] ?? null;
        if (!is_string($id) || !Stream::isId($id) || !is_string($answer['username'] ?? null)
            || !is_string($answer['display_name'] ?? null) || !is_array($answer['stream_ids'] ?? null)
        ) {
            throw new TonveilException(TonveilError::Answer);
        }

        return new self(
            strtolower($id),
            $answer['username'],
            $answer['display_name'],
            ($answer['enabled'] ?? null) === true,
            array_values(array_map(strtolower(...), array_filter($answer['stream_ids'], is_string(...)))),
        );
    }
}
