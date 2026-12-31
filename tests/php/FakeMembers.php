<?php

/**
 * Members of a test.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Dj\Member;
use Daries\Radio\Dj\Members;

final class FakeMembers implements Members
{
    /** @var array<int, Member> */
    private array $members = [];

    /** @var array<int, int> calls after which the member loses the right */
    private array $lose = [];

    public function add(int $id, string $name, bool $allowed = true): void
    {
        $this->members[$id] = new Member($name, $allowed);
        unset($this->lose[$id]);
    }

    public function remove(int $id): void
    {
        unset($this->members[$id]);
    }

    public function loseAfter(int $id, int $calls): void
    {
        $this->lose[$id] = $calls;
    }

    public function find(int $id): ?Member
    {
        $member = $this->members[$id] ?? null;
        if ($member === null || !isset($this->lose[$id])) {
            return $member;
        }

        return $this->lose[$id]-- > 0 ? $member : new Member($member->name, false);
    }
}
