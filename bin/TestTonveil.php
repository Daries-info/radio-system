<?php

/**
 * Access to the local test Tonveil for the development scripts, from the file named in
 * RADIO_TEST_TONVEIL. Development only, not part of the package.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

final readonly class TestTonveil
{
    private const string VARIABLE = 'RADIO_TEST_TONVEIL';

    private function __construct(
        public string $url,
        #[\SensitiveParameter]
        public string $key,
        /** The test stream, null if the file does not name one. */
        public ?string $stream,
    ) {}

    /**
     * Content of the file, or of standard input for "-". Empty without the variable. Read it
     * before the installation is booted: that gives up the rights of root.
     */
    public static function content(): string
    {
        $file = (string)getenv(self::VARIABLE);
        if ($file === '') {
            return '';
        }
        $content = $file === '-' ? stream_get_contents(STDIN) : @file_get_contents($file);

        return $content === false ? throw new RuntimeException(\sprintf('%s cannot be read.', self::VARIABLE)) : $content;
    }

    /** Null without content. The exception never shows any of it. */
    public static function parse(#[\SensitiveParameter] string $content): ?self
    {
        if ($content === '') {
            return null;
        }
        $data = json_decode($content, true);
        $url = is_array($data) ? ($data['url'] ?? null) : null;
        $keys = is_array($data) ? ($data['keys'] ?? null) : null;
        $key = is_array($keys) ? ($keys['manager'] ?? null) : null;

        $stream = is_array($data) && is_string($data['streamID'] ?? null) ? $data['streamID'] : null;

        return is_string($url) && is_string($key) ? new self($url, $key, $stream) : throw new RuntimeException('Unexpected credentials file of the test Tonveil.');
    }
}
