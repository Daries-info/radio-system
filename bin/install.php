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
require __DIR__ . '/TestTonveil.php';

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php8.4 bin/install.php /path/to/forenkern [--remove]\n");
    exit(1);
}
$root = rtrim($argv[1], '/');
try {
    // Read now: the installation gives up the rights of root.
    $tonveil = TestTonveil::content();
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
$command = [PHP_BINARY, \sprintf('%s/demo-data.php', __DIR__), $root];
$environment = $tonveil === '' ? null : ['RADIO_TEST_TONVEIL' => '-'] + getenv();
$process = proc_open($command, [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, null, $environment);
if ($process === false) {
    fwrite(STDERR, "The demo data cannot be added.\n");
    exit(1);
}
fwrite($pipes[0], $tonveil);
fclose($pipes[0]);
exit(proc_close($process));
