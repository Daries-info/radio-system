<?php

/**
 * Looks at the certificate of a server without sending a key.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class CertificateProbe
{
    public function __construct(private Transport $transport) {}

    /** @throws TonveilException */
    public function probe(ServerAddress $address): Probe
    {
        try {
            return $this->result($this->transport->get($address, '/health'), true);
        } catch (TonveilException $e) {
            if ($e->error !== TonveilError::Certificate) {
                throw $e;
            }
        }

        return $this->result($this->transport->unverified($address, '/health'), false);
    }

    private function result(Answer $answer, bool $public): Probe
    {
        return new Probe(Certificate::fromPem($answer->certificate) ?? throw new TonveilException(TonveilError::Unsupported), $public);
    }
}
