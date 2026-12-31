<?php

/**
 * Installs, updates or removes the built package in a local test installation.
 * Development only, not part of the package.
 *
 *   php8.4 bin/install.php /path/to/forenkern [--remove]
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Daries.info - Free License <https://daries.info/license/free.html>
 */

declare(strict_types=1);

use Forenkern\App;
use Forenkern\Http\Request;

final class TestInstallation
{
    private const string ID = 'daries.radio-system';
    private const string ZIP = __DIR__ . '/../dist/forenkern.daries.radio-system.zip';

    private readonly App $app;

    public function __construct(string $root)
    {
        $config = $root . '/storage/config.php';
        if (!is_file($config)) {
            throw new RuntimeException(\sprintf('No Forenkern installation in %s.', $root));
        }
        // Files written by the installation have to belong to the web server.
        if (posix_geteuid() === 0) {
            posix_setgid((int)filegroup($config));
            posix_setuid((int)fileowner($config));
        }

        require $root . '/core/bootstrap.php';
        $this->app = App::create($root);
        $this->app->loadConfig();
        $url = $this->app->config['url'] ?? '';
        $base = rtrim((string)parse_url(is_string($url) ? $url : '', PHP_URL_PATH), '/');
        $this->app->request = new Request('CLI', '', $base, [], [], [], [], []);
        new ReflectionMethod(App::class, 'boot')->invoke($this->app);
    }

    public function install(): string
    {
        $copy = (string)tempnam(sys_get_temp_dir(), 'radio');
        try {
            if (!@copy(self::ZIP, $copy)) {
                throw new RuntimeException('No readable ZIP, run "npm run build" first.');
            }
            $this->raiseVersion($copy);
            $manifest = $this->app->packages->install($copy);

            return \sprintf('Installed %s %s.', $manifest->id, $manifest->version);
        } finally {
            @unlink($copy);
        }
    }

    public function remove(): string
    {
        $this->app->packages->uninstall(self::ID);

        return \sprintf('Removed %s.', self::ID);
    }

    /** Forenkern refuses the installed version again, so the copy gets the next alpha number. */
    private function raiseVersion(string $file): void
    {
        $installed = $this->app->packages->find(self::ID)['version'] ?? null;
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            throw new RuntimeException('The ZIP cannot be opened.');
        }
        /** @var array<string, mixed> $manifest */
        $manifest = json_decode((string)$zip->getFromName('package.json'), true, flags: JSON_THROW_ON_ERROR);
        $version = is_string($manifest['version'] ?? null) ? $manifest['version'] : '';
        if (is_string($installed) && version_compare($version, $installed, '<=')) {
            if (!preg_match('/^(\d+\.\d+\.\d+-alpha\.)(\d+)$/', $installed, $parts)) {
                throw new RuntimeException(\sprintf('Version %s is installed, remove it first.', $installed));
            }
            $manifest['version'] = \sprintf('%s%d', $parts[1], (int)$parts[2] + 1);
            $zip->addFromString('package.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        $zip->close();
    }
}

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php8.4 bin/install.php /path/to/forenkern [--remove]\n");
    exit(1);
}
try {
    $installation = new TestInstallation(rtrim($argv[1], '/'));
    echo ($argv[2] ?? '') === '--remove' ? $installation->remove() : $installation->install(), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
