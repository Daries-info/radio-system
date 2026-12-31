<?php

/**
 * Checks host names.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio;

final class HostName
{
    /** A host name or an IPv4 address. */
    public static function isValid(string $host): bool
    {
        $labels = explode('.', $host);
        // A host which ends in a number is read as an IPv4 address by browsers and players.
        if (preg_match('/^(?:\d+|0x[0-9a-f]*)\z/i', $labels[array_key_last($labels)]) === 1) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        }

        return strlen($host) <= 253
            && array_all($labels, static fn(string $label): bool => preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/i', $label) === 1);
    }
}
