<?php

/**
 * Tests of the Tonveil client against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use CurlHandle;
use Daries\Radio\Tonveil\Client;
use Daries\Radio\Tonveil\ServerAddress;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('curl')]
final class ClientTest extends TestCase
{
    private static TestCertificate $certificate;
    private static FakeTonveil $fake;

    public static function setUpBeforeClass(): void
    {
        self::$certificate = new TestCertificate();
        self::$fake = new FakeTonveil(self::$certificate);
    }

    public static function tearDownAfterClass(): void
    {
        self::$fake->stop();
        self::$certificate->remove();
    }

    public function testATrustedCertificate(): void
    {
        $client = new Client(new Transport(self::$certificate->certificateFile), self::$fake->address, key: 'ok');

        self::assertSame('manager', $client->get('/me')['role']);
        self::assertSame(
            openssl_x509_fingerprint(self::$certificate->pem, 'sha256'),
            openssl_x509_fingerprint($client->certificate, 'sha256'),
        );
    }

    public function testAnUntrustedCertificateGetsNoRequest(): void
    {
        $fake = new FakeTonveil(self::$certificate);
        try {
            self::assertSame(TonveilError::Certificate, $this->error(new Client(new Transport(), $fake->address, key: 'ok')));
            self::assertSame([], $fake->requests());
        } finally {
            $fake->stop();
        }
    }

    public function testThePinnedKeyIsAccepted(): void
    {
        $client = new Client(new Transport(), self::$fake->address, $this->pin(self::$certificate), 'ok');

        self::assertSame('website', $client->get('/me')['name']);
    }

    public function testAnotherPinGetsNoRequest(): void
    {
        $other = new TestCertificate();
        $fake = new FakeTonveil(self::$certificate);
        try {
            self::assertSame(TonveilError::Certificate, $this->error(new Client(new Transport(), $fake->address, $this->pin($other), 'ok')));
            self::assertSame([], $fake->requests());
        } finally {
            $fake->stop();
            $other->remove();
        }
    }

    public function testARefusedOptionStopsTheRequest(): void
    {
        $fake = new FakeTonveil(self::$certificate);
        $refuse = static fn(CurlHandle $handle, int $option, mixed $value): bool => $option !== CURLOPT_PINNEDPUBLICKEY && curl_setopt($handle, $option, $value);
        try {
            $client = new Client(new Transport(setOption: $refuse), $fake->address, $this->pin(self::$certificate), 'ok');

            self::assertSame(TonveilError::Unsupported, $this->error($client));
            self::assertSame([], $fake->requests());
        } finally {
            $fake->stop();
        }
    }

    public function testNoKeyWithoutNeed(): void
    {
        $fake = new FakeTonveil(self::$certificate);
        try {
            new Client(new Transport(), $fake->address, $this->pin(self::$certificate), 'ok')->get('/health', authenticate: false);

            self::assertFalse($fake->keySent());
        } finally {
            $fake->stop();
        }
    }

    #[DataProvider('answers')]
    public function testAnswers(string $key, TonveilError $error): void
    {
        self::assertSame($error, $this->error(new Client(new Transport(seconds: 1), self::$fake->address, $this->pin(self::$certificate), $key)));
    }

    /** @return iterable<array{string, TonveilError}> */
    public static function answers(): iterable
    {
        yield ['wrong', TonveilError::Unauthorized];
        yield ['forbidden', TonveilError::Forbidden];
        yield ['rate', TonveilError::RateLimited];
        yield ['unavailable', TonveilError::Unavailable];
        yield ['html', TonveilError::Answer];
        yield ['big', TonveilError::Answer];
        yield ['redirect', TonveilError::Answer];
        yield ['silent', TonveilError::Unreachable];
    }

    public function testTheWaitingTimeIsKept(): void
    {
        try {
            new Client(new Transport(), self::$fake->address, $this->pin(self::$certificate), 'rate')->get('/me');
            self::fail('No exception');
        } catch (TonveilException $e) {
            self::assertSame(120, $e->retryAfter);
            self::assertSame('rate_limited', $e->apiCode);
        }
    }

    public function testNothingListens(): void
    {
        self::assertSame(TonveilError::Unreachable, $this->error(new Client(new Transport(), new ServerAddress('127.0.0.1', 1), key: 'ok')));
    }

    private function error(Client $client): ?TonveilError
    {
        try {
            $client->get('/me');
        } catch (TonveilException $e) {
            return $e->error;
        }

        return null;
    }

    private function pin(TestCertificate $certificate): string
    {
        $key = openssl_pkey_get_public($certificate->pem);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        $der = base64_decode((string)preg_replace("~-----[^-]+-----|\\s~", '', (string)($details['key'] ?? '')), true);

        return \sprintf('sha256//%s', base64_encode(hash('sha256', (string)$der, true)));
    }
}
