<?php

/**
 * Adds demo stations to a test installation. Missing ones are added again, existing
 * ones stay as they are. Development only, not part of the package.
 *
 *   php8.4 bin/demo-data.php /path/to/forenkern
 *
 * RADIO_TEST_STREAM=https://host:port adds a station which plays bin/test-stream.ts.
 * With RADIO_TEST_STATUS=http://127.0.0.1:port as well, stations for its status pages follow.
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

    /**
     * @return list<array{
     *     title: string, color: string, url_normal: string, description?: string, url_low?: string, url_high?: string,
     *     audience?: string, active?: int, source?: string, status_url?: string, status_streams?: string, show_listeners?: int
     * }>
     */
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
            [
                'title' => 'Unreachable Server',
                'color' => '#8c2f39',
                'description' => 'Its status page cannot be reached.',
                'url_normal' => 'https://unreachable.invalid/live',
                'source' => 'shoutcast2',
            ],
        ];
        $tone = (string)getenv('RADIO_TEST_STREAM');

        if ($tone === '') {
            return $stations;
        }
        $stations[] = [
            'title' => 'Test Tone',
            'color' => '#d64545',
            'description' => 'Plays while the test stream runs.',
            'url_normal' => \sprintf('%s/normal', $tone),
            'url_low' => \sprintf('%s/low', $tone),
            'url_high' => \sprintf('%s/high', $tone),
        ];
        $status = (string)getenv('RADIO_TEST_STATUS');
        if ($status === '') {
            return $stations;
        }
        foreach ([
            ['Tone Shoutcast 2', 'shoutcast2', '#1d7874', '1,2'],
            ['Tone Shoutcast 1', 'shoutcast1', '#5c6bc0', ''],
            ['Tone Icecast', 'icecast', '#2f855a', '/normal,/low,/high'],
        ] as [$title, $source, $color, $streams]) {
            $stations[] = [
                'title' => $title,
                'color' => $color,
                'description' => 'Title and listeners of a made-up status page.',
                // The query tells the stations apart, the test stream ignores it.
                'url_normal' => \sprintf('%s/normal?demo=%s', $tone, $source),
                'source' => $source,
                'status_url' => $status,
                'status_streams' => $streams,
                // One without, to see both.
                'show_listeners' => (int)($source !== 'shoutcast1'),
            ];
        }

        return $stations;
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
