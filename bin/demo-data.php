<?php

/**
 * Adds demo stations to a test installation. Missing ones are added again, existing
 * ones stay as they are. Development only, not part of the package.
 *
 *   php8.4 bin/demo-data.php /path/to/forenkern
 *
 * RADIO_TEST_STREAM=https://host:port adds a station which plays bin/test-stream.ts.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Station\StreamAddress;
use Forenkern\App;
use Forenkern\User\Groups;

require __DIR__ . '/TestInstallation.php';

/** Stations in all the states and variants the pages have to cope with. */
final class DemoData
{
    private const string ID = 'daries.radio-system';

    public function __construct(private readonly App $app) {}

    public function run(): string
    {
        // Forenkern only logs a package which cannot start.
        if (!$this->app->packages->has(self::ID) || isset($this->app->packages->errors[self::ID]) || !class_exists(Stations::class)) {
            throw new RuntimeException('The radio system is not installed or does not start, see storage/logs.');
        }

        $stations = new Stations($this->app->db);
        // A station is recognised by its address, the name may have been changed.
        $known = array_map(static fn(Station $station): string => $station->urlNormal, $stations->all());
        $added = 0;
        foreach ($this->stations() as $station) {
            if (in_array($station['url_normal'], $known, true)) {
                continue;
            }
            if (StreamAddress::error($station['url_normal']) !== null) {
                throw new RuntimeException(\sprintf('Invalid demo address %s.', $station['url_normal']));
            }
            $stations->save(null, $station + [
                'description' => '',
                'url_low' => '',
                'url_high' => '',
                'audience' => 'all',
                'active' => 1,
                'sort' => $stations->nextSort(),
            ]);
            $added++;
        }

        return \sprintf('Added %d demo stations.', $added);
    }

    /** @return list<array{title: string, color: string, url_normal: string, description?: string, url_low?: string, url_high?: string, audience?: string, active?: int}> */
    private function stations(): array
    {
        $stations = [
            [
                'title' => 'Nightwave',
                'color' => '#6d4ae0',
                'description' => "Electronic music around the clock.\nOffered in three qualities.",
                'url_normal' => 'https://nightwave.example.org/live',
                'url_low' => 'https://nightwave.example.org/live-64',
                'url_high' => 'https://nightwave.example.org/live-320',
            ],
            [
                'title' => 'Morning Drive',
                'color' => '#e0862a',
                'description' => 'Pop and news for the way to work. One quality only.',
                'url_normal' => 'https://morning.example.org/stream.mp3',
            ],
            [
                'title' => 'Shoutcast Classic',
                'color' => '#2e9e6b',
                'description' => 'Plain HTTP with a port: plays in external programs only.',
                'url_normal' => 'http://classic.example.org:8000/;',
            ],
            [
                'title' => 'Members Lounge',
                'color' => '#c0392b',
                'description' => 'Visible to members only.',
                'url_normal' => 'https://lounge.example.org/live',
                'audience' => 'members',
            ],
            [
                'title' => 'Guest Preview',
                'color' => '#1f8fbf',
                'description' => 'Visible to guests only.',
                'url_normal' => 'https://preview.example.org/live',
                'audience' => 'guests',
            ],
            [
                'title' => 'Crew Channel',
                'color' => '#8a6d3b',
                'description' => 'Visible to one user group.',
                'url_normal' => 'https://crew.example.org/live',
                'audience' => \sprintf('groups:%d', $this->group()),
            ],
            [
                'title' => 'Off Air',
                'color' => '#777777',
                'description' => 'Inactive: only managers can open it.',
                'url_normal' => 'https://offair.example.org/live',
                'active' => 0,
            ],
            [
                'title' => 'The Extraordinarily Long Station Name Which Keeps Going Until There Is No Room Left For More Words',
                'color' => '#b0397f',
                'description' => trim(str_repeat("A long description which shows how cards and the station page cope with much text.\n", 11)),
                'url_normal' => 'https://long.example.org/a/rather/long/path/to/the/stream?format=mp3&bitrate=128&session=demo',
            ],
            [
                'title' => 'Ärger & "Öl" <b>Süß</b> – 100 % Ümlaute',
                'color' => '#3d7a2b',
                'description' => 'Special characters: <script>alert(1)</script> & „quotes“.',
                'url_normal' => 'https://xn--mller-kva.example.org/live?a=1&b=2',
            ],
            [
                'title' => 'Silent Station',
                'color' => '#44546a',
                'url_normal' => 'https://silent.example.org/live',
            ],
        ];
        $tone = (string)getenv('RADIO_TEST_STREAM');

        return $tone === '' ? $stations : [...$stations, [
            'title' => 'Test Tone',
            'color' => '#d64545',
            'description' => 'Plays while the test stream runs.',
            'url_normal' => \sprintf('%s/normal', $tone),
            'url_low' => \sprintf('%s/low', $tone),
            'url_high' => \sprintf('%s/high', $tone),
        ]];
    }

    /** The first group beside the built-in ones, else the owners. */
    private function group(): int
    {
        $own = array_diff(array_keys($this->app->users->groups->all()), [Groups::GUESTS, Groups::MEMBERS, Groups::OWNERS]);

        return (int)(reset($own) ?: Groups::OWNERS);
    }
}

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    fwrite(STDERR, "Usage: php8.4 bin/demo-data.php /path/to/forenkern\n");
    exit(1);
}
try {
    echo new DemoData(new TestInstallation(rtrim($argv[1], '/'))->app)->run(), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, \sprintf("%s\n", $e->getMessage()));
    exit(1);
}
