<?php

namespace App\Support\Uploads;

/**
 * Talks the clamd INSTREAM protocol over a socket and never shells out: `zINSTREAM\0`, then the bytes as
 * chunks that each carry a 4-byte big-endian length, then a zero length. clamd answers `stream: OK` or
 * `stream: <name> FOUND`; anything else (including its size-limit ERROR) is "could not scan", not "clean".
 */
final class ClamdClient
{
    private const CHUNK = 65536;

    public function __construct(private readonly string $address, private readonly int $timeoutSeconds = 10) {}

    /** @return string|null the signature name when infected, null when clean */
    public function scan(string $bytes): ?string
    {
        if (! preg_match('#^(unix|tcp)://.+#', $this->address)) {
            throw new ScannerUnavailable('The ClamAV socket must start with unix:// or tcp://.');
        }
        $stream = @stream_socket_client($this->address, $code, $message, $this->timeoutSeconds);
        if ($stream === false) {
            throw new ScannerUnavailable("Cannot reach ClamAV ($code $message).");
        }

        try {
            return $this->scanOver($stream, $bytes);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  resource  $stream  an open connection to clamd
     * @return string|null the signature name when infected, null when clean
     */
    public function scanOver($stream, string $bytes): ?string
    {
        stream_set_timeout($stream, $this->timeoutSeconds);
        $this->write($stream, "zINSTREAM\0");
        foreach (str_split($bytes, self::CHUNK) as $chunk) {
            $this->write($stream, pack('N', strlen($chunk)).$chunk);
        }
        $this->write($stream, pack('N', 0));

        $reply = stream_get_line($stream, 4096, "\0");
        if ($reply === false || $reply === '') {
            throw new ScannerUnavailable('ClamAV did not answer in time.');
        }

        return self::parse($reply);
    }

    public static function parse(string $reply): ?string
    {
        $reply = trim($reply, "\0 \t\r\n");
        if ($reply === 'stream: OK') {
            return null;
        }
        if (preg_match('/^stream: (.+) FOUND$/', $reply, $m)) {
            return $m[1];
        }

        throw new ScannerUnavailable('ClamAV answered with an error.');
    }

    private function write($stream, string $data): void
    {
        while ($data !== '') {
            $written = @fwrite($stream, $data);
            if ($written === false || $written === 0) {
                throw new ScannerUnavailable('Connection to ClamAV was lost while sending.');
            }
            $data = substr($data, $written);
        }
    }
}
