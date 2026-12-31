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
use Daries\Radio\Status\Status;
use Daries\Radio\Tonveil\StreamStatus;

/** The one place which picks the values: never an address or other data of the server. */
final readonly class LivePayload
{
    /** Setting which shows the crew the title which comes next. */
    public const string NEXT_TITLE = 'daries.radio-system.next_title';

    /**
     * @param Closure(string, array<string, int|string>): string $text
     * @param Closure(int): string $time
     * @param bool $control whether the visitor may control what is on air
     * @param bool $next whether the title which comes next is shown, never for guests
     */
    public function __construct(
        private Closure $text,
        private Closure $time,
        private bool $control = false,
        private bool $next = false,
    ) {}

    /**
     * @return array{id: int, title: string, color: string, running: bool, state: string, program: string,
     *     song: string, next: string, listeners: string, dj: string, note: string, playbackId: string, djId: string, djState: string,
     *     skip: bool, onAir: bool, disconnect: bool, confirm: string, question: string}
     */
    public function card(LiveState $live): array
    {
        $status = $live->status;
        $running = $status !== null && $status->running;
        $control = $this->control && $live->controllable;
        $djState = $status->djState ?? 'none';
        $djId = $status->djId ?? '';
        $playbackId = $status->playbackId ?? '';
        $disconnect = $control && $djId !== '' && in_array($djState, StreamStatus::DJ_STATES, true);
        // {block} stays for the script, which knows the chosen duration.
        $confirm = $disconnect && $status !== null
            ? $this->text('radio.crew.disconnect_confirm', ['name' => $this->name($status), 'block' => '{block}'])
            : '';

        return [
            'id' => $live->station->id,
            'title' => $live->station->title,
            'color' => $live->station->color,
            'running' => $running,
            'state' => $status === null ? '' : $this->text($running ? 'radio.stream.running' : 'radio.stream.stopped'),
            'program' => $status !== null && in_array($status->program, ['offline', 'silence', 'dj', 'autodj'], true)
                ? $this->text(\sprintf('radio.stream.program.%s', $status->program))
                : '',
            'song' => $running ? $this->song($status) : '',
            // While a DJ waits it is not the title of the AutoDJ which follows.
            'next' => $this->next && $running && $status->program === 'autodj' && $djState !== 'waiting' && $status->nextTitle !== ''
                ? $this->text('radio.crew.next', ['title' => new Status(title: $status->nextTitle, artist: $status->nextArtist)->song()])
                : '',
            'listeners' => $running ? $this->text('radio.player.listeners', ['n' => $status->listeners]) : '',
            'dj' => $status === null ? '' : $this->dj($status),
            'note' => $live->problem === null ? '' : $this->text(\sprintf('radio.crew.problem.%s', $live->problem->value)),
            'playbackId' => $playbackId,
            'djId' => $djId,
            'djState' => $djState,
            // Skipping while a DJ waits would put the DJ on air.
            'skip' => $control && $running && $status->program === 'autodj' && $playbackId !== '' && $djState !== 'waiting',
            'onAir' => $control && $running && $djId !== '' && in_array($djState, ['waiting', 'stalled'], true),
            'disconnect' => $disconnect,
            'confirm' => $confirm,
            // Until the script has run, with the duration which is chosen at first.
            'question' => str_replace('{block}', $this->text(\sprintf('radio.crew.block.%d', LiveCommand::DEFAULT_BLOCK)), $confirm),
        ];
    }

    /** During a jingle or an ad the title for listeners is the name of the stream. */
    private function song(StreamStatus $status): string
    {
        return match (true) {
            $status->program === 'autodj' && $status->trackTitle !== '' => new Status(title: $status->trackTitle, artist: $status->trackArtist)->song(),
            $status->program === 'autodj', $status->program === 'dj' => $status->title,
            default => '',
        };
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
