<?php

/**
 * Tests of the language files.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\UploadLimits;
use Daries\Radio\Library\UploadRun;
use Daries\Radio\Library\UploadState;
use Daries\Radio\Player\PlayerBar;
use Daries\Radio\Source\SourceError;
use Daries\Radio\Source\SourceType;
use Daries\Radio\Library\BulkAction;
use Daries\Radio\Library\TimeCode;
use Daries\Radio\Dj\DjResult;
use Daries\Radio\Dj\DjState;
use Daries\Radio\Station\AddressError;
use Daries\Radio\Station\Quality;
use Daries\Radio\Crew\LiveAction;
use Daries\Radio\Crew\LiveCommand;
use Daries\Radio\Crew\LivePayload;
use Daries\Radio\Crew\LiveProblem;
use Daries\Radio\Status\History;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\PlaylistKind;
use Daries\Radio\Tonveil\RotationLevel;
use Daries\Radio\Tonveil\StreamSettings;
use Daries\Radio\Tonveil\StreamStatus;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\Trust;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    public function testGermanAndEnglishHaveTheSameKeys(): void
    {
        self::assertSame($this->keys('en'), $this->keys('de'));
    }

    /** Keys which are built at runtime and which the package checker therefore does not see. */
    public function testDynamicKeysExist(): void
    {
        $keys = $this->keys('en');
        foreach (AddressError::cases() as $error) {
            self::assertContains($error->value, $keys);
        }
        foreach (SourceType::cases() as $source) {
            self::assertContains(\sprintf('radio.source.%s', $source->value), $keys);
        }
        foreach (DjState::cases() as $state) {
            self::assertContains(\sprintf('radio.dj.state.%s', $state->value), $keys);
            if ($state !== DjState::Active) {
                self::assertContains(\sprintf('radio.dj.hint.%s', $state->value), $keys);
            }
        }
        foreach (['create', 'update', 'delete', 'reset', 'accept'] as $action) {
            self::assertContains(\sprintf('log.radio.dj.%s', $action), $keys);
        }
        foreach (DjResult::cases() as $result) {
            if ($result !== DjResult::Saved) {
                self::assertContains(\sprintf('radio.dj.error.%s', $result->value), $keys);
            }
        }
        foreach (SourceError::cases() as $error) {
            self::assertContains(\sprintf('radio.status.error.%s', $error->value), $keys);
        }
        foreach (['online', 'offline', 'unknown'] as $state) {
            self::assertContains(\sprintf('radio.status.%s', $state), $keys);
        }
        foreach (TonveilError::cases() as $error) {
            self::assertContains(\sprintf('radio.server.state.%s', $error->value), $keys);
            self::assertContains(\sprintf('radio.server.hint.%s', $error->value), $keys);
        }
        foreach (['connected', 'unknown', 'unconfirmed'] as $state) {
            self::assertContains(\sprintf('radio.server.state.%s', $state), $keys);
        }
        foreach (['unknown', 'unconfirmed'] as $state) {
            self::assertContains(\sprintf('radio.server.hint.%s', $state), $keys);
        }
        foreach ([Trust::Public, Trust::Pinned] as $trust) {
            self::assertContains(\sprintf('radio.server.trust.%s', $trust->value), $keys);
        }
        foreach (['offline', 'silence', 'dj', 'autodj'] as $program) {
            self::assertContains(\sprintf('radio.stream.program.%s', $program), $keys);
        }
        foreach (StreamSettings::values(null) as $field => $_) {
            self::assertContains(\sprintf('radio.stream.field.%s', $field), $keys);
        }
        foreach (['conflict', 'port_in_use', 'port_range_exhausted', 'validation_failed', 'not_found'] as $code) {
            self::assertContains(\sprintf('radio.stream.error.%s', $code), $keys);
        }
        foreach (['start', 'stop', 'restart'] as $action) {
            self::assertContains(\sprintf('radio.stream.done.%s', $action), $keys);
            self::assertContains(\sprintf('log.radio.stream.%s', $action), $keys);
        }
        foreach (LiveProblem::cases() as $problem) {
            self::assertContains(\sprintf('radio.crew.problem.%s', $problem->value), $keys);
        }
        foreach (StreamStatus::DJ_STATES as $state) {
            self::assertContains(\sprintf('radio.crew.dj.%s', $state), $keys);
        }
        foreach (LiveAction::cases() as $action) {
            self::assertContains(\sprintf('radio.crew.done.%s', $action->value), $keys);
            self::assertContains(\sprintf('log.radio.live.%s', $action->value), $keys);
        }
        foreach (LiveCommand::BLOCKS as $seconds) {
            self::assertContains(\sprintf('radio.crew.block.%d', $seconds), $keys);
        }
        foreach (['not_playing', 'not_waiting', 'no_dj', 'changed', 'not_found', 'validation_failed'] as $code) {
            self::assertContains(\sprintf('radio.crew.error.%s', $code), $keys);
        }
        self::assertContains('radio.crew.unknown', $keys);
        self::assertContains('radio.crew.log_unknown', $keys);
        foreach (Media::TYPES as $type) {
            self::assertContains(\sprintf('radio.library.type.%s', $type), $keys);
        }
        foreach (BulkAction::cases() as $action) {
            self::assertContains(\sprintf('radio.bulk.action.%s', $action->value), $keys);
        }
        foreach (['refused', 'unclear', 'skipped'] as $part) {
            self::assertContains(\sprintf('radio.bulk.%s', $part), $keys);
        }
        self::assertContains('log.radio.library.rotation', $keys);
        self::assertContains('log.radio.library.bulk', $keys);
        foreach (RotationLevel::cases() as $level) {
            self::assertContains(\sprintf('radio.rotation.level.%s', $level->value), $keys);
        }
        foreach (['create', 'rename', 'delete'] as $action) {
            self::assertContains(\sprintf('log.radio.category.%s', $action), $keys);
        }
        foreach (['create', 'delete'] as $action) {
            self::assertContains(\sprintf('radio.category.done.%s', $action), $keys);
        }
        foreach (Media::STATES as $state) {
            self::assertContains(\sprintf('radio.library.state.%s', $state), $keys);
        }
        foreach (['remove', 'restore', 'delete'] as $action) {
            self::assertContains(\sprintf('radio.library.done.%s', $action), $keys);
            self::assertContains(\sprintf('log.radio.library.%s', $action), $keys);
        }
        self::assertContains('log.radio.library.edit', $keys);
        foreach (['not_found', 'conflict', 'validation_failed', 'location_unavailable', 'not_removed'] as $code) {
            self::assertContains(\sprintf('radio.library.error.%s', $code), $keys);
        }
        foreach (['year', 'time', 'start', 'end'] as $field) {
            self::assertContains(\sprintf('radio.library.error.%s', $field), $keys);
        }
        foreach (UploadState::cases() as $state) {
            self::assertContains(\sprintf('radio.upload.state.%s', $state->value), $keys);
        }
        foreach ([...UploadRun::ERRORS, 'format', 'type', 'empty', 'space'] as $error) {
            self::assertContains(\sprintf('radio.upload.error.%s', $error), $keys);
        }
        foreach (['upload', 'replace'] as $action) {
            self::assertContains(\sprintf('log.radio.library.%s', $action), $keys);
        }
        foreach (PlaylistKind::cases() as $kind) {
            self::assertContains(\sprintf('radio.playlist.kind.%s', $kind->value), $keys);
            self::assertContains(\sprintf('radio.playlist.new_%s', $kind->value), $keys);
        }
        foreach (['create', 'delete', 'add'] as $action) {
            self::assertContains(\sprintf('radio.playlist.done.%s', $action), $keys);
        }
        foreach (['create', 'edit', 'titles', 'delete'] as $action) {
            self::assertContains(\sprintf('log.radio.playlist.%s', $action), $keys);
        }
        foreach (['not_found', 'conflict', 'validation_failed'] as $code) {
            self::assertContains(\sprintf('radio.playlist.error.%s', $code), $keys);
        }
        foreach (array_keys(TimeCode::UNITS) as $unit) {
            self::assertContains(\sprintf('radio.duration.%s', $unit), $keys);
        }
        foreach (Quality::cases() as $quality) {
            self::assertContains(\sprintf('radio.quality.%s', $quality->value), $keys);
        }
    }

    /** The package checker does not see all texts which Forenkern expects. */
    public function testTextsForRightsAndLogExist(): void
    {
        $keys = $this->keys('en');
        foreach ([
            'perm.daries.radio-system.view',
            'perm.daries.radio-system.stations',
            'perm.daries.radio-system.server',
            'perm.daries.radio-system.crew',
            'perm.daries.radio-system.live',
            'perm.daries.radio-system.library',
            'perm.daries.radio-system.program',
            'log.radio.server.create',
            'log.radio.server.update',
            'log.radio.server.trust',
            'log.radio.server.delete',
            'log.radio.stream.create',
            'log.radio.stream.update',
            'log.radio.stream.delete',
            'radio.stream.delete_confirm_station',
            'radio.server.delete_confirm_stations',
            'task.daries.radio-system.servers',
            'permcat.radio',
            'admin.section.radio',
            'radio.admin.origin_url',
            'settings.group.radio',
            \sprintf('setting.%s', PlayerBar::ENABLED),
            \sprintf('setting.%s', PlayerBar::OPEN),
            \sprintf('setting.%s', PlayerBar::POLL),
            \sprintf('setting.%s', LivePayload::NEXT_TITLE),
            \sprintf('setting.%s.help', LivePayload::NEXT_TITLE),
            'radio.stat.listeners',
            'log.radio.station.create',
            'log.radio.station.update',
            'log.radio.station.delete',
            'task.daries.radio-system.status',
            'task.daries.radio-system.cleanup',
            'task.daries.radio-system.uploads',
            \sprintf('setting.%s', UploadLimits::SETTING),
            \sprintf('setting.%s.help', UploadLimits::SETTING),
            \sprintf('setting.%s', History::KEEP_PLAYS),
            \sprintf('setting.%s', History::KEEP_LISTENERS),
        ] as $key) {
            self::assertContains($key, $keys);
        }
    }

    /** @return list<string> */
    private function keys(string $language): array
    {
        /** @var array<string, string> $texts */
        $texts = require \sprintf('%s/../../package/lang/%s.php', __DIR__, $language);
        $keys = array_keys($texts);
        sort($keys);

        return $keys;
    }
}
