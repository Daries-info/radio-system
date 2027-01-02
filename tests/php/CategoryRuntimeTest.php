<?php

/**
 * Tests of the running time of categories, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\CategoryRuntime;
use Daries\Radio\Tonveil\CategoriesApi;
use Daries\Radio\Tonveil\FileBody;
use Daries\Radio\Tonveil\MediaApi;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class CategoryRuntimeTest extends TonveilTestCase
{
    public function testTitlesAreSummedByTheirCategoriesOverSeveralPages(): void
    {
        $categories = new CategoriesApi($this->clients()->for($this->server));
        $quiet = $categories->create('Quiet')->id;
        $morning = $categories->create('Morning')->id;
        $this->title('both', 'ready', 30_000, [$quiet, $morning]);
        $this->title('also both', 'ready', 20_000, [$morning, $quiet]);
        $this->title('quiet', 'ready', 60_000, [$quiet]);
        $this->title('waiting', 'needs_info', 90_000, [$quiet]);

        $groups = CategoryRuntime::read($this->media(), page: 1);

        self::assertNotNull($groups);
        $sums = [];
        foreach ($groups as [$own, $titles, $milliseconds]) {
            $sums[count($own)] = [$titles, $milliseconds];
        }
        ksort($sums);
        self::assertSame([1 => [1, 60_000], 2 => [2, 50_000]], $sums);
    }

    public function testNothingIsToldIfTheTimeRunsOut(): void
    {
        self::assertNull(CategoryRuntime::read($this->media(), seconds: 0));
    }

    /** @param list<string> $categories */
    private function title(string $content, string $state, int $milliseconds, array $categories): void
    {
        $path = \sprintf('%s/%s', $this->folder(), md5($content));
        file_put_contents($path, $content);
        $id = $this->media()->upload(new FileBody($path, strlen($content)), \sprintf('%s.mp3', $content), 'music')->id;
        /** @var array{media: array<string, array<string, mixed>>} $fake */
        $fake = $this->fake->state();
        $fake['media'][$id] = ['state' => $state, 'duration_ms' => $milliseconds, 'category_ids' => $categories] + $fake['media'][$id];
        $this->fake->set($fake);
    }

    private function media(): MediaApi
    {
        return new MediaApi($this->clients()->for($this->server));
    }
}
