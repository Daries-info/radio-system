<?php

/**
 * The rotation plans of a server. Changes need a key which is not restricted to streams.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class RotationApi
{
    public function __construct(private Client $client) {}

    /** @throws TonveilException */
    public function of(string $media): Rotation
    {
        return Rotation::fromAnswer($this->client->get($this->path($media)));
    }

    /**
     * Replaces the plan from the start day on, earlier days stay.
     *
     * @param string $start Y-m-d
     * @param list<RotationSegment> $segments
     *
     * @throws TonveilException
     */
    public function replace(string $media, string $start, array $segments): Rotation
    {
        return Rotation::fromAnswer($this->client->put($this->path($media), ['start_date' => $start, 'segments' => $segments]));
    }

    /**
     * As replace() for many titles, all or nothing.
     *
     * @param list<string> $media
     * @param string $start Y-m-d
     * @param list<RotationSegment> $segments
     *
     * @throws TonveilException
     */
    public function replaceMany(array $media, string $start, array $segments): void
    {
        $this->client->post('/media/rotation', ['media_ids' => $media, 'start_date' => $start, 'segments' => $segments]);
    }

    /** @throws TonveilException */
    private function path(string $media): string
    {
        return Stream::isId($media) ? \sprintf('/media/%s/rotation', $media) : throw new TonveilException(TonveilError::Refused, 'not_found');
    }
}
