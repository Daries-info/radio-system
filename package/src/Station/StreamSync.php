<?php

/**
 * Keeps the stations of Tonveil streams in line with their streams.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Station;

use Daries\Radio\Source\SourceType;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\StreamAddresses;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\TonveilException;

final readonly class StreamSync
{
    public function __construct(private Stations $stations, private Servers $servers, private Clients $clients) {}

    /** A new station for the stream, inactive until someone has looked at it. */
    public function adopt(Server $server, Stream $stream): int
    {
        return $this->stations->save(null, [
            'title' => mb_substr($stream->name, 0, 100),
            'description' => mb_substr($stream->description, 0, 1000),
            'color' => Station::DEFAULT_COLOR,
            'source' => SourceType::Tonveil->value,
            'audience' => 'all',
            'active' => 0,
            'sort' => $this->stations->nextSort(),
            'server_id' => $server->id,
            'stream_id' => $stream->id,
            'stream_name' => mb_substr($stream->name, 0, 100),
            'dj_port' => $stream->djPort,
        ] + StreamAddresses::of($server, $stream));
    }

    /** Stores addresses and name of the stream at its station, if they differ. */
    public function apply(Station $station, Server $server, Stream $stream): void
    {
        // Until the restart the stream still listens on the old ports.
        $port = $stream->restartRequired ? parse_url($station->urlNormal, PHP_URL_PORT) : null;
        $data = StreamAddresses::of($server, $stream, is_int($port) ? $port : null) + [
            'stream_name' => mb_substr($stream->name, 0, 100),
            'dj_port' => $stream->restartRequired && $station->djPort > 0 ? $station->djPort : $stream->djPort,
        ];
        $stored = [
            'url_normal' => $station->urlNormal, 'url_low' => $station->urlLow, 'url_high' => $station->urlHigh,
            'stream_name' => $station->streamName, 'dj_port' => $station->djPort,
        ];
        if ($data !== $stored) {
            $this->stations->save($station->id, $data);
        }
    }

    /**
     * The stations of one server. Without an answer they stay as they are.
     */
    public function server(Server $server): void
    {
        $stations = $this->stations->ofServer($server->id);
        if ($stations === [] || !$server->mayBeAsked(time())) {
            return;
        }
        try {
            $streams = array_column(new StreamsApi($this->clients->for($server))->all(), null, 'id');
        } catch (TonveilException) {
            return;
        }
        foreach ($stations as $station) {
            // A stream which is gone is shown at the station, nothing is changed.
            if (isset($streams[$station->streamId])) {
                $this->apply($station, $server, $streams[$station->streamId]);
            }
        }
    }

    public function all(): void
    {
        foreach ($this->servers->all() as $server) {
            $this->server($server);
        }
    }
}
