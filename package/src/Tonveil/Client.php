<?php

/**
 * The API of one Tonveil server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use JsonException;

final class Client
{
    /** Certificate seen with the last answer, empty before. */
    public private(set) string $certificate = '';

    public function __construct(
        private readonly Transport $transport,
        public readonly ServerAddress $address,
        private readonly ?string $pin = null,
        #[\SensitiveParameter]
        private readonly ?string $key = null,
    ) {}

    /** The same client which reads longer answers. */
    public function allowing(int $bytes): self
    {
        return new self($this->transport->allowing($bytes), $this->address, $this->pin, $this->key);
    }

    /**
     * @param bool $authenticate false for the few operations which need no key
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    public function get(string $path, bool $authenticate = true): array
    {
        return $this->read($this->transport->get($this->address, $path, $this->pin, $authenticate ? $this->key : null));
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    public function post(string $path, #[\SensitiveParameter] ?array $body = null): array
    {
        return $this->change('POST', $path, $body);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    public function patch(string $path, #[\SensitiveParameter] array $body): array
    {
        return $this->change('PATCH', $path, $body);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    public function put(string $path, ?array $body = null): array
    {
        return $this->change('PUT', $path, $body);
    }

    /** @throws TonveilException */
    public function delete(string $path): void
    {
        $this->change('DELETE', $path, null);
    }

    /**
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    public function upload(string $method, string $path, FileBody $file): array
    {
        return $this->changed($this->transport->upload($method, $this->address, $path, $this->pin, $this->key, $file));
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    private function change(string $method, string $path, #[\SensitiveParameter] ?array $body): array
    {
        return $this->changed($this->transport->send($method, $this->address, $path, $this->pin, $this->key, $body));
    }

    /**
     * The answer to a change.
     *
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    private function changed(Answer $answer): array
    {
        try {
            return $this->read($answer);
        } catch (TonveilException $e) {
            // Accepted, but the answer cannot be read.
            throw $answer->status >= 200 && $answer->status < 300 ? new TonveilException($e->error, unknown: true) : $e;
        }
    }

    /**
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    private function read(Answer $answer): array
    {
        $this->certificate = $answer->certificate;
        if ($answer->status === 204) {
            return [];
        }
        $data = $this->decode($answer->body);
        if ($answer->status >= 200 && $answer->status < 300) {
            return $data ?? throw new TonveilException(TonveilError::Answer);
        }

        $error = is_array($data['error'] ?? null) ? $data['error'] : [];
        $code = is_string($error['code'] ?? null) ? $error['code'] : '';
        throw new TonveilException(
            match (true) {
                $answer->status === 401 => TonveilError::Unauthorized,
                $answer->status === 403 => TonveilError::Forbidden,
                $answer->status === 429 => TonveilError::RateLimited,
                $answer->status >= 500 => TonveilError::Unavailable,
                $answer->status >= 400 && $code !== '' => TonveilError::Refused,
                default => TonveilError::Answer,
            },
            $code,
            is_array($error['details'] ?? null) ? $error['details'] : [],
            $answer->retryAfter,
        );
    }

    /** @return array<mixed>|null null if the body is no JSON object */
    private function decode(string $body): ?array
    {
        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }
}
