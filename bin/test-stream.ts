/**
 * Endless test tone over HTTPS, to try the player with. Development only.
 *
 *   node bin/test-stream.ts <certificate> <key> <address> <port>
 *
 * /normal, /low and /high sound different, so that a change of quality can be heard.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { readFileSync } from 'node:fs';
import type { IncomingMessage, ServerResponse } from 'node:http';
import { createServer } from 'node:https';

export class ToneStream {
  static readonly rate = 22050;
  /** Sent at once, like the burst of a radio server: browsers wait for it before they start. */
  static readonly burstSeconds = 5;

  private readonly pitch: number;
  private position = 0;

  constructor(pitch: number) {
    this.pitch = pitch;
  }

  /** WAV header for 16 bit mono with a length which never ends in practice. */
  static header(): Buffer {
    const header = Buffer.alloc(44);
    header.write('RIFF', 0);
    header.writeUInt32LE(0x7fffffff, 4);
    header.write('WAVEfmt ', 8);
    header.writeUInt32LE(16, 16);
    header.writeUInt16LE(1, 20);
    header.writeUInt16LE(1, 22);
    header.writeUInt32LE(ToneStream.rate, 24);
    header.writeUInt32LE(ToneStream.rate * 2, 28);
    header.writeUInt16LE(2, 32);
    header.writeUInt16LE(16, 34);
    header.write('data', 36);
    header.writeUInt32LE(0x7fffffdb, 40);
    return header;
  }

  /** A quiet beep once a second. */
  next(seconds: number): Buffer {
    const samples = Math.round(ToneStream.rate * seconds);
    const data = Buffer.alloc(samples * 2);
    for (let i = 0; i < samples; i++, this.position++) {
      const on = this.position % ToneStream.rate < ToneStream.rate / 4;
      const wave = on ? Math.sin((2 * Math.PI * this.pitch * this.position) / ToneStream.rate) : 0;
      data.writeInt16LE(Math.round(wave * 3000), i * 2);
    }
    return data;
  }
}

export class ToneServer {
  private static readonly pitches: Record<string, number> = { '/normal': 440, '/low': 330, '/high': 550 };

  handle(request: IncomingMessage, response: ServerResponse): void {
    const pitch = ToneServer.pitches[request.url?.split('?')[0] ?? ''];
    if (pitch === undefined) {
      response.writeHead(404).end();
      return;
    }
    response.writeHead(200, { 'content-type': 'audio/wav', 'cache-control': 'no-store' });
    if (request.method === 'HEAD') {
      response.end();
      return;
    }
    const tone = new ToneStream(pitch);
    response.write(ToneStream.header());
    response.write(tone.next(ToneStream.burstSeconds));
    const timer = setInterval(() => response.write(tone.next(0.5)), 500);
    response.on('close', () => clearInterval(timer));
  }
}

if (import.meta.main) {
  const [certificate, key, address, port] = process.argv.slice(2);
  if (certificate === undefined || key === undefined || address === undefined || port === undefined) {
    console.error('Usage: node bin/test-stream.ts <certificate> <key> <address> <port>');
    process.exit(1);
  }
  const server = new ToneServer();
  createServer({ cert: readFileSync(certificate), key: readFileSync(key) }, (request, response) => server.handle(request, response))
    .listen(Number(port), address, () => console.log(`Test tone on https://${address}:${port}/normal`));
}
