<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Http\Client\Curl\Utils;

/**
 * HTTP/1.1 server on 127.0.0.1 that accepts many connections, answers each
 * request after a delay, and records how many connections it accepted.
 */
final class ConcurrentServerFixture
{
    /** @var resource|null */
    private $process;

    /** @var array<int, resource> */
    private readonly array $pipes;

    /**
     * @param array<int, resource> $pipes
     */
    private function __construct(
        private readonly string $dir,
        private readonly string $portFile,
        private readonly string $countFile,
        private readonly string $scriptFile,
        mixed $process,
        array $pipes,
        private readonly int $port
    ) {
        $this->process = $process;
        $this->pipes = $pipes;
    }

    public static function start(float $responseDelay = 0.3): self
    {
        $dir = \sys_get_temp_dir()
            . '/smithy-curl-concurrent-' . \bin2hex(\random_bytes(6));
        if (!\mkdir($dir) && !\is_dir($dir)) {
            throw new \RuntimeException('Unable to create test server dir.');
        }

        $scriptFile = $dir . '/server.php';
        $portFile = $dir . '/port';
        $countFile = $dir . '/count';
        \file_put_contents($scriptFile, self::serverScript());

        $process = \proc_open(
            [
                PHP_BINARY,
                $scriptFile,
                $portFile,
                $countFile,
                (string) (int) ($responseDelay * 1000000)
            ],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!\is_resource($process)) {
            throw new \RuntimeException('Unable to start test server.');
        }
        \fclose($pipes[0]);

        $port = LocalServerFixture::waitForPort(
            $portFile,
            $countFile,
            $process,
            $pipes
        );

        return new self(
            $dir,
            $portFile,
            $countFile,
            $scriptFile,
            $process,
            $pipes,
            $port
        );
    }

    public function endpoint(): string
    {
        return "http://127.0.0.1:{$this->port}";
    }

    public function connectionCount(): int
    {
        $count = \is_file($this->countFile)
            ? \file_get_contents($this->countFile)
            : '0';

        return (int) $count;
    }

    public function stop(): void
    {
        if ($this->process !== null) {
            if (\proc_get_status($this->process)['running']) {
                \proc_terminate($this->process);
            }
            \proc_close($this->process);
            $this->process = null;
        }

        foreach ($this->pipes as $pipe) {
            if (\is_resource($pipe)) {
                \fclose($pipe);
            }
        }

        foreach ([$this->portFile, $this->countFile, $this->scriptFile] as $file) {
            if (\file_exists($file)) {
                \unlink($file);
            }
        }

        if (\is_dir($this->dir)) {
            \rmdir($this->dir);
        }
    }

    private static function serverScript(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

$portFile = $argv[1];
$countFile = $argv[2];
$delay = (int) $argv[3] / 1000000;

$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($server === false) {
    exit(1);
}
$address = stream_socket_get_name($server, false);
file_put_contents($portFile, (string) (int) substr(strrchr($address, ':'), 1));

$count = 0;
$conns = [];
$buffers = [];
$due = [];
$deadline = microtime(true) + 30;

while (microtime(true) < $deadline) {
    $read = array_merge([$server], $conns);
    $write = null;
    $except = null;
    if (@stream_select($read, $write, $except, 0, 10000) > 0) {
        foreach ($read as $stream) {
            if ($stream === $server) {
                $conn = stream_socket_accept($server, 0);
                if ($conn !== false) {
                    $count++;
                    file_put_contents($countFile, (string) $count);
                    $conns[(int) $conn] = $conn;
                    $buffers[(int) $conn] = '';
                }
                continue;
            }
            $id = (int) $stream;
            $chunk = fread($stream, 8192);
            if ($chunk === false || ($chunk === '' && feof($stream))) {
                fclose($stream);
                unset($conns[$id], $buffers[$id], $due[$id]);
                continue;
            }
            $buffers[$id] .= $chunk;
            if (str_contains($buffers[$id], "\r\n\r\n")) {
                $buffers[$id] = '';
                $due[$id] = microtime(true) + $delay;
            }
        }
    }
    foreach ($due as $id => $at) {
        if (microtime(true) >= $at) {
            fwrite($conns[$id], "HTTP/1.1 200 OK\r\nContent-Length: 2\r\n\r\nOK");
            unset($due[$id]);
        }
    }
}
PHP;
    }
}
