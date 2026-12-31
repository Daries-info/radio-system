<?php

/**
 * The entry "Radio" of the header menu.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Site;

use Forenkern\Menu\Menus;

use function Forenkern\t;

/** A heading without a page of its own, so the dropdown lists the stations and the crew area only. */
final readonly class HeaderMenu
{
    private const array ENTRIES = ['daries.radio-system:radio', 'daries.radio-system:radio/crew'];

    public function __construct(private Menus $menus) {}

    /** Only for a new installation, so a menu arranged in the ACP stays. */
    public function create(): void
    {
        $heading = $this->menus->addLink('header', t('radio.title'), '#');
        foreach (self::ENTRIES as $entry) {
            $this->menus->place($entry, 'header', $heading);
        }
    }

    /** Takes the heading out again, unless the operator put other entries below it. */
    public function remove(): void
    {
        foreach (Menus::LOCATIONS as $location) {
            $heading = null;
            $below = [];
            foreach ($this->menus->items($location) as $item) {
                if ($item['sub'] && $heading !== null) {
                    $below[$heading][] = $item['key'];
                } else {
                    $heading = $item['heading'] ? $item['key'] : null;
                }
            }
            foreach ($below as $key => $keys) {
                if (array_diff($keys, self::ENTRIES) === []) {
                    $this->menus->remove($key);
                }
            }
        }
    }
}
