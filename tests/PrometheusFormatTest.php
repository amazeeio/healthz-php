<?php
use PHPUnit\Framework\TestCase;

/**
 * @covers \AmazeeIO\Health\JsonFormat
 */
class PrometheusFormatTest extends TestCase
{

    /** @test */
    public function it_should_return_a_prometheus_formatted_string()
    {
        $applicableCheck = $this->generateCheck('test_check_1', 'First check', true, true);
        $checkDriver = new \AmazeeIO\Health\CheckDriver();
        $checkDriver->registerCheck($applicableCheck);

        $formatter = new \AmazeeIO\Health\Format\PrometheusFormat($checkDriver);

        $formatterOutput = $formatter->formattedResults();
        $this->assertStringContainsString("test_check_1_info 1", $formatterOutput);
    }

    /** @test */
    public function it_should_report_zero_for_a_failing_check()
    {
        $failingCheck = $this->generateCheck('test_check_fail', 'Failing check', true, false,
          \AmazeeIO\Health\Check\CheckInterface::STATUS_FAIL);
        $checkDriver = new \AmazeeIO\Health\CheckDriver();
        $checkDriver->registerCheck($failingCheck);

        $formatter = new \AmazeeIO\Health\Format\PrometheusFormat($checkDriver);

        $this->assertStringContainsString("test_check_fail_info 0", $formatter->formattedResults());
    }

    /** @test */
    public function it_should_run_each_check_only_once_per_request()
    {
        $check = $this->createMock(\AmazeeIO\Health\Check\CheckInterface::class);
        $check->method('shortName')->willReturn('test_check_once');
        $check->method('description')->willReturn('Run once');
        $check->method('appliesInCurrentEnvironment')->willReturn(true);
        $check->expects($this->never())->method('result');
        $check->expects($this->once())->method('status')
          ->willReturn(\AmazeeIO\Health\Check\CheckInterface::STATUS_PASS);

        $checkDriver = new \AmazeeIO\Health\CheckDriver();
        $checkDriver->registerCheck($check);

        $formatter = new \AmazeeIO\Health\Format\PrometheusFormat($checkDriver);
        $formatter->formattedResults();

        // index.php calls pass() after formatting; it must reuse the results.
        $this->assertTrue($checkDriver->pass());
    }

    protected function generateCheck(
      $shortName,
      $description = "",
      $applies = true,
      $passes = true,
      $status = \AmazeeIO\Health\Check\CheckInterface::STATUS_PASS
    ) {
        $check = $this->createMock(\AmazeeIO\Health\Check\CheckInterface::class);
        $check->method('shortName')->willReturn($shortName);
        $check->method('description')->willReturn($description);
        $check->expects($this->atLeastOnce())
          ->method('appliesInCurrentEnvironment')
          ->willReturn($applies);
        $check->method('result')
          ->willReturn($passes);
        $check->method('status')->willReturn($status);
        return $check;
    }
}