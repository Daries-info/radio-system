<?php

/**
 * Tests of the DJ accounts in the client, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\DjsApi;
use Daries\Radio\Tonveil\TonveilException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class DjsApiTest extends TonveilTestCase
{
    public function testAnAccountIsCreatedAllowedAndRemoved(): void
    {
        $api = $this->api();

        $dj = $api->create('anna', 'long enough password', 'Anna');
        self::assertSame(['anna', 'Anna', true, []], [$dj->username, $dj->displayName, $dj->enabled, $dj->streamIds]);

        $api->grant(self::STREAM, $dj->id);
        self::assertSame([self::STREAM], $api->find($dj->id)->streamIds);
        $api->revoke(self::STREAM, $dj->id);
        $api->update($dj->id, ['display_name' => 'Anna K.']);
        self::assertSame(['Anna K.', []], [$api->all()[$dj->id]->displayName, $api->all()[$dj->id]->streamIds]);

        $api->delete($dj->id);
        self::assertSame([], $api->all());
    }

    public function testAUserNameExistsOnlyOnce(): void
    {
        $api = $this->api();
        $api->create('anna', 'long enough password', 'Anna');

        try {
            $api->create('Anna', 'long enough password', 'Other');
            self::fail('Not refused');
        } catch (TonveilException $e) {
            self::assertSame('conflict', $e->apiCode);
        }
    }

    public function testAnIdWhichIsNoneSendsNothing(): void
    {
        $before = count($this->fake->requests());

        try {
            $this->api()->delete('../keys');
            self::fail('Not refused');
        } catch (TonveilException $e) {
            self::assertSame('not_found', $e->apiCode);
        }
        self::assertCount($before, $this->fake->requests());
    }

    private function api(): DjsApi
    {
        return new DjsApi($this->clients()->for($this->server));
    }
}
