<?php

/**
 * Who may plan the program of the radio.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Program;

final class ProgramAccess
{
    /** Right to manage playlists, later also schedules and inserts. */
    public const string MANAGE = 'daries.radio-system.program';
}
