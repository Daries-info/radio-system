<?php

/**
 * HTTP client for status pages.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

use CurlHandle;

/**
 * Asks all servers at once, with short time limits: the client of Forenkern waits up to a
 * minute and follows redirects. Private addresses are allowed, the radio server often
 * runs on the same machine.
 */
final class StatusHttp implements StatusFetcher
{
    private const int CONNECT_SECONDS = 2;
    private const int SECONDS = 3;
    private const int MAX_BYTES = 524_288;

    /** The extension curl with libcurl 7.85 or newer. */
    public static function available(): bool
    {
        return function_exists('curl_multi_init') && defined('CURLOPT_PROTOCOLS_STR');
    }

    public function fetch(array $addresses): array
    {
        $multi = curl_multi_init();
        $handles = [];
        $bodies = [];
        foreach ($addresses as $number => $address) {
            $bodies[$number] = '';
            $handles[$number] = $this->handle($address, $bodies[$number]);
            curl_multi_add_handle($multi, $handles[$number]);
        }

        $deadline = hrtime(true) + (self::SECONDS + 1) * 1_000_000_000;
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 0.1);
            }
        } while ($running > 0 && $status === CURLM_OK && hrtime(true) < $deadline);

        $complete = [];
        while (($message = curl_multi_info_read($multi)) !== false) {
            if ($message['result'] === CURLE_OK) {
                $complete[spl_object_id($message['handle'])] = true;
            }
        }

        $answers = [];
        foreach ($addresses as $number => $address) {
            $handle = $handles[$number];
            $ok = isset($complete[spl_object_id($handle)]) && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200;
            $answers[$address] = $ok ? $bodies[$number] : null;
            curl_multi_remove_handle($multi, $handle);
        }

        return $answers;
    }

    /** Link-local addresses belong to services of the host, for example of cloud providers. */
    public static function isLinkLocal(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return true;
        }
        // An IPv4 address written as IPv6.
        if (str_starts_with($packed, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) {
            $packed = substr($packed, 12);
        }

        return strlen($packed) === 4
            ? str_starts_with($packed, "\xa9\xfe")
            : $packed[0] === "\xfe" && (ord($packed[1]) & 0xc0) === 0x80;
    }

    private function handle(string $address, string &$body): CurlHandle
    {
        $handle = curl_init($address);
        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SECONDS,
            CURLOPT_TIMEOUT => self::SECONDS,
            // Shoutcast 1 shows its status page to browsers only and answers like a stream.
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; RadioSystem)',
            CURLOPT_HTTP200ALIASES => ['ICY 200 OK'],
            // Checked after the name is resolved, so a name which points there is refused too.
            CURLOPT_PREREQFUNCTION => static fn(CurlHandle $handle, string $ip): int => self::isLinkLocal($ip) ? CURL_PREREQFUNC_ABORT : CURL_PREREQFUNC_OK,
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $data) use (&$body): int {
                if (strlen($body) + strlen($data) > self::MAX_BYTES) {
                    return 0;
                }
                $body .= $data;

                return strlen($data);
            },
        ]);

        return $handle;
    }
}
