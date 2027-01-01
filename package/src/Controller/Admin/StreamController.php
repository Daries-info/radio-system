<?php

/**
 * The streams of a Tonveil server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Dj\DjSync;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\HistoryApi;
use Daries\Radio\Tonveil\HistoryExport;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\StreamSettings;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\StreamStatus;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;
use Forenkern\View\Form;
use RuntimeException;

use function Forenkern\t;

/** List, create, change, start, stop and delete streams, and make stations of them. */
final class StreamController extends Controller
{
    private const string SERVERS = 'admin/radio/servers';

    /** Longest period of one export. */
    private const int EXPORT_DAYS = 366;

    /** Errors of Tonveil with a text of their own. */
    private const array CODES = ['conflict', 'port_in_use', 'port_range_exhausted', 'validation_failed', 'not_found'];

    private Servers $servers { get => new Servers($this->app->db); }
    private Stations $stations { get => new Stations($this->app->db); }
    private Clients $clients { get => new Clients($this->app->crypto, new Transport()); }
    private StreamSync $sync { get => new StreamSync($this->stations, $this->servers, $this->clients); }

    public function index(int $id): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        $streams = [];
        $problem = null;
        try {
            $api = $this->api($server);
            foreach ($api->all() as $stream) {
                $streams[] = ['stream' => $stream, 'status' => $api->status($stream->id)];
            }
        } catch (TonveilException $e) {
            $problem = $this->message($server, $e);
        }

        return $this->view('daries.radio-system::admin/streams', [
            'server' => $server,
            'streams' => $streams,
            'problem' => $problem,
            'canCreate' => $this->canCreate($server),
        ]);
    }

    public function create(int $id): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        $this->need($this->canCreate($server));

        return $this->page($server, null, $this->form(null));
    }

    public function store(int $id): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        $this->need($this->canCreate($server));
        $form = $this->form(null)->read($this->request);
        if (!$form->valid) {
            return $this->page($server, null, $form, status: 422);
        }
        $data = StreamSettings::fromForm($this->entered($form));
        try {
            $stream = $this->api($server)->create($data);
        } catch (TonveilException $e) {
            return $this->refused($server, null, $form, $data, $e);
        }
        $this->app->adminLog->add('radio.stream.create', $stream->name);

        return $this->redirect($this->path($server, $stream->id), t('saved'));
    }

    public function edit(int $id, string $sid): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        try {
            $api = $this->api($server);
            $stream = $api->find($sid);
            $status = $api->status($stream->id);
        } catch (TonveilException $e) {
            return $this->redirect($this->path($server), $this->message($server, $e), 'error');
        }

        return $this->page($server, $stream, $this->form($stream), $status);
    }

    public function update(int $id, string $sid): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        $this->need($server->has('streams:write'));
        try {
            $api = $this->api($server);
            $stream = $api->find($sid);
        } catch (TonveilException $e) {
            return $this->redirect($this->path($server), $this->message($server, $e), 'error');
        }
        $form = $this->form($stream)->read($this->request);
        if (!$form->valid) {
            return $this->page($server, $stream, $form, status: 422);
        }
        $changes = StreamSettings::changes($stream, StreamSettings::fromForm($this->entered($form)));
        if ($changes === []) {
            return $this->redirect($this->path($server, $stream->id), t('saved'));
        }
        try {
            $stream = $api->update($stream->id, $changes);
        } catch (TonveilException $e) {
            return $this->refused($server, $stream, $form, $changes, $e);
        }
        $this->app->adminLog->add('radio.stream.update', $stream->name);
        $this->follow($server, $stream);

        return $this->redirect($this->path($server, $stream->id), t('saved'));
    }

    public function start(int $id, string $sid): Response
    {
        return $this->control($id, $sid, 'start');
    }

    public function stop(int $id, string $sid): Response
    {
        return $this->control($id, $sid, 'stop');
    }

    public function restart(int $id, string $sid): Response
    {
        return $this->control($id, $sid, 'restart');
    }

    public function delete(int $id, string $sid): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        $this->need($server->has('streams:write'));
        try {
            $api = $this->api($server);
            $stream = $api->find($sid);
            $api->delete($stream->id);
        } catch (TonveilException $e) {
            return $this->redirect($this->path($server), $this->message($server, $e), 'error');
        }
        $this->app->adminLog->add('radio.stream.delete', $stream->name);
        $station = $this->stations->ofStream($server->id, $stream->id);
        if ($station !== null) {
            $this->stations->detach($station);
        }
        // The server removes the access with the stream, this updates what is stored about it.
        DjSync::of($this->app)->server($server);

        return $this->redirect($this->path($server), t('deleted'));
    }

    public function history(int $id, string $sid): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        try {
            $stream = $this->api($server)->find($sid);
        } catch (TonveilException $e) {
            return $this->redirect($this->path($server), $this->message($server, $e), 'error');
        }

        return $this->exportPage($server, $stream, $this->range($stream));
    }

    public function export(int $id, string $sid): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        try {
            $stream = $this->api($server)->find($sid);
        } catch (TonveilException $e) {
            return $this->redirect($this->path($server), $this->message($server, $e), 'error');
        }
        $form = $this->range($stream)->read($this->request);
        if (!$form->valid) {
            return $this->exportPage($server, $stream, $form, 422);
        }
        $zone = $this->zone($stream);
        $from = new DateTimeImmutable((string)$form->get('from'), $zone);
        $last = new DateTimeImmutable((string)$form->get('to'), $zone);
        if ($last < $from || $from->diff($last)->days >= self::EXPORT_DAYS) {
            $form->error('to', t($last < $from ? 'radio.stream.export.order' : 'radio.stream.export.range', ['n' => self::EXPORT_DAYS]));

            return $this->exportPage($server, $stream, $form, 422);
        }
        if (!$this->app->throttle->allow('daries.radio-system.export', 10, 600)) {
            return $this->exportPage($server, $stream, $form, 429, t('radio.stream.export.slow'));
        }
        @set_time_limit(300);
        $path = \sprintf('%s/storage/tmp/%s', $this->app->root, bin2hex(random_bytes(16)));
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        // The file names DJs, it must not stay if the request is aborted.
        register_shutdown_function(static fn(): bool => is_file($path) && unlink($path));
        $file = fopen($path, 'x') ?: throw new RuntimeException('The export cannot be written.');
        try {
            new HistoryExport(new HistoryApi($this->clients->for($server)))->write(
                $file,
                $stream->id,
                $from,
                // The last day is part of the export.
                $last->modify('+1 day'),
                array_map(
                    static fn(string $column): string => t(\sprintf('radio.stream.export.column.%s', $column)),
                    ['start', 'duration', 'artist', 'title', 'source', 'type', 'dj'],
                ),
                $this->names(),
            );
        } catch (TonveilException $e) {
            return $this->exportPage($server, $stream, $form, 502, $this->message($server, $e));
        } finally {
            fclose($file);
        }
        $this->app->adminLog->add('radio.stream.export', $stream->name);

        return Response::download($path, \sprintf('%s_%s_%s.csv', $stream->name, $from->format('Y-m-d'), $last->format('Y-m-d')), 'text/csv; charset=utf-8');
    }

    public function adopt(int $id, string $sid): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        $this->need($this->app->user->can(Station::MANAGE));
        try {
            $stream = $this->api($server)->find($sid);
        } catch (TonveilException $e) {
            return $this->redirect($this->path($server), $this->message($server, $e), 'error');
        }
        // A stream has one station only.
        $station = $this->stations->ofStream($server->id, $stream->id);
        if ($station === null) {
            $new = $this->sync->adopt($server, $stream);
            $this->app->adminLog->add('radio.station.create', $stream->name);

            return $this->redirect(\sprintf('admin/radio/stations/%d', $new), t('radio.stream.adopted'));
        }

        return $this->redirect(\sprintf('admin/radio/stations/%d', $station->id));
    }

    private function range(Stream $stream): Form
    {
        $today = new DateTimeImmutable('now', $this->zone($stream));

        return new Form()
            ->add('from', 'date', t('radio.stream.export.from'), $today->format('Y-m-01'), ['required' => true])
            ->add('to', 'date', t('radio.stream.export.to'), $today->format('Y-m-d'), ['required' => true]);
    }

    private function zone(Stream $stream): DateTimeZone
    {
        try {
            return new DateTimeZone($stream->timezone);
        } catch (Exception) {
            // Tonveil may know a zone which PHP does not.
            return new DateTimeZone('UTC');
        }
    }

    /** @return array<string, string> */
    private function names(): array
    {
        $names = [];
        foreach (['source' => ['autodj', 'dj', 'insert'], 'type' => ['music', 'jingle', 'ad', 'other']] as $kind => $values) {
            foreach ($values as $value) {
                $names[$value] = t(\sprintf('radio.stream.export.%s.%s', $kind, $value));
            }
        }

        return $names;
    }

    private function exportPage(Server $server, Stream $stream, Form $form, int $status = 200, ?string $problem = null): Response
    {
        return $this->view('daries.radio-system::admin/history-export', [
            'server' => $server,
            'stream' => $stream,
            'form' => $form,
            'problem' => $problem,
        ], $status);
    }

    /** @param 'start'|'stop'|'restart' $action */
    private function control(int $id, string $sid, string $action): Response
    {
        $server = $this->server($id);
        if ($server instanceof Response) {
            return $server;
        }
        $this->need($server->has('streams:control'));
        try {
            $api = $this->api($server);
            $stream = $api->find($sid);
            $status = match ($action) {
                'start' => $api->start($stream->id),
                'stop' => $api->stop($stream->id),
                'restart' => $api->restart($stream->id),
            };
        } catch (TonveilException $e) {
            return $this->redirect($this->path($server), $this->message($server, $e), 'error');
        }
        $this->app->adminLog->add(\sprintf('radio.stream.%s', $action), $stream->name);
        // A restart applies new ports.
        if ($action !== 'stop' && $this->stations->ofStream($server->id, $stream->id) !== null) {
            try {
                $this->follow($server, $api->find($stream->id));
            } catch (TonveilException) {
                // The regular check catches up.
            }
        }

        return $status->lastError !== ''
            ? $this->redirect($this->path($server, $stream->id), $status->lastError, 'error')
            : $this->redirect($this->path($server, $stream->id), t(\sprintf('radio.stream.done.%s', $action)));
    }

    /** Brings the station of the stream in line, if there is one. */
    private function follow(Server $server, Stream $stream): void
    {
        $station = $this->stations->ofStream($server->id, $stream->id);
        if ($station !== null) {
            $this->sync->apply($station, $server, $stream);
        }
    }

    /** The server, or the way to its page while it cannot be asked. */
    private function server(int $id): Server|Response
    {
        $server = $this->found($this->servers->find($id));

        return $server->mayBeAsked(time()) && ServerCheck::supports($server->version)
            ? $server
            : $this->redirect(\sprintf('%s/%d', self::SERVERS, $server->id), t('radio.stream.unusable'), 'error');
    }

    private function api(Server $server): StreamsApi
    {
        return new StreamsApi($this->clients->for($server));
    }

    private function canCreate(Server $server): bool
    {
        // A key for chosen streams cannot create any.
        return $server->has('streams:write') && $server->allStreams;
    }

    private function need(bool $allowed): void
    {
        if (!$allowed) {
            throw new HttpException(403);
        }
    }

    private function message(Server $server, TonveilException $e): string
    {
        if ($e->unknown) {
            return t('radio.stream.outcome_unknown');
        }
        if ($e->error === TonveilError::Unauthorized) {
            // No further attempts: Tonveil blocks an address after failed logins.
            $this->servers->record($server, ['error' => $e->error->value, 'failures' => $server->failures + 1]);
        }
        if ($e->error === TonveilError::Refused && in_array($e->apiCode, self::CODES, true)) {
            return t(\sprintf('radio.stream.error.%s', $e->apiCode), ['port' => (string)($e->details['port'] ?? '')]);
        }

        return t(\sprintf('radio.server.hint.%s', $e->error->value), ['version' => ServerCheck::MINIMUM_VERSION]);
    }

    /**
     * The form again, with the error at its field if Tonveil names one.
     *
     * @param array<string, mixed> $sent
     */
    private function refused(Server $server, ?Stream $stream, Form $form, array $sent, TonveilException $e): Response
    {
        if ($e->unknown) {
            return $this->redirect($this->path($server), $this->message($server, $e), 'error');
        }
        $field = $e->details['field'] ?? null;
        if ($e->apiCode === 'port_in_use') {
            $field = array_find(['listener_port', 'dj_port'], static fn(string $port): bool => ($sent[$port] ?? null) === ($e->details['port'] ?? false));
        }
        $message = $this->message($server, $e);
        $at = is_string($field) && isset($form->fields[$field]);
        if ($at) {
            $form->error($field, $message);
        }

        return $this->page($server, $stream, $form, status: 422, problem: $at ? null : $message);
    }

    /**
     * The values of the form, numbers which were left empty stay null.
     *
     * @return array<string, mixed>
     */
    private function entered(Form $form): array
    {
        return array_map(
            static fn(array $field): mixed => $field['type'] === 'int' ? $form->number($field['name']) : $field['value'],
            $form->fields,
        );
    }

    private function form(?Stream $stream): Form
    {
        $values = StreamSettings::values($stream);
        $zones = DateTimeZone::listIdentifiers();
        if (!in_array($values['timezone'], $zones, true)) {
            $zones[] = (string)$values['timezone'];
        }
        $port = ['min' => 1024, 'max' => 65535, 'help' => t($stream === null ? 'radio.stream.port_help' : 'radio.stream.port_change_help')];
        $form = new Form();
        $add = static function (string $name, string $type, array $extra = []) use ($form, $values): void {
            $form->add($name, $type, t(\sprintf('radio.stream.field.%s', $name)), $values[$name], $extra);
        };
        $add('name', 'text', ['required' => true, 'max' => 100]);
        $add('description', 'textarea', ['max' => 1000, 'rows' => 3]);
        $add('timezone', 'select', ['options' => array_combine($zones, $zones), 'help' => t('radio.stream.timezone_help')]);
        $add('listener_port', 'int', $port);
        $add('dj_port', 'int', $port);
        $add('autodj_enabled', 'bool');
        $add('default_bitrate', 'select', ['options' => $this->bitrates()]);
        $add('listener_formats', 'checks', ['options' => ['mp3' => 'MP3', 'aac' => 'AAC', 'opus' => 'Opus'], 'required' => true]);
        $add('listener_bitrates', 'checks', ['options' => $this->bitrates(), 'required' => true]);
        $add('opus_titles', 'bool', ['help' => t('radio.stream.opus_titles_help')]);
        $add('crossfade_ms', 'int', ['required' => true, 'min' => 0, 'max' => 10000]);
        $add('grace_seconds', 'int', ['required' => true, 'min' => 0, 'max' => 3600]);
        $add('max_wait_seconds', 'int', ['min' => 1, 'max' => 86400, 'help' => t('radio.stream.max_wait_help')]);
        $add('dj_buffer_ms', 'int', ['required' => true, 'min' => 200, 'max' => 10000]);

        return $form;
    }

    /** @return array<int, string> */
    private function bitrates(): array
    {
        $options = [];
        foreach (StreamSettings::BITRATES as $bitrate) {
            $options[$bitrate] = \sprintf('%d kbit/s', $bitrate);
        }

        return $options;
    }

    private function page(
        Server $server,
        ?Stream $stream,
        Form $form,
        ?StreamStatus $state = null,
        int $status = 200,
        ?string $problem = null,
    ): Response {
        return $this->view('daries.radio-system::admin/stream', [
            'server' => $server,
            'stream' => $stream,
            'form' => $form,
            'state' => $state,
            'problem' => $problem,
            'station' => $stream === null ? null : $this->stations->ofStream($server->id, $stream->id),
            'mayAdopt' => $this->app->user->can(Station::MANAGE),
        ], $status);
    }

    private function path(Server $server, string $stream = ''): string
    {
        $path = \sprintf('%s/%d/streams', self::SERVERS, $server->id);

        return $stream === '' ? $path : \sprintf('%s/%s', $path, $stream);
    }
}
