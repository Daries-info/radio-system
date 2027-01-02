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
use RuntimeException;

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
     * @param int $writeSeconds longer for changes: stopping a stream can take a while
     * @param int $stallSeconds an upload which does not move for this long is given up
     * @param int $answerSeconds wait after a file was sent: Tonveil may analyse it before it answers
     * @param int $maxBytes the longest answer which is read
     */
    public function __construct(
        private readonly ?string $caFile = null,
        private readonly int $seconds = 5,
        ?Closure $setOption = null,
        private readonly int $writeSeconds = 15,
        private readonly int $stallSeconds = 60,
        private readonly int $answerSeconds = 1500,
        private readonly int $maxBytes = self::MAX_BYTES,
    ) {
        // Not curl_setopt(...): it cannot be referenced without the extension.
        $this->setOption = $setOption ?? static fn(CurlHandle $handle, int $option, mixed $value): bool => curl_setopt($handle, $option, $value);
    }

    /** The same transport which reads longer answers. */
    public function allowing(int $bytes): self
    {
        return new self($this->caFile, $this->seconds, $this->setOption, $this->writeSeconds, $this->stallSeconds, $this->answerSeconds, $bytes);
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
     * A request which changes something. The certificate is checked as for get().
     *
     * @param array<string, mixed>|null $body
     *
     * @throws TonveilException
     */
    public function send(
        string $method,
        ServerAddress $address,
        string $path,
        ?string $pin,
        #[\SensitiveParameter] ?string $key,
        #[\SensitiveParameter] ?array $body = null,
    ): Answer {
        return $this->request($address->url($path), $pin, $key, verify: $pin === null, method: $method, body: $body);
    }

    /**
     * A change whose body is a file, sent in pieces. Without a total time limit.
     *
     * @throws TonveilException
     */
    public function upload(
        string $method,
        ServerAddress $address,
        string $path,
        ?string $pin,
        #[\SensitiveParameter] ?string $key,
        FileBody $file,
    ): Answer {
        return $this->request($address->url($path), $pin, $key, verify: $pin === null, method: $method, file: $file);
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

    /** @param array<string, mixed>|null $body */
    private function request(
        string $url,
        ?string $pin,
        #[\SensitiveParameter] ?string $key,
        bool $verify,
        string $method = 'GET',
        #[\SensitiveParameter] ?array $body = null,
        ?FileBody $file = null,
    ): Answer {
        if (!self::available()) {
            throw new TonveilException(TonveilError::Unsupported);
        }
        $handle = curl_init();
        $answer = '';
        $retryAfter = null;
        $max = $this->maxBytes;
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SECONDS,
            CURLOPT_TIMEOUT => $method === 'GET' ? $this->seconds : $this->writeSeconds,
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
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $data) use (&$answer, $max): int {
                if (strlen($answer) + strlen($data) > $max) {
                    return 0;
                }
                $answer .= $data;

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
        $headers = [];
        $stream = null;
        if ($method !== 'GET') {
            $options = [CURLOPT_CUSTOMREQUEST => $method];
            if ($file !== null) {
                $stream = fopen($file->path, 'rb') ?: throw new RuntimeException('The file cannot be read.');
                $options += $this->fileOptions($file, $stream);
                // Tonveil refuses before the file is sent, HTTP/2 would not wait for it.
                $headers[] = 'Content-Type: application/octet-stream';
                $headers[] = 'Expect: 100-continue';
            } elseif ($body === null) {
                $headers[] = 'Content-Length: 0';
            } else {
                $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
                $headers[] = 'Content-Type: application/json';
            }
            foreach ($options as $option => $value) {
                $this->set($handle, $option, $value);
            }
        }
        // The key is only added once every check of the certificate is in place.
        if ($key !== null) {
            $headers[] = \sprintf('Authorization: Bearer %s', $key);
        }
        if ($headers !== []) {
            $this->set($handle, CURLOPT_HTTPHEADER, $headers);
        }

        $done = curl_exec($handle);
        if ($stream !== null) {
            fclose($stream);
        }
        if ($done === false) {
            // A file which was not sent completely cannot be stored.
            $sent = $file === null
                ? curl_getinfo($handle, CURLINFO_REQUEST_SIZE) > 0
                : curl_getinfo($handle, CURLINFO_SIZE_UPLOAD) >= $file->size;
            throw new TonveilException(
                match (curl_errno($handle)) {
                    CURLE_SSL_PINNEDPUBKEYNOTMATCH, CURLE_SSL_CACERT => TonveilError::Certificate,
                    CURLE_WRITE_ERROR => TonveilError::Answer,
                    default => TonveilError::Unreachable,
                },
                unknown: $method !== 'GET' && $sent,
            );
        }
        $chain = curl_getinfo($handle, CURLINFO_CERTINFO);

        return new Answer(
            curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            $answer,
            $retryAfter,
            (string)($chain[0]['Cert'] ?? ''),
        );
    }

    /**
     * @param resource $stream
     * @return array<int, mixed>
     */
    private function fileOptions(FileBody $file, $stream): array
    {
        $sent = 0;
        $moved = $asked = hrtime(true);

        return [
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $stream,
            CURLOPT_INFILESIZE => $file->size,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_EXPECT_100_TIMEOUT_MS => 30_000,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_XFERINFOFUNCTION => function (CurlHandle $handle, int $total, int $received, int $size, int $now) use ($file, &$sent, &$moved, &$asked): int {
                $time = hrtime(true);
                if ($now > $sent) {
                    $sent = $now;
                    $moved = $time;
                }
                if ($time - $moved > ($sent >= $file->size ? $this->answerSeconds : $this->stallSeconds) * 1_000_000_000) {
                    return 1;
                }
                if ($file->alive !== null && $time - $asked >= 5_000_000_000) {
                    $asked = $time;

                    return ($file->alive)() ? 0 : 1;
                }

                return 0;
            },
        ];
    }

    /** curl_setopt_array() stops at the first refused option, a missed pin would go unnoticed. */
    private function set(CurlHandle $handle, int $option, mixed $value): void
    {
        if (!($this->setOption)($handle, $option, $value)) {
            throw new TonveilException(TonveilError::Unsupported);
        }
    }
}
