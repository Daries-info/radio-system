<?php

/**
 * An action with everything it needs, checked.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

use Closure;
use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\StreamStatus;

/**
 * Tonveil acts on whatever is there if it is not told whom or what is meant. So a command
 * only exists with the ids which were shown.
 */
final readonly class LiveCommand
{
    /** Seconds for which a disconnected DJ can be kept out. */
    public const array BLOCKS = [0, 60, 900, 3600, 86400];

    public const int DEFAULT_BLOCK = 60;

    private function __construct(
        public LiveAction $action,
        public string $playbackId = '',
        public string $djId = '',
        public string $djState = '',
        public int $block = 0,
    ) {}

    /**
     * Null if something is missing or not one of the allowed values.
     *
     * @param Closure(string): string $input
     */
    public static function read(LiveAction $action, Closure $input): ?self
    {
        if ($action === LiveAction::Skip) {
            $playback = $input('playback_id');

            return Stream::isId($playback) ? new self($action, playbackId: $playback) : null;
        }
        $dj = $input('dj_id');
        if (!Stream::isId($dj)) {
            return null;
        }
        if ($action === LiveAction::OnAir) {
            return new self($action, djId: $dj);
        }
        $state = $input('dj_state');
        $block = array_find(self::BLOCKS, static fn(int $seconds): bool => (string)$seconds === $input('block'));

        return $block !== null && in_array($state, StreamStatus::DJ_STATES, true)
            ? new self($action, djId: $dj, djState: $state, block: $block)
            : null;
    }
}
