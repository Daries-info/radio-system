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

    /**
     * @param bool $authenticate false for the few operations which need no key
     * @return array<mixed>
     *
     * @throws TonveilException
     */
    public function get(string $path, bool $authenticate = true): array
    {
        $answer = $this->transport->get($this->address, $path, $this->pin, $authenticate ? $this->key : null);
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
