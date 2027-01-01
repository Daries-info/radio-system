<?php

/**
 * Takes files for the library part by part and tells how far they are.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Library\Upload;
use Daries\Radio\Library\UploadIntake;
use Daries\Radio\Library\UploadLimits;
use Daries\Radio\Library\UploadRun;
use Daries\Radio\Library\Uploads;
use Daries\Radio\Library\UploadState;
use Daries\Radio\Library\UploadStore;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\TonveilException;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;

use function Forenkern\t;

final class UploadController extends LibraryPages
{
    private Uploads $uploads { get => new Uploads($this->app->db); }

    private UploadStore $store { get => UploadStore::of($this->app->root); }

    private UploadIntake $intake { get => new UploadIntake($this->uploads, $this->store); }

    public function page(int $id): Response
    {
        $server = $this->writable($id);

        return $this->view('daries.radio-system::admin/library-upload', [
            'server' => $server,
            'list' => $this->path($server->id),
            'path' => $this->path($server->id),
            'available' => $this->available,
            'types' => Media::TYPES,
            'formats' => UploadLimits::extensions(),
            'rows' => $this->rows($server),
        ]);
    }

    /** Starts the upload of one file, or tells where to go on with it. With a title its file is replaced. */
    public function start(int $id): Response
    {
        $server = $this->managed($id);
        $problem = LibraryAccess::problem($server);
        if ($problem !== null) {
            return $this->refused(t(\sprintf('radio.server.hint.%s', $problem)));
        }
        if (!$this->available) {
            return $this->refused(t('radio.upload.no_cron'));
        }
        if (!$this->app->throttle->allow('daries.radio-system.upload', 500, 600)) {
            return $this->refused(t('radio.upload.error.too_many'), 429);
        }
        $type = $this->request->input('type');
        $media = $this->request->input('media');
        if ($media !== '') {
            try {
                $title = $this->api($server)->find($media);
            } catch (TonveilException $e) {
                return $this->refused(t($e->apiCode === 'not_found' ? 'radio.upload.error.not_found' : 'radio.upload.error.unreachable'));
            }
            if ($title->state === 'removed') {
                return $this->refused(t('radio.upload.error.conflict'));
            }
            $media = $title->id;
            $type = $title->type;
        }
        $size = $this->request->input('size');
        $upload = $this->intake->start(
            $server,
            $this->app->user->id,
            $this->request->input('name'),
            ctype_digit($size) ? (int)$size : 0,
            $type,
            $media,
            $this->limit($server),
        );
        if (is_string($upload)) {
            return $this->refused(t($upload));
        }

        // A file which arrived completely, but was not queued.
        $this->queue($server, $upload);

        return Response::json([
            'token' => $upload->token,
            'position' => $this->store->size($upload->token),
            'part' => UploadLimits::partSize((string)ini_get('upload_max_filesize'), (string)ini_get('post_max_size')),
        ]);
    }

    public function position(int $id, string $token): Response
    {
        $upload = $this->own($this->managed($id), $token);

        // The file of a complete upload may be gone already.
        return Response::json(['position' => $upload->state === UploadState::Receiving ? $this->store->size($upload->token) : $upload->size]);
    }

    /** Takes one part; the last one queues the file for the job. */
    public function part(int $id, string $token): Response
    {
        $server = $this->managed($id);
        $upload = $this->own($server, $token);
        $file = $this->request->file('chunk');
        // PHP drops the whole request body if it is over post_max_size.
        if ($file === null || $file['error'] === UPLOAD_ERR_INI_SIZE) {
            return $this->refused(t('radio.upload.error.part'), 413);
        }
        $offset = $this->request->input('offset');
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || !ctype_digit($offset)) {
            return $this->refused(t('radio.upload.error.part'));
        }
        $position = $this->intake->append($upload, (int)$offset, $file['tmp_name']);
        if ($position === $upload->size) {
            $this->queue($server, $upload);
        }

        return Response::json(['position' => $position]);
    }

    /** The list under the form, kept up to date by the script. */
    public function state(int $id): Response
    {
        $server = $this->managed($id);
        $media = $this->request->query('media');
        $rows = $this->rows($server, $media);

        return Response::json([
            'html' => $this->app->view->partial('daries.radio-system::admin/upload-list', [
                'rows' => $rows, 'path' => $this->path($server->id), 'media' => $media,
            ]),
            'busy' => array_any($rows, static fn(array $row): bool => in_array($row['upload']->state, [UploadState::Queued, UploadState::Sending], true)),
        ]);
    }

    public function retry(int $id, string $upload): Response
    {
        $server = $this->managed($id);
        if (!$this->intake->retry($this->of($server, $upload))) {
            return $this->redirect($this->back($server), t('radio.upload.error.no_retry'), 'error');
        }
        $this->app->jobs->add(UploadRun::JOB, key: 'upload');

        return $this->redirect($this->back($server), t('radio.upload.queued_again'));
    }

    public function cancel(int $id, string $upload): Response
    {
        $server = $this->managed($id);

        return $this->intake->discard($this->of($server, $upload))
            ? $this->redirect($this->back($server), t('radio.upload.removed'))
            : $this->redirect($this->back($server), t('radio.upload.error.sending'), 'error');
    }

    /** Queues the upload if its file is complete, and only once. */
    private function queue(Server $server, Upload $upload): void
    {
        if ($upload->state === UploadState::Receiving && $this->intake->finish($upload)) {
            $this->app->jobs->add(UploadRun::JOB, key: 'upload');
            // Here, as in the job it would not be known who did it.
            $this->log($upload->replaces() ? 'replace' : 'upload', $server, $upload);
        }
    }

    /**
     * @param string $media only the uploads which replace the file of this title, all if empty
     * @return list<array{upload: Upload, percent: int, file: bool}>
     */
    private function rows(Server $server, string $media = ''): array
    {
        $uploads = $this->uploads->ofServer($server->id);
        if ($media !== '') {
            $uploads = array_values(array_filter($uploads, static fn(Upload $upload): bool => $upload->mediaId === $media));
        }

        return array_map(function (Upload $upload): array {
            $size = $this->store->size($upload->token);

            return ['upload' => $upload, 'percent' => (int)floor($size * 100 / max(1, $upload->size)), 'file' => $size === $upload->size];
        }, $uploads);
    }

    /** Largest file in bytes: the setting, and the limit of Tonveil if the key may see it. */
    private function limit(Server $server): int
    {
        $mb = max(1, min(UploadLimits::MAX_MB, (int)$this->app->settings->get(UploadLimits::SETTING)));
        if ($server->has('settings:read')) {
            try {
                $mb = min($mb, $this->api($server)->maxUploadMb() ?? $mb);
            } catch (TonveilException) {
                // Tonveil checks its limit itself.
            }
        }

        return $mb * 1_048_576;
    }

    private function of(Server $server, string $id): Upload
    {
        $upload = ctype_digit($id) ? $this->uploads->find((int)$id) : null;

        return $upload?->serverId === $server->id ? $upload : throw new HttpException(404);
    }

    /** Only who started an upload adds parts to it. */
    private function own(Server $server, string $token): Upload
    {
        $upload = $this->uploads->ofToken($token);

        return $upload !== null && $upload->serverId === $server->id && $upload->userId === $this->app->user->id
            ? $upload
            : throw new HttpException(404);
    }

    private function refused(string $message, int $status = 422): Response
    {
        return Response::json(['error' => $message], $status);
    }

    /** The page on which the list was used: a title or the upload. */
    private function back(Server $server): string
    {
        $media = $this->request->input('media');

        return Stream::isId($media) ? $this->titlePath($server->id, $media) : \sprintf('%s/upload', $this->path($server->id));
    }

    private function log(string $action, Server $server, Upload $upload): void
    {
        $this->app->adminLog->add(\sprintf('radio.library.%s', $action), \sprintf('%s · %s', $upload->name, $server->name));
    }
}
