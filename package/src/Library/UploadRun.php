<?php

/**
 * Hands the queued files over to Tonveil, one after the other.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Closure;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\FileBody;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;
use Forenkern\Database\Connection;

final readonly class UploadRun
{
    /** Name of the job. */
    public const string JOB = 'daries.radio-system.upload';

    /** Why an upload waits or failed, each with a text. */
    public const array ERRORS = [
        'duplicate', 'unsupported_format', 'too_large', 'busy', 'unclear', 'no_space', 'no_location', 'location_unavailable',
        'conflict', 'not_found', 'file_gone', 'server', 'refused', 'unreachable', 'unavailable', 'rate_limited', 'unauthorized',
        'forbidden', 'certificate', 'key', 'answer', 'unsupported', 'version',
    ];

    /** No new file is started after this many seconds. */
    private const int BUDGET = 45;

    private const int TRIES = 10;

    /** Refusals after which the file is of no use any more. */
    private const array USELESS = ['duplicate', 'unsupported_format', 'too_large', 'not_found'];

    /** @var Closure(): int */
    private Closure $clock;

    private Uploads $uploads;

    private Servers $servers;

    /** @param (Closure(): int)|null $clock */
    public function __construct(private Connection $db, private UploadStore $store, private Clients $clients, ?Closure $clock = null)
    {
        $this->uploads = new Uploads($db);
        $this->servers = new Servers($db);
        $this->clock = $clock ?? time(...);
    }

    public static function of(App $app): self
    {
        return new self($app->db, UploadStore::of($app->root), new Clients($app->crypto, new Transport()));
    }

    /**
     * Whether this process can send: a transfer may take minutes, no visitor may wait for it.
     * Without PHP-FPM only the cron job of the server can.
     */
    public static function possible(): bool
    {
        return PHP_SAPI === 'cli' || function_exists('fastcgi_finish_request');
    }

    /** Whether uploads get handed over on this website. */
    public static function available(string $cron): bool
    {
        return function_exists('fastcgi_finish_request') || $cron === 'server';
    }

    /** @return int|null seconds after which to run again, null if nothing waits */
    public function run(): ?int
    {
        $lock = UploadLock::acquire($this->db, $this->clock);
        if ($lock === null) {
            return 60;
        }
        try {
            $this->uploads->requeueSending(($this->clock)());
            $end = ($this->clock)() + self::BUDGET;
            while (($now = ($this->clock)()) < $end && $lock->renew() && ($upload = $this->uploads->nextDue($now)) !== null) {
                $this->send($upload, $lock);
            }
        } finally {
            $lock->release();
        }

        return $this->uploads->nextRun(($this->clock)());
    }

    private function send(Upload $upload, UploadLock $lock): void
    {
        $server = $this->servers->find($upload->serverId);
        if ($server === null) {
            $this->uploads->delete($upload->id);
            $this->store->delete($upload->token);

            return;
        }
        if ($this->store->size($upload->token) !== $upload->size) {
            $this->failed($upload, 'file_gone');

            return;
        }
        // Runs which died count too: a file which kills each of them is not sent for ever.
        if ($upload->attempts >= self::TRIES) {
            $this->failed($upload, 'unclear', $upload->unclear);

            return;
        }
        $attempts = $upload->attempts + 1;
        $this->uploads->update($upload->id, ['state' => UploadState::Sending->value, 'attempts' => $attempts], ($this->clock)());
        if (LibraryAccess::problem($server) !== null || !$server->managesMedia()) {
            // A key or certificate which was refused must not be tried again by itself.
            in_array($server->state(), ['unreachable', 'unavailable', 'rate_limited'], true)
                ? $this->later($upload, $attempts, 'unreachable', $upload->unclear)
                : $this->failed($upload, 'server', $upload->unclear);

            return;
        }
        $unclear = $upload->unclear;
        try {
            $api = new MediaApi($this->clients->for($server));
            $file = new FileBody($this->store->path($upload->token), $upload->size, $lock->renew(...));
            if ($upload->replaces()) {
                $title = $api->find($upload->mediaId);
                // Every file gets a new name: the earlier attempt went through.
                if ($upload->unclear && $upload->mediaPath !== '' && $title->path !== $upload->mediaPath && $title->size === $upload->size) {
                    $this->done($upload, $title);

                    return;
                }
                $this->uploads->update($upload->id, ['media_path' => $title->path, 'unclear' => 1], ($this->clock)());
                $unclear = true;
                $this->done($upload, $api->replace($upload->mediaId, $file, $upload->name));
            } else {
                $this->uploads->update($upload->id, ['unclear' => 1], ($this->clock)());
                $unclear = true;
                $this->done($upload, $api->upload($file, $upload->name, $upload->type));
            }
        } catch (TonveilException $e) {
            // Only a clear answer to this attempt takes back the mark which was set for it.
            $this->refused($upload, $server, $e, $attempts, $e->unknown || ($unclear && $upload->unclear));
        }
    }

    private function refused(Upload $upload, Server $server, TonveilException $e, int $attempts, bool $unclear): void
    {
        new ServerFailures($this->servers)->note($server, $e, ($this->clock)());
        if ($e->apiCode === 'duplicate') {
            $this->duplicate($upload, $server, $e);

            return;
        }
        $code = in_array($e->apiCode, self::ERRORS, true) ? $e->apiCode : $e->error->value;
        $passing = $e->apiCode !== 'no_space' && ($e->unknown || $e->apiCode === 'busy'
            || in_array($e->error, [TonveilError::Unreachable, TonveilError::Unavailable, TonveilError::RateLimited], true));
        if ($passing) {
            $this->later($upload, $attempts, $e->unknown ? 'unclear' : $code, $unclear);

            return;
        }
        $this->failed($upload, $code, $unclear);
    }

    /** The library has the audio: either from an earlier attempt, or it really is a second file. */
    private function duplicate(Upload $upload, Server $server, TonveilException $e): void
    {
        $id = $e->details['media_id'] ?? null;
        $title = null;
        if (is_string($id)) {
            try {
                $title = new MediaApi($this->clients->for($server))->find($id);
            } catch (TonveilException) {
                // Without it the refusal is told without a link.
            }
        }
        if ($upload->unclear && !$upload->replaces() && $title !== null && $title->size === $upload->size && $title->state !== 'removed') {
            $this->done($upload, $title);

            return;
        }
        $this->failed($upload, 'duplicate', false, $title);
    }

    private function done(Upload $upload, Media $title): void
    {
        $this->uploads->update($upload->id, [
            'state' => UploadState::Done->value, 'error' => '', 'found_id' => $title->id, 'found_removed' => 0, 'unclear' => 0,
        ], ($this->clock)());
        $this->store->delete($upload->token);
    }

    private function later(Upload $upload, int $attempts, string $error, bool $unclear): void
    {
        if ($attempts >= self::TRIES) {
            $this->failed($upload, $error, $unclear);

            return;
        }
        $now = ($this->clock)();
        $this->uploads->update($upload->id, [
            'state' => UploadState::Queued->value, 'error' => $error, 'unclear' => (int)$unclear, 'run_at' => $now + min(60 * $attempts, 900),
        ], $now);
    }

    /** The file stays if somebody can remove the reason and try again. */
    private function failed(Upload $upload, string $error, bool $unclear = false, ?Media $title = null): void
    {
        $this->uploads->update($upload->id, [
            'state' => UploadState::Failed->value, 'error' => $error, 'unclear' => (int)$unclear,
            'found_id' => $title->id ?? '', 'found_removed' => (int)($title?->state === 'removed'),
        ], ($this->clock)());
        if (in_array($error, self::USELESS, true)) {
            $this->store->delete($upload->token);
        }
    }
}
