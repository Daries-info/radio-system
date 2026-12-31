<?php

/**
 * Entry point of the radio system package.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Daries.info - Free License <https://daries.info/license/free.html>
 */

declare(strict_types=1);

namespace Daries\Radio;

use Forenkern\Package\Registrar;

final class Plugin implements \Forenkern\Package\Plugin
{
    /** Runs on every request: register only, no database queries. */
    public function boot(Registrar $register): void {}
}
