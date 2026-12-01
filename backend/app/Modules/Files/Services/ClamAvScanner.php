<?php

namespace App\Modules\Files\Services;

use RuntimeException;

/**
 * Scans a file with clamd using the INSTREAM protocol over TCP.
 * Fails closed: if clamd cannot be reached the upload is rejected.
 */
final class ClamAvScanner implements VirusScanner
{
    public function __construct(private readonly string $host, private readonly int $port) {}

    public function scan(string $absolutePath): ?string
    {
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, 5);
        if ($socket === false) {
            throw new RuntimeException("Virus scanner unavailable: {$errstr}");
        }

        try {
            fwrite($socket, "zINSTREAM\0");
            $handle = fopen($absolutePath, 'rb');
            while (! feof($handle)) {
                $chunk = fread($handle, 8192);
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }
            fclose($handle);
            fwrite($socket, pack('N', 0));
            $reply = trim((string) fgets($socket), "\0\r\n ");
        } finally {
            fclose($socket);
        }

        if (str_ends_with($reply, 'OK')) {
            return null;
        }
        if (preg_match('/: (.+) FOUND$/', $reply, $m)) {
            return $m[1];
        }

        throw new RuntimeException("Unexpected virus scanner reply: {$reply}");
    }
}
