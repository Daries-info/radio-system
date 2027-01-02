<?php

/**
 * Fills the library of the local test Tonveil with short generated recordings in various states.
 * Missing ones are added again. Development only, not part of the package.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Library\RotationPlan;
use Daries\Radio\Tonveil\CategoriesApi;
use Daries\Radio\Tonveil\Category;
use Daries\Radio\Tonveil\RotationApi;
use Daries\Radio\Tonveil\RotationLevel;
use Daries\Radio\Tonveil\RotationSegment;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\FileBody;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;

final class DemoLibrary
{
    private const int RATE = 11025;

    /** More than one page of the list. Artist, title, album, genre, year. */
    private const array SONGS = [
        ['Daft Punk', 'Around the World', 'Homework', 'House', 1997],
        ['Daft Punk', 'One More Time', 'Discovery', 'House', 2000],
        ['Björk', 'Jóga', 'Homogenic', 'Electronic', 1997],
        ['Björk', 'Hyperballad', 'Post', 'Electronic', 1995],
        ['Nena', '99 Luftballons', 'Nena', 'Pop', 1983],
        ['Fleetwood Mac', 'Dreams', 'Rumours', 'Rock', 1977],
        ['Fleetwood Mac', 'The Chain', 'Rumours', 'Rock', 1977],
        ['Massive Attack', 'Teardrop', 'Mezzanine', 'Trip Hop', 1998],
        ['Massive Attack', 'Angel', 'Mezzanine', 'Trip Hop', 1998],
        ['Depeche Mode', 'Enjoy the Silence', 'Violator', 'Synth Pop', 1990],
        ['Depeche Mode', 'Policy of Truth', 'Violator', 'Synth Pop', 1990],
        ['Die Fantastischen Vier', 'Sie ist weg', 'Lauschgift', 'Hip Hop', 1995],
        ['Kraftwerk', 'Das Model', 'Die Mensch-Maschine', 'Electronic', 1978],
        ['Kraftwerk', 'Autobahn', 'Autobahn', 'Electronic', 1974],
        ['Amy Winehouse', 'Back to Black', 'Back to Black', 'Soul', 2006],
        ['Stromae', 'Alors on danse', 'Cheese', 'Dance', 2009],
        ['The Cure', 'A Forest', 'Seventeen Seconds', 'Post-Punk', 1980],
        ['The Cure', 'Just Like Heaven', 'Kiss Me, Kiss Me, Kiss Me', 'Pop', 1987],
        ['Röyksopp', 'What Else Is There?', 'The Understanding', 'Electronic', 2005],
        ['Simon & Garfunkel', 'The Boxer', 'Bridge over Troubled Water', 'Folk', 1970],
        ['Peter Fox', 'Haus am See', 'Stadtaffe', 'Hip Hop', 2008],
        ['Portishead', 'Glory Box', 'Dummy', 'Trip Hop', 1994],
        ['Air', 'La femme d’argent', 'Moon Safari', 'Electronic', 1998],
        ['New Order', 'Blue Monday', 'Power, Corruption & Lies', 'Synth Pop', 1983],
        ['Talking Heads', 'Once in a Lifetime', 'Remain in Light', 'New Wave', 1980],
        ['David Bowie', 'Heroes', 'Heroes', 'Rock', 1977],
        ['Kate Bush', 'Cloudbusting', 'Hounds of Love', 'Pop', 1985],
        ['The Smiths', 'This Charming Man', 'The Smiths', 'Indie', 1984],
        ['Herbert Grönemeyer', 'Mensch', 'Mensch', 'Pop', 2002],
        ['Wir sind Helden', 'Denkmal', 'Die Reklamation', 'Pop', 2003],
        ['Seeed', 'Dickes B', 'New Dubby Conquerors', 'Reggae', 2001],
        ['Rosenstolz', 'Liebe ist alles', 'Herz', 'Pop', 2004],
        ['Gorillaz', 'Feel Good Inc.', 'Demon Days', 'Alternative', 2005],
        ['Radiohead', 'No Surprises', 'OK Computer', 'Alternative', 1997],
        ['Moby', 'Porcelain', 'Play', 'Electronic', 1999],
        ['Faithless', 'Insomnia', 'Reverence', 'Dance', 1995],
        ['Underworld', 'Born Slippy', 'Trainspotting', 'Techno', 1996],
        ['Justice', 'D.A.N.C.E.', 'Cross', 'Electro', 2007],
        ['Phoenix', 'Lisztomania', 'Wolfgang Amadeus Phoenix', 'Indie', 2009],
        ['Caribou', 'Odessa', 'Swim', 'Electronic', 2010],
        ['Bonobo', 'Kiara', 'Black Sands', 'Downtempo', 2010],
        ['Apparat', 'Goodbye', 'The Devil’s Walk', 'Electronic', 2011],
        ['Moderat', 'A New Error', 'Moderat', 'Electronic', 2009],
        ['Tocotronic', 'Aber hier leben, nein danke', 'Pure Vernunft darf niemals siegen', 'Indie', 2005],
        ['Element of Crime', 'Delmenhorst', 'Mittelpunkt der Welt', 'Indie', 2005],
        ['Sade', 'Smooth Operator', 'Diamond Life', 'Soul', 1984],
        ['Marvin Gaye', 'What’s Going On', 'What’s Going On', 'Soul', 1971],
        ['Curtis Mayfield', 'Move On Up', 'Curtis', 'Soul', 1970],
        ['Nina Simone', 'Feeling Good', 'I Put a Spell on You', 'Jazz', 1965],
        ['Miles Davis', 'So What', 'Kind of Blue', 'Jazz', 1959],
        ['Dave Brubeck', 'Take Five', 'Time Out', 'Jazz', 1959],
        ['Joy Division', 'Disorder', 'Unknown Pleasures', 'Post-Punk', 1979],
        ['Blondie', 'Heart of Glass', 'Parallel Lines', 'New Wave', 1978],
        ['Eurythmics', 'Sweet Dreams', 'Sweet Dreams', 'Synth Pop', 1983],
    ];

    /** Name of a category, and which of the titles are in it: every n-th, from the m-th on. */
    private const array CATEGORIES = [
        'Morgenprogramm' => [3, 0],
        'Ruhige Stunden' => [4, 1],
        'Neuvorstellungen' => [9, 2],
    ];

    /** Type and title of what is not music. */
    private const array SPOTS = [
        ['jingle', 'Nightwave Station ID'],
        ['jingle', 'Sunrise News Opener'],
        ['ad', 'Record Shop Vinyl Week'],
        ['ad', 'Harbour Festival 2027'],
        ['other', 'Interview at the Customs Office'],
    ];

    public function __construct(private readonly App $app) {}

    /** Number of added titles. */
    public function run(): int
    {
        $server = array_find(new Servers($this->app->db)->all(), static fn(Server $server): bool => $server->name === 'Test-Tonveil');
        if ($server === null || LibraryAccess::problem($server) !== null || !$server->managesMedia()) {
            return 0;
        }
        $client = new Clients($this->app->crypto, new Transport())->for($server);
        $api = new MediaApi($client);
        try {
            $known = $this->known($api);
            $added = 0;
            foreach (self::SONGS as $number => [$artist, $title, $album, $genre, $year]) {
                $media = $this->add($api, $known, \sprintf('%s - %s.wav', $artist, str_replace('?', '', $title)), 'music', $number);
                if ($media !== null) {
                    $api->update($media->id, ['title' => $title, 'artist' => $artist, 'album' => $album, 'genre' => $genre, 'year' => $year]);
                    // Some start in the bin.
                    if ($number % 17 === 16) {
                        $api->remove($media->id);
                    }
                    $added++;
                }
            }
            foreach (self::SPOTS as $number => [$type, $title]) {
                $media = $this->add($api, $known, \sprintf('%s.wav', $title), $type, 100 + $number);
                if ($media !== null) {
                    $api->update($media->id, ['title' => $title]);
                    $added++;
                }
            }
            // Music without an artist is not played: "details missing".
            foreach (['Demo tape from the rehearsal room', 'Field recording at the docks'] as $number => $title) {
                $added += (int)($this->add($api, $known, \sprintf('%s.wav', $title), 'music', 200 + $number) !== null);
            }

            $this->program($api, new CategoriesApi($client), new RotationApi($client));

            return $added;
        } catch (TonveilException $e) {
            throw new RuntimeException(\sprintf('The demo titles cannot be added: %s', $e->getMessage()), previous: $e);
        }
    }

    /**
     * Categories with titles in none, one and several of them, and rotation plans. Only once,
     * so that changes by hand stay.
     */
    private function program(MediaApi $api, CategoriesApi $categories, RotationApi $rotation): void
    {
        $existing = $categories->all();
        if (array_intersect(array_column($existing, 'name'), array_keys(self::CATEGORIES)) !== []) {
            return;
        }
        $music = array_values(array_filter($api->page(type: 'music', limit: 200)->items, static fn(Media $media): bool => $media->artist !== ''));
        $ids = static fn(int $every, int $from = 0): array => array_column(array_filter(
            $music,
            static fn(Media $media, int $number): bool => $number % $every === $from,
            ARRAY_FILTER_USE_BOTH,
        ), 'id');
        foreach (self::CATEGORIES as $name => [$every, $from]) {
            $categories->assign($categories->create($name)->id, $ids($every, $from));
        }
        // A few are in no category at all.
        $default = array_find($existing, static fn(Category $category): bool => $category->default);
        if ($default !== null) {
            $categories->assign($default->id, remove: $ids(11, 5));
        }
        $today = gmdate('Y-m-d');
        $rotation->replaceMany($ids(7), $today, [new RotationSegment(14, RotationLevel::High), new RotationSegment(30, RotationLevel::Medium)]);
        $rotation->replaceMany($ids(7, 3), $today, [new RotationSegment(60, RotationLevel::Medium)]);
        // Starts next week.
        $rotation->replaceMany($ids(13, 2), RotationPlan::add($today, 7), [new RotationSegment(21, RotationLevel::High)]);
    }

    /** @return array<string, true> file names which the library has, the bin included */
    private function known(MediaApi $api): array
    {
        $known = [];
        foreach (['', 'removed'] as $state) {
            $offset = 0;
            do {
                $page = $api->page(state: $state, limit: 200, offset: $offset);
                foreach ($page->items as $media) {
                    $known[$media->originalName] = true;
                }
                $offset += 200;
            } while ($offset < $page->total);
        }

        return $known;
    }

    /** @param array<string, true> $known */
    private function add(MediaApi $api, array $known, string $name, string $type, int $number): ?Media
    {
        if (isset($known[$name])) {
            return null;
        }
        $path = tempnam(sys_get_temp_dir(), 'demo') ?: throw new RuntimeException('No temporary file.');
        try {
            file_put_contents($path, $this->recording($number));

            return $api->upload(new FileBody($path, (int)filesize($path)), $name, $type);
        } finally {
            unlink($path);
        }
    }

    /** A melody of its own per number, as Tonveil refuses the same audio twice. With silence around it. */
    private function recording(int $number): string
    {
        $samples = str_repeat("\0\0", self::RATE / 2 | 0);
        $notes = 16 + $number % 9 * 2;
        for ($note = 0; $note < $notes; $note++) {
            $step = 2 * M_PI * (220 * 2 ** ((($number * 7 + $note * ($number % 5 + 2)) % 24) / 12)) / self::RATE;
            $tone = [];
            for ($i = 0; $i < self::RATE / 2; $i++) {
                $tone[] = (int)(9000 * sin($step * $i));
            }
            $samples .= pack('v*', ...$tone);
        }
        $samples .= str_repeat("\0\0", self::RATE);

        return \sprintf(
            '%s%s%s%s%s',
            'RIFF',
            pack('V', 36 + strlen($samples)),
            'WAVEfmt ',
            pack('VvvVVvv', 16, 1, 1, self::RATE, self::RATE * 2, 2, 16),
            \sprintf('data%s%s', pack('V', strlen($samples)), $samples),
        );
    }
}
