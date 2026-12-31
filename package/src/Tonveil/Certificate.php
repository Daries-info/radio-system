<?php

/**
 * A certificate of a Tonveil server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Certificate
{
    private function __construct(
        public string $pem,
        /** SHA-256 as Tonveil writes it to its log. */
        public string $fingerprint,
        /** Hash of the public key as curl expects it. */
        public string $pin,
        public string $subject,
        public int $validFrom,
        public int $validTo,
    ) {}

    /** Null if it cannot be read. */
    public static function fromPem(string $pem): ?self
    {
        $certificate = $pem === '' ? false : @openssl_x509_read($pem);
        if ($certificate === false) {
            return null;
        }
        $data = openssl_x509_parse($certificate);
        $key = openssl_pkey_get_public($certificate);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        $der = base64_decode((string)preg_replace('~-----[^-]+-----|\s~', '', (string)($details['key'] ?? '')), true);
        $fingerprint = openssl_x509_fingerprint($certificate, 'sha256');
        if ($data === false || $der === false || $der === '' || $fingerprint === false || !openssl_x509_export($certificate, $clean)) {
            return null;
        }
        $subject = $data['subject']['CN'] ?? '';

        return new self(
            $clean,
            $fingerprint,
            \sprintf('sha256//%s', base64_encode(hash('sha256', $der, true))),
            is_array($subject) ? implode(', ', $subject) : (string)$subject,
            (int)($data['validFrom_time_t'] ?? 0),
            (int)($data['validTo_time_t'] ?? 0),
        );
    }

    public function expired(int $now): bool
    {
        return $this->validTo < $now;
    }
}
