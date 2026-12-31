<?php

/**
 * What the crew is told about a station.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

use Closure;
use Daries\Radio\Tonveil\StreamStatus;

/** The one place which picks the values: never an address or other data of the server. */
final readonly class LivePayload
{
    /**
     * @param Closure(string, array<string, int|string>): string $text
     * @param Closure(int): string $time
     */
    public function __construct(private Closure $text, private Closure $time) {}

    /**
     * @return array{id: int, title: string, color: string, running: bool, state: string, program: string,
     *     song: string, listeners: string, dj: string, note: string}
     */
    public function card(LiveState $live): array
    {
        $status = $live->status;
        $running = $status !== null && $status->running;

        return [
            'id' => $live->station->id,
            'title' => $live->station->title,
            'color' => $live->station->color,
            'running' => $running,
            'state' => $status === null ? '' : $this->text($running ? 'radio.stream.running' : 'radio.stream.stopped'),
            'program' => $status !== null && in_array($status->program, ['offline', 'silence', 'dj', 'autodj'], true)
                ? $this->text(\sprintf('radio.stream.program.%s', $status->program))
                : '',
            'song' => $running && in_array($status->program, ['dj', 'autodj'], true) ? $status->title : '',
            'listeners' => $running ? $this->text('radio.player.listeners', ['n' => $status->listeners]) : '',
            'dj' => $status === null ? '' : $this->dj($status),
            'note' => $live->problem === null ? '' : $this->text(\sprintf('radio.crew.problem.%s', $live->problem->value)),
        ];
    }

    private function dj(StreamStatus $status): string
    {
        if (!in_array($status->djState, StreamStatus::DJ_STATES, true)) {
            return '';
        }
        $line = $this->text(\sprintf('radio.crew.dj.%s', $status->djState), ['name' => $this->name($status)]);

        return $status->djState === 'waiting' && $status->onAirAt > 0
            ? \sprintf('%s, %s', $line, $this->text('radio.crew.dj.expected', ['time' => ($this->time)($status->onAirAt)]))
            : $line;
    }

    private function name(StreamStatus $status): string
    {
        return $status->djName === '' ? $this->text('radio.crew.dj.unnamed') : $status->djName;
    }

    /** @param array<string, int|string> $params */
    private function text(string $key, array $params = []): string
    {
        return ($this->text)($key, $params);
    }
}
