<?php

use AmazeeIO\Health\Check\CheckSolr;
use AmazeeIO\Health\EnvironmentCollection;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AmazeeIO\Health\Check\CheckSolr
 */
class CheckSolrTest extends TestCase
{

    /** @test */
    public function it_should_apply_when_solr_service_vars_are_set()
    {
        $check = new CheckSolr(new EnvironmentCollection([
          'SOLR_SERVICE_HOST' => '127.0.0.1',
          'SOLR_SERVICE_PORT' => '8983',
        ]));

        $this->assertTrue($check->appliesInCurrentEnvironment());
    }

    /**
     * Regression test: the Solr client could not be created because
     * symfony/event-dispatcher was not installed, which raised a fatal Error.
     *
     * @test
     */
    public function it_should_return_false_rather_than_error_when_solr_is_unreachable()
    {
        $check = new CheckSolr(new EnvironmentCollection([
          'SOLR_SERVICE_HOST' => '127.0.0.1',
          'SOLR_SERVICE_PORT' => '1',
        ]));

        $this->assertFalse($check->result());
    }
}
