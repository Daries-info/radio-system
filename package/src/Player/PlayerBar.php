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
    /** Setting which switches the bar on. */
    public const string ENABLED = 'daries.radio-system.player';

    /** Setting: whether the bar starts open for a new visitor. */
    public const string OPEN = 'daries.radio-system.player_open';

    /** Setting: seconds between two requests for the current title. */
    public const string POLL = 'daries.radio-system.poll';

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
            if (!$this->app->settings->get(self::ENABLED)) {
                return '';
            }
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
                '<iframe class="rs-bar" src="%s" title="%s" data-base="%s" data-open="%d" allow="autoplay" hidden></iframe>',
                e($this->app->url('radio/player', ['v' => new PlayerVersion($this->app)->of($stations)])),
                e(t('radio.player.title')),
                e($this->app->request->base),
                $this->app->settings->get(self::OPEN),
            );
        } catch (Throwable $e) {
            $this->app->logger->exception($e, $this->app->request);

            return '';
        }
    }
}
