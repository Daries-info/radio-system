<?php

/**
 * HTTPS requests to Tonveil.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use Closure;
use CurlHandle;
use Daries\Radio\Source\StatusHttp;

/**
 * Checks the certificate either as browsers do or by the confirmed public key. Redirects and
 * proxies are not used, private addresses are allowed.
 */
final class Transport
{
    private const int CONNECT_SECONDS = 3;
    private const int MAX_BYTES = 1_048_576;

    /** @var Closure(CurlHandle, int, mixed): bool */
    private readonly Closure $setOption;

    /**
     * @param string|null $caFile own certificate authorities, for tests
     * @param (Closure(CurlHandle, int, mixed): bool)|null $setOption replaces curl_setopt(), for tests
     */
    public function __construct(private readonly ?string $caFile = null, private readonly int $seconds = 5, ?Closure $setOption = null)
    {
        // Not curl_setopt(...): it cannot be referenced without the extension.
        $this->setOption = $setOption ?? static fn(CurlHandle $handle, int $option, mixed $value): bool => curl_setopt($handle, $option, $value);
    }

    public static function available(): bool
    {
        return StatusHttp::available() && defined('CURLOPT_PINNEDPUBLICKEY') && defined('CURLOPT_PREREQFUNCTION');
    }

    /**
     * @param string|null $pin of the confirmed certificate, null if it has to be publicly trusted
     *
     * @throws TonveilException
     */
    public function get(ServerAddress $address, string $path, ?string $pin = null, #[\SensitiveParameter] ?string $key = null): Answer
    {
        return $this->request($address->url($path), $pin, $key, verify: $pin === null);
    }

    /**
     * Asks without any check of the certificate and without a key, to show it for confirmation.
     *
     * @throws TonveilException
     */
    public function unverified(ServerAddress $address, string $path): Answer
    {
        return $this->request($address->url($path), null, null, verify: false);
    }

    private function request(string $url, ?string $pin, #[\SensitiveParameter] ?string $key, bool $verify): Answer
    {
        if (!self::available()) {
            throw new TonveilException(TonveilError::Unsupported);
        }
        $handle = curl_init();
        $body = '';
        $retryAfter = null;
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SECONDS,
            CURLOPT_TIMEOUT => $this->seconds,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_CERTINFO => true,
            CURLOPT_USERAGENT => 'RadioSystem',
            CURLOPT_PREREQFUNCTION => static fn(CurlHandle $handle, string $ip): int => StatusHttp::isLinkLocal($ip) ? CURL_PREREQFUNC_ABORT : CURL_PREREQFUNC_OK,
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $line) use (&$retryAfter): int {
                if (preg_match('/^retry-after:\s*(\d{1,9})\s*$/i', $line, $parts) === 1) {
                    $retryAfter = (int)$parts[1];
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $data) use (&$body): int {
                if (strlen($body) + strlen($data) > self::MAX_BYTES) {
                    return 0;
                }
                $body .= $data;

                return strlen($data);
            },
        ];
        if ($verify && $this->caFile !== null) {
            $options[CURLOPT_CAINFO] = $this->caFile;
        }
        if ($pin !== null) {
            $options[CURLOPT_PINNEDPUBLICKEY] = $pin;
        }
        foreach ($options as $option => $value) {
            $this->set($handle, $option, $value);
        }
        // The key is only added once every check of the certificate is in place.
        if ($key !== null) {
            $this->set($handle, CURLOPT_HTTPHEADER, [\sprintf('Authorization: Bearer %s', $key)]);
        }

        if (curl_exec($handle) === false) {
            throw new TonveilException(match (curl_errno($handle)) {
                CURLE_SSL_PINNEDPUBKEYNOTMATCH, CURLE_SSL_CACERT => TonveilError::Certificate,
                CURLE_WRITE_ERROR => TonveilError::Answer,
                default => TonveilError::Unreachable,
            });
        }
        $chain = curl_getinfo($handle, CURLINFO_CERTINFO);

        return new Answer(
            curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            $body,
            $retryAfter,
            (string)($chain[0]['Cert'] ?? ''),
        );
    }

    /** curl_setopt_array() stops at the first refused option, a missed pin would go unnoticed. */
    private function set(CurlHandle $handle, int $option, mixed $value): void
    {
        if (!($this->setOption)($handle, $option, $value)) {
            throw new TonveilException(TonveilError::Unsupported);
        }
    }
}
