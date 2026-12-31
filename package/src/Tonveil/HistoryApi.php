<?php

/**
 * What was on air on a stream.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use DateTimeImmutable;

final readonly class HistoryApi
{
    /** Jingles and ads, which the website does not show. */
    public const array NOT_PUBLIC = ['jingle', 'ad'];

    public function __construct(private Client $client) {}

    /**
     * Entries with from <= start < to, the newest first.
     *
     * @param list<string> $exclude media types to leave out
     * @return list<HistoryEntry>
     *
     * @throws TonveilException
     */
    public function entries(
        string $stream,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        int $limit = 500,
        array $exclude = [],
    ): array {
        if (!Stream::isId($stream)) {
            throw new TonveilException(TonveilError::Refused, 'not_found');
        }
        $query = array_filter([
            'from' => $from?->format('Y-m-d\TH:i:s.uP'),
            'to' => $to?->format('Y-m-d\TH:i:s.uP'),
            'limit' => $limit,
            'exclude_media_type' => implode(',', $exclude),
        ], static fn(mixed $value): bool => $value !== null && $value !== '');
        $items = $this->client->get(\sprintf('/streams/%s/history?%s', $stream, http_build_query($query)))['items'] ?? null;
        if (!is_array($items)) {
            throw new TonveilException(TonveilError::Answer);
        }

        return array_values(array_map(
            static fn(mixed $item): HistoryEntry => HistoryEntry::fromAnswer(is_array($item) ? $item : []),
            $items,
        ));
    }
}
