<?php

/**
 * Why a stream address is refused.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Station;

/** The value is the language key of the message. */
enum AddressError: string
{
    case Invalid = 'radio.address.invalid';
    case Playlist = 'radio.address.playlist';
}
