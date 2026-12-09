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
          'unknown' => ['bogus', 'tcp'],
        ];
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
