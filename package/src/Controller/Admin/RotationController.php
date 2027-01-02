<?php

/**
 * Puts times into and takes them out of the rotation plan of a title.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Library\RotationPlan;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\RotationLevel;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\TonveilException;
use Forenkern\Http\Response;

use function Forenkern\t;

final class RotationController extends LibraryPages
{
    public function add(int $id, string $mid): Response
    {
        $server = $this->writable($id);
        $form = $this->rotationForm()->read($this->request);
        $from = (string)$form->get('from');
        $to = (string)$form->get('to');
        $level = RotationLevel::tryFrom((string)$form->get('level'));
        if (!$form->valid || $level === null || $to < $from) {
            return $this->redirect($this->titlePath($id, $mid), t('radio.rotation.error.dates'), 'error');
        }

        return $this->put($server, $mid, $from, $to, $level);
    }

    public function remove(int $id, string $mid): Response
    {
        $server = $this->writable($id);
        $from = max($this->request->input('from'), gmdate('Y-m-d'));
        $to = $this->request->input('to');
        if (!self::isDay($from) || !self::isDay($to) || $to < $from) {
            return $this->redirect($this->titlePath($id, $mid));
        }

        return $this->put($server, $mid, $from, $to, RotationLevel::Low);
    }

    /** The plan is read anew before every change. */
    private function put(Server $server, string $mid, string $from, string $to, RotationLevel $level): Response
    {
        $path = $this->titlePath($server->id, $mid);
        try {
            $media = $this->api($server)->find($mid);
            if ($media->type !== 'music' || $media->state === 'removed') {
                return $this->redirect($path, t('radio.library.error.conflict'), 'error');
            }
            $api = $this->rotationApi($server);
            $segments = new RotationPlan($api->of($media->id)->ranges)->segments($from, $to, $level);
            if ($segments === null) {
                return $this->redirect($path, t('radio.rotation.error.large'), 'error');
            }
            $api->replace($media->id, $from, $segments);
        } catch (TonveilException $e) {
            return $this->redirect($path, $this->failed($server, $e), 'error');
        }
        $this->logTitle('rotation', $server, $media);

        return $this->redirect($path, t('saved'));
    }

    private static function isDay(string $day): bool
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)\z/', $day, $parts) === 1 && checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
    }
}
