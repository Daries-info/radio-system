<?php

/**
 * Removes abandoned and old uploads with their files.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

final readonly class UploadCleanup
{
    private const int ABANDONED = 86_400;
    private const int KEPT = 7 * 86_400;

    public function __construct(private Uploads $uploads, private UploadStore $store) {}

    public function run(int $now): void
    {
        foreach ($this->uploads->stale($now - self::ABANDONED, $now - self::KEPT) as $upload) {
            if ($this->uploads->delete($upload->id)) {
                $this->store->delete($upload->token);
            }
        }
        // Files without a row, for example after a server was deleted.
        foreach ($this->store->files() as $token => $changed) {
            if ($changed < $now - 3600 && $this->uploads->ofToken($token) === null) {
                $this->store->delete($token);
            }
        }
    }
}
