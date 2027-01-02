<?php

/**
 * One entry of a playlist. A title may be in it more than once, each time with an id of its own.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class PlaylistEntry
{
    public function __construct(public string $id, public Media $media) {}

    /**
     * @param array<mixed> $answer
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $id = $answer['id'] ?? null;
        if (!is_string($id) || !Stream::isId($id) || !is_array($answer['media'] ?? null)) {
            throw new TonveilException(TonveilError::Answer);
        }

        return new self(strtolower($id), Media::fromAnswer($answer['media']));
    }
}
