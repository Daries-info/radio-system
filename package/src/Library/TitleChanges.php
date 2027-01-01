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
     * @param array<string, int|string|null> $changes fields of MediaUpdate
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

    /** Tells whether somebody else changed the title since the form was shown. */
    public static function fingerprint(Media $media): string
    {
        return hash('sha256', serialize([
            $media->title, $media->artist, $media->album, $media->genre, $media->year, $media->type, $media->startCutMs, $media->endCutMs,
        ]));
    }

    /**
     * Only fields which differ from what the form showed are sent.
     *
     * @param array<string, string> $input the fields of values()
     */
    public static function read(Media $media, array $input): self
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
}
