<?php

/**
 * Starts tests/ts/fake-tonveil.ts with certificates made for the test.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\ServerAddress;
use RuntimeException;

final class FakeTonveil
{
    public readonly ServerAddress $address;

    private readonly string $log;
    private readonly string $state;

    /** @var resource */
    private $process;

    /** @var array<int, resource> */
    private array $pipes = [];

    public function __construct(public readonly TestCertificate $certificate, string $health = 'ok')
    {
        $this->log = \sprintf('%s/requests-%s.log', $certificate->folder, bin2hex(random_bytes(4)));
        $this->state = \sprintf('%s.state', $this->log);
        $process = proc_open(
            ['node', \sprintf('%s/ts/fake-tonveil.ts', dirname(__DIR__)), $certificate->certificateFile, $certificate->keyFile, $this->log, $health, $this->state],
            [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $this->pipes,
        );
        if ($process === false) {
            throw new RuntimeException('Node cannot be started.');
        }
        $this->process = $process;
        $port = (int)fgets($this->pipes[1]);
        if ($port === 0) {
            throw new RuntimeException('The fake Tonveil did not start.');
        }
        $this->address = new ServerAddress('127.0.0.1', $port);
    }

    /**
     * Streams, status and history which the server tells, by stream id.
     *
     * @param array<string, mixed> $state
     */
    public function set(array $state): void
    {
        file_put_contents($this->state, json_encode($state, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    public function state(): array
    {
        /** @var array<string, mixed> */
        return is_file($this->state) ? json_decode((string)file_get_contents($this->state), true) : [];
    }

    /** @return list<array{path: string, method: string, body: array<string, mixed>, authorization: bool}> */
    public function requests(): array
    {
        $lines = is_file($this->log) ? (array)file($this->log, FILE_IGNORE_NEW_LINES) : [];

        /** @var list<array{path: string, method: string, body: array<string, mixed>, authorization: bool}> */
        return array_map(static fn($line): mixed => json_decode((string)$line, true), $lines);
    }

    public function keySent(): bool
    {
        return array_any($this->requests(), static fn(array $request): bool => $request['authorization']);
    }

    public function stop(): void
    {
        fclose($this->pipes[1]);
        proc_terminate($this->process);
        proc_close($this->process);
    }
}
