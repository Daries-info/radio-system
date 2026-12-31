<?php

/**
 * Tells the layout that a page of the radio is shown.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Site;

use Forenkern\App;

/**
 * The controllers mark it before they render, the conditions of the CSS and scripts read it.
 * The path cannot tell it: the radio may be the start page.
 */
final class RadioPage
{
    private const string SERVICE = 'daries.radio-system';

    public private(set) bool $shown = false;

    /** The page of a station, which has a play button. */
    public private(set) bool $station = false;

    /** The live page of the crew. */
    public private(set) bool $crew = false;

    public static function of(App $app): self
    {
        $page = $app->service(self::SERVICE);

        return $page instanceof self ? $page : new self();
    }

    public function show(): void
    {
        $this->shown = true;
    }

    public function showStation(): void
    {
        $this->shown = $this->station = true;
    }

    public function showCrew(): void
    {
        $this->shown = $this->crew = true;
    }
}
