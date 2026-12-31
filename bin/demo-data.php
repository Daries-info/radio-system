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
                'description' => "Electronic music around the clock.\nDeep house in the evening, ambient after midnight and DJ sets at the weekend.",
                'url_normal' => 'https://nightwave.example.org/live',
                'url_low' => 'https://nightwave.example.org/live-64',
                'url_high' => 'https://nightwave.example.org/live-320',
            ],
            [
                'title' => 'Sunrise Radio',
                'color' => '#e0862a',
                'description' => 'Pop hits, news on the hour and traffic reports for your way to work.',
                'url_normal' => 'https://sunrise.example.org/stream.mp3',
            ],
            // Plain HTTP with a port: plays in external programs only.
            [
                'title' => 'Vinyl Classics',
                'color' => '#2e9e6b',
                'description' => 'Rock and soul from the sixties to the eighties, played from the original records.',
                'url_normal' => 'http://classics.example.org:8000/;',
            ],
            [
                'title' => 'Velvet Lounge',
                'color' => '#c0392b',
                'description' => 'Late night jazz and soul for our members, with a first listen to new shows.',
                'url_normal' => 'https://velvet.example.org/live',
                'audience' => 'members',
            ],
            [
                'title' => 'Open House Radio',
                'color' => '#1f8fbf',
                'description' => 'A taste of our programme for visitors, with a new mix every week. Sign up to hear more.',
                'url_normal' => 'https://openhouse.example.org/live',
                'audience' => 'guests',
            ],
            [
                'title' => 'Studio Backstage',
                'color' => '#8a6d3b',
                'description' => 'Our presenters rehearse here and try out jingles and new shows before they go on air.',
                'url_normal' => 'https://backstage.example.org/live',
                'audience' => \sprintf('groups:%d', $this->group()),
            ],
            [
                'title' => 'Summer Festival Radio',
                'color' => '#777777',
                'description' => 'Live sets and interviews from the festival grounds. Taking a break until next summer.',
                'url_normal' => 'https://festival.example.org/live',
                'active' => 0,
            ],
            // A long name and description, and a long address.
            [
                'title' => 'Harbour City Community Radio – Music, Talk and Stories from the Waterfront to the Old Town',
                'color' => '#b0397f',
                'description' => implode("\n\n", [
                    'Harbour City Community Radio is run by volunteers from the neighbourhood. We broadcast from a former customs office by the old docks, and everyone who has a story to tell is welcome in our studio.',
                    'In the morning we bring local news, the tide times and the weather for sailors and cyclists. Over lunch, shop owners, teachers and clubs talk about what is going on in their streets.',
                    'The afternoon belongs to young presenters who try out their first shows. In the evening you hear folk, world music and recordings from concerts in the pubs and halls along the waterfront.',
                    'At the weekend we read short stories by local authors and play the requests you left at the market.',
                ]),
                'url_normal' => 'https://harbourcity.example.org/streams/community/main-programme?format=mp3&bitrate=128&source=website',
            ],
            // Umlauts and characters which have to be escaped.
            [
                'title' => 'Café Müller – Rock & Pop "Unplugged" <3',
                'color' => '#3d7a2b',
                'description' => "Handmade music from Köln, Zürich & Malmö: small bands, big hearts <3\nFridays are \"request night\".",
                'url_normal' => 'https://xn--mller-kva.example.org/live?show=unplugged&lang=de',
            ],
            [
                'title' => 'Classical Evenings',
                'color' => '#44546a',
                'url_normal' => 'https://classical.example.org/live',
            ],
            // The .invalid name never resolves: its status page cannot be reached.
            [
                'title' => 'Northern Lights Radio',
                'color' => '#8c2f39',
                'description' => 'Indie and folk from Scandinavia, sent from a small studio by the fjord.',
                'url_normal' => 'https://northernlights.invalid/live',
                'source' => 'shoutcast2',
            ],
        ];
        $tone = (string)getenv('RADIO_TEST_STREAM');

        if ($tone === '') {
            return $stations;
        }
        // These play the test stream, the following ones also show titles.
        $stations[] = [
            'title' => 'Studio One',
            'color' => '#d64545',
            'description' => 'Our main programme with music, news and guests from the region.',
            'url_normal' => \sprintf('%s/normal', $tone),
            'url_low' => \sprintf('%s/low', $tone),
            'url_high' => \sprintf('%s/high', $tone),
        ];
        $status = (string)getenv('RADIO_TEST_STATUS');
        if ($status === '') {
            return $stations;
        }
        foreach ([
            ['Chart Express', 'The hits of the week, with plenty of music and little talk.', 'shoutcast2', '#1d7874', '1,2'],
            ['Retro Wave', 'Synth pop and new wave from the eighties.', 'shoutcast1', '#5c6bc0', ''],
            ['Campus Radio', 'Made by students: new bands, campus news and talk.', 'icecast', '#2f855a', '/normal,/low,/high'],
        ] as [$title, $description, $source, $color, $streams]) {
            $stations[] = [
                'title' => $title,
                'color' => $color,
                'description' => $description,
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
