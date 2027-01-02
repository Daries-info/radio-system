<?php

/**
 * A Tonveil server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Server
{
    /** Right to manage the servers. */
    public const string MANAGE = 'daries.radio-system.server';

    /**
     * @param list<string> $permissions
     * @param list<string> $streamIds
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $host,
        public int $port,
        public string $publicHost,
        /** Encrypted. */
        public string $apiKey,
        public Trust $trust,
        public string $certificate,
        public string $pendingCertificate,
        public string $version,
        public string $role,
        public array $permissions,
        public bool $allStreams,
        public array $streamIds,
        public bool $envKey,
        public int $checkedAt,
        public int $nextCheckAt,
        public int $okAt,
        public int $failures,
        public ?TonveilError $error,
        public string $revision,
        public int $updatedAt,
        /** Whether listeners get the streams over HTTPS. */
        public bool $streamHttps = true,
        /** No requests for titles before then, after the server could not be reached. */
        public int $retryAt = 0,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $list = static fn(mixed $text): array => array_values(array_filter(explode(',', (string)$text), static fn(string $item): bool => $item !== ''));

        return new self(
            (int)($row['id'] ?? 0),
            (string)($row['name'] ?? ''),
            (string)($row['host'] ?? ''),
            (int)($row['port'] ?? 0),
            (string)($row['public_host'] ?? ''),
            (string)($row['api_key'] ?? ''),
            Trust::tryFrom((string)($row['trust'] ?? '')) ?? Trust::None,
            (string)($row['certificate'] ?? ''),
            (string)($row['pending_certificate'] ?? ''),
            (string)($row['version'] ?? ''),
            (string)($row['role'] ?? ''),
            $list($row['permissions'] ?? ''),
            (bool)($row['all_streams'] ?? false),
            $list($row['stream_ids'] ?? ''),
            (bool)($row['env_key'] ?? false),
            (int)($row['checked_at'] ?? 0),
            (int)($row['next_check_at'] ?? 0),
            (int)($row['ok_at'] ?? 0),
            (int)($row['failures'] ?? 0),
            TonveilError::tryFrom((string)($row['error'] ?? '')),
            (string)($row['revision'] ?? ''),
            (int)($row['updated_at'] ?? 0),
            (bool)($row['stream_https'] ?? true),
            (int)($row['retry_at'] ?? 0),
        );
    }

    public function address(): ServerAddress
    {
        return new ServerAddress($this->host, $this->port);
    }

    /** The name under which listeners reach the server. */
    public function streamHost(): string
    {
        return $this->publicHost === '' ? $this->host : $this->publicHost;
    }

    /** connected, unknown, unconfirmed or the value of a TonveilError */
    public function state(): string
    {
        return match (true) {
            $this->pendingCertificate !== '' => $this->trust === Trust::None ? 'unconfirmed' : TonveilError::Certificate->value,
            $this->error !== null => $this->error->value,
            $this->okAt === 0 => 'unknown',
            default => 'connected',
        };
    }

    /** Whether it can be managed now. */
    public function usable(): bool
    {
        return $this->state() === 'connected';
    }

    /**
     * Whether a request with the key can be sent now. Also after a short outage: the stored
     * state is only checked every few minutes. Never after a refused key, or without a
     * confirmed certificate.
     */
    public function mayBeAsked(int $now): bool
    {
        if ($this->trust === Trust::None || $this->pendingCertificate !== '') {
            return false;
        }

        return match ($this->error) {
            null, TonveilError::Unreachable, TonveilError::Unavailable, TonveilError::Answer,
            TonveilError::Refused, TonveilError::Forbidden => true,
            TonveilError::RateLimited => $this->nextCheckAt <= $now,
            default => false,
        };
    }

    public function has(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /** Whether the key may manage DJ accounts. Tonveil refuses it to keys restricted to streams. */
    public function managesDjs(): bool
    {
        return $this->allStreams && $this->has('djs:read') && $this->has('djs:write');
    }

    public function readsMedia(): bool
    {
        return $this->has('media:read');
    }

    /** Whether the key may change titles. Tonveil refuses it to keys restricted to streams. */
    public function managesMedia(): bool
    {
        return $this->allStreams && $this->readsMedia() && $this->has('media:write');
    }

    public function readsPlaylists(): bool
    {
        return $this->has('playlists:read');
    }

    /**
     * Whether the key may change a playlist of the stream, null for one of all streams.
     */
    public function writesPlaylist(?string $streamId): bool
    {
        return $this->has('playlists:write') && ($this->allStreams || $streamId !== null && in_array($streamId, $this->streamIds, true));
    }

    /** Whether the key may create playlists, a restricted one only for its streams. */
    public function createsPlaylists(): bool
    {
        return $this->has('playlists:write') && ($this->allStreams || $this->streamIds !== []);
    }

    /** Whether someone has to look at it. A short outage is no reason yet. */
    public function needsAttention(): bool
    {
        return match ($this->state()) {
            'connected', 'unknown' => false,
            TonveilError::Unreachable->value, TonveilError::Unavailable->value, TonveilError::RateLimited->value => $this->failures >= 2,
            default => true,
        };
    }
}
