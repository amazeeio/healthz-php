<?php

use AmazeeIO\Health\Check\CheckRedis;
use AmazeeIO\Health\EnvironmentCollection;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AmazeeIO\Health\Check\CheckRedis
 */
class CheckRedisTest extends TestCase
{

    /** @test */
    public function it_should_apply_when_redis_host_and_redis_port_are_set()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => '6379',
        ]);

        $this->assertTrue($check->appliesInCurrentEnvironment());
        $this->assertEquals('6379', $this->getPort($check));
    }

    /** @test */
    public function it_should_apply_when_only_service_vars_are_set()
    {
        $check = $this->makeCheck([
          'REDIS_SERVICE_HOST' => '10.0.0.1',
          'REDIS_SERVICE_PORT' => '6379',
        ]);

        $this->assertTrue($check->appliesInCurrentEnvironment());
        $this->assertEquals('6379', $this->getPort($check));
    }

    /** @test */
    public function it_should_prefer_redis_port_over_redis_service_port()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => '6380',
          'REDIS_SERVICE_PORT' => '6379',
        ]);

        $this->assertEquals('6380', $this->getPort($check));
    }

    /** @test */
    public function it_should_ignore_a_non_numeric_redis_port()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => 'tcp://10.0.0.1:6379',
          'REDIS_SERVICE_PORT' => '6379',
        ]);

        $this->assertTrue($check->appliesInCurrentEnvironment());
        $this->assertEquals('6379', $this->getPort($check));
    }

    /** @test */
    public function it_should_not_apply_without_a_port()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
        ]);

        $this->assertFalse($check->appliesInCurrentEnvironment());
    }

    /** @test */
    public function it_should_not_apply_without_a_host()
    {
        $check = $this->makeCheck([
          'REDIS_PORT' => '6379',
        ]);

        $this->assertFalse($check->appliesInCurrentEnvironment());
    }

    /** @test */
    public function it_should_pick_up_redis_password_when_set()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => '6379',
          'REDIS_PASSWORD' => 'secret',
        ]);

        $this->assertTrue($check->appliesInCurrentEnvironment());
        $this->assertEquals('secret', $this->getProperty($check, 'redisPassword'));
    }

    /** @test */
    public function it_should_have_no_password_when_redis_password_is_not_set()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => '6379',
        ]);

        $this->assertNull($this->getProperty($check, 'redisPassword'));
    }

    /**
     * @test
     * @dataProvider invalidRedisPorts
     */
    public function it_should_fall_back_to_redis_service_port_when_redis_port_is_invalid($redisPort)
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => $redisPort,
          'REDIS_SERVICE_PORT' => '6379',
        ]);

        $this->assertTrue($check->appliesInCurrentEnvironment());
        $this->assertEquals('6379', $this->getPort($check));
    }

    /**
     * @test
     * @dataProvider paddedRedisPorts
     */
    public function it_should_normalise_a_valid_redis_port_with_surrounding_whitespace_or_a_sign($redisPort)
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => $redisPort,
          'REDIS_SERVICE_PORT' => '6380',
        ]);

        $this->assertSame(6379, $this->getPort($check));
        $this->assertSame(6379, $this->getConnectionParameters($check)['port']);
    }

    public function paddedRedisPorts()
    {
        return [
          'leading space' => [' 6379'],
          'trailing newline' => ["6379\n"],
          'plus sign' => ['+6379'],
        ];
    }

    public function invalidRedisPorts()
    {
        return [
          'zero' => ['0'],
          'negative' => ['-1'],
          'too large' => ['65536'],
          'decimal' => ['6379.5'],
          'exponent' => ['1e3'],
          'empty' => [''],
        ];
    }

    /** @test */
    public function it_should_send_a_password_of_zero()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => '6379',
          'REDIS_PASSWORD' => '0',
        ]);

        $parameters = $this->getConnectionParameters($check);
        $this->assertArrayHasKey('password', $parameters);
        $this->assertSame('0', $parameters['password']);
    }

    /** @test */
    public function it_should_not_send_an_empty_password()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => '6379',
          'REDIS_PASSWORD' => '',
        ]);

        $this->assertArrayNotHasKey('password', $this->getConnectionParameters($check));
    }

    /** @test */
    public function it_should_not_send_a_password_when_redis_password_is_not_set()
    {
        $check = $this->makeCheck([
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => '6379',
        ]);

        $this->assertArrayNotHasKey('password', $this->getConnectionParameters($check));
    }

    /**
     * @test
     * @dataProvider redisSchemes
     */
    public function it_should_use_the_scheme_from_redis_scheme($redisScheme, $expected)
    {
        $env = [
          'REDIS_HOST' => 'redis',
          'REDIS_PORT' => '6379',
        ];
        if ($redisScheme !== null) {
            $env['REDIS_SCHEME'] = $redisScheme;
        }

        $parameters = $this->getConnectionParameters($this->makeCheck($env));
        $this->assertSame($expected, $parameters['scheme']);
    }

    public function redisSchemes()
    {
        return [
          'not set' => [null, 'tcp'],
          'tcp' => ['tcp', 'tcp'],
          'tls' => ['tls', 'tls'],
          'tls uppercase' => ['TLS', 'tls'],
          'rediss' => ['rediss', 'tls'],
          'empty' => ['', 'tcp'],
          'redis' => ['redis', 'tcp'],
          'unknown, no password' => ['bogus', 'tcp'],
        ];
    }

    /** @test */
    public function it_should_fail_without_connecting_when_redis_scheme_is_unknown_and_a_password_is_set()
    {
        // Use a listening socket so that a connection attempt would succeed.
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT);

        $check = $this->makeCheck([
          'REDIS_HOST' => '127.0.0.1',
          'REDIS_PORT' => (string) $port,
          'REDIS_PASSWORD' => 'secret',
          'REDIS_SCHEME' => 'tsl',
        ]);

        $this->assertTrue($check->appliesInCurrentEnvironment());
        $this->assertFalse($check->result());

        stream_set_blocking($server, false);
        $this->assertFalse(@stream_socket_accept($server, 0), 'The check should not have connected');
        fclose($server);
    }

    /** @test */
    public function it_should_not_raise_a_warning_when_a_tls_handshake_fails()
    {
        if (!function_exists('pcntl_fork') || !extension_loaded('openssl')) {
            $this->markTestSkipped('Requires the pcntl and openssl extensions.');
        }

        // A plain TCP server that checks it received a TLS handshake, then
        // replies with non-TLS data so the handshake fails.
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT);
        $pid = pcntl_fork();
        if ($pid === -1) {
            $this->markTestSkipped('Could not fork.');
        }
        if ($pid === 0) {
            $exitCode = 1;
            $conn = @stream_socket_accept($server, 5);
            if ($conn) {
                stream_set_timeout($conn, 5);
                // A TLS handshake starts with a handshake record: 0x16, then
                // a 0x03 major version byte.
                $header = fread($conn, 2);
                if ($header === "\x16\x03") {
                    $exitCode = 0;
                }
                fwrite($conn, "not tls\r\n");
                fclose($conn);
            }
            exit($exitCode);
        }

        $check = $this->makeCheck([
          'REDIS_HOST' => '127.0.0.1',
          'REDIS_PORT' => (string) $port,
          'REDIS_SCHEME' => 'tls',
        ]);

        $warnings = [];
        set_error_handler(function ($errno, $errstr) use (&$warnings) {
            $warnings[] = $errstr;
            return true;
        }, E_WARNING);
        try {
            $result = $check->result();
        } finally {
            restore_error_handler();
        }

        $this->assertFalse($result);
        $this->assertSame([], $warnings);

        pcntl_waitpid($pid, $status);
        fclose($server);

        $this->assertTrue(pcntl_wifexited($status));
        $this->assertSame(0, pcntl_wexitstatus($status), 'The server did not receive a TLS handshake');
    }

    protected function getConnectionParameters(CheckRedis $check): array
    {
        $method = new ReflectionMethod(CheckRedis::class, 'connectionParameters');
        $method->setAccessible(true);
        return $method->invoke($check);
    }

    protected function makeCheck(array $env): CheckRedis
    {
        return new CheckRedis(new EnvironmentCollection($env));
    }

    protected function getPort(CheckRedis $check)
    {
        return $this->getProperty($check, 'redisPort');
    }

    protected function getProperty(CheckRedis $check, string $name)
    {
        $property = new ReflectionProperty(CheckRedis::class, $name);
        $property->setAccessible(true);
        return $property->getValue($check);
    }
}
