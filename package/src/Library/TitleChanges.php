<?php

/**
 * What the form of a title changes.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Daries\Radio\Tonveil\Media;

final readonly class TitleChanges
{
    /**
     * @param array<string, int|string|list<string>|null> $changes fields of MediaUpdate
     * @param array<string, string> $errors translation key by field
     */
    private function __construct(public array $changes, public array $errors) {}

    /** @return array<string, string> the editable fields as the form shows them */
    public static function values(Media $media): array
    {
        return [
            'title' => $media->title,
            'artist' => $media->artist,
            'album' => $media->album,
            'genre' => $media->genre,
            'year' => (string)$media->year,
            'type' => $media->type,
            'start' => $media->startCutMs === null ? '' : TimeCode::format($media->startCutMs),
            'end' => $media->endCutMs === null ? '' : TimeCode::format($media->endCutMs),
        ];
    }

    /** @return list<string> the categories in a comparable order */
    public static function sorted(Media $media): array
    {
        $ids = $media->categoryIds;
        sort($ids);

        return $ids;
    }

    /** Tells whether somebody else changed the title since the form was shown. */
    public static function fingerprint(Media $media): string
    {
        return hash('sha256', serialize([
            $media->title, $media->artist, $media->album, $media->genre, $media->year, $media->type, $media->startCutMs, $media->endCutMs,
            self::sorted($media),
        ]));
    }

    /**
     * Only fields which differ from what the form showed are sent.
     *
     * @param array<string, string> $input the fields of values()
     * @param list<string>|null $categories the checked ones, null if the form did not offer them
     * @param string $standard the category new music goes into
     */
    public static function read(Media $media, array $input, ?array $categories = null, string $standard = ''): self
    {
        $shown = self::values($media);
        $changes = $errors = [];
        foreach (['title', 'artist', 'album', 'genre', 'type'] as $field) {
            if ($input[$field] !== $shown[$field]) {
                $changes[$field] = $input[$field];
            }
        }
        if ($input['year'] !== $shown['year']) {
            if ($input['year'] === '') {
                $changes['year'] = null;
            } elseif (preg_match('/^[1-9]\d{0,3}\z/', $input['year']) === 1) {
                $changes['year'] = (int)$input['year'];
            } else {
                $errors['year'] = 'radio.library.error.year';
            }
        }

        $cuts = ['start' => $media->startCutMs, 'end' => $media->endCutMs];
        $cut = false;
        foreach (['start', 'end'] as $field) {
            // Compared as text: the form rounds to tenths.
            if ($input[$field] === $shown[$field]) {
                continue;
            }
            $position = $input[$field] === '' ? null : TimeCode::parse($input[$field]);
            if ($position === null && $input[$field] !== '') {
                $errors[$field] = 'radio.library.error.time';
                continue;
            }
            $cuts[$field] = $changes[\sprintf('%s_cut_ms', $field)] = $position;
            $cut = true;
        }

        if ($categories !== null) {
            sort($categories);
            if ($categories !== self::sorted($media)) {
                $changes['category_ids'] = self::followType($media, $changes['type'] ?? null, $categories, $standard);
            }
        }

        // The same rules as Tonveil, checked only if a cut was changed.
        $length = $media->durationMs;
        if ($cut) {
            if ($cuts['start'] !== null && $length > 0 && $cuts['start'] >= $length) {
                $errors['start'] ??= 'radio.library.error.start';
            }
            if ($cuts['end'] !== null && ($cuts['end'] <= (int)$cuts['start'] || $length > 0 && $cuts['end'] > $length)) {
                $errors['end'] ??= 'radio.library.error.end';
            }
        }

        return new self($changes, $errors);
    }

    /**
     * Tonveil moves a title into or out of the default category with its type, but not if
     * categories are sent along. Applied here, unless that category was changed by hand.
     *
     * @param list<string> $categories
     * @return list<string>
     */
    private static function followType(Media $media, int|string|null $type, array $categories, string $standard): array
    {
        if ($type === null || $standard === '' || in_array($standard, $categories, true) !== in_array($standard, $media->categoryIds, true)) {
            return $categories;
        }
        if ($type === 'music') {
            $categories[] = $standard;
        } elseif ($media->type === 'music') {
            $categories = array_values(array_diff($categories, [$standard]));
        }

        return array_values(array_unique($categories));
    }
}
