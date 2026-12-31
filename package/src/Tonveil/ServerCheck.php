<?php

/**
 * Asks a server and stores what it says.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

use Forenkern\Security\Crypto;

final readonly class ServerCheck
{
    public const string MINIMUM_VERSION = '0.9.5';

    /** Longest pause which a server can ask for. */
    private const int MAX_WAIT = 3600;

    public function __construct(private Servers $servers, private Crypto $crypto, private Transport $transport) {}

    public static function supports(string $version): bool
    {
        return $version === 'dev'
            || (preg_match('/^v?(\d+\.\d+\.\d+)/', $version, $parts) === 1 && version_compare($parts[1], self::MINIMUM_VERSION, '>='));
    }

    public function run(Server $server, int $now): void
    {
        $key = $this->crypto->decrypt($server->apiKey);
        if ($key === null) {
            $this->failed($server, $now, new TonveilException(TonveilError::Key));

            return;
        }

        try {
            $trust = $server->trust;
            $certificate = $server->certificate;
            if ($trust === Trust::None) {
                $probe = new CertificateProbe($this->transport)->probe($server->address());
                if (!$probe->public) {
                    $this->servers->record($server, ['pending_certificate' => $probe->certificate->pem, 'error' => '', 'checked_at' => $now]);

                    return;
                }
                $trust = Trust::Public;
                $certificate = $probe->certificate->pem;
            }

            $pin = null;
            if ($trust === Trust::Pinned) {
                $pin = Certificate::fromPem($certificate)->pin ?? throw new TonveilException(TonveilError::Certificate);
            }
            $client = new Client($this->transport, $server->address(), $pin, $key);
            $api = new SystemApi($client);
            $api->health();
            $identity = $api->me();

            $this->servers->record($server, [
                'trust' => $trust->value,
                // A renewed certificate with the same key passes the pin, show the current one.
                'certificate' => Certificate::fromPem($client->certificate)->pem ?? $certificate,
                'pending_certificate' => null,
                'version' => mb_substr($identity->version, 0, 30),
                'role' => mb_substr($identity->role, 0, 20),
                'permissions' => implode(',', $identity->permissions),
                'all_streams' => (int)$identity->allStreams,
                'stream_ids' => implode(',', $identity->streamIds),
                'env_key' => (int)$identity->envKey,
                'error' => self::supports($identity->version) ? '' : TonveilError::Version->value,
                'failures' => 0,
                'checked_at' => $now,
                'next_check_at' => 0,
                'ok_at' => $now,
            ]);
        } catch (TonveilException $e) {
            $this->failed($server, $now, $e);
        }
    }

    public function due(int $now): void
    {
        foreach ($this->servers->due($now) as $server) {
            $this->run($server, $now);
        }
    }

    /**
     * Trusts the certificate which was shown for confirmation. False if the server presents
     * another one by now, that one then waits for confirmation.
     *
     * @throws TonveilException if the server cannot be reached
     */
    public function confirm(Server $server, string $fingerprint, int $now): bool
    {
        $probe = new CertificateProbe($this->transport)->probe($server->address());
        if (!hash_equals($probe->certificate->fingerprint, $fingerprint)) {
            $this->servers->record($server, ['pending_certificate' => $probe->certificate->pem, 'checked_at' => $now]);

            return false;
        }
        $this->servers->save($server->id, [
            'trust' => ($probe->public ? Trust::Public : Trust::Pinned)->value,
            'certificate' => $probe->certificate->pem,
            'pending_certificate' => null,
            'error' => '',
            'next_check_at' => 0,
        ]);
        $confirmed = $this->servers->find($server->id);
        if ($confirmed !== null) {
            $this->run($confirmed, $now);
        }

        return true;
    }

    private function failed(Server $server, int $now, TonveilException $e): void
    {
        $data = [
            'error' => $e->error->value,
            'failures' => $server->failures + 1,
            'checked_at' => $now,
            'next_check_at' => $e->error === TonveilError::RateLimited ? $now + min($e->retryAfter ?? 600, self::MAX_WAIT) : 0,
        ];
        if ($e->error === TonveilError::Certificate && $server->trust !== Trust::None) {
            try {
                $probe = new CertificateProbe($this->transport)->probe($server->address());
                // A trusted certificate which failed only once needs no confirmation.
                if ($server->trust === Trust::Pinned || !$probe->public) {
                    $data['pending_certificate'] = $probe->certificate->pem;
                }
            } catch (TonveilException) {
                // The error above stays.
            }
        }
        $this->servers->record($server, $data);
    }
}
