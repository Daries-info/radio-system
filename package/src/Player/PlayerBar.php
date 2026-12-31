<?php

/**
 * The player bar at the bottom of every page.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Player;

use Forenkern\App;
use Throwable;

use function Forenkern\e;
use function Forenkern\t;

/** Decides once per request: the footer and the assets have to agree. */
final class PlayerBar
{
    private ?string $html = null;

    public function __construct(private readonly App $app) {}

    public function shown(): bool
    {
        return $this->html() !== '';
    }

    /** Empty if there is no bar on this page. */
    public function html(): string
    {
        return $this->html ??= $this->build();
    }

    private function build(): string
    {
        // An error must not take down every page: Forenkern does not catch it for assets.
        try {
            // A closed community, maintenance and the preview of a style get no bar.
            if ($this->app->gate->closed() || $this->app->maintenance->closed() || $this->app->styles->previewing) {
                return '';
            }
            $stations = new PlayerAccess($this->app)->stations();
            if ($stations === []) {
                return '';
            }

            // Hidden until the script knows whether the visitor has minimised it.
            return \sprintf(
                '<iframe class="rs-bar" src="%s" title="%s" data-base="%s" allow="autoplay" hidden></iframe>',
                e($this->app->url('radio/player', ['v' => new PlayerVersion($this->app)->of($stations)])),
                e(t('radio.player.title')),
                e($this->app->request->base),
            );
        } catch (Throwable $e) {
            $this->app->logger->exception($e, $this->app->request);

            return '';
        }
    }
}
