<?php

/**
 * Carries out what the crew asks for.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

use Daries\Radio\Station\Station;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;

final readonly class LiveControl
{
    /** Refusals of Tonveil with a text of their own. */
    private const array CODES = ['not_playing', 'not_waiting', 'no_dj', 'changed', 'not_found', 'validation_failed'];

    public function __construct(private Servers $servers, private Clients $clients) {}

    /** @param Station $station one of the board */
    public function run(Station $station, LiveCommand $command, int $now): LiveOutcome
    {
        $server = $this->servers->find((int)$station->serverId);
        if ($server === null || !$server->has('streams:control')) {
            return $this->problem(LiveProblem::Server);
        }
        if (!LiveBoard::usable($server, $now)) {
            return $this->problem(LiveBoard::unusable($server, $now));
        }
        $stream = (string)$station->streamId;
        $name = '';
        try {
            $api = new StreamsApi($this->clients->for($server));
            if ($command->djId !== '') {
                // The name for the log comes from Tonveil, not from the form.
                $status = $api->status($stream);
                $name = $status->djId === $command->djId ? $status->djName : '';
            }
            match ($command->action) {
                LiveAction::Skip => $api->skip($stream, $command->playbackId),
                LiveAction::OnAir => $api->putOnAir($stream, $command->djId),
                LiveAction::Disconnect => $api->disconnect($stream, $command->djId, $command->djState, $command->block),
            };
        } catch (TonveilException $e) {
            if ($e->unknown) {
                return new LiveOutcome(LiveResult::Unknown, 'radio.crew.unknown', $name);
            }
            new ServerFailures($this->servers)->note($server, $e, $now);
            if ($e->error !== TonveilError::Refused || !in_array($e->apiCode, self::CODES, true)) {
                return $this->problem(LiveProblem::of($e));
            }

            return new LiveOutcome(
                in_array($e->apiCode, ['changed', 'not_waiting'], true) ? LiveResult::Moot : LiveResult::Failed,
                \sprintf('radio.crew.error.%s', $e->apiCode),
                $name,
            );
        }

        return new LiveOutcome(LiveResult::Done, djName: $name);
    }

    private function problem(LiveProblem $problem): LiveOutcome
    {
        return new LiveOutcome(LiveResult::Failed, \sprintf('radio.crew.problem.%s', $problem->value));
    }
}
