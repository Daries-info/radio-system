<?php

/**
 * Throwaway certificates for 127.0.0.1, made with the openssl command.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use RuntimeException;

final class TestCertificate
{
    public readonly string $folder;
    public readonly string $certificateFile;
    public readonly string $keyFile;
    public readonly string $pem;

    public function __construct()
    {
        $this->folder = \sprintf('%s/radio-tls-%s', sys_get_temp_dir(), bin2hex(random_bytes(6)));
        mkdir($this->folder, 0700);
        $this->certificateFile = \sprintf('%s/cert.pem', $this->folder);
        $this->keyFile = \sprintf('%s/key.pem', $this->folder);
        $this->openssl([
            'req', '-x509', '-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:prime256v1', '-nodes', '-days', '2',
            '-subj', '/CN=Tonveil (self-signed)', '-addext', 'subjectAltName=IP:127.0.0.1,DNS:localhost',
            '-keyout', $this->keyFile, '-out', $this->certificateFile,
        ]);
        $this->pem = (string)file_get_contents($this->certificateFile);
    }

    public function remove(): void
    {
        array_map(unlink(...), glob(\sprintf('%s/*', $this->folder)) ?: []);
        rmdir($this->folder);
    }

    /** @param list<string> $arguments */
    private function openssl(array $arguments): void
    {
        $process = proc_open(['openssl', ...$arguments], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if ($process === false || proc_close($process) !== 0) {
            throw new RuntimeException('openssl cannot make a certificate.');
        }
    }
}
