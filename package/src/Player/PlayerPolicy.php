<?php

/**
 * Content Security Policy of the player page.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Player;

use Daries\Radio\Station\Station;

/**
 * The page may load and ask its own website only, plus audio from the servers of the stations.
 * The policy of Forenkern allows foreign addresses without a port only.
 */
final class PlayerPolicy
{
    /** @param list<Station> $stations */
    public static function header(array $stations, bool $secure): string
    {
        $sources = [];
        foreach ($stations as $station) {
            foreach ($station->playable($secure) as $address) {
                // The address has passed StreamAddress: scheme, host and port hold nothing which could add a rule.
                if (preg_match('~^https?://[a-z0-9.-]+(?::\d+)?~i', $address, $origin) === 1) {
                    $sources[strtolower($origin[0])] = true;
                }
            }
        }

        return implode('; ', [
            "default-src 'none'",
            "script-src 'self'",
            "style-src 'self'",
            "img-src 'self' data:",
            "font-src 'self'",
            // The title of the station is asked for at the website itself.
            "connect-src 'self'",
            \sprintf('media-src %s', $sources === [] ? "'none'" : implode(' ', array_keys($sources))),
            "base-uri 'none'",
            "form-action 'none'",
            "frame-ancestors 'self'",
        ]);
    }
}
