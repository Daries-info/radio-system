<?php

/**
 * Asks Tonveil what the station of a stream plays.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Daries\Radio\Source\NowPlaying;
use Daries\Radio\Source\SourceError;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Tonveil\Client;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\HistoryApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\StreamStatus;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;

final readonly class TonveilReader
{
    /** Visitors wait for the answer. */
    private const int SECONDS = 3;

    /** Pause for all stations of a server which did not answer. */
    private const int PAUSE = 30;

    public function __construct(
        private Stations $stations,
        private StatusStore $store,
        private Servers $servers,
        private Clients $clients,
        private TonveilHistory $history,
    ) {}

    /** Null if this website cannot ask Tonveil. */
    public static function of(App $app): ?self
    {
        return Transport::available()
            ? new self(
                new Stations($app->db),
                new StatusStore($app->db),
                new Servers($app->db),
                new Clients($app->crypto, new Transport(seconds: self::SECONDS)),
                new TonveilHistory($app->db),
            )
            : null;
    }

    /** Asks if the station is due and stores the answer. */
    public function read(int $id, int $now): void
    {
        $station = $this->stations->find($id);
        if ($station === null || $station->streamId === null) {
            return;
        }
        $server = $this->servers->find((int)$station->serverId);
        if ($server !== null && $server->retryAt > $now) {
            return;
        }
        // Reserved right before the request: a reservation expires after a few seconds.
        $claim = $this->store->reserve($id, $now);
        if ($claim === null) {
            return;
        }
        if ($server === null || !$this->usable($server, $now)) {
            $this->store->failed($id, $claim, SourceError::Server, $now);

            return;
        }
        $previous = $this->store->read($id, $now);
        try {
            $client = $this->clients->for($server);
            $status = new StreamsApi($client)->status($station->streamId);
        } catch (TonveilException $e) {
            $this->store->failed($id, $claim, $this->failure($server, $e, $now), $now);

            return;
        }
        $playing = $this->playing($status, $station, $previous, $client);
        // The titles come from the history of Tonveil only.
        $this->store->succeeded($id, $claim, $playing, $now, record: false);

        $same = mb_strtolower($playing->artist) === mb_strtolower($previous->artist)
            && mb_strtolower($playing->title) === mb_strtolower($previous->title);
        if ($playing->title !== '' && !$same) {
            try {
                $entries = new HistoryApi($client)->entries($station->streamId, limit: 20, exclude: HistoryApi::NOT_PUBLIC);
                $this->history->save($station, $entries, $now);
            } catch (TonveilException) {
                // The task catches up.
            }
        }
    }

    /** Fills gaps in the history, for the task. */
    public function catchUp(Station $station, int $now, int $keepDays): void
    {
        $server = $this->servers->find((int)$station->serverId);
        if ($station->streamId === null || $server === null || $server->retryAt > $now || !$this->usable($server, $now)) {
            return;
        }
        try {
            $this->history->catchUp(new HistoryApi($this->clients->for($server)), $station, $now, $keepDays);
        } catch (TonveilException $e) {
            $this->failure($server, $e, $now);
        }
    }

    private function usable(Server $server, int $now): bool
    {
        return $server->mayBeAsked($now) && ServerCheck::supports($server->version);
    }

    /** Never the title which comes next. */
    private function playing(StreamStatus $status, Station $station, Status $previous, Client $client): NowPlaying
    {
        if (!$status->running || $status->program === 'offline') {
            return new NowPlaying(false, listeners: 0);
        }
        if ($status->program === 'dj') {
            // Without a title Tonveil shows the name of the DJ or of the stream instead.
            $title = in_array($status->title, [$status->djName, $station->streamName], true) ? '' : $status->title;

            return NowPlaying::from(true, '', $title, $status->listeners);
        }
        if ($status->program !== 'autodj') {
            return new NowPlaying(true, listeners: $status->listeners);
        }
        $track = NowPlaying::from(true, $status->trackArtist, $status->trackTitle, $status->listeners);
        if ($status->trackSource !== 'insert' || $this->listed($client, (string)$station->streamId, $track)) {
            return $track;
        }

        // A jingle or an ad: the title before it stays.
        return new NowPlaying(true, $previous->artist, $previous->title, $status->listeners);
    }

    /** Whether the newest title of the history is this one. Inserts can also be music. */
    private function listed(Client $client, string $stream, NowPlaying $track): bool
    {
        try {
            $newest = new HistoryApi($client)->entries($stream, limit: 1, exclude: HistoryApi::NOT_PUBLIC)[0] ?? null;
        } catch (TonveilException) {
            return false;
        }
        if ($newest === null) {
            return false;
        }
        $listed = NowPlaying::from(true, $newest->artist, $newest->title, null);

        return [$listed->artist, $listed->title] === [$track->artist, $track->title];
    }

    /** Notes at the server what keeps it from being asked. */
    private function failure(Server $server, TonveilException $e, int $now): SourceError
    {
        $failed = ['error' => $e->error->value, 'failures' => $server->failures + 1, 'checked_at' => $now];
        switch ($e->error) {
            case TonveilError::Unauthorized:
                // No further attempts: Tonveil blocks an address after failed logins.
                $this->servers->record($server, $failed);

                return SourceError::Server;
            case TonveilError::RateLimited:
                $this->servers->record($server, $failed + ['next_check_at' => $now + min($e->retryAfter ?? 600, 3600)]);

                return SourceError::Server;
            case TonveilError::Certificate:
                // The next check reads the new one and asks for a confirmation.
                $this->servers->record($server, $failed + ['next_check_at' => 0]);

                return SourceError::Server;
            case TonveilError::Unreachable:
            case TonveilError::Unavailable:
                $this->servers->record($server, ['retry_at' => $now + self::PAUSE]);

                return SourceError::Unreachable;
            case TonveilError::Refused:
                return $e->apiCode === 'not_found' ? SourceError::Stream : SourceError::Answer;
            case TonveilError::Answer:
                return SourceError::Answer;
            default:
                return SourceError::Server;
        }
    }
}
