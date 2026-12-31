<?php

/**
 * Clients for stored servers, with their key and the confirmed certificate.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use Forenkern\Security\Crypto;

final readonly class Clients
{
    public function __construct(private Crypto $crypto, private Transport $transport) {}

    /** @throws TonveilException if the key or the certificate cannot be used */
    public function for(Server $server): Client
    {
        $key = $this->crypto->decrypt($server->apiKey) ?? throw new TonveilException(TonveilError::Key);
        $pin = match ($server->trust) {
            Trust::Public => null,
            Trust::Pinned => Certificate::fromPem($server->certificate)->pin ?? throw new TonveilException(TonveilError::Certificate),
            // Not confirmed yet: no key is sent.
            Trust::None => throw new TonveilException(TonveilError::Certificate),
        };

        return new Client($this->transport, $server->address(), $pin, $key);
    }
}
