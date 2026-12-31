<?php

/**
 * The crew area.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller;

use Daries\Radio\Crew\CrewAccess;
use Daries\Radio\Crew\LiveAction;
use Daries\Radio\Crew\LiveBoard;
use Daries\Radio\Crew\LiveCommand;
use Daries\Radio\Crew\LiveControl;
use Daries\Radio\Crew\LiveOutcome;
use Daries\Radio\Crew\LivePayload;
use Daries\Radio\Crew\LiveResult;
use Daries\Radio\Site\RadioPage;
use Daries\Radio\Station\Station;
use Daries\Radio\Status\PlayTimes;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\Transport;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;

use function Forenkern\t;

final class CrewController extends Controller
{
    /** A note for the next page, which is neither success nor error. */
    private const string NOTE = 'daries.radio-system.crew.note';

    /** What the streams are doing. */
    public function index(): Response
    {
        if (!CrewAccess::mayView($this->app->user)) {
            throw new HttpException(403);
        }
        RadioPage::of($this->app)->showCrew();
        $note = $this->app->session->get(self::NOTE);
        if ($note !== null) {
            $this->app->session->set(self::NOTE, null);
        }
        $blocks = [];
        foreach (LiveCommand::BLOCKS as $seconds) {
            $blocks[$seconds] = t(\sprintf('radio.crew.block.%d', $seconds));
        }

        return $this->view('daries.radio-system::crew', [
            'cards' => $this->cards(),
            'control' => CrewAccess::mayControl($this->app->user),
            'blocks' => $blocks,
            'block' => LiveCommand::DEFAULT_BLOCK,
            'note' => is_string($note) ? t($note) : '',
        ]);
    }

    public function skip(int $id): Response
    {
        return $this->act($id, LiveAction::Skip);
    }

    public function onAir(int $id): Response
    {
        return $this->act($id, LiveAction::OnAir);
    }

    public function disconnect(int $id): Response
    {
        return $this->act($id, LiveAction::Disconnect);
    }

    /**
     * The same as JSON. The route has no right of its own: a lost session gets a status
     * instead of the way to the login.
     */
    public function live(): Response
    {
        $user = $this->app->user;
        $response = CrewAccess::mayView($user)
            ? Response::json(['cards' => $this->cards()])
            : Response::json(['error' => 'no access'], $user->isGuest ? 401 : 403);
        $response->headers += ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];

        return $response;
    }

    /** @return list<array<string, mixed>> */
    private function cards(): array
    {
        $now = time();
        $next = (bool)$this->app->settings->get(LivePayload::NEXT_TITLE) && CrewAccess::mayView($this->app->user);
        $payload = new LivePayload(
            t(...),
            new PlayTimes($this->app->timezone, $now)->clock(...),
            CrewAccess::mayControl($this->app->user),
            $next,
        );

        return array_map($payload->card(...), LiveBoard::of($this->app)->read($now, $next));
    }

    private function act(int $id, LiveAction $action): Response
    {
        if (!CrewAccess::mayControl($this->app->user)) {
            throw new HttpException(403);
        }
        $station = $this->found(LiveBoard::of($this->app)->find($id));
        $command = LiveCommand::read($action, $this->request->input(...));
        if ($command === null) {
            return $this->redirect('radio/crew', t('radio.crew.error.validation_failed'), 'error');
        }
        if (!$this->app->throttle->allow('daries.radio-system.live', 20, 60)) {
            return $this->redirect('radio/crew', t('radio.crew.slow'), 'error');
        }
        $control = new LiveControl(new Servers($this->app->db), new Clients($this->app->crypto, new Transport()));
        $outcome = $control->run($station, $command, time());
        // Also with an open outcome: only the log of the website knows who it was.
        if ($outcome->result === LiveResult::Done || $outcome->result === LiveResult::Unknown) {
            $this->app->adminLog->add(\sprintf('radio.live.%s', $action->value), $this->subject($station, $command, $outcome));
        }
        if ($outcome->result === LiveResult::Moot) {
            $this->app->session->set(self::NOTE, $outcome->message);

            return $this->redirect('radio/crew');
        }

        return $outcome->result === LiveResult::Done
            ? $this->redirect('radio/crew', t(\sprintf('radio.crew.done.%s', $action->value)))
            : $this->redirect('radio/crew', t($outcome->message), 'error');
    }

    private function subject(Station $station, LiveCommand $command, LiveOutcome $outcome): string
    {
        $parts = [$station->title];
        if ($outcome->djName !== '') {
            $parts[] = $outcome->djName;
        }
        if ($command->action === LiveAction::Disconnect) {
            $parts[] = t(\sprintf('radio.crew.block.%d', $command->block));
        }

        if ($outcome->result === LiveResult::Unknown) {
            $parts[] = t('radio.crew.log_unknown');
        }

        return implode(' · ', $parts);
    }
}
