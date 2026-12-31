<?php

/**
 * Host and port of the API of a Tonveil server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use Daries\Radio\HostName;

final readonly class ServerAddress
{
    public const int DEFAULT_PORT = 9443;

    public function __construct(public string $host, public int $port = self::DEFAULT_PORT) {}

    /** Accepts "host", "host:port" and addresses with https:// and /api/v1. Null if unusable. */
    public static function parse(string $text): ?self
    {
        if (preg_match('~^(?:https://)?(?<host>[^/?#:@\s]+)(?::(?<port>\d{1,5}))?(?:/(?:api/v1/?)?)?\z~i', $text, $parts) !== 1) {
            return null;
        }
        $port = ($parts['port'] ?? '') === '' ? self::DEFAULT_PORT : (int)$parts['port'];
        $host = strtolower($parts['host']);

        return HostName::isValid($host) && $port >= 1 && $port <= 65535 ? new self($host, $port) : null;
    }

    public function url(string $path): string
    {
        return \sprintf('https://%s:%d/api/v1%s', $this->host, $this->port, $path);
    }

    public function label(): string
    {
        return \sprintf('%s:%d', $this->host, $this->port);
    }
}
