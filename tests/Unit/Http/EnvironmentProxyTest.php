<?php

declare(strict_types=1);

namespace Qoliber\Trident\Tests\Unit\Http;

use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;
use Qoliber\Trident\Http\TransportFactory;

/**
 * Admin traffic never goes through an environment proxy, checked on the real
 * stack (Guzzle and libcurl): every proxy variable points at a listener that
 * records what reaches it, and the request must reach the target directly.
 * A proxy would resolve the target itself, defeating the guard and the pinned
 * address, and on http:// it would receive the bearer token.
 *
 * Getting there must not raise a Guzzle deprecation: from 7.11 Guzzle
 * deprecates raw proxy options in `curl` (CURLOPT_NOPROXY, which this
 * transport used before), and Guzzle 8 rejects them.
 */
final class EnvironmentProxyTest extends TestCase
{
    private const PROXY_VARIABLES = ['http_proxy', 'HTTP_PROXY', 'https_proxy', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY', 'no_proxy', 'NO_PROXY'];

    private string $directory = '';

    /** @var list<resource> */
    private array $servers = [];

    protected function setUp(): void
    {
        if (!\extension_loaded('curl')) {
            self::markTestSkipped('The default transport needs ext-curl');
        }
        $this->directory = sys_get_temp_dir() . '/trident-env-proxy-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->directory));
    }

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        if ($this->directory !== '' && is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testEnvironmentProxiesNeverReceiveAdminRequests(): void
    {
        $target = $this->server('target');
        $trap = $this->server('trap');

        $previous = [];
        foreach (self::PROXY_VARIABLES as $name) {
            $previous[$name] = getenv($name);
            putenv(str_contains(strtolower($name), 'no_') ? $name . '=' : sprintf('%s=http://127.0.0.1:%d', $name, $trap));
        }
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            if (str_contains($message, 'guzzlehttp/')) {
                $deprecations[] = $message;
            }

            return true;
        }, \E_USER_DEPRECATED | \E_DEPRECATED);
        try {
            $client = (new TransportFactory(5.0, 2.0))->client();
            $response = $client->sendRequest(new Request('GET', sprintf('http://127.0.0.1:%d/admin/status', $target)));
        } finally {
            restore_error_handler();
            foreach ($previous as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('target', (string) $response->getBody(), 'the target answered');
        self::assertFileExists($this->directory . '/target.hit');
        self::assertFileDoesNotExist($this->directory . '/trap.hit', 'an environment proxy received an admin request');
        self::assertSame([], $deprecations, 'Guzzle deprecations raised on the way');
    }

    /** Start `php -S` on a free loopback port; it records each request it serves in <name>.hit. */
    private function server(string $name): int
    {
        $router = $this->directory . '/' . $name . '.php';
        file_put_contents($router, sprintf(
            '<?php file_put_contents(%s, $_SERVER["REQUEST_URI"] . "\n", FILE_APPEND); echo %s;',
            var_export($this->directory . '/' . $name . '.hit', true),
            var_export($name, true),
        ));

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($probe);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($server);
        $this->servers[] = $server;

        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.2);
            if ($socket !== false) {
                fclose($socket);

                return $port;
            }
            usleep(50000);
        }
        self::fail(sprintf('php -S for %s did not start on port %d', $name, $port));
    }
}
