<?php

/**
 * Health and identity.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class SystemApi
{
    public function __construct(private Client $client) {}

    /**
     * Needs no key, so the certificate is checked before the key is ever sent.
     *
     * @throws TonveilException
     */
    public function health(): void
    {
        if (($this->client->get('/health', authenticate: false)['status'] ?? null) !== 'ok') {
            throw new TonveilException(TonveilError::Answer);
        }
    }

    /** @throws TonveilException */
    public function me(): Identity
    {
        return Identity::fromAnswer($this->client->get('/me'));
    }
}
