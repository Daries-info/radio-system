<?php

/**
 * The answer to an action of the crew.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

final readonly class LiveOutcome
{
    /**
     * @param string $message key of the text, empty if done
     * @param string $djName the DJ who was meant, for the log
     */
    public function __construct(public LiveResult $result, public string $message = '', public string $djName = '') {}
}
