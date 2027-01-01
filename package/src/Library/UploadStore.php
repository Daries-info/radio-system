<?php

/**
 * The files of the uploads in the storage folder of Forenkern.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use RuntimeException;
use Throwable;

final readonly class UploadStore
{
    public function __construct(public string $folder) {}

    public static function of(string $root): self
    {
        return new self(\sprintf('%s/storage/radio-system/uploads', $root));
    }

    /** Only tokens name files, never what a browser sends. */
    public function path(string $token): string
    {
        return preg_match('/^[a-f0-9]{32}\z/', $token) === 1
            ? \sprintf('%s/%s', $this->folder, $token)
            : throw new RuntimeException('Not a token.');
    }

    public function size(string $token): int
    {
        $path = $this->path($token);
        clearstatcache(true, $path);

        return is_file($path) ? (int)filesize($path) : 0;
    }

    /**
     * Appends a part, if it starts where the file ends and does not grow it over the limit.
     *
     * @param string $part path of the received part
     * @return int size of the file afterwards
     */
    public function append(string $token, int $offset, string $part, int $limit): int
    {
        $path = $this->path($token);
        $this->createFolder();
        $handle = fopen($path, 'c+b') ?: throw new RuntimeException('The file cannot be written.');
        try {
            flock($handle, LOCK_EX);
            $size = max(0, (int)(fstat($handle)['size'] ?? 0));
            $length = (int)filesize($part);
            if ($offset !== $size || $size + $length > $limit) {
                return $size;
            }
            fseek($handle, $size);
            $source = fopen($part, 'rb') ?: throw new RuntimeException('The part cannot be read.');
            try {
                if (stream_copy_to_stream($source, $handle) !== $length || !fflush($handle)) {
                    throw new RuntimeException('The part cannot be stored.');
                }
            } catch (Throwable $e) {
                // A full disk must not leave half a part behind.
                ftruncate($handle, $size);
                throw $e;
            } finally {
                fclose($source);
            }

            return $size + $length;
        } finally {
            fclose($handle);
            clearstatcache(true, $path);
        }
    }

    public function delete(string $token): void
    {
        $path = $this->path($token);
        clearstatcache(true, $path);
        if (is_file($path)) {
            unlink($path);
        }
    }

    /** @return array<string, int> token and time of the last change of every file */
    public function files(): array
    {
        $files = [];
        foreach (glob(\sprintf('%s/*', $this->folder)) ?: [] as $path) {
            if (preg_match('/^[a-f0-9]{32}\z/', basename($path)) === 1) {
                $files[basename($path)] = (int)filemtime($path);
            }
        }

        return $files;
    }

    /** Free bytes, null if the server does not tell. */
    public function free(): ?int
    {
        try {
            $this->createFolder();
            $free = disk_free_space($this->folder);
        } catch (Throwable) {
            return null;
        }

        return $free === false ? null : (int)$free;
    }

    private function createFolder(): void
    {
        if (!is_dir($this->folder) && !mkdir($this->folder, 0775, true) && !is_dir($this->folder)) {
            throw new RuntimeException('The folder for uploads cannot be created.');
        }
    }
}
