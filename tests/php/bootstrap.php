<?php

/**
 * Loads the package and the Forenkern core for the tests.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Daries.info - Free License <https://daries.info/license/free.html>
 */

declare(strict_types=1);

$core = dirname(__DIR__, 2) . '/.cache/forenkern/upload/core';
if (!is_dir($core)) {
    fwrite(STDERR, "Forenkern is missing, run bin/prepare-forenkern.sh first.\n");
    exit(1);
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

spl_autoload_register(static function (string $class) use ($core): void {
    if (str_starts_with($class, 'Forenkern\\')) {
        $file = \sprintf('%s/src/%s.php', $core, str_replace('\\', '/', substr($class, 10)));
        if (is_file($file)) {
            require $file;
        }
    }
});
require $core . '/helpers.php';
