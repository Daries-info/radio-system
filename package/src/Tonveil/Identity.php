<?php

/**
 * What Tonveil says about the API key.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Identity
{
    /**
     * @param list<string> $permissions of the role, also for a restricted key
     * @param list<string> $streamIds of a restricted key
     */
    public function __construct(
        public string $name,
        public string $role,
        public array $permissions,
        public bool $allStreams,
        public array $streamIds,
        /** Empty for servers up to 0.9.1. */
        public string $version,
        /** The key from the configuration of Tonveil, which works until there is an admin key. */
        public bool $envKey,
    ) {}

    /**
     * @param array<mixed> $answer of GET /me
     *
     * @throws TonveilException
     */
    public static function fromAnswer(array $answer): self
    {
        $strings = static fn(mixed $list): array => array_values(array_filter(is_array($list) ? $list : [], is_string(...)));
        if (!is_string($answer['name'] ?? null) || !is_string($answer['role'] ?? null)
            || !is_array($answer['permissions'] ?? null) || !is_bool($answer['all_streams'] ?? null)
        ) {
            throw new TonveilException(TonveilError::Answer);
        }

        return new self(
            $answer['name'],
            $answer['role'],
            $strings($answer['permissions']),
            $answer['all_streams'],
            $strings($answer['stream_ids'] ?? []),
            is_string($answer['server_version'] ?? null) ? $answer['server_version'] : '',
            !isset($answer['id']),
        );
    }
}
