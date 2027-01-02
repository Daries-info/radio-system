<?php

/**
 * Tests of the categories and rotation plans in the client, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\CategoriesApi;
use Daries\Radio\Tonveil\FileBody;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\RotationApi;
use Daries\Radio\Tonveil\RotationLevel;
use Daries\Radio\Tonveil\RotationSegment;
use Daries\Radio\Tonveil\TonveilException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class CategoriesApiTest extends TonveilTestCase
{
    public function testACategoryIsCreatedFilledRenamedAndDeleted(): void
    {
        $api = $this->categories();
        $title = $this->title('first');

        $morning = $api->create('Morning');
        self::assertSame(1, $api->assign($morning->id, [$title->id])->count);
        $api->rename($morning->id, 'Sunrise');

        self::assertSame(['Default', 'Sunrise'], array_column($api->all(), 'name'));
        self::assertContains($morning->id, $this->media()->find($title->id)->categoryIds);
        self::assertSame(1, $this->media()->page(category: $morning->id)->total);

        $api->delete($morning->id);
        self::assertNotContains($morning->id, $this->media()->find($title->id)->categoryIds);
    }

    public function testNewMusicIsInTheDefaultCategory(): void
    {
        $title = $this->title('first');
        $default = array_find($this->categories()->all(), static fn($category): bool => $category->default);

        self::assertNotNull($default);
        self::assertSame([$default->id], $title->categoryIds);
    }

    public function testATakenNameAndTheDefaultCategoryAreRefused(): void
    {
        $api = $this->categories();
        $api->create('Evening');
        $default = array_find($api->all(), static fn($category): bool => $category->default);

        self::assertSame('conflict', $this->refused(fn() => $api->create('evening')));
        self::assertSame('conflict', $this->refused(fn() => $api->delete($default->id ?? '')));
    }

    public function testARotationPlanIsReplacedFromADayOn(): void
    {
        $api = new RotationApi($this->clients()->for($this->server));
        $title = $this->title('first');
        $today = gmdate('Y-m-d');
        $later = gmdate('Y-m-d', time() + 10 * 86400);

        $api->replace($title->id, $today, [new RotationSegment(30, RotationLevel::High)]);
        $plan = $api->replace($title->id, $later, [new RotationSegment(5, RotationLevel::Medium)]);

        self::assertSame(RotationLevel::High, $plan->level);
        self::assertSame([RotationLevel::High, RotationLevel::Medium], array_column($plan->ranges, 'level'));
        self::assertSame(gmdate('Y-m-d', time() + 9 * 86400), $plan->ranges[0]->to);
        self::assertSame(RotationLevel::High, $this->media()->find($title->id)->rotationLevel);
    }

    public function testManyPlansAreSetAllOrNothing(): void
    {
        $api = new RotationApi($this->clients()->for($this->server));
        $title = $this->title('first');
        $segments = [new RotationSegment(3, RotationLevel::Medium)];

        self::assertSame('validation_failed', $this->refused(fn() => $api->replaceMany([$title->id, '00000000-0000-4000-8000-000000000000'], gmdate('Y-m-d'), $segments)));
        self::assertSame([], $api->of($title->id)->ranges);

        $api->replaceMany([$title->id], gmdate('Y-m-d'), $segments);
        self::assertSame(RotationLevel::Medium, $api->of($title->id)->level);
    }

    /** @param callable(): mixed $call */
    private function refused(callable $call): string
    {
        try {
            $call();
        } catch (TonveilException $e) {
            return $e->apiCode;
        }
        self::fail('Not refused');
    }

    private function title(string $content): Media
    {
        $path = \sprintf('%s/%s', $this->folder(), md5($content));
        file_put_contents($path, $content);

        return $this->media()->upload(new FileBody($path, strlen($content)), 'The Waves - Blue Hour.mp3', 'music');
    }

    private function media(): MediaApi
    {
        return new MediaApi($this->clients()->for($this->server));
    }

    private function categories(): CategoriesApi
    {
        return new CategoriesApi($this->clients()->for($this->server));
    }
}
