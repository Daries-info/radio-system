<?php

/**
 * A request to Tonveil which failed.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use RuntimeException;

/** Never carries the API key. */
final class TonveilException extends RuntimeException
{
    /** @param array<mixed> $details as Tonveil sends them */
    public function __construct(
        public readonly TonveilError $error,
        public readonly string $apiCode = '',
        public readonly array $details = [],
        public readonly ?int $retryAfter = null,
        /** A change which was sent, but not answered: it may have been carried out. */
        public readonly bool $unknown = false,
    ) {
        parent::__construct($apiCode === '' ? $error->value : \sprintf('%s: %s', $error->value, $apiCode));
    }
}
