<?php

/**
 * Installs, updates or removes the built package in a local test installation.
 * Installing and updating adds the demo data. Development only, not part of the package.
 *
 *   php8.4 bin/install.php /path/to/forenkern [--remove]
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

require __DIR__ . '/TestInstallation.php';

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php8.4 bin/install.php /path/to/forenkern [--remove]\n");
    exit(1);
}
$root = rtrim($argv[1], '/');
try {
    $installation = new TestInstallation($root);
    if (($argv[2] ?? '') === '--remove') {
        echo $installation->remove(), "\n";
        exit(0);
    }
    echo $installation->install(), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, \sprintf("%s\n", $e->getMessage()));
    exit(1);
}
// Own process: after an update this one still has the old code of the package loaded.
passthru(\sprintf('%s %s %s', escapeshellarg(PHP_BINARY), escapeshellarg(\sprintf('%s/demo-data.php', __DIR__)), escapeshellarg($root)), $status);
exit($status);
