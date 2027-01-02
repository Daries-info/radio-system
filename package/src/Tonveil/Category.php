<?php

/**
 * A category of the library of a server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Category
{
    public function __construct(
        public string $id,
        public string $name,
        /** Titles in it, removed ones left out. */
        public int $count,
        /** New music goes into it, it cannot be deleted. */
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
        if (!is_string($id) || !Stream::isId($id) || !is_string($answer['name'] ?? null)) {
            throw new TonveilException(TonveilError::Answer);
        }

        return new self(
            strtolower($id),
            $answer['name'],
            is_int($answer['media_count'] ?? null) ? $answer['media_count'] : 0,
            ($answer['is_default'] ?? null) === true,
        );
    }
}
