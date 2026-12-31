<?php

/**
 * The streams of the stations for the crew.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

use Daries\Radio\Source\SourceType;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;

/** Every active stream station, whoever may see it on the website. */
final readonly class LiveBoard
{
    /** Time limit of one request. */
    private const int SECONDS = 3;

    /** The page waits at most about this long for all servers. */
    private const int BUDGET = 8;

    public function __construct(private Stations $stations, private Servers $servers, private Clients $clients) {}

    public static function of(App $app): self
    {
        return new self(
            new Stations($app->db),
            new Servers($app->db),
            new Clients($app->crypto, new Transport(seconds: self::SECONDS)),
        );
    }

    /** @return list<Station> */
    public function stations(): array
    {
        return array_values(array_filter($this->stations->all(), $this->lists(...)));
    }

    /** The station, if it is on the board. */
    public function find(int $id): ?Station
    {
        $station = $this->stations->find($id);

        return $station !== null && $this->lists($station) ? $station : null;
    }

    /** Whether a request can be sent to the server right now. */
    public static function usable(Server $server, int $now): bool
    {
        return $server->mayBeAsked($now) && $server->retryAt <= $now && ServerCheck::supports($server->version);
    }

    /**
     * @param bool $withNext whether the title which comes next is wanted
     * @return list<LiveState>
     */
    public function read(int $now, bool $withNext = false): array
    {
        $started = hrtime(true);
        $states = [];
        // Servers which failed here are not asked again: Tonveil blocks an address after failed logins.
        $failed = [];
        foreach ($this->stations() as $station) {
            $server = $this->servers->find((int)$station->serverId);
            if ($server === null) {
                $states[] = new LiveState($station, problem: LiveProblem::Server);
                continue;
            }
            $problem = $failed[$server->id] ?? (self::usable($server, $now) ? null : self::unusable($server, $now));
            if ($problem === null && (hrtime(true) - $started) / 1e9 >= self::BUDGET - self::SECONDS) {
                $problem = LiveProblem::Unreachable;
            }
            if ($problem !== null) {
                $states[] = new LiveState($station, problem: $problem);
                continue;
            }
            try {
                $status = new StreamsApi($this->clients->for($server))->status((string)$station->streamId, $withNext);
                $states[] = new LiveState($station, $status, controllable: $server->has('streams:control'));
            } catch (TonveilException $e) {
                if (new ServerFailures($this->servers)->note($server, $e, $now)) {
                    $failed[$server->id] = LiveProblem::of($e);
                }
                $states[] = new LiveState($station, problem: LiveProblem::of($e));
            }
        }

        return $states;
    }

    /** Why a server which is not usable cannot be asked. */
    public static function unusable(Server $server, int $now): LiveProblem
    {
        return $server->retryAt > $now || in_array($server->error, [TonveilError::Unreachable, TonveilError::Unavailable], true)
            ? LiveProblem::Unreachable
            : LiveProblem::Server;
    }

    private function lists(Station $station): bool
    {
        return $station->active && $station->source === SourceType::Tonveil
            && $station->serverId !== null && $station->streamId !== null;
    }
}
