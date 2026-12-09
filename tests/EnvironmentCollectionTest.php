<?php

use AmazeeIO\Health\EnvironmentCollection;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AmazeeIO\Health\EnvironmentCollection
 */
class EnvironmentCollectionTest extends TestCase
{

    /** @test */
    public function it_should_exclude_request_headers_when_built_from_server()
    {
        $env = EnvironmentCollection::fromServer([
          'REDIS_HOST' => 'redis',
          'HTTP_HOST' => 'example.com',
          'HTTP_REDIS_HOST' => 'attacker.example.com',
        ]);

        $this->assertEquals('redis', $env->get('REDIS_HOST'));
        $this->assertFalse($env->has('HTTP_HOST'));
        $this->assertFalse($env->has('HTTP_REDIS_HOST'));
    }

    /** @test */
    public function it_should_keep_non_header_entries_when_built_from_server()
    {
        $env = EnvironmentCollection::fromServer([
          'MARIADB_HOST' => 'mariadb',
          'HEALTHZ_PHP_HTTP_FAIL_CODE' => '503',
        ]);

        $this->assertEquals('mariadb', $env->get('MARIADB_HOST'));
        $this->assertEquals('503', $env->get('HEALTHZ_PHP_HTTP_FAIL_CODE'));
    }
}
