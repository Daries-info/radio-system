<?php

/**
 * Takes the files of the browser part by part.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Closure;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\Server;

final readonly class UploadIntake
{
    /** Free space which stays on the disk. */
    private const int RESERVE = 209_715_200;

    /** @var Closure(): int */
    private Closure $clock;

    /** @param (Closure(): int)|null $clock */
    public function __construct(private Uploads $uploads, private UploadStore $store, ?Closure $clock = null)
    {
        $this->clock = $clock ?? time(...);
    }

    /**
     * Starts an upload, or goes on with one of the same file.
     *
     * @param string $media title whose file is replaced, empty for a new one
     * @param int $limit largest file in bytes
     * @return Upload|string the upload, or why there is none as a translation key
     */
    public function start(Server $server, int $user, string $name, int $size, string $type, string $media, int $limit): Upload|string
    {
        $name = UploadLimits::fileName($name);
        $error = match (true) {
            !UploadLimits::accepts($name) => 'format',
            !in_array($type, Media::TYPES, true) => 'type',
            $size < 1 => 'empty',
            $size > $limit => 'too_large',
            default => null,
        };
        if ($error !== null) {
            return \sprintf('radio.upload.error.%s', $error);
        }
        $known = $this->uploads->resumable($server->id, $user, $name, $size, $type, $media);
        if ($known !== null) {
            return $known;
        }
        $free = $this->store->free();
        if ($free !== null && $free - $this->announced() - self::RESERVE < $size) {
            return 'radio.upload.error.space';
        }

        return $this->uploads->add($server->id, $user, $name, $size, $type, $media, ($this->clock)());
    }

    /**
     * Appends a part and returns where the next one starts.
     *
     * @phpstan-impure
     */
    public function append(Upload $upload, int $offset, string $part): int
    {
        if ($upload->state !== UploadState::Receiving) {
            return $upload->size;
        }
        $position = $this->store->append($upload->token, $offset, $part, $upload->size);
        $this->uploads->update($upload->id, [], ($this->clock)());

        return $position;
    }

    /** Queues a complete file. True only the one time it does so. */
    public function finish(Upload $upload): bool
    {
        return $this->store->size($upload->token) === $upload->size
            && $this->uploads->move($upload->id, UploadState::Receiving, UploadState::Queued, ($this->clock)());
    }

    /** Tries a failed upload again, if its file is still there. */
    public function retry(Upload $upload): bool
    {
        return $this->store->size($upload->token) === $upload->size
            && $this->uploads->move($upload->id, UploadState::Failed, UploadState::Queued, ($this->clock)(), ['attempts' => 0, 'run_at' => 0, 'error' => '']);
    }

    /** Removes an upload and its file. Not while it is being sent. */
    public function discard(Upload $upload): bool
    {
        if (!$this->uploads->delete($upload->id)) {
            return false;
        }
        $this->store->delete($upload->token);

        return true;
    }

    /** Bytes which started uploads still have to bring. */
    private function announced(): int
    {
        return array_sum(array_map(
            fn(Upload $upload): int => max(0, $upload->size - $this->store->size($upload->token)),
            $this->uploads->receiving(),
        ));
    }
}
