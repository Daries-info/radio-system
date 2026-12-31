<?php

/**
 * A station.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Station;

use Daries\Radio\Source\SourceType;
use Forenkern\Page\Pages;
use Forenkern\User\Audience;
use Forenkern\User\User;

final readonly class Station
{
    /** Right to see stations. */
    public const string VIEW = 'daries.radio-system.view';

    /** Right to manage stations. */
    public const string MANAGE = 'daries.radio-system.stations';

    public const string DEFAULT_COLOR = '#2f7fd8';

    public function __construct(
        public int $id,
        public string $title,
        public string $description,
        public string $color,
        public SourceType $source,
        public string $urlNormal,
        public string $urlLow,
        public string $urlHigh,
        public string $audience,
        public bool $active,
        public int $sort,
        public int $createdAt,
        public int $updatedAt,
        public string $statusUrl = '',
        public string $statusStreams = '',
        public bool $showListeners = false,
        public bool $showHistory = true,
        public int $historyDays = 1,
        /** Server and stream of a Tonveil station. */
        public ?int $serverId = null,
        public ?string $streamId = null,
        public string $streamName = '',
        /** Port for DJs, 0 while unknown. */
        public int $djPort = 0,
    ) {}

    /**
     * Never throws. The addresses stay as stored, so that they can be corrected.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $color = (string)($row['color'] ?? '');

        return new self(
            (int)($row['id'] ?? 0),
            (string)($row['title'] ?? ''),
            (string)($row['description'] ?? ''),
            preg_match('/^#[0-9a-f]{6}\z/i', $color) === 1 ? $color : self::DEFAULT_COLOR,
            SourceType::tryFrom((string)($row['source'] ?? '')) ?? SourceType::Url,
            (string)($row['url_normal'] ?? ''),
            (string)($row['url_low'] ?? ''),
            (string)($row['url_high'] ?? ''),
            (string)($row['audience'] ?? ''),
            (bool)($row['active'] ?? false),
            (int)($row['sort'] ?? 0),
            (int)($row['created_at'] ?? 0),
            (int)($row['updated_at'] ?? 0),
            (string)($row['status_url'] ?? ''),
            (string)($row['status_streams'] ?? ''),
            (bool)($row['show_listeners'] ?? false),
            (bool)($row['show_history'] ?? true),
            max(1, (int)($row['history_days'] ?? 1)),
            isset($row['server_id']) ? (int)$row['server_id'] : null,
            isset($row['stream_id']) ? (string)$row['stream_id'] : null,
            (string)($row['stream_name'] ?? ''),
            (int)($row['dj_port'] ?? 0),
        );
    }

    /** Whether the played titles are shown. Only a server which tells them leaves any. */
    public function hasHistory(): bool
    {
        return $this->showHistory && $this->source->hasStatus();
    }

    /** Empty if the name has no letters or digits which fit into an address. */
    public function slug(): string
    {
        return Pages::slug($this->title);
    }

    public function path(): string
    {
        $slug = $this->slug();

        return $slug === '' ? \sprintf('radio/station/%d', $this->id) : \sprintf('radio/station/%d-%s', $this->id, $slug);
    }

    public function historyPath(): string
    {
        return \sprintf('radio/station/%d/history', $this->id);
    }

    /** The one place which decides who may see a station. */
    public function visibleTo(User $user): bool
    {
        return $this->admits($user, $user->can(self::VIEW));
    }

    /** The rule behind visibleTo(), with the right already looked up. */
    public function admits(User $user, bool $mayView): bool
    {
        return $mayView && $this->active && Audience::matches($this->audience, $user);
    }

    /** Whether a guest could get access by logging in. */
    public function openToMembers(): bool
    {
        return $this->active && $this->audience !== 'guests';
    }

    /**
     * Usable addresses by quality, the normal one first.
     *
     * @return array<string, string>
     */
    public function addresses(): array
    {
        $stored = [
            Quality::Normal->value => $this->urlNormal,
            Quality::Low->value => $this->urlLow,
            Quality::High->value => $this->urlHigh,
        ];

        return array_filter($stored, static fn(string $address): bool => StreamAddress::error($address) === null);
    }

    /**
     * Addresses a browser can play. An HTTPS page refuses audio over HTTP.
     *
     * @return array<string, string>
     */
    public function playable(bool $secure): array
    {
        $addresses = $this->addresses();

        return $secure ? array_filter($addresses, static fn(string $address): bool => stripos($address, 'https://') === 0) : $addresses;
    }

    /** Address in the wanted quality, else the normal one. Null if neither can be used. */
    public function address(Quality $quality): ?string
    {
        $addresses = $this->addresses();

        return $addresses[$quality->value] ?? $addresses[Quality::Normal->value] ?? null;
    }
}
