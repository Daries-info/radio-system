<?php

/**
 * Tests of the certificate check on first contact.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\Certificate;
use Daries\Radio\Tonveil\CertificateProbe;
use Daries\Radio\Tonveil\Transport;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('curl')]
final class CertificateProbeTest extends TestCase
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
        $probe = new CertificateProbe(new Transport(self::$certificate->certificateFile))->probe(self::$fake->address);

        self::assertTrue($probe->public);
        self::assertFalse(self::$fake->keySent());
    }

    public function testASelfSignedCertificate(): void
    {
        $probe = new CertificateProbe(new Transport())->probe(self::$fake->address);

        self::assertFalse($probe->public);
        self::assertSame(openssl_x509_fingerprint(self::$certificate->pem, 'sha256'), $probe->certificate->fingerprint);
        self::assertSame('Tonveil (self-signed)', $probe->certificate->subject);
        self::assertFalse(self::$fake->keySent());
    }

    public function testTheDataOfACertificate(): void
    {
        $certificate = Certificate::fromPem(self::$certificate->pem);

        self::assertNotNull($certificate);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $certificate->fingerprint);
        self::assertStringStartsWith('sha256//', $certificate->pin);
        self::assertFalse($certificate->expired(time()));
        self::assertTrue($certificate->expired(time() + 3 * 86400));
        self::assertNull(Certificate::fromPem('nonsense'));
    }
}
