<?php

/**
 * Raw answer of a Tonveil server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class Answer
{
    public function __construct(
        public int $status,
        public string $body,
        public ?int $retryAfter = null,
        /** Certificate of the server in PEM form, empty if curl does not tell it. */
        public string $certificate = '',
    ) {}
}
