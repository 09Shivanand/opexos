<?php

namespace Tests\Unit\Files;

use App\Modules\Files\Services\ClamAvScanner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Talks the real clamd INSTREAM protocol to a stand-in daemon: length-prefixed chunks,
 * a zero-length terminator, one reply line. Fails closed when the daemon is unreachable.
 */
class ClamAvScannerTest extends TestCase
{
    /** @var resource|null */
    private $proc = null;

    private int $port = 0;

    private const FAKE_CLAMD = <<<'PHP'
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        fwrite(STDOUT, explode(':', stream_socket_get_name($server, false))[1]."\n");
        fflush(STDOUT);
        for ($n = 0; $n < 4; $n++) {
            $c = @stream_socket_accept($server, 10);
            if (! $c) { break; }
            $cmd = fread($c, 10);
            $body = '';
            while (true) {
                $len = unpack('N', fread($c, 4))[1];
                if ($len === 0) { break; }
                $chunk = '';
                while (strlen($chunk) < $len) { $chunk .= fread($c, $len - strlen($chunk)); }
                $body .= $chunk;
            }
            $reply = $cmd !== "zINSTREAM\0" ? 'UNKNOWN COMMAND'
                : (str_contains($body, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE') ? 'stream: Eicar-Signature FOUND' : 'stream: OK');
            fwrite($c, $reply."\0");
            fclose($c);
        }
        PHP;

    protected function setUp(): void
    {
        $this->proc = proc_open([PHP_BINARY, '-r', self::FAKE_CLAMD], [1 => ['pipe', 'w']], $pipes);
        $this->port = (int) trim((string) fgets($pipes[1]));
    }

    protected function tearDown(): void
    {
        if ($this->proc) {
            proc_terminate($this->proc);
            proc_close($this->proc);
        }
    }

    private function file(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_clean_file_passes_and_large_files_stream_in_chunks(): void
    {
        $scanner = new ClamAvScanner('127.0.0.1', $this->port);
        $this->assertNull($scanner->scan($this->file(str_repeat("batch,duration\n", 5000))));
    }

    public function test_infected_file_reports_the_signature(): void
    {
        $eicar = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';
        $this->assertSame('Eicar-Signature', (new ClamAvScanner('127.0.0.1', $this->port))->scan($this->file($eicar)));
    }

    public function test_unreachable_scanner_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);
        (new ClamAvScanner('127.0.0.1', 1))->scan($this->file('x'));
    }
}
